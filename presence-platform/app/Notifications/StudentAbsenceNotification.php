<?php

namespace App\Notifications;

use App\Models\AttendanceSession;
use App\Models\Student;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StudentAbsenceNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly Student $student,
        private readonly AttendanceSession $session,
        private readonly int $consecutiveAbsences,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject('Absence signalée : '.$this->student->first_name.' '.$this->student->last_name)
            ->greeting('Bonjour,')
            ->line($this->student->first_name.' '.$this->student->last_name.' a été marqué absent(e) au cours de '.$this->session->schedule->course->name.'.')
            ->line('Date : '.$this->session->session_date->format('d/m/Y').'.');

        if ($this->consecutiveAbsences >= 3) {
            $message->line('Alerte : '.$this->consecutiveAbsences.' absences successives ont été enregistrées pour cet élève.');
        }

        return $message->line('Pour toute question ou demande de justification, veuillez contacter l’établissement.');
    }
}
