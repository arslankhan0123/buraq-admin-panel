<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\LocationResource;
use App\Models\UserLocation;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Live location updates sent by the mobile app. The admin panel reads
 * these to show each user's position on a map.
 */
class LocationController extends Controller
{
    /** Rules for a single location ping. */
    protected function rules(string $prefix = ''): array
    {
        return [
            $prefix.'latitude' => ['required', 'numeric', 'between:-90,90'],
            $prefix.'longitude' => ['required', 'numeric', 'between:-180,180'],
            $prefix.'accuracy' => ['nullable', 'numeric', 'min:0'],
            $prefix.'speed' => ['nullable', 'numeric', 'min:0'],
            $prefix.'heading' => ['nullable', 'numeric', 'between:0,360'],
            $prefix.'battery' => ['nullable', 'integer', 'between:0,100'],
            // Device clock; may be older than "now" when the phone was offline.
            $prefix.'recorded_at' => ['nullable', 'date', 'before_or_equal:+5 minutes', 'after:-7 days'],
        ];
    }

    /** POST /api/location */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules());

        $location = UserLocation::create($this->attributes($data, $request->user()->id));

        return ApiResponse::success('Location saved.', ['location' => (new LocationResource($location))->resolve()], 201);
    }

    /** POST /api/location/batch  { "locations": [ {...}, {...} ] } for points queued while offline. */
    public function batch(Request $request): JsonResponse
    {
        $request->validate(['locations' => ['required', 'array', 'min:1', 'max:200']]);
        $request->validate($this->rules('locations.*.'));

        $userId = $request->user()->id;
        $now = now();

        $rows = collect($request->input('locations'))->map(fn (array $point) => $this->attributes($point, $userId) + [
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();

        DB::transaction(fn () => UserLocation::insert($rows));

        return ApiResponse::success('Locations saved.', ['saved' => count($rows)], 201);
    }

    /** GET /api/location/latest  (the signed-in user's last known position) */
    public function latest(Request $request): JsonResponse
    {
        $location = UserLocation::where('user_id', $request->user()->id)
            ->orderByDesc('recorded_at')->orderByDesc('id')->first();

        return ApiResponse::success($location ? 'Latest location fetched.' : 'No location saved yet.', ['location' => $location ? (new LocationResource($location))->resolve() : null]);
    }

    /** @param  array<string, mixed>  $data */
    protected function attributes(array $data, int $userId): array
    {
        return [
            'user_id' => $userId,
            'latitude' => $data['latitude'],
            'longitude' => $data['longitude'],
            'accuracy' => $data['accuracy'] ?? null,
            'speed' => $data['speed'] ?? null,
            'heading' => $data['heading'] ?? null,
            'battery' => $data['battery'] ?? null,
            'recorded_at' => isset($data['recorded_at']) ? \Illuminate\Support\Carbon::parse($data['recorded_at']) : now(),
        ];
    }
}
