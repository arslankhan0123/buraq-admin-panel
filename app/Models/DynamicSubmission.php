<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class DynamicSubmission extends Model
{
    protected $fillable = ['dynamic_form_id', 'user_id', 'data'];

    protected function casts(): array
    {
        return ['data' => 'array'];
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
}
