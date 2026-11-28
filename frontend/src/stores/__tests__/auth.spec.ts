import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'

import { api } from '@/api/client'
import { useAuthStore } from '../auth'

const patient = { id: 7, name: 'Budi', email: 'budi@x.id', role: 'patient' } as const

describe('auth store', () => {
  beforeEach(() => {
    localStorage.clear()
    setActivePinia(createPinia())
    vi.restoreAllMocks()
  })

  it('menyimpan sesi dan token saat login', async () => {
    vi.spyOn(api, 'post').mockResolvedValue({ data: { data: { token: 'tok', user: patient } } })
    const auth = useAuthStore()

    await auth.login('budi@x.id', 'rahasia')

    expect(auth.isAuthenticated).toBe(true)
    expect(auth.role).toBe('patient')
    expect(localStorage.getItem('clinic.token')).toBe('tok')
  })

  it('menghapus sesi saat logout meski request gagal', async () => {
    vi.spyOn(api, 'post').mockRejectedValue(new Error('offline'))
    const auth = useAuthStore()
    auth.setSession('tok', patient)

    await auth.logout().catch(() => {})

    expect(auth.isAuthenticated).toBe(false)
    expect(localStorage.getItem('clinic.token')).toBeNull()
  })

  it('memulihkan token dari localStorage', () => {
    localStorage.setItem('clinic.token', 'tersimpan')
    setActivePinia(createPinia())

    expect(useAuthStore().token).toBe('tersimpan')
  })
})
