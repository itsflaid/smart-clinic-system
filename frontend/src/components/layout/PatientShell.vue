<script setup lang="ts">
import { CalendarDays, House, LogOut, Stethoscope, UserRound } from 'lucide-vue-next'
import { useRoute, useRouter } from 'vue-router'

import BaseButton from '@/components/ui/BaseButton.vue'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'

const auth = useAuthStore()
const toast = useToastStore()
const route = useRoute()
const router = useRouter()

const links = [
  { name: 'patient-home', label: 'Beranda', icon: House },
  { name: 'patient-doctors', label: 'Dokter', icon: Stethoscope },
  { name: 'patient-appointments', label: 'Janji', icon: CalendarDays },
  { name: 'patient-profile', label: 'Profil', icon: UserRound },
]

async function logout(): Promise<void> {
  await auth.logout()
  toast.info('Anda telah keluar')
  await router.push({ name: 'login' })
}
</script>

<template>
  <div class="min-h-screen bg-canvas pb-20 lg:pb-0">
    <header class="hidden border-b border-line bg-surface lg:block">
      <div class="mx-auto flex max-w-5xl items-center justify-between gap-4 p-4">
        <RouterLink :to="{ name: 'patient-home' }" class="text-lg font-extrabold text-primary">
          Smart Clinic
        </RouterLink>
        <nav class="flex items-center gap-1" aria-label="Navigasi pasien">
          <RouterLink
            v-for="link in links"
            :key="link.name"
            :to="{ name: link.name }"
            class="rounded-control px-3 py-2 text-sm font-semibold"
            :class="route.name === link.name ? 'bg-soft text-primary' : 'text-mute hover:bg-soft'"
          >
            {{ link.label }}
          </RouterLink>
        </nav>
        <div class="flex items-center gap-3">
          <span class="text-sm text-mute">{{ auth.user?.name }}</span>
          <BaseButton variant="ghost" size="sm" @click="logout">
            <LogOut class="size-4" aria-hidden="true" />
            Keluar
          </BaseButton>
        </div>
      </div>
    </header>

    <main class="mx-auto max-w-5xl p-4">
      <RouterView />
    </main>

    <nav
      class="fixed inset-x-0 bottom-0 z-40 flex border-t border-line bg-surface lg:hidden"
      aria-label="Navigasi pasien"
    >
      <RouterLink
        v-for="link in links"
        :key="link.name"
        :to="{ name: link.name }"
        class="flex min-h-14 flex-1 flex-col items-center justify-center gap-1 text-xs font-semibold"
        :class="route.name === link.name ? 'text-primary' : 'text-mute'"
      >
        <component :is="link.icon" class="size-5" aria-hidden="true" />
        {{ link.label }}
      </RouterLink>
    </nav>
  </div>
</template>
