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
            'employment_agreement_signed_on' => 'date', 'bank_verified_at' => 'datetime', 'skills' => 'array',
            'sin' => 'encrypted', 'account_number' => 'encrypted',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }

    /** The project (a site) the employee works on. */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'project_site_id');
    }

    /** The stored value; name and phone fall back to the user account while the profile has none. */
    public function valueFor(string $key, ?User $user = null): mixed
    {
        $value = $this->{$key};
        if (filled($value) || ! $user) {
            return $value;
        }
        $parts = preg_split('/\s+/', trim((string) $user->name), 2);

        return match ($key) {
            'first_name' => $parts[0] ?: null,
            'last_name' => $parts[1] ?? null,
            'phone' => $user->phone,
            default => $value,
        };
    }

    /** A sensitive value as it may be shown: dots, and for the account number its last 4 digits. */
    public function masked(string $key): ?string
    {
        $value = (string) $this->{$key};
        if ($value === '') {
            return null;
        }

        return match ($key) {
            'account_number' => '•••• '.(mb_strlen($value) > 6 ? mb_substr($value, -4) : ''),
            'sin' => '••• ••• •••',
            'institution_number' => '•••',
            default => '••••••',
        };
    }

    /**
     * Share (0-100) of the key details that are filled in.
     *
     * @param  list<string>  $except  fields that do not count (the ones the app does not show)
     */
    public function completion(array $except = []): int
    {
        $keys = ['first_name', 'last_name', 'phone', 'city', 'province', 'preferred_language', 'transportation', 'emergency_contact_name', 'emergency_contact_phone',
            'payment_method', 'bank_name', 'account_number', 'sin', 'primary_trade', 'trade_level', 'employment_type', 'job_position', 'start_date'];
        $keys = array_diff($keys, $except);
        if (! $keys) {
            return 100;
        }
        $filled = collect($keys)->filter(fn ($k) => filled($this->{$k}))->count();

        return (int) round($filled / count($keys) * 100);
    }
}
