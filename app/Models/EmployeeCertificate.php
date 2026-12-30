<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A training certificate of an employee. The employee can upload one from the app; the office verifies it. */
class EmployeeCertificate extends Model
{
    public const STATUSES = ['pending' => 'Pending review', 'verified' => 'Verified', 'rejected' => 'Rejected'];

    /** Warn this many days before a certificate runs out. */
    public const EXPIRY_WARNING_DAYS = 30;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['issued_on' => 'date', 'expires_on' => 'date', 'verified_at' => 'datetime'];
    }

    public function isExpired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->lt(now()->startOfDay());
    }

    public function expiresSoon(): bool
    {
        return $this->expires_on !== null && ! $this->isExpired() && $this->expires_on->lte(now()->addDays(self::EXPIRY_WARNING_DAYS));
    }

    /** What to show: an expired certificate reads "Expired" even when it was verified. */
    public function statusLabel(): string
    {
        return $this->isExpired() ? 'Expired' : (self::STATUSES[$this->status] ?? ucfirst($this->status));
    }

    public function badge(): string
    {
        return $this->isExpired() || $this->status === 'rejected' ? 'badge-danger' : ($this->status === 'verified' ? 'badge-success' : 'badge-warning');
    }
}
