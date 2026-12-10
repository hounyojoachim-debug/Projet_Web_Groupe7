<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\RespondsWithJson;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreParentStudentRequest;
use App\Http\Requests\UpdateParentStudentRequest;
use App\Http\Resources\ParentStudentResource;
use App\Models\ParentStudent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ParentStudentController extends Controller
{
    use RespondsWithJson;

    /**
     * List parent-student links with optional parent_id or student_id filters.
     */
    public function index(Request $request): JsonResponse
    {
        $links = ParentStudent::query()
            ->with(['parent', 'student.schoolClass'])
            ->when($request->filled('parent_id'), fn ($q) => $q->where('parent_id', $request->integer('parent_id')))
            ->when($request->filled('student_id'), fn ($q) => $q->where('student_id', $request->integer('student_id')))
            ->orderByDesc('is_primary_contact')
            ->get();

        return $this->successResponse(
            ParentStudentResource::collection($links),
            'Liste des liens parent-élève récupérée.'
        );
    }

    /**
     * Link a parent user to a student.
     */
    public function store(StoreParentStudentRequest $request): JsonResponse
    {
        $data = $request->validated();

        $link = DB::transaction(function () use ($data) {
            if (!empty($data['is_primary_contact'])) {
                ParentStudent::query()
                    ->where('student_id', $data['student_id'])
                    ->update(['is_primary_contact' => false]);
            }

            return ParentStudent::create($data);
        });

        $link->load(['parent', 'student.schoolClass']);

        return $this->successResponse(
            new ParentStudentResource($link),
            'Lien parent-élève créé avec succès.',
            201
        );
    }

    /**
     * Show a single parent-student link.
     */
    public function show(ParentStudent $parentStudent): JsonResponse
    {
        $parentStudent->load(['parent', 'student.schoolClass']);

        return $this->successResponse(
            new ParentStudentResource($parentStudent),
            'Lien parent-élève récupéré.'
        );
    }

    /**
     * Update relationship or primary contact status for a parent-student link.
     */
    public function update(UpdateParentStudentRequest $request, ParentStudent $parentStudent): JsonResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($parentStudent, $data) {
            if (!empty($data['is_primary_contact'])) {
                ParentStudent::query()
                    ->where('student_id', $parentStudent->student_id)
                    ->whereKeyNot($parentStudent->id)
                    ->update(['is_primary_contact' => false]);
            }

            $parentStudent->update($data);
        });

        $parentStudent->load(['parent', 'student.schoolClass']);

        return $this->successResponse(
            new ParentStudentResource($parentStudent),
            'Lien parent-élève mis à jour.'
        );
    }

    /**
     * Remove a parent-student link.
     */
    public function destroy(ParentStudent $parentStudent): JsonResponse
    {
        $parentStudent->delete();

        return $this->successResponse(null, 'Lien parent-élève supprimé.');
    }
}
