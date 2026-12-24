<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRouter } from 'vue-router'

import { ApiError } from '@/api/client'
import { clinicApi } from '@/api/clinic'
import ReschedulePanel from '@/components/ReschedulePanel.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import DataTable, { type DataTableColumn } from '@/components/ui/DataTable.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue'
import StatusBadge from '@/components/ui/StatusBadge.vue'
import { useApiState } from '@/composables/useApiState'
import { useToastStore } from '@/stores/toast'
import type { Appointment, AppointmentStatus, Doctor, Patient } from '@/types/domain'
import { appointmentCode, dateAtClinic, formatDateShort, formatTime } from '@/utils/format'

const router = useRouter()
const toast = useToastStore()
const appointments = useApiState<Appointment[]>()
const doctors = useApiState<Doctor[]>()
const patients = useApiState<Patient[]>()

const filters = reactive({ date: '', doctor_id: '', status: '', patient_id: '' })
const search = ref('')
const busyId = ref<number | null>(null)
const actionError = ref<string | null>(null)
const cancelTarget = ref<Appointment | null>(null)
const rescheduleTarget = ref<Appointment | null>(null)

const columns: DataTableColumn[] = [
  { key: 'code', label: 'Kode' },
  { key: 'time', label: 'Waktu' },
  { key: 'patient', label: 'Pasien' },
  { key: 'doctor', label: 'Dokter' },
  { key: 'status', label: 'Status' },
  { key: 'actions', label: 'Aksi' },
]

/** Menyaring daftar yang sudah dimuat: nama, no. RM, atau kode janji. */
const matches = computed(() => {
  const keyword = search.value.trim().toLowerCase()
  const items = appointments.data.value ?? []
  if (!keyword) return items
  return items.filter((item) =>
    [item.patient?.full_name, item.patient?.medical_record_no, appointmentCode(item.id)].some(
      (text) => text?.toLowerCase().includes(keyword),
    ),
  )
})

const rows = computed<Record<string, unknown>[]>(() =>
  matches.value.map((item) => ({
    id: item.id,
    code: appointmentCode(item.id),
    time: item,
    patient: item,
    doctor: item,
    status: item,
    actions: item,
  })),
)

function load(): Promise<unknown> {
  return appointments.run(async () => {
    const response = await clinicApi.appointments({
      date: filters.date || undefined,
      doctor_id: filters.doctor_id ? Number(filters.doctor_id) : undefined,
      patient_id: filters.patient_id ? Number(filters.patient_id) : undefined,
      status: (filters.status || undefined) as AppointmentStatus | undefined,
    })
    return response.data.data
  })
}

function loadOptions(): Promise<unknown> {
  return Promise.all([
    doctors.run(async () => (await clinicApi.doctors()).data.data),
    patients.run(async () => (await clinicApi.patients()).data.data),
  ])
}

function resetFilters(): void {
  filters.date = ''
  filters.doctor_id = ''
  filters.status = ''
  filters.patient_id = ''
  search.value = ''
}

async function changeStatus(
  appointment: Appointment,
  action: 'complete' | 'no-show',
): Promise<void> {
  if (busyId.value !== null) return
  busyId.value = appointment.id
  actionError.value = null

  try {
    if (action === 'complete') await clinicApi.complete(appointment.id)
    else await clinicApi.noShow(appointment.id)
    toast.success(action === 'complete' ? 'Ditandai selesai' : 'Ditandai tidak hadir')
    await load()
  } catch (cause) {
    actionError.value = (cause as ApiError).message
    toast.error(actionError.value)
  } finally {
    busyId.value = null
  }
}

function afterReschedule(): void {
  rescheduleTarget.value = null
  void load()
}

async function confirmCancel(): Promise<void> {
  if (!cancelTarget.value || busyId.value !== null) return
  busyId.value = cancelTarget.value.id
  actionError.value = null

  try {
    await clinicApi.cancel(cancelTarget.value.id)
    toast.success('Janji dibatalkan')
    cancelTarget.value = null
    await load()
  } catch (cause) {
    actionError.value = (cause as ApiError).message
    toast.error(actionError.value)
  } finally {
    busyId.value = null
  }
}

watch(filters, () => {
  void load()
})

onMounted(() => {
  loadOptions()
  load()
})
</script>

<template>
  <section class="space-y-6">
    <div>
      <h1 class="text-2xl font-extrabold tracking-tight text-ink">Janji temu</h1>
      <p class="mt-1 text-sm text-mute">Filter, ubah status, dan isi rekam medis janji.</p>
    </div>

    <div class="grid gap-4 rounded-card bg-surface p-4 shadow-card sm:grid-cols-2 xl:grid-cols-4">
      <BaseInput v-model="filters.date" label="Tanggal" type="date" />
      <BaseSelect
        v-model="filters.doctor_id"
        label="Dokter"
        placeholder="Semua dokter"
        :options="(doctors.data.value ?? []).map((doctor) => ({ value: doctor.id, label: doctor.name }))"
      />
      <BaseSelect
        v-model="filters.status"
        label="Status"
        placeholder="Semua status"
        :options="[
          { value: 'BOOKED', label: 'Dipesan' },
          { value: 'COMPLETED', label: 'Selesai' },
          { value: 'CANCELLED', label: 'Dibatalkan' },
          { value: 'NO_SHOW', label: 'Tidak hadir' },
        ]"
      />
      <BaseSelect
        v-model="filters.patient_id"
        label="Pasien"
        placeholder="Semua pasien"
        :options="(patients.data.value ?? []).map((patient) => ({ value: patient.id, label: patient.full_name }))"
      />
      <BaseButton variant="ghost" size="sm" class="sm:col-span-2 xl:col-span-4" @click="resetFilters">
        Hapus filter
      </BaseButton>
    </div>

    <BaseInput v-model="search" label="Cari janji" placeholder="Nama, no. RM, atau kode JT" />

    <p v-if="actionError" class="text-sm font-semibold text-danger" role="alert">
      {{ actionError }}
    </p>

    <ReschedulePanel
      v-if="rescheduleTarget"
      :key="rescheduleTarget.id"
      :appointment="rescheduleTarget"
      :doctors="doctors.data.value ?? []"
      @done="afterReschedule"
      @close="rescheduleTarget = null"
    />

    <SkeletonBlock v-if="appointments.loading.value" :lines="6" />

    <ErrorState
      v-else-if="appointments.error.value"
      :message="appointments.error.value"
      @retry="load"
    />

    <DataTable v-else-if="rows.length" :columns="columns" :rows="rows" caption="Daftar janji temu">
      <template #cell-code="{ value }">
        <span class="whitespace-nowrap font-semibold tabular-nums">{{ value }}</span>
      </template>
      <template #cell-time="{ value }">
        <p class="font-bold tabular-nums">
          {{ formatDateShort(dateAtClinic((value as Appointment).slot_start)) }}
        </p>
        <p class="text-xs text-mute">{{ formatTime((value as Appointment).slot_start) }} WITA</p>
      </template>
      <template #cell-patient="{ value }">
        <p>{{ (value as Appointment).patient?.full_name ?? `Pasien #${(value as Appointment).patient_id}` }}</p>
        <p class="text-xs text-mute">{{ (value as Appointment).patient?.medical_record_no }}</p>
      </template>
      <template #cell-doctor="{ value }">
        {{ (value as Appointment).doctor?.name ?? `Dokter #${(value as Appointment).doctor_id}` }}
      </template>
      <template #cell-status="{ value }">
        <StatusBadge :status="(value as Appointment).status" />
        <p
          v-if="(value as Appointment).status === 'COMPLETED' && (value as Appointment).has_medical_record === false"
          class="mt-1 text-xs font-semibold text-warn"
        >
          Rekam medis belum diisi
        </p>
      </template>
      <template #cell-actions="{ value }">
        <div class="flex flex-wrap justify-end gap-1">
          <BaseButton
            v-if="(value as Appointment).status === 'BOOKED'"
            variant="ghost"
            size="sm"
            :disabled="busyId !== null"
            :loading="busyId === (value as Appointment).id"
            @click="changeStatus(value as Appointment, 'complete')"
          >
            Tandai selesai
          </BaseButton>
          <BaseButton
            v-if="(value as Appointment).status === 'BOOKED'"
            variant="ghost"
            size="sm"
            :disabled="busyId !== null"
            @click="changeStatus(value as Appointment, 'no-show')"
          >
            Tidak hadir
          </BaseButton>
          <BaseButton
            v-if="(value as Appointment).status === 'BOOKED'"
            variant="ghost"
            size="sm"
            :disabled="busyId !== null"
            @click="rescheduleTarget = value as Appointment"
          >
            Jadwal ulang
          </BaseButton>
          <BaseButton
            v-if="(value as Appointment).status === 'BOOKED'"
            variant="ghost"
            size="sm"
            :disabled="busyId !== null"
            @click="cancelTarget = value as Appointment"
          >
            Batalkan
          </BaseButton>
          <BaseButton
            v-if="(value as Appointment).status === 'COMPLETED'"
            variant="ghost"
            size="sm"
            @click="router.push({ name: 'receptionist-medical-record', params: { appointmentId: (value as Appointment).id } })"
          >
            Rekam medis
          </BaseButton>
        </div>
      </template>
    </DataTable>

    <EmptyState
      v-else
      title="Tidak ada janji yang cocok"
      description="Ubah filter atau buat janji baru untuk pasien."
    >
      <template #action>
        <BaseButton @click="router.push({ name: 'receptionist-new-appointment' })">
          Buat janji
        </BaseButton>
      </template>
    </EmptyState>

    <ConfirmDialog
      :open="cancelTarget !== null"
      title="Batalkan janji temu?"
      description="Status janji menjadi dibatalkan dan slot kembali tersedia."
      confirm-label="Batalkan janji"
      danger
      :loading="busyId !== null"
      @cancel="cancelTarget = null"
      @confirm="confirmCancel"
    />
  </section>
</template>
