<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\UserLocation */
class LocationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'accuracy' => $this->accuracy,
            'speed' => $this->speed,
            'heading' => $this->heading,
            'battery' => $this->battery,
            'crew_id' => $this->crew_id,
            'shift_id' => $this->shift_id,
            'site_id' => $this->site_id,
            'status' => $this->status,
            'recorded_at' => $this->recorded_at->toIso8601String(),
        ];
    }
}
