@props(['url', 'media', 'description'])
<a href="https://www.pinterest.com/pin/create/button/?{{ http_build_query(compact('url', 'media', 'description')) }}"
   target="_blank" rel="noopener"
   class="inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-xs font-semibold text-white shadow-sm transition hover:opacity-90"
   style="background-color:#E60023"
   title="Simpan ke Pinterest">
    <x-pin-icon class="h-4 w-4" />
    Pinterest
</a>
