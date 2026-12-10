<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\SchoolClass;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class ReportController extends Controller
{
    public function attendance(Request $request, ReportService $reports)
    {
        $data = ValidatorFacade::make($request->query(), [
            'class_id' => ['required', 'integer', 'exists:school_classes,id'],
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
        ])->validate();

        $class = SchoolClass::findOrFail($data['class_id']);
        $actor = $request->user();

        if ($actor->role === 'teacher' && ! $class->schedules()->where('teacher_id', $actor->id)->exists()) {
            throw new AccessDeniedHttpException('Vous ne pouvez consulter que les rapports de vos classes.');
        }

        $attendances = Attendance::with(['student', 'attendanceSession.schedule.course'])
            ->whereHas('attendanceSession', function ($session) use ($class, $data) {
                $session->where('status', 'closed')
                    ->whereBetween('session_date', [$data['from'], $data['to']])
                    ->whereHas('schedule', fn ($schedule) => $schedule->where('school_class_id', $class->id));
            })
            ->orderBy('attendance_session_id')
            ->orderBy('student_id')
            ->get();

        $pdf = $reports->attendancePdf($attendances, $class->name, $data['from'], $data['to']);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="attendance-'.$class->id.'-'.$data['from'].'-'.$data['to'].'.pdf"',
        ]);
    }
}
