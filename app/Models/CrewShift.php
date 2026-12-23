<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrewShift extends Model
{
    protected $fillable = ['crew_schedule_id', 'created_by', 'type', 'site_id', 'runsheet_id', 'date', 'shift_name', 'start_time', 'end_time'];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d'];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(CrewSchedule::class, 'crew_schedule_id');
    }

    public function runsheet(): BelongsTo
    {
        return $this->belongsTo(Runsheet::class);
    }
}
