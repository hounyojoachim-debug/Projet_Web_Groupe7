<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\RespondsWithJson;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReviewAbsenceRequest;
use App\Http\Requests\StoreAbsenceRequest;
use App\Http\Resources\AbsenceRequestResource;
use App\Models\AbsenceRequest;
use App\Models\Attendance;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AbsenceRequestController extends Controller
{
    use RespondsWithJson;

    public function index(Request $request): JsonResponse
    {
        $requests = $this->visibleRequests($request->user())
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
        $data['requested_by'] = $request->user()->id;
        unset($data['document']);

        if (! empty($data['attendance_id'])) {
            $attendanceMatchesStudent = Attendance::whereKey($data['attendance_id'])
                ->where('student_id', $data['student_id'])->exists();
            abort_unless($attendanceMatchesStudent, 422, 'La présence indiquée ne correspond pas à cet élève.');
        }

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
        abort_unless($this->visibleRequests(request()->user())->whereKey($absenceRequest->id)->exists(), 404);
        $absenceRequest->load(['student', 'requester', 'reviewer']);

        return $this->successResponse(
            new AbsenceRequestResource($absenceRequest),
            'Demande récupérée.'
        );
    }

    public function review(ReviewAbsenceRequest $request, AbsenceRequest $absenceRequest): JsonResponse
    {
        abort_unless($absenceRequest->status === 'pending', 409, 'Cette demande a déjà été traitée.');
        $data = $request->validated();
        $data['reviewed_by'] = $request->user()->id;
        $data['reviewed_at'] = now();

        $absenceRequest->update($data);
        $absenceRequest->load(['student', 'requester', 'reviewer']);

        return $this->successResponse(
            new AbsenceRequestResource($absenceRequest),
            'Décision enregistrée.'
        );
    }

    private function visibleRequests(User $user)
    {
        $query = AbsenceRequest::query();

        if ($user->role === 'student') {
            return $query->whereHas('student', fn ($students) => $students->where('user_id', $user->id));
        }

        if ($user->role === 'parent') {
            return $query->whereIn('student_id', $user->children()->select('students.id'));
        }

        return $query;
    }
}
