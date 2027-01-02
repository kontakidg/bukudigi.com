@props(['book'])

<a href="{{ route('books.show', $book) }}" class="group flex flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm transition hover:border-brand-500 hover:shadow-md">
    <div class="relative aspect-[3/4] overflow-hidden bg-slate-100">
        @if($book->cover_path)
            <x-book-cover :src="\Illuminate\Support\Str::startsWith($book->cover_path, ['http://', 'https://']) ? $book->cover_path : asset('storage/'.$book->cover_path)" :alt="'Sampul ebook '.$book->title" />
        @else
            <div class="flex h-full w-full items-center justify-center bg-gradient-to-br from-brand-100 to-brand-300 text-brand-700">
                <svg class="h-16 w-16" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25"/>
                </svg>
            </div>
        @endif
    </div>
    <div class="flex flex-1 flex-col p-3">
        {{-- Label ditaruh di bawah gambar supaya tidak menutupi judul di sampul --}}
        @if($book->category || $book->epub_master_path)
            <div class="mb-2 flex flex-wrap items-center gap-1">
                @if($book->category)
                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-700">
                        {{ $book->category->name }}
                    </span>
                @endif
                @if($book->epub_master_path)
                    <span class="rounded-full bg-indigo-600/95 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-white" title="Tersedia format PDF + EPUB">
                        📖 EPUB
                    </span>
                @endif
            </div>
        @endif
        <h3 class="line-clamp-2 text-sm font-semibold text-slate-900 group-hover:text-brand-600">
            {{ $book->title }}
        </h3>
        <p class="mt-1 text-xs text-slate-500">{{ $book->displayAuthor() }}</p>
        @if($book->rating_count > 0)
            <div class="mt-1 flex items-center gap-1">
                <svg class="h-3.5 w-3.5 text-amber-400" fill="currentColor" viewBox="0 0 20 20">
                    <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.286 3.957a1 1 0 00.95.69h4.162c.969 0 1.371 1.24.588 1.81l-3.367 2.446a1 1 0 00-.364 1.118l1.287 3.957c.3.921-.755 1.688-1.54 1.118l-3.366-2.446a1 1 0 00-1.175 0l-3.367 2.446c-.784.57-1.838-.197-1.539-1.118l1.287-3.957a1 1 0 00-.364-1.118L2.98 9.384c-.783-.57-.38-1.81.588-1.81h4.162a1 1 0 00.95-.69l1.286-3.957z"/>
                </svg>
                <span class="text-xs font-semibold text-slate-700">{{ number_format($book->rating_avg, 1) }}</span>
                <span class="text-[10px] text-slate-400">({{ $book->rating_count }})</span>
            </div>
        @endif
        <div class="mt-auto pt-3">
            @if($isPromoMode ?? false)
                <span class="text-base font-bold text-green-600">GRATIS</span>
                <span class="ml-1 text-xs text-slate-400 line-through">{{ $book->formattedPrice() }}</span>
            @else
                <span class="text-base font-bold text-brand-600">{{ $book->formattedPrice() }}</span>
            @endif
        </div>
    </div>
</a>
