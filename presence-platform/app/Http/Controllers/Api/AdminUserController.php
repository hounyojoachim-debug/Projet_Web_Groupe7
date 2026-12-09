<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AbsenceRequest;
use App\Models\AttendanceSession;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminUserController extends Controller
{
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

        $user = User::create($data);

        return response()->json([
            'message' => 'Compte créé.',
            'data' => $user->only(['id', 'name', 'email', 'phone', 'role']),
        ], 201);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ((int) $request->user()->id === (int) $user->id || $user->role === 'admin') {
            return response()->json([
                'message' => 'La direction ne peut pas supprimer son propre compte ni un compte administrateur.',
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
            $user->delete();
        });

        return response()->json(['message' => 'Utilisateur supprimé.', 'data' => null]);
    }
}
