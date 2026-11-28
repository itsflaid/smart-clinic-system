import { afterEach, describe, expect, it, vi } from 'vitest'
import { AxiosError, type AxiosResponse, type InternalAxiosRequestConfig } from 'axios'

import { ApiError, api, configureApiClient } from '../client'

function failWith(status: number | null, data?: unknown) {
  api.defaults.adapter = (config: InternalAxiosRequestConfig) => {
    const response =
      status === null
        ? undefined
        : ({ status, statusText: '', headers: {}, config, data } as AxiosResponse)
    return Promise.reject(new AxiosError('gagal', 'ERR', config, null, response))
  }
}

afterEach(() => {
  configureApiClient({ getToken: () => null, onUnauthorized: () => {} })
})

describe('api client', () => {
  it('memetakan error backend menjadi ApiError dengan code', async () => {
    failWith(409, { message: 'Slot sudah diambil.', code: 'SLOT_TAKEN' })

    const err = await api.get('/x').catch((e: unknown) => e)

    expect(err).toBeInstanceOf(ApiError)
    expect(err).toMatchObject({ status: 409, code: 'SLOT_TAKEN', message: 'Slot sudah diambil.' })
  })

  it('menyertakan errors per field untuk 422', async () => {
    failWith(422, {
      message: 'Tidak valid',
      code: 'VALIDATION_ERROR',
      errors: { email: ['wajib'] },
    })

    const err = (await api.post('/x').catch((e: unknown) => e)) as ApiError

    expect(err.errors).toEqual({ email: ['wajib'] })
  })

  it('memberi NETWORK_ERROR saat tidak ada respons', async () => {
    failWith(null)

    const err = (await api.get('/x').catch((e: unknown) => e)) as ApiError

    expect(err).toMatchObject({ status: 0, code: 'NETWORK_ERROR' })
  })

  it('memicu onUnauthorized hanya jika request membawa token', async () => {
    const onUnauthorized = vi.fn<() => void>()
    failWith(401, { message: 'x', code: 'UNAUTHENTICATED' })

    configureApiClient({ getToken: () => null, onUnauthorized })
    await api.get('/x').catch(() => {})
    expect(onUnauthorized).not.toHaveBeenCalled()

    configureApiClient({ getToken: () => 'abc', onUnauthorized })
    await api.get('/x').catch(() => {})
    expect(onUnauthorized).toHaveBeenCalledOnce()
  })
})
