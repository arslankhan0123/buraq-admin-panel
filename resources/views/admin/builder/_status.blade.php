{{-- Approval status of one answer. Expects $s (the submission). --}}
<span class="badge {{ ['approved' => 'badge-success', 'denied' => 'badge-danger'][$s->status] ?? 'badge-warning' }}">{{ $s->statusLabel() }}</span>
