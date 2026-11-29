import { afterEach, describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

import BaseButton from '../BaseButton.vue'
import BaseInput from '../BaseInput.vue'
import ConfirmDialog from '../ConfirmDialog.vue'
import DataTable from '../DataTable.vue'
import StatusBadge from '../StatusBadge.vue'
import ToastHost from '../ToastHost.vue'
import { useToastStore } from '@/stores/toast'
import type { AppointmentStatus } from '@/types/domain'

afterEach(() => {
  document.body.innerHTML = ''
})

describe('BaseButton', () => {
  it('menonaktifkan tombol dan menampilkan spinner saat loading', async () => {
    const wrapper = mount(BaseButton, { slots: { default: 'Simpan' } })
    await wrapper.setProps({ loading: true })

    expect(wrapper.find('button').attributes('disabled')).toBeDefined()
    expect(wrapper.find('button').attributes('aria-busy')).toBe('true')
    expect(wrapper.find('.animate-spin').exists()).toBe(true)
    await wrapper.trigger('click')
    expect(wrapper.emitted('click')).toBeUndefined()
  })

  it('memakai gaya danger dan ukuran kecil sesuai varian', () => {
    const wrapper = mount(BaseButton, {
      props: { variant: 'danger', size: 'sm' },
      slots: { default: 'Batalkan janji' },
    })
    const classes = wrapper.find('button').classes()
    expect(classes).toContain('text-danger')
    expect(classes).toContain('h-9')
  })
})

describe('BaseInput', () => {
  it('mengaitkan pesan error dengan input melalui aria-describedby', () => {
    const wrapper = mount(BaseInput, {
      props: { modelValue: '', label: 'Email', error: 'Email wajib diisi.' },
    })
    const input = wrapper.find('input')
    const alert = wrapper.find('[role="alert"]')

    expect(input.attributes('aria-invalid')).toBe('true')
    expect(input.attributes('aria-describedby')).toBe(alert.attributes('id'))
    expect(alert.text()).toBe('Email wajib diisi.')
  })

  it('meneruskan perubahan nilai ke induk', async () => {
    const wrapper = mount(BaseInput, { props: { modelValue: '', label: 'Nama' } })
    await wrapper.find('input').setValue('Budi')
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['Budi'])
  })
})

describe('StatusBadge', () => {
  it('menampilkan label teks untuk keempat status', () => {
    const expected: Record<AppointmentStatus, string> = {
      BOOKED: 'Dipesan',
      COMPLETED: 'Selesai',
      CANCELLED: 'Dibatalkan',
      NO_SHOW: 'Tidak hadir',
    }
    for (const [status, label] of Object.entries(expected)) {
      const wrapper = mount(StatusBadge, {
        props: { status: status as AppointmentStatus },
      })
      expect(wrapper.text()).toContain(label)
    }
  })
})

describe('ConfirmDialog', () => {
  it('memfokuskan tombol aman dan mengirim cancel saat Escape', async () => {
    const wrapper = mount(ConfirmDialog, {
      props: {
        open: true,
        title: 'Batalkan janji?',
        description: 'Slot akan tersedia kembali.',
        confirmLabel: 'Batalkan janji',
        danger: true,
      },
      attachTo: document.body,
    })
    await wrapper.vm.$nextTick()

    expect(document.activeElement?.textContent).toContain('Kembali')
    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
    expect(wrapper.emitted('cancel')).toHaveLength(1)
    wrapper.unmount()
  })
})

describe('DataTable', () => {
  it('merender header lengket dan baris data', () => {
    const wrapper = mount(DataTable, {
      props: {
        columns: [
          { key: 'time', label: 'Jam' },
          { key: 'patient', label: 'Pasien' },
        ],
        rows: [{ time: '09:00', patient: 'Budi' }],
      },
    })
    expect(wrapper.findAll('th')).toHaveLength(2)
    expect(wrapper.text()).toContain('Budi')
    expect(wrapper.find('thead').classes()).toContain('sticky')
  })
})

describe('ToastHost', () => {
  it('menampilkan pesan toast yang masuk dan bisa ditutup', async () => {
    setActivePinia(createPinia())
    const toast = useToastStore()
    const wrapper = mount(ToastHost)
    toast.warning('Slot baru saja diambil')

    await wrapper.vm.$nextTick()
    expect(wrapper.text()).toContain('Slot baru saja diambil')

    await wrapper.find('button[aria-label="Tutup notifikasi"]').trigger('click')
    expect(wrapper.text()).not.toContain('Slot baru saja diambil')
  })
})
