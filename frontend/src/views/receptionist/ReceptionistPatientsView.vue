<script setup lang="ts">
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue'
import { useRouter } from 'vue-router'

import { ApiError } from '@/api/client'
import { clinicApi, type PatientPayload } from '@/api/clinic'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseTextarea from '@/components/ui/BaseTextarea.vue'
import DataTable, { type DataTableColumn } from '@/components/ui/DataTable.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue'
import StatusBadge from '@/components/ui/StatusBadge.vue'
import { useApiState } from '@/composables/useApiState'
import { useToastStore } from '@/stores/toast'
import type { Appointment, MedicalRecord, Patient } from '@/types/domain'
import { appointmentCode, formatDateLong, formatTime } from '@/utils/format'

interface PatientHistory {
  appointments: Appointment[]
  records: MedicalRecord[]
}

const router = useRouter()
const toast = useToastStore()
const patients = useApiState<Patient[]>()
const history = useApiState<PatientHistory>()
const historyPanel = ref<HTMLElement | null>(null)
const detailId = ref<number | null>(null)

const search = ref('')
const editing = ref<Patient | null>(null)
const creating = ref(false)
const saving = ref(false)
const fieldErrors = ref<Record<string, string[]>>({})
const historyPatient = ref<Patient | null>(null)
const form = reactive<PatientPayload>({
  full_name: '',
  birth_date: '',
  gender: 'L',
  phone: '',
  address: '',
})

const columns: DataTableColumn[] = [
  { key: 'name', label: 'Pasien' },
  { key: 'contact', label: 'Kontak' },
  { key: 'actions', label: 'Aksi' },
]

const rows = computed<Record<string, unknown>[]>(() =>
  (patients.data.value ?? []).map((patient) => ({
    name: patient,
    contact: patient,
    actions: patient,
  })),
)

const formOpen = computed(() => creating.value || editing.value !== null)

function load(): Promise<unknown> {
  return patients.run(async () => (await clinicApi.patients(search.value.trim() || undefined)).data.data)
}

function resetForm(): void {
  creating.value = false
  editing.value = null
  fieldErrors.value = {}
  Object.assign(form, {
    full_name: '',
    birth_date: '',
    gender: 'L',
    phone: '',
    address: '',
  })
}

function startCreate(): void {
  resetForm()
  creating.value = true
}

function startEdit(patient: Patient): void {
  resetForm()
  editing.value = patient
  Object.assign(form, {
    full_name: patient.full_name,
    birth_date: patient.birth_date,
    gender: patient.gender,
    phone: patient.phone,
    address: patient.address ?? '',
  })
}

async function save(): Promise<void> {
  if (saving.value) return
  saving.value = true
  fieldErrors.value = {}

  try {
    const payload: PatientPayload = { ...form }
    if (editing.value) await clinicApi.updatePatient(editing.value.id, payload)
    else await clinicApi.createPatient(payload)
    toast.success('Data pasien disimpan')
    resetForm()
    await load()
  } catch (cause) {
    const error = cause as ApiError
    fieldErrors.value = error.errors ?? {}
    toast.error(error.message)
  } finally {
    saving.value = false
  }
}

/** Riwayat = semua janji pasien (terbaru dulu) + rekam medis per janji bila sudah diisi. */
const historyItems = computed(() => {
  const records = new Map((history.data.value?.records ?? []).map((record) => [record.appointment_id, record]))
  return [...(history.data.value?.appointments ?? [])]
    .sort((a, b) => b.slot_start.localeCompare(a.slot_start))
    .map((appointment) => ({ appointment, record: records.get(appointment.id) ?? null }))
})

async function openHistory(patient: Patient): Promise<void> {
  historyPatient.value = patient
  detailId.value = null
  // Panel dirender di atas tabel dan digulir ke layar, supaya klik tidak terasa "tidak terjadi apa-apa".
  await nextTick()
  historyPanel.value?.scrollIntoView?.({ behavior: 'smooth', block: 'start' })

  await history.run(async () => {
    const [appointments, records] = await Promise.all([
      clinicApi.appointments({ patient_id: patient.id }),
      clinicApi.patientHistory(patient.id),
    ])
    return { appointments: appointments.data.data, records: records.data.data }
  })
}

watch(search, () => {
  void load()
})

onMounted(load)
</script>

<template>
  <section class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="text-2xl font-extrabold tracking-tight text-ink">Pasien</h1>
        <p class="mt-1 text-sm text-mute">Cari, daftarkan, dan lihat riwayat pasien.</p>
      </div>
      <BaseButton :disabled="saving" @click="startCreate">Tambah pasien</BaseButton>
    </div>

    <form
      v-if="formOpen"
      class="rounded-card bg-surface p-4 shadow-card"
      @submit.prevent="save"
    >
      <h2 class="text-lg font-bold text-ink">
        {{ editing ? 'Ubah pasien' : 'Pasien baru (walk-in)' }}
      </h2>
      <div class="mt-4 grid gap-4 sm:grid-cols-2">
        <BaseInput v-model="form.full_name" label="Nama lengkap" required :error="fieldErrors.full_name" />
        <BaseInput v-model="form.birth_date" label="Tanggal lahir" type="date" required :error="fieldErrors.birth_date" />
        <BaseSelect
          v-model="form.gender"
          label="Jenis kelamin"
          required
          :options="[
            { value: 'L', label: 'Laki-laki' },
            { value: 'P', label: 'Perempuan' },
          ]"
          :error="fieldErrors.gender"
        />
        <BaseInput v-model="form.phone" label="Telepon" type="tel" required :error="fieldErrors.phone" />
        <BaseTextarea v-model="form.address" label="Alamat" class="sm:col-span-2" :error="fieldErrors.address" />
      </div>
      <div class="mt-4 flex gap-2">
        <BaseButton type="submit" :loading="saving">Simpan pasien</BaseButton>
        <BaseButton variant="secondary" @click="resetForm">Batal</BaseButton>
      </div>
    </form>

    <section
      v-if="historyPatient"
      ref="historyPanel"
      class="scroll-mt-4 rounded-card bg-surface p-4 shadow-card"
      aria-labelledby="riwayat-pasien"
    >
      <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 id="riwayat-pasien" class="text-lg font-bold text-ink">
          Riwayat · {{ historyPatient.full_name }}
          <span class="text-sm font-normal text-mute">{{ historyPatient.medical_record_no }}</span>
        </h2>
        <BaseButton variant="ghost" size="sm" @click="historyPatient = null">Tutup</BaseButton>
      </div>

      <SkeletonBlock v-if="history.loading.value" :lines="4" />
      <ErrorState
        v-else-if="history.error.value"
        :message="history.error.value"
        @retry="openHistory(historyPatient)"
      />
      <ul v-else-if="historyItems.length" class="mt-3 divide-y divide-line">
        <li v-for="item in historyItems" :key="item.appointment.id" class="py-3">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-sm font-bold text-ink">
              {{ formatDateLong(item.appointment.slot_start) }} · {{ formatTime(item.appointment.slot_start) }} WITA
            </p>
            <StatusBadge :status="item.appointment.status" />
          </div>
          <p class="text-sm text-mute">
            {{ appointmentCode(item.appointment.id) }} ·
            {{ item.appointment.doctor?.name ?? `Dokter #${item.appointment.doctor_id}` }}
            <span v-if="item.appointment.reason">· Keluhan: {{ item.appointment.reason }}</span>
          </p>
          <template v-if="item.record">
            <p class="text-sm text-mute">Diagnosis: {{ item.record.diagnosis }}</p>
            <p class="text-sm text-mute">Tindakan: {{ item.record.treatment }}</p>
          </template>
          <BaseButton
            v-if="!item.record && item.appointment.status === 'COMPLETED'"
            variant="ghost"
            size="sm"
            @click="router.push({ name: 'receptionist-medical-record', params: { appointmentId: item.appointment.id } })"
          >
            Isi rekam medis
          </BaseButton>
          <BaseButton
            variant="ghost"
            size="sm"
            :aria-expanded="detailId === item.appointment.id"
            @click="detailId = detailId === item.appointment.id ? null : item.appointment.id"
          >
            {{ detailId === item.appointment.id ? 'Tutup detail' : 'Detail' }}
          </BaseButton>

          <dl
            v-if="detailId === item.appointment.id"
            class="mt-2 grid gap-3 rounded-card bg-soft p-4 text-sm sm:grid-cols-2"
          >
            <div>
              <dt class="font-bold text-ink">Kode janji</dt>
              <dd class="tabular-nums text-mute">{{ appointmentCode(item.appointment.id) }}</dd>
            </div>
            <div>
              <dt class="font-bold text-ink">Dokter</dt>
              <dd class="text-mute">
                {{ item.appointment.doctor?.name ?? `Dokter #${item.appointment.doctor_id}` }}
                <span v-if="item.appointment.doctor?.specialization">
                  · {{ item.appointment.doctor.specialization }}
                </span>
              </dd>
            </div>
            <div>
              <dt class="font-bold text-ink">Keluhan saat booking</dt>
              <dd class="text-mute">{{ item.appointment.reason || '-' }}</dd>
            </div>
            <div v-if="item.appointment.cancel_reason">
              <dt class="font-bold text-ink">Alasan batal</dt>
              <dd class="text-mute">{{ item.appointment.cancel_reason }}</dd>
            </div>
            <template v-if="item.record">
              <div>
                <dt class="font-bold text-ink">Keluhan diperiksa</dt>
                <dd class="text-mute">{{ item.record.complaint }}</dd>
              </div>
              <div>
                <dt class="font-bold text-ink">Diagnosis</dt>
                <dd class="text-mute">{{ item.record.diagnosis }}</dd>
              </div>
              <div class="sm:col-span-2">
                <dt class="font-bold text-ink">Tindakan</dt>
                <dd class="whitespace-pre-line text-mute">{{ item.record.treatment }}</dd>
              </div>
              <div class="sm:col-span-2">
                <dt class="font-bold text-ink">Catatan</dt>
                <dd class="whitespace-pre-line text-mute">{{ item.record.notes || '-' }}</dd>
              </div>
            </template>
            <p v-else class="text-mute sm:col-span-2">Rekam medis belum diisi.</p>
            <div v-if="item.record" class="sm:col-span-2">
              <BaseButton
                variant="secondary"
                size="sm"
                @click="router.push({ name: 'receptionist-resume', params: { appointmentId: item.appointment.id } })"
              >
                Cetak resume
              </BaseButton>
            </div>
          </dl>
        </li>
      </ul>
      <EmptyState
        v-else
        title="Belum ada riwayat"
        description="Janji temu dan rekam medis pasien ini akan muncul di sini."
      />
    </section>

    <BaseInput v-model="search" label="Cari pasien" placeholder="Nama, no. RM, atau telepon" />

    <SkeletonBlock v-if="patients.loading.value" :lines="6" />

    <ErrorState v-else-if="patients.error.value" :message="patients.error.value" @retry="load" />

    <DataTable v-else-if="rows.length" :columns="columns" :rows="rows" caption="Daftar pasien">
      <template #cell-name="{ value }">
        <p class="font-bold">{{ (value as Patient).full_name }}</p>
        <p class="text-xs text-mute">{{ (value as Patient).medical_record_no }}</p>
      </template>
      <template #cell-contact="{ value }">
        <p>{{ (value as Patient).phone }}</p>
        <p class="text-xs text-mute">{{ (value as Patient).birth_date }}</p>
      </template>
      <template #cell-actions="{ value }">
        <div class="flex flex-wrap justify-end gap-1">
          <BaseButton variant="ghost" size="sm" :disabled="saving" @click="startEdit(value as Patient)">Ubah</BaseButton>
          <BaseButton variant="ghost" size="sm" :disabled="saving || history.loading.value" @click="openHistory(value as Patient)">Riwayat</BaseButton>
        </div>
      </template>
    </DataTable>

    <EmptyState
      v-else
      title="Pasien tidak ditemukan"
      description="Ubah kata kunci atau daftarkan pasien baru."
    />

  </section>
</template>
