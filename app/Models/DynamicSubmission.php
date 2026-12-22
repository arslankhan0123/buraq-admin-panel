<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class DynamicSubmission extends Model
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const DENIED = 'denied';

    public const STATUSES = [self::PENDING => 'Pending', self::APPROVED => 'Approved', self::DENIED => 'Denied'];

    protected $fillable = ['dynamic_form_id', 'user_id', 'data', 'status', 'reviewed_by', 'reviewed_at', 'review_note'];

    protected function casts(): array
    {
        return ['data' => 'array', 'reviewed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // Remove uploaded files together with the answer.
        static::deleted(function (self $s) {
            foreach ((array) $s->data as $value) {
                foreach (DynamicField::filesOf($value) as $file) {
                    if (str_starts_with($file['path'], 'dynamic/')) {
                        Storage::delete($file['path']);
                    }
                }
            }
        });
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(DynamicForm::class, 'dynamic_form_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? '';
    }
}
