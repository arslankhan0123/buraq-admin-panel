<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CrewShift;
use App\Models\ShiftAttendance;
use App\Support\ApiResponse;
use App\Support\LocationRecorder;
use App\Support\ShiftClock;
use App\Support\ShiftPresenter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Clock in / clock out of a shift of the signed-in user's crew, with a photo and the place. */
class AttendanceController extends Controller
{
    public function clockIn(Request $request): JsonResponse
    {
        $data = $this->validated($request, 'clock in');
        $user = $request->user();
        $shift = $this->shift($request, (int) $data['shift_id']);
        if (! $shift) {
            return ApiResponse::error('This shift does not belong to your crew.', 'not_your_shift', 403);
        }

        $now = now()->setTimezone(config('app.timezone'));

        $existing = ShiftAttendance::where(['crew_shift_id' => $shift->id, 'user_id' => $user->id])->first();
        if ($existing) {
            return $existing->clock_out_at
                ? ApiResponse::error('You have already completed this shift.', 'already_completed', 422)
                : ApiResponse::error('You are already clocked in for this shift.', 'already_clocked_in', 422);
        }

        if ($problem = ShiftClock::clockInProblem($shift, $now)) {
            return ApiResponse::error($problem[1], $problem[0], 422);
        }

        if ($problem = ShiftClock::locationProblem($shift, (float) $data['latitude'], (float) $data['longitude'], 'clock in')) {
            return ApiResponse::error($problem[1], $problem[0], 422);
        }

        $image = $request->file('image')->store("attendance/{$user->id}/in");

        try {
            $attendance = ShiftAttendance::create([
                'crew_shift_id' => $shift->id, 'user_id' => $user->id, 'clock_in_at' => $now,
                'clock_in_latitude' => $data['latitude'], 'clock_in_longitude' => $data['longitude'], 'clock_in_image' => $image, 'status' => 'active',
            ]);
        } catch (UniqueConstraintViolationException) {
            Storage::delete($image);

            return ApiResponse::error('You are already clocked in for this shift.', 'already_clocked_in', 422);
        }

        LocationRecorder::save($user->id, [['latitude' => $data['latitude'], 'longitude' => $data['longitude']]], $now);

        return $this->done('Clock-in successful.', $shift, $attendance, $now);
    }

    public function clockOut(Request $request): JsonResponse
    {
        $data = $this->validated($request, 'clock out');
        $user = $request->user();
        $shift = $this->shift($request, (int) $data['shift_id']);
        if (! $shift) {
            return ApiResponse::error('This shift does not belong to your crew.', 'not_your_shift', 403);
        }

        $attendance = ShiftAttendance::where(['crew_shift_id' => $shift->id, 'user_id' => $user->id])->first();
        if (! $attendance) {
            return ApiResponse::error('You have not clocked in for this shift yet.', 'not_clocked_in', 422);
        }
        if ($attendance->clock_out_at) {
            return ApiResponse::error('You have already clocked out of this shift.', 'already_completed', 422);
        }

        if ($problem = ShiftClock::locationProblem($shift, (float) $data['latitude'], (float) $data['longitude'], 'clock out')) {
            return ApiResponse::error($problem[1], $problem[0], 422);
        }

        $now = now()->setTimezone(config('app.timezone'));
        $image = $request->file('image')->store("attendance/{$user->id}/out");

        $attendance->update([
            'clock_out_at' => $now, 'clock_out_latitude' => $data['latitude'], 'clock_out_longitude' => $data['longitude'],
            'clock_out_image' => $image, 'status' => 'completed',
        ]);

        LocationRecorder::save($user->id, [['latitude' => $data['latitude'], 'longitude' => $data['longitude']]], $now);

        return $this->done('Clock-out successful.', $shift, $attendance, $now);
    }

    protected function validated(Request $request, string $action): array
    {
        return $request->validate([
            'shift_id' => ['required', 'integer'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
        ], [
            'image.required' => 'Take a photo to '.$action.'.',
        ]);
    }

    /** The shift, only when it belongs to the crew of the signed-in user. */
    protected function shift(Request $request, int $id): ?CrewShift
    {
        $uid = $request->user()->id;

        return CrewShift::whereKey($id)
            ->whereHas('schedule.crew.users', fn ($q) => $q->whereKey($uid))
            ->with(['site', 'runsheet.entries.site', 'attendances' => fn ($q) => $q->where('user_id', $uid)])
            ->first();
    }

    protected function done(string $message, CrewShift $shift, ShiftAttendance $attendance, $now): JsonResponse
    {
        $shift->load(['attendances' => fn ($q) => $q->where('user_id', $attendance->user_id)]);

        return ApiResponse::success($message, [
            'attendance' => [
                'id' => $attendance->id, 'shift_id' => $shift->id, 'status' => $attendance->status,
                'clock_in_at' => $attendance->clock_in_at->toIso8601String(), 'clock_out_at' => $attendance->clock_out_at?->toIso8601String(),
                'worked_minutes' => $attendance->clock_out_at ? $attendance->workedMinutes() : null,
                'has_clock_in_image' => (bool) $attendance->clock_in_image, 'has_clock_out_image' => (bool) $attendance->clock_out_image,
            ],
            'shift' => ShiftPresenter::present($shift, $now, $attendance->user_id),
        ]);
    }
}
