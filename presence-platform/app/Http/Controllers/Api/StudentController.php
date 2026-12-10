<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\RespondsWithJson;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreStudentRequest;
use App\Http\Requests\UpdateStudentRequest;
use App\Http\Resources\StudentResource;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentController extends Controller
{
    use RespondsWithJson;

    /**
     * List students with optional filters (school_class_id, is_active, search).
     */
    public function index(Request $request): JsonResponse
    {
        $students = Student::query()
            ->with(['schoolClass', 'parents'])
            ->when($request->filled('school_class_id'), fn ($q) => $q->where('school_class_id', $request->integer('school_class_id')))
            ->when($request->has('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->string('search')->trim().'%';
                $q->where(fn ($sub) => $sub
                    ->where('student_number', 'like', $term)
                    ->orWhere('first_name', 'like', $term)
                    ->orWhere('last_name', 'like', $term));
            })
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        return $this->successResponse(
            StudentResource::collection($students),
            'Liste des élèves récupérée.'
        );
    }

    /**
     * Create a new student record.
     */
    public function store(StoreStudentRequest $request): JsonResponse
    {
        $student = Student::create($request->validated());
        $student->load(['schoolClass', 'parents']);

        return $this->successResponse(
            new StudentResource($student),
            'Élève créé avec succès.',
            201
        );
    }

    /**
     * Show a single student with class and parents.
     */
    public function show(Student $student): JsonResponse
    {
        $student->load(['schoolClass.academicYear', 'parents']);

        return $this->successResponse(
            new StudentResource($student),
            'Élève récupéré.'
        );
    }

    /**
     * Update a student record.
     */
    public function update(UpdateStudentRequest $request, Student $student): JsonResponse
    {
        $student->update($request->validated());
        $student->load(['schoolClass', 'parents']);

        return $this->successResponse(
            new StudentResource($student),
            'Élève mis à jour.'
        );
    }

    /**
     * Delete a student when no attendance or absence request history exists.
     */
    public function destroy(Student $student): JsonResponse
    {
        if ($student->attendances()->exists() || $student->absenceRequests()->exists()) {
            return $this->errorResponse(
                "Impossible de supprimer cet élève car il possède un historique de présences ou de demandes d'absence. Désactivez-le plutôt.",
                409
            );
        }

        $student->delete();

        return $this->successResponse(null, 'Élève supprimé.');
    }
}
