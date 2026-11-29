import { describe, expect, it } from 'vitest'

import { nextClinicDays, pastPatientCancelWindow, todayAtClinic } from '../format'

describe('format helpers', () => {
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
})
