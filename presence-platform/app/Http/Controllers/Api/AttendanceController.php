<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AttendanceSession;
use App\Models\Schedule;
use App\Services\AttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AttendanceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'date' => ['sometimes', 'date'],
            'schedule_id' => ['sometimes', 'integer', 'exists:schedules,id'],
            'status' => ['sometimes', Rule::in(['open', 'closed'])],
        ]);

        $sessions = AttendanceSession::with(['schedule.course', 'schedule.schoolClass', 'attendances.student'])
            ->when($request->user()->role === 'teacher', fn ($query) => $query->whereHas('schedule', fn ($schedule) => $schedule->where('teacher_id', $request->user()->id)))
            ->when(isset($filters['date']), fn ($query) => $query->whereDate('session_date', $filters['date']))
            ->when(isset($filters['schedule_id']), fn ($query) => $query->where('schedule_id', $filters['schedule_id']))
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->orderByDesc('session_date')
            ->paginate(25);

        $sessions->getCollection()->each(fn (AttendanceSession $session) => $session->makeHidden('qr_token'));

        return response()->json(['message' => 'Séances de présence récupérées.', 'data' => $sessions]);
    }

    public function open(Request $request, AttendanceService $service): JsonResponse
    {
        $data = $request->validate([
            'schedule_id' => ['required', 'integer', 'exists:schedules,id'],
            'session_date' => ['sometimes', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $session = $service->open(
            Schedule::findOrFail($data['schedule_id']),
            $request->user(),
            $data['session_date'] ?? today()->toDateString(),
            $data['notes'] ?? null,
        );

        if ($request->user()->role !== 'teacher') {
            $session->makeHidden('qr_token');
        }

        return response()->json([
            'message' => 'Liste de présence ouverte.',
            'data' => ['session' => $session, 'qr_token' => $request->user()->role === 'teacher' ? $session->qr_token : null],
        ], 201);
    }

    public function mark(Request $request, AttendanceSession $attendanceSession, AttendanceService $service): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'status' => ['required', Rule::in(['present', 'absent', 'late', 'excused'])],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);

        $attendance = $service->mark($attendanceSession, $request->user(), $data['student_id'], $data['status'], $data['comment'] ?? null);

        return response()->json(['message' => 'Présence mise à jour.', 'data' => $attendance]);
    }

    public function scan(Request $request, AttendanceService $service): JsonResponse
    {
        $data = $request->validate(['qr_token' => ['required', 'uuid']]);
        $attendance = $service->scan($data['qr_token'], $request->user());

        return response()->json(['message' => 'Présence enregistrée par QR code.', 'data' => $attendance]);
    }

    public function close(AttendanceSession $attendanceSession, Request $request, AttendanceService $service): JsonResponse
    {
        $session = $service->close($attendanceSession, $request->user());
        $session->makeHidden('qr_token');

        return response()->json(['message' => 'Séance clôturée et absences transmises aux parents.', 'data' => $session]);
    }
}
