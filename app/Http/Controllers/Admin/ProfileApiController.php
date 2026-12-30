<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmployeeProfile;
use App\Support\AppProfileFields;
use App\Support\EmployeeProfileSections;
use App\Support\ProfileForm;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Settings → Profile API: what the mobile app can read and send for the employee profile. Always built from the live columns. */
class ProfileApiController extends Controller
{
    public function index(): View
    {
        $sample = ProfileForm::build(Auth::user(), new EmployeeProfile(['user_id' => Auth::id()]));
        $sample['tabs'] = array_slice($sample['tabs'], 0, 1);
        foreach ($sample['tabs'] as &$tab) {
            $tab['sections'] = array_slice($tab['sections'], 0, 1);
            $tab['sections'][0]['fields'] = array_slice($tab['sections'][0]['fields'], 0, 2);
        }
        unset($tab);

        return view('admin.settings.profile-api', [
            'catalog' => ProfileForm::catalog(),
            'icons' => collect(ProfileForm::NAMES)->mapWithKeys(fn ($name, $tab) => [$name => EmployeeProfileSections::TABS[$tab]['icon']])->all() + ['history' => 'history'],
            'hidden' => AppProfileFields::hidden(),
            'locked' => AppProfileFields::locked(),
            'offSections' => AppProfileFields::hiddenSections(),
            'detected' => collect(ProfileForm::fields())->where('detected', true)->values(),
            'baseUrl' => rtrim(url('/api'), '/'),
            'sample' => $sample,
            'people' => User::orderBy('name')->get()->reject(fn ($u) => $u->isMasterAdmin() || ! Auth::user()->canSee('users', $u))->values(),
        ]);
    }

    /** Stores what the app may show and change. */
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'known' => ['required', 'array'], 'known.*' => ['string', 'max:80'],
            'show' => ['nullable', 'array'], 'show.*' => ['string', 'max:80'],
            'edit' => ['nullable', 'array'], 'edit.*' => ['string', 'max:80'],
        ]);

        // Only what was on the page is decided here; a column added in the meantime keeps its default.
        $catalog = [];
        foreach (ProfileForm::catalog() as $tab) {
            foreach ($tab['sections'] as $s) {
                $catalog[$s['key']] = array_values(array_intersect($s['kind'] === 'list' ? [$s['key']] : array_column($s['fields'], 'key'), $data['known']));
            }
        }
        AppProfileFields::save($catalog, $data['show'] ?? [], $data['edit'] ?? []);

        return redirect()->route('admin.settings.profile-api')->with('success', 'Saved. The app gets the new selection from its next request on.');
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
