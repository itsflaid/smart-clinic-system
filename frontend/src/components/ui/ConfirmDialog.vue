<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'

import BaseButton from './BaseButton.vue'

const props = withDefaults(
  defineProps<{
    open: boolean
    title: string
    description: string
    confirmLabel: string
    cancelLabel?: string
    loading?: boolean
    danger?: boolean
  }>(),
  { cancelLabel: 'Kembali', loading: false, danger: false },
)

const emit = defineEmits<{ confirm: []; cancel: [] }>()

const cancelButton = ref<HTMLButtonElement | null>(null)

function onKeydown(event: KeyboardEvent): void {
  if (props.open && event.key === 'Escape') emit('cancel')
}

watch(
  () => props.open,
  async (open) => {
    if (!open) return
    await nextTick()
    // Fokus awal selalu pada tombol aman supaya aksi destruktif tidak
    // terpicu oleh Enter yang tidak sengaja.
    cancelButton.value?.focus()
  },
)

onMounted(() => window.addEventListener('keydown', onKeydown))
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown))
</script>

<template>
  <div
    v-if="open"
    class="fixed inset-0 z-50 flex items-center justify-center bg-ink/40 p-4"
    role="presentation"
    @click.self="emit('cancel')"
  >
    <div
      class="w-full max-w-md rounded-card bg-surface p-6 shadow-card"
      role="dialog"
      aria-modal="true"
      :aria-label="title"
    >
      <h2 class="text-lg font-bold text-ink">{{ title }}</h2>
      <p class="mt-2 text-sm text-mute">{{ description }}</p>

      <div class="mt-6 flex flex-wrap justify-end gap-2">
        <BaseButton
          ref="cancelButton"
          variant="secondary"
          :disabled="loading"
          @click="emit('cancel')"
        >
          {{ cancelLabel }}
        </BaseButton>
        <BaseButton
          :variant="danger ? 'danger' : 'primary'"
          :loading="loading"
          @click="emit('confirm')"
        >
          {{ confirmLabel }}
        </BaseButton>
      </div>
    </div>
  </div>
</template>
