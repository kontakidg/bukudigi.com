{{-- Selalu tampil di dashboard penulis --}}
<div class="mb-6 space-y-3">
    <details class="card p-5" @if($open ?? false) open @endif>
        <summary class="cursor-pointer font-semibold">📤 Cara upload buku</summary>
        <div class="prose prose-slate mt-3 max-w-none text-sm">@include('author.partials.upload-guide')</div>
    </details>
    <details class="card p-5">
        <summary class="cursor-pointer font-semibold">📜 Syarat dan Ketentuan Penulis
            <span class="text-xs font-normal text-slate-500">· ditandatangani {{ $author->terms_signature }}, {{ $author->terms_accepted_at->translatedFormat('d F Y') }}</span>
        </summary>
        <div class="prose prose-slate mt-3 max-w-none text-sm">@include('author.partials.terms-body')</div>
    </details>
</div>
