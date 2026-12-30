<?php

namespace App\Support;

use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The editable sections of the employee profile page. Each field: [label, type, rules, extra].
 * type: text | email | number | date | textarea | select | tags | file. extra:
 *   options   => [value => label] of a select        open   => true: a value outside the options is fine too
 *   source    => 'sites' | 'users': options read live  sensitive => true: only ever shown masked
 *   office    => true: the app shows it, only the panel changes it
 *   hidden    => true: never sent to the app
 */
class EmployeeProfileSections
{
    public const FILE_TYPES = 'jpg,jpeg,png,webp,pdf,doc,docx';

    public const FILE_MAX_KB = 10240;

    /**
     * Sections the employee sees in the app but cannot change. Empty: every tab can be filled in from the app.
     * To lock one again (say the hourly rate and job details) add its key: 'office', 'approvals' or 'offer'.
     */
    public const APP_READONLY = [];

    /** Tabs of the profile page. "permission" is needed on top of users.profile. */
    public const TABS = [
        'overview' => ['label' => 'Overview', 'icon' => 'home', 'permission' => null],
        'worker' => ['label' => 'Worker Info', 'icon' => 'user', 'permission' => null],
        'bank' => ['label' => 'Bank Details', 'icon' => 'bank', 'permission' => 'users.payroll'],
        'trades' => ['label' => 'Trades & Safety', 'icon' => 'helmet', 'permission' => null],
        'availability' => ['label' => 'Availability', 'icon' => 'calendar', 'permission' => null],
        'office' => ['label' => 'Office Use', 'icon' => 'clipboard', 'permission' => 'users.hr'],
        'tools' => ['label' => 'Tools & PPE', 'icon' => 'tools', 'permission' => null],
        'history' => ['label' => 'History', 'icon' => 'history', 'permission' => null],
    ];

    /** Fields a tab also edits although they belong to a section of another tab. */
    protected const SHARED_FIELDS = ['office' => ['project_site_id']];

    public const DAYS = ['mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday', 'thu' => 'Thursday', 'fri' => 'Friday', 'sat' => 'Saturday', 'sun' => 'Sunday'];

    /** Table columns that are never profile details. */
    protected const SYSTEM_COLUMNS = ['id', 'user_id', 'bank_verified_at', 'bank_verified_by', 'created_at', 'updated_at'];

    /**
     * Every section of the profile, including a "More details" section that is built from any column that was
     * added to the employee_profiles table later and is not listed below, so new columns show up by themselves.
     *
     * @return array<string, array{label: string, tab: string, hint: ?string, fields: array<string, array>}>
     */
    public static function all(): array
    {
        $sections = self::configured();
        $extra = self::extraColumns($sections);
        if ($extra) {
            $sections['more'] = ['label' => 'More details', 'tab' => 'worker', 'hint' => null, 'fields' => $extra];
        }

        return $sections;
    }

    /** Columns of the table that no section lists yet, as field definitions of the same shape. */
    protected static function extraColumns(array $sections): array
    {
        $known = collect($sections)->flatMap(fn ($s) => array_keys($s['fields']))->all();
        $out = [];

        try {
            $columns = Schema::getColumns('employee_profiles');
        } catch (\Throwable) {
            return [];
        }

        foreach ($columns as $col) {
            $name = $col['name'];
            if (in_array($name, self::SYSTEM_COLUMNS, true) || in_array($name, $known, true)) {
                continue;
            }
            $db = strtolower((string) ($col['type_name'] ?? ''));
            $full = strtolower((string) ($col['type'] ?? ''));
            $label = Str::headline(preg_replace('/_(file|path)$/', '', $name));

            if (preg_match('/_(file|path|document)$/', $name)) {
                $out[$name] = [$label, 'file', ['nullable', 'file', 'max:'.self::FILE_MAX_KB, 'mimes:'.self::FILE_TYPES], ['span' => true, 'auto' => true]];
            } elseif ($db === 'boolean' || $full === 'tinyint(1)') {
                $out[$name] = [$label, 'select', ['nullable', 'in:0,1'], ['options' => ['' => 'Select…', '1' => 'Yes', '0' => 'No'], 'auto' => true]];
            } elseif (in_array($db, ['date', 'datetime', 'timestamp'], true)) {
                $out[$name] = [$label, 'date', ['nullable', 'date'], ['auto' => true]];
            } elseif (in_array($db, ['text', 'mediumtext', 'longtext', 'json'], true)) {
                $out[$name] = [$label, 'textarea', ['nullable', 'string', 'max:5000'], ['span' => true, 'auto' => true]];
            } elseif (preg_match('/int|decimal|numeric|float|double/', $db)) {
                $out[$name] = [$label, 'number', ['nullable', 'numeric'], ['auto' => true]];
            } else {
                $out[$name] = [$label, str_contains($name, 'email') ? 'email' : 'text', ['nullable', 'string', 'max:255'], ['auto' => true]];
            }
        }

        return $out;
    }

    /** @return array<string, array> the sections as written by hand (before any detected column) */
    protected static function configured(): array
    {
        $text = fn (int $max = 120) => ['nullable', 'string', 'max:'.$max];
        $must = fn (int $max = 120) => ['required', 'string', 'max:'.$max];
        $date = ['nullable', 'date'];
        $file = ['nullable', 'file', 'max:'.self::FILE_MAX_KB, 'mimes:'.self::FILE_TYPES];
        $list = fn (array $values) => ['' => 'Select…'] + array_combine($values, $values);
        $open = fn (array $values) => ['options' => $list($values), 'open' => true];
        $pick = fn (array $values) => ['nullable', 'in:'.implode(',', $values)];

        $payment = ['Direct deposit', 'Interac e-Transfer', 'Cheque', 'Cash'];
        $frequency = ['Weekly', 'Biweekly', 'Semi-monthly', 'Monthly'];
        $orientation = ['Not started', 'Scheduled', 'Completed'];
        $days = [];
        foreach (self::DAYS as $k => $label) {
            $days["availability_{$k}"] = [$label, 'select', ['nullable', 'in:available,off'], ['options' => ['' => 'Not set', 'available' => 'Available', 'off' => 'Off']]];
        }

        return [
            // ── Worker Info ──
            'personal' => [
                'label' => 'Personal & contact information', 'tab' => 'worker', 'hint' => null,
                'fields' => [
                    'first_name' => ['First name', 'text', $must(80)],
                    'last_name' => ['Last name', 'text', $must(80)],
                    'phone' => ['Phone', 'text', $must(40)],
                    'city' => ['City', 'text', $must(80)],
                    'province' => ['Province', 'select', $must(80), $open(['Alberta', 'British Columbia', 'Manitoba', 'New Brunswick', 'Newfoundland and Labrador', 'Northwest Territories', 'Nova Scotia', 'Nunavut', 'Ontario', 'Prince Edward Island', 'Quebec', 'Saskatchewan', 'Yukon'])],
                    'preferred_language' => ['Preferred language', 'select', $must(60), $open(['English', 'French', 'Urdu', 'Punjabi', 'Hindi', 'Spanish', 'Tagalog', 'Arabic', 'Other'])],
                    'transportation' => ['Transportation', 'select', $must(60), $open(['Own vehicle', 'Public transit', 'Carpool', 'Company vehicle', 'Needs a ride'])],
                    'designation' => ['Designation', 'text', $text()],
                    'dob' => ['Date of birth', 'date', $date],
                    'personal_email' => ['Personal email', 'email', ['nullable', 'email', 'max:190']],
                    'address' => ['Residential address', 'text', $text(255)],
                    'postal_code' => ['Postal code', 'text', $text(20)],
                ],
            ],
            'emergency' => [
                'label' => 'Emergency contact', 'tab' => 'worker', 'hint' => null,
                'fields' => [
                    'emergency_contact_name' => ['Name', 'text', $must()],
                    'emergency_contact_relationship' => ['Relationship', 'select', $must(60), $open(['Spouse', 'Father', 'Mother', 'Brother', 'Sister', 'Son', 'Daughter', 'Friend', 'Other'])],
                    'emergency_contact_phone' => ['Phone', 'text', $must(40)],
                ],
            ],

            // ── Bank Details ──
            'banking' => [
                'label' => 'Payroll & banking', 'tab' => 'bank', 'hint' => 'Sensitive details are masked. Changes require verification.',
                'fields' => [
                    'payment_method' => ['Payment method', 'select', $pick($payment), ['options' => $list($payment)]],
                    'account_holder' => ['Account holder', 'text', $text()],
                    'bank_name' => ['Bank name', 'text', $text()],
                    'institution_number' => ['Institution number', 'text', $text(40), ['sensitive' => true]],
                    'transit_number' => ['Transit number', 'text', $text(40), ['sensitive' => true]],
                    'account_number' => ['Account number', 'text', $text(60), ['sensitive' => true]],
                    'sin' => ['SIN', 'text', $text(40), ['sensitive' => true]],
                    'interac_email' => ['Interac email', 'email', ['nullable', 'email', 'max:190']],
                    'bank_address' => ['Bank address', 'text', $text(255)],
                    'void_cheque_file' => ['Void cheque', 'file', $file],
                ],
            ],

            // ── Trades & Safety ──
            'trade' => [
                'label' => 'Trade & experience', 'tab' => 'trades', 'hint' => null,
                'fields' => [
                    'primary_trade' => ['Primary trade', 'select', $text(80), $open(['Carpenter', 'Concrete finisher', 'Electrician', 'Equipment operator', 'General labourer', 'Ironworker', 'Landscaper', 'Mason', 'Painter', 'Plumber', 'Roofer', 'Welder', 'Other'])],
                    'trade_level' => ['Level', 'select', $text(60), $open(['Helper', 'Apprentice, Year 1', 'Apprentice, Year 2', 'Apprentice, Year 3', 'Apprentice, Year 4', 'Journeyperson', 'Foreman'])],
                    'skills' => ['Additional skills', 'tags', ['nullable', 'array', 'max:30'], ['hint' => 'Type a skill and press Enter.']],
                    'experience_years' => ['Experience (years)', 'number', ['nullable', 'integer', 'between:0,70']],
                ],
            ],
            'approvals' => [
                'label' => 'Site approvals', 'tab' => 'trades', 'hint' => null,
                'fields' => [
                    'project_site_id' => ['Project', 'select', ['nullable', 'integer'], ['source' => 'sites']],
                    'equipment_authorization' => ['Equipment authorization', 'select', $text(80), $open(['None', 'Scissor lift only', 'Boom lift', 'Forklift', 'Skid steer', 'Excavator', 'All equipment'])],
                    'site_orientation' => ['Site orientation', 'select', $pick($orientation), ['options' => $list($orientation)]],
                    'approved_by' => ['Approved by', 'select', ['nullable'], ['source' => 'users']],
                ],
            ],

            // ── Availability ──
            'availability' => [
                'label' => 'Availability', 'tab' => 'availability', 'hint' => null,
                'fields' => $days + [
                    'availability_date' => ['Available from', 'date', $date],
                    'willing_hours' => ['Preferred hours', 'text', $text(60)],
                    'unable_hours' => ['Hours not available', 'text', $text(60)],
                    'unable_days' => ['Days not available', 'text', $text()],
                ],
            ],

            // ── Office Use ──
            'office' => [
                'label' => 'Employment record', 'tab' => 'office', 'hint' => null,
                'fields' => [
                    'employment_type' => ['Employment type', 'select', ['nullable', 'in:Full Time,Part Time,Casual,Contract'], ['options' => ['' => 'Select…', 'Full Time' => 'Full-time', 'Part Time' => 'Part-time', 'Casual' => 'Casual', 'Contract' => 'Contract']]],
                    'start_date' => ['Start date', 'date', $date],
                    'job_position' => ['Job title', 'text', $text()],
                    'supervisor_id' => ['Supervisor', 'select', ['nullable', 'integer'], ['source' => 'users']],
                    'hiring_manager_name' => ['Hiring manager', 'text', $text()],
                    'employment_agreement_signed_on' => ['Agreement signed on', 'date', $date],
                    'employment_agreement_file' => ['Employment agreement', 'file', $file],
                    'wage' => ['Hourly rate', 'text', $text(60)],
                    'pay_frequency' => ['Pay frequency', 'select', $pick($frequency), ['options' => $list($frequency)]],
                    'office_notes' => ['Internal notes', 'textarea', ['nullable', 'string', 'max:3000'], ['hidden' => true]],
                ],
            ],
            'eligibility' => [
                'label' => 'Work eligibility & driver\'s licence', 'tab' => 'office', 'hint' => null,
                'fields' => [
                    'work_eligibility_number' => ['Work eligibility no.', 'text', $text(80)],
                    'work_eligibility_expiry' => ['Work eligibility expiry', 'date', $date],
                    'work_eligibility_status' => ['Work eligibility status', 'select', $pick(['Pending', 'Verified']), ['options' => $list(['Pending', 'Verified']), 'office' => true]],
                    'work_eligibility_file' => ['Work eligibility file', 'file', $file],
                    'drivers_license_class' => ['Driver\'s licence class', 'text', $text(40)],
                    'drivers_license_number' => ['Driver\'s licence no.', 'text', $text(80)],
                    'drivers_license_expiry' => ['Driver\'s licence expiry', 'date', $date],
                    'drivers_license_file' => ['Driver\'s licence file', 'file', $file],
                ],
            ],
            'licenses' => [
                'label' => 'Other licences & checks', 'tab' => 'office', 'hint' => null,
                'fields' => [
                    'security_license_number' => ['Security licence no.', 'text', $text(80)],
                    'security_license_expiry' => ['Security licence expiry', 'date', $date],
                    'security_license_file' => ['Security licence file', 'file', $file],
                    'first_aid_training' => ['First aid training', 'select', $pick(['Trained / Active', 'Expired', 'Not trained']), ['options' => $list(['Trained / Active', 'Expired', 'Not trained'])]],
                    'criminal_record_check' => ['Criminal record check', 'select', $pick(['Cleared / Verified', 'Pending', 'Not required']), ['options' => $list(['Cleared / Verified', 'Pending', 'Not required'])]],
                    'other_certificates' => ['Other certificates', 'textarea', ['nullable', 'string', 'max:3000'], ['span' => true]],
                    'other_documents_file' => ['Other verification file', 'file', $file],
                ],
            ],
            'offer' => [
                'label' => 'Offer letter', 'tab' => 'office', 'hint' => null,
                'fields' => [
                    'offer_job_title' => ['Offer job title', 'text', $text()],
                    'offer_joining_date' => ['Joining date', 'date', $date],
                    'offer_salary' => ['Salary', 'text', $text(60)],
                    'offer_description' => ['Letter text', 'textarea', ['nullable', 'string', 'max:20000'], ['span' => true]],
                ],
            ],
        ];
    }

    /** @return array<string, array> every field of the profile by key, each with its section and tab added */
    public static function fields(): array
    {
        $out = [];
        foreach (self::all() as $sKey => $section) {
            foreach ($section['fields'] as $key => $f) {
                $out[$key] = [$f[0], $f[1], $f[2], $f[3] ?? [], 'section' => $sKey, 'tab' => $section['tab']];
            }
        }

        return $out;
    }

    /** @return array<string, array> the fields the form of one tab saves */
    public static function tabFields(string $tab): array
    {
        $shared = self::SHARED_FIELDS[$tab] ?? [];

        return array_filter(self::fields(), fn ($f, $key) => $f['tab'] === $tab || in_array($key, $shared, true), ARRAY_FILTER_USE_BOTH);
    }

    /** @return array<string, array> the tabs this person may open */
    public static function tabsFor(User $viewer): array
    {
        return array_filter(self::TABS, fn ($t) => $t['permission'] === null || $viewer->hasPermission($t['permission']));
    }

    /**
     * Options of a select. A stored value that is not in the list is kept as an extra option, so nothing gets lost on save.
     *
     * @return array<int|string, string>
     */
    public static function options(array $field, mixed $current = null, ?User $viewer = null): array
    {
        $options = $field[3]['options'] ?? [];
        $source = $field[3]['source'] ?? null;

        if ($source === 'sites') {
            $q = Site::query()->where('status', 'active');
            $options = ['' => 'Select…'] + ($viewer ? $viewer->limit($q, 'sites') : $q)->orderBy('name')->pluck('name', 'id')->all();
        } elseif ($source === 'users') {
            $q = User::query()->where('status', 'active')->where('role', '!=', User::ROLE_MASTER);
            $options = ['' => 'Select…'] + ($viewer ? $viewer->limit($q, 'users') : $q)->orderBy('name')->pluck('name', 'id')->all();
        }
        if (filled($current) && ! isset($options[$current])) {
            $options[$current] = self::label($field, $current);
        }

        return $options;
    }

    /** A stored value the way people read it. */
    public static function label(array $field, mixed $value): string
    {
        if (blank($value)) {
            return '';
        }
        if (is_array($value)) {
            return implode(', ', $value);
        }

        $source = $field[3]['source'] ?? null;
        if ($source && ! ctype_digit((string) $value)) {
            return (string) $value; // a name typed in before the field became a list
        }

        return (string) match ($source) {
            'sites' => Site::find($value)?->name ?? '#'.$value,
            'users' => User::find($value)?->name ?? '#'.$value,
            default => $field[3]['options'][$value] ?? $value,
        };
    }

    /** @return list<string> columns that hold an uploaded file */
    public static function fileFields(): array
    {
        return array_keys(array_filter(self::fields(), fn ($f) => $f[1] === 'file'));
    }
}
