import { api } from './client'
import type { ApiSuccess } from '@/types/api'
import type {
  Appointment,
  AppointmentStatus,
  Doctor,
  DoctorSchedule,
  MedicalRecord,
  Patient,
  SlotResponse,
} from '@/types/domain'

export interface AppointmentFilters {
  date?: string
  /** Rentang tanggal klinik inklusif, dipakai laporan; hanya resepsionis. */
  from?: string
  to?: string
  doctor_id?: number
  patient_id?: number
  status?: AppointmentStatus
}

export interface BookingPayload {
  doctor_id: number
  /** Wajib untuk resepsionis; diabaikan backend untuk pasien. */
  patient_id?: number
  slot_start: string
  reason?: string
}

export interface PatientPayload {
  full_name: string
  birth_date: string
  gender: 'L' | 'P'
  phone: string
  address: string
}

export interface DoctorPayload {
  name: string
  specialization: string
  is_active: boolean
}

export interface MedicalRecordPayload {
  complaint: string
  diagnosis: string
  treatment: string
  notes: string
}

/** Satu tempat untuk semua endpoint klinik; komponen tidak memanggil axios mentah. */
export const clinicApi = {
  doctors: (specialization?: string) =>
    api.get<ApiSuccess<Doctor[]>>('/doctors', { params: { specialization } }),

  doctor: (id: number) => api.get<ApiSuccess<Doctor>>(`/doctors/${id}`),

  slots: (doctorId: number, date: string) =>
    api.get<ApiSuccess<SlotResponse>>(`/doctors/${doctorId}/slots`, { params: { date } }),

  createDoctor: (payload: DoctorPayload) =>
    api.post<ApiSuccess<Doctor>>('/doctors', payload),

  updateDoctor: (id: number, payload: DoctorPayload) =>
    api.put<ApiSuccess<Doctor>>(`/doctors/${id}`, payload),

  updateSchedules: (id: number, schedules: DoctorSchedule[]) =>
    api.put<ApiSuccess<Doctor>>(`/doctors/${id}/schedules`, { schedules }),

  appointments: (filters: AppointmentFilters = {}) =>
    api.get<ApiSuccess<Appointment[]>>('/appointments', { params: filters }),

  appointment: (id: number) => api.get<ApiSuccess<Appointment>>(`/appointments/${id}`),

  book: (payload: BookingPayload) => api.post<ApiSuccess<Appointment>>('/appointments', payload),

  cancel: (id: number, cancelReason?: string) =>
    api.patch<ApiSuccess<Appointment>>(`/appointments/${id}/cancel`, {
      cancel_reason: cancelReason,
    }),

  reschedule: (id: number, payload: Pick<BookingPayload, 'doctor_id' | 'slot_start'>) =>
    api.patch<ApiSuccess<Appointment>>(`/appointments/${id}/reschedule`, payload),

  complete: (id: number) =>
    api.patch<ApiSuccess<Appointment>>(`/appointments/${id}/complete`),

  noShow: (id: number) => api.patch<ApiSuccess<Appointment>>(`/appointments/${id}/no-show`),

  medicalRecord: (appointmentId: number) =>
    api.get<ApiSuccess<MedicalRecord>>(`/appointments/${appointmentId}/medical-record`),

  saveMedicalRecord: (appointmentId: number, payload: MedicalRecordPayload) =>
    api.put<ApiSuccess<MedicalRecord>>(
      `/appointments/${appointmentId}/medical-record`,
      payload,
    ),

  me: () => api.get<ApiSuccess<Patient>>('/patients/me'),

  updateMe: (payload: PatientPayload) => api.put<ApiSuccess<Patient>>('/patients/me', payload),

  patients: (q?: string) => api.get<ApiSuccess<Patient[]>>('/patients', { params: { q } }),

  createPatient: (payload: PatientPayload) => api.post<ApiSuccess<Patient>>('/patients', payload),

  patient: (id: number) => api.get<ApiSuccess<Patient>>(`/patients/${id}`),

  updatePatient: (id: number, payload: PatientPayload) =>
    api.put<ApiSuccess<Patient>>(`/patients/${id}`, payload),

  patientHistory: (patientId: number) =>
    api.get<ApiSuccess<MedicalRecord[]>>(`/patients/${patientId}/medical-records`),
}
