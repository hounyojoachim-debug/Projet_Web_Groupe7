<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\RespondsWithJson;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreParentStudentRequest;
use App\Http\Requests\UpdateParentStudentRequest;
use App\Http\Resources\ParentStudentResource;
use App\Models\ParentStudent;
use App\Models\User;
use App\Notifications\SchoolActivityNotification;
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

        $link = DB::transaction(function () use ($data, $request) {
            if (!empty($data['is_primary_contact'])) {
                ParentStudent::query()
                    ->where('student_id', $data['student_id'])
                    ->update(['is_primary_contact' => false]);
            }

            $link = ParentStudent::create($data);
            $link->load(['parent', 'student.schoolClass']);
            $this->notifyAffectedAccounts($link, $request->user(), 'parent_link_created');

            return $link;
        });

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
        $changed = collect($data)->contains(fn ($value, $key) => $value !== $parentStudent->getAttribute($key));

        DB::transaction(function () use ($parentStudent, $data, $changed, $request) {
            if (!empty($data['is_primary_contact'])) {
                ParentStudent::query()
                    ->where('student_id', $parentStudent->student_id)
                    ->whereKeyNot($parentStudent->id)
                    ->update(['is_primary_contact' => false]);
            }

            $parentStudent->update($data);
            if ($changed) {
                $parentStudent->load(['parent', 'student.schoolClass']);
                $this->notifyAffectedAccounts($parentStudent, $request->user(), 'parent_link_updated');
            }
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
    public function destroy(Request $request, ParentStudent $parentStudent): JsonResponse
    {
        DB::transaction(function () use ($parentStudent, $request) {
            $parentStudent->load(['parent', 'student.schoolClass']);
            $parentStudent->delete();
            $parentStudent->student->unsetRelation('parents');
            $this->notifyAffectedAccounts($parentStudent, $request->user(), 'parent_link_removed');
        });

        return $this->successResponse(null, 'Lien parent-élève supprimé.');
    }

    private function notifyAffectedAccounts(ParentStudent $link, User $actor, string $category): void
    {
        $link->loadMissing(['parent', 'student.schoolClass', 'student.user', 'student.parents']);
        $student = $link->student;
        $studentName = trim($student->first_name.' '.$student->last_name);
        $parentName = $link->parent->name;
        $relationship = $link->relationship ?: 'parent/tuteur';
        $recipients = collect([$link->parent, $student->user])
            ->merge($student->parents->where('role', 'parent'))
            ->filter()
            ->unique('id');

        foreach ($recipients as $recipient) {
            $isTargetParent = (int) $recipient->id === (int) $link->parent_id;
            [$title, $message] = match ($category) {
                'parent_link_created' => $isTargetParent
                    ? ['Lien parent-élève créé', 'Vous avez été rattaché(e) à '.$studentName.' comme '.$relationship.'.']
                    : ['Nouveau lien parent-élève', $recipient->role === 'student'
                        ? $parentName.' a été rattaché(e) à votre profil comme '.$relationship.'.'
                        : $parentName.' a été rattaché(e) à '.$studentName.' comme '.$relationship.'.'],
                'parent_link_updated' => ['Lien parent-élève modifié', 'Le lien de '.$parentName.' avec '.$studentName.' a été mis à jour.'],
                default => $isTargetParent
                    ? ['Lien parent-élève supprimé', 'Votre lien avec '.$studentName.' a été supprimé.']
                    : ['Lien parent-élève supprimé', 'Le lien de '.$parentName.' avec '.$studentName.' a été supprimé.'],
            };

            $recipient->notify(new SchoolActivityNotification(
                $category,
                $title,
                $message,
                [
                    'parent' => ['id' => $link->parent_id, 'name' => $parentName],
                    'student' => ['id' => $student->id, 'name' => $studentName, 'student_number' => $student->student_number],
                    'school_class' => ['id' => $student->school_class_id, 'name' => $student->schoolClass->name],
                    'relationship' => $relationship,
                    'is_primary_contact' => (bool) $link->is_primary_contact,
                    'actor' => ['id' => $actor->id, 'name' => $actor->name],
                ],
            ));
        }
    }
}
