<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Masuk ke aplikasi bukudigi</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f6f5f2; color: #1d1b2e; font: 16px/1.5 system-ui, sans-serif; }
        main { max-width: 22rem; padding: 2rem; text-align: center; }
        h1 { font-size: 1.35rem; margin: 1rem 0 .4rem; }
        button, a.go { display: block; width: 100%; box-sizing: border-box; margin-top: 1.5rem; padding: .95rem; border: 0; border-radius: 14px; background: #4f46e5; color: #fff; font: 600 1rem system-ui, sans-serif; text-decoration: none; cursor: pointer; }
    </style>
</head>
<body>
<main>
    <img src="/reader-app/icon-192.png" width="72" height="72" alt="">
    @if($link)
        <h1>Satu langkah lagi</h1>
        <p>Ketuk tombol ini untuk kembali ke aplikasi.</p>
        <a class="go" href="{{ $link }}">Buka aplikasi bukudigi</a>
    @else
        <h1>Masuk ke aplikasi bukudigi</h1>
        <p>Akun: <strong>{{ auth()->user()->email }}</strong></p>
        <form method="post" action="{{ route('app.native.code') }}">@csrf<button>Lanjutkan</button></form>
    @endif
</main>
</body>
</html>
