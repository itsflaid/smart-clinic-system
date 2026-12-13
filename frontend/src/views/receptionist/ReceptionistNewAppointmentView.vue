<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { CalendarPlus } from 'lucide-vue-next'
import { useRouter } from 'vue-router'

import { ApiError } from '@/api/client'
import { clinicApi } from '@/api/clinic'
import DayStrip, { type DayOption } from '@/components/DayStrip.vue'
import SlotPicker from '@/components/SlotPicker.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseTextarea from '@/components/ui/BaseTextarea.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue'
import { useApiState } from '@/composables/useApiState'
import { useToastStore } from '@/stores/toast'
import type { Doctor, Patient, SlotResponse } from '@/types/domain'
import { formatDateShort, formatTime, nextClinicDays } from '@/utils/format'

const router = useRouter()
const toast = useToastStore()
const patients = useApiState<Patient[]>()
const doctors = useApiState<Doctor[]>()
const slots = useApiState<SlotResponse>()

const search = ref('')
const patientId = ref('')
const doctorId = ref('')
const selectedDate = ref<string | null>(null)
const selectedSlot = ref<string | null>(null)
const reason = ref('')
const submitting = ref(false)
const conflictMessage = ref<string | null>(null)
const fieldErrors = ref<Record<string, string[]>>({})
const slotPicker = ref<InstanceType<typeof SlotPicker> | null>(null)

const filteredPatients = computed(() => {
  const term = search.value.trim().toLowerCase()
  return (patients.data.value ?? []).filter(
    (patient) =>
      !term ||
      patient.full_name.toLowerCase().includes(term) ||
      patient.medical_record_no.toLowerCase().includes(term) ||
      patient.phone.includes(term),
  )
})

const selectedDoctor = computed(() =>
  (doctors.data.value ?? []).find((doctor) => doctor.id === Number(doctorId.value)),
)

const days = computed<DayOption[]>(() =>
  nextClinicDays(7).map((day) => ({
    date: day.date,
    weekday: day.weekday,
    dayNumber: day.dayNumber,
    hasSchedule: Boolean(
      selectedDoctor.value?.schedules?.some((schedule) => schedule.day_of_week === day.isoDay),
    ),
  })),
)

const selectedTime = computed(() =>
  selectedSlot.value ? formatTime(selectedSlot.value) : null,
)

function loadOptions(): Promise<unknown> {
  return Promise.all([
    patients.run(async () => (await clinicApi.patients()).data.data),
    doctors.run(async () =>
      (await clinicApi.doctors()).data.data.filter((doctor) => doctor.is_active),
    ),
  ])
}

async function selectDate(date: string): Promise<void> {
  selectedDate.value = date
  selectedSlot.value = null
  if (!doctorId.value) return
  await slots.run(async () => (await clinicApi.slots(Number(doctorId.value), date)).data.data)
}

function onDayChange(date: string): Promise<void> {
  conflictMessage.value = null
  return selectDate(date)
}

watch(doctorId, async (id) => {
  selectedDate.value = null
  selectedSlot.value = null
  conflictMessage.value = null
  if (!id) return
  const first = days.value.find((day) => day.hasSchedule)
  if (first) await selectDate(first.date)
})

async function confirm(): Promise<void> {
  if (!patientId.value || !doctorId.value || !selectedSlot.value || submitting.value) return
  submitting.value = true
  conflictMessage.value = null
  fieldErrors.value = {}

  try {
    await clinicApi.book({
      patient_id: Number(patientId.value),
      doctor_id: Number(doctorId.value),
      slot_start: selectedSlot.value,
      reason: reason.value.trim() || undefined,
    })
    toast.success('Janji dikonfirmasi')
    await router.push({ name: 'receptionist-appointments' })
  } catch (cause) {
    const error = cause as ApiError
    conflictMessage.value = error.message
    fieldErrors.value = error.errors ?? {}
    toast.error(error.message)
    if (error.code === 'SLOT_TAKEN') {
      selectedSlot.value = null
      if (selectedDate.value) await selectDate(selectedDate.value)
      await nextTick()
      slotPicker.value?.focusFirstAvailable()
    }
  } finally {
    submitting.value = false
  }
}

onMounted(loadOptions)
</script>

<template>
  <section class="space-y-6">
    <div>
      <h1 class="text-2xl font-extrabold tracking-tight text-ink">Buat janji</h1>
      <p class="mt-1 text-sm text-mute">Buat booking atas nama pasien yang sudah terdaftar.</p>
    </div>

    <div class="grid gap-4 rounded-card bg-surface p-4 shadow-card lg:grid-cols-2">
      <BaseInput v-model="search" label="Cari pasien" placeholder="Nama, no. RM, atau telepon" />
      <BaseSelect
        v-model="patientId"
        label="Pasien"
        placeholder="Pilih pasien"
        required
        :options="filteredPatients.map((patient) => ({ value: patient.id, label: `${patient.full_name} · ${patient.medical_record_no}` }))"
        :error="fieldErrors.patient_id"
      />
      <BaseSelect
        v-model="doctorId"
        label="Dokter"
        placeholder="Pilih dokter"
        required
        :options="(doctors.data.value ?? []).map((doctor) => ({ value: doctor.id, label: doctor.name }))"
        :error="fieldErrors.doctor_id"
      />
      <div class="flex items-end">
        <BaseButton variant="ghost" @click="router.push({ name: 'receptionist-patients' })">
          Daftarkan pasien baru
        </BaseButton>
      </div>
    </div>

    <div v-if="patients.loading.value || doctors.loading.value" class="grid gap-4 sm:grid-cols-2">
      <SkeletonBlock v-for="index in 2" :key="index" :lines="4" />
    </div>

    <ErrorState
      v-else-if="patients.error.value || doctors.error.value"
      :message="patients.error.value ?? doctors.error.value ?? 'Data belum bisa dimuat.'"
      @retry="loadOptions"
    />

    <EmptyState
      v-else-if="!filteredPatients.length"
      title="Pasien tidak ditemukan"
      description="Daftarkan pasien walk-in terlebih dahulu."
    >
      <template #action>
        <BaseButton @click="router.push({ name: 'receptionist-patients' })">Tambah pasien</BaseButton>
      </template>
    </EmptyState>

    <template v-else>
      <div v-if="selectedDoctor && days.length" class="rounded-card bg-surface p-4 shadow-card">
        <h2 class="mb-3 text-lg font-bold text-ink">Pilih tanggal</h2>
        <DayStrip :days="days" :model-value="selectedDate" @update:model-value="onDayChange" />
      </div>

      <div v-if="selectedDate" class="rounded-card bg-surface p-4 shadow-card">
        <h2 class="mb-3 text-lg font-bold text-ink">Pilih jam</h2>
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

      <div class="rounded-card bg-soft p-4">
        <h2 class="text-lg font-bold text-ink">Ringkasan janji</h2>
        <p v-if="selectedDate" class="mt-1 text-sm text-ink">
          {{ formatDateShort(selectedDate) }}
          <span v-if="selectedTime">· {{ selectedTime }} WITA</span>
        </p>
        <p v-else class="mt-1 text-sm text-mute">Pilih dokter dan tanggal terlebih dahulu.</p>

        <BaseTextarea
          v-model="reason"
          label="Keluhan (opsional)"
          class="mt-4"
          :error="fieldErrors.reason"
        />

        <BaseButton
          class="mt-4"
          :loading="submitting"
          :disabled="!patientId || !doctorId || !selectedSlot"
          @click="confirm"
        >
          <CalendarPlus class="size-5" aria-hidden="true" />
          Konfirmasi janji
        </BaseButton>
      </div>
    </template>
  </section>
</template>
