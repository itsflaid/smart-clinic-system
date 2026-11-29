<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/client'
import { clinicApi, type PatientPayload } from '@/api/clinic'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseTextarea from '@/components/ui/BaseTextarea.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue'
import { useApiState } from '@/composables/useApiState'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import type { Gender, Patient } from '@/types/domain'

const auth = useAuthStore()
const toast = useToastStore()
const profile = useApiState<Patient>()

type ProfileForm = Omit<PatientPayload, 'address'> & { address: string }

const form = ref<ProfileForm>({
  full_name: '',
  birth_date: '',
  gender: 'L',
  phone: '',
  address: '',
})
const saving = ref(false)
const fieldErrors = ref<Record<string, string[]>>({})

function fill(patient: Patient): void {
  form.value = {
    full_name: patient.full_name,
    birth_date: patient.birth_date,
    gender: patient.gender,
    phone: patient.phone,
    address: patient.address ?? '',
  }
}

function load(): Promise<unknown> {
  return profile.run(async () => {
    const patient = (await clinicApi.me()).data.data
    fill(patient)
    return patient
  })
}

async function save(): Promise<void> {
  if (saving.value) return
  saving.value = true
  fieldErrors.value = {}

  try {
    const patient = (await clinicApi.updateMe(form.value)).data.data
    fill(patient)
    if (auth.user) auth.user.name = patient.full_name
    toast.success('Perubahan disimpan')
  } catch (cause) {
    const error = cause as ApiError
    fieldErrors.value = error.errors ?? {}
    toast.error(error.message)
  } finally {
    saving.value = false
  }
}

onMounted(load)
</script>

<template>
  <section class="space-y-6">
    <div>
      <h1 class="text-2xl font-extrabold tracking-tight text-ink">Profil saya</h1>
      <p class="mt-1 text-sm text-mute">Perbarui data diri agar berkas klinik tetap akurat.</p>
    </div>

    <SkeletonBlock v-if="profile.loading.value" :lines="6" />

    <ErrorState v-else-if="profile.error.value" :message="profile.error.value" @retry="load" />

    <form v-else-if="profile.data.value" class="rounded-card bg-surface p-4 shadow-card" @submit.prevent="save">
      <p class="text-sm text-mute">
        Nomor rekam medis:
        <span class="font-bold tabular-nums text-ink">{{ profile.data.value.medical_record_no }}</span>
      </p>

      <div class="mt-4 grid gap-4 sm:grid-cols-2">
        <BaseInput
          v-model="form.full_name"
          label="Nama lengkap"
          required
          :error="fieldErrors.full_name"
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
          required
          :options="[
            { value: 'L' as Gender, label: 'Laki-laki' },
            { value: 'P' as Gender, label: 'Perempuan' },
          ]"
          :error="fieldErrors.gender"
        />
        <BaseInput
          v-model="form.phone"
          label="Telepon"
          type="tel"
          required
          :error="fieldErrors.phone"
        />
        <BaseTextarea
          v-model="form.address"
          label="Alamat"
          class="sm:col-span-2"
          :error="fieldErrors.address"
        />
      </div>

      <BaseButton type="submit" class="mt-6" :loading="saving">Simpan perubahan</BaseButton>
    </form>

    <EmptyState
      v-else
      title="Profil belum tersedia"
      description="Data pasien tidak ditemukan. Coba muat ulang halaman."
    />
  </section>
</template>
