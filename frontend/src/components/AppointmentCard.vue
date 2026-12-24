<script setup lang="ts">
import { appointmentCode, formatDateLong, formatTime } from '@/utils/format'
import StatusBadge from './ui/StatusBadge.vue'
import type { Appointment } from '@/types/domain'

defineProps<{ appointment: Appointment }>()
</script>

<template>
  <article class="rounded-card bg-surface p-4 shadow-card">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div class="flex items-baseline gap-2">
        <span class="text-2xl font-extrabold tabular-nums text-primary">
          {{ formatTime(appointment.slot_start) }}
        </span>
        <span class="text-sm text-mute">WITA</span>
      </div>
      <StatusBadge :status="appointment.status" />
    </div>

    <p class="mt-1 text-sm font-semibold text-ink">
      {{ formatDateLong(appointment.slot_start) }}
      <span class="font-normal tabular-nums text-mute">· {{ appointmentCode(appointment.id) }}</span>
    </p>
    <p class="mt-1 text-sm text-mute">
      {{ appointment.doctor?.name ?? `Dokter #${appointment.doctor_id}` }}
      <span v-if="appointment.doctor?.specialization">
        · {{ appointment.doctor.specialization }}
      </span>
    </p>
    <p v-if="appointment.reason" class="mt-2 text-sm text-mute">
      Keluhan: {{ appointment.reason }}
    </p>

    <div v-if="$slots.actions" class="mt-4 flex flex-wrap gap-2 border-t border-line pt-3">
      <slot name="actions" :appointment="appointment" />
    </div>
  </article>
</template>
