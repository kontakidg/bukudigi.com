// Layar utama: masuk, perpustakaan, catatan, statistik, setelan, dan perpindahan antar layar.
import { addOwn, editOwn, removeOwn } from 'bd/own';
import { S, shelf, paint, load, save, api, sync, native, shop, plugin, SITE, bookFile, removeOffline, isOffline, setState, marksOf, dropMark, secondsOn, streak, today } from 'bd/store';
import { h, icon, ib, sheet, closeSheet, sheetOpen, toast, confirmSheet, seg, toggle, minutes, debounce } from 'bd/ui';
import { Reader, markItem, shareText } from 'bd/reader';

const root = document.getElementById('app');
const main = h('main');
const tabs = h('nav', { class: 'tabs', 'aria-label': 'Menu utama' });
const App = plugin('App'), Browser = plugin('Browser'), Notif = plugin('LocalNotifications'), Bar = plugin('StatusBar'), Splash = plugin('SplashScreen');
let reader = null, offline = !navigator.onLine, expired = false, query = '', filter = 'all', refreshed = false, offers = [];
const jobs = new Map();

const TABS = [['', 'shelf', 'Perpustakaan'], ['catatan', 'note', 'Catatan'], ['statistik', 'chart', 'Statistik'], ['setelan', 'gear', 'Setelan']];
const route = () => location.hash.replace(/^#\/?/, '').split('/');
const pct = (b) => S.states[b.id]?.percent || 0;
// "dari" memberi tahu situs untuk menampilkan tombol Kembali ke aplikasi, dan aplikasi mana yang harus dibuka.
const from = !native ? 'web' : window.Capacitor?.getPlatform() === 'ios' ? 'ios' : shop ? 'situs' : 'play';
const visit = (path) => { const url = `${path}?dari=${from}`; return Browser ? Browser.open({ url: SITE + url }) : location.assign(url); };
const installed = () => matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
const buy = () => visit('/buku');
// Tanpa akun, pembaca tetap bisa memakai aplikasi untuk bukunya sendiri.
const guest = () => !S.user && (S.settings.guest || S.own.length > 0);

function theme() {
  const m = S.settings.appTheme;
  const dark = m === 'dark' || (m === 'auto' && matchMedia('(prefers-color-scheme: dark)').matches);
  document.documentElement.dataset.app = dark ? 'dark' : 'light';
  document.querySelector('meta[name=theme-color]').content = dark ? '#15141d' : '#f6f5f2';
  paint(dark ? '#15141d' : '#f6f5f2');
  Bar?.setStyle({ style: dark ? 'DARK' : 'LIGHT' }).catch(() => {});
}

function render() {
  const [r, id, mk] = route();
  if (r === 'masuk' || (!S.user && !guest())) { reader?.close(); reader = null; tabs.hidden = true; main.replaceChildren(login()); return; }
  if (r === 'buku') {
    const b = shelf().find((x) => x.id === +id);
    if (!b) { location.replace('#/'); return; }
    if (reader?.book.id === b.id) return;
    reader?.close();
    root.inert = true;
    reader = new Reader(document.body, b, { target: S.marks[mk]?.locator, onclose: () => { reader = null; root.inert = false; theme(); } });
    return;
  }
  reader?.close();
  tabs.hidden = false;
  tabs.replaceChildren(...TABS.map(([k, i, t]) => h('a', { href: `#/${k}`, 'aria-current': k === r ? 'page' : null }, icon(i), t)));
  main.replaceChildren(({ catatan: notes, statistik: stats, setelan: settings }[r] || library)());
}

// ── Masuk ──────────────────────────────────────────────────────────────
function login() {
  const err = h('p', { class: 'err', role: 'alert' });
  const email = h('input', { type: 'email', name: 'email', autocomplete: 'username', required: true, placeholder: 'nama@email.com' });
  const pass = h('input', { type: 'password', name: 'password', autocomplete: 'current-password', required: true });
  const btn = h('button', { class: 'btn' }, 'Masuk');
  const google = h('button', { type: 'button', class: 'btn soft', hidden: true, onclick: googleLogin }, 'Masuk dengan Google');
  api.session().then((s) => { google.hidden = !s.google; }, () => {});
  return h('section', { class: 'login' },
    h('img', { src: '/reader-app/icon-192.png', width: '76', height: '76', alt: '' }),
    h('h1', {}, 'Semua bukumu, siap dibaca'),
    h('p', { class: 'lead' }, shop ? 'Masuk dengan akun bukudigi.com yang kamu pakai saat membeli.' : 'Masuk dengan akun bukudigi.com milikmu.'),
    h('form', { onsubmit: async (e) => {
      e.preventDefault();
      err.textContent = '';
      btn.disabled = true;
      btn.textContent = 'Memeriksa…';
      try { await api.login(email.value.trim(), pass.value); expired = false; await refresh(); location.hash = '#/'; render(); } catch (x) { err.textContent = x.message; } finally { btn.disabled = false; btn.textContent = 'Masuk'; }
    } }, h('label', {}, 'Email', email), h('label', {}, 'Kata sandi', pass), err, btn, google),
    h('p', { class: 'links' }, h('button', { onclick: () => visit('/forgot-password') }, 'Lupa kata sandi'), shop && h('button', { onclick: () => visit('/register') }, 'Buat akun'), !native && !installed() && h('button', { onclick: () => visit('/aplikasi') }, 'Pasang di HP')),
    h('button', { class: 'btn soft', style: 'margin-top:26px', onclick: () => { S.settings.guest = true; save('settings'); location.hash = '#/'; render(); } }, 'Baca buku dari HP tanpa akun'));
}
const b64 = (u8) => btoa(String.fromCharCode(...u8)).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
async function googleLogin() {
  if (!native) { location.assign('/app/masuk/google'); return; }
  const v = b64(crypto.getRandomValues(new Uint8Array(48)));
  localStorage.setItem('bd-pkce', v);
  const c = b64(new Uint8Array(await crypto.subtle.digest('SHA-256', new TextEncoder().encode(v))));
  await Browser.open({ url: `${SITE}/app/masuk/google?challenge=${c}` });
}
async function deepLink(url) {
  const u = new URL(url);
  if (u.protocol === 'bukudigi:' && u.host === 'kembali') { Browser.close().catch(() => {}); return void refresh().then(redraw); }
  const code = u.searchParams.get('code'), v = localStorage.getItem('bd-pkce');
  if (u.protocol !== 'bukudigi:' || u.host !== 'login' || !code || !v) return;
  localStorage.removeItem('bd-pkce');
  Browser.close().catch(() => {});
  try { await api.exchange(code, v); expired = false; await refresh(); location.hash = '#/'; render(); } catch (e) { toast(e.message); }
}

// ── Perpustakaan ───────────────────────────────────────────────────────
function cover(b) {
  const plain = () => h('span', { class: 'nocover' }, b.title);
  if (!b.cover) return h('div', { class: 'cov' }, plain());
  const img = h('img', { src: b.cover.startsWith('/') ? SITE + b.cover : b.cover, alt: '', loading: 'lazy' });
  img.onerror = () => img.replaceWith(plain());
  return h('div', { class: 'cov' }, img);
}
function library() {
  const books = shelf();
  const reading = books.filter((b) => S.states[b.id] && !S.states[b.id].finished).sort((a, b) => S.states[b.id].at - S.states[a.id].at);
  const hero = reading[0];
  const grid = h('div', { class: 'grid' });
  const draw = () => {
    const q = query.toLowerCase();
    const list = books.filter((b) => (!q || `${b.title} ${b.author} ${b.category || ''}`.toLowerCase().includes(q))
      && (filter === 'all' || (filter === 'now' && reading.includes(b)) || (filter === 'done' && S.states[b.id]?.finished) || (filter === 'off' && isOffline(b)) || (filter === 'own' && b.own)));
    const last = (b) => S.states[b.id]?.at || b.added || 0;
    const key = { recent: (a, b) => last(b) - last(a), title: (a, b) => a.title.localeCompare(b.title, 'id'), author: (a, b) => a.author.localeCompare(b.author, 'id') }[S.settings.sort];
    grid.replaceChildren(...list.sort(key).map(card));
    if (!list.length) grid.append(h('p', { class: 'empty' }, q ? `Tidak ada buku yang cocok dengan “${query}”.` : { now: 'Belum ada buku yang sedang dibaca.', done: 'Belum ada buku yang tamat.', off: 'Belum ada buku yang tersimpan di HP ini.', own: 'Belum ada buku dari HP-mu.' }[filter] || ''));
  };
  const head = h('header', { class: 'head' }, h('h1', {}, 'Perpustakaan'), shop && h('button', { class: 'buy', onclick: buy }, 'Beli buku'), ib('plus', 'Tambah buku dari HP', addSheet), ib('more', 'Urutkan', () => sheet('Urutkan buku', seg('Urutan', [['recent', 'Terakhir dibaca'], ['title', 'Judul'], ['author', 'Penulis']], S.settings.sort, (v) => { S.settings.sort = v; save('settings'); draw(); }))));
  const note = expired ? h('button', { class: 'notice', onclick: () => confirmSheet('Masuk lagi', 'Sesi kamu berakhir. Buku yang tersimpan tetap ada setelah masuk dengan akun yang sama.', 'Masuk', () => { location.hash = '#/masuk'; }) }, 'Sesi berakhir. Ketuk untuk masuk lagi.') : guest() ? h('a', { class: 'notice', href: '#/masuk' }, 'Punya akun bukudigi.com? Masuk untuk melihat bukumu.') : offline && h('p', { class: 'notice' }, 'Sedang offline. Buku yang tersimpan tetap bisa dibaca.');
  if (!books.length) {
    const wait = !refreshed && !guest();
    return h('section', {}, head, note, h('div', { class: 'blank' }, icon('book', 44), h('h2', {}, wait ? 'Memuat buku…' : 'Belum ada buku'), !wait && h('p', {}, guest() ? 'Tambahkan file EPUB atau PDF dari HP-mu, lalu baca di sini.' : shop ? 'Buku yang kamu beli di bukudigi.com muncul di sini secara otomatis.' : 'Buku di akunmu muncul di sini secara otomatis.'), !wait && h('button', { class: 'btn', onclick: addSheet }, 'Tambah buku dari HP'), !wait && shop && h('button', { class: 'btn soft', onclick: buy }, 'Lihat katalog')), offerRow());
  }
  draw();
  const search = h('input', { type: 'search', placeholder: 'Cari judul atau penulis', 'aria-label': 'Cari buku', value: query });
  search.addEventListener('input', debounce(() => { query = search.value.trim(); draw(); }, 120));
  return h('section', {}, head, note,
    hero && h('a', { class: 'hero', href: `#/buku/${hero.id}` }, cover(hero), h('div', {}, h('small', {}, 'Lanjutkan membaca'), h('h2', {}, hero.title), h('p', {}, hero.author), h('div', { class: 'track' }, h('i', { style: `width:${pct(hero)}%` })), h('span', {}, `${Math.round(pct(hero))}% selesai`))),
    h('div', { class: 'find' }, icon('search', 20), search),
    h('div', { class: 'chips' }, [['all', 'Semua'], ['now', 'Sedang dibaca'], ['done', 'Tamat'], ['off', 'Tersimpan'], S.own.length && ['own', 'Dari HP']].filter(Boolean).map(([k, t]) => h('button', { class: 'chip', 'aria-pressed': String(filter === k), onclick: (e) => { filter = k; e.currentTarget.parentNode.querySelectorAll('button').forEach((x) => x.setAttribute('aria-pressed', String(x === e.currentTarget))); draw(); } }, t))),
    grid, offerRow(), shop && h('button', { class: 'more', onclick: buy }, 'Cari buku lain di bukudigi.com'));
}
/** Tawaran dari toko, di bawah rak. Dipilih di perangkat dari kategori yang sudah dibeli; isi rak tidak dikirim ke mana pun. */
function offerRow() {
  if (!shop || offline || !offers.length) return null;
  const have = new Set(S.books.map((b) => b.id)), likes = new Set(S.books.map((b) => b.category).filter(Boolean));
  const list = offers.filter((b) => !have.has(b.id)).sort((a, b) => likes.has(b.category) - likes.has(a.category)).slice(0, 10);
  return list.length > 0 && h('div', { class: 'offers' }, h('h2', {}, 'Pilihan dari bukudigi'),
    h('div', { class: 'strip' }, list.map((b) => h('button', { onclick: () => visit(`/buku/${b.slug}`), 'aria-label': `Lihat ${b.title}, ${b.price}` }, cover(b), h('h3', {}, b.title), h('p', {}, b.price)))));
}

// ── Buku dari HP ───────────────────────────────────────────────────────
function addSheet() {
  const btn = h('button', { class: 'btn', onclick: () => input.click() }, 'Pilih file');
  const input = h('input', { type: 'file', multiple: true, hidden: true, accept: '.epub,.pdf,application/epub+zip,application/pdf', onchange: async () => {
    const list = [...input.files];
    if (!list.length) return;
    btn.disabled = true;
    const bad = [];
    let done = 0, last = null;
    for (const [i, f] of list.entries()) {
      btn.textContent = list.length > 1 ? `Menambahkan ${i + 1} dari ${list.length}…` : 'Menambahkan…';
      try { last = await addOwn(f); if (!last.again) done++; } catch (e) { console.warn(e); bad.push([f.name, e.message]); }
    }
    closeSheet();
    filter = 'all'; query = '';
    if (!reader) render();
    if (bad.length) sheet(bad.length > 1 ? `${bad.length} file belum bisa ditambahkan` : 'File belum bisa ditambahkan', [done > 0 && h('p', { class: 'lead' }, `${done} buku lain sudah masuk ke rak.`), h('ul', { class: 'bad' }, bad.map(([n, m]) => h('li', {}, h('b', {}, n), h('p', {}, m))))]);
    else if (done > 1) toast(`${done} buku ditambahkan.`);
    else toast(done ? `“${last.book.title}” ditambahkan.` : 'Buku ini sudah ada di rakmu.', { label: 'Baca', run: () => { location.hash = `#/buku/${last.book.id}`; } });
  } });
  sheet('Tambah buku dari HP', [h('p', { class: 'lead' }, 'Pilih file EPUB atau PDF milikmu. Bisa beberapa sekaligus.'),
    h('p', { class: 'hint', style: 'margin:10px 0 18px' }, 'File hanya disimpan di perangkat ini dan tidak diunggah ke bukudigi. Simpan juga file aslinya, karena bukunya ikut hilang kalau aplikasi dihapus.'), input, btn]);
}
function editSheet(b) {
  const t = h('input', { value: b.title, required: true, maxLength: 300 }), a = h('input', { value: b.author, maxLength: 200 });
  sheet('Ubah judul dan penulis', h('form', { class: 'form', onsubmit: async (e) => { e.preventDefault(); await editOwn(b, t.value, a.value); closeSheet(); render(); } }, h('label', {}, 'Judul', t), h('label', {}, 'Penulis', a), h('button', { class: 'btn' }, 'Simpan')));
}
function card(b) {
  const st = S.states[b.id], off = isOffline(b), job = jobs.get(b.id);
  const label = b.own && !off ? 'File hilang' : b.preparing ? 'Sedang disiapkan' : !b.can_fetch && !off ? 'Masa unduh habis' : st?.finished ? 'Tamat' : st ? `${Math.round(st.percent)}%` : 'Belum dibaca';
  return h('article', { class: 'card', 'data-id': b.id },
    h('a', { href: b.preparing ? '#/' : `#/buku/${b.id}`, 'aria-label': `Baca ${b.title}` }, cover(b), st && !st.finished && h('div', { class: 'track' }, h('i', { style: `width:${st.percent}%` })), h('h3', {}, b.title), h('p', {}, b.author || (b.own && 'Dari HP'))),
    h('footer', {}, h('span', { class: 'st' }, job ?? label, off && !job && h('span', { class: 'off', title: 'Tersimpan offline', role: 'img', 'aria-label': 'Tersimpan offline' }, icon('check', 14))), ib('more', `Pilihan untuk ${b.title}`, () => bookSheet(b))));
}
function bookSheet(b) {
  const st = S.states[b.id], off = isOffline(b);
  const size = b.formats.reduce((a, f) => a + (S.offline[`${b.id}:${f}`] || 0), 0);
  const row = (i, t, fn, c = '') => h('li', {}, h('button', { class: c, onclick: () => { closeSheet(); fn(); } }, icon(i), t));
  sheet(b.title, [
    b.own && h('p', { class: 'hint' }, 'Buku dari HP. Hanya ada di perangkat ini.'),
    h('p', { class: 'hint' }, [b.author, b.category, b.pages && `${b.pages} halaman`, b.formats.map((f) => f.toUpperCase()).join(' dan ')].filter(Boolean).join(' · ')),
    b.can_fetch && b.fetch_until && !off && h('p', { class: 'hint' }, `Simpan sebelum ${new Date(b.fetch_until).toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' })} supaya tetap bisa dibaca setelah masa unduh habis.`),
    !b.own && !b.can_fetch && !b.preparing && h('p', { class: 'hint' }, off ? 'Masa unduh sudah habis. Jangan hapus salinan di HP ini karena tidak bisa diunduh lagi.' : 'Masa unduh sudah habis.'),
    h('ul', { class: 'menu' },
      !b.preparing && (b.can_fetch || off) && row('book', st ? 'Lanjut baca' : 'Mulai baca', () => { location.hash = `#/buku/${b.id}`; }),
      b.can_fetch && b.formats.some((f) => !S.offline[`${b.id}:${f}`]) && row('down', 'Simpan untuk dibaca offline', () => download(b)),
      b.own && row('note', 'Ubah judul dan penulis', () => editSheet(b)),
      b.own && row('trash', `Hapus buku ini (${(size / 1048576).toFixed(1).replace('.', ',')} MB)`, () => confirmSheet('Hapus buku ini?', 'Salinan di aplikasi, posisi baca, dan sorotannya dihapus. File asli di HP-mu tidak tersentuh.', 'Hapus', async () => { await removeOwn(b); render(); })),
      !b.own && off && row('trash', `Hapus dari HP ini (${(size / 1048576).toFixed(1).replace('.', ',')} MB)`, () => confirmSheet('Hapus dari HP ini?', b.can_fetch ? 'Posisi baca dan catatan tetap tersimpan. Bukunya bisa diunduh lagi.' : 'Masa unduh buku ini sudah habis, jadi buku TIDAK bisa diunduh lagi setelah dihapus.', 'Hapus', async () => { await removeOffline(b); render(); })),
      row('check', st?.finished ? 'Tandai belum tamat' : 'Tandai sudah tamat', () => { setState(b.id, { locator: st?.locator || { m: b.formats[0] || 'pdf' }, percent: st?.finished ? Math.min(st.percent, 99) : 100, finished: !st?.finished }); render(); }),
      marksOf(b.id, 'highlight').length > 0 && row('share', 'Bagikan semua sorotan', () => shareText(exportNotes(b), b.title)))]);
}
async function download(b) {
  const show = (t) => { jobs.set(b.id, t); const e = document.querySelector(`.card[data-id="${b.id}"] .st`); if (e) e.textContent = t; };
  try {
    for (const f of b.formats) await bookFile(b, f, (p) => show(`${f.toUpperCase()} ${Math.round(p * 100)}%`));
    toast(isOffline(b) ? 'Tersimpan. Bisa dibaca tanpa internet.' : 'Memori HP penuh, buku belum tersimpan.');
  } catch (e) { toast(e.message, { label: 'Coba lagi', run: () => download(b) }); }
  jobs.delete(b.id);
  if (!reader) render();
}

// ── Catatan ────────────────────────────────────────────────────────────
const exportNotes = (b) => `${[b.title, b.author].filter(Boolean).join('\n')}\n\n${marksOf(b.id, 'highlight').sort((x, y) => x.locator.s - y.locator.s || x.locator.a - y.locator.a).map((m) => `“${m.excerpt}”${m.note ? `\nCatatan: ${m.note}` : ''}`).join('\n\n')}`;
function notes() {
  const groups = shelf().map((b) => [b, marksOf(b.id, 'highlight').sort((x, y) => y.at - x.at)]).filter(([, l]) => l.length);
  return h('section', {}, h('header', { class: 'head' }, h('h1', {}, 'Catatan')),
    groups.length ? groups.map(([b, l]) => h('div', { class: 'group' }, h('header', {}, h('h2', {}, b.title), ib('share', `Bagikan sorotan ${b.title}`, () => shareText(exportNotes(b), b.title))),
      h('ul', { class: 'marks' }, l.map((m) => markItem(m, () => { location.hash = `#/buku/${b.id}/${m.uuid}`; }, () => confirmSheet('Hapus sorotan?', b.own ? 'Sorotan dan catatannya dihapus.' : 'Sorotan dan catatannya hilang dari semua perangkatmu.', 'Hapus', () => { dropMark(m); render(); }))))))
      : h('div', { class: 'blank' }, icon('note', 44), h('h2', {}, 'Belum ada sorotan'), h('p', {}, 'Saat membaca, tekan lama pada teks lalu pilih warna. Semua sorotan terkumpul di sini.')));
}

// ── Statistik ──────────────────────────────────────────────────────────
function stats() {
  const goal = S.settings.goal * 60, now = secondsOn(today()), st = streak();
  const days = Array.from({ length: 7 }, (_, i) => { const d = new Date(); d.setDate(d.getDate() - 6 + i); return [d, secondsOn(today(d))]; });
  const max = Math.max(goal, ...days.map(([, s]) => s));
  const total = [...new Set([...Object.keys(S.days), ...Object.keys(S.otherDays)])].reduce((a, d) => a + secondsOn(d), 0);
  const k = Math.min(1, now / goal), C = 2 * Math.PI * 54;
  const ring = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
  ring.setAttribute('viewBox', '0 0 128 128');
  ring.setAttribute('aria-hidden', 'true');
  for (const [c, off] of [['r0', 0], ['r1', C * (1 - k)]]) { const e = document.createElementNS('http://www.w3.org/2000/svg', 'circle'); e.setAttribute('cx', 64); e.setAttribute('cy', 64); e.setAttribute('r', 54); e.setAttribute('class', c); e.setAttribute('stroke-dasharray', C); e.setAttribute('stroke-dashoffset', off); ring.append(e); }
  return h('section', {}, h('header', { class: 'head' }, h('h1', {}, 'Statistik')),
    h('div', { class: 'goal' }, h('div', { class: 'ring' }, ring, h('b', {}, Math.round(now / 60)), h('small', {}, `dari ${S.settings.goal} menit`)), h('div', {}, h('h2', {}, k >= 1 ? 'Target hari ini tercapai' : now ? `${Math.ceil((goal - now) / 60)} menit lagi hari ini` : 'Belum membaca hari ini'), h('p', {}, st ? `${st} hari berturut-turut membaca` : 'Baca satu menit untuk memulai rentetan'))),
    h('div', { class: 'week', role: 'img', 'aria-label': `Menit baca tujuh hari terakhir: ${days.map(([, s]) => Math.round(s / 60)).join(', ')}` }, days.map(([d, s]) => h('div', { class: s >= goal ? 'hit' : '' }, h('small', {}, s ? Math.round(s / 60) : ''), h('i', { style: `height:${Math.max(3, (100 * s) / max)}%` }), h('span', {}, d.toLocaleDateString('id-ID', { weekday: 'short' }))))),
    h('dl', { class: 'facts' }, [['Total waktu baca', minutes(total)], ['Buku tamat', shelf().filter((b) => S.states[b.id]?.finished).length], ['Sorotan', shelf().reduce((a, b) => a + marksOf(b.id, 'highlight').length, 0)]].map(([t, v]) => h('div', {}, h('dt', {}, t), h('dd', {}, v)))),
    seg('Target harian', [[10, '10 mnt'], [15, '15 mnt'], [30, '30 mnt'], [60, '60 mnt']], S.settings.goal, (v) => { S.settings.goal = v; save('settings'); render(); }));
}

// ── Setelan ────────────────────────────────────────────────────────────
async function remind(time) {
  S.settings.remind = time;
  save('settings');
  await Notif.cancel({ notifications: [{ id: 1 }] }).catch(() => {});
  if (!time) return true;
  if ((await Notif.requestPermissions()).display !== 'granted') { toast('Izinkan notifikasi di setelan HP dulu.'); S.settings.remind = ''; save('settings'); return false; }
  const [hour, minute] = time.split(':').map(Number);
  await Notif.schedule({ notifications: [{ id: 1, title: 'Waktunya membaca', body: `Lanjutkan bukumu, ${S.settings.goal} menit saja.`, schedule: { on: { hour, minute }, allowWhileIdle: true } }] });
  return true;
}
let installEvent = null, installing = '';
const installState = (s) => { installing = s; if (!reader && !sheetOpen() && route()[0] === 'setelan') render(); };
// Android memberi kabar "appinstalled" sebelum ikonnya muncul, jadi keberadaan aplikasinya diperiksa sendiri.
const canCheck = /Android/.test(navigator.userAgent) && 'getInstalledRelatedApps' in navigator;
async function watchInstall() {
  installState('busy');
  const began = Date.now();
  while (installing === 'busy' && Date.now() - began < 120000) {
    await new Promise((r) => setTimeout(r, 1500));
    if (canCheck && (await navigator.getInstalledRelatedApps().catch(() => [])).some((a) => a.platform === 'webapp')) return installState('done');
  }
  if (installing === 'busy') installState('');
}
addEventListener('appinstalled', () => { installEvent = null; if (installing !== 'busy') watchInstall(); setTimeout(() => installing === 'busy' && installState('done'), canCheck ? 30000 : 1500); });
addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); installEvent = e; if (!reader && route()[0] === 'setelan') render(); });
function settings() {
  const used = Object.values(S.offline).reduce((a, b) => a + b, 0);
  const ios = /iPhone|iPad/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  const time = h('input', { type: 'time', value: S.settings.remind || '20:00', 'aria-label': 'Jam pengingat', hidden: !S.settings.remind, onchange: (e) => remind(e.target.value) });
  return h('section', {}, h('header', { class: 'head' }, h('h1', {}, 'Setelan')),
    installing && h('div', { class: 'install', role: 'status' }, h('h2', {}, installing === 'done' ? 'Aplikasi terpasang' : 'Sedang memasang…'), h('p', {}, installing === 'done' ? 'Cari ikon bukudigi di layar utama.' : 'Tunggu sebentar, jangan tutup halaman ini.'), installing !== 'done' && h('div', { class: 'track wait' }, h('i'))),
    !installing && !native && !installed() && (installEvent || ios) && h('div', { class: 'install' }, h('h2', {}, 'Pasang di HP'), h('p', {}, ios ? 'Di Safari, ketuk tombol Bagikan, lalu pilih “Tambah ke Layar Utama”.' : 'Buka langsung dari layar utama, layar penuh, dan tetap jalan saat offline.'), installEvent && h('button', { class: 'btn', onclick: async () => { const e = installEvent; installEvent = null; e.prompt(); if ((await e.userChoice).outcome !== 'accepted') return render(); if (!installing) watchInstall(); } }, 'Pasang aplikasi')),
    seg('Warna aplikasi', [['auto', 'Ikuti HP'], ['light', 'Terang'], ['dark', 'Gelap']], S.settings.appTheme, (v) => { S.settings.appTheme = v; save('settings'); theme(); }),
    native && h('div', {}, toggle('Pengingat membaca harian', !!S.settings.remind, async (v) => { const ok = await remind(v ? time.value : ''); if (!ok) render(); else time.hidden = !v; }), time),
    h('div', { class: 'field line' }, h('span', {}, 'Buku tersimpan di HP ini', h('b', {}, `${(used / 1048576).toFixed(1).replace('.', ',')} MB`))),
    S.user && h('div', { class: 'field line' }, h('span', {}, 'Sinkronisasi', h('small', {}, 'Posisi baca, sorotan, dan statistik')), h('button', { class: 'chip', onclick: async (e) => { const b = e.currentTarget; b.textContent = 'Menyinkronkan…'; await refresh(true); render(); } }, 'Sinkronkan')),
    !S.user ? h('div', { class: 'account' }, h('b', {}, 'Belum masuk'), h('p', {}, 'Masuk supaya buku bukudigi, posisi baca, dan sorotanmu ikut di semua perangkat.'), h('a', { class: 'btn', style: 'margin-top:16px', href: '#/masuk' }, 'Masuk')) : h('div', { class: 'account' }, h('b', {}, S.user.name), h('p', {}, S.user.email),
      h('div', { class: 'row2' }, h('button', { class: 'btn soft', onclick: () => visit('/profile') }, 'Kelola akun'), h('button', { class: 'btn soft', onclick: () => confirmSheet('Keluar dari aplikasi?', 'Buku bukudigi di HP ini dihapus dan bisa diunduh lagi setelah masuk. Buku yang kamu tambahkan sendiri tetap ada.', 'Keluar', async () => { await sync().catch(() => {}); await api.logout(); location.hash = '#/'; render(); }) }, 'Keluar'))),
    h('p', { class: 'links' }, h('button', { onclick: () => visit('/info/bantuan') }, 'Bantuan'), h('button', { onclick: () => visit('/info/privasi') }, 'Privasi'), h('button', { onclick: () => visit('/kontak') }, 'Kontak'), h('button', { onclick: () => visit('/reader-app/suara/LISENSI.txt') }, 'Lisensi suara')));
}

// ── Jalan ──────────────────────────────────────────────────────────────
async function refresh(loud) {
  try {
    await api.library();
    offline = expired = false;
    await sync();
    if (loud) toast('Semua sudah terbaru.');
  } catch (e) {
    if (e.status === 401) { if (S.user) expired = true; } else if (e.status === 0) offline = true;
    if (loud) toast(e.message);
  }
  refreshed = true;
  if (shop && !offers.length && !offline) api.offers().then((l) => { offers = l; if (!route()[0]) redraw(); }, () => {});
}
const redraw = () => { if (!reader && !sheetOpen() && !/INPUT|TEXTAREA/.test(document.activeElement?.tagName)) render(); };

root.append(main, tabs);
await load().catch((e) => { console.error(e); });
theme();
matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => !reader && theme());
addEventListener('hashchange', render);
// Tombol Kembali saat lembar terbuka: tutup lembarnya dulu, tetap di layar yang sama.
let here = location.hash;
addEventListener('popstate', () => { if (sheetOpen() && reader && !location.hash.startsWith('#/buku')) { closeSheet(); history.pushState(null, '', here); return; } here = location.hash; });
addEventListener('online', () => refresh().then(redraw));
addEventListener('offline', () => { offline = true; redraw(); });
document.addEventListener('visibilitychange', () => { if (!document.hidden && S.user && !reader) refresh().then(redraw); });
if (native) {
  App.addListener('backButton', () => { const lb = document.querySelector('.lightbox'); if (lb) lb.remove(); else if (closeSheet()) ; else if (reader) location.hash = '#/'; else if (route()[0]) location.hash = '#/'; else App.exitApp(); });
  App.addListener('appUrlOpen', (e) => deepLink(e.url));
} else if ('serviceWorker' in navigator) navigator.serviceWorker.register(`/app-sw.js?v=${document.body.dataset.v}`, { scope: '/app' }).catch((e) => console.warn(e));

if (S.user || guest()) render();
await refresh();
if (reader) { /* biarkan pembaca tetap terbuka */ } else redraw();
Splash?.hide().catch(() => {});
