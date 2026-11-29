<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue'
import { CalendarCheck, Clock3 } from 'lucide-vue-next'
import { useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/client'
import { clinicApi } from '@/api/clinic'
import DayStrip, { type DayOption } from '@/components/DayStrip.vue'
import SlotPicker from '@/components/SlotPicker.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseTextarea from '@/components/ui/BaseTextarea.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue'
import { useApiState } from '@/composables/useApiState'
import { useToastStore } from '@/stores/toast'
import type { Doctor, SlotResponse } from '@/types/domain'
import { formatDateShort, formatTime, nextClinicDays } from '@/utils/format'

const route = useRoute()
const router = useRouter()
const toast = useToastStore()

const doctorId = computed(() => Number(route.params.doctorId))
const doctor = useApiState<Doctor>()
const slots = useApiState<SlotResponse>()

const selectedDate = ref<string | null>(null)
const selectedSlot = ref<string | null>(null)
const reason = ref('')
const submitting = ref(false)
const fieldErrors = ref<Record<string, string[]>>({})
const conflictMessage = ref<string | null>(null)
const overlapMessage = ref<string | null>(null)
const slotPicker = ref<InstanceType<typeof SlotPicker> | null>(null)

const initials = computed(() =>
  (doctor.data.value?.name ?? '')
    .replace(/^dr\.?\s*/i, '')
    .split(/\s+/)
    .slice(0, 2)
    .map((word) => word.charAt(0).toUpperCase())
    .join(''),
)

const days = computed<DayOption[]>(() =>
  nextClinicDays(7).map((day) => ({
    date: day.date,
    weekday: day.weekday,
    dayNumber: day.dayNumber,
    hasSchedule: Boolean(
      doctor.data.value?.schedules?.some((schedule) => schedule.day_of_week === day.isoDay),
    ),
  })),
)

const selectedTime = computed(() =>
  selectedSlot.value ? formatTime(selectedSlot.value) : null,
)

async function selectDate(date: string): Promise<void> {
  selectedDate.value = date
  selectedSlot.value = null
  await slots.run(async () => (await clinicApi.slots(doctorId.value, date)).data.data)
}

/** Perpindahan hari oleh pengguna menghapus pesan konflik; refresh otomatis tidak. */
function onDayChange(date: string): Promise<void> {
  conflictMessage.value = null
  return selectDate(date)
}

async function loadDoctor(): Promise<void> {
  const result = await doctor.run(async () => (await clinicApi.doctor(doctorId.value)).data.data)
  if (!result) return
  const first = days.value.find((day) => day.hasSchedule)
  if (first) await selectDate(first.date)
}

async function confirm(): Promise<void> {
  if (!selectedSlot.value || submitting.value) return
  submitting.value = true
  fieldErrors.value = {}
  conflictMessage.value = null
  overlapMessage.value = null

  try {
    await clinicApi.book({
      doctor_id: doctorId.value,
      slot_start: selectedSlot.value,
      reason: reason.value.trim() || undefined,
    })
    toast.success('Janji dikonfirmasi')
    await router.push({ name: 'patient-appointments' })
  } catch (cause) {
    const error = cause as ApiError
    if (error.code === 'SLOT_TAKEN') {
      conflictMessage.value = error.message
      toast.warning(error.message)
      selectedSlot.value = null
      if (selectedDate.value) await selectDate(selectedDate.value)
      await nextTick()
      slotPicker.value?.focusFirstAvailable()
    } else if (error.code === 'PATIENT_OVERLAP') {
      overlapMessage.value = error.message
      toast.error(error.message)
    } else {
      fieldErrors.value = error.errors ?? {}
      toast.error(error.message)
    }
  } finally {
    submitting.value = false
  }
}

onMounted(loadDoctor)
</script>

<template>
  <section class="space-y-6">
    <div>
      <h1 class="text-2xl font-extrabold tracking-tight text-ink">Buat janji</h1>
      <p class="mt-1 text-sm text-mute">Pilih tanggal dan jam yang paling nyaman untuk Anda.</p>
    </div>

    <SkeletonBlock v-if="doctor.loading.value" :lines="4" />

    <ErrorState v-else-if="doctor.error.value" :message="doctor.error.value" @retry="loadDoctor" />

    <template v-else-if="doctor.data.value">
      <div class="flex items-center gap-3 rounded-card bg-surface p-4 shadow-card">
        <div
          class="flex size-12 shrink-0 items-center justify-center rounded-full bg-soft font-bold text-primary"
          aria-hidden="true"
        >
          {{ initials }}
        </div>
        <div class="min-w-0">
          <h2 class="truncate text-lg font-bold text-ink">{{ doctor.data.value.name }}</h2>
          <p class="text-sm text-mute">{{ doctor.data.value.specialization }}</p>
        </div>
      </div>

      <div class="rounded-card bg-surface p-4 shadow-card">
        <h2 class="mb-3 text-lg font-bold text-ink">Pilih tanggal</h2>
        <DayStrip
          :days="days"
          :model-value="selectedDate"
          @update:model-value="onDayChange"
        />
        <p v-if="!days.some((day) => day.hasSchedule)" class="mt-3 text-sm text-mute">
          Dokter ini belum memiliki jadwal mingguan.
        </p>
      </div>

      <div v-if="selectedDate" class="rounded-card bg-surface p-4 shadow-card">
        <div class="mb-3 flex items-center gap-2">
          <Clock3 class="size-5 text-primary" aria-hidden="true" />
          <h2 class="text-lg font-bold text-ink">Pilih jam</h2>
        </div>

        <SkeletonBlock v-if="slots.loading.value" :lines="3" />

        <ErrorState
          v-else-if="slots.error.value"
          :message="slots.error.value"
          @retry="selectDate(selectedDate)"
        />

        <SlotPicker
          v-else
          ref="slotPicker"
          :slots="slots.data.value?.slots ?? []"
          :model-value="selectedSlot"
          @update:model-value="selectedSlot = $event"
        />

        <p v-if="conflictMessage" class="mt-3 text-sm font-semibold text-warn" role="alert">
          {{ conflictMessage }}
        </p>
      </div>

      <div v-if="overlapMessage" class="rounded-control border border-warn/30 bg-soft p-4">
        <p class="text-sm font-semibold text-warn" role="alert">{{ overlapMessage }}</p>
        <RouterLink :to="{ name: 'patient-appointments' }" class="mt-1 inline-block text-sm font-bold text-primary hover:underline">
          Lihat janji saya
        </RouterLink>
      </div>

      <div class="rounded-card bg-soft p-4">
        <h2 class="text-lg font-bold text-ink">Ringkasan janji</h2>
        <p v-if="selectedDate" class="mt-1 text-sm text-ink">
          {{ formatDateShort(selectedDate) }}
          <span v-if="selectedTime">· {{ selectedTime }} WITA</span>
        </p>
        <p v-else class="mt-1 text-sm text-mute">Pilih tanggal terlebih dahulu.</p>

        <BaseTextarea
          v-model="reason"
          label="Keluhan (opsional)"
          placeholder="Ceritakan keluhan singkat Anda"
          class="mt-4"
          :error="fieldErrors.reason"
        />

        <div class="mt-4 flex flex-wrap items-center gap-3">
          <BaseButton
            :loading="submitting"
            :disabled="!selectedSlot"
            @click="confirm"
          >
            <CalendarCheck class="size-5" aria-hidden="true" />
            Konfirmasi janji
          </BaseButton>
          <span v-if="!selectedSlot" class="text-sm text-mute">Pilih satu slot jam dulu.</span>
        </div>
      </div>
    </template>

    <EmptyState
      v-else-if="!doctor.loading.value && !doctor.error.value"
      title="Dokter tidak ditemukan"
      description="Kembali ke daftar dokter untuk memilih dokter lain."
    >
      <template #action>
        <BaseButton variant="secondary" @click="router.push({ name: 'patient-doctors' })">
          Lihat daftar dokter
        </BaseButton>
      </template>
    </EmptyState>
  </section>
</template>
