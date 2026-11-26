<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        // role tidak pernah diambil dari input: siapa pun yang mendaftar adalah customer.
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'], // di-hash otomatis oleh cast 'hashed'
            'role' => 'customer',
            'is_active' => true,
        ]);

        return response()->json(['data' => $this->tokenPayload($user)], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', strtolower(trim($credentials['email'])))->first();

        // Pesan sama untuk email salah, password salah, dan akun nonaktif: tidak membocorkan akun mana yang ada.
        if (! $user || ! $user->is_active || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => ['Email atau password salah, atau akun nonaktif.']]);
        }

        return response()->json(['data' => $this->tokenPayload($user)]);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete(); // hanya token yang dipakai saat ini yang dicabut
        }

        return response()->json(['message' => 'Berhasil keluar.']);
    }

    public function user(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    private function tokenPayload(User $user): array
    {
        $expiresAt = now()->addDay();

        return [
            'user' => new UserResource($user),
            'token' => $user->createToken('api', ['*'], $expiresAt)->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }
}