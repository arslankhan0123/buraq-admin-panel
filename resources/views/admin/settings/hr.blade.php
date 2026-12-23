@extends('layouts.app')
@section('title', 'HR documents')
@section('content')
<div class="page-head"><div><h1>Settings</h1><p>The policies and tax forms that show on every employee profile.</p></div></div>
@include('admin.settings._tabs')

<div class="grid grid-2" style="gap:18px;align-items:start">
    <div class="card">
        <div class="card-head"><div><h3>Policies</h3><p>Employees are marked as signed or pending for each active policy.</p></div><x-icon name="pdf" style="width:20px;color:var(--accent)" /></div>
        <div class="card-body">
            @forelse ($policies as $p)
                <div class="pf-row">
                    <div>
                        <strong>{{ $p->title }}</strong>
                        <small>{{ $p->signatures_count }} signed · <span class="{{ $p->status === 'active' ? '' : 'dim' }}">{{ ucfirst($p->status) }}</span>@if ($p->description) · {{ \Illuminate\Support\Str::limit($p->description, 60) }}@endif</small>
                    </div>
                    <div class="actions">
                        @if ($p->document)<a href="{{ route('admin.settings.hr.policies.file', $p) }}" class="btn btn-sm btn-icon" title="Download"><x-icon name="download" /></a>@endif
                        <form method="POST" action="{{ route('admin.settings.hr.policies.toggle', $p) }}">@csrf @method('PUT')<button class="btn btn-sm">{{ $p->status === 'active' ? 'Switch off' : 'Switch on' }}</button></form>
                        <form method="POST" action="{{ route('admin.settings.hr.policies.destroy', $p) }}" data-confirm="Delete “{{ $p->title }}” and who signed it?">@csrf @method('DELETE')<button class="btn btn-sm btn-icon btn-danger" title="Delete"><x-icon name="trash" /></button></form>
                    </div>
                </div>
            @empty
                <p class="dim">No policies yet.</p>
            @endforelse

            <form method="POST" action="{{ route('admin.settings.hr.policies.store') }}" enctype="multipart/form-data" class="form-grid pf-add">
                @csrf
                <x-field name="title" id="pol_title" label="Policy name" required span :value="null" />
                <x-field name="description" id="pol_desc" type="textarea" label="Description" span :value="null" rows="2" />
                <div class="field span-2"><label for="pol_doc">Document (optional)</label><input id="pol_doc" name="document" type="file" class="input" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png">@error('document')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="pf-actions span-2"><button class="btn btn-primary btn-sm"><x-icon name="plus" /> Add policy</button></div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><div><h3>Tax documents</h3><p>Forms like TD1 or W-4. Employees’ filled copies are kept on their profile.</p></div><x-icon name="card" style="width:20px;color:var(--accent)" /></div>
        <div class="card-body">
            @forelse ($templates as $t)
                <div class="pf-row">
                    <div><strong>{{ $t->type }}</strong><small>{{ $t->submissions_count }} received{{ $t->original_name ? ' · '.$t->original_name : '' }}</small></div>
                    <div class="actions">
                        @if ($t->file_path)<a href="{{ route('admin.settings.hr.templates.file', $t) }}" class="btn btn-sm btn-icon" title="Download template"><x-icon name="download" /></a>@endif
                        <form method="POST" action="{{ route('admin.settings.hr.templates.destroy', $t) }}" data-confirm="Delete “{{ $t->type }}” and the copies employees sent?">@csrf @method('DELETE')<button class="btn btn-sm btn-icon btn-danger" title="Delete"><x-icon name="trash" /></button></form>
                    </div>
                </div>
            @empty
                <p class="dim">No tax documents yet.</p>
            @endforelse

            <form method="POST" action="{{ route('admin.settings.hr.templates.store') }}" enctype="multipart/form-data" class="form-grid pf-add">
                @csrf
                <x-field name="type" id="tax_type" label="Document name" required span :value="null" hint="For example TD1 Federal, TD1 Provincial, W-4" />
                <div class="field span-2"><label for="tax_file">Blank template (optional)</label><input id="tax_file" name="file" type="file" class="input" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png">@error('file')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="pf-actions span-2"><button class="btn btn-primary btn-sm"><x-icon name="plus" /> Add tax document</button></div>
            </form>
        </div>
    </div>
</div>
@endsection
