import type { ErrorCode } from '@/types/api'

/** Pesan default Bahasa Indonesia per kode error (NFR-07). */
const MESSAGES: Record<ErrorCode, string> = {
  UNAUTHENTICATED: 'Sesi berakhir. Silakan login kembali.',
  FORBIDDEN: 'Anda tidak berhak melakukan aksi ini.',
  NOT_FOUND: 'Data tidak ditemukan.',
  METHOD_NOT_ALLOWED: 'Aksi tidak diizinkan.',
  SLOT_TAKEN: 'Slot ini baru saja diambil pasien lain. Silakan pilih slot lain.',
  PATIENT_OVERLAP: 'Anda sudah punya jadwal pada jam yang sama.',
  INVALID_STATE_TRANSITION: 'Status janji temu sudah berubah. Muat ulang halaman.',
  VALIDATION_ERROR: 'Data yang dikirim tidak valid.',
  SLOT_INVALID: 'Slot tidak tersedia untuk dokter ini.',
  SLOT_IN_PAST: 'Slot sudah lewat.',
  SLOT_TOO_SOON: 'Slot terlalu dekat dengan waktu sekarang.',
  SLOT_TOO_FAR: 'Slot terlalu jauh ke depan.',
  CANCEL_WINDOW_PASSED: 'Pembatalan sudah melewati batas waktu.',
  TOO_MANY_REQUESTS: 'Terlalu banyak permintaan. Coba lagi sebentar.',
  HTTP_ERROR: 'Permintaan tidak dapat diproses.',
  SERVER_ERROR: 'Terjadi kesalahan pada server. Coba lagi nanti.',
  NETWORK_ERROR: 'Tidak dapat terhubung ke server. Periksa koneksi Anda.',
}

export function isKnownErrorCode(code: string): code is ErrorCode {
  return code in MESSAGES
}

/** Pesan untuk pengguna; memakai fallback jika kode tidak dikenal. */
export function messageForCode(code: string, fallback = MESSAGES.SERVER_ERROR): string {
  return isKnownErrorCode(code) ? MESSAGES[code] : fallback
}
