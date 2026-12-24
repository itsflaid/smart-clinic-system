import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { nextTick } from 'vue'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'

import { clinicApi } from '@/api/clinic'
import { useToastStore } from '@/stores/toast'
import type { Appointment, Doctor, MedicalRecord, Patient } from '@/types/domain'
import ReceptionistAppointmentsView from '../ReceptionistAppointmentsView.vue'
import ReceptionistDoctorsView from '../ReceptionistDoctorsView.vue'
import ReceptionistHomeView from '../ReceptionistHomeView.vue'
import ReceptionistMedicalRecordView from '../ReceptionistMedicalRecordView.vue'
import ReceptionistNewAppointmentView from '../ReceptionistNewAppointmentView.vue'
import ReceptionistPatientsView from '../ReceptionistPatientsView.vue'
import ReceptionistResumeView from '../ReceptionistResumeView.vue'

function response<T>(data: T): never {
  return {
    data: { data },
    status: 200,
    statusText: 'OK',
    headers: {},
    config: {},
  } as never
}

const patient: Patient = {
  id: 7,
  medical_record_no: 'RM-000007',
  full_name: 'Budi Santoso',
  birth_date: '2000-01-01',
  gender: 'L',
  phone: '08123456789',
  address: 'Jl. Sehat',
}

const doctor: Doctor = {
  id: 3,
  name: 'dr. Alya Pratama',
  specialization: 'Penyakit Dalam',
  is_active: true,
  schedules: Array.from({ length: 7 }, (_, index) => ({
    day_of_week: index + 1,
    start_time: '08:00',
    end_time: '12:00',
  })),
}

function appointment(status: Appointment['status'] = 'BOOKED'): Appointment {
  return {
    id: 9,
    doctor_id: 3,
    patient_id: 7,
    booked_by: 1,
    slot_start: '2026-12-01T00:00:00.000Z',
    slot_end: '2026-12-01T00:30:00.000Z',
    status,
    doctor: { id: 3, name: doctor.name, specialization: doctor.specialization },
    patient: { id: 7, full_name: patient.full_name, medical_record_no: patient.medical_record_no },
  }
}

const medicalRecord: MedicalRecord = {
  id: 4,
  appointment_id: 9,
  patient_id: 7,
  complaint: 'Batuk',
  diagnosis: 'ISPA',
  treatment: 'Istirahat',
  notes: 'Kontrol 3 hari',
  recorded_by: 1,
}

function makeRouter(): Router {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/login', name: 'login', component: { template: '<div />' } },
      { path: '/receptionist', name: 'receptionist-home', component: ReceptionistHomeView },
      { path: '/receptionist/appointments', name: 'receptionist-appointments', component: ReceptionistAppointmentsView },
      { path: '/receptionist/appointments/new', name: 'receptionist-new-appointment', component: ReceptionistNewAppointmentView },
      { path: '/receptionist/appointments/:appointmentId/medical-record', name: 'receptionist-medical-record', component: ReceptionistMedicalRecordView },
      { path: '/receptionist/appointments/:appointmentId/resume', name: 'receptionist-resume', component: ReceptionistResumeView },
      { path: '/receptionist/patients', name: 'receptionist-patients', component: ReceptionistPatientsView },
      { path: '/receptionist/doctors', name: 'receptionist-doctors', component: ReceptionistDoctorsView },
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

/** Cari field lewat label agar tidak bergantung pada urutan input di halaman. */
async function setByLabel(wrapper: VueWrapper, label: string, value: string): Promise<void> {
  const labelEl = wrapper.findAll('label').find((item) => item.text().startsWith(label))
  expect(labelEl, `label ${label} harus ada`).toBeTruthy()
  const field = wrapper.find(`[id="${labelEl!.attributes('for')}"]`)
  expect(field.exists(), `field ${label} harus ada`).toBe(true)
  await field.setValue(value)
  await nextTick()
}

describe('alur resepsionis', () => {
  beforeEach(() => {
    document.body.innerHTML = ''
    localStorage.clear()
    vi.restoreAllMocks()
  })

  describe('dashboard', () => {
    // Jumat 4 Des 2026, 11:00 WITA. Hanya Date yang dipalsukan agar flushPromises tetap jalan.
    beforeEach(() => {
      vi.useFakeTimers({ toFake: ['Date'] })
      vi.setSystemTime(new Date('2026-12-04T03:00:00Z'))
    })
    afterEach(() => {
      vi.useRealTimers()
    })

    const at = (id: number, start: string, status: Appointment['status'] = 'BOOKED'): Appointment => ({
      ...appointment(status),
      id,
      slot_start: start,
      slot_end: start,
    })

    /** Meniru backend: ?date= mengembalikan janji hari itu, ?status=BOOKED mengembalikan semua BOOKED. */
    function mockApi(todayItems: Appointment[], bookedItems: Appointment[]) {
      vi.spyOn(clinicApi, 'appointments').mockImplementation(async (filters) =>
        response(filters?.date ? todayItems : bookedItems),
      )
      vi.spyOn(clinicApi, 'doctors').mockResolvedValue(response([doctor]))
    }

    it('menampilkan statistik, kapasitas dokter, dan jadwal hari ini', async () => {
      const items = [
        at(1, '2026-12-04T06:00:00Z'), // 14:00 WITA, belum lewat
        at(2, '2026-12-04T05:00:00Z', 'CANCELLED'),
      ]
      mockApi(items, [items[0]!])
      const { wrapper } = await mountView(ReceptionistHomeView, '/receptionist')
      await flushPromises()

      const text = wrapper.text()
      expect(text).toContain('Janji hari ini')
      expect(text).toContain('1 dibatalkan')
      expect(text).toContain('Budi Santoso')
      expect(text).toContain('14.00 WITA')
      expect(text).toContain('1/8 slot terisi')
      wrapper.unmount()
    })

    it('janji untuk hari lain tetap terlihat sebagai mendatang walau hari ini kosong', async () => {
      mockApi([], [at(9, '2026-12-05T01:00:00Z')]) // besok 09:00 WITA
      const { wrapper } = await mountView(ReceptionistHomeView, '/receptionist')
      await flushPromises()

      const text = wrapper.text()
      expect(text).toContain('Pasien berikutnya')
      expect(text).toContain('Besok')
      expect(text).toContain('Budi Santoso')
      expect(text).toContain('Janji mendatang')
      expect(text).toContain('Belum ada janji hari ini')
      wrapper.unmount()
    })

    it('janji yang jamnya lewat muncul di "Perlu ditindak" dan bisa langsung ditandai selesai', async () => {
      const overdue = at(21, '2026-12-04T01:00:00Z') // 09:00 WITA, sudah lewat
      mockApi([overdue], [overdue])
      const complete = vi
        .spyOn(clinicApi, 'complete')
        .mockResolvedValue(response({ ...overdue, status: 'COMPLETED' as const }))
      const { wrapper } = await mountView(ReceptionistHomeView, '/receptionist')
      await flushPromises()

      expect(wrapper.text()).toContain('Perlu ditindak')
      await wrapper.findAll('button').find((item) => item.text() === 'Tandai selesai')!.trigger('click')
      await flushPromises()

      expect(complete).toHaveBeenCalledWith(21)
      wrapper.unmount()
    })

    it('menampilkan label sumber janji saat field ada', async () => {
      const items = [
        { ...at(1, '2026-12-04T06:00:00Z'), booked_by_role: 'patient' as const },
        { ...at(2, '2026-12-04T05:00:00Z', 'CANCELLED'), booked_by_role: 'receptionist' as const },
      ]
      mockApi(items, [{ ...items[0]!, booked_by_role: 'patient' as const }])
      const { wrapper } = await mountView(ReceptionistHomeView, '/receptionist')
      await flushPromises()

      expect(wrapper.text()).toContain('Via pasien')
      wrapper.unmount()
    })

    it('tetap render tanpa error saat booked_by_role tidak ada', async () => {
      const items = [at(1, '2026-12-04T06:00:00Z')]
      mockApi(items, items)
      const { wrapper } = await mountView(ReceptionistHomeView, '/receptionist')
      await flushPromises()

      expect(wrapper.text()).toContain('Budi Santoso')
      expect(wrapper.text()).not.toContain('Via pasien')
      expect(wrapper.text()).not.toContain('Via resepsionis')
      wrapper.unmount()
    })
  })

  it('menandai janji selesai dari daftar janji', async () => {
    vi.spyOn(clinicApi, 'appointments').mockResolvedValue(response([appointment()]))
    vi.spyOn(clinicApi, 'doctors').mockResolvedValue(response([doctor]))
    vi.spyOn(clinicApi, 'patients').mockResolvedValue(response([patient]))
    const complete = vi.spyOn(clinicApi, 'complete').mockResolvedValue(response(appointment('COMPLETED')))
    const { wrapper, toast } = await mountView(ReceptionistAppointmentsView, '/receptionist/appointments')
    await flushPromises()

    const button = wrapper
      .findAll('button')
      .find((candidate) => candidate.text() === 'Tandai selesai')
    await button!.trigger('click')
    await flushPromises()

    expect(complete).toHaveBeenCalledWith(9)
    expect(toast.items[0]?.message).toBe('Ditandai selesai')
    wrapper.unmount()
  })

  it.each(['COMPLETED', 'CANCELLED', 'NO_SHOW'] as const)(
    'tidak menawarkan pembatalan untuk janji %s',
    async (status) => {
      vi.spyOn(clinicApi, 'appointments').mockResolvedValue(response([appointment(status)]))
      vi.spyOn(clinicApi, 'doctors').mockResolvedValue(response([doctor]))
      vi.spyOn(clinicApi, 'patients').mockResolvedValue(response([patient]))
      const { wrapper } = await mountView(ReceptionistAppointmentsView, '/receptionist/appointments')
      await flushPromises()

      expect(wrapper.findAll('button').some((button) => button.text() === 'Batalkan')).toBe(false)
      wrapper.unmount()
    },
  )

  it('mencari janji lewat nama, no. RM, atau kode JT', async () => {
    const other = {
      ...appointment(),
      id: 12,
      patient: { id: 8, full_name: 'Siti Aminah', medical_record_no: 'RM-000008' },
    }
    vi.spyOn(clinicApi, 'appointments').mockResolvedValue(response([appointment(), other]))
    vi.spyOn(clinicApi, 'doctors').mockResolvedValue(response([doctor]))
    vi.spyOn(clinicApi, 'patients').mockResolvedValue(response([]))
    const { wrapper } = await mountView(ReceptionistAppointmentsView, '/receptionist/appointments')
    await flushPromises()

    for (const keyword of ['siti', 'RM-000008', 'jt-000012']) {
      await setByLabel(wrapper, 'Cari janji', keyword)
      expect(wrapper.find('tbody').text()).toContain('Siti Aminah')
      expect(wrapper.find('tbody').text()).not.toContain('Budi Santoso')
    }

    await setByLabel(wrapper, 'Cari janji', 'tidak ada')
    expect(wrapper.text()).toContain('Tidak ada janji yang cocok')
    wrapper.unmount()
  })

  it.each([
    [false, true],
    [true, false],
  ])('penanda rekam medis (has_medical_record=%s)', async (hasRecord, marked) => {
    vi.spyOn(clinicApi, 'appointments').mockResolvedValue(
      response([{ ...appointment('COMPLETED'), has_medical_record: hasRecord }]),
    )
    vi.spyOn(clinicApi, 'doctors').mockResolvedValue(response([doctor]))
    vi.spyOn(clinicApi, 'patients').mockResolvedValue(response([patient]))
    const { wrapper } = await mountView(ReceptionistAppointmentsView, '/receptionist/appointments')
    await flushPromises()

    expect(wrapper.text().includes('Rekam medis belum diisi')).toBe(marked)
    wrapper.unmount()
  })

  it('menjadwal ulang janji ke slot yang dipilih', async () => {
    vi.spyOn(clinicApi, 'appointments').mockResolvedValue(response([appointment()]))
    vi.spyOn(clinicApi, 'doctors').mockResolvedValue(response([doctor]))
    vi.spyOn(clinicApi, 'patients').mockResolvedValue(response([patient]))
    vi.spyOn(clinicApi, 'slots').mockResolvedValue(
      response({
        doctor_id: 3,
        date: '2026-12-02',
        slots: [{ start: '2026-12-02T01:00:00Z', end: '2026-12-02T01:30:00Z', is_available: true }],
      }),
    )
    const reschedule = vi.spyOn(clinicApi, 'reschedule').mockResolvedValue(response(appointment()))
    const { wrapper } = await mountView(ReceptionistAppointmentsView, '/receptionist/appointments')
    await flushPromises()

    await wrapper.findAll('button').find((item) => item.text() === 'Jadwal ulang')!.trigger('click')
    await flushPromises()
    await wrapper.findAll('[role="radio"]')[0]!.trigger('click')
    await wrapper.findAll('button').find((item) => item.text() === 'Simpan jadwal baru')!.trigger('click')
    await flushPromises()

    expect(reschedule).toHaveBeenCalledWith(9, { doctor_id: 3, slot_start: '2026-12-02T01:00:00Z' })
    expect(wrapper.text()).not.toContain('Simpan jadwal baru')
    wrapper.unmount()
  })

  it('menonaktifkan tombol aksi selama permintaan berjalan', async () => {
    let resolveComplete!: (value: never) => void
    const pending = new Promise<never>((resolve) => {
      resolveComplete = resolve
    })
    vi.spyOn(clinicApi, 'appointments').mockResolvedValue(response([appointment()]))
    vi.spyOn(clinicApi, 'doctors').mockResolvedValue(response([doctor]))
    vi.spyOn(clinicApi, 'patients').mockResolvedValue(response([patient]))
    vi.spyOn(clinicApi, 'complete').mockReturnValue(pending)
    const { wrapper } = await mountView(ReceptionistAppointmentsView, '/receptionist/appointments')
    await flushPromises()

    const actionButtons = () =>
      wrapper
        .findAll('button')
        .filter((button) =>
          ['Tandai selesai', 'Tidak hadir', 'Batalkan'].includes(button.text()),
        )

    expect(actionButtons().every((button) => !button.attributes('disabled'))).toBe(true)
    await actionButtons()[0]!.trigger('click')
    await nextTick()

    expect(actionButtons().length).toBeGreaterThan(0)
    expect(actionButtons().every((button) => button.attributes('disabled') !== undefined)).toBe(true)

    resolveComplete(response(appointment('COMPLETED')))
    await flushPromises()
    wrapper.unmount()
  })

  it('membuat janji atas nama pasien pilihan', async () => {
    vi.spyOn(clinicApi, 'patients').mockResolvedValue(response([patient]))
    vi.spyOn(clinicApi, 'doctors').mockResolvedValue(response([doctor]))
    vi.spyOn(clinicApi, 'slots').mockResolvedValue(response({
      doctor_id: 3,
      date: '2026-12-01',
      slots: [{ start: '2026-12-02T01:00:00Z', end: '2026-12-02T01:30:00Z', is_available: true }],
    }))
    const book = vi.spyOn(clinicApi, 'book').mockResolvedValue(response(appointment()))
    const { wrapper, router } = await mountView(ReceptionistNewAppointmentView, '/receptionist/appointments/new')
    await flushPromises()

    const selects = wrapper.findAll('select')
    await selects[0]!.setValue('7')
    await selects[1]!.setValue('3')
    await flushPromises()
    await wrapper.findAll('[role="radio"]')[0]!.trigger('click')
    const confirm = wrapper
      .findAll('button')
      .find((button) => button.text().includes('Konfirmasi janji'))
    await confirm!.trigger('click')
    await flushPromises()

    expect(book).toHaveBeenCalledWith(
      expect.objectContaining({ patient_id: 7, doctor_id: 3 }),
    )
    expect(router.currentRoute.value.name).toBe('receptionist-appointments')
    wrapper.unmount()
  })

  it('menyimpan perubahan data pasien', async () => {
    vi.spyOn(clinicApi, 'patients').mockResolvedValue(response([patient]))
    const update = vi.spyOn(clinicApi, 'updatePatient').mockResolvedValue(response(patient))
    const { wrapper, toast } = await mountView(ReceptionistPatientsView, '/receptionist/patients')
    await flushPromises()

    const edit = wrapper.findAll('button').find((button) => button.text() === 'Ubah')
    await edit!.trigger('click')
    await nextTick()
    await setByLabel(wrapper, 'Nama lengkap', 'Budi Update')
    const save = wrapper.findAll('button').find((button) => button.text() === 'Simpan pasien')
    await save!.trigger('click')
    await flushPromises()

    expect(update).toHaveBeenCalledWith(7, expect.objectContaining({ full_name: 'Budi Update' }))
    expect(toast.items[0]?.message).toBe('Data pasien disimpan')
    wrapper.unmount()
  })

  it('menyimpan jadwal mingguan dokter', async () => {
    vi.spyOn(clinicApi, 'doctors').mockResolvedValue(response([doctor]))
    const update = vi.spyOn(clinicApi, 'updateSchedules').mockResolvedValue(response(doctor))
    const { wrapper } = await mountView(ReceptionistDoctorsView, '/receptionist/doctors')
    await flushPromises()

    const schedule = wrapper.findAll('button').find((button) => button.text() === 'Jadwal')
    await schedule!.trigger('click')
    await wrapper.findAll('button').find((button) => button.text() === 'Tambah blok')!.trigger('click')
    await wrapper.findAll('button').find((button) => button.text() === 'Simpan jadwal')!.trigger('click')
    await flushPromises()

    expect(update).toHaveBeenCalledWith(3, expect.any(Array))
    wrapper.unmount()
  })

  it('mengisi rekam medis untuk janji selesai', async () => {
    vi.spyOn(clinicApi, 'appointment').mockResolvedValue(response(appointment('COMPLETED')))
    vi.spyOn(clinicApi, 'medicalRecord').mockResolvedValue(response(medicalRecord))
    const save = vi.spyOn(clinicApi, 'saveMedicalRecord').mockResolvedValue(response(medicalRecord))
    const { wrapper, toast } = await mountView(ReceptionistMedicalRecordView, '/receptionist/appointments/9/medical-record')
    await flushPromises()

    await setByLabel(wrapper, 'Keluhan', 'Demam')
    await wrapper.findAll('button').find((button) => button.text() === 'Simpan rekam medis')!.trigger('click')
    await flushPromises()

    expect(save).toHaveBeenCalledWith(9, expect.objectContaining({ complaint: 'Demam', diagnosis: 'ISPA' }))
    expect(toast.items[0]?.message).toBe('Rekam medis disimpan')
    wrapper.unmount()
  })
  it('mengisi keluhan dari alasan booking saat rekam medis belum ada', async () => {
    vi.spyOn(clinicApi, 'appointment').mockResolvedValue(
      response({ ...appointment('COMPLETED'), reason: 'Pusing sejak kemarin' }),
    )
    vi.spyOn(clinicApi, 'medicalRecord').mockRejectedValue(new Error('belum ada'))
    const { wrapper } = await mountView(ReceptionistMedicalRecordView, '/receptionist/appointments/9/medical-record')
    await flushPromises()

    const inputs = wrapper.findAll('input').map((input) => (input.element as HTMLInputElement).value)
    expect(inputs).toContain('Pusing sejak kemarin')
    wrapper.unmount()
  })

  it('menampilkan resume kunjungan siap cetak', async () => {
    vi.spyOn(clinicApi, 'appointment').mockResolvedValue(response(appointment('COMPLETED')))
    vi.spyOn(clinicApi, 'medicalRecord').mockResolvedValue(response(medicalRecord))
    vi.spyOn(clinicApi, 'patient').mockResolvedValue(response(patient))
    const print = vi.fn<() => void>()
    vi.stubGlobal('print', print)
    const { wrapper } = await mountView(ReceptionistResumeView, '/receptionist/appointments/9/resume')
    await flushPromises()

    expect(wrapper.text()).toContain('Budi Santoso')
    expect(wrapper.text()).toContain('JT-000009')
    expect(wrapper.text()).toContain('ISPA')
    await wrapper.findAll('button').find((button) => button.text() === 'Cetak / PDF')!.trigger('click')
    expect(print).toHaveBeenCalled()
    vi.unstubAllGlobals()
    wrapper.unmount()
  })

  it('tombol Riwayat membuka panel berisi janji dan rekam medis pasien', async () => {
    vi.spyOn(clinicApi, 'patients').mockResolvedValue(response([patient]))
    const appointments = vi
      .spyOn(clinicApi, 'appointments')
      .mockResolvedValue(response([appointment('COMPLETED')]))
    vi.spyOn(clinicApi, 'patientHistory').mockResolvedValue(response([medicalRecord]))
    const { wrapper } = await mountView(ReceptionistPatientsView, '/receptionist/patients')
    await flushPromises()

    const button = wrapper.findAll('button').find((item) => item.text() === 'Riwayat')
    expect(button, 'tombol Riwayat harus ada').toBeTruthy()
    await button!.trigger('click')
    await flushPromises()

    expect(appointments).toHaveBeenCalledWith({ patient_id: 7 })
    expect(wrapper.text()).toContain('Riwayat · Budi Santoso')
    expect(wrapper.text()).toContain('dr. Alya Pratama')
    expect(wrapper.text()).toContain('Selesai')
    expect(wrapper.text()).toContain('ISPA')
    wrapper.unmount()
  })

  it('tombol Detail membuka rincian lengkap satu kunjungan', async () => {
    vi.spyOn(clinicApi, 'patients').mockResolvedValue(response([patient]))
    vi.spyOn(clinicApi, 'appointments').mockResolvedValue(response([appointment('COMPLETED')]))
    vi.spyOn(clinicApi, 'patientHistory').mockResolvedValue(response([medicalRecord]))
    const { wrapper } = await mountView(ReceptionistPatientsView, '/receptionist/patients')
    await flushPromises()

    const press = async (label: string) => {
      await wrapper.findAll('button').find((item) => item.text() === label)!.trigger('click')
      await flushPromises()
    }
    await press('Riwayat')
    expect(wrapper.text()).not.toContain('Kontrol 3 hari')

    await press('Detail')
    expect(wrapper.text()).toContain('Kontrol 3 hari')
    expect(wrapper.text()).toContain('JT-000009')

    await press('Tutup detail')
    expect(wrapper.text()).not.toContain('Kontrol 3 hari')
    wrapper.unmount()
  })

  it('riwayat pasien yang baru punya janji (belum ada rekam medis) tidak kosong', async () => {
    vi.spyOn(clinicApi, 'patients').mockResolvedValue(response([patient]))
    vi.spyOn(clinicApi, 'appointments').mockResolvedValue(response([appointment('BOOKED')]))
    vi.spyOn(clinicApi, 'patientHistory').mockResolvedValue(response([]))
    const { wrapper } = await mountView(ReceptionistPatientsView, '/receptionist/patients')
    await flushPromises()

    await wrapper.findAll('button').find((item) => item.text() === 'Riwayat')!.trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('Dipesan')
    expect(wrapper.text()).not.toContain('Belum ada riwayat')
    wrapper.unmount()
  })
})
