<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function runsheet(): BelongsTo
    {
        return $this->belongsTo(Runsheet::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(ShiftAttendance::class, 'crew_shift_id');
    }

    /** The moment the shift starts, in the system timezone. */
    public function startAt(): Carbon
    {
        return Carbon::parse($this->date->toDateString().' '.substr((string) $this->start_time, 0, 5), config('app.timezone'));
    }

    /** The moment the shift ends. A night shift (end not after start) ends the next day. */
    public function endAt(): Carbon
    {
        $end = Carbon::parse($this->date->toDateString().' '.substr((string) $this->end_time, 0, 5), config('app.timezone'));

        return $end->lessThanOrEqualTo($this->startAt()) ? $end->addDay() : $end;
    }

    public function isNight(): bool
    {
        return $this->endAt()->toDateString() !== $this->date->toDateString();
    }

    public function scheduledMinutes(): int
    {
        return (int) $this->startAt()->diffInMinutes($this->endAt());
    }
}
