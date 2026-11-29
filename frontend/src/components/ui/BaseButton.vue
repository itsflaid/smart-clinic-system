<script setup lang="ts">
import { ref } from 'vue'
import { LoaderCircle } from 'lucide-vue-next'

type Variant = 'primary' | 'secondary' | 'ghost' | 'danger'
type Size = 'md' | 'sm'

const props = withDefaults(
  defineProps<{
    variant?: Variant
    size?: Size
    loading?: boolean
    disabled?: boolean
    type?: 'button' | 'submit' | 'reset'
  }>(),
  { variant: 'primary', size: 'md', loading: false, disabled: false, type: 'button' },
)

const VARIANTS: Record<Variant, string> = {
  primary: 'bg-primary text-on-primary hover:bg-primary-hover',
  secondary: 'border border-line-strong bg-surface text-ink hover:bg-soft',
  ghost: 'text-primary hover:bg-soft',
  danger: 'border border-danger/30 text-danger hover:bg-danger/10',
}

const SIZES: Record<Size, string> = {
  md: 'h-11 px-5 text-base',
  sm: 'h-9 px-3 text-sm',
}

const button = ref<HTMLButtonElement | null>(null)

const isDisabled = () => props.disabled || props.loading

// Dipakai dialog untuk memindahkan fokus ke tombol aman.
defineExpose({ focus: () => button.value?.focus() })
</script>

<template>
  <button
    ref="button"
    :type="type"
    :disabled="isDisabled()"
    :aria-busy="loading"
    :class="[
      'inline-flex items-center justify-center gap-2 rounded-control font-semibold transition-opacity',
      'disabled:cursor-not-allowed disabled:opacity-50',
      VARIANTS[variant],
      SIZES[size],
    ]"
  >
    <LoaderCircle v-if="loading" class="size-5 animate-spin" aria-hidden="true" />
    <slot />
  </button>
</template>
