<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\UserResource;
use App\Models\ApiToken;
use App\Models\TenantUserDirectory;
use App\Rules\UniqueLoginEmail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    public function show(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'email' => ['sometimes', 'required', 'email', 'max:190', new UniqueLoginEmail($user->email)],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
        ]);

        $oldEmail = $user->email;
        $user->update($data);

        // Keep the central login directory in sync when the email changes.
        if ($oldEmail !== $user->email) {
            TenantUserDirectory::where('email', $oldEmail)->update(['email' => $user->email]);
        }

        return response()->json([
            'message' => 'Profile updated.',
            'data' => new UserResource($user->fresh()),
        ]);
    }

    public function password(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
        }

        $user->update(['password' => $data['password']]);

        // Sign every other device out; keep the one making this request.
        $current = $request->attributes->get('api_token');
        ApiToken::where('tenant_id', $current->tenant_id)
            ->where('tenant_user_id', $current->tenant_user_id)
            ->whereKeyNot($current->id)
            ->delete();

        return response()->json(['message' => 'Password changed. Other devices were signed out.']);
    }
}
