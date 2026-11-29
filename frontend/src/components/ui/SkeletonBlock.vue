<script setup lang="ts">
withDefaults(defineProps<{ lines?: number; circle?: boolean }>(), {
  lines: 1,
  circle: false,
})
</script>

<template>
  <div class="w-full animate-pulse" aria-hidden="true">
    <div
      v-for="line in lines"
      :key="line"
      class="mb-2 h-4 rounded-full bg-soft last:mb-0"
      :class="circle ? 'w-1/4' : line % 2 === 0 ? 'w-3/4' : 'w-full'"
    />
  </div>
</template>
