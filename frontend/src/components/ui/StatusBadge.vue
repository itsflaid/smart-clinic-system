<script setup lang="ts">
import { Check, Clock, UserX, X } from 'lucide-vue-next'

import type { AppointmentStatus } from '@/types/domain'

const props = defineProps<{ status: AppointmentStatus }>()

const LABELS: Record<AppointmentStatus, string> = {
  BOOKED: 'Dipesan',
  COMPLETED: 'Selesai',
  CANCELLED: 'Dibatalkan',
  NO_SHOW: 'Tidak hadir',
}

const STYLES: Record<AppointmentStatus, string> = {
  BOOKED: 'bg-status-booked/10 text-status-booked',
  COMPLETED: 'bg-status-done/10 text-status-done',
  CANCELLED: 'bg-status-cancel/10 text-status-cancel',
  NO_SHOW: 'bg-status-noshow/10 text-status-noshow',
}

const ICONS = {
  BOOKED: Clock,
  COMPLETED: Check,
  CANCELLED: X,
  NO_SHOW: UserX,
}
</script>

<template>
  <span
    class="inline-flex items-center gap-1 rounded-full px-2 py-1 text-xs font-bold"
    :class="STYLES[props.status]"
  >
    <component :is="ICONS[props.status]" class="size-4" aria-hidden="true" />
    {{ LABELS[props.status] }}
  </span>
</template>
