// Narator bawaan aplikasi. Suaranya dibuat di perangkat ini sendiri, tanpa mesin suara HP dan tanpa mengirim isi buku ke mana pun.
import { S, plugin } from 'bd/store';
import { spoken } from 'bd/voice';

const DIR = '/reader-app/suara/', CACHE = 'bd-suara-1';
const Nat = window.Capacitor?.getPlatform?.() === 'android' ? plugin('Narator') : null; // APK: suara sudah ada di dalamnya

// ── Berkas suara (web): diunduh sekali, lalu jalan tanpa internet ──
const list = async () => {
  const c = await caches.open(CACHE);
  const hit = await c.match(`${DIR}daftar2.json`);
  if (hit) return hit.json();
  const r = await fetch(`${DIR}daftar2.json`, { cache: 'no-cache' });
  if (!r.ok) throw new Error('daftar suara');
  return r.json();
};
export async function ready() {
  return !!Nat || !!(await caches.match(`${DIR}daftar2.json`, { cacheName: CACHE }));
}
/** Yang masih perlu diunduh, dalam byte. */
export const size = async () => {
  const c = await caches.open(CACHE), all = Object.entries(await list());
  const need = await Promise.all(all.map(async ([f, n]) => ((await c.match(DIR + f)) ? 0 : n)));
  return need.reduce((a, b) => a + b, 0);
};
/** Unduh yang belum ada. daftar2.json ditulis terakhir: keberadaannya berarti semuanya lengkap. */
export async function download(onprogress, signal) {
  const c = await caches.open(CACHE), all = await list();
  await c.delete(`${DIR}vokoder.onnx`); // versi lama yang berdesis
  const total = Object.values(all).reduce((a, b) => a + b, 0);
  let done = 0;
  for (const [f, n] of Object.entries(all)) {
    if (!(await c.match(DIR + f))) {
      const r = await fetch(DIR + f, { signal, cache: 'no-store' });
      if (!r.ok) throw new Error(`${f}: ${r.status}`);
      const parts = [], rd = r.body.getReader();
      let got = 0;
      for (let x; !(x = await rd.read()).done;) { parts.push(x.value); got += x.value.length; onprogress((done + got) / total); }
      if (got !== n) throw new Error(`${f} terpotong`);
      await c.put(DIR + f, new Response(new Blob(parts), { headers: { 'Content-Type': f.endsWith('.json') ? 'application/json' : 'application/octet-stream' } }));
    }
    onprogress((done += n) / total);
  }
  await c.put(`${DIR}daftar2.json`, new Response(JSON.stringify(all), { headers: { 'Content-Type': 'application/json' } }));
  navigator.storage?.persist?.().catch(() => {});
}

// ── Membuat suara: satu per satu, kalimat berikutnya disiapkan selagi yang ini dibacakan ──
let letters, worker, cores = 'banyak', steps = 5, busy = false, queue = [], waiting = [];
async function toIds(text, lang) {
  letters ??= await ((await caches.match(`${DIR}huruf.json`)) || (await fetch(`${DIR}huruf.json`))).json();
  const end = /[.!?;:,'")]$/.test(text) ? text : `${text}.`;
  const ids = (t) => Array.from(t, (c) => letters[c.charCodeAt(0)] ?? -1);
  return [...ids(`<${lang}>`), ...ids(end.normalize('NFKD')).filter((i) => i >= 0), ...ids(`</${lang}>`)];
}
async function make({ text, lang, voice }) {
  const ids = await toIds(text, lang), t0 = performance.now(), tail = /[.!?]["')]*$/.test(text) ? 0.24 : 0.08; // jeda sesudah kalimat atau koma
  let blob;
  if (Nat) {
    blob = await Nat.speak({ ids, voice, steps, tail }); // { clip, sec }: suaranya tetap di sisi Android
  } else {
    const ask = () => new Promise((ok, no) => {
      worker ??= new Worker(`${DIR}pekerja.js`, { type: 'module', name: cores });
      const fail = (msg) => { worker?.terminate(); worker = null; no(new Error(msg)); };
      worker.onmessage = ({ data }) => (data.error ? fail(data.error) : ok(data.wav));
      worker.onerror = (e) => fail(e.message || 'pekerja suara');
      worker.postMessage({ ids, voice, steps, tail });
    });
    // Sebagian browser menolak memakai banyak inti: ulangi dengan satu inti.
    const wav = await ask().catch((e) => { if (cores === 'satu') throw e; console.warn(e); cores = 'satu'; return ask(); });
    blob = new Blob([wav], { type: 'audio/wav' });
  }
  // Beban 1 = membuat suara selama membacakannya. Diingat untuk memilih mutu dan persediaan pada pemakaian berikutnya;
  // di tengah bacaan mutunya tidak diubah supaya suaranya stabil.
  const load = ((performance.now() - t0) / 1000) / (blob.sec ?? (blob.size - 44) / 88200) * (5 / steps);
  if (made++) S.settings.voiceLoad = S.settings.voiceLoad ? S.settings.voiceLoad * 0.8 + load * 0.2 : load; // yang pertama termasuk memuat mesin
  return blob;
}
const load = () => (S.settings.voiceLoad || (Nat ? 0.3 : 0.6)) * S.settings.rate;
let made = 0;
async function pump() {
  if (busy) return;
  busy = true;
  for (let j; (j = queue.shift());) { await make(j).then(j.ok, j.no); waiting = waiting.filter((x) => x !== j); }
  busy = false;
}
const clips = new Map();
function clip(text, lang, voice) {
  const key = `${lang}|${voice}|${text}`;
  if (!clips.has(key)) {
    const job = { text, lang, voice };
    const p = job.clip = new Promise((ok, no) => Object.assign(job, { ok, no }));
    queue.push(job);
    waiting.push(job);
    p.catch(() => clips.delete(key)); // kegagalan tidak disimpan; pemutar tetap menerima galatnya
    clips.set(key, p);
    if (clips.size > 28) clips.delete(clips.keys().next().value);
    pump();
  }
  return clips.get(key);
}
/** Kalimat panjang dipecah di tanda baca supaya suara pertama cepat terdengar. */
function pieces(text, lang) {
  const out = [];
  let t = spoken(text, lang);
  while (t.length > 220) {
    const head = t.slice(0, 220), cut = Math.max(head.lastIndexOf(', '), head.lastIndexOf('; '), head.lastIndexOf(': '));
    const at = cut > 60 ? cut + 1 : head.lastIndexOf(' ') > 0 ? head.lastIndexOf(' ') : 220;
    out.push(t.slice(0, at).trim());
    t = t.slice(at).trim();
  }
  return t ? [...out, t] : out;
}
export const prepare = (text, lang, voice) => pieces(text, lang).forEach((p) => clip(p, lang, voice));

// ── Memutar ──
const audio = new Audio();
audio.preservesPitch = true;
let finish = null, turn = 0, dry = 0, title = '';
/** Dipanggil langsung saat diketuk: browser HP hanya mengizinkan suara yang dimulai dari ketukan. */
export function unlock(name) {
  title = name;
  dry = 0;
  steps = load() < 0.3 ? 8 : load() < 0.8 ? 5 : 4;
  if (Nat) return;
  audio.src = 'data:audio/wav;base64,UklGRiYAAABXQVZFZm10IBAAAAABAAEARKwAAIhYAQACABAAZGF0YQIAAAAAAA==';
  audio.play().catch(() => {});
  if (!('mediaSession' in navigator)) return;
  navigator.mediaSession.metadata = new MediaMetadata({ title: name, artist: 'bukudigi' });
  navigator.mediaSession.setActionHandler('play', () => audio.play());
  navigator.mediaSession.setActionHandler('pause', () => audio.pause());
}
const play = (blob) => (Nat ? Nat.play({ clip: blob.clip, rate: S.settings.rate, title }) : new Promise((ok, no) => {
  const url = URL.createObjectURL(blob);
  const end = (f, x) => { if (finish !== stop) return; finish = audio.onended = audio.onerror = null; URL.revokeObjectURL(url); f(x); };
  const stop = () => end(ok);
  finish = stop;
  audio.onended = stop;
  audio.onerror = () => end(no, new Error('pemutar suara'));
  audio.src = url;
  audio.defaultPlaybackRate = audio.playbackRate = S.settings.rate;
  audio.play().catch((e) => (e.name === 'AbortError' ? 0 : end(no, e)));
}));
/** Mulai hanya kalau kalimat-kalimat berikutnya akan selesai dibuat sebelum gilirannya, supaya tidak terputus di tengah. */
async function stock() {
  const list = waiting.slice(0, 9), most = dry ? Math.min(6, 2 + dry) : 3; // batas menunggu di HP yang lambat
  dry++;
  let have = 0;
  for (let i = 0; i < Math.min(most, list.length); i++) {
    await list[i].clip.catch(() => {});
    have += list[i].text.length;
    let need = 0, played = have;
    const safe = list.slice(i + 1).every((j) => { need += j.text.length * load() * 1.3; const ok = need <= played; played += j.text.length; return ok; });
    if (safe) break;
  }
}
export async function say(text, lang, voice, onstart, onwait) {
  const mine = ++turn;
  for (const p of pieces(text, lang)) {
    const got = clip(p, lang, voice);
    await null; // pemanggil menambahkan kalimat-kalimat berikutnya dulu
    if (waiting.some((j) => j.clip === got)) { onwait?.(); await stock(); }
    const b = await got;
    if (mine !== turn) return;
    onstart?.();
    await play(b);
    if (mine !== turn) return;
  }
}
export function hush() {
  turn++;
  for (const j of queue.splice(0)) j.no(new Error('dihentikan'));
  waiting = busy ? waiting.slice(0, 1) : []; // yang sedang dibuat tetap diselesaikan
  if (Nat) return void Nat.stop().catch(() => {});
  audio.pause();
  finish?.();
}
/** Ubah kecepatan tanpa mengulang kalimat. */
export const setRate = (r) => {
  if (Nat) return void Nat.rate({ rate: r }).catch(() => {});
  audio.playbackRate = audio.defaultPlaybackRate = r;
};
/** APK: earphone dicabut, atau aplikasi lain mengambil alih suara. */
export const onInterrupt = (fn) => { const on = Nat?.addListener('berhenti', fn); return () => on?.then((l) => l.remove()); };
/** Browser di HP ini kewalahan: aplikasi APK membuat suara jauh lebih cepat. */
export const struggling = () => !Nat && /Android/.test(navigator.userAgent) && dry > 2;
