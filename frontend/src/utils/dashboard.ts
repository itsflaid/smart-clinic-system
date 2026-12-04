import type { Appointment, Doctor } from '@/types/domain'
import {
  dateAtClinic,
  formatDateShort,
  isoDayAtClinic,
  nextClinicDays,
  practicingToday,
  todayAtClinic,
} from './format'

/** Cermin config/clinic.php (slot_minutes), hanya untuk menghitung kapasitas tampilan. */
export const SLOT_MINUTES = 30

export interface DashboardSummary {
  /** Janji hari ini yang belum dibatalkan. */
  activeToday: number
  completedToday: number
  cancelledToday: number
  noShowToday: number
  /** BOOKED yang jamnya masih di depan (semua tanggal), terdekat dulu. */
  upcoming: Appointment[]
  /** BOOKED yang jamnya sudah lewat tapi belum ditandai selesai / tidak hadir, terlama dulu. */
  overdue: Appointment[]
  /** Bagian `upcoming` yang jatuh hari ini (zona klinik). */
  upcomingToday: number
  /** Janji BOOKED terdekat berikutnya, bisa hari ini atau hari lain. */
  next: Appointment | null
  /** Janji hari ini (belum dibatalkan) yang dibuat pasien sendiri. */
  viaPatientToday: number
  /** Janji hari ini (belum dibatalkan) yang dibuat resepsionis. */
  viaReceptionistToday: number
}

export interface DoctorDayCard {
  doctorId: number
  name: string
  specialization: string | null
  appointments: Appointment[]
  /** Janji hari ini yang belum dibatalkan. */
  activeCount: number
  /** Jumlah slot praktik hari ini menurut jadwal mingguan (0 jika tidak diketahui). */
  capacity: number
}

const startMs = (item: Appointment): number => new Date(item.slot_start).getTime()
const byStart = (a: Appointment, b: Appointment): number => startMs(a) - startMs(b)

function toMinutes(time: string): number {
  const [hour = '0', minute = '0'] = time.split(':')
  return Number(hour) * 60 + Number(minute)
}

/**
 * @param todayItems semua janji (semua status) pada tanggal klinik hari ini
 * @param booked     semua janji berstatus BOOKED, tanpa batas tanggal
 */
export function summarizeDashboard(
  todayItems: Appointment[],
  booked: Appointment[],
  now = new Date(),
): DashboardSummary {
  const count = (status: Appointment['status']) =>
    todayItems.filter((item) => item.status === status).length
  const nowMs = now.getTime()
  const sorted = booked.filter((item) => item.status === 'BOOKED').sort(byStart)
  const overdue = sorted.filter((item) => startMs(item) <= nowMs)
  const upcoming = sorted.filter((item) => startMs(item) > nowMs)
  const todayDate = todayAtClinic(now)
  const cancelledToday = count('CANCELLED')

  const activeTodayItems = todayItems.filter((item) => item.status !== 'CANCELLED')

  return {
    activeToday: activeTodayItems.length,
    completedToday: count('COMPLETED'),
    cancelledToday,
    noShowToday: count('NO_SHOW'),
    upcoming,
    overdue,
    upcomingToday: upcoming.filter((item) => dateAtClinic(item.slot_start) === todayDate).length,
    next: upcoming[0] ?? null,
    viaPatientToday: activeTodayItems.filter((item) => item.booked_by_role === 'patient').length,
    viaReceptionistToday: activeTodayItems.filter((item) => item.booked_by_role === 'receptionist').length,
  }
}

/** Jumlah slot praktik dokter pada hari ini (zona klinik) dari jadwal mingguannya. */
export function doctorCapacityToday(doctor: Doctor, now = new Date()): number {
  const day = isoDayAtClinic(now)
  return (doctor.schedules ?? [])
    .filter((schedule) => schedule.day_of_week === day)
    .reduce(
      (total, schedule) =>
        total +
        Math.max(
          0,
          Math.floor((toMinutes(schedule.end_time) - toMinutes(schedule.start_time)) / SLOT_MINUTES),
        ),
      0,
    )
}

/**
 * Satu kartu per dokter yang praktik hari ini (walau belum ada janji), ditambah dokter
 * yang punya janji hari ini tapi tidak ada di daftar dokter (mis. sudah nonaktif).
 */
export function buildDoctorCards(
  doctors: Doctor[],
  todayItems: Appointment[],
  now = new Date(),
): DoctorDayCard[] {
  const grouped = new Map<number, Appointment[]>()
  for (const item of [...todayItems].sort(byStart)) {
    const list = grouped.get(item.doctor_id) ?? []
    list.push(item)
    grouped.set(item.doctor_id, list)
  }

  const card = (
    doctorId: number,
    name: string,
    specialization: string | null,
    appointments: Appointment[],
    capacity: number,
  ): DoctorDayCard => ({
    doctorId,
    name,
    specialization,
    appointments,
    activeCount: appointments.filter((item) => item.status !== 'CANCELLED').length,
    capacity,
  })

  const cards = new Map<number, DoctorDayCard>()
  for (const doctor of doctors) {
    const appointments = grouped.get(doctor.id) ?? []
    const practicing = doctor.is_active && practicingToday(doctor, now)
    if (!practicing && appointments.length === 0) continue
    cards.set(
      doctor.id,
      card(doctor.id, doctor.name, doctor.specialization, appointments, doctorCapacityToday(doctor, now)),
    )
  }

  for (const [doctorId, appointments] of grouped) {
    if (cards.has(doctorId)) continue
    const doctor = appointments[0]?.doctor
    cards.set(
      doctorId,
      card(doctorId, doctor?.name ?? `Dokter #${doctorId}`, doctor?.specialization ?? null, appointments, 0),
    )
  }

  return [...cards.values()].sort((a, b) => a.name.localeCompare(b.name, 'id'))
}

/** "Hari ini" / "Besok" / "5 Des 2026" untuk timestamp janji. */
export function dayLabel(iso: string, now = new Date()): string {
  const date = dateAtClinic(iso)
  const [today, tomorrow] = nextClinicDays(2, now)
  if (date === today?.date) return 'Hari ini'
  if (date === tomorrow?.date) return 'Besok'
  return formatDateShort(date)
}

export function sourceLabel(item: Appointment): string | null {
  if (item.booked_by_role === 'patient') return 'Via pasien'
  if (item.booked_by_role === 'receptionist') return 'Via resepsionis'
  return null
}
