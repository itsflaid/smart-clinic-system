<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'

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
import { useApiState } from '@/composables/useApiState'
import { useToastStore } from '@/stores/toast'
import type { MedicalRecord, Patient } from '@/types/domain'
import { formatDateLong } from '@/utils/format'

const toast = useToastStore()
const patients = useApiState<Patient[]>()
const history = useApiState<MedicalRecord[]>()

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

function openHistory(patient: Patient): void {
  historyPatient.value = patient
  history.run(async () => (await clinicApi.patientHistory(patient.id)).data.data)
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
          <BaseButton variant="ghost" size="sm" :disabled="saving" @click="openHistory(value as Patient)">Riwayat</BaseButton>
        </div>
      </template>
    </DataTable>

    <EmptyState
      v-else
      title="Pasien tidak ditemukan"
      description="Ubah kata kunci atau daftarkan pasien baru."
    />

    <section v-if="historyPatient" class="rounded-card bg-surface p-4 shadow-card">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-lg font-bold text-ink">Riwayat · {{ historyPatient.full_name }}</h2>
        <BaseButton variant="ghost" size="sm" @click="historyPatient = null">Tutup</BaseButton>
      </div>

      <SkeletonBlock v-if="history.loading.value" :lines="4" />
      <ErrorState
        v-else-if="history.error.value"
        :message="history.error.value"
        @retry="openHistory(historyPatient)"
      />
      <ul v-else-if="history.data.value?.length" class="mt-3 divide-y divide-line">
        <li v-for="item in history.data.value" :key="item.id" class="py-3">
          <p class="text-sm font-bold text-ink">
            {{ item.appointment ? formatDateLong(item.appointment.slot_start) : `Rekam #${item.id}` }}
          </p>
          <p class="text-sm text-mute">Diagnosis: {{ item.diagnosis }}</p>
          <p class="text-sm text-mute">Tindakan: {{ item.treatment }}</p>
        </li>
      </ul>
      <EmptyState v-else title="Belum ada rekam medis" description="Riwayat akan muncul setelah janji selesai dan dicatat." />
    </section>
  </section>
</template>
