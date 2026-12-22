<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserLocation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Admin-side live map of where the users currently are, based on
 * the pings their phones send to the mobile API.
 */
class LocationController extends Controller
{
    public function index(): View
    {
        return view('admin.locations.index', [
            'refreshSeconds' => 5,
            'onlineMinutes' => UserLocation::ONLINE_MINUTES,
        ]);
    }

    /** Latest known position of every user (users who never reported come back with location = null). */
    public function data(): JsonResponse
    {
        $latest = UserLocation::query()
            ->selectRaw('user_id, max(recorded_at) as last_at')
            ->groupBy('user_id');

        $positions = UserLocation::query()
            ->joinSub($latest, 'latest', fn ($join) => $join
                ->on('user_locations.user_id', '=', 'latest.user_id')
                ->on('user_locations.recorded_at', '=', 'latest.last_at'))
            ->select('user_locations.*')
            ->orderByDesc('user_locations.id')
            ->get()
            ->unique('user_id')
            ->keyBy('user_id');

        $users = User::query()->where('status', 'active')->where('role', '!=', User::ROLE_MASTER)
            ->when(Auth::user()->ownsOnly('locations'), fn ($q) => $q->whereKey(Auth::id()))
            ->orderBy('name')->get()
            ->map(function (User $user) use ($positions) {
                $p = $positions->get($user->id);

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'role' => $user->roleLabel(),
                    'phone' => $user->phone,
                    'location' => $p ? [
                        'latitude' => $p->latitude,
                        'longitude' => $p->longitude,
                        'accuracy' => $p->accuracy,
                        'speed_kmh' => $p->speed !== null ? round($p->speed * 3.6, 1) : null,
                        'heading' => $p->heading,
                        'battery' => $p->battery,
                        'recorded_at' => $p->recorded_at->toIso8601String(),
                        'recorded_human' => $p->recorded_at->diffForHumans(),
                        'online' => $p->isOnline(),
                    ] : null,
                ];
            })
            // online first, then those with a position, then the rest
            ->sortBy(fn ($u) => [$u['location'] ? ($u['location']['online'] ? 0 : 1) : 2, $u['name']])
            ->values();

        return response()->json([
            'users' => $users,
            'online' => $users->filter(fn ($u) => $u['location']['online'] ?? false)->count(),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    /** A user's recorded path for one day (default today): GET locations/{user}/trail?date=2026-12-02 */
    public function trail(Request $request, User $user): JsonResponse
    {
        abort_if(Auth::user()->ownsOnly('locations') && $user->id !== Auth::id(), 404);

        $data = $request->validate(['date' => ['nullable', 'date']]);

        $day = isset($data['date']) ? Carbon::parse($data['date']) : now();

        $points = UserLocation::where('user_id', $user->id)
            ->whereBetween('recorded_at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()])
            ->orderBy('recorded_at')
            ->limit(2000)
            ->get(['latitude', 'longitude', 'recorded_at'])
            ->map(fn ($p) => [$p->latitude, $p->longitude, $p->recorded_at->toIso8601String()]);

        return response()->json(['user' => $user->name, 'date' => $day->toDateString(), 'points' => $points]);
    }
}
