import { describe, expect, it } from 'vitest'

import type { Appointment, Doctor } from '@/types/domain'
import { buildDoctorCards, dayLabel, doctorCapacityToday, sourceLabel, summarizeDashboard } from '../dashboard'

// Jumat 4 Des 2026, 11:00 WITA
const now = new Date('2026-12-04T03:00:00Z')

function appt(
  id: number,
  start: string,
  status: Appointment['status'] = 'BOOKED',
  doctorId = 1,
  bookedByRole?: Appointment['booked_by_role'],
): Appointment {
  return {
    id,
    doctor_id: doctorId,
    patient_id: id,
    booked_by: 1,
    booked_by_role: bookedByRole,
    slot_start: start,
    slot_end: start,
    status,
    doctor: { id: doctorId, name: `dr. ${doctorId}`, specialization: 'Umum' },
  }
}

const doctor = (id: number, overrides: Partial<Doctor> = {}): Doctor => ({
  id,
  name: `dr. ${id}`,
  specialization: 'Umum',
  is_active: true,
  schedules: [
    { day_of_week: 5, start_time: '08:00', end_time: '12:00' },
    { day_of_week: 5, start_time: '13:00', end_time: '17:00' },
  ],
  ...overrides,
})

describe('summarizeDashboard', () => {
  const todayItems = [
    appt(1, '2026-12-04T01:00:00Z', 'COMPLETED'),
    appt(2, '2026-12-04T02:00:00Z', 'BOOKED'), // 10:00 WITA, sudah lewat
    appt(3, '2026-12-04T06:00:00Z', 'BOOKED'), // 14:00 WITA, belum
    appt(4, '2026-12-04T05:00:00Z', 'CANCELLED'),
    appt(5, '2026-12-04T00:00:00Z', 'NO_SHOW'),
  ]
  const booked = [
    appt(3, '2026-12-04T06:00:00Z'),
    appt(2, '2026-12-04T02:00:00Z'),
    appt(9, '2026-12-05T01:00:00Z'), // besok
    appt(8, '2026-12-03T01:00:00Z'), // kemarin, tidak pernah ditandai
  ]

  it('menghitung janji hari ini tanpa yang dibatalkan', () => {
    const summary = summarizeDashboard(todayItems, booked, now)
    expect(summary.activeToday).toBe(4)
    expect(summary.completedToday).toBe(1)
    expect(summary.cancelledToday).toBe(1)
    expect(summary.noShowToday).toBe(1)
  })

  it('memisahkan perlu ditindak (jam lewat) dari mendatang, terurut', () => {
    const summary = summarizeDashboard(todayItems, booked, now)
    expect(summary.overdue.map((item) => item.id)).toEqual([8, 2])
    expect(summary.upcoming.map((item) => item.id)).toEqual([3, 9])
    expect(summary.upcomingToday).toBe(1)
    expect(summary.next?.id).toBe(3)
  })

  it('kasus dashboard kosong tapi ada janji besok: next tetap terisi', () => {
    const summary = summarizeDashboard([], [appt(9, '2026-12-05T01:00:00Z')], now)
    expect(summary.activeToday).toBe(0)
    expect(summary.upcomingToday).toBe(0)
    expect(summary.next?.id).toBe(9)
  })

  it('mengabaikan status selain BOOKED pada daftar booked', () => {
    const summary = summarizeDashboard([], [appt(1, '2026-12-05T01:00:00Z', 'CANCELLED')], now)
    expect(summary.next).toBeNull()
    expect(summary.upcoming).toHaveLength(0)
  })

  it('menghitung via pasien/resepsionis dari janji hari ini yang belum dibatalkan', () => {
    const summary = summarizeDashboard(
      [
        appt(1, '2026-12-04T01:00:00Z', 'BOOKED', 1, 'patient'),
        appt(2, '2026-12-04T02:00:00Z', 'COMPLETED', 1, 'receptionist'),
        appt(3, '2026-12-04T03:00:00Z', 'CANCELLED', 1, 'patient'),
        appt(4, '2026-12-04T04:00:00Z', 'NO_SHOW', 1, 'receptionist'),
      ],
      [],
      now,
    )

    expect(summary.viaPatientToday).toBe(1)
    expect(summary.viaReceptionistToday).toBe(2)
  })
})

describe('doctorCapacityToday / buildDoctorCards', () => {
  it('menjumlah slot 30 menit semua blok jadwal hari ini', () => {
    expect(doctorCapacityToday(doctor(1), now)).toBe(16)
    expect(doctorCapacityToday(doctor(1, { schedules: [{ day_of_week: 1, start_time: '08:00', end_time: '12:00' }] }), now)).toBe(0)
  })

  it('memuat dokter yang praktik walau belum ada janji, dan menghitung terisi tanpa yang batal', () => {
    const cards = buildDoctorCards(
      [doctor(1), doctor(2, { is_active: false })],
      [appt(1, '2026-12-04T02:00:00Z', 'BOOKED', 1), appt(2, '2026-12-04T03:00:00Z', 'CANCELLED', 1)],
      now,
    )
    expect(cards).toHaveLength(1)
    expect(cards[0]).toMatchObject({ doctorId: 1, activeCount: 1, capacity: 16 })
    expect(cards[0]?.appointments).toHaveLength(2)
  })

  it('tetap menampilkan dokter yang tidak ada di daftar tapi punya janji hari ini', () => {
    const cards = buildDoctorCards([], [appt(1, '2026-12-04T02:00:00Z', 'BOOKED', 7)], now)
    expect(cards).toHaveLength(1)
    expect(cards[0]).toMatchObject({ doctorId: 7, name: 'dr. 7', capacity: 0, activeCount: 1 })
  })
})

describe('dayLabel', () => {
  it('Hari ini / Besok / tanggal pendek, berdasarkan tanggal WITA', () => {
    expect(dayLabel('2026-12-04T06:00:00Z', now)).toBe('Hari ini')
    expect(dayLabel('2026-12-05T01:00:00Z', now)).toBe('Besok')
    expect(dayLabel('2026-12-07T01:00:00Z', now)).toBe('7 Des 2026')
    // 16:00 UTC = 00:00 WITA tanggal berikutnya
    expect(dayLabel('2026-12-04T16:00:00Z', now)).toBe('Besok')
  })
})

describe('sourceLabel', () => {
  it('mengembalikan label sumber atau null', () => {
    expect(sourceLabel(appt(1, '2026-12-04T01:00:00Z', 'BOOKED', 1, 'patient'))).toBe('Via pasien')
    expect(sourceLabel(appt(2, '2026-12-04T01:00:00Z', 'BOOKED', 1, 'receptionist'))).toBe(
      'Via resepsionis',
    )
    expect(sourceLabel(appt(3, '2026-12-04T01:00:00Z'))).toBeNull()
  })
})
