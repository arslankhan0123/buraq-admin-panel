<?php

namespace App\Support;

use App\Models\EmployeeProfile;
use App\Models\EmployeeProfileLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Saves profile fields for the panel and the app alike: validation input, files, history, and the follow-ups of a change. */
class ProfileWriter
{
    /** Rejected-by-design characters: a masked value sent back unchanged must never overwrite the real one. */
    protected const MASK = '•';

    /** Skills may arrive as a list or as one comma separated text; turns both into a clean list before validation. */
    public static function prepare(Request $request, array $fields): void
    {
        foreach ($fields as $key => $f) {
            if ($f[1] !== 'tags' || ! $request->exists($key)) {
                continue;
            }
            $raw = $request->input($key);
            $list = is_array($raw) ? $raw : explode(',', (string) $raw);
            $request->merge([$key => collect($list)->filter(fn ($v) => is_scalar($v))->map(fn ($v) => trim((string) $v))->filter()->unique(fn ($v) => mb_strtolower($v))->values()->all()]);
        }
    }

    /** @param  array<string, array>  $fields  from EmployeeProfileSections::fields() */
    public static function rules(array $fields, bool $partial): array
    {
        $rules = [];
        foreach ($fields as $key => $f) {
            $r = $partial ? ['sometimes', ...array_map(fn ($x) => $x === 'required' ? 'filled' : $x, $f[2])] : $f[2];
            $rules[$key] = $r;
            if ($f[1] === 'file') {
                $rules["remove_{$key}"] = ['nullable', 'boolean'];
            } elseif ($f[1] === 'tags') {
                $rules["{$key}.*"] = ['string', 'max:60'];
            }
        }

        return $rules;
    }

    /**
     * The values a request wants to store. Fields that were not sent are left out, so they stay as they are.
     *
     * @return array<string, mixed>
     */
    public static function values(Request $request, array $fields, User $person, EmployeeProfile $profile, bool $keepBlankSensitive): array
    {
        $values = [];
        foreach ($fields as $key => $f) {
            if ($f[1] === 'file') {
                if ($request->hasFile($key)) {
                    $values[$key] = $request->file($key)->store("employees/{$person->id}");
                } elseif ($request->boolean("remove_{$key}") && $profile->{$key}) {
                    $values[$key] = null;
                }

                continue;
            }
            if (! $request->exists($key)) {
                continue;
            }
            $raw = $request->input($key);
            if ($f[1] === 'tags') {
                $values[$key] = $raw ?: null;

                continue;
            }
            $value = filled($raw) ? trim((string) $raw) : null;
            if (($f[3]['sensitive'] ?? false) && (($value === null && $keepBlankSensitive) || str_contains((string) $value, self::MASK))) {
                continue;
            }
            $values[$key] = $value !== null && $f[1] === 'date' ? Carbon::parse($value)->toDateString() : $value;
        }

        return $values;
    }

    protected static function plain(mixed $v): string
    {
        return $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : (is_array($v) ? implode(', ', $v) : (string) $v);
    }

    /**
     * Stores the values that really changed and writes them to the history.
     *
     * @return list<string> keys of the fields that changed
     */
    public static function save(User $person, EmployeeProfile $profile, array $values, ?User $actor, string $source): array
    {
        $fields = EmployeeProfileSections::fields();
        $changed = $log = $oldFiles = [];

        foreach ($values as $key => $new) {
            $f = $fields[$key];
            $old = $profile->{$key};
            if (self::plain($old) === self::plain($new)) {
                continue;
            }
            $changed[$key] = $new;
            if ($f[1] === 'file') {
                $old && $oldFiles[] = $old;
                $entry = ['old' => null, 'new' => $new ? ($old ? 'File replaced' : 'File uploaded') : 'File removed'];
            } elseif ($f[3]['sensitive'] ?? false) {
                $entry = ['old' => null, 'new' => $new === null ? 'Removed' : 'Changed (hidden)'];
            } elseif ($f[1] === 'textarea') {
                $entry = ['old' => null, 'new' => $new === null ? 'Cleared' : 'Text changed'];
            } else {
                $entry = ['old' => EmployeeProfileSections::label($f, self::plain($old)), 'new' => EmployeeProfileSections::label($f, self::plain($new))];
            }
            $log[$f['tab']][] = ['field' => $f[0]] + $entry;
        }
        if (! $changed) {
            return [];
        }
        $keys = array_keys($changed);

        DB::transaction(function () use ($person, $profile, $changed, $fields, $log, $actor, $source) {
            // New bank details have to be checked again before they count as verified.
            if (collect($changed)->keys()->contains(fn ($k) => $fields[$k]['section'] === 'banking')) {
                $changed += ['bank_verified_at' => null, 'bank_verified_by' => null];
            }
            // The same goes for work papers the employee replaces in the app.
            if ($source === 'app' && $profile->work_eligibility_status === 'Verified' && array_intersect_key($changed, array_flip(['work_eligibility_number', 'work_eligibility_expiry', 'work_eligibility_file']))) {
                $changed['work_eligibility_status'] = 'Pending';
            }
            // forceFill: columns added later are not in the model's cached column list yet
            $profile->forceFill($changed)->save();

            // The name and phone of the account follow the profile.
            $account = [];
            if (array_key_exists('first_name', $changed) || array_key_exists('last_name', $changed)) {
                $account['name'] = trim($profile->valueFor('first_name', $person).' '.$profile->valueFor('last_name', $person));
            }
            if (array_key_exists('phone', $changed)) {
                $account['phone'] = $changed['phone'];
            }
            array_filter($account) && $person->update(array_filter($account));

            foreach ($log as $tab => $changes) {
                EmployeeProfileLog::record($person, $actor, $tab, (EmployeeProfileSections::TABS[$tab]['label'] ?? 'Profile').' updated', $changes, $source);
            }
        });
        $oldFiles && Storage::delete($oldFiles);

        return $keys;
    }
}
