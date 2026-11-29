<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AppointmentStatus;
use Database\Factories\AppointmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * `is_active` sengaja TIDAK ada di Fillable: kolom generated, hanya MySQL
 * yang boleh menulisnya (RULES.md §2).
 */
#[Fillable([
    'doctor_id',
    'patient_id',
    'booked_by',
    'slot_start',
    'slot_end',
    'status',
    'reason',
    'cancelled_at',
    'cancelled_by',
    'cancel_reason',
])]
class Appointment extends Model
{
    /** @use HasFactory<AppointmentFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'slot_start' => 'immutable_datetime',
            'slot_end' => 'immutable_datetime',
            'status' => AppointmentStatus::class,
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    /** Hanya appointment yang masih memblokir slot (BR-01/BR-02). */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNotNull('is_active');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function bookedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'booked_by');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function medicalRecord(): HasOne
    {
        return $this->hasOne(MedicalRecord::class);
    }
}
