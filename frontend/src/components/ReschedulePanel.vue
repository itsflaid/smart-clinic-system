<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { ApiError } from '@/api/client'
import { clinicApi } from '@/api/clinic'
import SlotPicker from '@/components/SlotPicker.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue'
import { useApiState } from '@/composables/useApiState'
import { useToastStore } from '@/stores/toast'
import type { Appointment, Doctor, SlotResponse } from '@/types/domain'
import { appointmentCode, dateAtClinic, formatDateLong, formatTime, todayAtClinic } from '@/utils/format'

const props = defineProps<{ appointment: Appointment; doctors: Doctor[] }>()
const emit = defineEmits<{ done: []; close: [] }>()

const toast = useToastStore()
const slots = useApiState<SlotResponse>()

const currentDate = dateAtClinic(props.appointment.slot_start)
const doctorId = ref<string>(String(props.appointment.doctor_id))
const date = ref(currentDate > todayAtClinic() ? currentDate : todayAtClinic())
const selected = ref<string | null>(null)
const saving = ref(false)
const failure = ref<string | null>(null)

const options = computed(() =>
  props.doctors
    .filter((doctor) => doctor.is_active)
    .map((doctor) => ({ value: doctor.id, label: doctor.name })),
)

function loadSlots(): Promise<unknown> {
  selected.value = null
  const doctor = Number(doctorId.value)
  const day = date.value
  if (!doctor || !day) return Promise.resolve()
  return slots.run(async () => (await clinicApi.slots(doctor, day)).data.data)
}

async function save(): Promise<void> {
  if (!selected.value || saving.value) return
  saving.value = true
  failure.value = null

  try {
    await clinicApi.reschedule(props.appointment.id, {
      doctor_id: Number(doctorId.value),
      slot_start: selected.value,
    })
    toast.success('Jadwal janji diubah')
    emit('done')
  } catch (cause) {
    const error = cause as ApiError
    failure.value = error.message
    toast.error(error.message)
    if (error.code === 'SLOT_TAKEN') await loadSlots()
  } finally {
    saving.value = false
  }
}

watch([doctorId, date], () => {
  failure.value = null
  void loadSlots()
}, { immediate: true })
</script>

<template>
  <section class="space-y-4 rounded-card bg-surface p-4 shadow-card" aria-labelledby="jadwal-ulang">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h2 id="jadwal-ulang" class="text-lg font-bold text-ink">
          Jadwal ulang {{ appointmentCode(appointment.id) }}
        </h2>
        <p class="text-sm text-mute">
          {{ appointment.patient?.full_name }} · sekarang {{ formatDateLong(appointment.slot_start) }},
          {{ formatTime(appointment.slot_start) }} WITA
        </p>
      </div>
      <BaseButton variant="ghost" size="sm" :disabled="saving" @click="emit('close')">Tutup</BaseButton>
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
      <BaseSelect v-model="doctorId" label="Dokter baru" :options="options" />
      <BaseInput v-model="date" label="Tanggal baru" type="date" />
    </div>

    <SkeletonBlock v-if="slots.loading.value" :lines="3" />
    <ErrorState v-else-if="slots.error.value" :message="slots.error.value" @retry="loadSlots" />
    <SlotPicker
      v-else-if="slots.data.value?.slots.length"
      :slots="slots.data.value.slots"
      :model-value="selected"
      @update:model-value="selected = $event"
    />
    <p v-else class="text-sm text-mute">Dokter tidak praktik pada tanggal ini.</p>

    <p v-if="failure" class="text-sm font-semibold text-danger" role="alert">{{ failure }}</p>

    <BaseButton :loading="saving" :disabled="!selected" @click="save">Simpan jadwal baru</BaseButton>
  </section>
</template>
