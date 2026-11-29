import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'

import { ApiError } from '@/api/client'
import { clinicApi } from '@/api/clinic'
import { useToastStore } from '@/stores/toast'
import type { Appointment, Doctor, SlotResponse } from '@/types/domain'
import PatientAppointmentsView from '../PatientAppointmentsView.vue'
import PatientBookingView from '../PatientBookingView.vue'
import PatientDoctorsView from '../PatientDoctorsView.vue'

function response<T>(data: T): never {
  return {
    data: { data },
    status: 200,
    statusText: 'OK',
    headers: {},
    config: {},
  } as never
}

const doctor: Doctor = {
  id: 3,
  name: 'dr. Alya Pratama',
  specialization: 'Penyakit Dalam',
  is_active: true,
  schedules: [{ day_of_week: 1, start_time: '08:00', end_time: '12:00' }],
}

const slots: SlotResponse = {
  doctor_id: 3,
  date: '2026-12-01',
  slots: [
    { start: '2026-12-02T01:00:00Z', end: '2026-12-02T01:30:00Z', is_available: true },
    { start: '2026-12-02T01:30:00Z', end: '2026-12-02T02:00:00Z', is_available: false },
  ],
}

function makeRouter(): Router {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/login', name: 'login', component: { template: '<div />' } },
      { path: '/patient/doctors', name: 'patient-doctors', component: PatientDoctorsView },
      { path: '/patient/doctors/:doctorId', name: 'patient-booking', component: PatientBookingView },
      {
        path: '/patient/appointments',
        name: 'patient-appointments',
        component: PatientAppointmentsView,
      },
    ],
  })
}

async function mountView(component: unknown, path: string) {
  const pinia = createPinia()
  const router = makeRouter()
  await router.push(path)
  await router.isReady()
  setActivePinia(pinia)

  const wrapper = mount(component as never, {
    global: { plugins: [pinia, router] },
    attachTo: document.body,
  })
  return { wrapper, router, toast: useToastStore() }
}

function appointment(status: Appointment['status'], hoursAhead: number): Appointment {
  return {
    id: 9,
    doctor_id: 3,
    patient_id: 7,
    booked_by: 7,
    slot_start: new Date(Date.now() + hoursAhead * 3_600_000).toISOString(),
    slot_end: new Date(Date.now() + (hoursAhead + 0.5) * 3_600_000).toISOString(),
    status,
    doctor: { id: 3, name: doctor.name, specialization: doctor.specialization },
  }
}

describe('alur pasien', () => {
  beforeEach(() => {
    document.body.innerHTML = ''
    localStorage.clear()
    vi.restoreAllMocks()
  })

  it('memilih dokter dari daftar lalu membuka halaman booking', async () => {
    vi.spyOn(clinicApi, 'doctors').mockResolvedValue(response([doctor]))
    const { wrapper, router } = await mountView(PatientDoctorsView, '/patient/doctors')
    await flushPromises()

    await wrapper.findAll('button')[0]?.trigger('click')
    await flushPromises()

    expect(router.currentRoute.value.name).toBe('patient-booking')
    expect(router.currentRoute.value.params.doctorId).toBe('3')
    wrapper.unmount()
  })

  it('mengonfirmasi booking dan kembali ke daftar janji', async () => {
    vi.spyOn(clinicApi, 'doctor').mockResolvedValue(response(doctor))
    const slotsSpy = vi
      .spyOn(clinicApi, 'slots')
      .mockResolvedValue(response({ ...slots, date: '2026-12-01' }))
    const book = vi
      .spyOn(clinicApi, 'book')
      .mockResolvedValue(response(appointment('BOOKED', 24)))
    const { wrapper, router, toast } = await mountView(PatientBookingView, '/patient/doctors/3')
    await flushPromises()

    await wrapper.findAll('[role="radio"]')[0]?.trigger('click')
    const confirm = wrapper
      .findAll('button')
      .find((button) => button.text().includes('Konfirmasi janji'))
    await confirm!.trigger('click')
    await flushPromises()

    expect(slotsSpy).toHaveBeenCalled()
    expect(book).toHaveBeenCalledWith(
      expect.objectContaining({ doctor_id: 3, slot_start: slots.slots[0]?.start }),
    )
    expect(router.currentRoute.value.name).toBe('patient-appointments')
    expect(toast.items[0]?.message).toBe('Janji dikonfirmasi')
    wrapper.unmount()
  })

  it('memuat ulang slot dan memberi peringatan saat SLOT_TAKEN', async () => {
    vi.spyOn(clinicApi, 'doctor').mockResolvedValue(response(doctor))
    const slotsSpy = vi.spyOn(clinicApi, 'slots').mockResolvedValue(response(slots))
    vi.spyOn(clinicApi, 'book').mockRejectedValue(
      new ApiError(409, 'SLOT_TAKEN', 'Slot 08:00 baru saja diambil pasien lain.', {}),
    )
    const { wrapper, toast } = await mountView(PatientBookingView, '/patient/doctors/3')
    await flushPromises()

    await wrapper.findAll('[role="radio"]')[0]?.trigger('click')
    const confirm = wrapper
      .findAll('button')
      .find((button) => button.text().includes('Konfirmasi janji'))
    await confirm!.trigger('click')
    await flushPromises()

    expect(slotsSpy).toHaveBeenCalledTimes(2)
    expect(wrapper.text()).toContain('Slot 08:00 baru saja diambil pasien lain.')
    expect(toast.items[0]).toMatchObject({ kind: 'warning' })
    expect(wrapper.findAll('[role="radio"][aria-checked="true"]')).toHaveLength(0)
    wrapper.unmount()
  })

  it('menonaktifkan batal bila sudah melewati batas dua jam', async () => {
    vi.spyOn(clinicApi, 'appointments').mockResolvedValue(response([appointment('BOOKED', 1)]))
    const cancel = vi.spyOn(clinicApi, 'cancel')
    const { wrapper } = await mountView(PatientAppointmentsView, '/patient/appointments')
    await flushPromises()

    const cancelButton = wrapper.findAll('button').find((button) => button.text() === 'Batalkan janji')
    expect(cancelButton?.attributes('disabled')).toBeDefined()
    expect(wrapper.text()).toContain('Pembatalan hanya bisa dilakukan sampai 2 jam sebelum janji.')
    expect(cancel).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('membatalkan janji lewat dialog konfirmasi', async () => {
    vi.spyOn(clinicApi, 'appointments').mockResolvedValue(response([appointment('BOOKED', 24)]))
    const cancel = vi
      .spyOn(clinicApi, 'cancel')
      .mockResolvedValue(response(appointment('CANCELLED', 24)))
    const { wrapper, toast } = await mountView(PatientAppointmentsView, '/patient/appointments')
    await flushPromises()

    const open = wrapper.findAll('button').find((button) => button.text() === 'Batalkan janji')
    await open!.trigger('click')
    const confirm = wrapper
      .findAll('[role="dialog"] button')
      .find((button) => button.text() === 'Batalkan janji')
    await confirm!.trigger('click')
    await flushPromises()

    expect(cancel).toHaveBeenCalledWith(9)
    expect(toast.items[0]?.message).toBe('Janji dibatalkan')
    wrapper.unmount()
  })
})
