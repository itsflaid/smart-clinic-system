<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\UserRole;
use App\Models\Appointment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Appointment */
class AppointmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'doctor_id' => $this->doctor_id,
            'patient_id' => $this->patient_id,
            'booked_by' => $this->booked_by,
            'booked_by_role' => $this->whenLoaded('bookedBy', fn () => $this->bookedBy->role->value),
            'slot_start' => $this->slot_start?->toIso8601String(),
            'slot_end' => $this->slot_end?->toIso8601String(),
            'status' => $this->status,
            'reason' => $this->reason,
            // Penanda kerja resepsionis; respons untuk pasien tidak berubah.
            'has_medical_record' => $this->when(
                $request->user()?->role === UserRole::Receptionist && $this->resource->hasAttribute('medical_record_exists'),
                fn (): bool => (bool) $this->medical_record_exists,
            ),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancelled_by' => $this->cancelled_by,
            'cancel_reason' => $this->cancel_reason,
            'doctor' => $this->whenLoaded('doctor', fn () => [
                'id' => $this->doctor->id,
                'name' => $this->doctor->name,
                'specialization' => $this->doctor->specialization,
            ]),
            'patient' => $this->whenLoaded('patient', fn () => [
                'id' => $this->patient->id,
                'full_name' => $this->patient->full_name,
                'medical_record_no' => $this->patient->medical_record_no,
            ]),
        ];
    }
}
