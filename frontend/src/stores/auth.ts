import { computed, ref } from 'vue'
import { defineStore } from 'pinia'

import { api } from '@/api/client'
import type { ApiSuccess, Role, User } from '@/types/api'

const TOKEN_KEY = 'clinic.token'

function readToken(): string | null {
  try {
    return localStorage.getItem(TOKEN_KEY)
  } catch {
    return null
  }
}

function writeToken(token: string | null): void {
  try {
    if (token) localStorage.setItem(TOKEN_KEY, token)
    else localStorage.removeItem(TOKEN_KEY)
  } catch {
    // Storage bisa diblokir (mode privat); sesi tetap hidup di memori.
  }
}

export interface RegisterPayload {
  name: string
  email: string
  password: string
  password_confirmation: string
  birth_date: string
  gender: 'L' | 'P'
  phone: string
  address?: string
}

export const useAuthStore = defineStore('auth', () => {
  const token = ref<string | null>(readToken())
  const user = ref<User | null>(null)

  const isAuthenticated = computed(() => token.value !== null)
  const role = computed<Role | null>(() => user.value?.role ?? null)

  function setSession(nextToken: string, nextUser: User): void {
    token.value = nextToken
    user.value = nextUser
    writeToken(nextToken)
  }

  function clearSession(): void {
    token.value = null
    user.value = null
    writeToken(null)
  }

  async function login(email: string, password: string): Promise<void> {
    const { data } = await api.post<ApiSuccess<{ token: string; user: User }>>('/auth/login', {
      email,
      password,
    })
    setSession(data.data.token, data.data.user)
  }

  async function register(payload: RegisterPayload): Promise<void> {
    const { data } = await api.post<ApiSuccess<{ token: string; user: User }>>(
      '/auth/register',
      payload,
    )
    setSession(data.data.token, data.data.user)
  }

  async function fetchMe(): Promise<void> {
    const { data } = await api.get<ApiSuccess<User>>('/auth/me')
    user.value = data.data
  }

  async function logout(): Promise<void> {
    try {
      await api.post('/auth/logout')
    } finally {
      clearSession()
    }
  }

  return {
    token,
    user,
    isAuthenticated,
    role,
    setSession,
    clearSession,
    login,
    register,
    fetchMe,
    logout,
  }
})
