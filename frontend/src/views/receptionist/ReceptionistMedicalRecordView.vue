<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { ArrowLeft } from 'lucide-vue-next'
import { useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/client'
import { clinicApi, type MedicalRecordPayload } from '@/api/clinic'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseTextarea from '@/components/ui/BaseTextarea.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue'
import { useApiState } from '@/composables/useApiState'
import { useToastStore } from '@/stores/toast'
import type { Appointment, MedicalRecord } from '@/types/domain'
import { appointmentCode, formatDateLong, formatTime } from '@/utils/format'

const route = useRoute()
const router = useRouter()
const toast = useToastStore()
const appointmentId = computed(() => Number(route.params.appointmentId))

const appointment = useApiState<Appointment>()
const record = useApiState<MedicalRecord>()
const saving = ref(false)
const savedOnce = ref(false)
const fieldErrors = ref<Record<string, string[]>>({})

const form = reactive<MedicalRecordPayload>({
  complaint: '',
  diagnosis: '',
  treatment: '',
  notes: '',
})

function fill(recordData: MedicalRecord): void {
  Object.assign(form, {
    complaint: recordData.complaint,
    diagnosis: recordData.diagnosis,
    treatment: recordData.treatment,
    notes: recordData.notes ?? '',
  })
}

function load(): Promise<unknown> {
  return appointment.run(async () => {
    const result = (await clinicApi.appointment(appointmentId.value)).data.data
    if (result.status === 'COMPLETED') {
      const existing = await record.run(async () =>
        (await clinicApi.medicalRecord(appointmentId.value)).data.data,
      )
      if (existing) fill(existing)
      // Keluhan saat booking jadi isian awal; tetap bisa diubah sebelum disimpan.
      else form.complaint = result.reason ?? ''
    }
    return result
  })
}

async function save(): Promise<void> {
  if (saving.value) return
  saving.value = true
  fieldErrors.value = {}

  try {
    const saved = (await clinicApi.saveMedicalRecord(appointmentId.value, { ...form })).data.data
    fill(saved)
    savedOnce.value = true
    toast.success('Rekam medis disimpan')
  } catch (cause) {
    const error = cause as ApiError
    fieldErrors.value = error.errors ?? {}
    toast.error(error.message)
  } finally {
    saving.value = false
  }
}

onMounted(load)
</script>

<template>
  <section class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-extrabold tracking-tight text-ink">Rekam medis</h1>
        <p v-if="appointment.data.value" class="mt-1 text-sm text-mute">
          {{ formatDateLong(appointment.data.value.slot_start) }} ·
          {{ formatTime(appointment.data.value.slot_start) }} WITA ·
          {{ appointmentCode(appointment.data.value.id) }}
        </p>
      </div>
      <BaseButton variant="secondary" @click="router.push({ name: 'receptionist-appointments' })">
        <ArrowLeft class="size-5" aria-hidden="true" />
        Kembali
      </BaseButton>
    </div>

    <SkeletonBlock v-if="appointment.loading.value" :lines="6" />

    <ErrorState v-else-if="appointment.error.value" :message="appointment.error.value" @retry="load" />

    <EmptyState
      v-else-if="appointment.data.value && appointment.data.value.status !== 'COMPLETED'"
      title="Janji belum selesai"
      description="Rekam medis hanya bisa diisi untuk janji berstatus selesai."
    />

    <form v-else-if="appointment.data.value" class="rounded-card bg-surface p-4 shadow-card" @submit.prevent="save">
      <p class="text-sm text-mute">
        Pasien:
        <span class="font-bold text-ink">
          {{ appointment.data.value.patient?.full_name ?? `Pasien #${appointment.data.value.patient_id}` }}
        </span>
      </p>

      <div class="mt-4 grid gap-4 sm:grid-cols-2">
        <BaseInput v-model="form.complaint" label="Keluhan" required :error="fieldErrors.complaint" />
        <BaseInput v-model="form.diagnosis" label="Diagnosis" required :error="fieldErrors.diagnosis" />
        <BaseTextarea v-model="form.treatment" label="Tindakan" class="sm:col-span-2" required :error="fieldErrors.treatment" />
        <BaseTextarea v-model="form.notes" label="Catatan" class="sm:col-span-2" :error="fieldErrors.notes" />
      </div>

      <div class="mt-6 flex flex-wrap gap-2">
        <BaseButton type="submit" :loading="saving">Simpan rekam medis</BaseButton>
        <BaseButton
          v-if="record.data.value || savedOnce"
          variant="secondary"
          @click="router.push({ name: 'receptionist-resume', params: { appointmentId } })"
        >
          Cetak resume
        </BaseButton>
      </div>
    </form>
  </section>
</template>
