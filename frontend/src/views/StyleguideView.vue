<script setup lang="ts">
import { ref } from 'vue'

import AppointmentCard from '@/components/AppointmentCard.vue'
import DayStrip from '@/components/DayStrip.vue'
import DoctorCard from '@/components/DoctorCard.vue'
import SlotPicker from '@/components/SlotPicker.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseTextarea from '@/components/ui/BaseTextarea.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import DataTable from '@/components/ui/DataTable.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import Skeleton from '@/components/ui/SkeletonBlock.vue'
import StatusBadge from '@/components/ui/StatusBadge.vue'
import { useToastStore } from '@/stores/toast'
import type { AppointmentStatus, Doctor } from '@/types/domain'

const toast = useToastStore()

const COLORS = [
  'canvas',
  'surface',
  'ink',
  'mute',
  'line',
  'line-strong',
  'primary',
  'primary-hover',
  'on-primary',
  'soft',
  'warn',
  'danger',
  'status-booked',
  'status-done',
  'status-cancel',
  'status-noshow',
] as const

// Class ditulis eksplisit agar terdeteksi oleh pemindai Tailwind (bukan string dinamis).
const COLOR_CLASSES: Record<(typeof COLORS)[number], string> = {
  canvas: 'bg-canvas',
  surface: 'bg-surface',
  ink: 'bg-ink',
  mute: 'bg-mute',
  line: 'bg-line',
  'line-strong': 'bg-line-strong',
  primary: 'bg-primary',
  'primary-hover': 'bg-primary-hover',
  'on-primary': 'bg-on-primary',
  soft: 'bg-soft',
  warn: 'bg-warn',
  danger: 'bg-danger',
  'status-booked': 'bg-status-booked',
  'status-done': 'bg-status-done',
  'status-cancel': 'bg-status-cancel',
  'status-noshow': 'bg-status-noshow',
}

const STATUSES: AppointmentStatus[] = ['BOOKED', 'COMPLETED', 'CANCELLED', 'NO_SHOW']

const doctor: Doctor = {
  id: 1,
  name: 'dr. Alya Pratama',
  specialization: 'Penyakit Dalam',
  is_active: true,
  schedules: [{ day_of_week: new Date().getDay() || 7, start_time: '08:00', end_time: '12:00' }],
}

const days = [
  { date: '2026-12-01', weekday: 'Sen', dayNumber: '1', hasSchedule: true },
  { date: '2026-12-02', weekday: 'Sel', dayNumber: '2', hasSchedule: true },
  { date: '2026-12-03', weekday: 'Rab', dayNumber: '3', hasSchedule: false },
  { date: '2026-12-04', weekday: 'Kam', dayNumber: '4', hasSchedule: true },
  { date: '2026-12-05', weekday: 'Jum', dayNumber: '5', hasSchedule: true },
  { date: '2026-12-06', weekday: 'Sab', dayNumber: '6', hasSchedule: true },
  { date: '2026-12-07', weekday: 'Min', dayNumber: '7', hasSchedule: false },
]

const slots = [
  { start: '2026-12-02T01:00:00Z', end: '2026-12-02T01:30:00Z', is_available: true },
  { start: '2026-12-02T01:30:00Z', end: '2026-12-02T02:00:00Z', is_available: false },
  { start: '2026-12-02T02:00:00Z', end: '2026-12-02T02:30:00Z', is_available: true },
]

const selectedDay = ref('2026-12-02')
const selectedSlot = ref<string | null>('2026-12-02T01:00:00Z')
const name = ref('')
const topic = ref('umum')
const notes = ref('')
const dialogOpen = ref(false)
const dialogDone = ref(false)

const columns = [
  { key: 'time', label: 'Jam' },
  { key: 'patient', label: 'Pasien' },
  { key: 'status', label: 'Status' },
]
const rows = [
  { time: '09:00', patient: 'Budi Santoso', status: 'Dipesan' },
  { time: '10:00', patient: 'Rizky Pratama', status: 'Selesai' },
]
</script>

<template>
  <main class="mx-auto max-w-6xl p-4 md:p-6">
    <header class="mb-6">
      <h1 class="text-2xl font-extrabold tracking-tight text-ink">Styleguide Soft Friendly</h1>
      <p class="mt-1 text-sm text-mute">
        Sampel token dan seluruh komponen beserta state-nya. Acuan: DESIGN.md.
      </p>
    </header>

    <section class="mb-6 rounded-card bg-surface p-4 shadow-card">
      <h2 class="mb-3 text-lg font-bold">Warna</h2>
      <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-8">
        <div v-for="color in COLORS" :key="color" class="text-xs text-mute">
          <div class="mb-1 h-10 rounded-control border border-line" :class="COLOR_CLASSES[color]" />
          {{ color }}
        </div>
      </div>
    </section>

    <section class="mb-6 grid gap-4 md:grid-cols-2">
      <div class="rounded-card bg-surface p-4 shadow-card">
        <h2 class="mb-3 text-lg font-bold">Tipografi</h2>
        <p class="text-2xl font-extrabold">Judul halaman — Nunito 800</p>
        <p class="mt-2 text-lg font-bold">Judul seksi — 700</p>
        <p class="mt-2 text-base">Teks isi — 15/24, maksimal ±70 karakter per baris.</p>
        <p class="mt-2 text-sm text-mute">Teks bantu — 13/20</p>
        <p class="mt-2 text-xs font-bold">Badge — 12/16</p>
        <p class="mt-2 text-2xl font-extrabold tabular-nums">28 — angka statistik</p>
      </div>
      <div class="rounded-card bg-surface p-4 shadow-card">
        <h2 class="mb-3 text-lg font-bold">Bentuk dan bayangan</h2>
        <div class="flex flex-wrap gap-3">
          <div class="rounded-card border border-line bg-canvas p-4 shadow-card">radius-card</div>
          <div class="rounded-control border border-line-strong bg-canvas p-4">radius-control</div>
          <span class="rounded-full bg-soft px-3 py-1 text-xs font-bold text-primary">chip</span>
        </div>
      </div>
    </section>

    <section class="mb-6 rounded-card bg-surface p-4 shadow-card">
      <h2 class="mb-3 text-lg font-bold">BaseButton</h2>
      <div class="flex flex-wrap items-center gap-3">
        <BaseButton>Primary</BaseButton>
        <BaseButton variant="secondary">Secondary</BaseButton>
        <BaseButton variant="ghost">Ghost</BaseButton>
        <BaseButton variant="danger">Danger</BaseButton>
        <BaseButton size="sm">Kecil</BaseButton>
        <BaseButton loading>Memuat</BaseButton>
        <BaseButton disabled>Nonaktif</BaseButton>
      </div>
    </section>

    <section class="mb-6 grid gap-4 md:grid-cols-3">
      <BaseInput v-model="name" label="Nama lengkap" help="Sesuai identitas." required />
      <BaseInput label="Email" model-value="pasien@clinic.test" error="Email sudah terdaftar." />
      <BaseInput label="Telepon" model-value="08123456789" disabled />
      <BaseSelect
        v-model="topic"
        label="Pilih topik"
        :options="[
          { value: 'umum', label: 'Umum' },
          { value: 'gigi', label: 'Gigi' },
        ]"
      />
      <BaseSelect label="Dengan error" model-value="" placeholder="Pilih satu" error="Wajib dipilih." :options="[]" />
      <BaseTextarea v-model="notes" label="Catatan" placeholder="Tulis catatan singkat…" />
    </section>

    <section class="mb-6 grid gap-4 md:grid-cols-2">
      <div class="rounded-card bg-surface p-4 shadow-card">
        <h2 class="mb-3 text-lg font-bold">StatusBadge</h2>
        <div class="flex flex-wrap gap-2">
          <StatusBadge v-for="status in STATUSES" :key="status" :status="status" />
        </div>
      </div>
      <div class="rounded-card bg-surface p-4 shadow-card">
        <h2 class="mb-3 text-lg font-bold">ToastHost</h2>
        <div class="flex flex-wrap gap-2">
          <BaseButton size="sm" variant="secondary" @click="toast.success('Perubahan disimpan')">Success</BaseButton>
          <BaseButton size="sm" variant="secondary" @click="toast.info('Jadwal dimuat ulang')">Info</BaseButton>
          <BaseButton size="sm" variant="secondary" @click="toast.warning('Slot baru saja diambil')">Warning</BaseButton>
          <BaseButton size="sm" variant="secondary" @click="toast.error('Tidak dapat terhubung')">Error</BaseButton>
        </div>
      </div>
    </section>

    <section class="mb-6 grid gap-4 md:grid-cols-2">
      <div>
        <h2 class="mb-3 text-lg font-bold">DoctorCard</h2>
        <DoctorCard :doctor="doctor" />
      </div>
      <div>
        <h2 class="mb-3 text-lg font-bold">AppointmentCard</h2>
        <AppointmentCard
          :appointment="{
            id: 1,
            doctor_id: doctor.id,
            patient_id: 1,
            booked_by: 1,
            slot_start: '2026-12-02T01:00:00Z',
            slot_end: '2026-12-02T01:30:00Z',
            status: 'BOOKED',
            reason: 'Kontrol rutin',
            doctor: { id: 1, name: doctor.name, specialization: doctor.specialization },
          }"
        />
      </div>
    </section>

    <section class="mb-6 rounded-card bg-surface p-4 shadow-card">
      <h2 class="mb-3 text-lg font-bold">DayStrip &amp; SlotPicker</h2>
      <DayStrip v-model="selectedDay" :days="days" />
      <div class="mt-4">
        <SlotPicker v-model="selectedSlot" :slots="slots" />
      </div>
      <p class="mt-2 text-sm text-mute">Terpilih: {{ selectedDay }} · {{ selectedSlot }}</p>
    </section>

    <section class="mb-6 rounded-card bg-surface p-4 shadow-card">
      <h2 class="mb-3 text-lg font-bold">DataTable</h2>
      <DataTable :columns="columns" :rows="rows" caption="Contoh jadwal hari ini" />
    </section>

    <section class="mb-6 grid gap-4 md:grid-cols-3">
      <div>
        <h2 class="mb-3 text-lg font-bold">Skeleton</h2>
        <div class="rounded-card bg-surface p-4 shadow-card"><Skeleton :lines="3" /></div>
      </div>
      <EmptyState title="Belum ada janji" description="Buat janji pertama Anda." />
      <ErrorState message="Server sedang sibuk. Coba lagi sebentar." @retry="toast.info('Muat ulang')" />
    </section>

    <section class="rounded-card bg-surface p-4 shadow-card">
      <h2 class="mb-3 text-lg font-bold">ConfirmDialog</h2>
      <BaseButton variant="danger" @click="dialogOpen = true">Batalkan janji</BaseButton>
      <p v-if="dialogDone" class="mt-2 text-sm text-primary">Dialog dikonfirmasi.</p>
      <ConfirmDialog
        :open="dialogOpen"
        title="Batalkan janji?"
        description="Slot yang dibatalkan akan tersedia kembali untuk pasien lain."
        confirm-label="Batalkan janji"
        danger
        @cancel="dialogOpen = false"
        @confirm="dialogOpen = false; dialogDone = true"
      />
    </section>
  </main>
</template>
