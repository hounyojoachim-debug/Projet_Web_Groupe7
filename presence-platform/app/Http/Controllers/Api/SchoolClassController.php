<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\RespondsWithJson;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSchoolClassRequest;
use App\Http\Requests\UpdateSchoolClassRequest;
use App\Http\Resources\ScheduleResource;
use App\Http\Resources\SchoolClassResource;
use App\Http\Resources\StudentResource;
use App\Models\SchoolClass;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SchoolClassController extends Controller
{
    use RespondsWithJson;

    /**
     * List school classes with optional filters (academic_year_id, level, search).
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $classes = SchoolClass::query()
            ->with('academicYear')
            ->withCount('students')
            ->when($user->role === 'teacher', fn ($q) => $q->whereHas('schedules', fn ($schedules) => $schedules->where('teacher_id', $user->id)))
            ->when($user->role === 'student', fn ($q) => $q->whereHas('students', fn ($students) => $students->where('user_id', $user->id)))
            ->when($user->role === 'parent', fn ($q) => $q->whereHas('students.parents', fn ($parents) => $parents->whereKey($user->id)))
            ->when($request->filled('academic_year_id'), fn ($q) => $q->where('academic_year_id', $request->integer('academic_year_id')))
            ->when($request->filled('level'), fn ($q) => $q->where('level', $request->string('level')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->string('search')->trim().'%';
                $q->where(fn ($sub) => $sub->where('name', 'like', $term)->orWhere('grade', 'like', $term));
            })
            ->orderBy('level')
            ->orderBy('grade')
            ->orderBy('name')
            ->get();

        return $this->successResponse(
            SchoolClassResource::collection($classes),
            'Liste des classes récupérée.'
        );
    }

    /**
     * Create a new school class.
     */
    public function store(StoreSchoolClassRequest $request): JsonResponse
    {
        $schoolClass = SchoolClass::create($request->validated());
        $schoolClass->load('academicYear')->loadCount('students');

        return $this->successResponse(
            new SchoolClassResource($schoolClass),
            'Classe créée avec succès.',
            201
        );
    }

    /**
     * Show a single school class.
     */
    public function show(Request $request, SchoolClass $schoolClass): JsonResponse
    {
        abort_unless($this->canViewClass($request->user(), $schoolClass), 403, 'Vous ne pouvez consulter que les classes auxquelles vous êtes rattaché.');
        $schoolClass->load('academicYear')->loadCount('students');

        return $this->successResponse(
            new SchoolClassResource($schoolClass),
            'Classe récupérée.'
        );
    }

    /**
     * Update a school class.
     */
    public function update(UpdateSchoolClassRequest $request, SchoolClass $schoolClass): JsonResponse
    {
        $schoolClass->update($request->validated());
        $schoolClass->load('academicYear')->loadCount('students');

        return $this->successResponse(
            new SchoolClassResource($schoolClass),
            'Classe mise à jour.'
        );
    }

    /**
     * Delete a school class when no students are enrolled in it.
     */
    public function destroy(SchoolClass $schoolClass): JsonResponse
    {
        if ($schoolClass->students()->exists() || $schoolClass->schedules()->exists()) {
            return $this->errorResponse(
                'Impossible de supprimer cette classe car elle contient des élèves ou des emplois du temps.',
                409
            );
        }

        $schoolClass->delete();

        return $this->successResponse(null, 'Classe supprimée.');
    }

    /**
     * List all students enrolled in the given class.
     */
    public function students(Request $request, SchoolClass $schoolClass): JsonResponse
    {
        abort_unless($this->canViewClass($request->user(), $schoolClass), 403, 'Vous ne pouvez consulter que les élèves de vos classes.');
        $students = $schoolClass->students()
            ->with('parents')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        return $this->successResponse(
            StudentResource::collection($students),
            'Liste des élèves de la classe récupérée.'
        );
    }

    /**
     * Get the weekly course schedule for the given class.
     */
    public function schedule(Request $request, SchoolClass $schoolClass): JsonResponse
    {
        if (! $this->canViewClass($request->user(), $schoolClass)) {
            return $this->errorResponse('Vous ne pouvez consulter que le programme de votre classe ou de celle de votre enfant.', 403);
        }
        
        $schedules = $schoolClass->schedules()
            ->with(['course', 'teacher'])
            ->where('is_active', true)
            ->orderBy('day_of_week')
            ->orderBy('starts_at')
            ->get();

        return $this->successResponse(
            ScheduleResource::collection($schedules),
            'Emploi du temps de la classe récupéré.'
        );
    }

    private function canViewClass(\App\Models\User $user, SchoolClass $schoolClass): bool
    {
        return match ($user->role) {
            'admin', 'direction' => true,
            'teacher' => $schoolClass->schedules()->where('teacher_id', $user->id)->exists(),
            'student' => $user->studentProfile()->where('school_class_id', $schoolClass->id)->exists(),
            'parent' => $user->children()->where('school_class_id', $schoolClass->id)->exists(),
            default => false,
        };
    }
}
