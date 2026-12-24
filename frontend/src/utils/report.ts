import type { Appointment, AppointmentStatus, Patient } from '@/types/domain'
import { appointmentCode, dateAtClinic, formatTime } from './format'

export type ReportPeriod = 'day' | 'week' | 'month'

export interface DateRange {
  from: string
  to: string
}

export const STATUS_LABELS: Record<AppointmentStatus, string> = {
  BOOKED: 'Dipesan',
  COMPLETED: 'Selesai',
  CANCELLED: 'Dibatalkan',
  NO_SHOW: 'Tidak hadir',
}

const toDate = (value: Date): string => value.toISOString().slice(0, 10)

/** Rentang tanggal klinik yang memuat `anchor`. Minggu dihitung Senin sampai Minggu. */
export function periodRange(period: ReportPeriod, anchor: string): DateRange {
  const [year = 0, month = 1, day = 1] = anchor.split('-').map(Number)
  const at = (y: number, m: number, d: number) => new Date(Date.UTC(y, m - 1, d))

  if (period === 'month') {
    return { from: toDate(at(year, month, 1)), to: toDate(at(year, month + 1, 0)) }
  }
  if (period === 'week') {
    const monday = day - ((at(year, month, day).getUTCDay() || 7) - 1)
    return { from: toDate(at(year, month, monday)), to: toDate(at(year, month, monday + 6)) }
  }
  return { from: anchor, to: anchor }
}

export interface ReportSummary {
  total: number
  byStatus: Record<AppointmentStatus, number>
  /** Tidak menghitung janji yang dibatalkan. */
  byDoctor: { name: string; total: number }[]
  viaPatient: number
  viaReceptionist: number
  newPatients: number
}

export function summarizeReport(
  appointments: Appointment[],
  patients: Patient[],
  range: DateRange,
): ReportSummary {
  const byStatus = { BOOKED: 0, COMPLETED: 0, CANCELLED: 0, NO_SHOW: 0 }
  for (const item of appointments) byStatus[item.status]++

  const active = appointments.filter((item) => item.status !== 'CANCELLED')
  const doctors = new Map<string, number>()
  for (const item of active) {
    const name = item.doctor?.name ?? `Dokter #${item.doctor_id}`
    doctors.set(name, (doctors.get(name) ?? 0) + 1)
  }

  return {
    total: appointments.length,
    byStatus,
    byDoctor: [...doctors]
      .map(([name, total]) => ({ name, total }))
      .sort((a, b) => b.total - a.total || a.name.localeCompare(b.name, 'id')),
    viaPatient: active.filter((item) => item.booked_by_role === 'patient').length,
    viaReceptionist: active.filter((item) => item.booked_by_role === 'receptionist').length,
    newPatients: patients.filter((patient) => {
      if (!patient.created_at) return false
      const date = dateAtClinic(patient.created_at)
      return date >= range.from && date <= range.to
    }).length,
  }
}

export const REPORT_HEADERS = ['Kode', 'Tanggal', 'Jam (WITA)', 'Pasien', 'No. RM', 'Dokter', 'Status']

/** Diagnosis sengaja tidak ikut: laporan operasional tidak memuat data medis. */
export function reportRows(appointments: Appointment[]): string[][] {
  return appointments.map((item) => [
    appointmentCode(item.id),
    dateAtClinic(item.slot_start),
    formatTime(item.slot_start),
    item.patient?.full_name ?? `Pasien #${item.patient_id}`,
    item.patient?.medical_record_no ?? '',
    item.doctor?.name ?? `Dokter #${item.doctor_id}`,
    STATUS_LABELS[item.status],
  ])
}

function csvCell(value: string): string {
  // Awalan tanda ini dibaca Excel sebagai rumus, padahal isinya bisa dari input pengguna.
  const safe = /^[=+\-@\t\r]/.test(value) ? `'${value}` : value
  return `"${safe.replace(/"/g, '""')}"`
}

export function toCsv(rows: string[][]): string {
  return rows.map((row) => row.map(csvCell).join(',')).join('\r\n')
}

export function downloadCsv(filename: string, rows: string[][]): void {
  // BOM supaya Excel membaca UTF-8 dengan benar.
  const blob = new Blob(['\uFEFF', toCsv(rows)], { type: 'text/csv;charset=utf-8' })
  const link = document.createElement('a')
  link.href = URL.createObjectURL(blob)
  link.download = filename
  link.click()
  URL.revokeObjectURL(link.href)
}
