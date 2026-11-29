<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;

class StoreAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Pasien mengirim patient_id boleh diabaikan (FR-30) agar tidak menimbulkan
     * error di klien; resepsionis wajib mengirimnya.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isReceptionist = $this->user()?->role === UserRole::Receptionist;

        return [
            'doctor_id' => ['required', 'integer', 'exists:doctors,id'],
            'patient_id' => [$isReceptionist ? 'required' : 'nullable', 'integer', 'exists:patients,id'],
            'slot_start' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
