<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One entry of a profile's history. changes: [{field, old, new}] with bank and SIN values left out. */
class EmployeeProfileLog extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['changes' => 'array'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public static function record(User $person, ?User $actor, string $tab, string $action, array $changes = [], string $source = 'panel'): self
    {
        return self::create([
            'user_id' => $person->id, 'actor_id' => $actor?->id, 'tab' => $tab, 'action' => mb_substr($action, 0, 200),
            'changes' => $changes ?: null, 'source' => $source,
        ]);
    }
}
