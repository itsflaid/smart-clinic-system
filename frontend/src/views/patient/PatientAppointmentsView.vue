<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'

import { ApiError } from '@/api/client'
import { clinicApi } from '@/api/clinic'
import AppointmentCard from '@/components/AppointmentCard.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue'
import { useApiState } from '@/composables/useApiState'
import { useToastStore } from '@/stores/toast'
import type { Appointment, MedicalRecord } from '@/types/domain'
import { formatDateLong, pastPatientCancelWindow } from '@/utils/format'

type Tab = 'upcoming' | 'history'

const router = useRouter()
const toast = useToastStore()
const appointments = useApiState<Appointment[]>()

const tab = ref<Tab>('upcoming')
const cancelTarget = ref<Appointment | null>(null)
const cancelling = ref(false)
const cancelError = ref<string | null>(null)
const recordTarget = ref<Appointment | null>(null)
const record = ref<MedicalRecord | null>(null)
const recordLoading = ref(false)
const recordError = ref<string | null>(null)

const upcoming = computed(() =>
  (appointments.data.value ?? []).filter(
    (item) => item.status === 'BOOKED' && new Date(item.slot_start).getTime() > Date.now(),
  ),
)
const history = computed(() =>
  (appointments.data.value ?? []).filter(
    (item) => item.status !== 'BOOKED' || new Date(item.slot_start).getTime() <= Date.now(),
  ),
)
const visible = computed(() => (tab.value === 'upcoming' ? upcoming.value : history.value))

function canCancel(appointment: Appointment): boolean {
  return (
    appointment.status === 'BOOKED' && !pastPatientCancelWindow(appointment.slot_start)
  )
}

function load(): Promise<unknown> {
  return appointments.run(async () => (await clinicApi.appointments()).data.data)
}

async function openRecord(appointment: Appointment): Promise<void> {
  recordTarget.value = appointment
  record.value = null
  recordError.value = null
  recordLoading.value = true

  try {
    record.value = (await clinicApi.medicalRecord(appointment.id)).data.data
  } catch (cause) {
    recordError.value = (cause as ApiError).message
  } finally {
    recordLoading.value = false
  }
}

async function confirmCancel(): Promise<void> {
  if (!cancelTarget.value || cancelling.value) return
  cancelling.value = true
  cancelError.value = null

  try {
    await clinicApi.cancel(cancelTarget.value.id)
    toast.success('Janji dibatalkan')
    cancelTarget.value = null
    await load()
  } catch (cause) {
    cancelError.value = (cause as ApiError).message
    toast.error(cancelError.value)
  } finally {
    cancelling.value = false
  }
}

onMounted(load)
</script>

<template>
  <section class="space-y-6">
    <div>
      <h1 class="text-2xl font-extrabold tracking-tight text-ink">Janji saya</h1>
      <p class="mt-1 text-sm text-mute">Lihat jadwal dan riwayat janji Anda.</p>
    </div>

    <div class="flex gap-1 rounded-control bg-soft p-1" role="tablist" aria-label="Filter janji">
      <button
        v-for="option in [
          { key: 'upcoming' as Tab, label: 'Akan datang' },
          { key: 'history' as Tab, label: 'Riwayat' },
        ]"
        :key="option.key"
        type="button"
        role="tab"
        :aria-selected="tab === option.key"
        class="min-h-11 flex-1 rounded-control px-4 text-sm font-bold"
        :class="tab === option.key ? 'bg-surface text-primary shadow-card' : 'text-mute'"
        @click="tab = option.key"
      >
        {{ option.label }}
      </button>
    </div>

    <SkeletonBlock v-if="appointments.loading.value" :lines="6" />

    <ErrorState
      v-else-if="appointments.error.value"
      :message="appointments.error.value"
      @retry="load"
    />

    <div v-else-if="visible.length" class="space-y-4">
      <AppointmentCard v-for="appointment in visible" :key="appointment.id" :appointment="appointment">
        <template #actions>
          <BaseButton
            v-if="appointment.status === 'BOOKED'"
            variant="danger"
            size="sm"
            :disabled="!canCancel(appointment)"
            @click="cancelTarget = appointment"
          >
            Batalkan janji
          </BaseButton>
          <span v-if="appointment.status === 'BOOKED' && !canCancel(appointment)" class="text-sm text-mute">
            Pembatalan hanya bisa dilakukan sampai 2 jam sebelum janji.
          </span>
          <BaseButton
            v-if="appointment.status === 'COMPLETED'"
            variant="secondary"
            size="sm"
            @click="openRecord(appointment)"
          >
            Lihat rekam medis
          </BaseButton>
        </template>
      </AppointmentCard>
    </div>

    <EmptyState
      v-else
      :title="tab === 'upcoming' ? 'Belum ada janji mendatang' : 'Belum ada riwayat janji'"
      :description="
        tab === 'upcoming'
          ? 'Pilih dokter dan slot untuk membuat janji pertama Anda.'
          : 'Janji yang selesai atau dibatalkan akan tampil di sini.'
      "
    >
      <template v-if="tab === 'upcoming'" #action>
        <BaseButton @click="router.push({ name: 'patient-doctors' })">Buat janji</BaseButton>
      </template>
    </EmptyState>

    <section v-if="recordTarget" class="rounded-card bg-surface p-4 shadow-card" aria-live="polite">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-lg font-bold text-ink">
          Rekam medis · {{ formatDateLong(recordTarget.slot_start) }}
        </h2>
        <BaseButton variant="ghost" size="sm" @click="recordTarget = null">Tutup</BaseButton>
      </div>

      <SkeletonBlock v-if="recordLoading" :lines="4" />
      <ErrorState v-else-if="recordError" :message="recordError" @retry="openRecord(recordTarget)" />
      <dl v-else-if="record" class="mt-4 space-y-3 text-sm">
        <div>
          <dt class="font-bold text-ink">Keluhan</dt>
          <dd class="text-mute">{{ record.complaint }}</dd>
        </div>
        <div>
          <dt class="font-bold text-ink">Diagnosis</dt>
          <dd class="text-mute">{{ record.diagnosis }}</dd>
        </div>
        <div>
          <dt class="font-bold text-ink">Tindakan</dt>
          <dd class="text-mute">{{ record.treatment }}</dd>
        </div>
        <div v-if="record.notes">
          <dt class="font-bold text-ink">Catatan</dt>
          <dd class="text-mute">{{ record.notes }}</dd>
        </div>
      </dl>
      <EmptyState v-else title="Rekam medis belum tersedia" description="Catatan ini belum dibuat oleh resepsionis." />
    </section>

    <ConfirmDialog
      :open="cancelTarget !== null"
      title="Batalkan janji?"
      description="Slot akan tersedia kembali. Pembatalan tidak bisa dibatalkan."
      confirm-label="Batalkan janji"
      danger
      :loading="cancelling"
      @cancel="cancelTarget = null"
      @confirm="confirmCancel"
    />
    <p v-if="cancelError" class="text-sm font-semibold text-danger" role="alert">
      {{ cancelError }}
    </p>
  </section>
</template>
