<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { Download, Printer } from 'lucide-vue-next'

import { clinicApi } from '@/api/clinic'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue'
import { useApiState } from '@/composables/useApiState'
import type { Appointment, Patient } from '@/types/domain'
import { formatDateShort, todayAtClinic } from '@/utils/format'
import {
  downloadCsv,
  periodRange,
  REPORT_HEADERS,
  reportRows,
  STATUS_LABELS,
  summarizeReport,
  type ReportPeriod,
} from '@/utils/report'

const PERIODS = [
  { value: 'day', label: 'Harian' },
  { value: 'week', label: 'Mingguan' },
  { value: 'month', label: 'Bulanan' },
]

const period = ref<ReportPeriod>('day')
const anchor = ref(todayAtClinic())
const report = useApiState<{ appointments: Appointment[]; patients: Patient[] }>()

const range = computed(() => periodRange(period.value, anchor.value || todayAtClinic()))
const rangeLabel = computed(() => {
  const { from, to } = range.value
  return from === to ? formatDateShort(from) : `${formatDateShort(from)} - ${formatDateShort(to)}`
})
const summary = computed(() =>
  summarizeReport(report.data.value?.appointments ?? [], report.data.value?.patients ?? [], range.value),
)
const rows = computed(() => reportRows(report.data.value?.appointments ?? []))
const stats = computed(() => [
  { label: 'Total janji', value: summary.value.total },
  ...Object.entries(STATUS_LABELS).map(([status, label]) => ({
    label,
    value: summary.value.byStatus[status as keyof typeof STATUS_LABELS],
  })),
  { label: 'Pasien baru', value: summary.value.newPatients },
  { label: 'Via pasien', value: summary.value.viaPatient },
  { label: 'Via resepsionis', value: summary.value.viaReceptionist },
])

// Ganti periode dengan cepat bisa membuat respons lama datang belakangan.
let latest = 0

function load(): Promise<unknown> {
  const request = ++latest
  const { from, to } = range.value
  return report.run(async () => {
    const [appointments, patients] = await Promise.all([
      clinicApi.appointments({ from, to }),
      clinicApi.patients(),
    ])
    if (request !== latest) return report.data.value ?? { appointments: [], patients: [] }
    return { appointments: appointments.data.data, patients: patients.data.data }
  })
}

function exportCsv(): void {
  downloadCsv(`laporan-${range.value.from}_${range.value.to}.csv`, [REPORT_HEADERS, ...rows.value])
}

function print(): void {
  window.print()
}

watch(range, (next, previous) => {
  if (next.from !== previous.from || next.to !== previous.to) void load()
})

onMounted(load)
</script>

<template>
  <section class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="text-2xl font-extrabold tracking-tight text-ink">Laporan</h1>
        <p class="mt-1 text-sm text-mute">Periode {{ rangeLabel }} (WITA).</p>
      </div>
      <div class="flex flex-wrap gap-2 print:hidden">
        <BaseButton variant="secondary" :disabled="!rows.length || report.loading.value" @click="exportCsv">
          <Download class="size-5" aria-hidden="true" />
          Unduh CSV
        </BaseButton>
        <BaseButton :disabled="report.loading.value" @click="print">
          <Printer class="size-5" aria-hidden="true" />
          Cetak / PDF
        </BaseButton>
      </div>
    </div>

    <div class="grid gap-4 rounded-card bg-surface p-4 shadow-card sm:grid-cols-2 print:hidden">
      <BaseSelect v-model="period" label="Jenis laporan" :options="PERIODS" />
      <BaseInput v-model="anchor" label="Tanggal acuan" type="date" />
    </div>

    <SkeletonBlock v-if="report.loading.value" :lines="6" />

    <ErrorState v-else-if="report.error.value" :message="report.error.value" @retry="load" />

    <template v-else>
      <dl class="grid grid-cols-2 gap-4 sm:grid-cols-4">
        <div v-for="item in stats" :key="item.label" class="rounded-card border border-line bg-surface p-4">
          <dt class="text-sm text-mute">{{ item.label }}</dt>
          <dd class="text-2xl font-extrabold tabular-nums text-ink">{{ item.value }}</dd>
        </div>
      </dl>

      <div v-if="summary.byDoctor.length" class="rounded-card border border-line bg-surface p-4">
        <h2 class="text-lg font-bold text-ink">Per dokter</h2>
        <ul class="mt-2 divide-y divide-line">
          <li v-for="doctor in summary.byDoctor" :key="doctor.name" class="flex justify-between py-2 text-sm">
            <span>{{ doctor.name }}</span>
            <span class="font-bold tabular-nums">{{ doctor.total }}</span>
          </li>
        </ul>
      </div>

      <div v-if="rows.length" class="overflow-x-auto rounded-card border border-line bg-surface print:overflow-visible">
        <table class="w-full text-left text-sm print:text-xs">
          <caption class="sr-only">Daftar janji pada periode laporan</caption>
          <thead class="bg-soft">
            <tr>
              <th v-for="header in REPORT_HEADERS" :key="header" scope="col" class="p-2 font-bold">
                {{ header }}
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in rows" :key="row[0]" class="break-inside-avoid border-t border-line">
              <td v-for="(cell, index) in row" :key="index" class="p-2 tabular-nums">{{ cell }}</td>
            </tr>
          </tbody>
        </table>
      </div>

      <EmptyState v-else title="Belum ada janji" description="Tidak ada janji pada periode ini." />
    </template>
  </section>
</template>
