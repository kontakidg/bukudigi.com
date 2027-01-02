// Penyimpanan di perangkat (IndexedDB), API bukudigi, dan sinkronisasi antar perangkat.
export const native = !!window.Capacitor?.isNativePlatform?.();
export const plugin = (name) => (native ? window.capacitorExports.registerPlugin(name) : null);
// Tombol beli: ada di web dan APK situs. Versi Play Store dan iPhone tidak boleh punya (aturan pembayaran toko).
export const shop = !native || window.BD_SHOP === true;
export const SITE = native ? (window.BD_SITE || 'https://bukudigi.com') : '';

export const keys = window.Capacitor?.getPlatform?.() === 'android' ? plugin('ReaderKeys') : null;
export const paint = (color) => keys?.paint({ color }).catch(() => {});

// ── IndexedDB ──────────────────────────────────────────────────────────
let dbp;
const db = () => (dbp ??= new Promise((ok, no) => {
  const r = indexedDB.open('bukudigi-reader', 1);
  r.onupgradeneeded = () => ['kv', 'files'].forEach((s) => r.result.createObjectStore(s));
  r.onsuccess = () => ok(r.result);
  r.onerror = () => no(r.error);
}));
async function tx(store, mode, fn) {
  const t = (await db()).transaction(store, mode, { durability: store === 'files' ? 'strict' : 'default' }); // berkas buku benar-benar tertulis sebelum dianggap tersimpan
  const req = fn(t.objectStore(store));
  return new Promise((ok, no) => {
    t.oncomplete = () => ok(req?.result);
    t.onerror = t.onabort = () => no(t.error);
  });
}
const kvGet = (k) => tx('kv', 'readonly', (s) => s.get(k));
const kvSet = (k, v) => tx('kv', 'readwrite', (s) => s.put(v, k));
export const files = {
  get: (k) => tx('files', 'readonly', (s) => s.get(k)),
  put: (k, v) => tx('files', 'readwrite', (s) => s.put(v, k)),
  del: (k) => tx('files', 'readwrite', (s) => s.delete(k)),
  keys: () => tx('files', 'readonly', (s) => s.getAllKeys()),
};

// ── Keadaan aplikasi ───────────────────────────────────────────────────
export const DEFAULTS = {
  appTheme: 'dark', theme: 'dark', darkFirst: true, font: 'serif', size: 19, line: 1.6, margin: 22, align: 'auto', flow: 'page',
  dim: 0, awake: true, onehand: false, volume: true, goal: 15, rate: 1, narrator: 'auto', voiceId: 'wanita', voiceEn: 'wanita', cpm: 1000, remind: '', sort: 'recent', guest: false,
};
export const db0 = { user: null, books: [], own: [], states: {}, marks: {}, days: {}, otherDays: {}, settings: { ...DEFAULTS }, offline: {}, dirty: { states: [], marks: [], days: [] }, device: '' };
export const S = structuredClone(db0);
const KEYS = Object.keys(db0);
// Buku milik pembaca sendiri ber-id negatif: hanya di perangkat, tidak disinkronkan, dan bertahan saat keluar akun.
const isOwn = (id) => String(id).startsWith('-');
export const shelf = () => [...S.own, ...S.books];

export const uuid = () => crypto.randomUUID?.() ?? '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, (c) => (c ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (c / 4)))).toString(16));
export const today = (d = new Date()) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

export async function load() {
  const vals = await Promise.all(KEYS.map(kvGet));
  KEYS.forEach((k, i) => { if (vals[i] !== undefined) S[k] = vals[i]; });
  // Gelap jadi bawaan sejak 2027-01-03: yang masih memakai bawaan lama ikut pindah sekali, pilihan lain tidak disentuh.
  if (!S.settings.darkFirst) { if (S.settings.appTheme === 'auto') delete S.settings.appTheme; if (S.settings.theme === 'paper') delete S.settings.theme; }
  S.settings = { ...DEFAULTS, ...S.settings };
  if (!S.device) { S.device = uuid(); await kvSet('device', S.device); }
  // Cocokkan catatan offline dengan berkas yang benar-benar ada.
  const have = new Set(await files.keys());
  for (const k of Object.keys(S.offline)) if (!have.has(k)) delete S.offline[k];
  const own = new Set(S.own.map((b) => String(b.id)));
  for (const k of have) if (isOwn(k) && !own.has(String(k).split(':')[0])) await files.del(k);
}
export const save = (...keys) => Promise.all(keys.map((k) => kvSet(k, S[k]))).catch((e) => console.warn('simpan gagal', e));
export async function wipe() {
  const { settings, device, own } = S;
  const mine = (o, id) => Object.fromEntries(Object.entries(o).filter(([k, v]) => isOwn(id(k, v))));
  const kept = { states: mine(S.states, (k) => k), marks: mine(S.marks, (k, m) => m.book_id), offline: mine(S.offline, (k) => k) };
  for (const k of await files.keys()) if (!isOwn(k)) await files.del(k);
  Object.assign(S, structuredClone(db0), { settings, device, own, ...kept });
  await save(...KEYS);
  if ('caches' in window) await caches.delete('bd-covers');
}

// ── API ────────────────────────────────────────────────────────────────
export class ApiError extends Error { constructor(status, message) { super(message); this.status = status; } }
const token = { get: () => localStorage.getItem('bd-token'), set: (v) => (v ? localStorage.setItem('bd-token', v) : localStorage.removeItem('bd-token')) };
const xsrf = () => decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)?.[1] ?? '');

async function call(path, { body, raw, keepalive, retry = true } = {}) {
  const headers = { Accept: raw ? '*/*' : 'application/json' };
  if (native && token.get()) headers.Authorization = `Bearer ${token.get()}`;
  if (body) { headers['Content-Type'] = 'application/json'; if (!native) headers['X-XSRF-TOKEN'] = xsrf(); }
  let r;
  try {
    r = await fetch(SITE + (native ? '/api/reader/' : '/app/api/') + path, {
      method: body ? 'POST' : 'GET', headers, body: body && JSON.stringify(body), keepalive, credentials: native ? 'omit' : 'same-origin', cache: 'no-store',
    });
  } catch { throw new ApiError(0, 'Tidak ada koneksi internet.'); }
  if (r.status === 419 && retry) { await call('session'); return call(path, { body, raw, keepalive, retry: false }); }
  if (raw && r.ok) return r;
  const data = await r.json().catch(() => null);
  if (!r.ok || !data) {
    const msg = data?.errors ? Object.values(data.errors)[0][0] : data?.message;
    throw new ApiError(data ? r.status : 0, (r.status < 500 && msg) || 'Server sedang sibuk. Coba lagi sebentar lagi.');
  }
  return data;
}

async function signedIn(user) {
  if (S.user && S.user.id !== user.id) await wipe();
  S.user = user;
  await save('user');
}
export const api = {
  session: () => (native ? Promise.resolve({ google: true }) : call('session')),
  async login(email, password) {
    const d = await call('login', { body: { email, password } });
    if (native) token.set(d.token);
    await signedIn(d.user);
  },
  async exchange(code, verifier) {
    const d = await call('exchange', { body: { code, verifier } });
    token.set(d.token);
    await signedIn(d.user);
  },
  async logout() {
    await call('logout', { body: {} }).catch(() => {});
    token.set(null);
    await wipe();
  },
  async library() {
    const d = await call('library');
    await signedIn(d.user);
    S.books = d.books;
    // Order yang direfund hilang dari daftar: salinan offline ikut dihapus.
    const ids = new Set(d.books.map((b) => String(b.id)));
    for (const k of await files.keys()) if (!isOwn(k) && !ids.has(String(k).split(':')[0])) { await files.del(k); delete S.offline[k]; }
    await save('books', 'offline');
  },
  offers: async () => (await call('tawaran')).books,
};

// ── Unduh buku ─────────────────────────────────────────────────────────
const running = new Map();
export const isOffline = (b) => b.formats.some((f) => S.offline[`${b.id}:${f}`]);
export const hasFile = (b, f) => !!S.offline[`${b.id}:${f}`];
/** Ambil berkas buku: dari perangkat bila ada, kalau tidak unduh lalu simpan. */
export async function bookFile(b, format, onProgress) {
  const key = `${b.id}:${format}`;
  if (S.offline[key]) {
    // Salinan bisa rusak, misalnya HP mati saat menyimpan: buang, lalu unduh lagi.
    const f = await files.get(key).catch((e) => { console.warn('salinan tidak terbaca', key, e); return null; });
    if (f) return f;
    if (b.own) throw new ApiError(0, 'File buku ini tidak terbaca lagi. Hapus dari rak, lalu tambahkan ulang dari HP.');
    await files.del(key).catch(() => {});
    delete S.offline[key];
    await save('offline');
  }
  if (running.has(key)) return running.get(key);
  const job = (async () => {
    if (b.own) throw new ApiError(0, 'File buku ini tidak ada lagi di perangkat. Hapus dari rak, lalu tambahkan ulang dari HP.');
    if (!b.can_fetch) throw new ApiError(403, 'Masa unduh buku ini sudah habis dan salinannya tidak ada di perangkat ini. Hubungi kami lewat halaman Kontak.');
    const r = await call(`file/${b.order}/${format}`, { raw: true });
    const total = +r.headers.get('Content-Length') || 0;
    const reader = r.body.getReader();
    const parts = [];
    let got = 0;
    try {
      for (;;) {
        const { done, value } = await reader.read();
        if (done) break;
        parts.push(value); got += value.length;
        onProgress?.(total ? Math.min(got / total, 1) : 0);
      }
    } catch { throw new ApiError(0, 'Unduhan terputus. Coba lagi.'); }
    if (total && got < total) throw new ApiError(0, 'Unduhan terputus. Coba lagi.');
    const out = new Uint8Array(got);
    let o = 0;
    for (const p of parts) { out.set(p, o); o += p.length; }
    const magic = String.fromCharCode(...out.subarray(0, 4));
    if (!(format === 'pdf' ? magic === '%PDF' : magic.startsWith('PK'))) throw new ApiError(0, 'File buku tidak terbaca. Coba lagi atau hubungi kami.');
    try {
      await files.put(key, out.buffer);
      S.offline[key] = got;
      await save('offline');
      navigator.storage?.persist?.();
    } catch (e) { console.warn('memori penuh; buku tetap dibuka tanpa disimpan', e); }
    return out.buffer;
  })();
  running.set(key, job);
  try { return await job; } finally { running.delete(key); }
}
export async function removeOffline(b) {
  for (const k of await files.keys()) if (String(k).split(':')[0] === String(b.id)) { await files.del(k); delete S.offline[k]; }
  await save('offline');
}

// ── Posisi, penanda, menit baca ────────────────────────────────────────
const mark = (kind, id) => { if (!S.dirty[kind].includes(id)) S.dirty[kind].push(id); scheduleSync(); };
export function setState(bookId, v) {
  const old = S.states[bookId];
  S.states[bookId] = { finished: false, ...old, ...v, book_id: bookId, at: Date.now() };
  if (!isOwn(bookId)) mark('states', bookId);
  save('states', 'dirty');
}
export function putMark(m) {
  const v = { uuid: uuid(), excerpt: null, note: null, color: null, deleted: false, created: Date.now(), ...m, at: Date.now() };
  S.marks[v.uuid] = v;
  if (!isOwn(v.book_id)) mark('marks', v.uuid);
  save('marks', 'dirty');
  return v;
}
export const dropMark = (m) => putMark({ ...m, deleted: true, excerpt: null, note: null });
export const marksOf = (bookId, kind) => Object.values(S.marks).filter((m) => !m.deleted && m.book_id === bookId && (!kind || m.kind === kind));
export function addSeconds(n) {
  const d = today();
  S.days[d] = (S.days[d] || 0) + n;
  mark('days', d);
  save('days', 'dirty');
}
export const secondsOn = (d) => (S.days[d] || 0) + (S.otherDays[d] || 0);
export function streak() {
  const d = new Date();
  let n = 0;
  if (secondsOn(today(d)) < 60) d.setDate(d.getDate() - 1); // hari ini belum baca: rentetan belum putus
  while (secondsOn(today(d)) >= 60) { n++; d.setDate(d.getDate() - 1); }
  return n;
}

let timer, busy = null;
const scheduleSync = () => { clearTimeout(timer); timer = setTimeout(() => sync().catch(() => {}), 15000); };
export function sync(keepalive = false) {
  clearTimeout(timer);
  if (!S.user) return Promise.resolve();
  return (busy ??= doSync(keepalive).finally(() => { busy = null; }));
}
async function doSync(keepalive) {
  const sent = { states: S.dirty.states.slice(0, 400), marks: S.dirty.marks.slice(0, 400), days: S.dirty.days.slice(-300) };
  const states = sent.states.map((id) => S.states[id]).filter(Boolean).map(({ book_id, locator, percent, finished, at }) => ({ book_id, locator, percent, finished, at }));
  const marks = sent.marks.map((id) => S.marks[id]).filter(Boolean).map(({ uuid, book_id, kind, locator, excerpt, note, color, deleted, at }) => ({ uuid, book_id, kind, locator, excerpt, note, color, deleted, at }));
  const days = sent.days.map((day) => ({ day, seconds: Math.min(86400, Math.round(S.days[day] || 0)) }));
  const body = { device: S.device, states, marks, days };
  // Browser membatasi keepalive 64 KB.
  const d = await call('sync', { body, keepalive: keepalive && JSON.stringify(body).length < 60000 });
  const ats = new Map([...states.map((s) => [`s${s.book_id}`, s.at]), ...marks.map((m) => [`m${m.uuid}`, m.at])]);
  S.dirty.states = S.dirty.states.filter((id) => !(ats.has(`s${id}`) && ats.get(`s${id}`) === S.states[id]?.at));
  S.dirty.marks = S.dirty.marks.filter((id) => !(ats.has(`m${id}`) && ats.get(`m${id}`) === S.marks[id]?.at));
  S.dirty.days = S.dirty.days.filter((id) => !sent.days.includes(id) || id === today());
  for (const s of d.states) if (!(S.states[s.book_id]?.at >= s.at)) S.states[s.book_id] = s;
  for (const m of d.marks) if (!(S.marks[m.uuid]?.at >= m.at)) S.marks[m.uuid] = { created: m.at, ...S.marks[m.uuid], ...m };
  S.otherDays = d.other_days;
  await save('states', 'marks', 'otherDays', 'dirty');
}
