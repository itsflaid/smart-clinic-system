<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { CalendarPlus, Users } from 'lucide-vue-next'
import { useRouter } from 'vue-router'

import { clinicApi } from '@/api/clinic'
import BaseButton from '@/components/ui/BaseButton.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue'
import StatusBadge from '@/components/ui/StatusBadge.vue'
import { useApiState } from '@/composables/useApiState'
import type { Appointment, AppointmentStatus, Doctor } from '@/types/domain'
import { formatTime, todayAtClinic } from '@/utils/format'

const router = useRouter()
const appointments = useApiState<Appointment[]>()
const doctors = useApiState<Doctor[]>()

const stats = computed(() => {
  const items = appointments.data.value ?? []
  const count = (status: AppointmentStatus) => items.filter((item) => item.status === status).length
  return [
    { label: 'Janji hari ini', value: items.length, tone: 'text-primary' },
    { label: 'Selesai', value: count('COMPLETED'), tone: 'text-status-done' },
    { label: 'Dibatalkan', value: count('CANCELLED'), tone: 'text-status-cancel' },
    { label: 'Tidak hadir', value: count('NO_SHOW'), tone: 'text-status-noshow' },
  ]
})

const schedule = computed(() =>
  [...(appointments.data.value ?? [])]
    .sort((a, b) => a.slot_start.localeCompare(b.slot_start))
    .reduce<Record<number, Appointment[]>>((groups, item) => {
      ;(groups[item.doctor_id] ??= []).push(item)
      return groups
    }, {}),
)

function doctorName(id: number): string {
  return doctors.data.value?.find((doctor) => doctor.id === id)?.name ?? `Dokter #${id}`
}

function load(): Promise<unknown> {
  return Promise.all([
    appointments.run(async () => (await clinicApi.appointments({ date: todayAtClinic() })).data.data),
    doctors.run(async () => (await clinicApi.doctors()).data.data),
  ])
}

onMounted(load)
</script>

<template>
  <section class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="text-2xl font-extrabold tracking-tight text-ink">Dashboard</h1>
        <p class="mt-1 text-sm text-mute">Ringkasan jadwal hari ini, {{ todayAtClinic() }} (WITA).</p>
      </div>
      <div class="flex flex-wrap gap-2">
        <BaseButton variant="secondary" @click="router.push({ name: 'receptionist-patients' })">
          <Users class="size-5" aria-hidden="true" />
          Pasien
        </BaseButton>
        <BaseButton @click="router.push({ name: 'receptionist-new-appointment' })">
          <CalendarPlus class="size-5" aria-hidden="true" />
          Buat janji
        </BaseButton>
      </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
      <template v-if="appointments.loading.value">
        <SkeletonBlock v-for="index in 4" :key="index" :lines="2" />
      </template>
      <template v-else>
        <div
          v-for="item in stats"
          :key="item.label"
          class="rounded-card bg-surface p-4 shadow-card"
        >
          <p class="text-sm text-mute">{{ item.label }}</p>
          <p class="mt-1 text-3xl font-extrabold tabular-nums" :class="item.tone">{{ item.value }}</p>
        </div>
      </template>
    </div>

    <section aria-labelledby="jadwal-hari-ini">
      <h2 id="jadwal-hari-ini" class="mb-3 text-lg font-bold text-ink">Jadwal hari ini per dokter</h2>

      <SkeletonBlock v-if="appointments.loading.value || doctors.loading.value" :lines="6" />

      <ErrorState
        v-else-if="appointments.error.value || doctors.error.value"
        :message="appointments.error.value ?? doctors.error.value ?? 'Data belum bisa dimuat.'"
        @retry="load"
      />

      <div v-else-if="Object.keys(schedule).length" class="grid gap-4 lg:grid-cols-2">
        <div
          v-for="(items, doctorId) in schedule"
          :key="doctorId"
          class="rounded-card bg-surface p-4 shadow-card"
        >
          <h3 class="text-base font-bold text-ink">{{ doctorName(Number(doctorId)) }}</h3>
          <ul class="mt-3 divide-y divide-line">
            <li v-for="item in items" :key="item.id" class="flex items-center justify-between gap-3 py-2">
              <div class="min-w-0">
                <p class="font-bold tabular-nums text-ink">{{ formatTime(item.slot_start) }} WITA</p>
                <p class="truncate text-sm text-mute">
                  {{ item.patient?.full_name ?? `Pasien #${item.patient_id}` }}
                </p>
              </div>
              <StatusBadge :status="item.status" />
            </li>
          </ul>
        </div>
      </div>

      <EmptyState
        v-else
        title="Belum ada janji hari ini"
        description="Buat janji atas nama pasien untuk mengisi jadwal."
      >
        <template #action>
          <BaseButton @click="router.push({ name: 'receptionist-new-appointment' })">
            Buat janji
          </BaseButton>
        </template>
      </EmptyState>
    </section>
  </section>
</template>
