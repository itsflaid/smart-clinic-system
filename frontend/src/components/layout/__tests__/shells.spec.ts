import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'

import { api } from '@/api/client'
import { useAuthStore } from '@/stores/auth'
import PatientShell from '../PatientShell.vue'
import ReceptionistShell from '../ReceptionistShell.vue'

function makeRouter(): Router {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/login', name: 'login', component: { template: '<div />' } },
      { path: '/patient', name: 'patient-home', component: PatientShell },
      { path: '/patient/doctors', name: 'patient-doctors', component: { template: '<div />' } },
      {
        path: '/patient/appointments',
        name: 'patient-appointments',
        component: { template: '<div />' },
      },
      { path: '/patient/profile', name: 'patient-profile', component: { template: '<div />' } },
      { path: '/receptionist', name: 'receptionist-home', component: ReceptionistShell },
      {
        path: '/receptionist/appointments',
        name: 'receptionist-appointments',
        component: { template: '<div />' },
      },
      {
        path: '/receptionist/appointments/new',
        name: 'receptionist-new-appointment',
        component: { template: '<div />' },
      },
      {
        path: '/receptionist/patients',
        name: 'receptionist-patients',
        component: { template: '<div />' },
      },
      {
        path: '/receptionist/doctors',
        name: 'receptionist-doctors',
        component: { template: '<div />' },
      },
      {
        path: '/receptionist/reports',
        name: 'receptionist-reports',
        component: { template: '<div />' },
      },
    ],
  })
}

async function mountShell(shell: typeof PatientShell | typeof ReceptionistShell, path: string) {
  const pinia = createPinia()
  const router = makeRouter()
  await router.push(path)
  await router.isReady()
  setActivePinia(pinia)

  const wrapper = mount(shell, {
    global: { plugins: [pinia, router], stubs: { RouterView: true } },
  })
  return { wrapper, router, auth: useAuthStore() }
}

describe('shell per role', () => {
  beforeEach(() => {
    localStorage.clear()
    vi.restoreAllMocks()
  })

  it('pasien mendapat navigasi atas dan bawah lalu keluar', async () => {
    const { wrapper, router, auth } = await mountShell(PatientShell, '/patient')
    auth.setSession('tok', {
      id: 1,
      name: 'Budi',
      email: 'budi@clinic.test',
      role: 'patient',
    })
    vi.spyOn(api, 'post').mockResolvedValue({ data: {} })

    expect(wrapper.findAll('nav[aria-label="Navigasi pasien"]')).toHaveLength(2)
    expect(wrapper.text()).toContain('Beranda')
    expect(wrapper.text()).toContain('Dokter')
    expect(wrapper.text()).toContain('Janji')
    expect(wrapper.text()).toContain('Profil')

    const logout = wrapper.findAll('button').find((button) => button.text().includes('Keluar'))
    await logout!.trigger('click')
    await flushPromises()

    expect(auth.isAuthenticated).toBe(false)
    expect(router.currentRoute.value.name).toBe('login')
  })

  it('resepsionis memakai density compact dan drawer bisa dibuka', async () => {
    const { wrapper } = await mountShell(ReceptionistShell, '/receptionist')

    expect(wrapper.find('[data-density="compact"]').exists()).toBe(true)
    expect(wrapper.text()).toContain('Dashboard')
    expect(wrapper.text()).toContain('Buat janji')
    expect(wrapper.find('[aria-label="Menu resepsionis"]').exists()).toBe(false)

    await wrapper.find('button[aria-label="Buka menu"]').trigger('click')

    expect(wrapper.find('[aria-label="Menu resepsionis"]').exists()).toBe(true)
  })
})
