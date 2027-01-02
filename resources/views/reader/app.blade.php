<!DOCTYPE html>
<html lang="id" data-app="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#15141d">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="bukudigi">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <title>bukudigi Reader</title>
    <link rel="manifest" href="/app.webmanifest">
    <link rel="icon" type="image/png" href="/reader-app/icon-192.png">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <link rel="stylesheet" href="/reader-app/style.css?v={{ $version }}">
    <script type="importmap">{!! $map !!}</script>
    <script type="module" src="/reader-app/app.js?v={{ $version }}"></script>
</head>
<body data-v="{{ $version }}">
<div id="app"></div>
<noscript>Aplikasi ini membutuhkan JavaScript.</noscript>
</body>
</html>
