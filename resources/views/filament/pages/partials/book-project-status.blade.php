@php
    [$word, $tone] = match (true) {
        $p->isStalled() => ['Macet', 'bg-warn'],
        $p->status === 'queued' => ['Antre', 'bg-info'],
        $p->status === 'running' => ['Diproses', 'bg-info'],
        $p->status === 'review' => ['Perlu dicek', 'bg-warn'],
        $p->status === 'failed' => ['Error', 'bg-fail'],
        $p->status === 'cancelled' => ['Dihentikan', 'bg-info'],
        $p->book?->status === 'active' => ['Live', 'bg-pass'],
        $p->book?->scheduled_at !== null => ['Terjadwal', 'bg-pass'],
        default => ['Draft siap', 'bg-pass'],
    };
@endphp
<span class="bg-tag {{ $tone }}">{{ $word }}</span>
