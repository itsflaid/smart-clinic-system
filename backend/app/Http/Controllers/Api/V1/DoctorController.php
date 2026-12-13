<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\DoctorSlotsRequest;
use App\Http\Requests\StoreDoctorRequest;
use App\Http\Requests\UpdateDoctorRequest;
use App\Http\Requests\UpdateSchedulesRequest;
use App\Http\Resources\DoctorResource;
use App\Models\Doctor;
use App\Services\DoctorService;
use App\Services\SlotService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DoctorController extends Controller
{
    public function index(Request $request, DoctorService $doctors): AnonymousResourceCollection
    {
        $specialization = $request->query('specialization');

        return DoctorResource::collection(
            $doctors->list($request->user(), is_string($specialization) ? $specialization : null),
        );
    }

    public function show(Doctor $doctor, DoctorService $doctors): DoctorResource
    {
        return new DoctorResource($doctors->find($doctor->id));
    }

    public function store(StoreDoctorRequest $request, DoctorService $doctors): JsonResponse
    {
        $doctor = $doctors->create($request->validated());

        return (new DoctorResource($doctor->load('schedules')))->response()->setStatusCode(201);
    }

    public function update(UpdateDoctorRequest $request, Doctor $doctor, DoctorService $doctors): DoctorResource
    {
        return new DoctorResource($doctors->update($doctor, $request->validated()));
    }

    public function updateSchedules(
        UpdateSchedulesRequest $request,
        Doctor $doctor,
        DoctorService $doctors,
    ): DoctorResource {
        return new DoctorResource($doctors->replaceSchedules($doctor, $request->validated('schedules')));
    }

    public function slots(
        DoctorSlotsRequest $request,
        Doctor $doctor,
        SlotService $slots,
    ): JsonResponse {
        $date = CarbonImmutable::createFromFormat(
            'Y-m-d',
            (string) $request->validated('date'),
            (string) config('clinic.timezone'),
        )->startOfDay();

        return response()->json([
            'data' => [
                'doctor_id' => $doctor->id,
                'date' => $date->format('Y-m-d'),
                'slots' => $slots->forDate($doctor, $date),
            ],
        ]);
    }
}
