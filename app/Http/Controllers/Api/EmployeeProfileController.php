<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EmployeeProfile;
use App\Support\ApiResponse;
use App\Support\AppProfileFields;
use App\Support\EmployeeProfileSections;
use App\Support\ProfileForm;
use App\Support\ProfileSubmission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** The signed-in employee's own profile, with the same tabs as the admin panel: look at it, open it as a form, save it. */
class EmployeeProfileController extends Controller
{
    protected function profile(Request $request): EmployeeProfile
    {
        return EmployeeProfile::firstOrCreate(['user_id' => $request->user()->id]);
    }

    /** Read only: labels and readable values. */
    public function show(Request $request): JsonResponse
    {
        return ApiResponse::success('Profile fetched.', ['profile' => ProfileForm::show($request->user(), $this->profile($request))]);
    }

    /** Every field of every tab with its type, options and saved value. */
    public function form(Request $request): JsonResponse
    {
        return ApiResponse::success('Profile form fetched.', ['form' => ProfileForm::build($request->user(), $this->profile($request))]);
    }

    /** Saves the form. Anything missing or empty keeps its stored value. */
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $profile = $this->profile($request);
        $result = ProfileSubmission::save($request, $user, $profile);

        return ApiResponse::success($result['updated'] ? 'Profile updated.' : 'Nothing was changed.', [
            'updated_fields' => $result['updated'],
            'ignored_fields' => $result['ignored'],
            'form' => ProfileForm::build($user->fresh(), $profile->fresh()),
        ]);
    }

    /** The links inside show and form: a file field by its key, or certificate-<id>. */
    public function file(Request $request, string $field)
    {
        $user = $request->user();
        $id = str_starts_with($field, 'certificate-') ? 'certificates' : $field;
        abort_if(in_array($id, AppProfileFields::hidden(), true), 404);
        if (preg_match('/^certificate-(\d+)$/', $field, $m)) {
            $path = $user->certificates()->findOrFail($m[1])->file_path;
        } else {
            abort_unless(in_array($field, EmployeeProfileSections::fileFields(), true), 404);
            $path = $this->profile($request)->{$field};
        }
        abort_unless($path && str_starts_with($path, "employees/{$user->id}/") && Storage::exists($path), 404);

        return Storage::download($path, Str::slug(str_replace('_file', '', $field)).'.'.pathinfo($path, PATHINFO_EXTENSION), ['X-Content-Type-Options' => 'nosniff']);
    }
}
