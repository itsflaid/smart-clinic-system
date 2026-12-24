<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { CalendarPlus, Users } from 'lucide-vue-next'
import { useRouter } from 'vue-router'

import { ApiError } from '@/api/client'
import { clinicApi } from '@/api/clinic'
import BaseButton from '@/components/ui/BaseButton.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue'
import StatusBadge from '@/components/ui/StatusBadge.vue'
import { useApiState } from '@/composables/useApiState'
import { useToastStore } from '@/stores/toast'
import type { Appointment, Doctor } from '@/types/domain'
import { buildDoctorCards, dayLabel, sourceLabel, summarizeDashboard } from '@/utils/dashboard'
import { appointmentCode, formatTime, todayAtClinic } from '@/utils/format'

/** Daftar "perlu ditindak" dan "mendatang" dibatasi agar dashboard tetap ringkas. */
const LIST_LIMIT = 5

const router = useRouter()
const toast = useToastStore()
const todayList = useApiState<Appointment[]>()
const booked = useApiState<Appointment[]>()
const doctors = useApiState<Doctor[]>()

// Jam dinding untuk "perlu ditindak" / "berikutnya"; diperbarui tiap menit tanpa reload data.
const now = ref(new Date())
let ticker: ReturnType<typeof setInterval> | undefined
const busyId = ref<number | null>(null)

const summary = computed(() =>
  summarizeDashboard(todayList.data.value ?? [], booked.data.value ?? [], now.value),
)
const doctorCards = computed(() =>
  buildDoctorCards(doctors.data.value ?? [], todayList.data.value ?? [], now.value),
)

const stats = computed(() => [
  {
    label: 'Janji hari ini',
    value: summary.value.activeToday,
    hint: `${summary.value.cancelledToday} dibatalkan · ${summary.value.noShowToday} tidak hadir`,
    extraHint: `${summary.value.viaPatientToday} via pasien · ${summary.value.viaReceptionistToday} via resepsionis`,
    tone: 'text-primary',
  },
  {
    label: 'Selesai',
    value: summary.value.completedToday,
    hint: 'hari ini',
    tone: 'text-status-done',
  },
  {
    label: 'Mendatang',
    value: summary.value.upcoming.length,
    hint: `${summary.value.upcomingToday} sisa hari ini`,
    tone: 'text-status-booked',
  },
  {
    label: 'Perlu ditindak',
    value: summary.value.overdue.length,
    hint: 'jam lewat, belum selesai / tidak hadir',
    tone: summary.value.overdue.length ? 'text-warn' : 'text-mute',
  },
])

const loading = computed(
  () =>
    (todayList.loading.value || booked.loading.value || doctors.loading.value) &&
    !todayList.data.value,
)
const error = computed(
  () => todayList.error.value ?? booked.error.value ?? doctors.error.value,
)

function patientName(item: Appointment): string {
  return item.patient?.full_name ?? `Pasien #${item.patient_id}`
}

function doctorLabel(item: Appointment): string {
  return item.doctor?.name ?? `Dokter #${item.doctor_id}`
}

function load(): Promise<unknown> {
  now.value = new Date()
  return Promise.all([
    todayList.run(
      async () => (await clinicApi.appointments({ date: todayAtClinic(now.value) })).data.data,
    ),
    booked.run(async () => (await clinicApi.appointments({ status: 'BOOKED' })).data.data),
    doctors.run(async () => (await clinicApi.doctors()).data.data),
  ])
}

async function act(item: Appointment, action: 'complete' | 'no-show'): Promise<void> {
  if (busyId.value !== null) return
  busyId.value = item.id

  try {
    if (action === 'complete') await clinicApi.complete(item.id)
    else await clinicApi.noShow(item.id)
    toast.success(action === 'complete' ? 'Ditandai selesai' : 'Ditandai tidak hadir')
    await load()
  } catch (cause) {
    toast.error((cause as ApiError).message)
  } finally {
    busyId.value = null
  }
}

onMounted(() => {
  void load()
  ticker = setInterval(() => {
    now.value = new Date()
  }, 60_000)
})

onUnmounted(() => {
  if (ticker) clearInterval(ticker)
})
</script>

<template>
  <section class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="text-2xl font-extrabold tracking-tight text-ink">Dashboard</h1>
        <p class="mt-1 text-sm text-mute">Ringkasan klinik, {{ todayAtClinic(now) }} (WITA).</p>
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

    <ErrorState v-if="error && !todayList.data.value" :message="error" @retry="load" />

    <template v-else>
      <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <template v-if="loading">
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
            <p class="mt-1 text-xs text-mute">{{ item.hint }}</p>
            <p v-if="item.extraHint" class="mt-1 text-xs text-mute">{{ item.extraHint }}</p>
          </div>
        </template>
      </div>

      <SkeletonBlock v-if="loading" :lines="6" />

      <template v-else>
        <section class="rounded-card bg-soft p-4" aria-labelledby="pasien-berikutnya">
          <h2 id="pasien-berikutnya" class="text-lg font-bold text-ink">Pasien berikutnya</h2>
          <div
            v-if="summary.next"
            class="mt-2 flex flex-wrap items-center justify-between gap-3"
          >
            <div class="min-w-0">
              <p class="text-2xl font-extrabold tabular-nums text-primary">
                {{ formatTime(summary.next.slot_start) }}
                <span class="text-sm font-normal text-mute">
                  WITA · {{ dayLabel(summary.next.slot_start, now) }}
                </span>
              </p>
              <p class="truncate font-bold text-ink">
                {{ patientName(summary.next) }}
                <span v-if="summary.next.patient?.medical_record_no" class="text-sm font-normal text-mute">
                  {{ summary.next.patient.medical_record_no }}
                </span>
              </p>
              <p class="text-sm text-mute">
                {{ doctorLabel(summary.next) }} · {{ appointmentCode(summary.next.id) }}
              </p>
            </div>
            <StatusBadge :status="summary.next.status" />
          </div>
          <p v-else class="mt-1 text-sm text-mute">Belum ada janji mendatang.</p>
        </section>

        <section v-if="summary.overdue.length" aria-labelledby="perlu-ditindak">
          <h2 id="perlu-ditindak" class="mb-3 text-lg font-bold text-ink">
            Perlu ditindak
            <span class="text-sm font-normal text-mute">jam sudah lewat, status masih Dipesan</span>
          </h2>
          <ul class="divide-y divide-line rounded-card bg-surface px-4 shadow-card">
            <li
              v-for="item in summary.overdue.slice(0, LIST_LIMIT)"
              :key="item.id"
              class="flex flex-wrap items-center justify-between gap-3 py-3"
            >
              <div class="min-w-0">
                <p class="font-bold tabular-nums text-ink">
                  {{ formatTime(item.slot_start) }} WITA
                  <span class="text-sm font-normal text-mute">· {{ dayLabel(item.slot_start, now) }}</span>
                </p>
                <p class="truncate text-sm text-mute">
                  {{ patientName(item) }} · {{ doctorLabel(item) }} · {{ appointmentCode(item.id) }}
                </p>
              </div>
              <div class="flex gap-1">
                <BaseButton
                  variant="ghost"
                  size="sm"
                  :disabled="busyId !== null"
                  :loading="busyId === item.id"
                  @click="act(item, 'complete')"
                >
                  Tandai selesai
                </BaseButton>
                <BaseButton
                  variant="ghost"
                  size="sm"
                  :disabled="busyId !== null"
                  @click="act(item, 'no-show')"
                >
                  Tidak hadir
                </BaseButton>
              </div>
            </li>
          </ul>
          <p v-if="summary.overdue.length > LIST_LIMIT" class="mt-2 text-sm text-mute">
            +{{ summary.overdue.length - LIST_LIMIT }} lainnya di halaman Janji temu.
          </p>
        </section>

        <section aria-labelledby="janji-mendatang">
          <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h2 id="janji-mendatang" class="text-lg font-bold text-ink">Janji mendatang</h2>
            <BaseButton
              variant="ghost"
              size="sm"
              @click="router.push({ name: 'receptionist-appointments' })"
            >
              Lihat semua janji
            </BaseButton>
          </div>
          <ul
            v-if="summary.upcoming.length"
            class="divide-y divide-line rounded-card bg-surface px-4 shadow-card"
          >
            <li
              v-for="item in summary.upcoming.slice(0, LIST_LIMIT)"
              :key="item.id"
              class="flex items-center justify-between gap-3 py-3"
            >
              <div class="min-w-0">
                <p class="font-bold tabular-nums text-ink">
                  {{ dayLabel(item.slot_start, now) }}, {{ formatTime(item.slot_start) }} WITA
                </p>
                <p class="truncate text-sm text-mute">
                  {{ patientName(item) }}
                  <span v-if="sourceLabel(item)" class="text-xs">· {{ sourceLabel(item) }}</span>
                  · {{ doctorLabel(item) }} · {{ appointmentCode(item.id) }}
                </p>
              </div>
              <StatusBadge :status="item.status" />
            </li>
          </ul>
          <EmptyState
            v-else
            title="Belum ada janji mendatang"
            description="Janji yang dibuat pasien maupun resepsionis akan muncul di sini."
          />
        </section>

        <section aria-labelledby="jadwal-hari-ini">
          <h2 id="jadwal-hari-ini" class="mb-3 text-lg font-bold text-ink">Jadwal hari ini per dokter</h2>

          <div v-if="doctorCards.length" class="grid gap-4 lg:grid-cols-2">
            <div
              v-for="card in doctorCards"
              :key="card.doctorId"
              class="rounded-card bg-surface p-4 shadow-card"
            >
              <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h3 class="text-base font-bold text-ink">
                  {{ card.name }}
                  <span v-if="card.specialization" class="text-sm font-normal text-mute">
                    · {{ card.specialization }}
                  </span>
                </h3>
                <p class="text-sm font-semibold tabular-nums text-primary">
                  {{ card.capacity ? `${card.activeCount}/${card.capacity} slot terisi` : `${card.activeCount} janji` }}
                </p>
              </div>
              <ul v-if="card.appointments.length" class="mt-3 divide-y divide-line">
                <li
                  v-for="item in card.appointments"
                  :key="item.id"
                  class="flex items-center justify-between gap-3 py-2"
                >
                  <div class="min-w-0">
                    <p class="font-bold tabular-nums text-ink">{{ formatTime(item.slot_start) }} WITA</p>
                    <p class="truncate text-sm text-mute">
                      {{ patientName(item) }} · {{ appointmentCode(item.id) }}
                      <span v-if="sourceLabel(item)" class="text-xs">· {{ sourceLabel(item) }}</span>
                    </p>
                  </div>
                  <StatusBadge :status="item.status" />
                </li>
              </ul>
              <p v-else class="mt-3 text-sm text-mute">Belum ada janji hari ini.</p>
            </div>
          </div>

          <EmptyState
            v-else
            title="Tidak ada dokter yang praktik hari ini"
            description="Atur jadwal mingguan dokter di menu Dokter."
          >
            <template #action>
              <BaseButton @click="router.push({ name: 'receptionist-doctors' })">Buka menu Dokter</BaseButton>
            </template>
          </EmptyState>
        </section>
      </template>
    </template>
  </section>
</template>
