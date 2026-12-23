<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Crew;
use App\Models\CrewSchedule;
use App\Models\CrewShift;
use App\Models\Runsheet;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The weekly shifts of a crew: for every day, which runsheet the crew works and from when to when. */
class CrewShiftController extends Controller
{
    /** The schedule of one week as JSON (used by the shifts window when the week changes). */
    public function show(Request $request, Crew $crew): JsonResponse
    {
        $this->guard($crew);
        $week = $this->week($request->input('week'));
        $this->weekAllowed($week);
        $schedule = CrewSchedule::where(['crew_id' => $crew->id, 'week_start_date' => $week->toDateString()])->first();

        return response()->json([
            'week_start_date' => $week->toDateString(),
            'notes' => $schedule?->notes,
            'shifts' => $schedule ? $this->visibleShifts($schedule)->get()->map(fn ($s) => [
                'id' => $s->id, 'type' => $s->type, 'runsheet_id' => $s->runsheet_id, 'date' => $s->date->toDateString(),
                'shift_name' => $s->shift_name, 'start_time' => substr((string) $s->start_time, 0, 5), 'end_time' => substr((string) $s->end_time, 0, 5),
            ])->values() : [],
        ]);
    }

    public function update(Request $request, Crew $crew): RedirectResponse
    {
        $this->guard($crew);
        $week = $this->week($request->input('week_start_date'));
        $this->weekAllowed($week);

        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:2000'],
            'shifts' => ['nullable', 'array'],
            'shifts.*.id' => ['nullable', 'integer'],
            'shifts.*.type' => ['required', Rule::in(['runsheet'])],
            'shifts.*.date' => ['required', 'date_format:Y-m-d'],
            'shifts.*.runsheet_id' => ['required', 'integer', Rule::in($this->runsheets()->pluck('id')->all())],
            'shifts.*.shift_name' => ['nullable', 'string', 'max:150'],
            'shifts.*.start_time' => ['required', 'date_format:H:i'],
            'shifts.*.end_time' => ['required', 'date_format:H:i'],
        ], [
            'shifts.*.runsheet_id.required' => 'Select a runsheet for every shift.',
            'shifts.*.runsheet_id.in' => 'Select a runsheet from the list for every shift.',
        ]);

        $shifts = array_values($data['shifts'] ?? []);
        foreach ($shifts as $s) {
            if (! Carbon::parse($s['date'])->betweenIncluded($week, $week->copy()->addDays(6))) {
                throw ValidationException::withMessages(['shifts' => 'A shift is outside the week you are editing.']);
            }
        }

        $this->authorizeChanges($crew, $week, $data, $shifts);

        DB::transaction(function () use ($crew, $week, $data, $shifts) {
            $schedule = CrewSchedule::firstOrCreate(['crew_id' => $crew->id, 'week_start_date' => $week->toDateString()]);
            $schedule->update(['notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null]);

            // Only shifts this user is allowed to see can be changed or removed.
            $existing = $this->visibleShifts($schedule)->pluck('id')->all();
            $keep = collect($shifts)->pluck('id')->filter()->map(fn ($i) => (int) $i)->intersect($existing)->all();
            $this->visibleShifts($schedule)->whereNotIn('id', $keep ?: [0])->delete();

            foreach ($shifts as $s) {
                $row = [
                    'type' => 'runsheet', 'site_id' => null, 'runsheet_id' => (int) $s['runsheet_id'], 'date' => $s['date'],
                    'shift_name' => filled($s['shift_name'] ?? null) ? trim($s['shift_name']) : 'Regular Shift',
                    'start_time' => $s['start_time'], 'end_time' => $s['end_time'],
                ];
                if (! empty($s['id']) && in_array((int) $s['id'], $keep, true)) {
                    $this->visibleShifts($schedule)->whereKey((int) $s['id'])->update($row);
                } else {
                    $schedule->shifts()->create($row + ['created_by' => Auth::id()]);
                }
            }
        });

        return redirect()->route('admin.crews.index')->with('success', 'Shifts saved for '.$crew->title.' ('.$week->format('d M').' – '.$week->copy()->addDays(6)->format('d M Y').').');
    }

    /** New shifts need "Add", changed ones "Edit" (notes too), removed ones "Delete". */
    protected function authorizeChanges(Crew $crew, Carbon $week, array $data, array $shifts): void
    {
        $user = Auth::user();
        $schedule = CrewSchedule::where(['crew_id' => $crew->id, 'week_start_date' => $week->toDateString()])->first();
        $current = $schedule ? $this->visibleShifts($schedule)->get()->keyBy('id') : collect();
        $sent = collect($shifts)->filter(fn ($s) => ! empty($s['id']) && $current->has((int) $s['id']))->keyBy(fn ($s) => (int) $s['id']);

        $added = count($shifts) - $sent->count();
        $removed = $current->keys()->diff($sent->keys())->count();
        $changed = $sent->contains(function ($s, $id) use ($current) {
            $c = $current[$id];

            return $c->runsheet_id !== (int) $s['runsheet_id'] || $c->date->toDateString() !== $s['date']
                || substr((string) $c->start_time, 0, 5) !== $s['start_time'] || substr((string) $c->end_time, 0, 5) !== $s['end_time']
                || (filled($s['shift_name'] ?? null) && trim($s['shift_name']) !== $c->shift_name);
        });
        $notesChanged = trim((string) ($data['notes'] ?? '')) !== trim((string) $schedule?->notes);

        abort_if($added > 0 && ! $user->can('shifts.create'), 403, 'You are not allowed to add shifts.');
        abort_if(($changed || $notesChanged) && ! $user->can('shifts.edit'), 403, 'You are not allowed to edit shifts.');
        abort_if($removed > 0 && ! $user->can('shifts.delete'), 403, 'You are not allowed to delete shifts.');
    }

    /** The schedule's shifts within the signed-in user's data scope, in display order. */
    protected function visibleShifts(CrewSchedule $schedule)
    {
        return Auth::user()->limit(CrewShift::query(), 'shifts')->where('crew_schedule_id', $schedule->id)
            ->orderBy('date')->orderBy('start_time')->orderBy('id');
    }

    protected function guard(Crew $crew): void
    {
        abort_unless(Auth::user()->canSee('crews', $crew), 404);
    }

    /** The week must lie within how far back / ahead this user may go from the current week. */
    protected function weekAllowed(Carbon $week): void
    {
        $limits = Auth::user()->shiftWeeks();
        $offset = (int) round(now()->startOfWeek(Carbon::MONDAY)->startOfDay()->diffInDays($week, false) / 7);

        abort_if($offset < 0 && $limits['prev'] !== null && -$offset > $limits['prev'], 403, 'You are not allowed to manage shifts of that week.');
        abort_if($offset > 0 && $limits['next'] !== null && $offset > $limits['next'], 403, 'You are not allowed to manage shifts of that week.');
    }

    protected function week(?string $date): Carbon
    {
        try {
            return ($date ? Carbon::parse($date) : now())->startOfWeek(Carbon::MONDAY)->startOfDay();
        } catch (\Throwable) {
            return now()->startOfWeek(Carbon::MONDAY)->startOfDay();
        }
    }

    /** Runsheets this user may pick. */
    public static function visibleRunsheets()
    {
        return Auth::user()->limit(Runsheet::query(), 'runsheets')->orderBy('name')->get(['id', 'name', 'day_times']);
    }

    protected function runsheets()
    {
        return self::visibleRunsheets();
    }
}
