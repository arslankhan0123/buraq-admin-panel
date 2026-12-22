@php $logo = \App\Support\CompanyProfile::logoUrl(); @endphp
<span class="brand-logo {{ $logo ? 'has-image' : '' }}">@if ($logo)<img src="{{ $logo }}" alt="{{ \App\Support\CompanyProfile::name() }}">@else<x-icon name="logo" />@endif</span>
