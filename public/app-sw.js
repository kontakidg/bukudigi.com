// Service worker aplikasi Reader: cangkang aplikasi tetap terbuka tanpa internet.
// Berkas buku TIDAK lewat sini; disimpan aplikasi di IndexedDB dan dihapus saat keluar.
const V = new URL(location.href).searchParams.get('v') || '0';
const SHELL = `bd-shell-${V}`;
const q = `?v=${V}`;
const FILES = [
  ...['store', 'voice', 'narator', 'ui', 'epub', 'textview', 'pdf', 'own', 'reader', 'app'].map((m) => `/reader-app/${m}.js${q}`),
  `/reader-app/style.css${q}`, '/app.webmanifest', '/reader-app/icon-192.png',
  ...['pekerja.js', 'ort.js', 'ort-benang.js'].map((f) => `/reader-app/suara/${f}`),
  '/reader-app/pdfjs/pdf.min.js', '/reader-app/pdfjs/pdf.worker.min.js',
];
addEventListener('install', (e) => e.waitUntil((async () => {
  const c = await caches.open(SHELL);
  await c.addAll([...FILES, '/app'].map((u) => new Request(u, { cache: 'reload' })));
  await skipWaiting();
})()));
addEventListener('activate', (e) => e.waitUntil((async () => {
  for (const k of await caches.keys()) if (k.startsWith('bd-shell-') && k !== SHELL) await caches.delete(k);
  await clients.claim();
})()));
const keep = async (name, req) => {
  const c = await caches.open(name);
  const hit = await c.match(req);
  if (hit) return hit;
  const r = await fetch(req);
  if (r.ok || r.type === 'opaque') c.put(req, r.clone());
  return r;
};
addEventListener('fetch', (e) => {
  const { request: r } = e;
  if (r.method !== 'GET') return;
  const u = new URL(r.url);
  const own = u.origin === location.origin;
  if (r.mode === 'navigate') {
    if (own && u.pathname === '/app') {
      e.respondWith((async () => {
        const saved = () => caches.match('/app');
        try {
          const late = new Promise((ok) => setTimeout(ok, 3000));
          const res = await Promise.race([fetch(r), late]);
          return res?.ok ? res : (await saved()) || res || fetch(r);
        } catch { return (await saved()) || Response.error(); }
      })());
    }
  } else if (own && u.pathname.startsWith('/reader-app/suara/') && !u.pathname.endsWith('.js')) {
    // Berkas suara disimpan aplikasi sendiri dan bertahan saat versi aplikasi berganti.
    e.respondWith((async () => (await caches.match(r, { cacheName: 'bd-suara-1' })) || fetch(r))());
  } else if (own && (u.pathname.startsWith('/reader-app/') || u.pathname === '/app.webmanifest')) e.respondWith(keep(SHELL, r));
  else if (r.destination === 'image') e.respondWith(keep('bd-covers', r));
});
