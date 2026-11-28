import { describe, expect, it, vi } from 'vitest'

import { resolveNavigation, type GuardAuth } from '../guard'
import type { Role, User } from '@/types/api'

type Target = Parameters<typeof resolveNavigation>[0]

const route = (name: string, meta: Target['meta'] = {}, fullPath = `/${name}`): Target =>
  ({ name, meta, fullPath }) as Target

function makeAuth(role: Role | null, overrides: Partial<GuardAuth> = {}): GuardAuth {
  const user: User | null = role ? { id: 1, name: 'A', email: 'a@x.id', role } : null
  return {
    isAuthenticated: role !== null,
    user,
    role,
    fetchMe: vi.fn<() => Promise<void>>().mockResolvedValue(undefined),
    clearSession: vi.fn<() => void>(),
    ...overrides,
  }
}

describe('resolveNavigation', () => {
  it('mengalihkan tamu ke login (membawa redirect) untuk halaman terproteksi', async () => {
    const result = await resolveNavigation(
      route('patient-home', { roles: ['patient'] }),
      makeAuth(null),
    )
    expect(result).toEqual({ name: 'login', query: { redirect: '/patient-home' } })
  })

  it('membiarkan tamu membuka halaman publik', async () => {
    expect(await resolveNavigation(route('login', { guestOnly: true }), makeAuth(null))).toBe(true)
  })

  it('menolak role yang salah dengan forbidden', async () => {
    const result = await resolveNavigation(
      route('receptionist-home', { roles: ['receptionist'] }),
      makeAuth('patient'),
    )
    expect(result).toEqual({ name: 'forbidden' })
  })

  it('mengizinkan role yang benar', async () => {
    const result = await resolveNavigation(
      route('patient-home', { roles: ['patient'] }),
      makeAuth('patient'),
    )
    expect(result).toBe(true)
  })

  it('mengalihkan user login dari halaman tamu ke beranda role-nya', async () => {
    const result = await resolveNavigation(
      route('login', { guestOnly: true }),
      makeAuth('receptionist'),
    )
    expect(result).toEqual({ name: 'receptionist-home' })
  })

  it('mengarahkan pintu masuk home ke beranda sesuai role', async () => {
    expect(await resolveNavigation(route('home'), makeAuth('patient'))).toEqual({
      name: 'patient-home',
    })
  })

  it('memuat profil bila token ada tetapi user belum dimuat', async () => {
    const fetchMe = vi.fn<() => Promise<void>>()
    const auth = makeAuth('patient', { user: null, role: null, isAuthenticated: true, fetchMe })
    fetchMe.mockImplementation(async () => {
      auth.user = { id: 1, name: 'A', email: 'a@x.id', role: 'patient' }
      auth.role = 'patient'
    })

    const result = await resolveNavigation(route('patient-home', { roles: ['patient'] }), auth)

    expect(fetchMe).toHaveBeenCalledOnce()
    expect(result).toBe(true)
  })

  it('membersihkan sesi dan ke login bila fetchMe gagal', async () => {
    const clearSession = vi.fn<() => void>()
    const auth = makeAuth('patient', {
      user: null,
      role: null,
      isAuthenticated: true,
      fetchMe: vi.fn<() => Promise<void>>().mockRejectedValue(new Error('401')),
      clearSession,
    })

    const result = await resolveNavigation(route('patient-home', { roles: ['patient'] }), auth)

    expect(clearSession).toHaveBeenCalledOnce()
    expect(result).toEqual({ name: 'login' })
  })
})
