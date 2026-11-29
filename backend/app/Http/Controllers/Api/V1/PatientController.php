<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListPatientsRequest;
use App\Http\Requests\StorePatientRequest;
use App\Http\Requests\UpdatePatientRequest;
use App\Http\Resources\PatientResource;
use App\Models\Patient;
use App\Services\PatientService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PatientController extends Controller
{
    public function index(ListPatientsRequest $request, PatientService $patients): AnonymousResourceCollection
    {
        return PatientResource::collection(
            $patients->list($request->validated('q')),
        );
    }

    public function store(StorePatientRequest $request, PatientService $patients): PatientResource
    {
        return new PatientResource($patients->createWalkIn($request->validated()));
    }

    public function me(Request $request, PatientService $patients): PatientResource
    {
        return new PatientResource($patients->me($request->user()));
    }

    public function updateMe(UpdatePatientRequest $request, PatientService $patients): PatientResource
    {
        return new PatientResource($patients->updateMe($request->user(), $request->validated()));
    }

    public function show(Request $request, Patient $patient, PatientService $patients): PatientResource
    {
        return new PatientResource($patients->find($request->user(), $patient->id));
    }

    public function update(
        UpdatePatientRequest $request,
        Patient $patient,
        PatientService $patients,
    ): PatientResource {
        return new PatientResource($patients->update($request->user(), $patient, $request->validated()));
    }
}
