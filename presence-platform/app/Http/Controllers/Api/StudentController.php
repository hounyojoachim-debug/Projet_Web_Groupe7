<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\RespondsWithJson;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreStudentRequest;
use App\Http\Requests\UpdateStudentRequest;
use App\Http\Resources\StudentResource;
use App\Models\Student;
use App\Models\User;
use App\Notifications\SchoolActivityNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
            ->when($request->user()->role === 'teacher', fn ($q) => $q->whereHas('schoolClass.schedules', fn ($schedules) => $schedules->where('teacher_id', $request->user()->id)))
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
        $student = DB::transaction(function () use ($request) {
            $student = Student::create($request->validated());
            $student->load(['schoolClass', 'parents', 'user']);

            if ($student->user) {
                $studentName = trim($student->first_name.' '.$student->last_name);
                $student->user->notify(new SchoolActivityNotification(
                    'student_profile_created',
                    'Profil élève créé',
                    'Un profil élève a été associé à votre compte dans la classe '.$student->schoolClass->name.'.',
                    [
                        'student' => ['id' => $student->id, 'name' => $studentName, 'student_number' => $student->student_number],
                        'school_class' => ['id' => $student->schoolClass->id, 'name' => $student->schoolClass->name],
                        'actor' => ['id' => $request->user()->id, 'name' => $request->user()->name],
                    ],
                ));
            }

            return $student;
        });

        return $this->successResponse(
            new StudentResource($student),
            'Élève créé avec succès.',
            201
        );
    }

    /**
     * Show a single student with class and parents.
     */
    public function show(Request $request, Student $student): JsonResponse
    {
        if ($request->user()->role === 'teacher' && ! $student->schoolClass()->whereHas('schedules', fn ($schedules) => $schedules->where('teacher_id', $request->user()->id))->exists()) {
            return $this->errorResponse('Vous ne pouvez consulter que les élèves de vos classes.', 403);
        }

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
        $previousUserId = $student->user_id;
        $previousClass = $student->schoolClass()->first();
        $student->update($request->validated());
        $student->load(['schoolClass', 'parents', 'user']);

        $studentName = trim($student->first_name.' '.$student->last_name);
        $actor = ['id' => $request->user()->id, 'name' => $request->user()->name];
        $classChanged = $previousClass && (int) $previousClass->id !== (int) $student->school_class_id;

        if ($previousUserId && (int) $previousUserId !== (int) $student->user_id) {
            $previousUser = User::find($previousUserId);
            $previousUser?->notify(new SchoolActivityNotification(
                'student_profile_unlinked',
                'Profil élève dissocié',
                'Le profil de '.$studentName.' n’est plus associé à votre compte.',
                ['student' => ['id' => $student->id, 'name' => $studentName], 'actor' => $actor],
            ));
        }

        if ($student->user && (int) $previousUserId !== (int) $student->user_id) {
            $student->user->notify(new SchoolActivityNotification(
                'student_profile_linked',
                'Profil élève associé',
                'Le profil de '.$studentName.' a été associé à votre compte dans la classe '.$student->schoolClass->name.'.',
                [
                    'student' => ['id' => $student->id, 'name' => $studentName, 'student_number' => $student->student_number],
                    'school_class' => ['id' => $student->schoolClass->id, 'name' => $student->schoolClass->name],
                    'actor' => $actor,
                ],
            ));
        }

        if ($classChanged) {
            $recipients = collect($student->parents);
            if ($student->user && (int) $previousUserId === (int) $student->user_id) {
                $recipients->push($student->user);
            }
            $recipients = $recipients->filter()->unique('id');
            foreach ($recipients as $recipient) {
                $recipient->notify(new SchoolActivityNotification(
                    'student_class_changed',
                    'Changement de classe',
                    'Le profil de '.$studentName.' a été déplacé de '.$previousClass->name.' vers '.$student->schoolClass->name.'.',
                    [
                        'student' => ['id' => $student->id, 'name' => $studentName],
                        'previous_class' => ['id' => $previousClass->id, 'name' => $previousClass->name],
                        'school_class' => ['id' => $student->schoolClass->id, 'name' => $student->schoolClass->name],
                        'actor' => $actor,
                    ],
                ));
            }
        }

        return $this->successResponse(
            new StudentResource($student),
            'Élève mis à jour.'
        );
    }

    /**
     * Delete a student when no attendance or absence request history exists.
     */
    public function destroy(Request $request, Student $student): JsonResponse
    {
        if ($student->attendances()->exists() || $student->absenceRequests()->exists()) {
            return $this->errorResponse(
                "Impossible de supprimer cet élève car il possède un historique de présences ou de demandes d'absence. Désactivez-le plutôt.",
                409
            );
        }

        DB::transaction(function () use ($request, $student) {
            $student->load(['user', 'parents', 'schoolClass']);
            $studentName = trim($student->first_name.' '.$student->last_name);
            $recipients = collect($student->parents)
                ->push($student->user)
                ->filter()
                ->unique('id');
            $student->delete();

            foreach ($recipients as $recipient) {
                $recipient->notify(new SchoolActivityNotification(
                    'student_profile_deleted',
                    'Profil élève supprimé',
                    'Le profil de '.$studentName.' a été supprimé de la classe '.$student->schoolClass->name.'.',
                    [
                        'student' => ['id' => $student->id, 'name' => $studentName, 'student_number' => $student->student_number],
                        'school_class' => ['id' => $student->schoolClass->id, 'name' => $student->schoolClass->name],
                        'actor' => ['id' => $request->user()->id, 'name' => $request->user()->name],
                    ],
                ));
            }
        });

        return $this->successResponse(null, 'Élève supprimé.');
    }
}
