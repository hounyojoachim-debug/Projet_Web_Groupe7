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
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AbsenceRequestController extends Controller
{
    use RespondsWithJson;

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'in:pending,approved,rejected'],
            'type' => ['sometimes', 'in:permission,justification,dispute'],
            'student_id' => ['sometimes', 'integer', 'exists:students,id'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $requests = $this->visibleRequests($request->user())
            ->with(['student', 'requester', 'reviewer'])
            ->when(isset($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->when(isset($filters['type']), fn ($q) => $q->where('type', $filters['type']))
            ->when(isset($filters['student_id']), fn ($q) => $q->where('student_id', $filters['student_id']))
            ->latest()
            ->paginate($filters['per_page'] ?? 25);

        return response()->json([
            'message' => 'Liste des demandes récupérée.',
            'data' => $requests->getCollection()
                ->map(fn (AbsenceRequest $item) => (new AbsenceRequestResource($item))->resolve($request))
                ->values(),
            'meta' => [
                'current_page' => $requests->currentPage(),
                'last_page' => $requests->lastPage(),
                'per_page' => $requests->perPage(),
                'total' => $requests->total(),
            ],
        ]);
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
            $data['document_path'] = $request->file('document')->store('justificatifs', 'local');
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

    public function document(Request $request, AbsenceRequest $absenceRequest): StreamedResponse
    {
        abort_unless($this->visibleRequests($request->user())->whereKey($absenceRequest->id)->exists(), 404);
        abort_unless($absenceRequest->document_path && Storage::disk('local')->exists($absenceRequest->document_path), 404);

        return Storage::disk('local')->download(
            $absenceRequest->document_path,
            basename($absenceRequest->document_path)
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
