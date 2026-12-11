<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AbsenceRequest;
use App\Models\AttendanceSession;
use App\Models\Schedule;
use App\Models\User;
use App\Http\Resources\AdminUserResource;
use App\Notifications\SchoolActivityNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminUserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'string', 'max:255'],
            'role' => ['sometimes', Rule::in(['admin', 'direction', 'teacher', 'student', 'parent'])],
            'student_profile' => ['sometimes', Rule::in(['present', 'missing'])],
            'parent_links' => ['sometimes', Rule::in(['present', 'missing'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $users = User::query()
            ->with(['studentProfile.schoolClass', 'parentLinks.student.schoolClass'])
            ->when(isset($filters['search']), function ($query) use ($filters) {
                $term = '%'.trim($filters['search']).'%';
                $query->where(fn ($users) => $users
                    ->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('phone', 'like', $term));
            })
            ->when(isset($filters['role']), fn ($query) => $query->where('role', $filters['role']))
            ->when(isset($filters['student_profile']), function ($query) use ($filters) {
                $filters['student_profile'] === 'present'
                    ? $query->where('role', 'student')->whereHas('studentProfile')
                    : $query->whereDoesntHave('studentProfile')->where('role', 'student');
            })
            ->when(isset($filters['parent_links']), function ($query) use ($filters) {
                $filters['parent_links'] === 'present'
                    ? $query->where('role', 'parent')->whereHas('parentLinks')
                    : $query->whereDoesntHave('parentLinks')->where('role', 'parent');
            })
            ->orderBy('name')
            ->paginate($filters['per_page'] ?? 25);

        return response()->json([
            'message' => 'Liste des utilisateurs récupérée.',
            'data' => AdminUserResource::collection($users)->response()->getData(true)['data'],
            'meta' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'per_page' => $users->perPage(),
                'total' => $users->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $allowedRoles = $request->user()->role === 'admin'
            ? ['direction']
            : ['direction', 'teacher'];

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', Rule::in($allowedRoles)],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = DB::transaction(function () use ($data, $request) {
            $user = User::create($data);
            $user->notify(new SchoolActivityNotification(
                'staff_account_created',
                'Compte établissement créé',
                'Un compte '.$user->role.' a été créé pour vous par '.$request->user()->name.'.',
                [
                    'user' => ['id' => $user->id, 'name' => $user->name, 'role' => $user->role],
                    'actor' => ['id' => $request->user()->id, 'name' => $request->user()->name],
                ],
            ));

            return $user;
        });

        return response()->json([
            'message' => 'Compte créé.',
            'data' => $user->only(['id', 'name', 'email', 'phone', 'role']),
        ], 201);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ((int) $request->user()->id === (int) $user->id || $user->role === 'admin') {
            return response()->json([
                'message' => 'Vous ne pouvez pas supprimer votre propre compte ni un compte administrateur.',
                'data' => null,
            ], 409);
        }

        $hasProtectedHistory = Schedule::where('teacher_id', $user->id)->exists()
            || AttendanceSession::where('opened_by', $user->id)->exists()
            || AbsenceRequest::where('requested_by', $user->id)->exists();

        if ($hasProtectedHistory) {
            return response()->json([
                'message' => 'Ce compte est lié à des données historiques et ne peut pas être supprimé.',
                'data' => null,
            ], 409);
        }

        DB::transaction(function () use ($user): void {
            $user->tokens()->delete();
            $user->notifications()->delete();
            $user->delete();
        });

        return response()->json(['message' => 'Utilisateur supprimé.', 'data' => null]);
    }
}
