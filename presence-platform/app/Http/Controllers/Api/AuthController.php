<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['sometimes', Rule::in(['student', 'parent'])],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'role' => $data['role'] ?? 'student',
            'password' => $data['password'],
        ]);

        $token = $user->createToken('api')->plainTextToken;

        return response()->json([
            'message' => 'Compte créé.',
            'data' => ['token' => $token, 'user' => $user->only(['id', 'name', 'email', 'role', 'phone'])],
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['sometimes', 'string', 'max:100'],
        ]);

        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            return response()->json(['message' => 'Identifiants incorrects.', 'data' => null], 401);
        }

        $token = $user->createToken($credentials['device_name'] ?? 'api')->plainTextToken;

        return response()->json([
            'message' => 'Connexion réussie.',
            'data' => ['token' => $token, 'user' => $user->only(['id', 'name', 'email', 'role', 'phone'])],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        if ($token && method_exists($token, 'delete')) {
            $token->delete();
        }

        return response()->json(['message' => 'Déconnexion réussie.', 'data' => null]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'message' => 'Utilisateur connecté.',
            'data' => $request->user()->only(['id', 'name', 'email', 'role', 'phone']),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($request->user()->id)],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'current_password' => ['required_with:password', 'string'],
            'password' => ['sometimes', 'required', 'string', 'min:8', 'confirmed'],
        ]);

        if (isset($data['password']) && ! Hash::check($data['current_password'], $request->user()->password)) {
            return response()->json([
                'message' => 'Le mot de passe actuel est incorrect.',
                'data' => ['errors' => ['current_password' => ['Le mot de passe actuel est incorrect.']]],
            ], 422);
        }

        $user = $request->user();
        if (isset($data['email']) && $data['email'] !== $user->email) {
            $user->email_verified_at = null;
        }
        unset($data['current_password']);
        $user->fill($data)->save();

        if (isset($data['password'])) {
            $currentToken = $user->currentAccessToken();
            $user->tokens()->when($currentToken && method_exists($currentToken, 'getKey'), fn ($query) => $query->whereKeyNot($currentToken->getKey()))->delete();
        }

        return response()->json(['message' => 'Profil mis à jour.', 'data' => $user->only(['id', 'name', 'email', 'role', 'phone'])]);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);
        Password::sendResetLink($request->only('email'));

        // Réponse identique que l'adresse existe ou non pour éviter l'énumération de comptes.
        return response()->json(['message' => 'Si un compte correspond à cette adresse, un lien de réinitialisation sera envoyé.', 'data' => null]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $status = Password::reset($data, function (User $user, string $password): void {
            $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();
            $user->tokens()->delete();
        });

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json(['message' => 'Le lien de réinitialisation est invalide ou expiré.', 'data' => null], 422);
        }

        return response()->json(['message' => 'Mot de passe réinitialisé. Vous pouvez vous connecter.', 'data' => null]);
    }
}
