@php
    $signedCount = $policies->filter(fn ($p) => $signed->has($p->id))->count();
    $expired = fn ($d) => $d && $d->lt(now()->startOfDay());
    $docs = [
        ['Employment agreement', $profile->employment_agreement_signed_on ? 'Signed' : 'Not signed', (bool) $profile->employment_agreement_signed_on, 'employment_agreement_file', ['employment_agreement_signed_on', 'employment_agreement_file']],
        ['Work eligibility', $expired($profile->work_eligibility_expiry) ? 'Expired' : ($profile->work_eligibility_status ?: 'Not checked'), $profile->work_eligibility_status === 'Verified' && ! $expired($profile->work_eligibility_expiry), 'work_eligibility_file', ['work_eligibility_status', 'work_eligibility_number', 'work_eligibility_expiry', 'work_eligibility_file']],
        ["Driver's licence", $expired($profile->drivers_license_expiry) ? 'Expired' : ($profile->drivers_license_class ?: ($profile->drivers_license_number ? 'On file' : 'None')), ($profile->drivers_license_class || $profile->drivers_license_number) && ! $expired($profile->drivers_license_expiry), 'drivers_license_file', ['drivers_license_class', 'drivers_license_number', 'drivers_license_expiry', 'drivers_license_file']],
    ];
@endphp
<form method="POST" action="{{ $saveUrl }}" enctype="multipart/form-data" class="card pp-card">
    @csrf @method('PUT')
    <h3>Employment record <span class="badge badge-muted no-dot"><x-icon name="lock" /> Restricted to HR</span></h3>
    <div class="form-grid">
        @foreach (['employment_type', 'start_date', 'job_position', 'supervisor_id'] as $k)
            @include('admin.employees._field', ['name' => $k])
        @endforeach
        @can('crews.edit')
            <x-field name="crew_id" id="pf_crew" label="Crew" :options="$crews" :value="$crewId" />
        @else
            <div class="field"><label for="pf_crew">Crew</label><div class="pp-locked"><input id="pf_crew" class="input" value="{{ $crewId ? $crews[$crewId] : 'No crew' }}" readonly><x-icon name="lock" /></div></div>
        @endcan
        @include('admin.employees._field', ['name' => 'project_site_id'])
    </div>

    <hr>
    <h3>Documents &amp; eligibility</h3>
    <div class="pp-docs">
        @foreach ($docs as [$title, $state, $ok, $file, $keys])
            <details>
                <summary>
                    <strong>{{ $title }}</strong>
                    <span><span class="badge {{ $ok ? 'badge-success' : ($state === 'Expired' ? 'badge-danger' : 'badge-warning') }}">{{ $state }}</span></span>
                    <span>@if ($profile->{$file})<a class="pp-link" href="{{ route('admin.users.profile.file', [$person, $file]) }}" target="_blank" rel="noopener"><x-icon name="pdf" /> View file</a>@else<span class="dim">No file</span>@endif</span>
                    <span class="pp-edit">Edit <x-icon name="chevron-down" /></span>
                </summary>
                <div class="form-grid">@foreach ($keys as $k)@include('admin.employees._field', ['name' => $k])@endforeach</div>
            </details>
        @endforeach
    </div>

    <hr>
    <h3>Compensation</h3>
    <div class="form-grid">
        @include('admin.employees._field', ['name' => 'wage'])
        @include('admin.employees._field', ['name' => 'pay_frequency'])
    </div>

    <hr>
    <h3>Internal notes</h3>
    @include('admin.employees._field', ['name' => 'office_notes', 'fieldLabel' => 'Only visible here, never in the app'])

    @foreach (['Other licences & checks' => ['security_license_number', 'security_license_expiry', 'first_aid_training', 'criminal_record_check', 'security_license_file', 'other_documents_file', 'other_certificates'], 'Offer letter & hiring' => ['offer_job_title', 'offer_joining_date', 'offer_salary', 'hiring_manager_name', 'offer_description']] as $title => $keys)
        <details class="pp-more">
            <summary>{{ $title }} <x-icon name="chevron-down" /></summary>
            <div class="form-grid">@foreach ($keys as $k)@include('admin.employees._field', ['name' => $k])@endforeach</div>
        </details>
    @endforeach
    @include('admin.employees._actions')
</form>

<section class="card pp-card" id="policies">
    <h3>Policies <span class="badge badge-muted no-dot">{{ $signedCount }} / {{ $policies->count() }}</span></h3>
    @forelse ($policies as $policy)
        @php $sig = $signed->get($policy->id); @endphp
        <div class="pf-row">
            <div><strong>{{ $policy->title }}</strong><small>{{ $sig ? 'Signed on '.$sig->signed_on->format('j M Y') : 'Not signed' }}</small></div>
            <div class="actions">
                <span class="badge {{ $sig ? 'badge-success' : 'badge-warning' }}">{{ $sig ? 'Signed' : 'Pending' }}</span>
                @if ($sig)
                    <form method="POST" action="{{ route('admin.users.profile.policies.unsign', [$person, $policy]) }}">@csrf @method('DELETE')<button class="btn btn-sm" title="Mark as pending">Undo</button></form>
                @else
                    <form method="POST" action="{{ route('admin.users.profile.policies.sign', [$person, $policy]) }}" class="pf-inline">@csrf<input type="date" name="signed_on" class="input" aria-label="Signed on" value="{{ now()->toDateString() }}" style="max-width:150px"><button class="btn btn-sm">Mark signed</button></form>
                @endif
            </div>
        </div>
    @empty
        <p class="dim pf-empty">No active policies. @can('settings.hr')<a href="{{ route('admin.settings.hr') }}">Add policies</a>@endcan</p>
    @endforelse
</section>
