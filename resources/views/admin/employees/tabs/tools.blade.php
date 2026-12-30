@php $unsigned = $out->whereNull('acknowledged_at')->count(); @endphp
<section class="card pp-card">
    <div class="pp-line"><h3>Issued tools &amp; protective equipment</h3><button type="button" class="btn btn-primary" data-dialog="item-dialog"><x-icon name="plus" /> Issue item</button></div>
    @if ($out->isEmpty())
        <p class="dim pf-empty">Nothing is issued right now.</p>
    @else
        <div class="table-wrap pp-table">
            <table class="table">
                <thead><tr><th>Item</th><th>Asset ID</th><th>Issued</th><th>Condition</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                @foreach ($out as $i)
                    <tr>
                        <td><strong>{{ $i->name }}</strong></td><td>{{ $i->asset_id ?? '—' }}</td><td>{{ $i->issued_on->format('M j, Y') }}</td><td>{{ $i->condition ?? '—' }}</td>
                        <td><span class="badge badge-success no-dot">Issued</span></td>
                        <td><button type="button" class="btn btn-sm" data-dialog="return-dialog" data-title="Return {{ $i->name }}{{ $i->asset_id ? ' ('.$i->asset_id.')' : '' }}" data-action="{{ route('admin.users.profile.items.return', [$person, $i]) }}" data-issued="{{ $i->issued_on->toDateString() }}" data-item="{{ $i->id }}">Record return</button></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>

<section class="card pp-card">
    <div class="pp-ack">
        <h3>Worker acknowledgement</h3>
        @if ($out->isEmpty())<span class="badge badge-muted no-dot">Nothing to sign</span>
        @elseif ($unsigned === 0)<span class="badge badge-success">Signed</span>
        @else<span class="badge badge-warning">{{ $unsigned }} of {{ $out->count() }} not signed</span>@endif
        @if ($out->count() > $unsigned)<a class="pp-link" href="{{ route('admin.users.profile.items.receipt', $person) }}"><x-icon name="download" /> Signed receipt (PDF)</a>@endif
        @if ($unsigned)
            <form method="POST" action="{{ route('admin.users.profile.items.acknowledge', $person) }}" data-confirm="Has {{ $person->name }} signed for these items on paper?">@csrf<button class="btn btn-sm">Signed on paper</button></form>
        @endif
    </div>
    @if ($unsigned)<p class="hint">The employee can sign in the app, or record a paper signature here.</p>@endif
</section>

<section class="card pp-card">
    <h3>Return history</h3>
    @forelse ($returned as $i)
        <p class="pp-return"><strong>{{ $i->name }}</strong>@if ($i->asset_id)<span>{{ $i->asset_id }}</span>@endif<span>Returned {{ $i->returned_on->format('M j, Y') }}</span><span>{{ $i->return_condition === 'Lost' ? 'Lost' : $i->return_condition.' condition' }}</span>@if ($i->return_notes)<span>{{ $i->return_notes }}</span>@endif</p>
    @empty
        <p class="dim pf-empty">Nothing has been returned yet.</p>
    @endforelse
</section>

<dialog class="pp-dialog" id="item-dialog" @if ($errors->item->any()) data-open @endif>
    <form method="POST" action="{{ route('admin.users.profile.items.store', $person) }}">
        @csrf
        <div class="pp-line"><h3>Issue item</h3><button type="button" class="btn btn-icon btn-ghost" data-dialog-close aria-label="Close"><x-icon name="x" /></button></div>
        <div class="form-grid">
            <x-field name="name" id="i_name" label="Item" placeholder="For example Hard hat" :value="null" required />
            <x-field name="asset_id" id="i_asset" label="Asset ID" placeholder="For example PPE-021" :value="null" />
            <x-field name="issued_on" id="i_date" type="date" label="Issued" :value="now()->toDateString()" required />
            <x-field name="condition" id="i_cond" label="Condition" :options="\App\Models\EmployeeItem::CONDITIONS" value="New" />
        </div>
        @foreach ($errors->item->all() as $m)<span class="error">{{ $m }}</span>@endforeach
        <div class="pp-actions"><button class="btn btn-primary">Issue item</button><button type="button" class="btn" data-dialog-close>Cancel</button></div>
    </form>
</dialog>

{{-- After a refused return the dialog opens again for the same item, with the reason. --}}
@php $retry = $errors->return->any() ? $out->firstWhere('id', (int) old('item_id')) : null; @endphp
<dialog class="pp-dialog" id="return-dialog" @if ($retry) data-open @endif>
    <form method="POST" @if ($retry) action="{{ route('admin.users.profile.items.return', [$person, $retry]) }}" @endif>
        @csrf @method('PUT')
        <input type="hidden" name="item_id" value="{{ $retry?->id }}">
        <div class="pp-line"><h3 data-dialog-title>{{ $retry ? 'Return '.$retry->name.($retry->asset_id ? ' ('.$retry->asset_id.')' : '') : 'Record return' }}</h3><button type="button" class="btn btn-icon btn-ghost" data-dialog-close aria-label="Close"><x-icon name="x" /></button></div>
        <div class="form-grid">
            <x-field name="returned_on" id="r_date" type="date" label="Returned on" :value="now()->toDateString()" required />
            <x-field name="return_condition" id="r_cond" label="Condition" :options="\App\Models\EmployeeItem::RETURN_CONDITIONS" value="Good" />
            <x-field name="return_notes" id="r_notes" label="Notes" :value="null" span />
        </div>
        <p class="hint" id="r_issued" style="margin-top:10px">@if ($retry)Issued on {{ $retry->issued_on->toDateString() }}@endif</p>
        @foreach ($errors->return->all() as $m)<span class="error">{{ $m }}</span>@endforeach
        <div class="pp-actions"><button class="btn btn-primary">Record return</button><button type="button" class="btn" data-dialog-close>Cancel</button></div>
    </form>
</dialog>
<script>
// The return date starts at today, or at the issue date when the item was issued with a later date.
document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-issued]');
    if (!b) return;
    var date = document.getElementById('r_date'), today = '{{ now()->toDateString() }}';
    document.querySelector('#return-dialog [name=item_id]').value = b.dataset.item;
    date.value = b.dataset.issued > today ? b.dataset.issued : today;
    document.getElementById('r_issued').textContent = 'Issued on ' + b.dataset.issued;
    document.querySelectorAll('#return-dialog .error').forEach(function (x) { x.remove(); });
});
</script>
