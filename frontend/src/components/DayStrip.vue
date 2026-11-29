<script setup lang="ts">
import { ref } from 'vue'

export interface DayOption {
  date: string
  weekday: string
  dayNumber: string
  hasSchedule: boolean
}

const props = defineProps<{
  days: DayOption[]
  modelValue: string | null
}>()

const emit = defineEmits<{ 'update:modelValue': [date: string] }>()

const buttons = ref<HTMLButtonElement[]>([])

function select(day: DayOption): void {
  if (!day.hasSchedule) return
  emit('update:modelValue', day.date)
}

function onKeydown(event: KeyboardEvent, index: number): void {
  if (event.key !== 'ArrowRight' && event.key !== 'ArrowLeft') return
  event.preventDefault()
  const step = event.key === 'ArrowRight' ? 1 : -1

  for (let offset = 1; offset <= props.days.length; offset++) {
    const next = (index + step * offset + props.days.length) % props.days.length
    if (!props.days[next]?.hasSchedule) continue
    buttons.value[next]?.focus()
    select(props.days[next])
    return
  }
}
</script>

<template>
  <div
    class="grid grid-cols-7 gap-1"
    role="tablist"
    aria-label="Pilih tanggal praktik"
  >
    <button
      v-for="(day, index) in days"
      :key="day.date"
      :ref="(element) => { if (element) buttons[index] = element as HTMLButtonElement }"
      type="button"
      role="tab"
      :aria-selected="modelValue === day.date"
      :aria-label="`${day.weekday}, ${day.date}${day.hasSchedule ? '' : ', tidak ada jadwal'}`"
      :disabled="!day.hasSchedule"
      :tabindex="modelValue === day.date ? 0 : -1"
      class="flex min-h-11 flex-col items-center justify-center rounded-control text-sm font-semibold disabled:cursor-not-allowed disabled:opacity-40"
      :class="modelValue === day.date ? 'bg-primary text-on-primary' : 'bg-soft text-ink hover:bg-line'"
      @click="select(day)"
      @keydown="onKeydown($event, index)"
    >
      <span class="text-xs">{{ day.weekday }}</span>
      <span class="tabular-nums">{{ day.dayNumber }}</span>
    </button>
  </div>
</template>
