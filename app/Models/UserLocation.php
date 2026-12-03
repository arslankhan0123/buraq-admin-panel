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

    protected $fillable = ['user_id', 'latitude', 'longitude', 'accuracy', 'speed', 'heading', 'battery', 'recorded_at'];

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

    public function isOnline(): bool
    {
        return $this->recorded_at->gt(now()->subMinutes(self::ONLINE_MINUTES));
    }
}
