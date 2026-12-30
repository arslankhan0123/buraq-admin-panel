<?php

namespace App\Support;

use App\Http\Controllers\Admin\EmployeeProfileController;
use App\Models\EmployeeProfile;
use App\Models\EmployeeProfileLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The profile form as the app submits it, all tabs in one request.
 *
 * Values are grouped by tab: {"bankDetails": {"account_number": "..."}}, or bankDetails[account_number] in form-data.
 * Errors and the lists in the answer use the same path, e.g. bankDetails.account_number. The form may also be sent back the way GET returned it (tabs > sections > fields with key and value).
 * Whatever is missing or empty keeps its stored value; "clear_fields" lists the keys to empty on purpose.
 */
class ProfileSubmission
{
    protected const ACCOUNT_KEYS = ['sign_in_email'];

    /** @return array{updated: list<string>, ignored: list<string>} */
    public static function save(Request $original, User $user, EmployeeProfile $profile): array
    {
        $request = self::flatten($original);
        $fields = ProfileForm::editable();

        // The account email and the lists have their own switch in Settings → Profile API.
        $off = [...AppProfileFields::hidden(), ...AppProfileFields::locked()];
        $refused = [];
        foreach (['sign_in_email' => 'sign_in_email', 'certificates' => 'certificates', 'items' => 'acknowledge_items'] as $id => $key) {
            if (in_array($id, $off, true) && ($request->request->has($key) || $request->files->has($key))) {
                $request->request->remove($key);
                $request->files->remove($key);
                $refused[] = $key;
            }
        }

        ProfileWriter::prepare($request, $fields);
        $rules = ProfileWriter::rules($fields, true) + [
            'clear_fields' => ['sometimes', 'array'],
            'clear_fields.*' => ['string', Rule::in(array_keys(array_filter($fields, fn ($f) => $f[1] !== 'file' && ! in_array('required', $f[2], true))))],
        ];
        $rules += [
            'sign_in_email' => ['sometimes', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'acknowledge_items' => ['sometimes', 'array'],
            'acknowledge_items.*' => ['integer'],
        ];
        // A project or supervisor has to be one the form offered.
        foreach ($fields as $key => $f) {
            if (isset($f[3]['source'])) {
                $rules[$key][] = Rule::in(array_filter(array_keys(EmployeeProfileSections::options($f, $profile->{$key}))));
            }
        }
        // Rows that carry an id are the ones the form was opened with; only new rows are added.
        $new = collect((array) $request->input('certificates', []))->map(fn ($r, $i) => (array) $r + ['file' => $request->file("certificates.{$i}.file")])
            ->union(collect((array) $request->file('certificates', []))->map(fn ($r) => (array) $r))
            ->filter(fn ($r) => blank($r['id'] ?? null) && array_filter($r))->all();
        foreach (array_keys($new) as $i) {
            foreach (EmployeeProfileController::certificateRules() as $k => $r) {
                $rules["certificates.{$i}.{$k}"] = $k === 'file' ? ['required', ...array_slice($r, 1)] : str_replace('after_or_equal:issued_on', "after_or_equal:certificates.{$i}.issued_on", $r);
            }
        }

        $names = collect($fields)->map(fn ($f) => mb_strtolower($f[0]))->all();
        try {
            $data = $request->validate($rules, ['clear_fields.*.in' => 'This field cannot be cleared: :input.'], $names);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $key) => [self::path($key) => $m])->all());
        }

        // Everything is valid from here on, so either the whole submission is stored or none of it.
        $updated = DB::transaction(function () use ($request, $user, $profile, $fields, $data, $new) {
            $values = ProfileWriter::values($request, $fields, $user, $profile, true);
            foreach ($data['clear_fields'] ?? [] as $key) {
                $values[$key] = null;
            }
            $updated = ProfileWriter::save($user, $profile, $values, $user, 'app');

            return [...$updated, ...self::saveAccount($user, $data), ...self::addCertificates($user, $new), ...self::acknowledge($user, $data['acknowledge_items'] ?? [])];
        });

        $known = [...array_keys($fields), ...array_map(fn ($k) => 'remove_'.$k, array_keys($fields)), ...self::ACCOUNT_KEYS, 'certificates', 'acknowledge_items', 'clear_fields'];

        return [
            'updated' => array_map(self::path(...), $updated),
            'ignored' => array_map(self::path(...), [...array_values(array_diff(array_keys($request->all()), $known)), ...$refused]),
        ];
    }

    /** city => workerInfo.city, certificates.0.file => tradesSafety.certificates.0.file; unknown keys stay as they are */
    protected static function path(string $key): string
    {
        $tabs = ['sign_in_email' => 'worker', 'certificates' => 'trades', 'acknowledge_items' => 'tools', 'employee_id' => 'worker', 'role' => 'worker', 'crew' => 'office'];
        $field = preg_replace('/^remove_/', '', explode('.', $key)[0]);
        $tab = $tabs[$field] ?? EmployeeProfileSections::fields()[$field]['tab'] ?? null;

        return $tab ? ProfileForm::NAMES[$tab].'.'.$key : $key;
    }

    /**
     * A copy of the request with the values of all sections side by side and the empty ones left out.
     * A new request is built because a JSON body and already read files cannot be rearranged in place.
     */
    protected static function flatten(Request $request): Request
    {
        $wrappers = [...array_values(ProfileForm::NAMES), ...array_keys(EmployeeProfileSections::all()), 'account'];
        $input = $files = [];

        $walk = function (array $data, array &$out) use (&$walk, $wrappers) {
            foreach ($data as $key => $value) {
                if (is_array($value) && in_array($key, $wrappers, true)) {
                    $walk($value, $out);
                } elseif ($value !== null && $value !== '' && $value !== []) {
                    $out[$key] = $value;
                }
            }
        };
        $body = $request->isJson() ? $request->json()->all() : $request->request->all();
        $body = is_array($body['form'] ?? null) ? $body['form'] : $body;
        if (is_array($body['tabs'] ?? null)) {
            $body = self::fromForm($body['tabs']) + array_intersect_key($body, array_flip(['clear_fields', 'acknowledge_items']));
        }
        $walk($body, $input);
        $walk($request->allFiles(), $files);

        return Request::create($request->url(), 'POST', $input, [], $files);
    }

    /** The values inside a form that comes back as GET returned it. Read-only fields and stored files are skipped. */
    protected static function fromForm(array $tabs): array
    {
        $out = [];
        foreach ($tabs as $tab) {
            foreach ((array) ($tab['sections'] ?? []) as $section) {
                foreach ((array) ($section['fields'] ?? []) as $f) {
                    if (isset($f['key']) && ($f['editable'] ?? true) !== false && ($f['type'] ?? null) !== 'file') {
                        $out[$f['key']] = $f['value'] ?? null;
                    }
                }
                if (($section['key'] ?? null) === 'certificates' && ! empty($section['rows'])) {
                    $out['certificates'] = $section['rows'];
                }
            }
        }

        return $out;
    }

    /** @return list<string> */
    protected static function saveAccount(User $user, array $data): array
    {
        $done = [];
        if (isset($data['sign_in_email']) && $data['sign_in_email'] !== $user->email) {
            EmployeeProfileLog::record($user, $user, 'worker', 'Account updated', [['field' => 'Sign-in email', 'old' => $user->email, 'new' => $data['sign_in_email']]], 'app');
            $user->update(['email' => $data['sign_in_email']]);
            $done[] = 'sign_in_email';
        }

        return $done;
    }

    /** @return list<string> */
    protected static function addCertificates(User $user, array $rows): array
    {
        foreach ($rows as $row) {
            $file = $row['file'];
            $cert = $user->certificates()->create([
                'name' => trim($row['name']), 'issued_on' => $row['issued_on'] ?? null, 'expires_on' => $row['expires_on'] ?? null, 'status' => 'pending',
                'file_path' => $file->store("employees/{$user->id}/certificates"), 'original_name' => Str::limit($file->getClientOriginalName(), 150, ''),
            ]);
            EmployeeProfileLog::record($user, $user, 'trades', 'Certificate added: '.$cert->name, [], 'app');
        }

        return $rows ? ['certificates'] : [];
    }

    /** Signs for the items with these ids. @return list<string> */
    public static function acknowledge(User $user, array $ids): array
    {
        $n = $ids ? $user->items()->out()->whereNull('acknowledged_at')->whereIn('id', $ids)->update(['acknowledged_at' => now(), 'acknowledged_via' => 'app']) : 0;
        $n && EmployeeProfileLog::record($user, $user, 'tools', 'Receipt of '.$n.' '.Str::plural('item', $n).' signed', [], 'app');

        return $n ? ['acknowledge_items'] : [];
    }
}
