<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\EmployeeProfileLog;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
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
        ApiToken::where('user_id', $current->user_id)
            ->whereKeyNot($current->id)
            ->delete();

        EmployeeProfileLog::record($user, $user, 'worker', 'Password changed', [], 'app');

        return ApiResponse::success('Password changed. Other devices were signed out.');
    }
}
