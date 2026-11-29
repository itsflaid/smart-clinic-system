<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'

import { clinicApi } from '@/api/clinic'
import DoctorCard from '@/components/DoctorCard.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue'
import { useApiState } from '@/composables/useApiState'
import type { Doctor } from '@/types/domain'

const router = useRouter()
const doctors = useApiState<Doctor[]>()
const specialization = ref('')

const specializations = computed(() =>
  [...new Set((doctors.data.value ?? []).map((doctor) => doctor.specialization))].sort(),
)
const filtered = computed(() =>
  specialization.value
    ? (doctors.data.value ?? []).filter(
        (doctor) => doctor.specialization === specialization.value,
      )
    : (doctors.data.value ?? []),
)

function load(): Promise<unknown> {
  return doctors.run(async () => (await clinicApi.doctors()).data.data)
}

function chooseDoctor(doctor: Doctor): void {
  void router.push({ name: 'patient-booking', params: { doctorId: doctor.id } })
}

onMounted(load)
</script>

<template>
  <section>
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="text-2xl font-extrabold tracking-tight text-ink">Cari dokter</h1>
        <p class="mt-1 text-sm text-mute">Pilih dokter, lalu tentukan tanggal dan jam praktik.</p>
      </div>
      <BaseSelect
        v-model="specialization"
        label="Spesialisasi"
        placeholder="Semua spesialisasi"
        class="w-full sm:w-64"
        :options="specializations.map((value) => ({ value, label: value }))"
      />
    </div>

    <div v-if="doctors.loading.value" class="mt-6 grid gap-4 sm:grid-cols-2">
      <SkeletonBlock v-for="index in 4" :key="index" :lines="4" />
    </div>

    <div v-else-if="doctors.error.value" class="mt-6">
      <ErrorState :message="doctors.error.value" @retry="load" />
    </div>

    <div v-else-if="filtered.length" class="mt-6 grid gap-4 sm:grid-cols-2">
      <DoctorCard
        v-for="doctor in filtered"
        :key="doctor.id"
        :doctor="doctor"
        @select="chooseDoctor"
      />
    </div>

    <div v-else class="mt-6">
      <EmptyState
        :title="specialization ? 'Tidak ada dokter di spesialisasi ini' : 'Belum ada dokter aktif'"
        description="Coba spesialisasi lain atau hubungi resepsionis untuk informasi jadwal."
      >
        <template v-if="specialization" #action>
          <BaseButton variant="secondary" @click="specialization = ''">
            Tampilkan semua dokter
          </BaseButton>
        </template>
      </EmptyState>
    </div>
  </section>
</template>
