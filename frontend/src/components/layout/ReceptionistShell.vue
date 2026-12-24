<script setup lang="ts">
import { ref, watch } from 'vue'
import {
  CalendarDays,
  CalendarPlus,
  FileText,
  LayoutDashboard,
  LogOut,
  Menu,
  Stethoscope,
  Users,
  X,
} from 'lucide-vue-next'
import { useRoute, useRouter } from 'vue-router'

import BaseButton from '@/components/ui/BaseButton.vue'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'

const auth = useAuthStore()
const toast = useToastStore()
const route = useRoute()
const router = useRouter()

const drawerOpen = ref(false)

const links = [
  { name: 'receptionist-home', label: 'Dashboard', icon: LayoutDashboard },
  { name: 'receptionist-appointments', label: 'Janji temu', icon: CalendarDays },
  { name: 'receptionist-new-appointment', label: 'Buat janji', icon: CalendarPlus },
  { name: 'receptionist-patients', label: 'Pasien', icon: Users },
  { name: 'receptionist-doctors', label: 'Dokter', icon: Stethoscope },
  { name: 'receptionist-reports', label: 'Laporan', icon: FileText },
]

watch(() => route.fullPath, () => {
  drawerOpen.value = false
})

async function logout(): Promise<void> {
  await auth.logout()
  toast.info('Anda telah keluar')
  await router.push({ name: 'login' })
}
</script>

<template>
  <div class="min-h-screen bg-canvas" data-density="compact">
    <aside class="fixed inset-y-0 left-0 hidden w-60 border-r border-line-strong bg-surface p-4 lg:block print:hidden">
      <RouterLink :to="{ name: 'receptionist-home' }" class="text-lg font-extrabold text-primary">
        Smart Clinic
      </RouterLink>
      <p class="mt-1 text-xs text-mute">Panel resepsionis</p>

      <nav class="mt-6 flex flex-col gap-1" aria-label="Navigasi resepsionis">
        <RouterLink
          v-for="link in links"
          :key="link.name"
          :to="{ name: link.name }"
          class="flex min-h-11 items-center gap-3 rounded-control px-3 text-sm font-semibold"
          :class="route.name === link.name ? 'bg-soft text-primary' : 'text-mute hover:bg-soft'"
        >
          <component :is="link.icon" class="size-5" aria-hidden="true" />
          {{ link.label }}
        </RouterLink>
      </nav>

      <div class="absolute inset-x-4 bottom-4 border-t border-line pt-4">
        <p class="mb-2 truncate text-sm text-mute">{{ auth.user?.name }}</p>
        <BaseButton variant="ghost" size="sm" @click="logout">
          <LogOut class="size-4" aria-hidden="true" />
          Keluar
        </BaseButton>
      </div>
    </aside>

    <div class="lg:pl-60 print:pl-0">
      <header class="flex items-center justify-between border-b border-line bg-surface p-4 lg:hidden print:hidden">
        <RouterLink :to="{ name: 'receptionist-home' }" class="text-lg font-extrabold text-primary">
          Smart Clinic
        </RouterLink>
        <button
          type="button"
          class="rounded-control p-2 text-ink hover:bg-soft"
          aria-label="Buka menu"
          @click="drawerOpen = true"
        >
          <Menu class="size-5" aria-hidden="true" />
        </button>
      </header>

      <main class="mx-auto max-w-7xl p-4">
        <RouterView />
      </main>
    </div>

    <div
      v-if="drawerOpen"
      class="fixed inset-0 z-50 flex bg-ink/40 lg:hidden"
      role="presentation"
      @click.self="drawerOpen = false"
    >
      <aside class="w-60 bg-surface p-4" aria-label="Menu resepsionis">
        <div class="flex items-center justify-between">
          <span class="text-lg font-extrabold text-primary">Smart Clinic</span>
          <button
            type="button"
            class="rounded-control p-2 text-ink hover:bg-soft"
            aria-label="Tutup menu"
            @click="drawerOpen = false"
          >
            <X class="size-5" aria-hidden="true" />
          </button>
        </div>
        <nav class="mt-6 flex flex-col gap-1">
          <RouterLink
            v-for="link in links"
            :key="link.name"
            :to="{ name: link.name }"
            class="flex min-h-11 items-center gap-3 rounded-control px-3 text-sm font-semibold"
            :class="route.name === link.name ? 'bg-soft text-primary' : 'text-mute hover:bg-soft'"
          >
            <component :is="link.icon" class="size-5" aria-hidden="true" />
            {{ link.label }}
          </RouterLink>
        </nav>
        <BaseButton variant="ghost" size="sm" class="mt-4" @click="logout">
          <LogOut class="size-4" aria-hidden="true" />
          Keluar
        </BaseButton>
      </aside>
    </div>
  </div>
</template>
