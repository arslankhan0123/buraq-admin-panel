@extends('layouts.app')
@section('title', 'Adjust attendance')
@section('content')
@php $s = $attendance->shift; @endphp
<div class="page-head">
    <div>
        <div class="breadcrumb"><a href="{{ route('admin.attendance.index') }}">Attendance</a> / <span>Adjust</span></div>
        <h1>Adjust hours</h1>
        <p>{{ $attendance->user->name }} · {{ $s->shift_name }} · {{ $s->startAt()->format('d M, h:i A') }} → {{ $s->endAt()->format('d M, h:i A') }}</p>
    </div>
</div>
<form method="POST" action="{{ route('admin.attendance.update', $attendance) }}" class="card">
    @csrf @method('PUT')
    <div class="card-body form-grid wide">
        <div class="field span-2">
            <label>Recorded</label>
            <div class="muted">In {{ $attendance->clock_in_at->format('d M, h:i A') }} · Out {{ $attendance->clock_out_at?->format('d M, h:i A') ?? 'not clocked out yet' }} @if ($attendance->clock_out_at)· worked {{ \App\Models\ShiftAttendance::minutesLabel($attendance->workedMinutes()) }}@endif</div>
        </div>
        <x-field name="manual_adjustment" type="number" label="Adjustment (minutes)" :value="old('manual_adjustment', $attendance->manual_adjustment)" required hint="Add minutes (30) or take them off with a minus (-15). Counted on top of the recorded time." />
        <x-field name="admin_note" label="Note" :value="old('admin_note', $attendance->admin_note)" span />
    </div>
    <div class="card-body form-actions" style="border-top:1px solid var(--border)">
        <a href="{{ route('admin.attendance.index') }}" class="btn btn-ghost">Cancel</a>
        <button class="btn btn-primary"><x-icon name="check" /> Save</button>
    </div>
</form>
@endsection
