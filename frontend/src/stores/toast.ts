import { ref } from 'vue'
import { defineStore } from 'pinia'

export type ToastKind = 'success' | 'info' | 'warning' | 'error'

export interface Toast {
  id: number
  kind: ToastKind
  message: string
}

export const useToastStore = defineStore('toast', () => {
  const items = ref<Toast[]>([])
  let nextId = 0

  function push(kind: ToastKind, message: string): number {
    const id = ++nextId
    items.value.push({ id, kind, message })
    return id
  }

  function dismiss(id: number): void {
    items.value = items.value.filter((toast) => toast.id !== id)
  }

  function clear(): void {
    items.value = []
  }

  return {
    items,
    push,
    dismiss,
    clear,
    success: (message: string) => push('success', message),
    info: (message: string) => push('info', message),
    warning: (message: string) => push('warning', message),
    error: (message: string) => push('error', message),
  }
})
