<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One location ping from a user's phone.
 */
class UserLocation extends Model
{
    /** A user counts as "online" if their last ping is newer than this many minutes. */
    public const ONLINE_MINUTES = 5;

    protected $fillable = ['user_id', 'crew_id', 'shift_id', 'site_id', 'latitude', 'longitude', 'accuracy', 'speed', 'heading', 'battery', 'status', 'recorded_at'];

    /** What the user was doing when the point was taken (see App\Support\LocationRecorder). */
    public const STATUSES = ['on_shift' => 'On shift', 'not_clocked_in' => 'Not clocked in', 'off_shift' => 'Off shift'];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'accuracy' => 'float',
            'speed' => 'float',
            'heading' => 'float',
            'battery' => 'integer',
            'recorded_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function crew(): BelongsTo
    {
        return $this->belongsTo(Crew::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(CrewShift::class, 'shift_id');
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function isOnline(): bool
    {
        return $this->recorded_at->gt(now()->subMinutes(self::ONLINE_MINUTES));
    }
}
