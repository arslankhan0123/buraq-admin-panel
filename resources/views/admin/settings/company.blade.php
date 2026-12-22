@extends('layouts.app')
@section('title', 'Company details')
@section('content')
<div class="page-head"><div><h1>Settings</h1><p>Who you are: shown in the panel, on the login page and in the browser tab.</p></div></div>
@include('admin.settings._tabs')

<form method="POST" action="{{ route('admin.settings.company.update') }}" enctype="multipart/form-data" class="grid" style="gap:18px">
    @csrf @method('PUT')

    <div class="card">
        <div class="card-head"><div><h3>Branding</h3><p>Your logo and the small icon shown in the browser tab.</p></div><x-icon name="image" style="width:20px;color:var(--accent)" /></div>
        <div class="card-body form-grid">
            @foreach ([
                'company_logo' => ['logo', 'Logo', 'PNG, JPG, WebP or GIF · up to 2 MB · a square or wide image works best.', \App\Support\CompanyProfile::customLogoUrl()],
                'company_favicon' => ['favicon', 'Favicon', 'PNG, ICO, JPG, WebP or GIF · up to 512 KB · small and square (e.g. 64×64).', \App\Support\CompanyProfile::customFaviconUrl()],
            ] as $key => [$short, $label, $hint, $url])
                <div class="field">
                    <label for="{{ $key }}">{{ $label }}</label>
                    @if ($url)
                        <div class="brand-preview">
                            <img src="{{ $url }}" alt="{{ $label }}" class="{{ $short }}">
                            <label class="checkbox"><input type="checkbox" name="remove_{{ $short }}" value="1"> Remove</label>
                        </div>
                    @endif
                    <input id="{{ $key }}" name="{{ $key }}" type="file" class="input" accept="image/*,.ico">
                    <span class="hint">{{ $url ? 'Choose a file to replace it. ' : 'The Buraq logo is used until you upload yours. ' }}{{ $hint }}</span>
                    @error($key)<span class="error">{{ $message }}</span>@enderror
                </div>
            @endforeach
        </div>
    </div>

    <div class="card">
        <div class="card-head"><div><h3>Company</h3><p>The basics.</p></div><x-icon name="company" style="width:20px;color:var(--accent)" /></div>
        <fieldset class="card-body form-grid" style="border:0;margin:0">
            <x-field name="company_name" :placeholder="\App\Support\CompanyProfile::defaultFor('company_name')" label="Company name" :value="$company['company_name']" required />
            <x-field name="company_legal_name" label="Legal / registered name" :value="$company['company_legal_name']" />
            <x-field name="company_tagline" :placeholder="\App\Support\CompanyProfile::defaultFor('company_tagline')" label="Tagline" :value="$company['company_tagline']" span />
            <x-field name="company_registration_no" label="Registration no." :value="$company['company_registration_no']" />
            <x-field name="company_tax_no" label="Tax no. (NTN / GST / VAT)" :value="$company['company_tax_no']" />
            <x-field name="company_about" type="textarea" rows="4" label="About" :value="$company['company_about']" span hint="A few lines about the company." />
        </fieldset>
    </div>

    <div class="card">
        <div class="card-head"><div><h3>Contact</h3><p>How people reach you.</p></div><x-icon name="mail" style="width:20px;color:var(--accent)" /></div>
        <fieldset class="card-body form-grid" style="border:0;margin:0">
            <x-field name="company_email" :placeholder="\App\Support\CompanyProfile::defaultFor('company_email')" type="email" label="Email" :value="$company['company_email']" />
            <x-field name="company_website" :placeholder="\App\Support\CompanyProfile::defaultFor('company_website')" type="url" label="Website" :value="$company['company_website']"  />
            <x-field name="company_phone" :placeholder="\App\Support\CompanyProfile::defaultFor('company_phone')" label="Phone" :value="$company['company_phone']" />
            <x-field name="company_mobile" :placeholder="\App\Support\CompanyProfile::defaultFor('company_mobile')" label="Mobile / WhatsApp" :value="$company['company_mobile']" />
        </fieldset>
    </div>

    <div class="card">
        <div class="card-head"><div><h3>Address</h3><p>Head office.</p></div><x-icon name="site" style="width:20px;color:var(--accent)" /></div>
        <fieldset class="card-body form-grid" style="border:0;margin:0">
            <x-field name="company_address" :placeholder="\App\Support\CompanyProfile::defaultFor('company_address')" label="Street address" :value="$company['company_address']" span />
            <x-field name="company_city" :placeholder="\App\Support\CompanyProfile::defaultFor('company_city')" label="City" :value="$company['company_city']" />
            <x-field name="company_state" label="State / province" :value="$company['company_state']" />
            <x-field name="company_postal_code" label="Postal code" :value="$company['company_postal_code']" />
            <x-field name="company_country" :placeholder="\App\Support\CompanyProfile::defaultFor('company_country')" label="Country" :value="$company['company_country']" />
        </fieldset>
    </div>

    <div class="card">
        <div class="card-head"><div><h3>Social links</h3><p>Optional.</p></div><x-icon name="navigation" style="width:20px;color:var(--accent)" /></div>
        <fieldset class="card-body form-grid" style="border:0;margin:0">
            <x-field name="company_facebook" type="url" label="Facebook" :value="$company['company_facebook']" placeholder="https://facebook.com/…" />
            <x-field name="company_instagram" type="url" label="Instagram" :value="$company['company_instagram']" placeholder="https://instagram.com/…" />
            <x-field name="company_linkedin" type="url" label="LinkedIn" :value="$company['company_linkedin']" placeholder="https://linkedin.com/company/…" />
        </fieldset>
    </div>

    <div class="form-actions"><button class="btn btn-primary"><x-icon name="check" /> Save company details</button></div>
</form>
@endsection
