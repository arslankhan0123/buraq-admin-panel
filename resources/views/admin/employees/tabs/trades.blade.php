<form method="POST" action="{{ $saveUrl }}" id="trades-form">@csrf @method('PUT')</form>
<section class="card pp-card">
        <h3>Trade &amp; experience</h3>
        <div class="form-grid" data-form="trades-form">
            @foreach (['primary_trade', 'trade_level', 'skills', 'experience_years'] as $k)
                @include('admin.employees._field', ['name' => $k])
            @endforeach
        </div>
    </section>

<section class="card pp-card" id="certificates">
    <div class="pp-line"><h3>Training &amp; certificates</h3><button type="button" class="btn btn-primary" data-dialog="cert-dialog"><x-icon name="plus" /> Add certificate</button></div>
    @if ($certificates->isEmpty())
        <p class="dim pf-empty">No certificates yet. Add one here, or the employee can send one from the app.</p>
    @else
        <div class="table-wrap pp-table">
            <table class="table">
                <thead><tr><th>Certificate</th><th>Issued</th><th>Expiry</th><th>Verification</th><th>Document</th><th></th></tr></thead>
                <tbody>
                @foreach ($certificates as $c)
                    <tr>
                        <td><strong>{{ $c->name }}</strong></td>
                        <td>{{ $c->issued_on?->format('M j, Y') ?? '—' }}</td>
                        <td>{{ $c->expires_on?->format('M j, Y') ?? 'No expiry' }}</td>
                        <td><span class="badge {{ $c->badge() }}">{{ $c->statusLabel() }}</span></td>
                        <td>@if ($c->file_path)<a class="pp-link" href="{{ route('admin.users.profile.certificates.show', [$person, $c]) }}" target="_blank" rel="noopener"><x-icon name="pdf" /> {{ $c->status === 'pending' ? 'Review' : 'View' }} {{ strtoupper(pathinfo($c->file_path, PATHINFO_EXTENSION)) }}</a>@else<span class="dim">No file</span>@endif</td>
                        <td>
                            <div class="actions">
                                @foreach ($c->status === 'pending' ? ['verified' => 'Verify', 'rejected' => 'Reject'] : ['pending' => 'Undo'] as $to => $action)
                                    <form method="POST" action="{{ route('admin.users.profile.certificates.review', [$person, $c]) }}">@csrf @method('PUT')<input type="hidden" name="status" value="{{ $to }}"><button class="btn btn-sm">{{ $action }}</button></form>
                                @endforeach
                                <form method="POST" action="{{ route('admin.users.profile.certificates.destroy', [$person, $c]) }}" data-confirm="Delete the certificate {{ $c->name }}?">@csrf @method('DELETE')<button class="btn btn-sm btn-icon btn-danger" title="Delete"><x-icon name="trash" /></button></form>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>

<section class="card pp-card">
    <h3>Site approvals</h3>
    <div class="form-grid" data-form="trades-form">
        @foreach (['project_site_id', 'equipment_authorization', 'site_orientation', 'approved_by'] as $k)
            @include('admin.employees._field', ['name' => $k])
        @endforeach
    </div>
</section>

<div class="pp-actions pp-actions-out">
    <button class="btn btn-primary" form="trades-form">Save changes</button>
    <a href="{{ $tabUrl('trades') }}" class="btn">Cancel</a>
</div>

<section class="card pp-card" id="quiz">
    <h3>Orientation quiz attempts <span class="badge badge-muted no-dot">{{ $attempts->count() }}</span></h3>
    @forelse ($attempts as $a)
        <div class="pf-row">
            <div><strong>{{ $a->title }}</strong><small>{{ $a->attempted_at->format('j M Y, g:i A') }}@if ($a->notes) · {{ $a->notes }}@endif</small></div>
            <div class="actions">
                @if ($a->score !== null)<span class="badge badge-muted no-dot">Score: {{ $a->score }}%</span>@endif
                <span class="badge {{ $a->passed ? 'badge-success' : 'badge-danger' }}">{{ $a->passed ? 'Passed' : 'Failed' }}</span>
                <form method="POST" action="{{ route('admin.users.profile.attempts.destroy', [$person, $a]) }}" data-confirm="Delete this attempt?">@csrf @method('DELETE')<button class="btn btn-sm btn-icon btn-danger" title="Delete"><x-icon name="trash" /></button></form>
            </div>
        </div>
    @empty
        <p class="dim pf-empty">No attempts recorded yet.</p>
    @endforelse
    <details class="pp-more">
        <summary>Add an attempt <x-icon name="chevron-down" /></summary>
        <form method="POST" action="{{ route('admin.users.profile.attempts.store', $person) }}" class="form-grid">
            @csrf
            <x-field name="title" id="at_title" label="Orientation / quiz name" :value="null" required />
            <x-field name="score" id="at_score" type="number" label="Score (%)" :value="null" min="0" max="100" />
            <x-field name="result" id="at_result" label="Result" :options="['passed' => 'Passed', 'failed' => 'Failed']" value="passed" />
            <x-field name="attempted_at" id="at_date" type="datetime-local" label="Date" :value="now()->format('Y-m-d\TH:i')" />
            <x-field name="notes" id="at_notes" label="Notes" :value="null" span />
            <div class="pf-actions span-2"><button class="btn btn-sm"><x-icon name="plus" /> Add attempt</button></div>
        </form>
    </details>
</section>

<dialog class="pp-dialog" id="cert-dialog" @if ($errors->certificate->any()) data-open @endif>
    <form method="POST" action="{{ route('admin.users.profile.certificates.store', $person) }}" enctype="multipart/form-data">
        @csrf
        <div class="pp-line"><h3>Add certificate</h3><button type="button" class="btn btn-icon btn-ghost" data-dialog-close aria-label="Close"><x-icon name="x" /></button></div>
        <div class="form-grid">
            <x-field name="name" id="c_name" label="Certificate" placeholder="For example Fall Protection" :value="null" required span />
            <x-field name="issued_on" id="c_issued" type="date" label="Issued" :value="null" />
            <x-field name="expires_on" id="c_expires" type="date" label="Expiry" hint="Leave empty when it does not expire." :value="null" />
            <div class="field span-2"><label for="c_file">Document (PDF or photo, up to 10 MB)</label><input id="c_file" name="file" type="file" class="input" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx"></div>
        </div>
        @foreach ($errors->certificate->all() as $m)<span class="error">{{ $m }}</span>@endforeach
        <div class="pp-actions"><button class="btn btn-primary">Add certificate</button><button type="button" class="btn" data-dialog-close>Cancel</button></div>
    </form>
</dialog>
<script>
// The certificates in between have their own forms, so these inputs are tied to the main form by its id.
document.querySelectorAll('[data-form]').forEach(function (box) {
    box.querySelectorAll('input[name], select[name], textarea[name]').forEach(function (el) { el.setAttribute('form', box.dataset.form); });
});
</script>
