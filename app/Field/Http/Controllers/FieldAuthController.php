<?php

namespace App\Field\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FieldAuthController extends Controller
{
    public function __construct(private readonly AuthService $authService) {}

    public function login(Request $request): JsonResponse
    {
        /** @var array{identifier?: string, email?: string, password: string, totp_code?: string|null, device_name?: string} $validated */
        $validated = $request->validate([
            'identifier' => ['required_without:email', 'string', 'max:255'],
            'email' => ['required_without:identifier', 'email'],
            'password' => ['required', 'string'],
            'totp_code' => ['nullable', 'string', 'max:6'],
            'device_name' => ['sometimes', 'string', 'max:120'],
        ]);

        $identifier = $validated['identifier'] ?? $validated['email'] ?? '';
        $errorField = array_key_exists('identifier', $validated) ? 'identifier' : 'email';

        $user = $this->authService->attemptLogin(
            identifier: $identifier,
            password: $validated['password'],
            totpCode: $validated['totp_code'] ?? null,
            errorField: $errorField,
        );

        $deviceName = $validated['device_name'] ?? 'field-pwa';
        $token = $user->createToken($deviceName)->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'phone' => $user->phone,
                'email' => $user->email,
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'phone' => $user->phone,
                'email' => $user->email,
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->currentAccessToken()->delete();

        return response()->json(status: 204);
    }
}
