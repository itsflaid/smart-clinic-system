<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'


import { ApiError } from '@/api/client'
import { clinicApi } from '@/api/clinic'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import DataTable, { type DataTableColumn } from '@/components/ui/DataTable.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue'
import { useApiState } from '@/composables/useApiState'
import { useToastStore } from '@/stores/toast'
import type { Doctor, DoctorSchedule } from '@/types/domain'

const toast = useToastStore()
const doctors = useApiState<Doctor[]>()

const editing = ref<Doctor | null>(null)
const creating = ref(false)
const saving = ref(false)
const fieldErrors = ref<Record<string, string[]>>({})
const scheduleDoctor = ref<Doctor | null>(null)
const scheduleRows = ref<DoctorSchedule[]>([])
const savingSchedule = ref(false)

const form = reactive({ name: '', specialization: '', is_active: true })
const activeModel = computed({
  get: () => String(form.is_active),
  set: (value: string) => {
    form.is_active = value === 'true'
  },
})
const scheduleForm = reactive({ day_of_week: '1', start_time: '08:00', end_time: '12:00' })

const columns: DataTableColumn[] = [
  { key: 'name', label: 'Dokter' },
  { key: 'specialization', label: 'Spesialisasi' },
  { key: 'actions', label: 'Aksi' },
]

const rows = computed<Record<string, unknown>[]>(() =>
  (doctors.data.value ?? []).map((doctor) => ({
    name: doctor,
    specialization: doctor.specialization,
    actions: doctor,
  })),
)

const formOpen = computed(() => creating.value || editing.value !== null)
const days = [
  { value: '1', label: 'Senin' },
  { value: '2', label: 'Selasa' },
  { value: '3', label: 'Rabu' },
  { value: '4', label: 'Kamis' },
  { value: '5', label: 'Jumat' },
  { value: '6', label: 'Sabtu' },
  { value: '7', label: 'Minggu' },
]

function load(): Promise<unknown> {
  return doctors.run(async () => (await clinicApi.doctors()).data.data)
}

function resetForm(): void {
  creating.value = false
  editing.value = null
  fieldErrors.value = {}
  Object.assign(form, { name: '', specialization: '', is_active: true })
}

function startCreate(): void {
  resetForm()
  creating.value = true
}

function startEdit(doctor: Doctor): void {
  resetForm()
  editing.value = doctor
  Object.assign(form, {
    name: doctor.name,
    specialization: doctor.specialization,
    is_active: doctor.is_active,
  })
}

async function save(): Promise<void> {
  if (saving.value) return
  saving.value = true
  fieldErrors.value = {}

  try {
    const payload = { ...form }
    if (editing.value) await clinicApi.updateDoctor(editing.value.id, payload)
    else await clinicApi.createDoctor(payload)
    toast.success('Perubahan disimpan')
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

function openSchedules(doctor: Doctor): void {
  scheduleDoctor.value = doctor
  scheduleRows.value = (doctor.schedules ?? []).map((row) => ({ ...row }))
  fieldErrors.value = {}
}

function addSchedule(): void {
  scheduleRows.value.push({
    day_of_week: Number(scheduleForm.day_of_week),
    start_time: scheduleForm.start_time,
    end_time: scheduleForm.end_time,
  })
}

async function saveSchedules(): Promise<void> {
  if (!scheduleDoctor.value || savingSchedule.value) return
  savingSchedule.value = true
  fieldErrors.value = {}

  try {
    await clinicApi.updateSchedules(scheduleDoctor.value.id, scheduleRows.value)
    toast.success('Perubahan disimpan')
    scheduleDoctor.value = null
    await load()
  } catch (cause) {
    const error = cause as ApiError
    fieldErrors.value = error.errors ?? {}
    toast.error(error.message)
  } finally {
    savingSchedule.value = false
  }
}

onMounted(load)
</script>

<template>
  <section class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="text-2xl font-extrabold tracking-tight text-ink">Dokter</h1>
        <p class="mt-1 text-sm text-mute">Kelola data dokter dan jadwal mingguan.</p>
      </div>
      <BaseButton :disabled="saving || savingSchedule" @click="startCreate">Tambah dokter</BaseButton>
    </div>

    <form v-if="formOpen" class="rounded-card bg-surface p-4 shadow-card" @submit.prevent="save">
      <h2 class="text-lg font-bold text-ink">{{ editing ? 'Ubah dokter' : 'Dokter baru' }}</h2>
      <div class="mt-4 grid gap-4 sm:grid-cols-2">
        <BaseInput v-model="form.name" label="Nama dokter" required :error="fieldErrors.name" />
        <BaseInput v-model="form.specialization" label="Spesialisasi" required :error="fieldErrors.specialization" />
        <BaseSelect
          v-model="activeModel"
          label="Status"
          :options="[
            { value: 'true', label: 'Aktif' },
            { value: 'false', label: 'Nonaktif' },
          ]"
        />
      </div>
      <div class="mt-4 flex gap-2">
        <BaseButton type="submit" :loading="saving">Simpan perubahan</BaseButton>
        <BaseButton variant="secondary" @click="resetForm">Batal</BaseButton>
      </div>
    </form>

    <section v-if="scheduleDoctor" class="rounded-card bg-surface p-4 shadow-card">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-lg font-bold text-ink">Jadwal · {{ scheduleDoctor.name }}</h2>
        <BaseButton variant="ghost" size="sm" @click="scheduleDoctor = null">Tutup</BaseButton>
      </div>

      <div class="mt-4 grid gap-4 sm:grid-cols-4">
        <BaseSelect v-model="scheduleForm.day_of_week" label="Hari" :options="days" />
        <BaseInput v-model="scheduleForm.start_time" label="Mulai" type="time" />
        <BaseInput v-model="scheduleForm.end_time" label="Selesai" type="time" />
        <div class="flex items-end">
          <BaseButton variant="secondary" :disabled="savingSchedule" @click="addSchedule">Tambah blok</BaseButton>
        </div>
      </div>

      <ul v-if="scheduleRows.length" class="mt-4 divide-y divide-line">
        <li
          v-for="(row, index) in scheduleRows"
          :key="index"
          class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm"
        >
          <span class="font-semibold text-ink">
            {{ days.find((day) => Number(day.value) === row.day_of_week)?.label }} ·
            <span class="tabular-nums">{{ row.start_time }}–{{ row.end_time }}</span>
          </span>
          <BaseButton variant="ghost" size="sm" :disabled="savingSchedule" @click="scheduleRows.splice(index, 1)">Hapus</BaseButton>
        </li>
      </ul>
      <p v-else class="mt-4 text-sm text-mute">Belum ada blok jadwal.</p>

      <p v-for="(messages, key) in fieldErrors" :key="key" class="mt-2 text-sm text-danger" role="alert">
        {{ key }}: {{ messages[0] }}
      </p>

      <BaseButton class="mt-4" :loading="savingSchedule" @click="saveSchedules">
        Simpan jadwal
      </BaseButton>
    </section>

    <SkeletonBlock v-if="doctors.loading.value" :lines="6" />

    <ErrorState v-else-if="doctors.error.value" :message="doctors.error.value" @retry="load" />

    <DataTable v-else-if="rows.length" :columns="columns" :rows="rows" caption="Daftar dokter">
      <template #cell-name="{ value }">
        <p class="font-bold">{{ (value as Doctor).name }}</p>
        <p v-if="!(value as Doctor).is_active" class="text-xs text-mute">Nonaktif</p>
      </template>
      <template #cell-actions="{ value }">
        <div class="flex flex-wrap justify-end gap-1">
          <BaseButton variant="ghost" size="sm" :disabled="saving || savingSchedule" @click="startEdit(value as Doctor)">Ubah</BaseButton>
          <BaseButton variant="ghost" size="sm" :disabled="saving || savingSchedule" @click="openSchedules(value as Doctor)">Jadwal</BaseButton>
        </div>
      </template>
    </DataTable>

    <EmptyState
      v-else
      title="Belum ada dokter aktif"
      description="Tambahkan dokter baru untuk mulai menyusun jadwal."
    />
  </section>
</template>
