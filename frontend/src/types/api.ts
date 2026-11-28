/** Kontrak API: lihat ARCHITECTURE.md §6. */

export type Role = 'patient' | 'receptionist'

export interface User {
  id: number
  name: string
  email: string
  role: Role
}

export interface ApiSuccess<T> {
  data: T
  meta?: Record<string, unknown>
}

/** Kode error stabil dari backend, ditambah NETWORK_ERROR yang dibuat klien. */
export type ErrorCode =
  | 'UNAUTHENTICATED'
  | 'FORBIDDEN'
  | 'NOT_FOUND'
  | 'METHOD_NOT_ALLOWED'
  | 'SLOT_TAKEN'
  | 'PATIENT_OVERLAP'
  | 'INVALID_STATE_TRANSITION'
  | 'VALIDATION_ERROR'
  | 'SLOT_INVALID'
  | 'SLOT_IN_PAST'
  | 'SLOT_TOO_SOON'
  | 'SLOT_TOO_FAR'
  | 'CANCEL_WINDOW_PASSED'
  | 'TOO_MANY_REQUESTS'
  | 'HTTP_ERROR'
  | 'SERVER_ERROR'
  | 'NETWORK_ERROR'

export interface ApiErrorBody {
  message: string
  code: ErrorCode | (string & {})
  errors?: Record<string, string[]>
}
