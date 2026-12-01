<?php

namespace App\Rules;

use App\Models\Tenant;
use App\Models\TenantUserDirectory;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Every login email must be unique across master admins, tenant owners and
 * tenant users, because everyone signs in from the same login form.
 */
class UniqueLoginEmail implements ValidationRule
{
    /**
     * @param  string|null  $ignoreEmail  the current email of the record being edited
     */
    public function __construct(protected ?string $ignoreEmail = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $email = strtolower(trim((string) $value));

        if ($this->ignoreEmail !== null && strtolower($this->ignoreEmail) === $email) {
            return;
        }

        $taken = User::whereRaw('lower(email) = ?', [$email])->exists()
            || Tenant::whereRaw('lower(email) = ?', [$email])->exists()
            || TenantUserDirectory::whereRaw('lower(email) = ?', [$email])->exists();

        if ($taken) {
            $fail('This email is already used by another account.');
        }
    }
}
