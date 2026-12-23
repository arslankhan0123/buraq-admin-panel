<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Crew;
use App\Models\ShiftAttendance;
use App\Models\User;
use App\Support\AttendanceReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Attendance of crew shifts: who clocked in and out, and the hours worked (day and night shifts apart). */
class AttendanceController extends Controller
{
    public function index(Request $request): View
    {
        [$from, $to, $range] = AttendanceReport::period($request->input('range'), $request->input('from'), $request->input('to'));
        // With "Only my own attendance" the page is always about the signed-in user, whatever the URL asks for
        $ownOnly = Auth::user()->ownsOnly('attendance');
        $userId = $ownOnly ? Auth::id() : ($request->integer('user_id') ?: null);
        $crewId = $ownOnly ? null : ($request->integer('crew_id') ?: null);

        return view('admin.attendance.index', [
            'from' => $from, 'to' => $to, 'range' => $range,
            'summary' => AttendanceReport::summary($from, $to, $userId, $crewId),
            'records' => AttendanceReport::records($from, $to, $userId, $crewId, $request->input('status'))->paginate(30)->withQueryString(),
            'ownOnly' => $ownOnly,
            'users' => $ownOnly ? collect() : User::whereHas('crew')->orderBy('name')->get(['id', 'name']),
            'crews' => $ownOnly ? collect() : Crew::orderBy('title')->get(['id', 'title']),
        ]);
    }

    /** The clock-in / clock-out selfie, shown to staff who may view attendance. */
    public function image(ShiftAttendance $attendance, string $which): StreamedResponse
    {
        $this->guard($attendance);
        $path = $which === 'out' ? $attendance->clock_out_image : $attendance->clock_in_image;
        abort_unless(in_array($which, ['in', 'out'], true) && $path && Storage::exists($path), 404);

        return Storage::response($path);
    }

    public function edit(ShiftAttendance $attendance): View
    {
        $this->guard($attendance);
        return view('admin.attendance.edit', ['attendance' => $attendance->load(['user', 'shift.schedule.crew', 'shift.runsheet'])]);
    }

    public function update(Request $request, ShiftAttendance $attendance): RedirectResponse
    {
        $this->guard($attendance);
        $data = $request->validate([
            'manual_adjustment' => ['required', 'integer', 'between:-1440,1440'],
            'admin_note' => ['nullable', 'string', 'max:1000'],
        ]);
        $attendance->update(['manual_adjustment' => $data['manual_adjustment'], 'admin_note' => filled($data['admin_note'] ?? null) ? trim($data['admin_note']) : null]);

        return redirect()->route('admin.attendance.index')->with('success', 'Attendance adjusted.');
    }

    public function destroy(ShiftAttendance $attendance): RedirectResponse
    {
        $this->guard($attendance);
        Storage::delete(array_filter([$attendance->clock_in_image, $attendance->clock_out_image]));
        $attendance->delete();

        return back()->with('success', 'Attendance record deleted.');
    }

    protected function guard(ShiftAttendance $attendance): void
    {
        abort_unless(Auth::user()->canSee('attendance', $attendance), 404);
    }
}
