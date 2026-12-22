<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
<style>
    @page { margin: 44px 32px 52px 32px; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: 'DejaVu Sans', sans-serif; font-size: 9.5px; line-height: 1.45; color: #1c2b39; }
    .muted { color: #8896a5; }

    /* header (first page) */
    .head { background: #e4f1fb; border: 1px solid #b9d9f0; border-radius: 8px; padding: 14px 18px; margin: -22px 0 14px; }
    .head table { width: 100%; border-collapse: collapse; }
    .head td { vertical-align: middle; }
    .logo-wrap { width: 78px; }
    .logo { width: 62px; height: 62px; }
    .co-name { font-size: 21px; font-weight: bold; color: #0b6fa4; letter-spacing: .2px; text-transform: uppercase; }
    .co-line { font-size: 8.8px; color: #34495c; margin-top: 2px; }
    .doc-title { text-align: right; font-size: 13.5px; font-weight: bold; color: #0b6fa4; text-transform: uppercase; }
    .doc-sub { text-align: right; font-size: 9px; font-weight: bold; color: #0b6fa4; text-transform: uppercase; margin-top: 2px; }

    /* cards */
    .card { border: 1px solid #d3e3ef; border-radius: 8px; padding: 10px 12px 12px; margin-bottom: 12px; }
    .card.keep { page-break-inside: avoid; }
    .card-title { background: #e8f3fb; border: 1px solid #c6dff0; border-radius: 5px; color: #0b6fa4; font-weight: bold; font-size: 10px; text-transform: uppercase; letter-spacing: .3px; padding: 5px 10px; margin-bottom: 8px; }
    table.kv { width: 100%; border-collapse: separate; border-spacing: 0; }
    table.kv td { padding: 5px 8px; border-bottom: 1px solid #e6eef5; vertical-align: top; font-size: 9.6px; }
    table.kv td.l { width: 17%; background: #f4f8fb; color: #51657a; font-weight: bold; font-size: 8.2px; text-transform: uppercase; letter-spacing: .2px; }
    table.kv td.v { width: 33%; }
    table.kv td.l.wide { width: 17%; }
    table.kv tr.last td { border-bottom: 0; }
    .yes { color: #1a9a4a; font-weight: bold; } .no { color: #c0392b; font-weight: bold; }
    .pill { display: inline-block; padding: 1px 8px; border-radius: 9px; font-size: 8.5px; font-weight: bold; background: #e4f1fb; color: #0b6fa4; }
    .pill.approved { background: #dcf3e4; color: #1b6b3a; } .pill.pending { background: #fdf1d6; color: #8a5a00; } .pill.denied, .pill.rejected { background: #fbe0e0; color: #9b2222; }
    table.sub { width: 100%; border-collapse: collapse; }
    table.sub th { background: #e8f3fb; color: #0b6fa4; text-align: left; padding: 4px 6px; font-size: 8px; border: 1px solid #c6dff0; text-transform: uppercase; }
    table.sub td { padding: 4px 6px; font-size: 9px; border: 1px solid #dbe8f2; }
    table.data { width: 100%; border-collapse: collapse; }
    table.data th { background: #0b6fa4; color: #fff; text-align: left; padding: 6px 7px; font-size: 8.5px; text-transform: uppercase; }
    table.data td { padding: 5px 7px; border-bottom: 1px solid #e0ebf3; vertical-align: top; font-size: 9px; }
    table.data tr:nth-child(even) td { background: #f5f9fc; }
    .imgs { text-align: center; }
    .imgs .shot { max-width: 300px; max-height: 240px; margin: 4px 8px 0; }
    .imgs .cap { font-size: 8.5px; color: #34495c; margin-bottom: 8px; }
    .note { margin-top: 8px; padding: 7px 10px; background: #f4f8fb; border-left: 3px solid #0b6fa4; font-size: 9px; }
</style>
</head>
<body>

<div class="head">
    <table><tr>
        @if ($logo)<td class="logo-wrap"><img class="logo" src="{{ $logo }}" alt=""></td>@endif
        <td>
            <div class="co-name">{{ $company['name'] }}</div>
            @php $addr = collect([$company['address'] ?? null, $company['city'] ?? null, $company['state'] ?? null, $company['postal_code'] ?? null, $company['country'] ?? null])->filter()->implode(', '); @endphp
            @if ($addr)<div class="co-line">{{ $addr }}</div>@endif
            @php $contact = collect([ ! empty($company['phone']) ? 'Phone: '.$company['phone'] : null, ! empty($company['mobile']) && $company['mobile'] !== ($company['phone'] ?? null) ? 'WhatsApp: '.$company['mobile'] : null, ! empty($company['email']) ? 'Email: '.$company['email'] : null, ! empty($company['website']) ? preg_replace('#^https?://#', '', $company['website']) : null])->filter()->implode('  •  '); @endphp
            @if ($contact)<div class="co-line">{{ $contact }}</div>@endif
            @if (! empty($company['registration_no']) || ! empty($company['tax_no']))
                <div class="co-line">@if (! empty($company['registration_no']))Reg. no. {{ $company['registration_no'] }}@endif @if (! empty($company['tax_no']))&nbsp; Tax no. {{ $company['tax_no'] }}@endif</div>
            @endif
        </td>
        <td style="width:38%">
            <div class="doc-title">{{ $title }}</div>
            @if ($subtitle)<div class="doc-sub">{{ $subtitle }}</div>@endif
        </td>
    </tr></table>
</div>

@if (! empty($meta))
<div class="card keep">
    <div class="card-title">{{ $metaTitle }}</div>
    @include('pdf._kv', ['rows' => collect($meta)->filter(fn ($v) => filled($v))->map(fn ($v, $k) => ['label' => $k, 'value' => $v, 'wide' => false])->values()])
</div>
@endif

{!! $content !!}

</body>
</html>
