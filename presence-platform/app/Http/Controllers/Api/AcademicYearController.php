<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\RespondsWithJson;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAcademicYearRequest;
use App\Http\Requests\UpdateAcademicYearRequest;
use App\Http\Resources\AcademicYearResource;
use App\Models\AcademicYear;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AcademicYearController extends Controller
{
    use RespondsWithJson;

    /**
     * List all academic years ordered from most recent to oldest.
     */
    public function index(): JsonResponse
    {
        $years = AcademicYear::query()
            ->withCount('schoolClasses')
            ->orderByDesc('starts_on')
            ->get();

        return $this->successResponse(
            AcademicYearResource::collection($years),
            'Liste des années scolaires récupérée.'
        );
    }

    /**
     * Create a new academic year (and ensure at most one is marked current).
     */
    public function store(StoreAcademicYearRequest $request): JsonResponse
    {
        $data = $request->validated();

        $academicYear = DB::transaction(function () use ($data) {
            if (!empty($data['is_current'])) {
                AcademicYear::query()->update(['is_current' => false]);
            }

            return AcademicYear::create($data);
        });

        return $this->successResponse(
            new AcademicYearResource($academicYear),
            'Année scolaire créée avec succès.',
            201
        );
    }

    /**
     * Show a single academic year.
     */
    public function show(AcademicYear $academicYear): JsonResponse
    {
        $academicYear->loadCount('schoolClasses');

        return $this->successResponse(
            new AcademicYearResource($academicYear),
            'Année scolaire récupérée.'
        );
    }

    /**
     * Update an academic year.
     */
    public function update(UpdateAcademicYearRequest $request, AcademicYear $academicYear): JsonResponse
    {
        $data = $request->validated();
        $dates = array_merge([
            'starts_on' => $academicYear->starts_on->toDateString(),
            'ends_on' => $academicYear->ends_on->toDateString(),
        ], $data);

        if ($dates['ends_on'] <= $dates['starts_on']) {
            return $this->errorResponse('La date de fin doit être postérieure à la date de début.', 422);
        }

        DB::transaction(function () use ($academicYear, $data) {
            if (!empty($data['is_current'])) {
                AcademicYear::query()
                    ->whereKeyNot($academicYear->id)
                    ->update(['is_current' => false]);
            }

            $academicYear->update($data);
        });

        return $this->successResponse(
            new AcademicYearResource($academicYear->fresh()->loadCount('schoolClasses')),
            'Année scolaire mise à jour.'
        );
    }

    /**
     * Delete an academic year when it has no dependent classes or schedules.
     */
    public function destroy(AcademicYear $academicYear): JsonResponse
    {
        if ($academicYear->schoolClasses()->exists() || $academicYear->schedules()->exists()) {
            return $this->errorResponse(
                'Impossible de supprimer cette année scolaire car elle contient des classes ou des emplois du temps.',
                409
            );
        }

        $academicYear->delete();

        return $this->successResponse(null, 'Année scolaire supprimée.');
    }
}
