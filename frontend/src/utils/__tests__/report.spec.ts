import { describe, expect, it } from 'vitest'

import type { Appointment, Patient } from '@/types/domain'
import { periodRange, summarizeReport, toCsv } from '../report'

describe('laporan', () => {
  it('menghitung rentang harian, mingguan Senin-Minggu, dan bulanan', () => {
    expect(periodRange('day', '2026-12-24')).toEqual({ from: '2026-12-24', to: '2026-12-24' })
    expect(periodRange('week', '2026-12-24')).toEqual({ from: '2026-12-21', to: '2026-12-27' })
    expect(periodRange('week', '2027-01-03')).toEqual({ from: '2026-12-28', to: '2027-01-03' })
    expect(periodRange('month', '2027-02-10')).toEqual({ from: '2027-02-01', to: '2027-02-28' })
  })

  it('merangkum status, dokter, dan pasien baru menurut tanggal klinik', () => {
    const item = (status: Appointment['status'], name: string) =>
      ({ status, doctor: { name }, booked_by_role: 'patient' }) as Appointment
    const summary = summarizeReport(
      [item('COMPLETED', 'A'), item('CANCELLED', 'A'), item('BOOKED', 'B'), item('BOOKED', 'B')],
      // 16:30 UTC tanggal 23 sudah tanggal 24 di WITA.
      [{ created_at: '2026-12-23T16:30:00Z' }, { created_at: '2026-12-22T00:00:00Z' }] as Patient[],
      { from: '2026-12-24', to: '2026-12-24' },
    )

    expect(summary.total).toBe(4)
    expect(summary.byStatus.CANCELLED).toBe(1)
    expect(summary.byDoctor).toEqual([
      { name: 'B', total: 2 },
      { name: 'A', total: 1 },
    ])
    expect(summary.viaPatient).toBe(3)
    expect(summary.newPatients).toBe(1)
  })

  it('meng-escape kutip dan menetralkan rumus di CSV', () => {
    expect(toCsv([['=SUM(A1)', 'Budi "B", S.Kom']])).toBe('"\'=SUM(A1)","Budi ""B"", S.Kom"')
  })
})
