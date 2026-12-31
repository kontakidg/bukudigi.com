@php use App\Support\BookCatalog; use App\Filament\Pages\{BookProjectView, SiteSettings}; @endphp
<x-filament-panels::page>
@include('filament.pages.partials.book-generator-styles')
<style>
    @foreach($fonts as $key => $f)
        @font-face{font-family:"bg-{{ $key }}";src:url("{{ route('filament.admin.book-font', $f['heading']) }}");font-display:swap}
        @font-face{font-family:"bg-{{ $key }}-body";src:url("{{ route('filament.admin.book-font', $f['body']) }}");font-display:swap}
    @endforeach
</style>

<div class="bg-wrap" x-data="{
        step: -1,
        tour: [
            ['s1', 'Mulai di sini: Fiksi atau Non-Fiksi. Semua pilihan di bawah mengikutinya.'],
            ['s2', 'Jenis konten menentukan cara buku ditulis dan bagian apa saja yang ada: pendahuluan, latihan, glosarium, daftar pustaka.'],
            ['s3', 'Tulis ide Anda, atau tekan Saran Ide AI. Claude mencari tren enam bulan terakhir dan memberi tiga ide beserta sumbernya. Ide disimpan di Pustaka Ide dan bisa dipakai lagi tanpa biaya.'],
            ['s4', 'Pilih nama di sampul (buku dijual akun admin). Judul boleh dikosongkan supaya AI yang mencarikan.'],
            ['s5', 'Makin panjang buku, makin lama dan mahal. Coba Mikro dulu.'],
            ['s6', 'Font dan ukuran halaman sudah disesuaikan. Ubah bila perlu, dan pilih jumlah ilustrasi.'],
            ['s7', 'Draft menunggu Anda, Terbit langsung live setelah semua pemeriksaan lolos, Jadwal terbit pada waktu pilihan. Buku yang gagal periksa selalu tetap draft.'],
        ],
        go(n) {
            this.step = n >= this.tour.length ? -1 : n;
            document.querySelectorAll('.bg-card.lit').forEach(e => e.classList.remove('lit'));
            if (this.step < 0) return;
            const el = document.getElementById(this.tour[this.step][0]);
            el.classList.add('lit');
            el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }">

    <div class="bg-row">
        <button type="button" class="bg-btn" x-on:click="go(0)">🧭 Panduan</button>
        <button type="button" class="bg-btn" wire:click="clearAll" wire:confirm="Kosongkan semua isian di halaman ini?">🧹 Bersihkan</button>
    </div>

    @if($missing)
        <div class="bg-note" role="status">
            @isset($missing['anthropic'])<div>⚠️ <b>API key Anthropic</b> belum diisi, jadi teks tidak bisa ditulis.</div>@endisset
            @isset($missing['kie'])<div>⚠️ <b>API key KIE</b> belum diisi. Buku memakai sampul polos tanpa ilustrasi.</div>@endisset
            <a href="{{ SiteSettings::getUrl() }}">Buka Site Settings → API Key AI</a>
        </div>
    @endif

    <section class="bg-card" id="s1">
        <h2 class="bg-h"><span class="bg-n">1</span>Kategori Utama <span class="bg-req">*</span></h2>
        <div class="bg-grid">
            @foreach(BookCatalog::MAIN as $key => $m)
                <button type="button" wire:click="chooseMain('{{ $key }}')" aria-pressed="{{ $main === $key ? 'true' : 'false' }}" @class(['bg-pick', 'on' => $main === $key])>
                    <span class="bg-emoji">{{ $m['icon'] }}</span>{{ $m['label'] }}
                </button>
            @endforeach
        </div>
        @error('main')<p class="bg-err">{{ $message }}</p>@enderror
    </section>

    <section class="bg-card" id="s2">
        <h2 class="bg-h"><span class="bg-n">2</span>Jenis Konten <span class="bg-req">*</span></h2>
        @if($types)
            <div class="bg-grid">
                @foreach($types as $key => $t)
                    <button type="button" wire:key="type-{{ $key }}" wire:click="chooseType('{{ $key }}')" aria-pressed="{{ $type === $key ? 'true' : 'false' }}" @class(['bg-pick', 'on' => $type === $key])>
                        <span class="bg-emoji">{{ $t['icon'] }}</span>{{ $t['label'] }}
                    </button>
                @endforeach
            </div>
        @else
            <p class="bg-help">Pilih kategori utama dulu.</p>
        @endif
        @if($main)@error('type')<p class="bg-err">{{ $message }}</p>@enderror @endif
    </section>

    <section class="bg-card" id="s3">
        <h2 class="bg-h"><span class="bg-n">3</span><label for="topic">Topik / Ide</label> <span class="bg-req">*</span></h2>
        <textarea id="topic" class="bg-in" rows="6" maxlength="5000" wire:model="topic"
            placeholder="Ceritakan bukunya: tentang apa, untuk siapa, tokoh atau masalah utamanya, suasananya, dan apa yang wajib ada. Contoh: panduan mengatur gaji pertama untuk karyawan muda di kota besar, dengan contoh anggaran Rupiah…"></textarea>
        <p class="bg-help">✍️ Makin lengkap tulisan Anda, makin unik bukunya. Pakai ide sendiri: nama, tempat, pengalaman, contoh.</p>
        @error('topic')<p class="bg-err">{{ $message }}</p>@enderror

        <div class="bg-row" style="margin-top:.9rem">
            <button type="button" class="bg-btn go" wire:click="suggestTopics" wire:loading.attr="disabled" wire:target="suggestTopics" @disabled($ideasKey)>
                ✨ {{ $ideasKey ? 'Mencari tren…' : 'Saran Ide AI' }}
            </button>
            <span class="bg-help" style="margin:0">Tiga ide dari tren 6 bulan terakhir untuk kategori yang dipilih.</span>
        </div>
        @if($ideasKey)
            <p class="bg-help" wire:poll.4s="pollIdeas" role="status">Claude sedang membaca daftar buku laris, komunitas pembaca, dan laporan tren. Butuh satu sampai tiga menit.</p>
        @endif

        @if($ideas)
            <div class="bg-grid" style="margin-top:1rem;grid-template-columns:repeat(auto-fit,minmax(min(100%,270px),1fr))">
                @foreach($ideas as $i => $idea)
                    <article class="bg-idea" wire:key="idea-{{ $i }}">
                        @include('filament.pages.partials.book-idea')
                        <button type="button" class="bg-btn" style="margin-top:auto" wire:click="useIdea({{ $i }})">Pakai ide ini</button>
                    </article>
                @endforeach
            </div>
            <p class="bg-help">✅ Tersimpan di Pustaka Ide, lengkap dengan tren dan sumbernya.</p>
        @endif

        <div style="border-top:1px solid var(--line);margin-top:1.1rem;padding-top:1rem">
            <div class="bg-row">
                <button type="button" class="bg-btn" wire:click="$toggle('libraryOpen')" aria-expanded="{{ $libraryOpen ? 'true' : 'false' }}">
                    📚 Pustaka Ide ({{ $ideaTypes->sum() }}) {{ $libraryOpen ? '▴' : '▾' }}
                </button>
                <span class="bg-help" style="margin:0">Semua saran disimpan di sini. Memakai ide tersimpan gratis, dan tetap menghasilkan judul, teks, serta sampul baru.</span>
            </div>

            @if($libraryOpen)
                <div class="bg-sub" style="margin-top:1rem">
                    <div>
                        <label class="t" for="libraryType">Jenis konten</label>
                        <select id="libraryType" class="bg-in" wire:model.live="libraryType">
                            <option value="">Semua jenis ({{ $ideaTypes->sum() }})</option>
                            @foreach(BookCatalog::TYPES as $k => $t)
                                @if($ideaTypes->has($k) || $libraryType === $k)<option value="{{ $k }}">{{ $t['label'] }} ({{ $ideaTypes[$k] ?? 0 }})</option>@endif
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="t" for="librarySearch">Cari</label>
                        <input id="librarySearch" type="search" class="bg-in" wire:model.live.debounce.400ms="librarySearch" maxlength="100" placeholder="Judul, topik, pembaca, atau tren">
                    </div>
                </div>

                @if($library->isEmpty())
                    <p class="bg-help" style="margin-top:1rem">
                        @if($ideaTypes->isEmpty()) Belum ada ide tersimpan. Tekan Saran Ide AI, hasilnya muncul di sini.
                        @else Tidak ada yang cocok. Pilih “Semua jenis” atau kosongkan pencarian. @endif
                    </p>
                @else
                    <div class="bg-grid" style="margin-top:1rem;grid-template-columns:repeat(auto-fill,minmax(min(100%,270px),1fr))">
                        @foreach($library->take($libraryLimit) as $saved)
                            <article class="bg-idea" wire:key="saved-{{ $saved->id }}">
                                <span class="bg-help" style="margin:0">{{ $saved->type()['icon'] }} {{ $saved->type()['label'] }} · {{ BookCatalog::LANGUAGES[$saved->language] ?? $saved->language }} · {{ $saved->created_at->format('j M Y') }}@if($saved->used_at) · <span class="bg-pass">Dipakai {{ $saved->used_at->format('j M Y') }}</span>@endif</span>
                                @include('filament.pages.partials.book-idea', ['idea' => $saved->only(['title', 'idea', 'audience', 'why', 'sources'])])
                                <div class="bg-row" style="margin-top:auto">
                                    <button type="button" class="bg-btn" wire:click="useSavedIdea({{ $saved->id }})">Pakai ide ini</button>
                                    <button type="button" class="bg-btn" wire:click="deleteIdea({{ $saved->id }})" wire:confirm="Hapus ide ini dari pustaka? Tidak bisa dikembalikan." aria-label="Hapus ide: {{ $saved->title }}">🗑️ Hapus</button>
                                </div>
                            </article>
                        @endforeach
                    </div>
                    @if($library->count() > $libraryLimit)
                        <button type="button" class="bg-btn" style="margin-top:1rem" wire:click="moreIdeas">Tampilkan lagi</button>
                    @endif
                @endif
            @endif
        </div>
    </section>

    <section class="bg-card" id="s4">
        <h2 class="bg-h"><span class="bg-n">4</span>Penulis, Judul &amp; Bahasa</h2>
        <div class="bg-sub">
            <div>
                <label class="t" for="pen_name_id">Nama di sampul</label>
                <select id="pen_name_id" class="bg-in" wire:model.live="pen_name_id">
                    <option value="">{{ $seller->display_name }} (akun admin)</option>
                    @foreach($penNames as $id => $name)<option value="{{ $id }}">{{ $name }} (nama pena)</option>@endforeach
                    <option value="new">➕ Nama pena baru…</option>
                </select>
                @if($pen_name_id === 'new')
                    <input class="bg-in" style="margin-top:.5rem" wire:model="new_pen_name" wire:keydown.enter="savePenName" maxlength="100" placeholder="Nama pena baru" aria-label="Nama pena baru">
                    <button type="button" class="bg-btn" style="margin-top:.5rem" wire:click="savePenName">💾 Simpan nama</button>
                    @error('new_pen_name')<p class="bg-err">{{ $message }}</p>@enderror
                @endif
                @error('pen_name_id')<p class="bg-err">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="t" for="title_text">Judul (opsional)</label>
                <input id="title_text" class="bg-in" wire:model="title_text" maxlength="200" placeholder="Kosongkan: AI yang mencarikan">
                @error('title_text')<p class="bg-err">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="t" for="language">Bahasa buku</label>
                <select id="language" class="bg-in" wire:model="language">
                    @foreach(BookCatalog::LANGUAGES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                </select>
            </div>
            <div style="grid-column:1/-1">
                <label class="t" for="dedication">Persembahan (opsional)</label>
                <input id="dedication" class="bg-in" wire:model="dedication" maxlength="300" placeholder="Untuk Ibu, yang membacakan cerita setiap malam.">
            </div>
        </div>
    </section>

    <section class="bg-card" id="s5">
        <h2 class="bg-h"><span class="bg-n">5</span>Target Jumlah Kata</h2>
        <div class="bg-grid">
            @foreach(BookCatalog::LENGTHS as $k => $l)
                <label @class(['bg-pick', 'on' => $word_target === $k])>
                    <input type="radio" name="word_target" value="{{ $k }}" wire:model.live="word_target">{{ $l['label'] }}
                    @if($k === 'micro')<span class="bg-badge">Bawaan</span>@endif
                </label>
            @endforeach
        </div>
    </section>

    <section class="bg-card" id="s6">
        <h2 class="bg-h"><span class="bg-n">6</span>Desain &amp; Ilustrasi</h2>
        @if($type)
            <label class="t">Font</label>
            <div class="bg-grid">
                @foreach($fonts as $k => $f)
                    <label @class(['bg-pick', 'on' => $font === $k]) wire:key="font-{{ $k }}" style="flex-direction:column;align-items:flex-start">
                        <input type="radio" name="font" value="{{ $k }}" wire:model.live="font">
                        <span class="bg-sample" style="font-family:'bg-{{ $k }}'">Pada suatu halaman</span>
                        <span style="font-family:'bg-{{ $k }}-body';font-weight:400">Membaca membuka jendela dunia.</span>
                        <span class="bg-help" style="margin:0">{{ $f['label'] }}</span>
                    </label>
                @endforeach
            </div>
            @error('font')<p class="bg-err">{{ $message }}</p>@enderror
            <div class="bg-sub" style="margin-top:1rem">
                @foreach(['trim' => ['Ukuran halaman', BookCatalog::options(BookCatalog::TRIMS)], 'text_size' => ['Ukuran huruf', BookCatalog::TEXT_SIZES], 'illustrations' => ['Ilustrasi', BookCatalog::ILLUSTRATIONS]] as $field => [$name, $options])
                    <div>
                        <label class="t" for="{{ $field }}">{{ $name }}</label>
                        <select id="{{ $field }}" class="bg-in" wire:model.live="{{ $field }}">
                            @foreach($options as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                        </select>
                    </div>
                @endforeach
                <div>
                    <label class="t" for="illustration_style">Teknik gambar (sampul dan ilustrasi)</label>
                    <select id="illustration_style" class="bg-in" wire:model="illustration_style">
                        @foreach(BookCatalog::ILLUSTRATION_STYLES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                    </select>
                </div>
            </div>
            <label class="t" style="margin-top:1.1rem">Gaya sampul</label>
            <div class="bg-covers">
                <label @class(['bg-pick bg-cov', 'on' => $cover_style === 'auto'])>
                    <input type="radio" name="cover_style" value="auto" wire:model.live="cover_style">
                    <span class="bg-any" aria-hidden="true">✨</span><b>Kejutkan saya</b><span class="bg-help" style="margin:0">Gaya berbeda tiap buku</span>
                </label>
                @foreach($savedCovers as $saved)
                    <div wire:key="cover-{{ $saved->key() }}" style="display:flex;flex-direction:column;gap:.3rem">
                        <label @class(['bg-pick bg-cov', 'on' => $cover_style === $saved->key()]) style="flex:1">
                            <input type="radio" name="cover_style" value="{{ $saved->key() }}" wire:model.live="cover_style">
                            <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($saved->preview()) }}" alt="" loading="lazy" width="240" height="360"><b>★ {{ $saved->name }}</b><span class="bg-help" style="margin:0">Tersimpan · {{ BookCatalog::COVER_STYLES[$saved->layout]['label'] ?? $saved->layout }}</span>
                        </label>
                        <button type="button" class="bg-btn" wire:click="deleteCoverStyle({{ $saved->id }})" wire:confirm="Hapus gaya sampul tersimpan ini?" aria-label="Hapus gaya: {{ $saved->name }}">🗑️ Hapus</button>
                    </div>
                @endforeach
                @foreach(BookCatalog::COVER_STYLES as $k => $s)
                    <label @class(['bg-pick bg-cov', 'on' => $cover_style === $k]) wire:key="cover-{{ $k }}">
                        <input type="radio" name="cover_style" value="{{ $k }}" wire:model.live="cover_style">
                        <img src="{{ asset("img/cover-styles/{$k}.jpg") }}" alt="" loading="lazy" width="240" height="360"><b>{{ $s['label'] }}</b><span class="bg-help" style="margin:0">{{ $s['hint'] }}</span>
                    </label>
                @endforeach
            </div>
            @error('cover_style')<p class="bg-err">{{ $message }}</p>@enderror
            <p class="bg-help">Contoh ini menunjukkan tata letak. AI membuat gambar dan warna baru untuk tiap buku.</p>
            <p class="bg-help">★ Setiap sampul hasil “Kejutkan saya” disimpan di sini. Memilihnya memakai tata letak, warna, font, dan teknik gambar yang sama, dengan gambar baru.</p>
            <p class="bg-help">Sampul, awal bab, grafik, dan sampul belakang memakai warna dan font yang sama. Hasilnya PDF seukuran ini dan EPUB yang menyesuaikan layar.</p>
        @else
            <p class="bg-help">Pilih jenis konten dulu. Font dan ukuran halaman yang cocok muncul di sini.</p>
        @endif
    </section>

    <section class="bg-card" id="s7">
        <h2 class="bg-h"><span class="bg-n">7</span>Harga &amp; Penerbitan</h2>
        <div class="bg-sub">
            <div>
                <label class="t" for="price">Harga (Rp)</label>
                <input id="price" type="number" step="1000" min="15000" max="500000" class="bg-in" wire:model="price">
                @error('price')<p class="bg-err">{{ $message }}</p>@enderror
            </div>
            <div style="grid-column:span 2;min-width:0">
                <label class="t">Setelah buku selesai</label>
                <div class="bg-seg" role="group" aria-label="Setelah buku selesai">
                    @foreach(['draft' => 'Draft', 'publish' => 'Terbitkan', 'schedule' => 'Jadwalkan'] as $k => $v)
                        <button type="button" wire:click="$set('publish_mode', '{{ $k }}')" aria-pressed="{{ $publish_mode === $k ? 'true' : 'false' }}" @class(['on' => $publish_mode === $k])>{{ $v }}</button>
                    @endforeach
                </div>
                @if($publish_mode === 'schedule')
                    <div style="margin-top:.7rem;max-width:260px">
                        <label class="t" for="publish_at">Terbit pada (WIB)</label>
                        <input id="publish_at" type="datetime-local" class="bg-in" wire:model="publish_at">
                        @error('publish_at')<p class="bg-err">{{ $message }}</p>@enderror
                    </div>
                @endif
                <p class="bg-help">
                    @switch($publish_mode)
                        @case('draft') Buku menunggu di menu Buku sampai Anda terbitkan. @break
                        @case('publish') Live setelah semua pemeriksaan lolos. Penulis diberi tahu dan buku diposting ke media sosial. @break
                        @default Live paling lambat lima menit setelah waktu ini, beserta notifikasi dan posting media sosial.
                    @endswitch
                    Buku yang gagal periksa tetap draft.
                </p>
            </div>
        </div>
    </section>

    <div class="bg-row">
        <button type="button" class="bg-btn go" style="padding:.8rem 1.6rem;font-size:1rem" wire:click="generate" wire:loading.attr="disabled" wire:target="generate">
            <span wire:loading.remove wire:target="generate">📖 Buat Buku</span><span wire:loading wire:target="generate">Memulai…</span>
        </button>
        @if($errors->any())<span class="bg-err" style="margin:0" role="alert">Masih ada isian di atas yang perlu diperbaiki.</span>@endif
    </div>

    @if($projects->isNotEmpty())
        <section class="bg-card">
            <h2 class="bg-h">Proyek terbaru</h2>
            <div class="bg-list">
                @foreach($projects as $project)
                    <a class="bg-line" href="{{ BookProjectView::getUrl(['record' => $project->id]) }}">
                        <span class="bg-emoji">{{ $project->type()['icon'] }}</span>
                        <span class="grow"><b>{{ $project->displayTitle() }}</b><br><span class="bg-help">{{ $project->type()['label'] }} · {{ number_format($project->wordCount()) }} kata · {{ $project->created_at->diffForHumans() }}</span></span>
                        @include('filament.pages.partials.book-project-status', ['p' => $project])
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    <div class="bg-tour" x-show="step >= 0" x-cloak role="dialog" aria-label="Panduan" x-on:keydown.escape.window="go(99)">
        <b x-text="`Langkah ${step + 1} dari ${tour.length}`"></b>
        <p style="margin:.4rem 0 .9rem" x-text="step >= 0 ? tour[step][1] : ''"></p>
        <div class="bg-row">
            <button type="button" class="bg-btn go" x-on:click="go(step + 1)" x-text="step === tour.length - 1 ? 'Selesai' : 'Lanjut'"></button>
            <button type="button" class="bg-btn" x-show="step > 0" x-on:click="go(step - 1)">Kembali</button>
            <button type="button" class="bg-btn" x-show="step < tour.length - 1" x-on:click="go(99)">Lewati</button>
        </div>
    </div>
</div>
</x-filament-panels::page>
