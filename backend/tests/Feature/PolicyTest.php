<?php

declare(strict_types=1);

use App\Models\Appointment;
use App\Models\MedicalRecord;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('membatasi appointment hanya untuk pemiliknya atau resepsionis (AC-07)', function () {
    $owner = Patient::factory()->create();
    $other = Patient::factory()->create();
    $appointment = Appointment::factory()->create(['patient_id' => $owner->id]);

    expect($owner->user->can('view', $appointment))->toBeTrue()
        ->and($other->user->can('view', $appointment))->toBeFalse()
        ->and(User::factory()->receptionist()->create()->can('view', $appointment))->toBeTrue();
});

it('membatasi rekam medis hanya untuk pasien pemilik atau resepsionis', function () {
    $owner = Patient::factory()->create();
    $other = Patient::factory()->create();
    $record = MedicalRecord::factory()->create(['patient_id' => $owner->id]);

    expect($owner->user->can('view', $record))->toBeTrue()
        ->and($other->user->can('view', $record))->toBeFalse()
        ->and(User::factory()->receptionist()->create()->can('view', $record))->toBeTrue();
});

it('membatasi profil pasien hanya untuk pemiliknya atau resepsionis', function () {
    $owner = Patient::factory()->create();
    $other = Patient::factory()->create();

    expect($owner->user->can('view', $owner))->toBeTrue()
        ->and($other->user->can('view', $owner))->toBeFalse()
        ->and(User::factory()->receptionist()->create()->can('view', $owner))->toBeTrue();
});

it('hanya resepsionis yang boleh menyelesaikan atau menandai no-show', function () {
    $owner = Patient::factory()->create();
    $appointment = Appointment::factory()->create(['patient_id' => $owner->id]);
    $receptionist = User::factory()->receptionist()->create();

    expect($owner->user->can('complete', $appointment))->toBeFalse()
        ->and($owner->user->can('noShow', $appointment))->toBeFalse()
        ->and($receptionist->can('complete', $appointment))->toBeTrue()
        ->and($receptionist->can('noShow', $appointment))->toBeTrue();
});
