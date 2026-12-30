<?php

namespace App\Support;

use App\Models\EmployeeCertificate;
use App\Models\EmployeeItem;
use App\Models\EmployeeProfile;
use App\Models\EmployeeProfileLog;
use App\Models\User;
use Carbon\Carbon;

/**
 * The employee profile as a form for the mobile app: every section and field, each filled with what is
 * already stored (null when nothing is). Built from EmployeeProfileSections, so a column added to the
 * employee_profiles table later appears here (and on the Profile API settings page) by itself.
 */
class ProfileForm
{
    /** Field types the app should draw. */
    public const TYPES = ['text', 'email', 'number', 'date', 'textarea', 'select', 'tags', 'file'];

    /** @return array<string, array> the fields the app gets, by key (office-only notes are left out) */
    protected static function visible(): array
    {
        return array_filter(EmployeeProfileSections::fields(), fn ($f) => ! ($f[3]['hidden'] ?? false));
    }

    protected static function isEditable(array $f): bool
    {
        return ! in_array($f['section'], EmployeeProfileSections::APP_READONLY, true) && ! ($f[3]['office'] ?? false);
    }

    /** @return list<array<string, mixed>> */
    public static function fields(): array
    {
        $out = [];
        foreach (self::visible() as $key => $f) {
            $options = isset($f[3]['options'])
                ? collect($f[3]['options'])->reject(fn ($label, $v) => $v === '')->map(fn ($label, $v) => ['value' => (string) $v, 'label' => $label])->values()->all()
                : null;

            $out[] = [
                'section' => $f['section'],
                'key' => $key,
                'name' => self::inputName($f['tab'], $key),
                'label' => $f[0],
                'type' => $f[1],
                'required' => in_array('required', $f[2], true),
                'editable' => self::isEditable($f),
                'sensitive' => (bool) ($f[3]['sensitive'] ?? false),
                'options' => $options,
                'hint' => $f[3]['hint'] ?? null,
                'detected' => (bool) ($f[3]['auto'] ?? false),
            ];
        }

        return $out;
    }

    /** @return array<string, array> definitions of the fields the employee may change from the app */
    public static function editable(): array
    {
        $blocked = [...AppProfileFields::hidden(), ...AppProfileFields::locked()];
        $sections = AppProfileFields::hiddenSections();

        return array_filter(self::visible(), fn ($f, $key) => self::isEditable($f) && ! in_array($key, $blocked, true) && ! in_array($f['section'], $sections, true), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Every tab, section and field that can go to the app, whatever is switched on or off: the choices of Settings → Profile API.
     *
     * @return list<array<string, mixed>>
     */
    public static function catalog(): array
    {
        $tabs = self::full(new User, new EmployeeProfile)['tabs'];
        $tabs[] = ['key' => 'history', 'title' => 'History', 'sections' => [['key' => 'history', 'title' => 'History of changes', 'hint' => 'Only in GET /profile/show.', 'editable' => false, 'kind' => 'list', 'fields' => []]]];

        return $tabs;
    }

    /** Tabs of the panel that the app fills in, in this order. */
    public const TABS = ['worker', 'bank', 'trades', 'availability', 'office', 'tools'];

    /** What each tab is called in the API: its fields are sent as bankDetails[account_number]. */
    public const NAMES = ['worker' => 'workerInfo', 'bank' => 'bankDetails', 'trades' => 'tradesSafety', 'availability' => 'availability', 'office' => 'officeUse', 'tools' => 'toolsPpe'];

    public static function inputName(string $tab, string $key): string
    {
        return self::NAMES[$tab].'['.$key.']';
    }

    /** The sign-in details, shown as the last section of Worker Info. They live on the user, not on the profile. */
    protected static function accountSection(User $user): array
    {
        $field = fn (string $key, string $label, string $type, bool $editable, ?string $value, ?string $hint = null) => [
            'key' => $key, 'name' => self::inputName('worker', $key), 'label' => $label, 'type' => $type, 'required' => false, 'editable' => $editable, 'sensitive' => false,
            'options' => null, 'hint' => $hint, 'detected' => false, 'value' => $value, 'filled' => $value !== null,
        ];

        return ['key' => 'account', 'tab' => 'worker', 'title' => 'Account access', 'hint' => null, 'editable' => true, 'kind' => 'fields', 'fields' => [
            $field('employee_id', 'Employee ID', 'text', false, $user->employeeCode()),
            $field('role', 'Account role', 'text', false, $user->roleLabel()),
            $field('sign_in_email', 'Sign-in email', 'email', true, $user->email),
        ]];
    }

    public static function certificate(EmployeeCertificate $c): array
    {
        return [
            'id' => $c->id, 'name' => $c->name,
            'issued_on' => $c->issued_on?->toDateString(), 'expires_on' => $c->expires_on?->toDateString(),
            'status' => $c->status, 'status_label' => $c->statusLabel(), 'is_expired' => $c->isExpired(),
            'file_url' => $c->file_path ? route('api.profile.file', 'certificate-'.$c->id) : null,
        ];
    }

    public static function item(EmployeeItem $i): array
    {
        return [
            'id' => $i->id, 'name' => $i->name, 'asset_id' => $i->asset_id, 'status' => $i->returned_on ? 'returned' : 'issued',
            'issued_on' => $i->issued_on->toDateString(), 'condition' => $i->condition,
            'acknowledged_at' => $i->acknowledged_at?->toIso8601String(),
            'returned_on' => $i->returned_on?->toDateString(), 'return_condition' => $i->return_condition,
        ];
    }

    /** Sections that hold a list instead of single fields. "row_fields" are the inputs of a new row. */
    protected static function listSections(User $user): array
    {
        $input = fn (string $key, string $label, string $type, bool $required) => compact('key', 'label', 'type', 'required');

        return [
            ['key' => 'certificates', 'name' => self::inputName('trades', 'certificates'), 'tab' => 'trades', 'title' => 'Training & certificates', 'hint' => 'New certificates wait for review by the office.', 'editable' => true, 'kind' => 'list', 'fields' => [],
                'rows' => $user->certificates()->orderBy('name')->get()->map(fn ($c) => self::certificate($c))->all(),
                'row_fields' => [$input('name', 'Certificate', 'text', true), $input('issued_on', 'Issued', 'date', false), $input('expires_on', 'Expiry', 'date', false), $input('file', 'Document', 'file', true)]],
            ['key' => 'items', 'name' => self::inputName('tools', 'acknowledge_items'), 'tab' => 'tools', 'title' => 'Issued tools & protective equipment', 'hint' => 'Send the ids you received as acknowledge_items to sign for them.', 'editable' => true, 'kind' => 'list', 'fields' => [],
                'rows' => $user->items()->orderByRaw('returned_on is not null')->orderByDesc('issued_on')->orderByDesc('id')->get()->map(fn ($i) => self::item($i))->all(),
                'row_fields' => []],
        ];
    }

    /**
     * The form with the user's saved values, as far as Settings → Profile API lets the app see it.
     *
     * @param  list<string>  $without  tabs to leave out (the panel preview hides what its viewer may not open)
     */
    public static function build(User $user, EmployeeProfile $profile, array $without = []): array
    {
        $form = self::full($user, $profile, $without);
        $hidden = AppProfileFields::hidden();
        $locked = AppProfileFields::locked();
        $off = AppProfileFields::hiddenSections();
        $gone = $hidden;
        $filled = $total = 0;

        foreach ($form['tabs'] as &$tab) {
            foreach ($tab['sections'] as $i => &$s) {
                if (in_array($s['key'], $off, true) || ($s['kind'] === 'list' && in_array($s['key'], $hidden, true))) {
                    $gone = [...$gone, ...array_column($s['fields'], 'key')];
                    unset($tab['sections'][$i]);

                    continue;
                }
                if ($s['kind'] === 'list') {
                    $s['editable'] = $s['editable'] && ! in_array($s['key'], $locked, true);

                    continue;
                }
                $s['fields'] = array_values(array_filter($s['fields'], fn ($f) => ! in_array($f['key'], $hidden, true)));
                foreach ($s['fields'] as &$f) {
                    $f['editable'] = $f['editable'] && ! in_array($f['key'], $locked, true);
                    $filled += $f['filled'] ? 1 : 0;
                    $total++;
                }
                unset($f);
                $s['editable'] = in_array(true, array_column($s['fields'], 'editable'), true);
                if (! $s['fields']) {
                    unset($tab['sections'][$i]);
                }
            }
            unset($s);
            $tab['sections'] = array_values($tab['sections']);
        }
        unset($tab);
        $form['tabs'] = array_values(array_filter($form['tabs'], fn ($t) => $t['sections'] !== []));

        // The summary on top repeats some account fields: they follow the same switches.
        $form = array_diff_key($form, array_flip(array_intersect(['employee_id', 'sign_in_email', 'role'], $gone)));

        return ['completion' => $profile->completion($gone), 'filled_fields' => $filled, 'missing_fields' => $total - $filled] + $form;
    }

    /** Everything, before the switches of Settings → Profile API are applied. */
    protected static function full(User $user, EmployeeProfile $profile, array $without = []): array
    {
        $sections = [];
        $defs = EmployeeProfileSections::fields();

        foreach (EmployeeProfileSections::all() as $sKey => $section) {
            if (in_array($section['tab'], $without, true)) {
                continue;
            }
            $sections[$sKey] = [
                'key' => $sKey,
                'tab' => $section['tab'],
                'title' => $section['label'],
                'hint' => $section['hint'],
                'editable' => ! in_array($sKey, EmployeeProfileSections::APP_READONLY, true),
                'kind' => 'fields',
                'fields' => [],
            ];
            if ($sKey === 'banking') {
                $sections[$sKey]['verification'] = self::bankStatus($profile);
            }
        }

        foreach (self::fields() as $f) {
            if (! isset($sections[$f['section']])) {
                continue;
            }
            $key = $f['key'];
            $raw = $profile->valueFor($key, $user);
            if ($f['type'] === 'file') {
                $value = $raw ? ['url' => route('api.profile.file', $key), 'extension' => strtolower(pathinfo($raw, PATHINFO_EXTENSION))] : null;
            } elseif ($f['sensitive']) {
                $value = $profile->masked($key);
            } elseif ($f['type'] === 'tags') {
                $value = $raw ?: null;
            } elseif ($raw instanceof \DateTimeInterface) {
                $value = $raw->format('Y-m-d');
            } else {
                $value = filled($raw) ? (string) $raw : null;
            }

            // A project or supervisor is chosen from the live list; a stored value outside a list stays selectable.
            if (isset($defs[$key][3]['source'])) {
                $f['options'] = collect(EmployeeProfileSections::options($defs[$key], $value))->reject(fn ($label, $v) => $v === '')
                    ->map(fn ($label, $v) => ['value' => (string) $v, 'label' => $label])->values()->all();
            } elseif (is_array($f['options']) && is_string($value) && ! in_array($value, array_column($f['options'], 'value'), true)) {
                $f['options'][] = ['value' => $value, 'label' => $value];
            }

            $f['value'] = $value;
            $f['filled'] = $value !== null;

            $sections[$f['section']]['fields'][] = collect($f)->except(['section'])->all();
        }

        // The crew is picked on the Office tab of the panel but belongs to the crews module.
        if (isset($sections['office'])) {
            $crew = $user->crew()->first();
            $sections['office']['fields'][] = ['key' => 'crew', 'name' => self::inputName('office', 'crew'), 'label' => 'Crew', 'type' => 'text', 'required' => false, 'editable' => false, 'sensitive' => false,
                'options' => null, 'hint' => null, 'detected' => false, 'value' => $crew?->title, 'filled' => $crew !== null];
        }

        // Same order as the tabs of the panel: the sign-in details and the lists join the sections of their tab.
        $all = [...array_values($sections), self::accountSection($user), ...self::listSections($user)];
        $wanted = array_values(array_filter(self::TABS, fn ($t) => ! in_array($t, $without, true)));
        $all = collect($all)->whereIn('tab', $wanted)->sortBy(fn ($s) => array_search($s['tab'], $wanted, true))->values();

        return [
            'user_id' => $user->id,
            'employee_id' => $user->employeeCode(),
            'name' => $user->name,
            'sign_in_email' => $user->email,
            'role' => $user->roleLabel(),
            'status' => $user->status,
            // Everything the app has to draw: tab by tab, section by section, each field with its saved value.
            'tabs' => array_map(fn ($t) => ['key' => self::NAMES[$t], 'title' => EmployeeProfileSections::TABS[$t]['label'], 'sections' => $all->where('tab', $t)->map(fn ($s) => collect($s)->except('tab')->all())->values()->all()], $wanted),
        ];
    }

    /**
     * The profile for reading: the same tabs and sections, but only labels and readable values, plus the history.
     *
     * @return array<string, mixed>
     */
    public static function show(User $user, EmployeeProfile $profile): array
    {
        $form = self::build($user, $profile);

        foreach ($form['tabs'] as &$tab) {
            foreach ($tab['sections'] as &$s) {
                $fields = array_map(fn ($f) => ['key' => $f['key'], 'label' => $f['label'], 'value' => self::readable($f)], $s['fields']);
                $s = ['key' => $s['key'], 'title' => $s['title']]
                    + (isset($s['verification']) ? ['verification' => $s['verification']] : [])
                    + ($s['kind'] === 'list' ? ['rows' => $s['rows']] : ['fields' => $fields]);
            }
        }
        unset($tab, $s);
        if (! in_array('history', AppProfileFields::hidden(), true)) {
            $form['tabs'][] = ['key' => 'history', 'title' => 'History', 'sections' => [['key' => 'history', 'title' => 'History', 'rows' => self::history($user)]]];
        }

        return $form;
    }

    protected static function readable(array $f): mixed
    {
        $value = $f['value'];
        if ($f['type'] === 'date' && $value !== null) {
            return Carbon::parse($value)->format('M j, Y');
        }

        return is_array($f['options']) && $value !== null ? (collect($f['options'])->firstWhere('value', $value)['label'] ?? $value) : $value;
    }

    /** The newest changes, without anything about the internal notes or what is switched off for the app. */
    protected static function history(User $user): array
    {
        $off = AppProfileFields::hidden();
        $sections = AppProfileFields::hiddenSections();
        $isOff = fn ($f, $key) => ($f[3]['hidden'] ?? false) || in_array($key, $off, true) || in_array($f['section'], $sections, true);

        // The log keeps labels, so compare those; the tab keeps equal labels of different tabs apart.
        $fields = collect(EmployeeProfileSections::fields());
        $labels = $fields->filter($isOff)->map(fn ($f) => $f['tab'].'|'.$f[0])->values()
            ->merge(collect(['crew' => 'office|Crew', 'sign_in_email' => 'worker|Sign-in email', 'role' => 'worker|Account role'])->only($off)->values())->all();
        // A tab without any field left is not mentioned at all.
        $tabs = $fields->reject($isOff)->pluck('tab')->unique()->values()->all();
        in_array('items', $off, true) || $tabs[] = 'tools';

        return EmployeeProfileLog::with('actor')->where('user_id', $user->id)->whereIn('tab', $tabs)
            ->when(in_array('certificates', $off, true), fn ($q) => $q->where('action', 'not like', 'Certificate%'))
            ->orderByDesc('id')->limit(30)->get()
            ->map(function ($log) use ($labels) {
                $changes = collect($log->changes)->reject(fn ($c) => in_array($log->tab.'|'.$c['field'], $labels, true))->values()->all();

                return $log->changes && ! $changes ? null : ['action' => $log->action, 'by' => $log->actor?->name, 'at' => $log->created_at->toIso8601String(), 'changes' => $changes];
            })->filter()->values()->all();
    }

    /** verified | pending | null when there are no bank details yet */
    public static function bankStatus(EmployeeProfile $profile): ?string
    {
        if ($profile->bank_verified_at) {
            return 'verified';
        }

        return filled($profile->account_number) || filled($profile->interac_email) || filled($profile->bank_name) ? 'pending' : null;
    }
}
