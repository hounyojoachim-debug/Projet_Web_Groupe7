<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\AbsenceRequest;
use App\Models\Schedule;
use App\Models\Student;
use App\Models\User;
use App\Notifications\StudentAbsenceNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class AttendanceService
{
    public function open(Schedule $schedule, User $actor, string $date, ?string $notes = null): AttendanceSession
    {
        $this->authorizeSchedule($schedule, $actor);

        return DB::transaction(function () use ($schedule, $actor, $date, $notes) {
            Schedule::whereKey($schedule->id)->lockForUpdate()->firstOrFail();
            $session = AttendanceSession::firstOrCreate(
                ['schedule_id' => $schedule->id, 'session_date' => $date],
                ['opened_by' => $actor->id, 'opened_at' => now(), 'status' => 'open', 'qr_token' => (string) Str::uuid(), 'notes' => $notes],
            );

            if ($session->status !== 'open') {
                throw new ConflictHttpException('La séance de ce cours est déjà clôturée.');
            }

            $studentIds = $schedule->schoolClass()->firstOrFail()->students()->where('is_active', true)->pluck('id');
            foreach ($studentIds as $studentId) {
                Attendance::firstOrCreate(
                    ['attendance_session_id' => $session->id, 'student_id' => $studentId],
                    ['status' => 'absent', 'method' => 'manual'],
                );
            }

            return $session->load(['schedule.course', 'schedule.schoolClass', 'attendances.student']);
        });
    }

    public function mark(AttendanceSession $session, User $actor, int $studentId, string $status, ?string $comment = null): Attendance
    {
        $session->loadMissing('schedule');
        if (! in_array($actor->role, ['direction', 'teacher'], true)) {
            throw new AccessDeniedHttpException('Seuls la direction et l’enseignant peuvent marquer les présences.');
        }
        $this->authorizeSchedule($session->schedule, $actor);

        $student = Student::whereKey($studentId)
            ->where('school_class_id', $session->schedule->school_class_id)
            ->where('is_active', true)
            ->first();
        if (! $student) {
            throw new NotFoundHttpException('Cet élève actif ne fait pas partie de la classe de cette séance.');
        }

        if ($session->status !== 'open') {
            $attendance = Attendance::where('attendance_session_id', $session->id)
                ->where('student_id', $student->id)
                ->first();
            $hasApprovedRequest = $status === 'excused'
                && $session->status === 'closed'
                && $attendance
                && in_array($attendance->status, ['absent', 'excused'], true)
                && AbsenceRequest::query()
                    ->where('student_id', $student->id)
                    ->whereIn('type', ['permission', 'justification'])
                    ->where('status', 'approved')
                    ->where(function ($query) use ($attendance, $session) {
                        $query->where('attendance_id', $attendance->id)
                            ->orWhere(function ($dates) use ($session) {
                                $dates->where(function ($bounded) {
                                    $bounded->whereNotNull('start_date')->orWhereNotNull('end_date');
                                })->where(function ($start) use ($session) {
                                    $start->whereNull('start_date')->orWhereDate('start_date', '<=', $session->session_date);
                                })->where(function ($end) use ($session) {
                                    $end->whereNull('end_date')->orWhereDate('end_date', '>=', $session->session_date);
                                });
                            });
                    })
                    ->exists();

            if (! $hasApprovedRequest) {
                $this->ensureOpen($session);
            }
        }

        return Attendance::updateOrCreate(
            ['attendance_session_id' => $session->id, 'student_id' => $student->id],
            ['marked_by' => $actor->id, 'status' => $status, 'method' => 'manual', 'marked_at' => now(), 'comment' => $comment],
        )->load('student');
    }

    public function scan(string $qrToken, User $actor): Attendance
    {
        $student = $actor->studentProfile;
        if (! $student || ! $student->is_active) {
            throw new AccessDeniedHttpException('Aucun profil élève actif n’est lié à ce compte.');
        }

        $session = AttendanceSession::where('qr_token', $qrToken)->where('status', 'open')->with('schedule')->first();
        if (! $session) {
            throw new NotFoundHttpException('Ce code QR est invalide ou la séance est fermée.');
        }
        if ($student->school_class_id !== $session->schedule->school_class_id) {
            throw new AccessDeniedHttpException('Cette séance ne correspond pas à votre classe.');
        }

        $startsAt = Carbon::parse($session->session_date->toDateString().' '.$session->schedule->getRawOriginal('starts_at'));
        $status = now()->greaterThanOrEqualTo($startsAt->copy()->addMinutes(30)) ? 'late' : 'present';

        return Attendance::updateOrCreate(
            ['attendance_session_id' => $session->id, 'student_id' => $student->id],
            ['marked_by' => $actor->id, 'status' => $status, 'method' => 'qr', 'marked_at' => now()],
        )->load('student');
    }

    public function close(AttendanceSession $session, User $actor): AttendanceSession
    {
        $session->loadMissing('schedule');
        $this->authorizeSchedule($session->schedule, $actor);
        $this->ensureOpen($session);

        DB::transaction(function () use ($session) {
            $locked = AttendanceSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'open') {
                throw new ConflictHttpException('Cette séance est déjà clôturée.');
            }
            $locked->update(['status' => 'closed', 'closed_at' => now()]);
        });

        $session->refresh()->load(['schedule.course', 'attendances.student.parents']);
        foreach ($session->attendances->where('status', 'absent') as $attendance) {
            $student = $attendance->student;
            $consecutiveAbsences = $this->consecutiveAbsences($student);
            foreach ($student->parents->where('role', 'parent') as $parent) {
                $parent->notify(new StudentAbsenceNotification($student, $session, $consecutiveAbsences));
            }
        }

        return $session->load(['schedule.course', 'schedule.schoolClass', 'attendances.student']);
    }

    private function consecutiveAbsences(Student $student): int
    {
        $recent = Attendance::where('student_id', $student->id)
            ->whereHas('attendanceSession', fn ($query) => $query->where('status', 'closed'))
            ->with('attendanceSession:id,session_date')
            ->orderByDesc(AttendanceSession::select('session_date')->whereColumn('attendance_sessions.id', 'attendances.attendance_session_id'))
            ->get()
            ->take(20);

        $count = 0;
        foreach ($recent as $attendance) {
            if ($attendance->status !== 'absent') {
                break;
            }
            $count++;
        }
        return $count;
    }

    private function ensureOpen(AttendanceSession $session): void
    {
        if ($session->status !== 'open') {
            throw new ConflictHttpException('La séance est clôturée.');
        }
    }

    private function authorizeSchedule(Schedule $schedule, User $actor): void
    {
        if (in_array($actor->role, ['admin', 'direction'], true)) {
            return;
        }
        if ($actor->role !== 'teacher' || (int) $schedule->teacher_id !== (int) $actor->id) {
            throw new AccessDeniedHttpException('Vous ne pouvez gérer que vos propres séances.');
        }
    }
}
