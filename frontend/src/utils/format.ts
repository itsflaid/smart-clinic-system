import type { Doctor, Slot } from '@/types/domain'

export const CLINIC_TIMEZONE = 'Asia/Makassar'

const MONTH_NAMES = [
  'Januari',
  'Februari',
  'Maret',
  'April',
  'Mei',
  'Juni',
  'Juli',
  'Agustus',
  'September',
  'Oktober',
  'November',
  'Desember',
]
const MONTH_SHORT = MONTH_NAMES.map((month) => month.slice(0, 3))
const WEEKDAY_SHORT = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min']

export interface ClinicDay {
  date: string
  weekday: string
  dayNumber: string
  /** ISO day-of-week (1 = Senin … 7 = Minggu). */
  isoDay: number
}

/** Deretan tanggal WITA mulai hari ini, dipakai DayStrip. */
export function nextClinicDays(count = 7, now = new Date()): ClinicDay[] {
  const [year, month, day] = todayAtClinic(now).split('-').map(Number)
  const start = Date.UTC(year!, month! - 1, day!)

  return Array.from({ length: count }, (_, index) => {
    const current = new Date(start + index * 86_400_000)
    const isoDay = current.getUTCDay() || 7
    return {
      date: current.toISOString().slice(0, 10),
      weekday: WEEKDAY_SHORT[isoDay - 1] ?? '',
      dayNumber: String(current.getUTCDate()),
      isoDay,
    }
  })
}

/** Tanggal lokal klinik (YYYY-MM-DD), bukan UTC. */
export function todayAtClinic(now = new Date()): string {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: CLINIC_TIMEZONE,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(now)
  const part = (type: string) => parts.find((item) => item.type === type)?.value ?? ''
  return `${part('year')}-${part('month')}-${part('day')}`
}

/** Tanggal lokal klinik (YYYY-MM-DD) dari timestamp ISO/UTC dari API. */
export function dateAtClinic(iso: string): string {
  return todayAtClinic(new Date(iso))
}

/** ISO day-of-week (1 = Senin … 7 = Minggu) di zona waktu klinik. */
export function isoDayAtClinic(now = new Date()): number {
  const parts = new Intl.DateTimeFormat('en-US', {
    timeZone: CLINIC_TIMEZONE,
    weekday: 'short',
  }).formatToParts(now)
  const label = parts.find((item) => item.type === 'weekday')?.value ?? 'Mon'
  return ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].indexOf(label) || 7
}

/** Kode janji yang dibaca manusia, diturunkan dari id seperti nomor RM. */
export function appointmentCode(id: number): string {
  return `JT-${String(id).padStart(6, '0')}`
}

export function formatTime(iso: string): string {
  return new Intl.DateTimeFormat('id-ID', {
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
    timeZone: CLINIC_TIMEZONE,
  }).format(new Date(iso))
}

export function formatDateLong(iso: string): string {
  const date = new Date(iso)
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: CLINIC_TIMEZONE,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(date)
  const part = (type: string) => Number(parts.find((item) => item.type === type)?.value ?? 0)
  const weekday = new Intl.DateTimeFormat('id-ID', {
    weekday: 'long',
    timeZone: CLINIC_TIMEZONE,
  }).format(date)
  return `${weekday}, ${part('day')} ${MONTH_NAMES[part('month') - 1]} ${part('year')}`
}

export function formatDateShort(value: string): string {
  const date = new Date(`${value}T00:00:00Z`)
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: CLINIC_TIMEZONE,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(date)
  const part = (type: string) => Number(parts.find((item) => item.type === type)?.value ?? 0)
  return `${part('day')} ${MONTH_SHORT[part('month') - 1]} ${part('year')}`
}

export function practicingToday(doctor: Doctor, now = new Date()): boolean {
  return Boolean(doctor.schedules?.some((schedule) => schedule.day_of_week === isoDayAtClinic(now)))
}

/** BR-04: pasien hanya bisa membatalkan sebelum H−2 jam. */
export function pastPatientCancelWindow(iso: string, now = new Date()): boolean {
  return now.getTime() > new Date(iso).getTime() - 2 * 60 * 60 * 1000
}

export type SlotVisualState = 'selected' | 'taken' | 'unavailable' | 'available'

/**
 * Cermin config/clinic.php (min_lead_minutes, booking_horizon_days), hanya untuk
 * membedakan label "terisi" vs "tidak tersedia". Penentu akhir tetap server.
 */
export const BOOKING_LEAD_MINUTES = 60
export const BOOKING_HORIZON_DAYS = 30

/**
 * Slot tidak tersedia karena sudah lewat / terlalu dekat / di luar horizon
 * ('unavailable'), bukan karena dipesan orang lain ('taken'), DESIGN.md §SlotPicker.
 */
export function slotVisualState(slot: Slot, selected: string | null, now = new Date()): SlotVisualState {
  if (selected === slot.start) return 'selected'
  if (!slot.is_available) {
    const start = new Date(slot.start).getTime()
    const earliest = now.getTime() + BOOKING_LEAD_MINUTES * 60_000
    const latest = now.getTime() + BOOKING_HORIZON_DAYS * 86_400_000
    return start < earliest || start > latest ? 'unavailable' : 'taken'
  }
  return 'available'
}
