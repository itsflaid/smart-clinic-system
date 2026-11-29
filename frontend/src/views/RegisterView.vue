<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'

import { ApiError } from '@/api/client'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import { homeFor } from '@/router/guard'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import type { Gender } from '@/types/domain'

const auth = useAuthStore()
const toast = useToastStore()
const router = useRouter()

const form = ref({
  name: '',
  email: '',
  password: '',
  password_confirmation: '',
  birth_date: '',
  gender: '' as Gender | '',
  phone: '',
})
const loading = ref(false)
const errorMessage = ref<string | null>(null)
const fieldErrors = ref<Record<string, string[]>>({})

async function submit(): Promise<void> {
  if (loading.value) return
  loading.value = true
  errorMessage.value = null
  fieldErrors.value = {}

  try {
    await auth.register({
      ...form.value,
      gender: form.value.gender as Gender,
    })
    toast.success('Akun pasien dibuat')
    await router.push(homeFor(auth.role ?? 'patient'))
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
    <div class="w-full max-w-xl rounded-card bg-surface p-6 shadow-card">
      <h1 class="text-2xl font-extrabold tracking-tight text-ink">Daftar sebagai pasien</h1>
      <p class="mt-1 text-sm text-mute">Isi data diri sesuai identitas Anda.</p>

      <form class="mt-6 grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
        <BaseInput
          v-model="form.name"
          label="Nama lengkap"
          autocomplete="name"
          required
          :error="fieldErrors.name"
        />
        <BaseInput
          v-model="form.email"
          label="Email"
          type="email"
          autocomplete="email"
          required
          :error="fieldErrors.email"
        />
        <BaseInput
          v-model="form.password"
          label="Kata sandi"
          type="password"
          autocomplete="new-password"
          help="Minimal 8 karakter."
          required
          :error="fieldErrors.password"
        />
        <BaseInput
          v-model="form.password_confirmation"
          label="Ulangi kata sandi"
          type="password"
          autocomplete="new-password"
          required
          :error="fieldErrors.password_confirmation"
        />
        <BaseInput
          v-model="form.birth_date"
          label="Tanggal lahir"
          type="date"
          required
          :error="fieldErrors.birth_date"
        />
        <BaseSelect
          v-model="form.gender"
          label="Jenis kelamin"
          placeholder="Pilih jenis kelamin"
          required
          :options="[
            { value: 'L', label: 'Laki-laki' },
            { value: 'P', label: 'Perempuan' },
          ]"
          :error="fieldErrors.gender"
        />
        <BaseInput
          v-model="form.phone"
          label="Telepon"
          type="tel"
          autocomplete="tel"
          required
          :error="fieldErrors.phone"
        />

        <p v-if="errorMessage" class="text-sm text-danger sm:col-span-2" role="alert">
          {{ errorMessage }}
        </p>

        <BaseButton type="submit" class="sm:col-span-2" :loading="loading">
          Buat akun
        </BaseButton>
      </form>

      <p class="mt-6 text-sm text-mute">
        Sudah punya akun?
        <RouterLink :to="{ name: 'login' }" class="font-semibold text-primary hover:underline">
          Masuk
        </RouterLink>
      </p>
    </div>
  </main>
</template>
