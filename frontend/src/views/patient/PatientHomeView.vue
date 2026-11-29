<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { CalendarPlus, Stethoscope } from 'lucide-vue-next'
import { useRouter } from 'vue-router'

import { clinicApi } from '@/api/clinic'
import AppointmentCard from '@/components/AppointmentCard.vue'
import DoctorCard from '@/components/DoctorCard.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue'
import { useApiState } from '@/composables/useApiState'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import { practicingToday } from '@/utils/format'
import type { Appointment, Doctor } from '@/types/domain'

const auth = useAuthStore()
const toast = useToastStore()
const router = useRouter()

const upcoming = useApiState<Appointment[]>()
const doctors = useApiState<Doctor[]>()

const nextAppointment = computed(() => {
  const now = Date.now()
  return (upcoming.data.value ?? [])
    .filter((item) => item.status === 'BOOKED' && new Date(item.slot_start).getTime() > now)
    .sort((a, b) => a.slot_start.localeCompare(b.slot_start))[0]
})

const todayDoctors = computed(() =>
  (doctors.data.value ?? []).filter((doctor) => practicingToday(doctor)),
)

const greeting = computed(() => auth.user?.name?.split(' ')[0] ?? 'Pasien')

async function load(): Promise<void> {
  await Promise.all([
    upcoming.run(async () => (await clinicApi.appointments()).data.data),
    doctors.run(async () => (await clinicApi.doctors()).data.data),
  ])
}

function chooseDoctor(doctor: Doctor): void {
  void router.push({ name: 'patient-booking', params: { doctorId: doctor.id } })
}

function showMedicalRecord(): void {
  toast.info('Buka menu Janji untuk melihat rekam medis setelah janji selesai.')
}

onMounted(load)
</script>

<template>
  <section class="space-y-8">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="text-2xl font-extrabold tracking-tight text-ink">Halo, {{ greeting }}</h1>
        <p class="mt-1 text-sm text-mute">Kelola janji dan pilih dokter dengan tenang.</p>
      </div>
      <BaseButton @click="router.push({ name: 'patient-doctors' })">
        <CalendarPlus class="size-5" aria-hidden="true" />
        Buat janji
      </BaseButton>
    </div>

    <section aria-labelledby="janji-terdekat">
      <h2 id="janji-terdekat" class="mb-3 text-lg font-bold text-ink">Janji terdekat</h2>

      <SkeletonBlock v-if="upcoming.loading.value" :lines="4" />

      <ErrorState
        v-else-if="upcoming.error.value"
        :message="upcoming.error.value"
        @retry="load"
      />

      <AppointmentCard v-else-if="nextAppointment" :appointment="nextAppointment">
        <template #actions>
          <BaseButton variant="secondary" size="sm" @click="showMedicalRecord">
            Lihat detail janji
          </BaseButton>
        </template>
      </AppointmentCard>

      <EmptyState
        v-else
        title="Belum ada janji mendatang"
        description="Pilih dokter dan slot yang sesuai untuk membuat janji pertama Anda."
      >
        <template #action>
          <BaseButton @click="router.push({ name: 'patient-doctors' })">Buat janji</BaseButton>
        </template>
      </EmptyState>
    </section>

    <section aria-labelledby="dokter-hari-ini">
      <div class="mb-3 flex items-center gap-2">
        <Stethoscope class="size-5 text-primary" aria-hidden="true" />
        <h2 id="dokter-hari-ini" class="text-lg font-bold text-ink">Dokter praktik hari ini</h2>
      </div>

      <div v-if="doctors.loading.value" class="grid gap-4 sm:grid-cols-2">
        <SkeletonBlock v-for="index in 2" :key="index" :lines="3" />
      </div>

      <ErrorState
        v-else-if="doctors.error.value"
        :message="doctors.error.value"
        @retry="load"
      />

      <div v-else-if="todayDoctors.length" class="grid gap-4 sm:grid-cols-2">
        <DoctorCard
          v-for="doctor in todayDoctors"
          :key="doctor.id"
          :doctor="doctor"
          @select="chooseDoctor"
        />
      </div>

      <EmptyState
        v-else
        title="Belum ada dokter praktik hari ini"
        description="Lihat daftar lengkap dokter untuk memilih hari lain."
      >
        <template #action>
          <BaseButton variant="secondary" @click="router.push({ name: 'patient-doctors' })">
            Lihat semua dokter
          </BaseButton>
        </template>
      </EmptyState>
    </section>
  </section>
</template>
