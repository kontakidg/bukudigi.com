// Menyalin aplikasi Reader dari public/reader-app ke www/ dengan halaman pembuka khusus APK/iPhone.
// BD_SITE=http://... node build.mjs  → arahkan ke server lain saat menguji.
import { cp, rm, mkdir, writeFile, copyFile } from 'node:fs/promises';
import { createHash } from 'node:crypto';

const site = process.env.BD_SITE || 'https://bukudigi.com';
await rm('www', { recursive: true, force: true });
await mkdir('www');
await cp('../public/reader-app', 'www/reader-app', { recursive: true });
// Bawaan tanpa tombol beli. APK situs menimpanya lewat android/app/src/situs/assets/public/flavor.js.
await writeFile('www/flavor.js', 'window.BD_SHOP=false;\n');
await copyFile('node_modules/@capacitor/core/dist/capacitor.js', 'www/capacitor.js');

const mods = ['store', 'voice', 'narator', 'ui', 'epub', 'textview', 'pdf', 'own', 'reader', 'app'];
const map = JSON.stringify({ imports: Object.fromEntries(mods.map((m) => [`bd/${m}`, `/reader-app/${m}.js`])) });
const boot = `window.BD_SITE=${JSON.stringify(site)};`;
const sha = (s) => `'sha256-${createHash('sha256').update(s).digest('base64')}'`;
const csp = `default-src 'self'; script-src 'self' 'wasm-unsafe-eval' ${sha(map)} ${sha(boot)}; worker-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' https: blob: data: ${site}; font-src 'self' blob: data:; media-src blob: data:; connect-src 'self' ${site}; object-src 'none'; frame-src 'none'; base-uri 'none'; form-action 'none'`;
await writeFile('www/index.html', `<!DOCTYPE html>
<html lang="id" data-app="dark">
<head>
<meta charset="UTF-8">
<meta http-equiv="Content-Security-Policy" content="${csp}">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#15141d">
<title>bukudigi</title>
<link rel="stylesheet" href="/reader-app/style.css">
<script>${boot}</script>
<script src="/flavor.js"></script>
<script src="/capacitor.js"></script>
<script type="importmap">${map}</script>
<script type="module" src="/reader-app/app.js"></script>
</head>
<body><div id="app"></div></body>
</html>
`);
console.log('www siap untuk', site);
