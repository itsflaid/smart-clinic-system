<script setup lang="ts">
import { CircleAlert } from 'lucide-vue-next'

import BaseButton from './BaseButton.vue'

withDefaults(
  defineProps<{ message: string; retryLabel?: string }>(),
  { retryLabel: 'Coba lagi' },
)

defineEmits<{ retry: [] }>()
</script>

<template>
  <div class="rounded-card border border-danger/30 bg-surface p-8 text-center">
    <CircleAlert class="mx-auto size-10 text-danger" aria-hidden="true" />
    <h2 class="mt-3 text-lg font-bold text-ink">Data belum bisa ditampilkan</h2>
    <p class="mx-auto mt-1 max-w-prose text-sm text-mute" role="alert">
      {{ message }}
    </p>
    <BaseButton class="mt-4" variant="secondary" @click="$emit('retry')">
      {{ retryLabel }}
    </BaseButton>
  </div>
</template>
