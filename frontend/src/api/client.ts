import axios, { AxiosError } from 'axios'

import type { ApiErrorBody } from '@/types/api'
import { messageForCode } from './errors'

/** Error seragam untuk seluruh pemanggilan API. Cek `code`, bukan `message`. */
export class ApiError extends Error {
  readonly status: number
  readonly code: string
  readonly errors?: Record<string, string[]>

  constructor(status: number, code: string, message: string, errors?: Record<string, string[]>) {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.code = code
    this.errors = errors
  }
}

interface ClientHooks {
  getToken: () => string | null
  /** Dipanggil saat 401 untuk request yang membawa token (sesi kedaluwarsa). */
  onUnauthorized: () => void
}

let hooks: ClientHooks = { getToken: () => null, onUnauthorized: () => {} }

/** Dipanggil sekali di main.ts agar client tidak bergantung langsung pada store. */
export function configureApiClient(next: ClientHooks): void {
  hooks = next
}

export const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL ?? 'http://clinic-api.test/api/v1',
  headers: { Accept: 'application/json' },
  timeout: 15_000,
})

api.interceptors.request.use((config) => {
  const token = hooks.getToken()
  if (token) config.headers.Authorization = `Bearer ${token}`
  return config
})

api.interceptors.response.use(
  (response) => response,
  (error: AxiosError<ApiErrorBody>) => {
    const response = error.response

    if (!response) {
      return Promise.reject(new ApiError(0, 'NETWORK_ERROR', messageForCode('NETWORK_ERROR')))
    }

    const body = response.data
    const code = typeof body?.code === 'string' ? body.code : 'SERVER_ERROR'
    const message = body?.message || messageForCode(code)

    if (response.status === 401 && error.config?.headers?.Authorization) {
      hooks.onUnauthorized()
    }

    return Promise.reject(new ApiError(response.status, code, message, body?.errors))
  },
)
