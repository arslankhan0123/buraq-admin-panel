@php $more = ['designation', 'dob', 'personal_email', 'address', 'postal_code']; $extraFields = array_keys(array_filter($fields, fn ($f) => $f['section'] === 'more')); @endphp
<form method="POST" action="{{ $saveUrl }}" enctype="multipart/form-data" class="card pp-card">
    @csrf @method('PUT')
    <h3>Personal &amp; contact information</h3>
    <div class="form-grid">
        @include('admin.employees._field', ['name' => 'first_name'])
        @include('admin.employees._field', ['name' => 'last_name'])
        <div class="field"><label for="pf_code">Employee ID</label><div class="pp-locked"><input id="pf_code" class="input" value="{{ $person->employeeCode() }}" readonly><x-icon name="lock" /></div></div>
        @if ($managesAccount)
            <x-field name="role" id="pf_role" label="Account role" :options="$roles" :value="$person->role" required />
            <x-field name="email" id="pf_email" type="email" label="Sign-in email" :value="$person->email" required />
        @else
            <div class="field"><label for="pf_role">Account role</label><div class="pp-locked"><input id="pf_role" class="input" value="{{ $person->roleLabel() }}" readonly><x-icon name="lock" /></div></div>
            <div class="field"><label for="pf_email">Sign-in email</label><div class="pp-locked"><input id="pf_email" class="input" value="{{ $person->email }}" readonly><x-icon name="lock" /></div></div>
        @endif
        @foreach (['phone', 'city', 'province', 'preferred_language', 'transportation'] as $k)
            @include('admin.employees._field', ['name' => $k])
        @endforeach
    </div>

    <details class="pp-more">
        <summary>More personal details <x-icon name="chevron-down" /></summary>
        <div class="form-grid">
            @foreach ([...$more, ...$extraFields] as $k)
                @include('admin.employees._field', ['name' => $k])
            @endforeach
        </div>
    </details>

    <hr>
    <h3>Emergency contact</h3>
    <div class="form-grid three">
        @foreach (['emergency_contact_name', 'emergency_contact_relationship', 'emergency_contact_phone'] as $k)
            @include('admin.employees._field', ['name' => $k])
        @endforeach
    </div>

    <hr>
    <div class="pp-line">
        <h3>Account access</h3>
        @if ($managesAccount)
            <button type="submit" form="reset-form" class="btn"><x-icon name="mail" /> Send reset link</button>
        @endif
    </div>
    <hr>
    @include('admin.employees._actions')
</form>
@if ($managesAccount)
    <form id="reset-form" method="POST" action="{{ route('admin.users.profile.reset-link', $person) }}" data-confirm="Email a password reset link to {{ $person->email }}?">@csrf</form>
@endif
