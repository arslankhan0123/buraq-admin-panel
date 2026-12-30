<?php

namespace App\Support;

/** The content of the public page /api/documentation. Edit here when an endpoint changes. */
class ApiDocs
{
    protected static function ok(string $message, array $data): array
    {
        return ['status' => 'Success', 'message' => $message, 'data' => $data ?: new \stdClass];
    }

    protected static function p(string $name, string $in, string $type, bool $required, string $description): array
    {
        return compact('name', 'in', 'type', 'required', 'description');
    }

    protected static function item(): array
    {
        return ['id' => 12, 'name' => 'Hard hat', 'asset_id' => 'PPE-021', 'status' => 'issued', 'issued_on' => '2026-09-14', 'condition' => 'New', 'acknowledged_at' => null, 'returned_on' => null, 'return_condition' => null];
    }

    protected static function user(): array
    {
        return ['id' => 3, 'name' => 'Sara Khan', 'email' => 'sara@example.com', 'phone' => '+92 300 1234567', 'role' => 'staff',
            'role_label' => 'Staff', 'status' => 'active', 'last_login_at' => '2026-12-20T07:02:11+05:00', 'created_at' => '2026-12-01T10:00:00+05:00'];
    }

    protected static function site(): array
    {
        return ['id' => 5, 'company_id' => 1, 'company' => ['id' => 1, 'name' => 'Acme Steel'], 'name' => 'Plant 1', 'code' => 'P1', 'address' => 'Kot Lakhpat',
            'city' => 'Lahore', 'latitude' => 31.5204, 'longitude' => 74.3587, 'contact_person' => 'Ali', 'contact_phone' => '+92 300 0000000', 'status' => 'active', 'created_at' => '2026-12-01T10:00:00+05:00'];
    }

    protected static function company(): array
    {
        return ['id' => 1, 'name' => 'Acme Steel', 'email' => 'info@acme.com', 'phone' => null, 'registration_no' => 'NTN-123', 'address' => null,
            'city' => 'Lahore', 'country' => 'Pakistan', 'status' => 'active', 'sites_count' => 1, 'created_at' => '2026-12-01T10:00:00+05:00'];
    }

    protected static function location(): array
    {
        return ['id' => 42, 'latitude' => 31.5204, 'longitude' => 74.3587, 'accuracy' => 8.5, 'speed' => 0, 'heading' => null, 'battery' => 80, 'crew_id' => 1, 'shift_id' => 9, 'site_id' => 3, 'status' => 'on_shift', 'recorded_at' => '2026-12-20T07:02:11+05:00'];
    }

    protected static function attendance(): array
    {
        return ['status' => 'not_clocked_in', 'next_action' => 'clock_in', 'message' => 'Clock in', 'can_clock_in' => true, 'can_clock_out' => false,
            'clock_in_opens_at' => '2026-12-24T19:45:00+05:00', 'clock_in_at' => null, 'clock_out_at' => null, 'worked_minutes' => null, 'radius_meters' => 100];
    }

    protected static function shift(string $status = 'active'): array
    {
        return ['id' => 12, 'name' => 'Regular Shift (Thursday Route A)', 'type' => 'runsheet', 'date' => '2026-12-24', 'end_date' => '2026-12-25',
            'start_time' => '20:00', 'end_time' => '06:00', 'start_at' => '2026-12-24T20:00:00+05:00', 'end_at' => '2026-12-25T06:00:00+05:00',
            'is_overnight' => true, 'duration_minutes' => 600, 'status' => $status,
            'attendance' => self::attendance(), 'minutes_left' => $status === 'active' ? 240 : null, 'starts_in_minutes' => $status === 'upcoming' ? 180 : null,
            'runsheet' => ['id' => 3, 'name' => 'Route A', 'notes' => null, 'tours' => [
                ['tour_name' => 'Thursday round', 'start_time' => '20:00', 'end_time' => '23:00', 'site' => ['id' => 5, 'name' => 'Plant 1', 'address' => 'Kot Lakhpat', 'latitude' => 24.8607343, 'longitude' => 67.0011364]],
            ]]];
    }

    protected static function pagination(int $total = 1): array
    {
        return ['current_page' => 1, 'last_page' => 1, 'per_page' => 20, 'total' => $total];
    }

    protected static function formFields(): array
    {
        return [
            ['key' => 'city', 'label' => 'City', 'type' => 'select', 'required' => false, 'placeholder' => null, 'help' => null,
                'options' => [['value' => 'Lahore', 'label' => 'Lahore'], ['value' => 'Karachi', 'label' => 'Karachi']]],
            ['key' => 'site', 'label' => 'Site', 'type' => 'select', 'required' => false, 'placeholder' => null, 'help' => null,
                'options' => [['value' => '2', 'label' => 'Echo Jarvis'], ['value' => '1', 'label' => 'Yuri Keith']]],
            ['key' => 'image', 'label' => 'Image', 'type' => 'file', 'required' => true, 'multiple' => false, 'placeholder' => null, 'help' => null, 'options' => null],
            ['key' => 'photos', 'label' => 'Photos', 'type' => 'file', 'required' => false, 'multiple' => true, 'placeholder' => null, 'help' => null, 'options' => null],
            ['key' => 'patrol_entries', 'label' => 'Patrol entries', 'type' => 'group', 'required' => true, 'multiple' => true, 'placeholder' => null, 'help' => null, 'options' => null, 'columns' => [
                ['key' => 'time_range', 'label' => 'Time range', 'type' => 'text', 'required' => true, 'options' => null],
                ['key' => 'summary', 'label' => 'Summary', 'type' => 'textarea', 'required' => false, 'options' => null],
            ]],
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function groups(): array
    {
        $auth401 = [401, 'unauthenticated', 'Token missing, wrong or expired'];
        $inactive = [403, 'user_inactive', 'The account is inactive'];
        $notFound = [404, 'not_found', 'No record with this id'];

        return [
            [
                'name' => 'Authentication',
                'intro' => 'Sign in once, keep the token, and send it on every other request.',
                'endpoints' => [
                    [
                        'title' => 'Login', 'method' => 'POST', 'path' => 'login', 'auth' => false,
                        'description' => 'Checks the email and password of any active user and returns a Bearer token (valid 90 days). Five wrong attempts in a row lock that email for a minute.',
                        'params' => [
                            self::p('email', 'body', 'string', true, 'Login email.'),
                            self::p('password', 'body', 'string', true, 'Password.'),
                            self::p('device_name', 'body', 'string', false, 'Shown in the token list, for example "Pixel 8".'),
                        ],
                        'body' => ['email' => 'sara@example.com', 'password' => 'secret-password', 'device_name' => 'Pixel 8'],
                        'response' => self::ok('Signed in.', ['token' => '12|Xk3...', 'token_type' => 'Bearer', 'expires_at' => '2027-03-20T07:02:11+05:00', 'user' => self::user()]),
                        'errors' => [[401, 'invalid_credentials', 'Wrong email or password'], $inactive, [422, 'validation_failed', 'Email or password missing'], [429, 'too_many_attempts', 'Too many wrong attempts']],
                    ],
                    [
                        'title' => 'Logout', 'method' => 'POST', 'path' => 'logout', 'auth' => true,
                        'description' => 'Revokes the token used for this request. Send all_devices=true to revoke every token of the user.',
                        'params' => [self::p('all_devices', 'body', 'boolean', false, 'Sign out of every device.')],
                        'body' => ['all_devices' => false],
                        'response' => self::ok('Signed out.', []),
                        'errors' => [$auth401],
                    ],
                ],
            ],
            [
                'name' => 'Profile',
                'intro' => 'The signed-in user.',
                'endpoints' => [
                    [
                        'title' => 'Show profile', 'method' => 'GET', 'path' => 'profile/show', 'auth' => true,
                        'description' => 'For the profile screen, without editing. The same tabs and sections as the admin panel, but only labels and readable values (null when empty). Certificates, tools and history come as rows.',
                        'params' => [],
                        'response' => self::ok('Profile fetched.', ['profile' => [
                            'user_id' => 42, 'employee_id' => 'EMP-0042', 'name' => 'Muhammad Ali', 'sign_in_email' => 'worker@example.com', 'role' => 'Worker', 'status' => 'active', 'completion' => 61, 'filled_fields' => 30, 'missing_fields' => 35,
                            'tabs' => [
                                ['key' => 'workerInfo', 'title' => 'Worker Info', 'sections' => [['key' => 'personal', 'title' => 'Personal & contact information', 'fields' => [['key' => 'first_name', 'label' => 'First name', 'value' => 'Muhammad'], ['key' => 'dob', 'label' => 'Date of birth', 'value' => 'Apr 12, 1998']]]]],
                                ['key' => 'bankDetails', 'title' => 'Bank Details', 'sections' => [['key' => 'banking', 'title' => 'Payroll & banking', 'verification' => 'verified', 'fields' => [['key' => 'account_number', 'label' => 'Account number', 'value' => '•••• 4821']]]]],
                                ['key' => 'toolsPpe', 'title' => 'Tools & PPE', 'sections' => [['key' => 'items', 'title' => 'Issued tools & protective equipment', 'rows' => [self::item()]]]],
                                ['key' => 'history', 'title' => 'History', 'sections' => [['key' => 'history', 'title' => 'History', 'rows' => [['action' => 'Worker Info updated', 'by' => 'Muhammad Ali', 'at' => '2026-12-31T09:15:00-07:00', 'changes' => [['field' => 'City', 'old' => 'Edmonton', 'new' => 'Calgary']]]]]]],
                            ],
                        ]]),
                        'errors' => [$auth401, $inactive],
                    ],
                    [
                        'title' => 'Get profile form', 'method' => 'GET', 'path' => 'profile/form', 'auth' => true,
                        'description' => 'The full employee profile as one dynamic form, in the same tabs and sections as the admin panel. Everything is nested: tabs (workerInfo, bankDetails, tradesSafety, availability, officeUse, toolsPpe) > sections > fields. name is the input name to send the field back with. A section of kind fields has fields to draw; a section of kind list (certificates, items) has rows, and row_fields for adding one. Every field carries the saved value, or null when nothing is stored. Fields with editable false are read only (employee ID, role, crew and the work eligibility check). Fields with sensitive true come masked. The banking section also has verification: verified, pending or null. New database columns appear automatically in a "more" section.',
                        'params' => [],
                        'response' => self::ok('Profile form fetched.', ['form' => [
                            'user_id' => 42, 'employee_id' => 'EMP-0042', 'name' => 'Muhammad Ali', 'sign_in_email' => 'worker@example.com', 'role' => 'Worker', 'status' => 'active',
                            'completion' => 61, 'filled_fields' => 30, 'missing_fields' => 35,
                            'tabs' => [
                                ['key' => 'workerInfo', 'title' => 'Worker Info', 'sections' => [['key' => 'personal', 'kind' => 'fields', 'title' => 'Personal & contact information', 'hint' => null, 'editable' => true, 'fields' => [
                                    ['key' => 'first_name', 'name' => 'workerInfo[first_name]', 'label' => 'First name', 'type' => 'text', 'required' => true, 'editable' => true, 'sensitive' => false, 'options' => null, 'hint' => null, 'detected' => false, 'value' => 'Muhammad', 'filled' => true],
                                    ['key' => 'transportation', 'name' => 'workerInfo[transportation]', 'label' => 'Transportation', 'type' => 'select', 'required' => true, 'editable' => true, 'sensitive' => false, 'options' => [['value' => 'Own vehicle', 'label' => 'Own vehicle'], ['value' => 'Public transit', 'label' => 'Public transit']], 'hint' => null, 'detected' => false, 'value' => 'Own vehicle', 'filled' => true],
                                ]]]],
                                ['key' => 'bankDetails', 'title' => 'Bank Details', 'sections' => [['key' => 'banking', 'kind' => 'fields', 'title' => 'Payroll & banking', 'hint' => 'Sensitive details are masked. Changes require verification.', 'editable' => true, 'verification' => 'verified', 'fields' => [
                                    ['key' => 'account_number', 'name' => 'bankDetails[account_number]', 'label' => 'Account number', 'type' => 'text', 'required' => false, 'editable' => true, 'sensitive' => true, 'options' => null, 'hint' => null, 'detected' => false, 'value' => '•••• 4821', 'filled' => true],
                                ]]]],
                                ['key' => 'tradesSafety', 'title' => 'Trades & Safety', 'sections' => [['key' => 'trade', 'kind' => 'fields', 'title' => 'Trade & experience', 'hint' => null, 'editable' => true, 'fields' => [
                                    ['key' => 'skills', 'name' => 'tradesSafety[skills]', 'label' => 'Additional skills', 'type' => 'tags', 'required' => false, 'editable' => true, 'sensitive' => false, 'options' => null, 'hint' => 'Type a skill and press Enter.', 'detected' => false, 'value' => ['Framing', 'Formwork'], 'filled' => true],
                                ]]]],
                            ],
                        ]]),
                        'errors' => [$auth401, $inactive],
                    ],
                    [
                        'title' => 'Update profile', 'method' => 'POST', 'path' => 'profile/update', 'auth' => true,
                        'description' => 'Saves the form of all tabs in one request. Group the values by tab: workerInfo, bankDetails, tradesSafety, availability, officeUse, toolsPpe. In form-data that is bankDetails[account_number]; every field of the form has this as its name. Anything missing, null or empty keeps its stored value. If one value is wrong nothing is saved, and the error has the same path, e.g. bankDetails.account_number. Use multipart/form-data when there are files. Changed bank details wait for verification by the office.',
                        'params' => [
                            self::p('workerInfo[...]', 'body', 'object', false, 'first_name, last_name, phone, city, province, emergency_contact_name, sign_in_email, ...'),
                            self::p('bankDetails[...]', 'body', 'object', false, 'payment_method, bank_name, account_number, sin, void_cheque_file (file), ...'),
                            self::p('tradesSafety[...]', 'body', 'object', false, 'primary_trade, trade_level, skills (list), site_orientation, ... New certificates: certificates[0][name] and certificates[0][file] required.'),
                            self::p('availability[...]', 'body', 'object', false, 'availability_mon to availability_sun (available or off), willing_hours, ...'),
                            self::p('officeUse[...]', 'body', 'object', false, 'job_position, wage, drivers_license_class, drivers_license_file (file), ...'),
                            self::p('toolsPpe[acknowledge_items]', 'body', 'array', false, 'Ids of issued tools the employee signs for.'),
                            self::p('<tab>[remove_<file field>]', 'body', 'boolean', false, '1 deletes a stored file, e.g. bankDetails[remove_void_cheque_file].'),
                            self::p('clear_fields', 'body', 'array', false, 'Keys of fields to empty on purpose, e.g. ["dob"]. Not for required fields.'),
                        ],
                        'body' => ['workerInfo' => ['first_name' => 'Muhammad', 'city' => 'Calgary'], 'bankDetails' => ['bank_name' => 'Sample Bank', 'account_number' => '000000004821'], 'tradesSafety' => ['skills' => ['Framing', 'Formwork']], 'availability' => ['availability_sun' => 'off']],
                        'response' => self::ok('Profile updated.', ['updated_fields' => ['workerInfo.city', 'bankDetails.bank_name', 'tradesSafety.skills'], 'ignored_fields' => [], 'form' => ['tabs' => ['...']]]),
                        'errors' => [$auth401, [422, 'validation_failed', 'A value does not match its field']],
                    ],
                    [
                        'title' => 'Change password', 'method' => 'PUT', 'path' => 'profile/password', 'auth' => true,
                        'description' => 'Changes the password and signs out every other device (the current one stays signed in).',
                        'params' => [
                            self::p('current_password', 'body', 'string', true, 'Existing password.'),
                            self::p('password', 'body', 'string', true, 'New password, at least 8 characters.'),
                            self::p('password_confirmation', 'body', 'string', true, 'Same as password.'),
                        ],
                        'body' => ['current_password' => 'old-password', 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1'],
                        'response' => self::ok('Password changed. Other devices were signed out.', []),
                        'errors' => [$auth401, [422, 'validation_failed', 'Current password wrong or new password too weak']],
                    ],
                ],
            ],
            [
                'name' => 'Companies',
                'intro' => 'Read only.',
                'endpoints' => [
                    [
                        'title' => 'List companies', 'method' => 'GET', 'path' => 'companies', 'auth' => true,
                        'description' => 'Companies in alphabetical order, with how many sites each has.',
                        'params' => [
                            self::p('search', 'query', 'string', false, 'Matches name, email or city.'),
                            self::p('status', 'query', 'string', false, 'active or inactive.'),
                            self::p('per_page', 'query', 'integer', false, '1 to 100, default 20.'),
                            self::p('page', 'query', 'integer', false, 'Page number.'),
                        ],
                        'response' => self::ok('Companies fetched.', ['count' => 1, 'companies' => [self::company()], 'pagination' => self::pagination()]),
                        'errors' => [$auth401, $inactive],
                    ],
                    [
                        'title' => 'Show company', 'method' => 'GET', 'path' => 'companies/{id}', 'auth' => true,
                        'description' => 'One company with its sites.',
                        'params' => [self::p('id', 'path', 'integer', true, 'Company id.')],
                        'response' => self::ok('Company fetched.', ['company' => self::company() + ['sites' => [self::site()]]]),
                        'errors' => [$auth401, $notFound],
                    ],
                ],
            ],
            [
                'name' => 'Sites',
                'intro' => 'Read only.',
                'endpoints' => [
                    [
                        'title' => 'List sites', 'method' => 'GET', 'path' => 'sites', 'auth' => true,
                        'description' => 'Sites with their company.',
                        'params' => [
                            self::p('search', 'query', 'string', false, 'Matches name, code or city.'),
                            self::p('company_id', 'query', 'integer', false, 'Only sites of this company.'),
                            self::p('status', 'query', 'string', false, 'active or inactive.'),
                            self::p('per_page', 'query', 'integer', false, '1 to 100, default 20.'),
                            self::p('page', 'query', 'integer', false, 'Page number.'),
                        ],
                        'response' => self::ok('Sites fetched.', ['count' => 1, 'sites' => [self::site()], 'pagination' => self::pagination()]),
                        'errors' => [$auth401, $inactive],
                    ],
                    [
                        'title' => 'Show site', 'method' => 'GET', 'path' => 'sites/{id}', 'auth' => true,
                        'description' => 'One site.', 'params' => [self::p('id', 'path', 'integer', true, 'Site id.')],
                        'response' => self::ok('Site fetched.', ['site' => self::site()]),
                        'errors' => [$auth401, $notFound],
                    ],
                ],
            ],
            [
                'name' => 'Shifts',
                'intro' => 'The weekly shifts of the crew the signed-in user belongs to. A shift belongs to the day it starts on. When its end time is not after its start time it is a night shift and ends the next day: date 2026-12-24 with 20:00 to 06:00 ends on end_date 2026-12-25 and is still "active" at 02:00 on the 25th. start_at and end_at carry the timezone offset (the system timezone from Settings → Timezone). The tours listed are those of the runsheet for the day the shift starts on. Every shift carries an attendance block that tells the app which button to show: next_action clock_in (status not_clocked_in; can_clock_in becomes true 15 minutes before the shift starts, message says when it opens), clock_out (status clocked_in) or completed (clocked in and out). A shift that ended without a clock-in has status missed and next_action null.',
                'endpoints' => [
                    [
                        'title' => 'Current shift', 'method' => 'GET', 'path' => 'shifts/current', 'auth' => true,
                        'description' => 'What the user should be working on right now: every shift of their crew that is running at this moment (night shifts that started yesterday included) and the next one that will start. crew is null when the user is in no crew. needs_clock_out lists shifts that already ended but the user clocked in and never clocked out, so the app can still offer Clock out.',
                        'params' => [],
                        'response' => self::ok('Active shift fetched.', ['crew' => ['id' => 2, 'title' => 'Night Patrol', 'description' => null], 'now' => '2026-12-25T02:00:00+05:00', 'timezone' => 'Asia/Karachi', 'active' => [self::shift('active')], 'needs_clock_out' => [], 'next' => self::shift('upcoming')]),
                        'errors' => [$auth401, $inactive],
                    ],
                    [
                        'title' => 'List shifts (this week)', 'method' => 'GET', 'path' => 'shifts', 'auth' => true,
                        'description' => 'The shifts of the user\'s crew for the current week, Monday to Sunday, worked out on the server from the system timezone (Settings → Timezone). No parameters. Oldest first; each has a status: upcoming, active or ended. A night shift that starts on Sunday and ends on Monday belongs to the week it starts in.',
                        'params' => [],
                        'response' => self::ok('Shifts fetched.', ['count' => 1, 'shifts' => [self::shift('upcoming')], 'crew' => ['id' => 2, 'title' => 'Night Patrol', 'description' => null], 'week_start' => '2026-12-21', 'week_end' => '2026-12-27', 'timezone' => 'Asia/Karachi']),
                        'errors' => [$auth401, $inactive],
                    ],
                ],
            ],
            [
                'name' => 'Attendance',
                'intro' => 'Clock in and out of a shift of your crew with a photo and the place. The photo is required for both: any picture, of the work or of the user, from the front or the back camera. Both calls are multipart/form-data. Clock-in works from 15 minutes before the shift starts until it ends; earlier or later is refused with a message. Clock-out works after clock-in, even once the shift time is over. Both calls also check the place: the user must be within 100 m of a site of the shift (the sites of that day\'s runsheet tours; set the site latitude and longitude in the admin panel). Farther away is refused with outside_site_radius and the distance. If none of the shift\'s sites has coordinates yet the place is not checked. The response returns the shift again with its updated attendance block, so the app can switch the button. Hours (day and night shifts apart) are worked out in the admin panel under Attendance.',
                'endpoints' => [
                    [
                        'title' => 'Clock in', 'method' => 'POST', 'path' => 'attendance/clock-in', 'auth' => true,
                        'description' => 'Starts the attendance of a shift of the user\'s crew.',
                        'params' => [
                            self::p('shift_id', 'body', 'integer', true, 'Id of the shift (from /shifts or /shifts/current).'),
                            self::p('latitude', 'body', 'number', true, 'Where the user is. Must be within 100 m of a site of the shift.'),
                            self::p('longitude', 'body', 'number', true, 'Where the user is. Must be within 100 m of a site of the shift.'),
                            self::p('image', 'body', 'file', true, 'Photo of the work or of the user (front or back camera), jpg or png, up to 5 MB.'),
                        ],
                        'body_type' => 'multipart',
                        'body' => ['shift_id' => 12, 'latitude' => 24.8607, 'longitude' => 67.0011, 'image' => '@photo.jpg'],
                        'response' => self::ok('Clock-in successful.', ['attendance' => ['id' => 4, 'shift_id' => 12, 'status' => 'active', 'clock_in_at' => '2026-12-24T19:50:00+05:00', 'clock_out_at' => null, 'worked_minutes' => null, 'has_clock_in_image' => true, 'has_clock_out_image' => false], 'shift' => self::shift('active')]),
                        'errors' => [$auth401, [403, 'not_your_shift', 'The shift is not one of your crew'], [422, 'clock_in_too_early', 'More than 15 minutes before the shift starts. The message says when it opens'], [422, 'shift_ended', 'The shift is over'], [422, 'outside_site_radius', 'More than 100 m from the sites of the shift. The message says how far'], [422, 'already_clocked_in', 'Already clocked in'], [422, 'already_completed', 'Shift already completed'], [422, 'validation_failed', 'Photo, place or shift_id missing, or the photo is not a jpg/png up to 5 MB']],
                    ],
                    [
                        'title' => 'Clock out', 'method' => 'POST', 'path' => 'attendance/clock-out', 'auth' => true,
                        'description' => 'Finishes the attendance of a shift the user clocked in to.',
                        'params' => [
                            self::p('shift_id', 'body', 'integer', true, 'Id of the shift.'),
                            self::p('latitude', 'body', 'number', true, 'Where the user is. Must be within 100 m of a site of the shift.'),
                            self::p('longitude', 'body', 'number', true, 'Where the user is. Must be within 100 m of a site of the shift.'),
                            self::p('image', 'body', 'file', true, 'Photo of the work or of the user (front or back camera), jpg or png, up to 5 MB.'),
                        ],
                        'body_type' => 'multipart',
                        'body' => ['shift_id' => 12, 'latitude' => 24.8607, 'longitude' => 67.0011, 'image' => '@photo.jpg'],
                        'response' => self::ok('Clock-out successful.', ['attendance' => ['id' => 4, 'shift_id' => 12, 'status' => 'completed', 'clock_in_at' => '2026-12-24T19:50:00+05:00', 'clock_out_at' => '2026-12-25T06:00:00+05:00', 'worked_minutes' => 610, 'has_clock_in_image' => true, 'has_clock_out_image' => true], 'shift' => self::shift('ended')]),
                        'errors' => [$auth401, [403, 'not_your_shift', 'The shift is not one of your crew'], [422, 'not_clocked_in', 'No clock-in for this shift yet'], [422, 'outside_site_radius', 'More than 100 m from the sites of the shift. The message says how far'], [422, 'already_completed', 'Already clocked out'], [422, 'validation_failed', 'Photo, place or shift_id missing, or the photo is not a jpg/png up to 5 MB']],
                    ],
                ],
            ],
            [
                'name' => 'Forms',
                'intro' => 'Forms are built in the admin panel. Dropdown options are read from the database on every request, so a user, company or site added later shows up without changing the form.',
                'endpoints' => [
                    [
                        'title' => 'List forms', 'method' => 'GET', 'path' => 'forms', 'auth' => true,
                        'description' => 'Active forms the user can fill.', 'params' => [],
                        'response' => self::ok('Forms fetched.', ['count' => 1, 'forms' => [['id' => 1, 'type' => 'form', 'name' => 'Site visit', 'description' => 'Daily visit report', 'kind' => 'fill', 'needs_approval' => false]]]),
                        'errors' => [$auth401],
                    ],
                    [
                        'title' => 'Show form', 'method' => 'GET', 'path' => 'forms/{id}', 'auth' => true,
                        'description' => 'The form with its inputs. Input types: text, textarea, number, email, date, select, multiselect, checkbox, file, group. For select and multiselect, options holds the allowed values right now. For a file input, multiple tells whether it takes one file (false) or several (true). A "group" input is a table of entries: columns lists the columns of each entry (key, label, type text/textarea/number/date/time/select, required, options), and multiple tells whether the user may add many entries (true) or only one (false).',
                        'params' => [self::p('id', 'path', 'integer', true, 'Form id.')],
                        'response' => self::ok('Form fetched.', ['form' => ['id' => 1, 'type' => 'form', 'name' => 'Site visit', 'description' => 'Daily visit report', 'kind' => 'fill', 'needs_approval' => false, 'fields' => self::formFields()]]),
                        'errors' => [$auth401, $notFound],
                    ],
                    [
                        'title' => 'Submit form', 'method' => 'POST', 'path' => 'forms/{id}/submissions', 'auth' => true,
                        'description' => 'Sends one set of answers. If needs_approval is true, the answer starts with status "pending" and is approved or denied in the admin panel; read the result with "My submissions". Name every input data[KEY] with the key from "Show form". A dropdown takes the option value, a multi-select takes data[KEY][] once per value, a checkbox takes 1 or 0. If the form has a file input, send the request as multipart/form-data (do not set a JSON Content-Type); files can be jpg, png, gif, webp, pdf, doc, docx, xls, xlsx, csv, txt or zip, up to 10 MB each. A file input with multiple: false takes one file as data[KEY]; with multiple: true send every file under the same name, data[KEY][], once per file (up to 10 files; sending a single file is fine too). A "group" input takes a list of entries: in JSON {"data": {"patrol_entries": [{"time_range": "19:00-20:00", "summary": "patrol completed"}, {...}]}}, in form-data data[patrol_entries][0][time_range], data[patrol_entries][0][summary], data[patrol_entries][1][time_range] and so on (up to 100 entries when multiple is true, exactly one entry when multiple is false; time columns use HH:MM). Completely empty entries are ignored, and a required group needs at least one entry. Without a file input you may also send JSON.',
                        'params' => [
                            self::p('id', 'path', 'integer', true, 'Form id.'),
                            self::p('data[KEY]', 'body', 'any', false, 'The answer for each input. Required inputs must be present.'),
                        ],
                        'body_type' => 'multipart',
                        'body' => ['data[city]' => 'Lahore', 'data[site]' => '2', 'data[image]' => '@photo.jpg'],
                        'response' => self::ok('Submitted.', ['submission' => ['id' => 7, 'status' => null]]),
                        'errors' => [$auth401, $notFound, [422, 'validation_failed', 'A required input is empty, a value is not an allowed option, or the file is not allowed; errors lists each "data.KEY"']],
                    ],
                    [
                        'title' => 'My submissions (form)', 'method' => 'GET', 'path' => 'forms/{id}/submissions', 'auth' => true,
                        'description' => 'The signed-in user\'s own answers to this form, newest first. status is "pending", "approved" or "denied", or null when the form needs no approval. review_note, reviewed_by and approver_answers are filled once somebody decided.',
                        'params' => [
                            self::p('id', 'path', 'integer', true, 'Form id.'),
                            self::p('status', 'query', 'string', false, 'pending, approved or denied.'),
                            self::p('per_page', 'query', 'integer', false, '1 to 100, default 25.'),
                        ],
                        'response' => self::ok('Submissions fetched.', ['count' => 1, 'submissions' => [[
                            'id' => 7, 'status' => 'approved', 'submitted_at' => '2026-12-23T09:00:00+00:00', 'reviewed_by' => 'Sara', 'reviewed_at' => '2026-12-23T10:00:00+00:00', 'review_note' => 'OK',
                            'answers' => [['key' => 'reason', 'label' => 'Reason', 'value' => 'Shift swap']], 'approver_answers' => [['key' => 'approved_hours', 'label' => 'Approved hours', 'value' => '8']],
                        ]], 'pagination' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 25, 'total' => 1]]),
                        'errors' => [$auth401, $notFound],
                    ],
                ],
            ],
            [
                'name' => 'Reports',
                'intro' => 'A report is one of two kinds, shown as "kind" in the list. "fill": a report form the user fills in and submits, exactly like a form. "data": a report that lists records, run with filters. Reports are built in the admin panel.',
                'endpoints' => [
                    [
                        'title' => 'List reports', 'method' => 'GET', 'path' => 'reports', 'auth' => true,
                        'description' => 'Active reports of both kinds. Use kind to decide what to do: "fill" is submitted, "data" is run.', 'params' => [],
                        'response' => self::ok('Reports fetched.', ['count' => 2, 'reports' => [
                            ['id' => 2, 'type' => 'report', 'name' => 'Daily site report', 'description' => null, 'kind' => 'fill', 'needs_approval' => false],
                            ['id' => 3, 'type' => 'report', 'name' => 'Sites report', 'description' => null, 'kind' => 'data', 'needs_approval' => false],
                        ]]),
                        'errors' => [$auth401],
                    ],
                    [
                        'title' => 'Show report', 'method' => 'GET', 'path' => 'reports/{id}', 'auth' => true,
                        'description' => 'The report with its inputs (fields). For a "fill" report these are the inputs to fill in, with the same types as a form (text, textarea, number, email, date, select, multiselect, checkbox, file, group). For a "data" report they are the filters. Dropdown options are read from the database on every request.',
                        'params' => [self::p('id', 'path', 'integer', true, 'Report id.')],
                        'response' => self::ok('Report fetched.', ['report' => ['id' => 2, 'type' => 'report', 'name' => 'Daily site report', 'description' => null, 'kind' => 'fill', 'needs_approval' => false, 'fields' => [
                            ['key' => 'site', 'label' => 'Site', 'type' => 'select', 'required' => true, 'multiple' => false, 'placeholder' => null, 'help' => null, 'options' => [['value' => '5', 'label' => 'Plant 1'], ['value' => '6', 'label' => 'Plant 2']]],
                            ['key' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'required' => false, 'multiple' => false, 'placeholder' => null, 'help' => null, 'options' => null],
                            ['key' => 'photo', 'label' => 'Photo', 'type' => 'file', 'required' => false, 'multiple' => false, 'placeholder' => null, 'help' => null, 'options' => null],
                            ['key' => 'site_photos', 'label' => 'Site photos', 'type' => 'file', 'required' => false, 'multiple' => true, 'placeholder' => null, 'help' => null, 'options' => null],
                        ]]]),
                        'errors' => [$auth401, $notFound],
                    ],
                    [
                        'title' => 'Submit report', 'method' => 'POST', 'path' => 'reports/{id}/submissions', 'auth' => true,
                        'description' => 'Submits a "fill" report. If needs_approval is true, the answer starts with status "pending" and is approved or denied in the admin panel; read the result with "My submissions". Same body as "Submit form": name every input data[KEY] with the key from "Show report". Dropdowns take the option value, a multi-select data[KEY][] per value, a checkbox 1 or 0. With a file input use multipart/form-data (jpg, png, gif, webp, pdf, doc, docx, xls, xlsx, csv, txt, zip; up to 10 MB each). A file input with multiple: true takes up to 10 files, sent as data[KEY][] once per file. A "group" input takes a list of entries: data[KEY][0][column], data[KEY][1][column], ... (or JSON arrays of objects). A "data" report cannot be submitted (422 not_fillable).',
                        'params' => [
                            self::p('id', 'path', 'integer', true, 'Report id.'),
                            self::p('data[KEY]', 'body', 'any', false, 'The answer for each input. Required inputs must be present.'),
                        ],
                        'body_type' => 'multipart',
                        'body' => ['data[site]' => '5', 'data[notes]' => 'Work finished', 'data[photo]' => '@photo.jpg'],
                        'response' => self::ok('Submitted.', ['submission' => ['id' => 9, 'status' => null]]),
                        'errors' => [$auth401, $notFound, [422, 'not_fillable', 'The report is a "data" report'], [422, 'validation_failed', 'A required input is empty, a value is not allowed or the file is not allowed; errors lists each "data.KEY"']],
                    ],
                    [
                        'title' => 'My submissions (report)', 'method' => 'GET', 'path' => 'reports/{id}/submissions', 'auth' => true,
                        'description' => 'The signed-in user\'s own answers to this report, newest first. status is "pending", "approved" or "denied", or null when the report needs no approval. review_note, reviewed_by and approver_answers are filled once somebody decided.',
                        'params' => [
                            self::p('id', 'path', 'integer', true, 'Report id.'),
                            self::p('status', 'query', 'string', false, 'pending, approved or denied.'),
                            self::p('per_page', 'query', 'integer', false, '1 to 100, default 25.'),
                        ],
                        'response' => self::ok('Submissions fetched.', ['count' => 1, 'submissions' => [[
                            'id' => 9, 'status' => 'approved', 'submitted_at' => '2026-12-23T09:00:00+00:00', 'reviewed_by' => 'Sara', 'reviewed_at' => '2026-12-23T10:00:00+00:00', 'review_note' => 'OK',
                            'answers' => [['key' => 'reason', 'label' => 'Reason', 'value' => 'Shift swap']], 'approver_answers' => [['key' => 'approved_hours', 'label' => 'Approved hours', 'value' => '8']],
                        ]], 'pagination' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 25, 'total' => 1]]),
                        'errors' => [$auth401, $notFound],
                    ],
                    [
                        'title' => 'Run report', 'method' => 'GET', 'path' => 'reports/{id}/run', 'auth' => true,
                        'description' => 'Runs a "data" report. Pass each filter as f[KEY]=value (KEY from "Show report"). Empty filters are ignored. Rows hold readable text: a company column shows the company name. A "fill" report cannot be run (422 not_runnable).',
                        'params' => [
                            self::p('id', 'path', 'integer', true, 'Report id.'),
                            self::p('f[KEY]', 'query', 'any', false, 'One entry per filter. Required filters must be present.'),
                            self::p('per_page', 'query', 'integer', false, '1 to 100, default 25.'),
                            self::p('page', 'query', 'integer', false, 'Page number.'),
                        ],
                        'query_example' => 'f[company]=1&per_page=25',
                        'response' => self::ok('Report generated.', ['count' => 1, 'report' => ['id' => 3, 'name' => 'Sites report'],
                            'columns' => [['key' => 'name', 'label' => 'Name'], ['key' => 'company_id', 'label' => 'Company']],
                            'rows' => [['name' => 'Plant 1', 'company_id' => 'Acme Steel']], 'pagination' => self::pagination()]),
                        'errors' => [$auth401, $notFound, [422, 'not_runnable', 'The report is a "fill" report'], [422, 'validation_failed', 'A required filter is empty or a value is not allowed']],
                    ],
                ],
            ],
            [
                'name' => 'Live location',
                'intro' => 'The app posts the position; the admin panel shows it on the map (online = a ping in the last 5 minutes).',
                'endpoints' => [
                    [
                        'title' => 'Send location', 'method' => 'POST', 'path' => 'location', 'auth' => true,
                        'description' => 'Saves one position of the signed-in user. The date and time (recorded_at) are always set by the server, not sent by the app. The server also adds crew_id, shift_id, site_id (the site within 100 m) and status by itself: on_shift (clocked in), not_clocked_in (the shift is running but there is no clock-in) or off_shift. Every point is kept, so the admin panel can show the route of any past day. Clock in and clock out save a point too.',
                        'params' => [
                            self::p('latitude', 'body', 'number', true, '-90 to 90.'),
                            self::p('longitude', 'body', 'number', true, '-180 to 180.'),
                            self::p('accuracy', 'body', 'number', false, 'Metres.'),
                            self::p('speed', 'body', 'number', false, 'Metres per second.'),
                            self::p('heading', 'body', 'number', false, '0 to 360 degrees.'),
                            self::p('battery', 'body', 'integer', false, '0 to 100.'),
                        ],
                        'body' => ['latitude' => 31.5204, 'longitude' => 74.3587, 'accuracy' => 8.5, 'battery' => 80],
                        'response' => self::ok('Location saved.', ['location' => self::location()]),
                        'errors' => [$auth401, [422, 'validation_failed', 'Invalid coordinates']],
                    ],
                    [
                        'title' => 'Send locations in a batch', 'method' => 'POST', 'path' => 'location/batch', 'auth' => true,
                        'description' => 'Points saved on the phone while it was offline (1 to 200 per request). Each item has the same fields as "Send location". All of them get the date and time at which the server receives them; the order of the list is kept.',
                        'params' => [self::p('locations', 'body', 'array', true, 'List of positions.')],
                        'body' => ['locations' => [['latitude' => 31.53, 'longitude' => 74.36], ['latitude' => 31.54, 'longitude' => 74.37]]],
                        'response' => self::ok('Locations saved.', ['saved' => 2]),
                        'errors' => [$auth401, [422, 'validation_failed', 'Empty list, too many items or invalid values']],
                    ],
                    [
                        'title' => 'Latest location', 'method' => 'GET', 'path' => 'location/latest', 'auth' => true,
                        'description' => 'The last known position of the signed-in user. location is null when nothing was sent yet.', 'params' => [],
                        'response' => self::ok('Latest location fetched.', ['location' => self::location()]),
                        'errors' => [$auth401],
                    ],
                ],
            ],
        ];
    }

    /** Errors every endpoint can return. */
    public static function commonErrors(): array
    {
        return [
            [401, 'unauthenticated', 'Missing, wrong or expired token'],
            [403, 'user_inactive', 'The account is inactive'],
            [404, 'not_found', 'The record or route does not exist'],
            [422, 'validation_failed', 'The input is invalid. errors has a list of messages per field'],
            [429, 'too_many_requests', 'More than 120 requests a minute'],
            [500, 'server_error', 'Something went wrong on the server'],
        ];
    }
}
