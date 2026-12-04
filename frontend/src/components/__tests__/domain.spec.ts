import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { nextTick } from 'vue'

import DayStrip from '../DayStrip.vue'
import DoctorCard from '../DoctorCard.vue'
import SlotPicker from '../SlotPicker.vue'
import type { Doctor } from '@/types/domain'

const doctor: Doctor = {
  id: 1,
  name: 'dr. Alya Pratama',
  specialization: 'Penyakit Dalam',
  is_active: true,
  schedules: [{ day_of_week: 2, start_time: '08:00', end_time: '12:00' }],
}

describe('SlotPicker', () => {
  // Jam dikunci agar label "terisi" vs "tidak tersedia" tidak bergantung tanggal berjalan.
  beforeEach(() => {
    vi.useFakeTimers()
    vi.setSystemTime(new Date('2026-12-01T00:00:00Z'))
  })
  afterEach(() => {
    vi.useRealTimers()
  })

  const slots = [
    { start: '2026-12-02T01:00:00Z', end: '2026-12-02T01:30:00Z', is_available: true },
    { start: '2026-12-02T01:30:00Z', end: '2026-12-02T02:00:00Z', is_available: false },
    { start: '2026-12-02T02:00:00Z', end: '2026-12-02T02:30:00Z', is_available: true },
  ]

  it('menandai slot terisi sebagai disabled dengan label yang jelas', () => {
    const wrapper = mount(SlotPicker, { props: { slots, modelValue: null } })
    const radios = wrapper.findAll('[role="radio"]')

    expect(radios[1]?.attributes('disabled')).toBeDefined()
    expect(radios[1]?.attributes('aria-label')).toContain('sudah terisi')
    expect(radios[0]?.attributes('aria-label')).toContain('tersedia')
  })

  it('hanya memancarkan slot yang tersedia', async () => {
    const wrapper = mount(SlotPicker, { props: { slots, modelValue: null } })
    await wrapper.findAll('[role="radio"]')[1]?.trigger('click')
    expect(wrapper.emitted('update:modelValue')).toBeUndefined()

    await wrapper.findAll('[role="radio"]')[2]?.trigger('click')
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual([slots[2]?.start])
  })

  it('memfokuskan slot tersedia pertama setelah konflik', async () => {
    const wrapper = mount(SlotPicker, {
      props: { slots, modelValue: null },
      attachTo: document.body,
    })
    const exposed = wrapper.vm as unknown as { focusFirstAvailable: () => void }
    exposed.focusFirstAvailable()
    await nextTick()

    expect(document.activeElement).toBe(wrapper.findAll('[role="radio"]')[0]?.element)
    wrapper.unmount()
  })
})

describe('DayStrip', () => {
  it('menonaktifkan hari tanpa jadwal', async () => {
    const wrapper = mount(DayStrip, {
      props: {
        modelValue: null,
        days: [
          { date: '2026-12-02', weekday: 'Sel', dayNumber: '2', hasSchedule: true },
          { date: '2026-12-03', weekday: 'Rab', dayNumber: '3', hasSchedule: false },
        ],
      },
    })
    const tabs = wrapper.findAll('[role="tab"]')
    expect(tabs[1]?.attributes('disabled')).toBeDefined()

    await tabs[0]?.trigger('click')
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['2026-12-02'])
  })
})

describe('DoctorCard', () => {
  it('menampilkan inisial, spesialisasi, dan aksi pilih dokter', async () => {
    const wrapper = mount(DoctorCard, { props: { doctor } })
    expect(wrapper.text()).toContain('AP')
    expect(wrapper.text()).toContain('Penyakit Dalam')

    await wrapper.findAll('button')[0]?.trigger('click')
    expect(wrapper.emitted('select')?.[0]).toEqual([doctor])
  })
})
