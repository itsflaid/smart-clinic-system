<script setup lang="ts">
import { computed } from 'vue'
import { ArrowRight } from 'lucide-vue-next'

import BaseButton from './ui/BaseButton.vue'
import { practicingToday } from '@/utils/format'
import type { Doctor } from '@/types/domain'

const props = defineProps<{ doctor: Doctor }>()
const emit = defineEmits<{ select: [doctor: Doctor] }>()

const initials = computed(() =>
  props.doctor.name
    .replace(/^dr\.?\s*/i, '')
    .split(/\s+/)
    .slice(0, 2)
    .map((word) => word.charAt(0).toUpperCase())
    .join(''),
)
</script>

<template>
  <article class="rounded-card bg-surface p-4 shadow-card">
    <div class="flex items-center gap-3">
      <div
        class="flex size-12 shrink-0 items-center justify-center rounded-full bg-soft font-bold text-primary"
        aria-hidden="true"
      >
        {{ initials }}
      </div>
      <div class="min-w-0 flex-1">
        <h3 class="truncate text-lg font-bold text-ink">{{ doctor.name }}</h3>
        <p class="text-sm text-mute">{{ doctor.specialization }}</p>
      </div>
    </div>

    <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
      <span
        v-if="practicingToday(doctor)"
        class="rounded-full bg-soft px-2 py-1 text-xs font-bold text-primary"
      >
        Praktik hari ini
      </span>
      <span v-else class="text-sm text-mute">Lihat jadwal untuk hari lain</span>

      <BaseButton size="sm" @click="emit('select', doctor)">
        Pilih dokter
        <ArrowRight class="size-4" aria-hidden="true" />
      </BaseButton>
    </div>
  </article>
</template>
