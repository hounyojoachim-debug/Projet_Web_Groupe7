<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\RespondsWithJson;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreScheduleRequest;
use App\Http\Requests\UpdateScheduleRequest;
use App\Http\Resources\ScheduleResource;
use App\Models\Schedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScheduleController extends Controller
{
    use RespondsWithJson;

    /**
     * List schedules with optional filters (academic_year_id, school_class_id, teacher_id, day_of_week, is_active).
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'academic_year_id' => ['sometimes', 'integer', 'exists:academic_years,id'],
            'school_class_id' => ['sometimes', 'integer', 'exists:school_classes,id'],
            'teacher_id' => ['sometimes', 'integer', 'exists:users,id'],
            'day_of_week' => ['sometimes', 'integer', 'between:1,7'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $user = $request->user();
        $visibleClassIds = match ($user->role) {
            'student' => $user->studentProfile()->pluck('school_class_id'),
            'parent' => $user->children()->pluck('school_class_id')->unique(),
            default => null,
        };

        if (isset($filters['school_class_id']) && $visibleClassIds !== null
            && ! $visibleClassIds->contains((int) $filters['school_class_id'])) {
            return $this->errorResponse('Vous ne pouvez consulter que le programme de votre classe ou de celle de votre enfant.', 403);
        }

        $schedules = Schedule::query()
            ->with(['schoolClass', 'course', 'teacher'])
            ->when($user->role === 'teacher', fn ($q) => $q->where('teacher_id', $user->id))
            ->when($visibleClassIds !== null, fn ($q) => $q->whereIn('school_class_id', $visibleClassIds))
            ->when(in_array($user->role, ['student', 'parent'], true), fn ($q) => $q->where('is_active', true))
            ->when(isset($filters['academic_year_id']), fn ($q) => $q->where('academic_year_id', $filters['academic_year_id']))
            ->when(isset($filters['school_class_id']), fn ($q) => $q->where('school_class_id', $filters['school_class_id']))
            ->when(isset($filters['teacher_id']), fn ($q) => $q->where('teacher_id', $filters['teacher_id']))
            ->when(isset($filters['day_of_week']), fn ($q) => $q->where('day_of_week', $filters['day_of_week']))
            ->when(array_key_exists('is_active', $filters), fn ($q) => $q->where('is_active', $filters['is_active']))
            ->orderBy('day_of_week')
            ->orderBy('starts_at')
            ->get();

        return $this->successResponse(
            ScheduleResource::collection($schedules),
            'Liste des emplois du temps récupérée.'
        );
    }

    /**
     * Create a new schedule slot after checking for class, teacher, and room conflicts.
     */
    public function store(StoreScheduleRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['is_active'] = $data['is_active'] ?? true;

        if ($data['is_active'] && ($conflict = $this->findConflictMessage($data))) {
            return $this->errorResponse($conflict, 409);
        }

        $schedule = Schedule::create($data);
        $schedule->load(['schoolClass', 'course', 'teacher']);

        return $this->successResponse(
            new ScheduleResource($schedule),
            'Créneau ajouté à l\'emploi du temps.',
            201
        );
    }

    /**
     * Show a single schedule slot.
     */
    public function show(Request $request, Schedule $schedule): JsonResponse
    {
        $user = $request->user();

        if ($user->role === 'teacher' && (int) $schedule->teacher_id !== (int) $user->id) {
            return $this->errorResponse('Vous ne pouvez consulter que vos propres emplois du temps.', 403);
        }

        $schedule->load(['schoolClass', 'course', 'teacher']);

        return $this->successResponse(
            new ScheduleResource($schedule),
            'Créneau récupéré.'
        );
    }

    /**
     * Update a schedule slot after checking for conflicts.
     */
    public function update(UpdateScheduleRequest $request, Schedule $schedule): JsonResponse
    {
        $merged = array_merge([
            'academic_year_id' => $schedule->academic_year_id,
            'school_class_id' => $schedule->school_class_id,
            'teacher_id' => $schedule->teacher_id,
            'day_of_week' => $schedule->day_of_week,
            'starts_at' => $schedule->starts_at?->format('H:i'),
            'ends_at' => $schedule->ends_at?->format('H:i'),
            'room' => $schedule->room,
            'is_active' => $schedule->is_active,
        ], $request->validated());

        $classAcademicYearId = \App\Models\SchoolClass::whereKey($merged['school_class_id'])->value('academic_year_id');
        if ((int) $classAcademicYearId !== (int) $merged['academic_year_id']) {
            return $this->errorResponse('La classe doit appartenir à l’année scolaire sélectionnée.', 422);
        }

        if ($merged['ends_at'] <= $merged['starts_at']) {
            return $this->errorResponse("L'heure de fin doit être postérieure à l'heure de début.", 422);
        }

        if ($merged['is_active'] && ($conflict = $this->findConflictMessage($merged, $schedule->id))) {
            return $this->errorResponse($conflict, 409);
        }

        $schedule->update($request->validated());
        $schedule->load(['schoolClass', 'course', 'teacher']);

        return $this->successResponse(
            new ScheduleResource($schedule),
            'Créneau mis à jour.'
        );
    }

    /**
     * Delete a schedule slot when no attendance sessions are attached.
     */
    public function destroy(Schedule $schedule): JsonResponse
    {
        if ($schedule->attendanceSessions()->exists()) {
            return $this->errorResponse(
                'Impossible de supprimer ce créneau car des séances de présence y sont liées. Désactivez-le plutôt.',
                409
            );
        }

        $schedule->delete();

        return $this->successResponse(null, 'Créneau supprimé.');
    }

    /**
     * Detect overlapping active schedules for the same class, teacher, or room.
     */
    private function findConflictMessage(array $data, ?int $ignoreId = null): ?string
    {
        $baseQuery = fn () => Schedule::query()
            ->where('academic_year_id', $data['academic_year_id'])
            ->where('day_of_week', $data['day_of_week'])
            ->where('is_active', true)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->where('starts_at', '<', $data['ends_at'])
            ->where('ends_at', '>', $data['starts_at']);

        if ($baseQuery()->where('school_class_id', $data['school_class_id'])->exists()) {
            return "Conflit d'horaire : cette classe a déjà un cours sur ce créneau.";
        }

        if ($baseQuery()->where('teacher_id', $data['teacher_id'])->exists()) {
            return "Conflit d'horaire : cet enseignant a déjà un cours sur ce créneau.";
        }

        if (!empty($data['room']) && $baseQuery()->where('room', $data['room'])->exists()) {
            return "Conflit d'horaire : cette salle est déjà occupée sur ce créneau.";
        }

        return null;
    }
}
