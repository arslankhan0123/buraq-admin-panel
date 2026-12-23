<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Crew;
use App\Models\Site;
use App\Models\User;
use App\Models\UserLocation;
use App\Support\ShiftClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Admin-side live map of where the users currently are, based on
 * the pings their phones send to the mobile API.
 */
class LocationController extends Controller
{
    /** The whole map, or only one crew's people with ?crew=ID. */
    public function index(Request $request): View
    {
        return view('admin.locations.index', [
            'crew' => $this->crew($request),
            'refreshSeconds' => 5,
            'onlineMinutes' => UserLocation::ONLINE_MINUTES,
        ]);
    }

    /** Latest known position of every user (users who never reported come back with location = null). */
    public function data(Request $request): JsonResponse
    {
        $crew = $this->crew($request);
        $sites = $this->sites();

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
            ->when($crew, fn ($q) => $q->whereIn('users.id', $crew->users()->pluck('users.id')))
            ->orderBy('name')->get()
            ->map(function (User $user) use ($positions, $sites) {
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
                        'place' => $this->place($sites, $p),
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

    /** How many people of each crew are online now: {"counts": {"3": 2}}. Refreshes the buttons in the crews list. */
    public function crews(): JsonResponse
    {
        abort_unless(Auth::user()->can('crews.view'), 403);

        return response()->json(['counts' => (object) self::onlineByCrew()]);
    }

    /** @return array<int, int> crew id => people online, for the crews and people the signed-in user may see */
    public static function onlineByCrew(): array
    {
        $me = Auth::user();

        return DB::table('crew_user')
            ->join('users', 'users.id', '=', 'crew_user.user_id')
            ->where('users.status', 'active')->where('users.role', '!=', User::ROLE_MASTER)
            ->when($me->ownsOnly('locations'), fn ($q) => $q->where('users.id', $me->id))
            ->whereIn('crew_user.crew_id', $me->limit(Crew::query(), 'crews')->select('crews.id'))
            ->whereExists(fn ($q) => $q->from('user_locations')
                ->whereColumn('user_locations.user_id', 'users.id')
                ->where('recorded_at', '>', now()->subMinutes(UserLocation::ONLINE_MINUTES)))
            ->groupBy('crew_user.crew_id')
            ->selectRaw('crew_user.crew_id, count(*) as online')
            ->pluck('online', 'crew_id')->map(fn ($n) => (int) $n)->all();
    }

    /** The crew asked for with ?crew=ID, if this user may see it. */
    protected function crew(Request $request): ?Crew
    {
        if (! $request->filled('crew')) {
            return null;
        }

        $crew = Crew::findOrFail($request->integer('crew'));
        abort_unless(Auth::user()->can('crews.view') && Auth::user()->canSee('crews', $crew), 404);

        return $crew;
    }

    /** Sites on the map that this user may see. */
    protected function sites(): Collection
    {
        if (! Auth::user()->can('sites.view')) {
            return new Collection;
        }

        return Auth::user()->limit(Site::query(), 'sites')->whereNotNull('latitude')->whereNotNull('longitude')->get(['id', 'name', 'latitude', 'longitude']);
    }

    /** "At Plant 1" inside the site radius, else the distance to the closest site: "1.2 km from Plant 1". */
    protected function place(Collection $sites, UserLocation $p): ?string
    {
        $near = $sites->map(fn ($s) => ['name' => $s->name, 'm' => ShiftClock::distanceMeters($p->latitude, $p->longitude, (float) $s->latitude, (float) $s->longitude)])
            ->sortBy('m')->first();

        return match (true) {
            $near === null => null,
            $near['m'] <= ShiftClock::SITE_RADIUS_METERS => 'At '.$near['name'],
            $near['m'] < 1000 => round($near['m']).' m from '.$near['name'],
            default => number_format($near['m'] / 1000, 1).' km from '.$near['name'],
        };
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
