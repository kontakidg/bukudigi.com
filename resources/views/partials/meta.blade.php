@php
    $metaTitle = $title ?? 'Toko Ebook Indonesia: Beli Buku Digital PDF & EPUB | bukudigi.com';
    $metaDesc  = $description ?? \App\Models\Setting::get('site_tagline_meta', 'Toko buku digital: ebook PDF & EPUB pilihan. Baca online atau download, watermark personal, instan setelah bayar.');
    $metaImg   = $image ?? asset('og-default.png');
    $metaType  = $ogType ?? 'website';
    // Halaman 2 dst. punya isi sendiri, jadi canonical-nya menunjuk ke dirinya sendiri
    $pageNo = is_numeric(request()->query('page')) ? (int) request()->query('page') : 1;
    $canonical = $canonical ?? url()->current() . ($pageNo > 1 ? '?page=' . $pageNo : '');
    $metaKeywords = $keywords ?? 'toko ebook, beli ebook, ebook indonesia, buku digital, ebook pdf, ebook epub, baca buku online';
    $robotsContent = ($noindex ?? false) ? 'noindex, follow' : 'index, follow, max-image-preview:large, max-snippet:-1';
    // Image dimensions — set 1200x630 untuk OG cards (default), false untuk image cover langsung yg portrait
    $imgWidth = $imageWidth ?? 1200;
    $imgHeight = $imageHeight ?? 630;
@endphp

<title>{{ $metaTitle }}</title>
<meta name="description" content="{{ $metaDesc }}">
<meta name="keywords" content="{{ $metaKeywords }}">
<link rel="canonical" href="{{ $canonical }}">
<meta name="robots" content="{{ $robotsContent }}">

{{-- Open Graph (Facebook, WhatsApp, Telegram, LinkedIn) --}}
<meta property="og:type" content="{{ $metaType }}">
<meta property="og:title" content="{{ $metaTitle }}">
<meta property="og:description" content="{{ $metaDesc }}">
<meta property="og:image" content="{{ $metaImg }}">
<meta property="og:image:secure_url" content="{{ $metaImg }}">
<meta property="og:image:type" content="{{ \Illuminate\Support\Str::endsWith(parse_url($metaImg, PHP_URL_PATH) ?? '', ['.jpg', '.jpeg']) ? 'image/jpeg' : 'image/png' }}">
@if($imgWidth && $imgHeight)
    <meta property="og:image:width" content="{{ $imgWidth }}">
    <meta property="og:image:height" content="{{ $imgHeight }}">
@endif
<meta property="og:url" content="{{ $canonical }}">
<meta property="og:site_name" content="bukudigi.com">
<meta property="og:locale" content="id_ID">
@if(config('services.facebook.app_id'))
    <meta property="fb:app_id" content="{{ config('services.facebook.app_id') }}">
@endif

{{-- Twitter Card --}}
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $metaTitle }}">
<meta name="twitter:description" content="{{ $metaDesc }}">
<meta name="twitter:image" content="{{ $metaImg }}">

{{-- JSON-LD structured data (kalau di-pass dari view) --}}
@isset($jsonLd)
    <script type="application/ld+json">{!! json_encode($jsonLd, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endisset
