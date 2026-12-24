<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\LocationResource;
use App\Models\UserLocation;
use App\Support\ApiResponse;
use App\Support\LocationRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Live location updates sent by the mobile app. The admin panel reads
 * these to show each user's position on a map.
 */
class LocationController extends Controller
{
    /** Rules for a single location ping. The date and time are never taken from the request. */
    protected function rules(string $prefix = ''): array
    {
        return [
            $prefix.'latitude' => ['required', 'numeric', 'between:-90,90'],
            $prefix.'longitude' => ['required', 'numeric', 'between:-180,180'],
            $prefix.'accuracy' => ['nullable', 'numeric', 'min:0'],
            $prefix.'speed' => ['nullable', 'numeric', 'min:0'],
            $prefix.'heading' => ['nullable', 'numeric', 'between:0,360'],
            $prefix.'battery' => ['nullable', 'integer', 'between:0,100'],
        ];
    }

    /** POST /api/location */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules());

        $location = LocationRecorder::save($request->user()->id, [$data])[0];

        return ApiResponse::success('Location saved.', ['location' => (new LocationResource($location))->resolve()], 201);
    }

    /** POST /api/location/batch  { "locations": [ {...}, {...} ] } for points queued while offline; all get the time they arrive. */
    public function batch(Request $request): JsonResponse
    {
        $request->validate(['locations' => ['required', 'array', 'min:1', 'max:200']]);
        $request->validate($this->rules('locations.*.'));

        $saved = LocationRecorder::save($request->user()->id, array_values($request->input('locations')));

        return ApiResponse::success('Locations saved.', ['saved' => count($saved)], 201);
    }

    /** GET /api/location/latest  (the signed-in user's last known position) */
    public function latest(Request $request): JsonResponse
    {
        $location = UserLocation::where('user_id', $request->user()->id)
            ->orderByDesc('recorded_at')->orderByDesc('id')->first();

        return ApiResponse::success($location ? 'Latest location fetched.' : 'No location saved yet.', ['location' => $location ? (new LocationResource($location))->resolve() : null]);
    }
}
