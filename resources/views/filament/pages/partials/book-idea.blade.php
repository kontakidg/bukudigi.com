{{-- $idea: array with title, idea, audience, why, sources --}}
<b>{{ $idea['title'] }}</b>
<span>{{ $idea['idea'] }}</span>
<span><b style="font-size:.84rem">Pembaca:</b> {{ $idea['audience'] }}</span>
<span><b style="font-size:.84rem">📈 Kenapa sekarang:</b> {{ $idea['why'] }}</span>
@forelse($idea['sources'] as $s)
    <a href="{{ $s['url'] }}" target="_blank" rel="noopener noreferrer nofollow">{{ ($s['title'] ?? '') ?: $s['url'] }}{{ ($s['date'] ?? '') ? ' · '.$s['date'] : '' }}</a>
@empty
    <span class="bg-help" style="margin:0">Tidak ada halaman sumber yang bisa dikonfirmasi untuk tren ini.</span>
@endforelse
