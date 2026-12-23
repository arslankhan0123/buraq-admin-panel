<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Runsheet;
use App\Models\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Weekly runsheets: the tours to do at each site on each day of the week. */
class RunsheetController extends Controller
{
    public function index(Request $request): View
    {
        $runsheets = Auth::user()->limit(Runsheet::with('entries:id,runsheet_id,site_id')->withCount('entries'), 'runsheets')
            ->when($request->filled('q'), fn ($q) => $q->where('name', 'like', '%'.$request->string('q').'%'))
            ->latest()->paginate(10)->withQueryString();

        return view('admin.runsheets.index', ['runsheets' => $runsheets]);
    }

    public function show(Runsheet $runsheet): View
    {
        $this->guard($runsheet);

        return view('admin.runsheets.show', ['runsheet' => $runsheet->load('entries.site')]);
    }

    public function create(): View|RedirectResponse
    {
        if ($this->sites()->isEmpty()) {
            return redirect()->route('admin.sites.create')->with('warning', 'Add a site first, then plan its tours on a runsheet.');
        }

        return view('admin.runsheets.form', ['runsheet' => new Runsheet, 'sites' => $this->sites(), 'entries' => $this->oldEntries()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, $this->sites());

        DB::transaction(function () use ($data) {
            $sheet = Runsheet::create($data['sheet'] + ['created_by' => Auth::id()]);
            $this->syncEntries($sheet, $data['entries']);
        });

        return redirect()->route('admin.runsheets.index')->with('success', 'Runsheet added.');
    }

    public function edit(Runsheet $runsheet): View
    {
        $this->guard($runsheet);
        $runsheet->load('entries');

        return view('admin.runsheets.form', [
            'runsheet' => $runsheet,
            'sites' => $this->sites($runsheet),
            'entries' => $this->oldEntries() ?: $runsheet->entries->map(fn ($e) => [
                'id' => $e->id, 'day_of_week' => $e->day_of_week, 'site_id' => $e->site_id, 'tour_name' => $e->tour_name,
                'start_time' => substr((string) $e->start_time, 0, 5), 'end_time' => substr((string) $e->end_time, 0, 5),
            ])->values()->all(),
        ]);
    }

    public function update(Request $request, Runsheet $runsheet): RedirectResponse
    {
        $this->guard($runsheet);
        $data = $this->validated($request, $this->sites($runsheet));

        DB::transaction(function () use ($runsheet, $data) {
            $runsheet->update($data['sheet']);
            $this->syncEntries($runsheet, $data['entries']);
        });

        return redirect()->route('admin.runsheets.index')->with('success', 'Runsheet updated.');
    }

    public function destroy(Runsheet $runsheet): RedirectResponse
    {
        $this->guard($runsheet);
        $runsheet->delete();

        return redirect()->route('admin.runsheets.index')->with('success', 'Runsheet deleted.');
    }

    protected function guard(Runsheet $runsheet): void
    {
        abort_unless(Auth::user()->canSee('runsheets', $runsheet), 404);
    }

    /** Active sites this user may use (plus the ones this runsheet already uses). */
    protected function sites(?Runsheet $runsheet = null)
    {
        $used = $runsheet ? $runsheet->entries()->pluck('site_id')->all() : [];

        return Auth::user()->limit(Site::query(), 'sites')
            ->where(fn ($q) => $q->where('status', 'active')->orWhereIn('id', $used))
            ->orderBy('name')->get(['id', 'name']);
    }

    protected function oldEntries(): array
    {
        return array_values((array) old('entries', []));
    }

    /** @return array{sheet: array<string, mixed>, entries: list<array<string, mixed>>} */
    protected function validated(Request $request, $sites): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'entries' => ['required', 'array', 'min:1'],
            'entries.*.id' => ['nullable', 'integer'],
            'entries.*.day_of_week' => ['required', 'integer', 'between:1,7'],
            'entries.*.site_id' => ['required', 'integer', Rule::in($sites->pluck('id')->all())],
            'entries.*.tour_name' => ['required', 'string', 'max:150'],
            'entries.*.start_time' => ['nullable', 'date_format:H:i'],
            'entries.*.end_time' => ['nullable', 'date_format:H:i'],
        ];
        foreach (Runsheet::DAYS as $n => $day) {
            $rules["start_{$n}"] = ['required', 'date_format:H:i'];
            $rules["end_{$n}"] = ['required', 'date_format:H:i'];
        }

        $v = $request->validate($rules, [
            'entries.required' => 'Add at least one tour to the runsheet.',
            'entries.min' => 'Add at least one tour to the runsheet.',
            'entries.*.site_id.in' => 'Pick a site from the list for every tour.',
        ]);

        $times = [];
        foreach (Runsheet::DAYS as $n => $day) {
            $times[$n] = ['start' => $v["start_{$n}"], 'end' => $v["end_{$n}"]];
        }

        return [
            'sheet' => ['name' => trim($v['name']), 'notes' => filled($v['notes'] ?? null) ? trim($v['notes']) : null, 'day_times' => $times],
            'entries' => array_values($v['entries']),
        ];
    }

    /** Keeps the tours that are still there (same id), adds new ones and removes only those that were taken out. */
    protected function syncEntries(Runsheet $sheet, array $entries): void
    {
        $existing = $sheet->entries()->pluck('id')->all();
        $keep = collect($entries)->pluck('id')->filter()->map(fn ($i) => (int) $i)->intersect($existing)->all();
        $sheet->entries()->whereNotIn('id', $keep ?: [0])->delete();

        $sequence = [];
        foreach ($entries as $e) {
            $day = (int) $e['day_of_week'];
            $sequence[$day] = ($sequence[$day] ?? 0) + 1;
            $row = [
                'day_of_week' => $day, 'site_id' => (int) $e['site_id'], 'tour_name' => trim($e['tour_name']),
                'start_time' => $e['start_time'] ?? null ?: null, 'end_time' => $e['end_time'] ?? null ?: null, 'sequence' => $sequence[$day],
            ];
            if (! empty($e['id']) && in_array((int) $e['id'], $keep, true)) {
                $sheet->entries()->whereKey((int) $e['id'])->update($row);
            } else {
                $sheet->entries()->create($row);
            }
        }
    }
}
