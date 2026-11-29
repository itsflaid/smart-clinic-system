import { describe, expect, it } from 'vitest'

import { ApiError } from '@/api/client'
import { useApiState } from '../useApiState'

describe('useApiState', () => {
  it('menyimpan hasil dan mengelola status loading', async () => {
    const state = useApiState<number>()

    const result = await state.run(async () => 42)

    expect(result).toBe(42)
    expect(state.data.value).toBe(42)
    expect(state.loading.value).toBe(false)
    expect(state.error.value).toBeNull()
  })

  it('mencatat code error API untuk penanganan khusus', async () => {
    const state = useApiState<string>()
    const cause = new ApiError(409, 'SLOT_TAKEN', 'Slot baru saja diambil.', {})

    const result = await state.run(() => Promise.reject(cause))

    expect(result).toBeNull()
    expect(state.error.value).toBe('Slot baru saja diambil.')
    expect(state.errorCode.value).toBe('SLOT_TAKEN')
  })

  it('reset mengosongkan data dan error', async () => {
    const state = useApiState<number>()
    await state.run(async () => 1)
    await state.run(() => Promise.reject(new Error('offline')))
    state.reset()

    expect(state.data.value).toBeNull()
    expect(state.error.value).toBeNull()
    expect(state.errorCode.value).toBeNull()
  })
})
