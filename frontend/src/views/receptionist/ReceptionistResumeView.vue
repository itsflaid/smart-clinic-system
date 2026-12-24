<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { ArrowLeft, Printer } from 'lucide-vue-next'
import { useRoute, useRouter } from 'vue-router'

import { clinicApi } from '@/api/clinic'
import BaseButton from '@/components/ui/BaseButton.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue'
import { useApiState } from '@/composables/useApiState'
import type { Appointment, MedicalRecord, Patient } from '@/types/domain'
import { appointmentCode, formatDateLong, formatDateShort, formatTime } from '@/utils/format'

const route = useRoute()
const router = useRouter()
const appointmentId = computed(() => Number(route.params.appointmentId))
const resume = useApiState<{ appointment: Appointment; record: MedicalRecord; patient: Patient }>()

function load(): Promise<unknown> {
  return resume.run(async () => {
    const [appointment, record] = await Promise.all([
      clinicApi.appointment(appointmentId.value),
      clinicApi.medicalRecord(appointmentId.value),
    ])
    const patient = await clinicApi.patient(appointment.data.data.patient_id)
    return { appointment: appointment.data.data, record: record.data.data, patient: patient.data.data }
  })
}

const identity = computed(() => {
  const data = resume.data.value
  if (!data) return []
  return [
    ['Nama', data.patient.full_name],
    ['No. RM', data.patient.medical_record_no],
    ['Tanggal lahir', formatDateShort(data.patient.birth_date)],
    ['Jenis kelamin', data.patient.gender === 'L' ? 'Laki-laki' : 'Perempuan'],
    ['Kode janji', appointmentCode(data.appointment.id)],
    ['Kunjungan', `${formatDateLong(data.appointment.slot_start)}, ${formatTime(data.appointment.slot_start)} WITA`],
    ['Dokter', data.appointment.doctor?.name ?? `Dokter #${data.appointment.doctor_id}`],
  ]
})

const findings = computed(() => {
  const record = resume.data.value?.record
  if (!record) return []
  return [
    ['Keluhan', record.complaint],
    ['Diagnosis', record.diagnosis],
    ['Tindakan', record.treatment],
    ['Catatan', record.notes || '-'],
  ]
})

function print(): void {
  window.print()
}

onMounted(load)
</script>

<template>
  <section class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3 print:hidden">
      <BaseButton variant="secondary" @click="router.back()">
        <ArrowLeft class="size-5" aria-hidden="true" />
        Kembali
      </BaseButton>
      <BaseButton :disabled="!resume.data.value" @click="print">
        <Printer class="size-5" aria-hidden="true" />
        Cetak / PDF
      </BaseButton>
    </div>

    <SkeletonBlock v-if="resume.loading.value" :lines="8" />

    <ErrorState v-else-if="resume.error.value" :message="resume.error.value" @retry="load" />

    <article v-else-if="resume.data.value" class="rounded-card border border-line bg-surface p-6">
      <header class="border-b border-line pb-4">
        <p class="text-sm font-bold text-primary">Smart Clinic</p>
        <h1 class="text-2xl font-extrabold tracking-tight text-ink">Resume kunjungan</h1>
      </header>

      <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2 print:grid-cols-2">
        <div v-for="[label, value] in identity" :key="label">
          <dt class="font-bold text-ink">{{ label }}</dt>
          <dd class="text-mute">{{ value }}</dd>
        </div>
      </dl>

      <dl class="mt-6 space-y-3 border-t border-line pt-4 text-sm">
        <div v-for="[label, value] in findings" :key="label">
          <dt class="font-bold text-ink">{{ label }}</dt>
          <dd class="whitespace-pre-line text-ink">{{ value }}</dd>
        </div>
      </dl>
    </article>
  </section>
</template>
