<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A tool or piece of protective equipment issued to an employee. */
class EmployeeItem extends Model
{
    public const CONDITIONS = ['New' => 'New', 'Good' => 'Good', 'Fair' => 'Fair', 'Damaged' => 'Damaged'];

    public const RETURN_CONDITIONS = ['Good' => 'Good', 'Fair' => 'Fair', 'Damaged' => 'Damaged', 'Lost' => 'Lost'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['issued_on' => 'date', 'returned_on' => 'date', 'acknowledged_at' => 'datetime'];
    }

    /** Still with the employee. */
    public function scopeOut(Builder $q): void
    {
        $q->whereNull('returned_on');
    }
}
