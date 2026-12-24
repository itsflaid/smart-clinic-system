import { describe, expect, it } from 'vitest'

import {
  appointmentCode,
  dateAtClinic,
  nextClinicDays,
  pastPatientCancelWindow,
  slotVisualState,
  todayAtClinic,
} from '../format'

describe('format helpers', () => {
  it('membentuk kode janji enam digit dari id', () => {
    expect(appointmentCode(9)).toBe('JT-000009')
    expect(appointmentCode(1234567)).toBe('JT-1234567')
  })

  it('membuat tujuh hari berturut-turut dalam zona klinik', () => {
    const now = new Date('2026-12-01T00:00:00Z')
    const days = nextClinicDays(7, now)

    expect(days).toHaveLength(7)
    expect(days[0]?.date).toBe(todayAtClinic(now))
    expect(days[0]?.isoDay).toBe(2)
    expect(days[1]?.date).toBe('2026-12-02')
    expect(days[1]?.weekday).toBe('Sel')
  })

  it('mendeteksi batas pembatalan pasien dua jam', () => {
    const now = new Date('2026-12-01T02:00:00Z')
    const slot = '2026-12-01T04:00:00Z'

    expect(pastPatientCancelWindow(slot, now)).toBe(false)
    expect(pastPatientCancelWindow(slot, new Date('2026-12-01T02:01:00Z'))).toBe(true)
  })

  it('mengambil tanggal klinik (WITA), bukan tanggal UTC', () => {
    // 23:00 UTC tanggal 3 = 07:00 WITA tanggal 4
    expect(dateAtClinic('2026-12-03T23:00:00+00:00')).toBe('2026-12-04')
    expect(dateAtClinic('2026-12-04T00:00:00+00:00')).toBe('2026-12-04')
    expect(dateAtClinic('2026-12-04T15:59:00+00:00')).toBe('2026-12-04')
    expect(dateAtClinic('2026-12-04T16:00:00+00:00')).toBe('2026-12-05')
  })
})

describe('slotVisualState', () => {
  const now = new Date('2026-12-04T00:00:00Z')
  const at = (offsetMinutes: number, isAvailable: boolean) => ({
    start: new Date(now.getTime() + offsetMinutes * 60_000).toISOString(),
    end: new Date(now.getTime() + (offsetMinutes + 30) * 60_000).toISOString(),
    is_available: isAvailable,
  })

  it('slot yang dipesan orang lain berlabel taken', () => {
    expect(slotVisualState(at(180, false), null, now)).toBe('taken')
  })

  it('slot lampau, kurang dari 60 menit, atau lewat 30 hari berlabel unavailable', () => {
    expect(slotVisualState(at(-30, false), null, now)).toBe('unavailable')
    expect(slotVisualState(at(30, false), null, now)).toBe('unavailable')
    expect(slotVisualState(at(31 * 24 * 60, false), null, now)).toBe('unavailable')
  })

  it('slot terpilih dan tersedia', () => {
    const slot = at(180, true)
    expect(slotVisualState(slot, slot.start, now)).toBe('selected')
    expect(slotVisualState(slot, null, now)).toBe('available')
  })
})
