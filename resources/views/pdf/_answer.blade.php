{{-- One answer: a "Record details" card, plus an "Attached images" card. Expects $item, $submission, $heading (bool). --}}
@php
    $imageExt = ['jpg', 'jpeg', 'png', 'gif'];
    $shownFields = $submission->reviewed_at ? $item->userFields()->concat($item->approverFields()) : $item->userFields();
    $rows = [];
    $images = [];
    foreach ($shownFields as $f) {
        $value = $submission->data[$f->key] ?? null;
        $files = $f->type === 'file' ? \App\Models\DynamicField::filesOf($value) : [];
        if ($f->type === 'file') {
            $names = [];
            foreach ($files as $file) {
                $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
                $names[] = e($file['name'] ?? basename($file['path'])).' ('.number_format(($file['size'] ?? 0) / 1024, 1).' KB)';
                if (in_array($ext, $imageExt, true) && ($file['size'] ?? 0) < 2500000 && \Illuminate\Support\Facades\Storage::exists($file['path'])) {
                    $images[] = ['label' => $f->label, 'src' => 'data:'.\Illuminate\Support\Facades\Storage::mimeType($file['path']).';base64,'.base64_encode(\Illuminate\Support\Facades\Storage::get($file['path']))];
                }
            }
            $rows[] = ['label' => $f->label, 'html' => $names ? implode('<br>', $names) : '<span class="muted">—</span>', 'wide' => true];
            continue;
        }
        $blank = $value === null || $value === '' || $value === [];
        if ($f->type === 'checkbox') {
            $rows[] = ['label' => $f->label, 'html' => $value ? '<span class="yes">Yes</span>' : '<span class="no">No</span>', 'wide' => false];
        } elseif ($blank) {
            $rows[] = ['label' => $f->label, 'html' => '<span class="muted">—</span>', 'wide' => false];
        } elseif ($f->type === 'group') {
            $cols = $f->columnList();
            $h = '<table class="sub"><tr><th style="width:20px">#</th>';
            foreach ($cols as $c) { $h .= '<th>'.e($c['label']).'</th>'; }
            $h .= '</tr>';
            foreach ($value as $n => $entry) {
                $h .= '<tr><td>'.($n + 1).'</td>';
                foreach ($cols as $c) { $h .= '<td>'.nl2br(e($f->cellText($c, $entry[$c['key']] ?? null))).'</td>'; }
                $h .= '</tr>';
            }
            $rows[] = ['label' => $f->label, 'html' => $h.'</table>', 'wide' => true];
        } elseif ($f->type === 'multiselect') {
            $rows[] = ['label' => $f->label, 'html' => e(collect((array) $value)->map(fn ($v) => $f->display([$v]))->implode(', ')), 'wide' => false];
        } elseif ($f->type === 'date') {
            try { $shown = \Illuminate\Support\Carbon::parse($value)->format('M d, Y'); } catch (\Throwable $e) { $shown = (string) $value; }
            $rows[] = ['label' => $f->label, 'html' => e($shown), 'wide' => false];
        } elseif ($f->type === 'select') {
            $rows[] = ['label' => $f->label, 'html' => e($f->display($value)), 'wide' => false];
        } else {
            $text = (string) $value;
            $rows[] = ['label' => $f->label, 'html' => nl2br(e($text)), 'wide' => in_array($f->type, ['textarea'], true) || mb_strlen($text) > 60];
        }
    }
@endphp

@unless ($single)
<div class="card keep">
    <div class="card-title">Answer #{{ $submission->id }} — {{ $submission->created_at->format('M d, Y, h:i A') }} · {{ $submission->user?->name ?? 'Unknown user' }}@if ($item->needs_approval && $submission->status) · {{ $submission->statusLabel() }}@endif</div>
@else
<div class="card">
    <div class="card-title">Record details</div>
@endunless
    @include('pdf._kv', ['rows' => $rows])
    @if ($item->needs_approval && $submission->reviewed_at)
        <div class="note"><b>{{ $submission->statusLabel() }}</b> by {{ $submission->reviewer?->name ?? '—' }} on {{ $submission->reviewed_at->format('M d, Y, h:i A') }}@if ($submission->review_note) — {{ $submission->review_note }}@endif</div>
    @endif
</div>

@if ($images)
<div class="card">
    <div class="card-title">Attached images</div>
    <div class="imgs">
        @foreach ($images as $img)
            <img class="shot" src="{{ $img['src'] }}" alt=""><div class="cap">{{ $img['label'] }}</div>
        @endforeach
    </div>
</div>
@endif
