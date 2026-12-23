<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A weekly runsheet: tours (a site + times) planned for each day of the week, repeated every week. */
class Runsheet extends Model
{
    public const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    protected $fillable = ['created_by', 'name', 'notes', 'day_times'];

    protected function casts(): array
    {
        return ['day_times' => 'array'];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(RunsheetEntry::class)->orderBy('day_of_week')->orderBy('sequence')->orderBy('id');
    }

    public function dayStart(int $day): ?string
    {
        return $this->day_times[$day]['start'] ?? null;
    }

    public function dayEnd(int $day): ?string
    {
        return $this->day_times[$day]['end'] ?? null;
    }
}
