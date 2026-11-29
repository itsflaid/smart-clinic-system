<script setup lang="ts">
import { useRoute } from 'vue-router'

import EmptyState from '@/components/ui/EmptyState.vue'

const route = useRoute()
</script>

<template>
  <section>
    <h1 class="mb-4 text-2xl font-extrabold tracking-tight text-ink">
      {{ route.meta.title ?? 'Halaman' }}
    </h1>
    <EmptyState
      :title="`${String(route.meta.title ?? 'Halaman')} segera hadir`"
      description="Halaman ini sedang disiapkan pada tahap berikutnya."
    />
  </section>
</template>
