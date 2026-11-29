<script setup lang="ts">
import { computed, useId } from 'vue'

const props = withDefaults(
  defineProps<{
    modelValue: string | number | null
    label: string
    help?: string
    error?: string | string[]
    type?: string
    placeholder?: string
    disabled?: boolean
    autocomplete?: string
    required?: boolean
  }>(),
  { type: 'text', disabled: false, required: false },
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
</script>

<template>
  <div class="w-full">
    <label :for="id" class="mb-1 block text-sm font-semibold text-ink">
      {{ label }}
      <span v-if="required" class="text-danger" aria-hidden="true">*</span>
    </label>

    <input
      :id="id"
      :type="type"
      :value="modelValue ?? ''"
      :placeholder="placeholder"
      :disabled="disabled"
      :required="required"
      :autocomplete="autocomplete"
      :aria-invalid="Boolean(errorText)"
      :aria-describedby="describedBy"
      class="h-11 w-full rounded-control border bg-surface px-4 text-ink placeholder:text-mute/70 disabled:cursor-not-allowed disabled:bg-soft"
      :class="errorText ? 'border-danger' : 'border-line-strong'"
      @input="emit('update:modelValue', ($event.target as HTMLInputElement).value)"
    />

    <p v-if="help" :id="helpId" class="mt-1 text-sm text-mute">{{ help }}</p>
    <p v-if="errorText" :id="errorId" class="mt-1 text-sm text-danger" role="alert">
      {{ errorText }}
    </p>
  </div>
</template>
