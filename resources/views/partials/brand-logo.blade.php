{{-- The built-in logo is wide and already carries the name, so it sits on a white plate without the name beside it --}}
<span class="brand-logo has-image {{ \App\Support\CompanyProfile::customLogoUrl() ? '' : 'is-full' }}"><img src="{{ \App\Support\CompanyProfile::logoUrl() }}" alt="{{ \App\Support\CompanyProfile::name() }}"></span>
