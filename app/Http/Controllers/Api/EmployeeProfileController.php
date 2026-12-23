<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EmployeeProfile;
use App\Support\ApiResponse;
use App\Support\EmployeeProfileSections;
use App\Support\ProfileForm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** The signed-in employee's own HR profile as a dynamic form (view + submit). */
class EmployeeProfileController extends Controller
{
    protected function profile(Request $request): EmployeeProfile
    {
        return EmployeeProfile::firstOrCreate(['user_id' => $request->user()->id]);
    }

    public function show(Request $request): JsonResponse
    {
        return ApiResponse::success('Profile form fetched.', ['form' => ProfileForm::build($request->user(), $this->profile($request))]);
    }

    /** Saves the fields that were sent; fields that are not sent stay as they are. */
    public function submit(Request $request): JsonResponse
    {
        $user = $request->user();
        $profile = $this->profile($request);
        $fields = collect(ProfileForm::fields())->whereIn('key', ProfileForm::editableKeys())->keyBy('key');

        $rules = [];
        foreach ($fields as $key => $f) {
            $rules[$key] = ['sometimes', ...array_map(fn ($r) => $r === 'required' ? 'filled' : $r, $f['rules'])];
            if ($f['type'] === 'file') {
                $rules["remove_{$key}"] = ['nullable', 'boolean'];
            }
        }
        $data = $request->validate($rules);

        $values = [];
        foreach ($fields as $key => $f) {
            if ($f['type'] === 'file') {
                $current = $profile->{$key};
                if ($request->hasFile($key)) {
                    $current && Storage::delete($current);
                    $values[$key] = $request->file($key)->store("employees/{$user->id}");
                } elseif ($request->boolean("remove_{$key}") && $current) {
                    Storage::delete($current);
                    $values[$key] = null;
                }

                continue;
            }
            if ($request->exists($key)) {
                $values[$key] = filled($data[$key] ?? null) ? trim((string) $data[$key]) : null;
            }
        }
        // forceFill: columns added later are not in the model's cached column list yet
        $profile->forceFill($values)->save();

        return ApiResponse::success('Profile saved.', ['form' => ProfileForm::build($user, $profile->fresh())]);
    }

    public function file(Request $request, string $field)
    {
        abort_unless(in_array($field, EmployeeProfileSections::fileFields(), true), 404);
        $path = $this->profile($request)->{$field};
        abort_unless($path && str_starts_with($path, "employees/{$request->user()->id}/") && Storage::exists($path), 404);

        return Storage::download($path, Str::slug(str_replace('_file', '', $field)).'.'.pathinfo($path, PATHINFO_EXTENSION), ['X-Content-Type-Options' => 'nosniff']);
    }
}
