<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Crew;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Crews: a titled group of users. A user can be in one crew only. */
class CrewController extends Controller
{
    public function index(Request $request): View
    {
        $crews = Auth::user()->limit(Crew::withCount('users')->with(['users' => fn ($q) => $q->orderBy('name')->limit(4)]), 'crews')
            ->when($request->filled('q'), fn ($q) => $q->where('title', 'like', '%'.$request->string('q').'%'))
            // ?shifts=<crew id> opens that crew's shifts window, so the crew has to be on the first page
            ->when($request->integer('shifts'), fn ($q, $id) => $q->orderByRaw('crews.id = ? desc', [$id]))
            ->latest()->paginate(10)->withQueryString();

        return view('admin.crews.index', [
            'crews' => $crews,
            'online' => Auth::user()->can('locations.view') ? LocationController::onlineByCrew() : [],
            'weekLimits' => Auth::user()->shiftWeeks(),
            'runsheets' => Auth::user()->can('shifts.view') ? CrewShiftController::visibleRunsheets()->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'day_times' => $r->day_times ?: new \stdClass])->values() : collect(),
        ]);
    }

    public function show(Crew $crew): View
    {
        $this->guard($crew);

        return view('admin.crews.show', ['crew' => $crew->load(['users' => fn ($q) => $q->orderBy('name')])]);
    }

    public function create(): View
    {
        return view('admin.crews.form', ['crew' => new Crew, 'people' => $this->people(), 'taken' => $this->taken(null), 'selected' => []]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$data, $ids] = $this->validated($request, null);

        DB::transaction(function () use ($data, $ids) {
            Crew::create($data + ['created_by' => Auth::id()])->users()->sync($ids);
        });

        return redirect()->route('admin.crews.index')->with('success', 'Crew added.');
    }

    public function edit(Crew $crew): View
    {
        $this->guard($crew);

        return view('admin.crews.form', [
            'crew' => $crew, 'people' => $this->people(), 'taken' => $this->taken($crew),
            'selected' => old('users', $crew->users()->pluck('users.id')->all()),
        ]);
    }

    public function update(Request $request, Crew $crew): RedirectResponse
    {
        $this->guard($crew);
        [$data, $ids] = $this->validated($request, $crew);

        DB::transaction(function () use ($crew, $data, $ids) {
            $crew->update($data);
            $crew->users()->sync($ids);
        });

        return redirect()->route('admin.crews.index')->with('success', 'Crew updated.');
    }

    public function destroy(Crew $crew): RedirectResponse
    {
        $this->guard($crew);
        $crew->delete();

        return redirect()->route('admin.crews.index')->with('success', 'Crew deleted. Its users are free to join another crew.');
    }

    protected function guard(Crew $crew): void
    {
        abort_unless(Auth::user()->canSee('crews', $crew), 404);
    }

    /** Users who can be put in a crew (master admins never; "own data" users only their people). */
    protected function people()
    {
        return Auth::user()->limit(User::query(), 'users')->orderBy('name')->get()->reject(fn ($u) => $u->isMasterAdmin())->values();
    }

    /** @return array<int, string> user id => title of the crew they are already in (other than $except) */
    protected function taken(?Crew $except): array
    {
        return DB::table('crew_user')->join('crews', 'crews.id', '=', 'crew_user.crew_id')
            ->when($except, fn ($q) => $q->where('crews.id', '!=', $except->id))
            ->pluck('crews.title', 'crew_user.user_id')->all();
    }

    /** @return array{0: array{title: string, description: ?string}, 1: list<int>} */
    protected function validated(Request $request, ?Crew $crew): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'users' => ['nullable', 'array'],
            'users.*' => ['integer'],
        ]);

        $ids = collect($data['users'] ?? [])->map(fn ($i) => (int) $i)->unique()->values();
        $allowed = $this->people()->pluck('id');
        $taken = $this->taken($crew);
        $names = User::whereIn('id', $ids)->pluck('name', 'id');

        $errors = [];
        foreach ($ids as $id) {
            if (! $allowed->contains($id)) {
                $errors[] = 'One of the selected users cannot be added to a crew.';
            } elseif (isset($taken[$id])) {
                $errors[] = ($names[$id] ?? 'This user').' is already assigned to “'.$taken[$id].'”. Remove them from that crew first.';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages(['users' => array_values(array_unique($errors))]);
        }

        return [['title' => trim($data['title']), 'description' => filled($data['description'] ?? null) ? trim($data['description']) : null], $ids->all()];
    }
}
