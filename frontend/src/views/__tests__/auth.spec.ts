import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'

import { ApiError, api } from '@/api/client'
import { useToastStore } from '@/stores/toast'
import type { User } from '@/types/api'
import LoginView from '../LoginView.vue'
import RegisterView from '../RegisterView.vue'

const patient: User = { id: 7, name: 'Budi', email: 'budi@clinic.test', role: 'patient' }

function makeRouter(): Router {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: { template: '<div />' } },
      { path: '/login', name: 'login', component: LoginView },
      { path: '/register', name: 'register', component: RegisterView },
      { path: '/patient', name: 'patient-home', component: { template: '<div />' } },
      { path: '/receptionist', name: 'receptionist-home', component: { template: '<div />' } },
    ],
  })
}

async function mountAt(component: typeof LoginView | typeof RegisterView, target: string) {
  const pinia = createPinia()
  const router = makeRouter()
  await router.push(target)
  await router.isReady()
  setActivePinia(pinia)

  const wrapper = mount(component, {
    global: { plugins: [pinia, router] },
  })
  return { wrapper, router, toast: useToastStore() }
}

describe('halaman autentikasi', () => {
  beforeEach(() => {
    localStorage.clear()
    vi.restoreAllMocks()
  })

  it('login berhasil dan mengikuti redirect internal', async () => {
    vi.spyOn(api, 'post').mockResolvedValue({
      data: { data: { token: 'tok', user: patient } },
    })
    const { wrapper, router } = await mountAt(LoginView, '/login?redirect=%2Freceptionist')

    await wrapper.find('input[type="email"]').setValue('budi@clinic.test')
    await wrapper.find('input[type="password"]').setValue('rahasia')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(api.post).toHaveBeenCalledWith('/auth/login', {
      email: 'budi@clinic.test',
      password: 'rahasia',
    })
    expect(router.currentRoute.value.path).toBe('/receptionist')
  })

  it('menolak redirect eksternal dan memakai beranda role', async () => {
    vi.spyOn(api, 'post').mockResolvedValue({
      data: { data: { token: 'tok', user: patient } },
    })
    const { wrapper, router } = await mountAt(LoginView, '/login?redirect=%2F%2Fevil.test')

    await wrapper.find('input[type="email"]').setValue('budi@clinic.test')
    await wrapper.find('input[type="password"]').setValue('rahasia')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(router.currentRoute.value.name).toBe('patient-home')
  })

  it('menampilkan error API per field dan toast saat login gagal', async () => {
    vi.spyOn(api, 'post').mockRejectedValue(
      new ApiError(422, 'VALIDATION_ERROR', 'Kredensial tidak valid.', {
        email: ['Email tidak ditemukan.'],
      }),
    )
    const { wrapper, toast } = await mountAt(LoginView, '/login')

    await wrapper.find('input[type="email"]').setValue('salah@clinic.test')
    await wrapper.find('input[type="password"]').setValue('salah')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(wrapper.text()).toContain('Kredensial tidak valid.')
    expect(wrapper.text()).toContain('Email tidak ditemukan.')
    expect(toast.items[0]).toMatchObject({ kind: 'error', message: 'Kredensial tidak valid.' })
    expect(wrapper.find('button[type="submit"]').attributes('disabled')).toBeUndefined()
  })

  it('registrasi pasien mengirim payload lengkap lalu masuk ke beranda', async () => {
    vi.spyOn(api, 'post').mockResolvedValue({
      data: { data: { token: 'tok', user: patient } },
    })
    const { wrapper, router, toast } = await mountAt(RegisterView, '/register')
    const inputs = wrapper.findAll('input')

    await inputs[0]!.setValue('Pasien Baru')
    await inputs[1]!.setValue('baru@clinic.test')
    await inputs[2]!.setValue('rahasia123')
    await inputs[3]!.setValue('rahasia123')
    await inputs[4]!.setValue('2000-01-01')
    await wrapper.find('select').setValue('P')
    await inputs[5]!.setValue('08123456789')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(api.post).toHaveBeenCalledWith('/auth/register', {
      name: 'Pasien Baru',
      email: 'baru@clinic.test',
      password: 'rahasia123',
      password_confirmation: 'rahasia123',
      birth_date: '2000-01-01',
      gender: 'P',
      phone: '08123456789',
    })
    expect(router.currentRoute.value.name).toBe('patient-home')
    expect(toast.items[0]).toMatchObject({ kind: 'success', message: 'Akun pasien dibuat' })
  })
})
