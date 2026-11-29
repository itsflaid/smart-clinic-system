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

/** ISO day-of-week (1 = Senin … 7 = Minggu) di zona waktu klinik. */
export function isoDayAtClinic(now = new Date()): number {
  const parts = new Intl.DateTimeFormat('en-US', {
    timeZone: CLINIC_TIMEZONE,
    weekday: 'short',
  }).formatToParts(now)
  const label = parts.find((item) => item.type === 'weekday')?.value ?? 'Mon'
  return ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].indexOf(label) || 7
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

export type SlotVisualState = 'selected' | 'taken' | 'unavailable' | 'available'

export function slotVisualState(slot: Slot, selected: string | null, now = new Date()): SlotVisualState {
  if (selected === slot.start) return 'selected'
  if (!slot.is_available) {
    return new Date(slot.start).getTime() <= now.getTime() ? 'unavailable' : 'taken'
  }
  return 'available'
}
