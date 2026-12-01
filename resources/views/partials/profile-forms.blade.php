{{-- Shared profile + password cards. Expects: $profileAction, $passwordAction, $name, $email, $phone, $roleLabel, $organization (optional) --}}
<div class="grid grid-2">
    <div class="card">
        <div class="card-head"><div><h3>Profile</h3><p>Your personal details</p></div></div>
        <form method="POST" action="{{ $profileAction }}" class="card-body grid" style="gap:16px">
            @csrf @method('PUT')
            <div class="flex items-center gap-3">
                <span class="avatar avatar-lg">{{ collect(explode(' ', $name))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('') }}</span>
                <div><strong>{{ $name }}</strong><div class="muted sm">{{ $roleLabel }}</div></div>
            </div>
            @isset($organization)
                <x-field name="organization" label="Organisation name" :value="$organization" required />
            @endisset
            <x-field name="name" label="Full name" :value="$name" required />
            <x-field name="email" type="email" label="Email (login)" :value="$email" required />
            <x-field name="phone" label="Phone" :value="$phone" />
            <div class="form-actions"><button class="btn btn-primary"><x-icon name="check" /> Save profile</button></div>
        </form>
    </div>
    <div class="card">
        <div class="card-head"><div><h3>Security</h3><p>Change your password</p></div><x-icon name="lock" style="width:20px;color:var(--accent)" /></div>
        <form method="POST" action="{{ $passwordAction }}" class="card-body grid" style="gap:16px">
            @csrf @method('PUT')
            <x-field name="current_password" type="password" label="Current password" required autocomplete="current-password" />
            <x-field name="password" type="password" label="New password" required autocomplete="new-password" hint="At least 8 characters." />
            <x-field name="password_confirmation" type="password" label="Confirm new password" required autocomplete="new-password" />
            <div class="form-actions"><button class="btn btn-primary"><x-icon name="key" /> Update password</button></div>
        </form>
    </div>
</div>
