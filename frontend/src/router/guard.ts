import type { RouteLocationNormalized, RouteLocationRaw } from 'vue-router'

import type { Role, User } from '@/types/api'

declare module 'vue-router' {
  interface RouteMeta {
    /** Wajib login. */
    requiresAuth?: boolean
    /** Batasi ke role tertentu (implisit requiresAuth). */
    roles?: Role[]
    /** Hanya untuk tamu (login/register); user login dialihkan ke beranda role-nya. */
    guestOnly?: boolean
  }
}

/** Bagian store auth yang dibutuhkan guard (memudahkan pengujian). */
export interface GuardAuth {
  isAuthenticated: boolean
  user: User | null
  role: Role | null
  fetchMe: () => Promise<void>
  clearSession: () => void
}

type GuardTarget = Pick<RouteLocationNormalized, 'name' | 'meta' | 'fullPath'>

const HOME_BY_ROLE: Record<Role, string> = {
  patient: 'patient-home',
  receptionist: 'receptionist-home',
}

export function homeFor(role: Role): RouteLocationRaw {
  return { name: HOME_BY_ROLE[role] }
}

/** Mengembalikan `true` untuk lanjut, atau lokasi tujuan pengalihan. */
export async function resolveNavigation(
  to: GuardTarget,
  auth: GuardAuth,
): Promise<true | RouteLocationRaw> {
  const needsAuth = Boolean(to.meta.requiresAuth || to.meta.roles)
  const isEntry = to.name === 'home'

  if (!auth.isAuthenticated) {
    if (needsAuth || isEntry) return { name: 'login', query: { redirect: to.fullPath } }
    return true
  }

  // Token ada tapi profil belum dimuat (mis. setelah refresh halaman).
  if (!auth.user) {
    try {
      await auth.fetchMe()
    } catch {
      auth.clearSession()
      return needsAuth || isEntry ? { name: 'login' } : true
    }
  }

  const role = auth.role
  if (!role) {
    auth.clearSession()
    return { name: 'login' }
  }

  if (isEntry || to.meta.guestOnly) return homeFor(role)
  if (to.meta.roles && !to.meta.roles.includes(role)) return { name: 'forbidden' }

  return true
}
