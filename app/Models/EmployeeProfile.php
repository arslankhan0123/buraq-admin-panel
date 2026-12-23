<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeProfile extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'dob' => 'date', 'start_date' => 'date', 'availability_date' => 'date', 'offer_joining_date' => 'date',
            'security_license_expiry' => 'date', 'drivers_license_expiry' => 'date', 'work_eligibility_expiry' => 'date',
            'sin' => 'encrypted', 'account_number' => 'encrypted',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Share (0-100) of the key details that are filled in. */
    public function completion(): int
    {
        $keys = ['first_name', 'last_name', 'dob', 'phone', 'personal_email', 'address', 'emergency_contact_name', 'emergency_contact_phone',
            'employment_type', 'job_position', 'start_date', 'bank_name', 'account_number', 'security_license_number', 'availability_date'];
        $filled = collect($keys)->filter(fn ($k) => filled($this->{$k}))->count();

        return (int) round($filled / count($keys) * 100);
    }
}
