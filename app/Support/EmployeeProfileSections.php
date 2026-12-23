<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The editable sections of the employee profile page. Each field: [label, type, rules, extra].
 * type: text | email | date | textarea | select | file ; extra: 'options' => [...], 'span' => true.
 */
class EmployeeProfileSections
{
    public const FILE_TYPES = 'jpg,jpeg,png,webp,pdf,doc,docx';

    public const FILE_MAX_KB = 10240;

    /** Sections the employee sees in the app but cannot change (HR fills these in). */
    public const APP_READONLY = ['office', 'offer'];

    /** Table columns that are never profile details. */
    protected const SYSTEM_COLUMNS = ['id', 'user_id', 'created_at', 'updated_at'];

    /**
     * Every section of the profile, including a "More details" section that is built from any column that was
     * added to the employee_profiles table later and is not listed below, so new columns show up by themselves.
     *
     * @return array<string, array{label: string, icon: string, tone: string, hint: ?string, fields: array<string, array>}>
     */
    public static function all(): array
    {
        $sections = self::configured();
        $extra = self::extraColumns($sections);
        if ($extra) {
            $sections['more'] = ['label' => 'More details', 'icon' => 'plus', 'tone' => 'slate', 'hint' => null, 'fields' => $extra];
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
        $date = ['nullable', 'date'];
        $file = ['nullable', 'file', 'max:'.self::FILE_MAX_KB, 'mimes:'.self::FILE_TYPES];

        return [
            'personal' => [
                'label' => 'Personal & contact details', 'icon' => 'users', 'tone' => 'blue', 'hint' => null,
                'fields' => [
                    'first_name' => ['First name', 'text', $text(80)],
                    'last_name' => ['Last name', 'text', $text(80)],
                    'designation' => ['Designation', 'text', $text()],
                    'dob' => ['Date of birth', 'date', $date],
                    'sin' => ['SIN', 'text', $text(40), ['hint' => 'Stored encrypted.']],
                    'phone' => ['Phone number', 'text', $text(40)],
                    'personal_email' => ['Personal email', 'email', ['nullable', 'email', 'max:190']],
                    'address' => ['Residential address', 'text', $text(255), ['span' => true]],
                    'city' => ['City', 'text', $text(80)],
                    'province' => ['Province / state', 'text', $text(80)],
                    'postal_code' => ['Postal code', 'text', $text(20)],
                ],
            ],
            'emergency' => [
                'label' => 'Emergency contact', 'icon' => 'alert', 'tone' => 'amber', 'hint' => null,
                'fields' => [
                    'emergency_contact_name' => ['Contact name', 'text', $text()],
                    'emergency_contact_phone' => ['Contact phone', 'text', $text(40)],
                ],
            ],
            'office' => [
                'label' => 'Office details', 'icon' => 'company', 'tone' => 'slate', 'hint' => null,
                'fields' => [
                    'employment_type' => ['Employment type', 'select', ['nullable', 'in:Full Time,Part Time,Casual,Contract'], ['options' => ['' => 'Select…', 'Full Time' => 'Full Time', 'Part Time' => 'Part Time', 'Casual' => 'Casual', 'Contract' => 'Contract']]],
                    'start_date' => ['Start date', 'date', $date],
                    'job_position' => ['Job position', 'text', $text()],
                    'wage' => ['Wage', 'text', $text(60), ['hint' => 'For example $18/hr']],
                    'hiring_manager_name' => ['Hiring manager', 'text', $text()],
                    'office_notes' => ['Other notes', 'textarea', ['nullable', 'string', 'max:3000'], ['span' => true]],
                ],
            ],
            'availability' => [
                'label' => 'Availability', 'icon' => 'clock', 'tone' => 'sky', 'hint' => null,
                'fields' => [
                    'availability_date' => ['Availability date', 'date', $date],
                    'willing_hours' => ['Willing hours', 'text', $text(60)],
                    'unable_hours' => ['Unable hours', 'text', $text(60)],
                    'unable_days' => ['Unable days', 'text', $text()],
                ],
            ],
            'banking' => [
                'label' => 'Banking information', 'icon' => 'bank', 'tone' => 'sky', 'hint' => 'The account number is stored encrypted.',
                'fields' => [
                    'bank_name' => ['Bank name', 'text', $text()],
                    'account_number' => ['Account number', 'text', $text(60)],
                    'institution_number' => ['Institution number', 'text', $text(40)],
                    'transit_number' => ['Transit number', 'text', $text(40)],
                    'interac_email' => ['Interac email', 'email', ['nullable', 'email', 'max:190']],
                    'bank_address' => ['Bank address', 'text', $text(255)],
                    'void_cheque_file' => ['Void cheque', 'file', $file, ['span' => true]],
                ],
            ],
            'licenses' => [
                'label' => 'Licenses & certifications', 'icon' => 'shield', 'tone' => 'green', 'hint' => 'Attach a photo or PDF of each document (up to 10 MB).',
                'fields' => [
                    'security_license_number' => ['Security license #', 'text', $text(80)],
                    'security_license_expiry' => ['Security license expiry', 'date', $date],
                    'security_license_file' => ['Security license file', 'file', $file, ['span' => true]],
                    'drivers_license_number' => ['Driver\'s license #', 'text', $text(80)],
                    'drivers_license_expiry' => ['Driver\'s license expiry', 'date', $date],
                    'drivers_license_file' => ['Driver\'s license file', 'file', $file, ['span' => true]],
                    'work_eligibility_number' => ['Work eligibility', 'text', $text(80)],
                    'work_eligibility_expiry' => ['Work eligibility expiry', 'date', $date],
                    'work_eligibility_file' => ['Work eligibility file', 'file', $file, ['span' => true]],
                    'first_aid_training' => ['First aid training', 'select', ['nullable', 'in:Trained / Active,Expired,Not trained'], ['options' => ['' => 'Select…', 'Trained / Active' => 'Trained / Active', 'Expired' => 'Expired', 'Not trained' => 'Not trained']]],
                    'criminal_record_check' => ['Criminal record check', 'select', ['nullable', 'in:Cleared / Verified,Pending,Not required'], ['options' => ['' => 'Select…', 'Cleared / Verified' => 'Cleared / Verified', 'Pending' => 'Pending', 'Not required' => 'Not required']]],
                    'other_certificates' => ['Other certificates', 'textarea', ['nullable', 'string', 'max:3000'], ['span' => true]],
                    'other_documents_file' => ['Other verification file', 'file', $file, ['span' => true]],
                ],
            ],
            'offer' => [
                'label' => 'Offer letter', 'icon' => 'mail', 'tone' => 'slate', 'hint' => null,
                'fields' => [
                    'offer_job_title' => ['Job title', 'text', $text()],
                    'offer_joining_date' => ['Joining date', 'date', $date],
                    'offer_salary' => ['Salary', 'text', $text(60)],
                    'offer_description' => ['Letter text', 'textarea', ['nullable', 'string', 'max:20000'], ['span' => true, 'rows' => 7]],
                ],
            ],
        ];
    }

    public static function section(string $key): array
    {
        $all = self::all();
        abort_unless(isset($all[$key]), 404);

        return $all[$key];
    }

    /** @return list<string> columns that hold an uploaded file */
    public static function fileFields(): array
    {
        $out = [];
        foreach (self::all() as $s) {
            foreach ($s['fields'] as $k => $f) {
                if ($f[1] === 'file') {
                    $out[] = $k;
                }
            }
        }

        return $out;
    }
}
