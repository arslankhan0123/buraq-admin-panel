<?php

namespace App\Support;

use App\Models\EmployeeProfile;
use App\Models\User;

/**
 * The employee profile as a form for the mobile app: every section and field, each filled with what is
 * already stored (null when nothing is). Built from EmployeeProfileSections, so a column added to the
 * employee_profiles table later appears here (and on the Profile API settings page) by itself.
 */
class ProfileForm
{
    /** Field types the app should draw. */
    public const TYPES = ['text', 'email', 'number', 'date', 'textarea', 'select', 'file'];

    /** @return list<array<string, mixed>> */
    public static function fields(): array
    {
        $out = [];
        foreach (EmployeeProfileSections::all() as $sKey => $section) {
            foreach ($section['fields'] as $key => $f) {
                $extra = $f[3] ?? [];
                $options = isset($extra['options'])
                    ? collect($extra['options'])->reject(fn ($label, $v) => $v === '')->map(fn ($label, $v) => ['value' => (string) $v, 'label' => $label])->values()->all()
                    : null;

                $out[] = [
                    'section' => $sKey,
                    'key' => $key,
                    'label' => $f[0],
                    'type' => $f[1],
                    'required' => in_array('required', $f[2], true),
                    'editable' => ! in_array($sKey, EmployeeProfileSections::APP_READONLY, true),
                    'options' => $options,
                    'hint' => $extra['hint'] ?? null,
                    'rules' => array_values(array_filter($f[2], 'is_string')),
                    'detected' => (bool) ($extra['auto'] ?? false),
                ];
            }
        }

        return $out;
    }

    /** Field keys the employee may change from the app. */
    public static function editableKeys(): array
    {
        return array_column(array_filter(self::fields(), fn ($f) => $f['editable']), 'key');
    }

    /** The full form with the user's saved values. */
    public static function build(User $user, EmployeeProfile $profile): array
    {
        $sections = [];
        $filled = $total = 0;

        foreach (EmployeeProfileSections::all() as $sKey => $section) {
            $sections[$sKey] = [
                'key' => $sKey,
                'title' => $section['label'],
                'hint' => $section['hint'],
                'editable' => ! in_array($sKey, EmployeeProfileSections::APP_READONLY, true),
                'fields' => [],
            ];
        }

        foreach (self::fields() as $f) {
            $raw = $profile->{$f['key']};
            if ($f['type'] === 'file') {
                $value = $raw ? ['url' => route('api.profile.file', $f['key']), 'extension' => strtolower(pathinfo($raw, PATHINFO_EXTENSION))] : null;
            } elseif ($raw instanceof \DateTimeInterface) {
                $value = $raw->format('Y-m-d');
            } else {
                $value = filled($raw) ? (string) $raw : null;
            }

            $f['value'] = $value;
            $f['filled'] = $value !== null;
            $filled += $f['filled'] ? 1 : 0;
            $total++;

            $sections[$f['section']]['fields'][] = collect($f)->except(['section', 'rules'])->all();
        }

        return [
            'user_id' => $user->id,
            'completion' => $profile->completion(),
            'filled_fields' => $filled,
            'missing_fields' => $total - $filled,
            'sections' => array_values($sections),
        ];
    }
}
