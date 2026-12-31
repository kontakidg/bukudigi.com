@php
    use App\Filament\Pages\BookGenerator;
    $file = fn ($name, $extra = []) => route('filament.admin.book-project-file', ['project' => $p->id, 'file' => $name] + $extra);
    $version = $p->updated_at->timestamp;
    $marks = ['pass' => '✓ Lolos', 'warn' => '! Cek', 'fail' => '✕ Gagal', 'info' => 'i Info'];
    $hasCover = isset($p->images['cover']);
@endphp
<x-filament-panels::page>
@include('filament.pages.partials.book-generator-styles')
<div class="bg-wrap" @if($p->isBusy()) wire:poll.5s @endif>

    <section class="bg-card">
        <div class="bg-row" style="justify-content:space-between;margin-bottom:.7rem">
            <b>{{ $p->isBusy() ? $stepLabel : match($p->status) {
                'done' => 'Selesai', 'review' => 'Selesai, tetapi ada pemeriksaan yang gagal. Buku belum diterbitkan.',
                'failed' => 'Berhenti karena error', default => 'Dihentikan' } }}</b>
            @include('filament.pages.partials.book-project-status')
        </div>
        <div class="bg-bar" role="progressbar" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100"><i style="width:{{ $percent }}%"></i></div>
        @if($p->error)<p class="bg-err">{{ $p->error }}</p>@endif
        @if($p->isStalled())<p class="bg-err">Tidak ada kemajuan lebih dari 25 menit. Pastikan queue worker berjalan, lalu tekan Lanjutkan.</p>
        @elseif($p->isBusy())<p class="bg-help">Halaman boleh ditutup. Proses tetap berjalan di belakang.</p>@endif
        @if(! $p->isBusy() && $p->output === null && in_array($p->status, ['done', 'review']))
            <p class="bg-help">Teks sudah berubah. Tekan <b>Periksa &amp; susun ulang</b> untuk membuat file baru.</p>
        @endif
        <p class="bg-help">
            {{ $p->type()['label'] }} · {{ $p->authorName() }} · {{ number_format($p->wordCount()) }} kata
            @if($p->output) · {{ $p->output['layout']['pages'] }} halaman @endif
            @if($p->usage) · kira-kira ${{ number_format($p->usage['usd'] ?? 0, 2) }} biaya Claude sejauh ini{{ ($p->usage['images'] ?? 0) ? ', plus '.$p->usage['images'].' gambar KIE' : '' }} @endif
            @if($p->book?->scheduled_at) · terbit {{ $p->book->scheduled_at->timezone(BookGenerator::TIMEZONE)->format('j M Y, H:i') }} WIB @endif
        </p>
    </section>

    <div class="bg-split">
        <div style="display:grid;gap:.7rem;align-content:start">
            @if($hasCover)<img class="bg-cover" src="{{ $file('thumb', ['v' => $version]) }}" alt="Sampul {{ $p->displayTitle() }}">@endif
            @if($p->filePath('pdf'))
                <a class="bg-btn go" href="{{ $file('pdf', ['view' => 1, 'v' => $version]) }}" target="_blank">👁 Baca PDF</a>
                <a class="bg-btn" href="{{ $file('pdf', ['v' => $version]) }}">⬇ Unduh PDF</a>
                <a class="bg-btn" href="{{ $file('epub', ['v' => $version]) }}">⬇ Unduh EPUB</a>
            @endif
            @if($bookUrl)<a class="bg-btn" href="{{ $bookUrl }}">🛒 Buka di Buku</a>@endif
        </div>

        <div style="display:grid;gap:1.25rem;min-width:0;align-content:start">
            @if($checks)
                <section class="bg-card">
                    <h2 class="bg-h">Pemeriksaan sebelum terbit</h2>
                    <div class="bg-list">
                        @foreach($checks as $c)
                            <div class="bg-line" style="align-items:flex-start">
                                <span class="bg-tag bg-{{ $c['level'] }}">{{ $marks[$c['level']] }}</span>
                                <div class="grow"><b>{{ $c['label'] }}</b><br>{{ $c['detail'] }}
                                    @if($c['items'])
                                        <details @if($c['level'] === 'fail') open @endif style="margin-top:.3rem"><summary style="cursor:pointer" class="bg-help">Lihat rincian</summary>
                                            <ul style="list-style:disc;padding-left:1.2rem;margin-top:.3rem">@foreach($c['items'] as $i)<li>{{ $i }}</li>@endforeach</ul>
                                        </details>
                                    @endif
                                    @if(! $p->isBusy() && $fix = \App\Services\BookQualityService::fixLabel($c))
                                        <div style="margin-top:.55rem">{{ ($this->fixCheckAction)(['key' => $c['key'], 'label' => $fix]) }}</div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            @if($p->chapters->isNotEmpty())
                <section class="bg-card">
                    <h2 class="bg-h">Daftar Isi</h2>
                    <div class="bg-list">
                        @foreach($p->chapters as $c)
                            <div class="bg-line" wire:key="chapter-{{ $c->id }}">
                                <span class="bg-help" style="margin:0;width:1.5rem;text-align:right">{{ $c->position }}</span>
                                @if(is_file($p->path("art-{$c->position}.jpg")))
                                    <img src="{{ $file("art-{$c->position}", ['v' => $version]) }}" alt="" loading="lazy" style="width:64px;border-radius:5px">
                                @endif
                                <div class="grow" style="display:flex;flex-wrap:wrap;align-items:center;gap:.2rem .8rem">
                                <span style="flex:1 1 11rem;min-width:0">{{ $c->title }}</span>
                                <span class="bg-help" style="margin:0;white-space:nowrap">{{ $c->content === null ? 'menunggu' : number_format($c->word_count).' kata' }}</span>
                                @if(isset($p->images['art'][$c->position]) && $p->output !== null && ! $p->isBusy()){{ ($this->newPictureAction)(['position' => $c->position]) }}@endif
                                @if($c->content !== null && ! $p->isBusy()){{ ($this->editChapterAction)(['position' => $c->position]) }}@endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            @php $fixes = collect($p->audit['issues'] ?? [])->where('fixed', true); @endphp
            @if($fixes->isNotEmpty())
                <section class="bg-card">
                    <details><summary style="cursor:pointer;font-weight:650">{{ $fixes->count() }} koreksi oleh pemeriksaan konsistensi</summary>
                        <div class="bg-list" style="margin-top:.6rem">
                            @foreach($fixes as $i)
                                <div class="bg-line"><div class="grow"><b>Bab {{ $i['chapter'] }}</b> ({{ $i['type'] }}): {{ $i['problem'] }}
                                    <div class="bg-help"><s>{{ \Illuminate\Support\Str::limit($i['quote'], 220) }}</s> → {{ $i['replacement'] === '' ? '(dihapus)' : \Illuminate\Support\Str::limit($i['replacement'], 220) }}</div></div></div>
                            @endforeach
                        </div>
                    </details>
                </section>
            @endif
        </div>
    </div>
</div>
</x-filament-panels::page>
