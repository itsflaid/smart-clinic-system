<script setup lang="ts">
import { computed, useId } from 'vue'

export interface SelectOption {
  value: string | number
  label: string
}

const props = withDefaults(
  defineProps<{
    modelValue: string | number | null
    label: string
    options: SelectOption[]
    help?: string
    error?: string | string[]
    placeholder?: string
    disabled?: boolean
    required?: boolean
  }>(),
  { disabled: false, required: false },
)

const emit = defineEmits<{ 'update:modelValue': [value: string] }>()

const id = useId()
const helpId = `${id}-help`
const errorId = `${id}-error`

const errorText = computed(() =>
  Array.isArray(props.error) ? props.error[0] : props.error,
)
const describedBy = computed(() =>
  errorText.value ? errorId : props.help ? helpId : undefined,
)

function onChange(event: Event): void {
  emit('update:modelValue', (event.target as HTMLSelectElement).value)
}
</script>

<template>
  <div class="w-full">
    <label :for="id" class="mb-1 block text-sm font-semibold text-ink">
      {{ label }}
      <span v-if="required" class="text-danger" aria-hidden="true">*</span>
    </label>

    <select
      :id="id"
      :value="modelValue ?? ''"
      :disabled="disabled"
      :required="required"
      :aria-invalid="Boolean(errorText)"
      :aria-describedby="describedBy"
      class="h-11 w-full rounded-control border bg-surface px-4 text-ink disabled:cursor-not-allowed disabled:bg-soft"
      :class="errorText ? 'border-danger' : 'border-line-strong'"
      @change="onChange"
    >
      <option v-if="placeholder" value="" disabled>{{ placeholder }}</option>
      <slot />
      <option
        v-for="option in options"
        :key="option.value"
        :value="option.value"
      >
        {{ option.label }}
      </option>
    </select>

    <p v-if="help" :id="helpId" class="mt-1 text-sm text-mute">{{ help }}</p>
    <p v-if="errorText" :id="errorId" class="mt-1 text-sm text-danger" role="alert">
      {{ errorText }}
    </p>
  </div>
</template>
