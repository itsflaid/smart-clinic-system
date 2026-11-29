<script setup lang="ts">
export interface DataTableColumn {
  key: string
  label: string
  align?: 'left' | 'right'
}

defineProps<{
  columns: DataTableColumn[]
  rows: Record<string, unknown>[]
  caption?: string
}>()
</script>

<template>
  <div class="overflow-x-auto rounded-card border border-line-strong bg-surface">
    <table class="hidden w-full text-sm md:table">
      <caption v-if="caption" class="sr-only">{{ caption }}</caption>
      <thead class="sticky top-0 bg-soft">
        <tr>
          <th
            v-for="column in columns"
            :key="column.key"
            scope="col"
            class="border-b border-line-strong p-3 font-bold text-ink"
            :class="column.align === 'right' ? 'text-right' : 'text-left'"
          >
            {{ column.label }}
          </th>
        </tr>
      </thead>
      <tbody>
        <tr
          v-for="(row, index) in rows"
          :key="index"
          class="border-b border-line-strong last:border-0 hover:bg-soft"
        >
          <td
            v-for="column in columns"
            :key="column.key"
            class="p-3 text-ink"
            :class="column.align === 'right' ? 'text-right' : 'text-left'"
          >
            <slot :name="`cell-${column.key}`" :row="row" :value="row[column.key]">
              {{ row[column.key] }}
            </slot>
          </td>
        </tr>
      </tbody>
    </table>

    <!-- Di bawah md, tabel berubah menjadi daftar kartu (DESIGN.md §9). -->
    <div class="md:hidden">
      <div
        v-for="(row, index) in rows"
        :key="index"
        class="border-b border-line-strong p-4 last:border-0"
      >
        <div v-for="column in columns" :key="column.key" class="flex justify-between gap-3 py-1">
          <span class="text-sm font-semibold text-mute">{{ column.label }}</span>
          <span class="text-right text-sm text-ink">
            <slot :name="`cell-${column.key}`" :row="row" :value="row[column.key]">
              {{ row[column.key] }}
            </slot>
          </span>
        </div>
      </div>
    </div>
  </div>
</template>
