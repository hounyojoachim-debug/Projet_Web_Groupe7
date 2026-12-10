<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\RespondsWithJson;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCourseRequest;
use App\Http\Requests\UpdateCourseRequest;
use App\Http\Resources\CourseResource;
use App\Models\Course;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CourseController extends Controller
{
    use RespondsWithJson;

    /**
     * List courses with optional filters (category, is_active, search).
     */
    public function index(Request $request): JsonResponse
    {
        $courses = Course::query()
            ->withCount('schedules')
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->string('category')))
            ->when($request->has('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->string('search')->trim().'%';
                $q->where(fn ($sub) => $sub->where('code', 'like', $term)->orWhere('name', 'like', $term));
            })
            ->orderBy('name')
            ->get();

        return $this->successResponse(
            CourseResource::collection($courses),
            'Liste des matières récupérée.'
        );
    }

    /**
     * Create a new course.
     */
    public function store(StoreCourseRequest $request): JsonResponse
    {
        $course = Course::create($request->validated());

        return $this->successResponse(
            new CourseResource($course),
            'Matière créée avec succès.',
            201
        );
    }

    /**
     * Show a single course.
     */
    public function show(Course $course): JsonResponse
    {
        $course->loadCount('schedules');

        return $this->successResponse(
            new CourseResource($course),
            'Matière récupérée.'
        );
    }

    /**
     * Update a course.
     */
    public function update(UpdateCourseRequest $request, Course $course): JsonResponse
    {
        $course->update($request->validated());

        return $this->successResponse(
            new CourseResource($course->fresh()->loadCount('schedules')),
            'Matière mise à jour.'
        );
    }

    /**
     * Delete a course when it is not used in any schedule.
     */
    public function destroy(Course $course): JsonResponse
    {
        if ($course->schedules()->exists()) {
            return $this->errorResponse(
                'Impossible de supprimer cette matière car elle est utilisée dans un emploi du temps. Désactivez-la plutôt.',
                409
            );
        }

        $course->delete();

        return $this->successResponse(null, 'Matière supprimée.');
    }
}
