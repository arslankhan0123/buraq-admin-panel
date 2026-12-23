<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A user's clock-in / clock-out for one crew shift. */
class ShiftAttendance extends Model
{
    protected $table = 'crew_shift_attendance';

    protected $fillable = [
        'crew_shift_id', 'user_id', 'clock_in_at', 'clock_out_at', 'clock_in_latitude', 'clock_in_longitude',
        'clock_out_latitude', 'clock_out_longitude', 'clock_in_image', 'clock_out_image', 'status', 'manual_adjustment', 'admin_note',
    ];

    protected function casts(): array
    {
        return [
            'clock_in_at' => 'datetime', 'clock_out_at' => 'datetime', 'manual_adjustment' => 'integer',
            'clock_in_latitude' => 'float', 'clock_in_longitude' => 'float', 'clock_out_latitude' => 'float', 'clock_out_longitude' => 'float',
        ];
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(CrewShift::class, 'crew_shift_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Minutes between clock-in and clock-out (0 while still clocked in), before any admin adjustment. */
    public function workedMinutes(): int
    {
        return $this->clock_out_at ? max(0, (int) $this->clock_in_at->diffInMinutes($this->clock_out_at)) : 0;
    }

    /** Worked minutes including the admin adjustment, never below zero. */
    public function payableMinutes(): int
    {
        return $this->clock_out_at ? max(0, $this->workedMinutes() + $this->manual_adjustment) : 0;
    }

    public static function minutesLabel(int $minutes): string
    {
        return intdiv($minutes, 60).'h '.($minutes % 60).'m';
    }
}
