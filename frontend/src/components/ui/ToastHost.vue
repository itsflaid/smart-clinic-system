<script setup lang="ts">
import { onBeforeUnmount, watch } from 'vue'
import { CircleAlert, CircleCheck, Info, TriangleAlert, X } from 'lucide-vue-next'

import { useToastStore, type Toast, type ToastKind } from '@/stores/toast'

const toast = useToastStore()

const ICONS = {
  success: CircleCheck,
  info: Info,
  warning: TriangleAlert,
  error: CircleAlert,
}

const STYLES: Record<ToastKind, string> = {
  success: 'border-status-done/30 text-status-done',
  info: 'border-primary/30 text-primary',
  warning: 'border-warn/30 text-warn',
  error: 'border-danger/30 text-danger',
}

const timers = new Map<number, ReturnType<typeof setTimeout>>()

function scheduleDismiss(item: Toast): void {
  // Error perlu waktu baca lebih lama (8 detik); lainnya 5 detik (DESIGN.md §6).
  timers.set(
    item.id,
    setTimeout(() => {
      toast.dismiss(item.id)
      timers.delete(item.id)
    }, item.kind === 'error' ? 8000 : 5000),
  )
}

function stopTimers(): void {
  timers.forEach((timer) => clearTimeout(timer))
  timers.clear()
}

watch(
  () => toast.items.map((item) => item.id),
  (ids) => {
    ids.forEach((id) => {
      if (timers.has(id)) return
      const item = toast.items.find((candidate) => candidate.id === id)
      if (item) scheduleDismiss(item)
    })
  },
  { immediate: true },
)

onBeforeUnmount(stopTimers)
</script>

<template>
  <div
    class="pointer-events-none fixed inset-x-4 bottom-4 z-50 flex flex-col gap-2 md:inset-x-auto md:right-4 md:max-w-sm"
    aria-live="polite"
  >
    <div
      v-for="item in toast.items"
      :key="item.id"
      class="pointer-events-auto flex items-start gap-3 rounded-control border bg-surface p-4 shadow-card"
      :class="STYLES[item.kind]"
      role="status"
    >
      <component :is="ICONS[item.kind]" class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
      <span class="flex-1 text-sm text-ink">{{ item.message }}</span>
      <button
        type="button"
        class="rounded-full p-1 text-mute hover:bg-soft"
        :aria-label="'Tutup notifikasi'"
        @click="toast.dismiss(item.id)"
      >
        <X class="size-4" aria-hidden="true" />
      </button>
    </div>
  </div>
</template>
