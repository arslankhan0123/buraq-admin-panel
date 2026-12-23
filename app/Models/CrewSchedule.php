<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The shifts of one crew for one week (Monday to Sunday). */
class CrewSchedule extends Model
{
    protected $fillable = ['crew_id', 'week_start_date', 'notes'];

    protected function casts(): array
    {
        return ['week_start_date' => 'date:Y-m-d'];
    }

    public function crew(): BelongsTo
    {
        return $this->belongsTo(Crew::class);
    }

    public function shifts(): HasMany
    {
        return $this->hasMany(CrewShift::class)->orderBy('date')->orderBy('start_time')->orderBy('id');
    }
}
