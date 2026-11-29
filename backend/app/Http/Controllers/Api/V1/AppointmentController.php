<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAppointmentRequest;
use App\Http\Resources\AppointmentResource;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

class AppointmentController extends Controller
{
    public function store(StoreAppointmentRequest $request, BookingService $booking): JsonResponse
    {
        $validated = $request->validated();

        [$appointment, $created] = $booking->bookFor(
            $request->user(),
            (int) $validated['doctor_id'],
            isset($validated['patient_id']) ? (int) $validated['patient_id'] : null,
            CarbonImmutable::parse((string) $validated['slot_start']),
            $validated['reason'] ?? null,
        );

        return (new AppointmentResource($appointment))
            ->response()
            ->setStatusCode($created ? 201 : 200);
    }
}
