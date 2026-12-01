<?php

namespace App\Support\Tenancy;

use App\Mail\TenantCredentialsMail;
use App\Models\Plan;
use App\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Creates / updates / deletes tenants, provisions their databases and
 * emails their login details.
 */
class TenantService
{
    public function __construct(protected TenantDatabaseManager $databases) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: Tenant, 1: bool} the tenant and whether the email was sent
     */
    public function create(array $data): array
    {
        $password = filled($data['password'] ?? null) ? $data['password'] : Str::password(12, symbols: false);
        $slug = $this->uniqueSlug($data['slug'] ?? $data['name']);
        $plan = Plan::find($data['plan_id']);

        $tenant = Tenant::create([
            'name' => $data['name'],
            'slug' => $slug,
            'owner_name' => $data['owner_name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'password' => $password,
            'database' => $this->databases->databaseNameFor($slug),
            'plan_id' => $plan?->id,
            'status' => $data['status'] ?? Tenant::STATUS_ACTIVE,
            'subscription_starts_at' => $data['subscription_starts_at'] ?? now(),
            'subscription_ends_at' => $data['subscription_ends_at']
                ?? ($plan ? now()->addDays($plan->duration_days) : null),
        ]);

        try {
            $this->databases->provision($tenant);
        } catch (Throwable $e) {
            $tenant->delete();
            throw $e;
        }

        return [$tenant, $this->sendCredentials($tenant->fresh('plan'), $password, true)];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return bool whether the email was sent
     */
    public function update(Tenant $tenant, array $data, bool $notify = true): bool
    {
        $password = filled($data['password'] ?? null) ? $data['password'] : null;

        $tenant->fill(collect($data)->only([
            'name', 'owner_name', 'email', 'phone', 'plan_id', 'status',
            'subscription_starts_at', 'subscription_ends_at',
        ])->all());

        if ($password) {
            $tenant->password = $password;
        }

        $tenant->save();

        return $notify ? $this->sendCredentials($tenant->fresh('plan'), $password, false) : true;
    }

    /** Extends the subscription by one plan period from today or the current end date. */
    public function renew(Tenant $tenant): void
    {
        $plan = $tenant->plan;
        $from = $tenant->subscription_ends_at && $tenant->subscription_ends_at->isFuture()
            ? $tenant->subscription_ends_at
            : Carbon::now();

        $tenant->update([
            'subscription_ends_at' => $from->copy()->addDays($plan?->duration_days ?? 30),
            'status' => Tenant::STATUS_ACTIVE,
        ]);
    }

    public function delete(Tenant $tenant): void
    {
        if (config('tenancy.drop_database_on_delete')) {
            $this->databases->dropDatabase($tenant);
        }

        $tenant->delete();
    }

    public function sendCredentials(Tenant $tenant, ?string $password, bool $isNew): bool
    {
        try {
            Mail::to($tenant->email)->send(new TenantCredentialsMail($tenant, $password, $isNew));

            return true;
        } catch (Throwable $e) {
            Log::error('Could not email tenant credentials', ['tenant' => $tenant->id, 'error' => $e->getMessage()]);

            return false;
        }
    }

    protected function uniqueSlug(string $value): string
    {
        $base = Str::slug($value, '_') ?: 'tenant';
        $slug = $base;
        $i = 2;

        while (Tenant::where('slug', $slug)->exists()) {
            $slug = $base.'_'.$i++;
        }

        return $slug;
    }
}
