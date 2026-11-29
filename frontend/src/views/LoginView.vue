<script setup lang="ts">
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/client'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import { homeFor } from '@/router/guard'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'

const auth = useAuthStore()
const toast = useToastStore()
const route = useRoute()
const router = useRouter()

const email = ref('')
const password = ref('')
const loading = ref(false)
const errorMessage = ref<string | null>(null)
const fieldErrors = ref<Record<string, string[]>>({})

async function submit(): Promise<void> {
  if (loading.value) return
  loading.value = true
  errorMessage.value = null
  fieldErrors.value = {}

  try {
    await auth.login(email.value, password.value)
    toast.success('Selamat datang kembali')
    const redirect = route.query.redirect
    const isSafeRedirect =
      typeof redirect === 'string' && redirect.startsWith('/') && !redirect.startsWith('//')
    const target = isSafeRedirect ? redirect : homeFor(auth.role ?? 'patient')
    await router.push(target)
  } catch (error) {
    const apiError = error as ApiError
    errorMessage.value = apiError.message
    fieldErrors.value = apiError.errors ?? {}
    toast.error(apiError.message)
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <main class="flex min-h-screen items-center justify-center p-4">
    <div class="w-full max-w-md rounded-card bg-surface p-6 shadow-card">
      <h1 class="text-2xl font-extrabold tracking-tight text-ink">Smart Clinic</h1>
      <p class="mt-1 text-sm text-mute">Masuk untuk mengelola janji Anda.</p>

      <form class="mt-6 space-y-4" @submit.prevent="submit">
        <BaseInput
          v-model="email"
          label="Email"
          type="email"
          autocomplete="email"
          placeholder="nama@email.com"
          required
          :error="fieldErrors.email"
        />
        <BaseInput
          v-model="password"
          label="Kata sandi"
          type="password"
          autocomplete="current-password"
          required
          :error="fieldErrors.password"
        />

        <p v-if="errorMessage" class="text-sm text-danger" role="alert">
          {{ errorMessage }}
        </p>

        <BaseButton type="submit" class="w-full" :loading="loading">Masuk</BaseButton>
      </form>

      <p class="mt-6 text-sm text-mute">
        Belum punya akun?
        <RouterLink :to="{ name: 'register' }" class="font-semibold text-primary hover:underline">
          Daftar sebagai pasien
        </RouterLink>
      </p>
    </div>
  </main>
</template>
