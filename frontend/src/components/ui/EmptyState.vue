<script setup lang="ts">
import { Inbox } from 'lucide-vue-next'

withDefaults(defineProps<{ title: string; description?: string }>(), {
  description: '',
})
</script>

<template>
  <div class="rounded-card bg-surface p-8 text-center shadow-card">
    <Inbox class="mx-auto size-10 text-mute" aria-hidden="true" />
    <h2 class="mt-3 text-lg font-bold text-ink">{{ title }}</h2>
    <p v-if="description" class="mx-auto mt-1 max-w-prose text-sm text-mute">
      {{ description }}
    </p>
    <div v-if="$slots.action" class="mt-4 flex justify-center">
      <slot name="action" />
    </div>
  </div>
</template>
