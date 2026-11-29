<script setup lang="ts">
import { computed, ref } from 'vue'

import { formatTime, slotVisualState } from '@/utils/format'
import type { Slot } from '@/types/domain'

const props = defineProps<{
  slots: Slot[]
  modelValue: string | null
}>()

const emit = defineEmits<{ 'update:modelValue': [start: string] }>()

const buttons = ref<HTMLButtonElement[]>([])

const labels = computed(() =>
  props.slots.map((slot) => {
    const time = formatTime(slot.start)
    const state = slotVisualState(slot, props.modelValue)
    const suffix =
      state === 'selected'
        ? ', dipilih'
        : state === 'taken'
          ? ', sudah terisi'
          : state === 'unavailable'
            ? ', tidak tersedia'
            : ', tersedia'
    return `${time}${suffix}`
  }),
)

function select(slot: Slot): void {
  if (!slot.is_available) return
  emit('update:modelValue', slot.start)
}

function onKeydown(event: KeyboardEvent, index: number): void {
  if (!['ArrowRight', 'ArrowLeft', 'ArrowUp', 'ArrowDown'].includes(event.key)) return
  event.preventDefault()
  const step = event.key === 'ArrowRight' || event.key === 'ArrowDown' ? 1 : -1

  for (let offset = 1; offset <= props.slots.length; offset++) {
    const next = (index + step * offset + props.slots.length) % props.slots.length
    if (!props.slots[next]?.is_available) continue
    buttons.value[next]?.focus()
    select(props.slots[next])
    return
  }
}

/** Dipanggil setelah konflik 409: fokus ke slot tersedia pertama (DESIGN.md §6). */
function focusFirstAvailable(): void {
  const index = props.slots.findIndex((slot) => slot.is_available)
  if (index >= 0) buttons.value[index]?.focus()
}

defineExpose({ focusFirstAvailable })
</script>

<template>
  <div
    class="grid grid-cols-3 gap-2 md:grid-cols-4 lg:grid-cols-6"
    role="radiogroup"
    aria-label="Pilih jam janji"
  >
    <button
      v-for="(slot, index) in slots"
      :key="slot.start"
      :ref="(element) => { if (element) buttons[index] = element as HTMLButtonElement }"
      type="button"
      role="radio"
      :aria-checked="modelValue === slot.start"
      :aria-label="labels[index]"
      :aria-disabled="!slot.is_available"
      :disabled="!slot.is_available"
      :tabindex="modelValue === slot.start ? 0 : index === 0 ? 0 : -1"
      class="min-h-11 rounded-control border font-semibold tabular-nums transition-opacity"
      :class="{
        'border-primary bg-primary text-on-primary': modelValue === slot.start,
        'border-line-strong bg-surface text-ink hover:bg-soft':
          slot.is_available && modelValue !== slot.start,
        'border-line bg-soft text-mute line-through': !slot.is_available,
      }"
      @click="select(slot)"
      @keydown="onKeydown($event, index)"
    >
      {{ formatTime(slot.start) }}
    </button>
  </div>
</template>
