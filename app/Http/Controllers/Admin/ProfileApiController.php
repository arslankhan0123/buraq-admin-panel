<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmployeeProfile;
use App\Support\EmployeeProfileSections;
use App\Support\ProfileForm;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Settings → Profile API: what the mobile app can read and send for the employee profile. Always built from the live columns. */
class ProfileApiController extends Controller
{
    public function index(): View
    {
        $fields = collect(ProfileForm::fields());
        $sections = collect(EmployeeProfileSections::all())->map(fn ($s, $k) => [
            'title' => $s['label'],
            'editable' => ! in_array($k, EmployeeProfileSections::APP_READONLY, true),
            'fields' => $fields->where('section', $k)->values(),
        ]);

        // A sample of the real response, using the signed-in admin's own (usually empty) profile.
        $sample = ProfileForm::build(Auth::user(), new EmployeeProfile(['user_id' => Auth::id()]));
        $sample['tabs'] = array_slice($sample['tabs'], 0, 1);
        $sample['tabs'][0]['sections'] = array_slice($sample['tabs'][0]['sections'], 0, 1);
        $sample['tabs'][0]['sections'][0]['fields'] = array_slice($sample['tabs'][0]['sections'][0]['fields'], 0, 3);

        return view('admin.settings.profile-api', [
            'sections' => $sections,
            'detected' => $fields->where('detected', true)->values(),
            'total' => $fields->count(),
            'baseUrl' => rtrim(url('/api'), '/'),
            'sample' => $sample,
            'people' => User::orderBy('name')->get()->reject(fn ($u) => $u->isMasterAdmin() || ! Auth::user()->canSee('users', $u))->values(),
            'readonly' => EmployeeProfileSections::APP_READONLY,
        ]);
    }

    /** The same form the app gets from GET /profile/form, for one user, to draw the phone preview. */
    public function preview(User $user): JsonResponse
    {
        abort_if($user->isMasterAdmin() && ! Auth::user()->isMasterAdmin(), 404);
        abort_unless(Auth::user()->canSee('users', $user), 404);

        // The preview leaves out the tabs the person looking at it may not open on the profile page either.
        $without = array_keys(array_diff_key(EmployeeProfileSections::TABS, EmployeeProfileSections::tabsFor(Auth::user())));

        return response()->json(['name' => $user->name, 'form' => ProfileForm::build($user, EmployeeProfile::firstOrNew(['user_id' => $user->id]), $without)]);
    }
}
