<?php

namespace App\Notifications;

use App\Models\AttendanceSession;
use App\Models\Student;
use Illuminate\Notifications\Notification;

class StudentAbsenceNotification extends Notification
{
    public function __construct(
        private readonly Student $student,
        private readonly AttendanceSession $session,
        private readonly int $consecutiveAbsences,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $studentName = trim($this->student->first_name.' '.$this->student->last_name);
        $courseName = $this->session->schedule->course->name;
        $date = $this->session->session_date->format('d/m/Y');

        return [
            'category' => 'student_absence',
            'title' => 'Absence signalée : '.$studentName,
            'message' => $studentName.' a été marqué(e) absent(e) au cours de '.$courseName.' le '.$date.'.',
            'student' => [
                'id' => $this->student->id,
                'name' => $studentName,
            ],
            'course' => [
                'id' => $this->session->schedule->course->id,
                'name' => $courseName,
            ],
            'attendance_session' => [
                'id' => $this->session->id,
                'date' => $this->session->session_date->toDateString(),
            ],
            'consecutive_absences' => $this->consecutiveAbsences,
            'consecutive_absence_alert' => $this->consecutiveAbsences >= 3,
        ];
    }
}
