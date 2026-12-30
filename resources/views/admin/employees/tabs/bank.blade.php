@php
    $status = \App\Support\ProfileForm::bankStatus($profile);
    $editing = $status === null || $errors->any();
    $taxDone = $templates->filter(fn ($t) => $submitted->has($t->id))->count();
@endphp
<form method="POST" action="{{ $saveUrl }}" enctype="multipart/form-data" class="card pp-card" id="bank-form">
    @csrf @method('PUT')
    <h3>Payroll &amp; banking <span class="badge badge-muted no-dot"><x-icon name="lock" /> Payroll access only</span></h3>
    <div class="pp-note"><x-icon name="info" /> Sensitive details are masked. Changes require verification.</div>
    <fieldset id="bank-fields" @disabled(! $editing)>
        <div class="form-grid">
            @include('admin.employees._field', ['name' => 'payment_method'])
            @include('admin.employees._field', ['name' => 'account_holder'])
            @include('admin.employees._field', ['name' => 'bank_name'])
            <div class="field">
                <label>Verification status</label>
                <div class="pp-status">
                    @if ($status === 'verified')
                        <span class="badge badge-success">Verified</span><small class="dim">{{ $profile->bank_verified_at->format('M j, Y') }}</small>
                    @elseif ($status === 'pending')
                        <span class="badge badge-warning">Pending verification</span>
                    @else
                        <span class="badge badge-muted">No bank details</span>
                    @endif
                </div>
            </div>
            @foreach (['institution_number', 'transit_number', 'account_number', 'sin', 'interac_email', 'bank_address'] as $k)
                @include('admin.employees._field', ['name' => $k])
            @endforeach
        </div>
        <p class="hint" id="bank-hint" @if (! $editing || $status === null) hidden @endif>Masked boxes left empty keep their current value.</p>
        <h3 class="pp-sub">Supporting document</h3>
        <div class="pp-doc">
            @if ($profile->void_cheque_file)
                <a href="{{ route('admin.users.profile.file', [$person, 'void_cheque_file']) }}" target="_blank" rel="noopener"><x-icon name="pdf" /> Void cheque.{{ pathinfo($profile->void_cheque_file, PATHINFO_EXTENSION) }}</a>
            @else
                <span class="dim">No void cheque yet.</span>
            @endif
        </div>
        <div id="bank-file" @if (! $editing) hidden @endif>
            <div class="field" style="margin-top:12px"><label for="pf_void">{{ $profile->void_cheque_file ? 'Replace document' : 'Upload void cheque' }}</label>
                <input id="pf_void" name="void_cheque_file" type="file" class="input" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx">
                @error('void_cheque_file')<span class="error">{{ $message }}</span>@enderror
            </div>
        </div>
    </fieldset>
    <div class="pp-actions">
        <button class="btn btn-primary" id="bank-save" @if (! $editing) hidden @endif>Save for verification</button>
        @if (! $editing)<button type="button" class="btn btn-primary" id="bank-edit">Request banking update</button>@endif
        <a href="{{ $tabUrl('bank') }}" class="btn" id="bank-cancel" @if (! $editing || $status === null) hidden @endif>Cancel</a>
        @if ($status === 'pending' && ! $editing)<button type="submit" form="verify-form" class="btn" id="bank-verify"><x-icon name="check" /> Mark verified</button>@endif
        <a href="{{ $tabUrl('history', ['section' => 'bank']) }}" class="btn"><x-icon name="history" /> View change log</a>
    </div>
</form>
<form id="verify-form" method="POST" action="{{ route('admin.users.profile.bank.verify', $person) }}" data-confirm="Have you checked these bank details with the employee or the void cheque?">@csrf</form>
<script>
(function () {
    var edit = document.getElementById('bank-edit');
    if (!edit) return;
    edit.addEventListener('click', function () {
        document.getElementById('bank-fields').disabled = false;
        ['bank-save', 'bank-cancel', 'bank-file', 'bank-hint'].forEach(function (id) { document.getElementById(id).hidden = false; });
        ['bank-edit', 'bank-verify'].forEach(function (id) { var el = document.getElementById(id); if (el) el.hidden = true; });
        document.getElementById('pf_payment_method').focus();
    });
})();
</script>

<div class="pp-two">
    <section class="card pp-card" id="payslips">
        <h3>Pay slips <span class="badge badge-muted no-dot">{{ $paySlips->count() }}</span></h3>
        <form method="POST" action="{{ route('admin.users.profile.payslips.store', $person) }}" enctype="multipart/form-data" class="pf-inline">
            @csrf
            <select name="month" class="select" aria-label="Month">@foreach ($months as $n => $m)<option value="{{ $n }}" @selected(old('month', now()->month) == $n)>{{ $m }}</option>@endforeach</select>
            <input name="year" type="number" class="input" aria-label="Year" value="{{ old('year', now()->year) }}" min="2000" max="2100" style="max-width:100px">
            <input name="file" type="file" class="input pf-full" aria-label="Pay slip file" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx">
            <button class="btn btn-sm"><x-icon name="upload" /> Upload pay slip</button>
        </form>
        @foreach (['month', 'year', 'file'] as $f)@error($f)<span class="error">{{ $message }}</span>@enderror @endforeach
        @forelse ($paySlips as $slip)
            <div class="pf-row">
                <div><strong>{{ $slip->periodLabel() }}</strong><small>Uploaded {{ $slip->created_at->format('j M Y') }}@if ($slip->original_name) · {{ $slip->original_name }}@endif</small></div>
                <div class="actions">
                    <a href="{{ route('admin.users.profile.payslips.show', [$person, $slip]) }}" class="btn btn-sm btn-icon" title="Download"><x-icon name="download" /></a>
                    <form method="POST" action="{{ route('admin.users.profile.payslips.destroy', [$person, $slip]) }}" data-confirm="Delete the {{ $slip->periodLabel() }} pay slip?">@csrf @method('DELETE')<button class="btn btn-sm btn-icon btn-danger" title="Delete"><x-icon name="trash" /></button></form>
                </div>
            </div>
        @empty
            <p class="dim pf-empty">No pay slips yet.</p>
        @endforelse
    </section>

    <section class="card pp-card" id="tax">
        <h3>Tax documents <span class="badge badge-muted no-dot">{{ $taxDone }} / {{ $templates->count() }}</span></h3>
        @forelse ($templates as $tpl)
            @php $sub = $submitted->get($tpl->id); @endphp
            <div class="pf-row pf-row-wrap">
                <div><strong>{{ $tpl->type }}</strong><small>{{ $sub ? 'Received '.$sub->updated_at->format('j M Y') : 'Required' }}</small></div>
                <div class="actions">
                    @if ($tpl->file_path)<a href="{{ route('admin.users.profile.tax.template', [$person, $tpl]) }}" class="btn btn-sm"><x-icon name="download" /> Template</a>@endif
                    @if ($sub)
                        <a href="{{ route('admin.users.profile.tax.show', [$person, $tpl]) }}" class="btn btn-sm"><x-icon name="download" /> Filled form</a>
                        <form method="POST" action="{{ route('admin.users.profile.tax.destroy', [$person, $tpl]) }}" data-confirm="Remove this document?">@csrf @method('DELETE')<button class="btn btn-sm btn-icon btn-danger" title="Remove"><x-icon name="trash" /></button></form>
                    @endif
                </div>
                <form method="POST" action="{{ route('admin.users.profile.tax.store', [$person, $tpl]) }}" enctype="multipart/form-data" class="pf-inline pf-full">
                    @csrf
                    <input name="file" type="file" class="input" aria-label="{{ $tpl->type }} file" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx">
                    <button class="btn btn-sm"><x-icon name="upload" /> {{ $sub ? 'Replace' : 'Upload' }}</button>
                </form>
            </div>
        @empty
            <p class="dim pf-empty">No tax documents set up. @can('settings.hr')<a href="{{ route('admin.settings.hr') }}">Add one</a>@endcan</p>
        @endforelse
    </section>
</div>
