<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpsertMedicalRecordRequest;
use App\Http\Resources\MedicalRecordResource;
use App\Models\Appointment;
use App\Models\Patient;
use App\Services\MedicalRecordService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MedicalRecordController extends Controller
{
    public function store(
        UpsertMedicalRecordRequest $request,
        Appointment $appointment,
        MedicalRecordService $records,
    ): JsonResponse {
        // PUT bersifat idempoten: create dan update sama-sama 200. Tanpa ini,
        // JsonResource memberi 201 karena updateOrCreate menandai model baru.
        return (new MedicalRecordResource(
            $records->upsert($request->user(), $appointment, $request->validated()),
        ))->response()->setStatusCode(200);
    }

    public function show(
        Request $request,
        Appointment $appointment,
        MedicalRecordService $records,
    ): MedicalRecordResource {
        return new MedicalRecordResource(
            $records->forAppointment($request->user(), $appointment),
        );
    }

    public function history(
        Request $request,
        Patient $patient,
        MedicalRecordService $records,
    ): AnonymousResourceCollection {
        return MedicalRecordResource::collection(
            $records->history($request->user(), $patient),
        );
    }
}
