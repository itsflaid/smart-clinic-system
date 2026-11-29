import { ref, shallowRef, type Ref, type ShallowRef } from 'vue'

import { ApiError } from '@/api/client'
import { messageForCode } from '@/api/errors'

export interface ApiState<T> {
  data: ShallowRef<T | null>
  loading: Ref<boolean>
  error: Ref<string | null>
  errorCode: Ref<string | null>
  run: (loader: () => Promise<T>) => Promise<T | null>
  reset: () => void
}

/**
 * State UI bersama untuk halaman yang memuat data: loading, error, dan retry.
 * Bukan pengganti validasi/aturan bisnis backend.
 */
export function useApiState<T>(): ApiState<T> {
  const data = shallowRef<T | null>(null)
  const loading = ref(false)
  const error = ref<string | null>(null)
  const errorCode = ref<string | null>(null)

  function reset(): void {
    data.value = null
    error.value = null
    errorCode.value = null
  }

  async function run(loader: () => Promise<T>): Promise<T | null> {
    loading.value = true
    error.value = null
    errorCode.value = null

    try {
      const result = await loader()
      data.value = result
      return result
    } catch (cause) {
      if (cause instanceof ApiError) {
        error.value = cause.message || messageForCode(cause.code)
        errorCode.value = cause.code
      } else {
        error.value =
          cause instanceof Error && cause.message
            ? cause.message
            : messageForCode('SERVER_ERROR')
        errorCode.value = 'SERVER_ERROR'
      }
      return null
    } finally {
      loading.value = false
    }
  }

  return { data, loading, error, errorCode, run, reset }
}
