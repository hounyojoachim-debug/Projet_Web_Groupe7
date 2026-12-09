<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\RespondsWithJson;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReviewAbsenceRequest;
use App\Http\Requests\StoreAbsenceRequest;
use App\Http\Resources\AbsenceRequestResource;
use App\Models\AbsenceRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AbsenceRequestController extends Controller
{
    use RespondsWithJson;

    public function index(Request $request): JsonResponse
    {
        $requests = AbsenceRequest::query()
            ->with(['student', 'requester', 'reviewer'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')))
            ->when($request->filled('student_id'), fn ($q) => $q->where('student_id', $request->integer('student_id')))
            ->latest()
            ->get();

        return $this->successResponse(
            AbsenceRequestResource::collection($requests),
            'Liste des demandes récupérée.'
        );
    }

    public function store(StoreAbsenceRequest $request): JsonResponse
    {
        $data = $request->validated();
        unset($data['document']);

        if ($request->hasFile('document')) {
            $data['document_path'] = $request->file('document')->store('justificatifs', 'public');
        }

        $data['status'] = 'pending';

        $absenceRequest = AbsenceRequest::create($data);
        $absenceRequest->load(['student', 'requester']);

        return $this->successResponse(
            new AbsenceRequestResource($absenceRequest),
            'Demande enregistrée.',
            201
        );
    }

    public function show(AbsenceRequest $absenceRequest): JsonResponse
    {
        $absenceRequest->load(['student', 'requester', 'reviewer']);

        return $this->successResponse(
            new AbsenceRequestResource($absenceRequest),
            'Demande récupérée.'
        );
    }

    public function review(ReviewAbsenceRequest $request, AbsenceRequest $absenceRequest): JsonResponse
    {
        $data = $request->validated();
        $data['reviewed_at'] = now();

        $absenceRequest->update($data);
        $absenceRequest->load(['student', 'requester', 'reviewer']);

        return $this->successResponse(
            new AbsenceRequestResource($absenceRequest),
            'Décision enregistrée.'
        );
    }
}
