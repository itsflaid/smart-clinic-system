import { describe, it, expect } from 'vitest'

import { isKnownErrorCode, messageForCode } from '../errors'

describe('messageForCode', () => {
  it('mengembalikan pesan Indonesia untuk kode dikenal', () => {
    expect(messageForCode('SLOT_TAKEN')).toContain('slot lain')
  })

  it('memakai fallback untuk kode tak dikenal', () => {
    expect(messageForCode('KODE_ASING')).toBe(messageForCode('SERVER_ERROR'))
    expect(messageForCode('KODE_ASING', 'cadangan')).toBe('cadangan')
  })

  it('mengenali kode yang valid', () => {
    expect(isKnownErrorCode('PATIENT_OVERLAP')).toBe(true)
    expect(isKnownErrorCode('x')).toBe(false)
  })
})
