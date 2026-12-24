/** Model domain sesuai Resource backend (ARCHITECTURE.md §6). */

export type AppointmentStatus = 'BOOKED' | 'COMPLETED' | 'CANCELLED' | 'NO_SHOW'
export type Gender = 'L' | 'P'

export interface DoctorSchedule {
  id?: number
  day_of_week: number
  start_time: string
  end_time: string
}

export interface Doctor {
  id: number
  name: string
  specialization: string
  is_active: boolean
  phone?: string | null
  address?: string | null
  schedules?: DoctorSchedule[]
}

export interface Patient {
  id: number
  medical_record_no: string
  full_name: string
  birth_date: string
  gender: Gender
  phone: string
  address?: string | null
  /** Hanya dikirim untuk resepsionis. */
  created_at?: string
}

export interface Slot {
  /** ISO 8601 UTC, nilai ini yang dikirim ke POST /appointments. */
  start: string
  end: string
  is_available: boolean
}

export interface SlotResponse {
  doctor_id: number
  date: string
  slots: Slot[]
}

export interface Appointment {
  id: number
  doctor_id: number
  patient_id: number
  booked_by: number
  booked_by_role?: 'patient' | 'receptionist'
  slot_start: string
  slot_end: string
  status: AppointmentStatus
  reason?: string | null
  /** Hanya pada GET daftar/detail janji. */
  has_medical_record?: boolean
  cancelled_at?: string | null
  cancelled_by?: number | null
  cancel_reason?: string | null
  doctor?: Pick<Doctor, 'id' | 'name' | 'specialization'>
  patient?: Pick<Patient, 'id' | 'full_name' | 'medical_record_no'>
}

export interface MedicalRecord {
  id: number
  appointment_id: number
  patient_id: number
  complaint: string
  diagnosis: string
  treatment: string
  notes?: string | null
  recorded_by: number
  created_at?: string
  appointment?: {
    id: number
    status: AppointmentStatus
    slot_start: string
  }
  patient?: Pick<Patient, 'id' | 'full_name' | 'medical_record_no'>
}
