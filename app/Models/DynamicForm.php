<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class DynamicForm extends Model
{
    public const TYPE_FORM = 'form';

    public const TYPE_REPORT = 'report';

    protected $fillable = ['type', 'name', 'description', 'data_source', 'columns', 'status', 'needs_approval', 'created_by'];

    protected function casts(): array
    {
        return ['columns' => 'array', 'needs_approval' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::deleted(fn (self $f) => Storage::deleteDirectory("dynamic/{$f->id}"));
    }

    public function fields(): HasMany
    {
        return $this->hasMany(DynamicField::class)->orderBy('sort_order')->orderBy('id');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(DynamicSubmission::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isReport(): bool
    {
        return $this->type === self::TYPE_REPORT;
    }

    /** A report that lists data (filters -> table). Otherwise a report is a form people fill in and submit. */
    public function isData(): bool
    {
        return $this->isReport() && $this->data_source !== null;
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** The inputs the person submitting fills in. */
    public function userFields(): Collection
    {
        return $this->needs_approval ? $this->fields->reject->isForApprover()->values() : $this->fields;
    }

    /** The inputs filled in while approving or denying. */
    public function approverFields(): Collection
    {
        return $this->needs_approval ? $this->fields->filter->isForApprover()->values() : new Collection;
    }

    /** "forms" or "reports": the permission module and the route prefix. */
    public function module(): string
    {
        return $this->isReport() ? 'reports' : 'forms';
    }
}
