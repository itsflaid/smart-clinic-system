<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CancelAppointmentRequest;
use App\Http\Requests\ListAppointmentsRequest;
use App\Http\Requests\RescheduleAppointmentRequest;
use App\Http\Requests\StoreAppointmentRequest;
use App\Http\Resources\AppointmentResource;
use App\Models\Appointment;
use App\Services\AppointmentService;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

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

    public function index(
        ListAppointmentsRequest $request,
        AppointmentService $appointments,
    ): AnonymousResourceCollection {
        return AppointmentResource::collection(
            $appointments->list($request->user(), $request->validated()),
        );
    }

    public function show(
        Request $request,
        Appointment $appointment,
        AppointmentService $appointments,
    ): AppointmentResource {
        return new AppointmentResource(
            $appointments->find($request->user(), $appointment->id),
        );
    }

    public function cancel(
        CancelAppointmentRequest $request,
        Appointment $appointment,
        AppointmentService $appointments,
    ): AppointmentResource {
        return new AppointmentResource($appointments->cancel(
            $request->user(),
            $appointment,
            $request->validated('cancel_reason'),
        ));
    }

    public function reschedule(
        RescheduleAppointmentRequest $request,
        Appointment $appointment,
        BookingService $booking,
    ): AppointmentResource {
        return new AppointmentResource($booking->reschedule(
            $request->user(),
            $appointment,
            (int) $request->validated('doctor_id'),
            CarbonImmutable::parse((string) $request->validated('slot_start')),
        ));
    }

    public function complete(
        Request $request,
        Appointment $appointment,
        AppointmentService $appointments,
    ): AppointmentResource {
        return new AppointmentResource(
            $appointments->complete($request->user(), $appointment),
        );
    }

    public function noShow(
        Request $request,
        Appointment $appointment,
        AppointmentService $appointments,
    ): AppointmentResource {
        return new AppointmentResource(
            $appointments->noShow($request->user(), $appointment),
        );
    }
}
