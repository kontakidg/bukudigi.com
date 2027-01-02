// Layar baca: bilah alat, tampilan, pencarian, sorotan, suara, dan catatan waktu baca.
import { wanted, langName } from 'bd/voice';
import * as Narator from 'bd/narator';
import { S, save, native, plugin, keys, paint, bookFile, hasFile, setState, putMark, dropMark, marksOf, addSeconds, sync } from 'bd/store';
import { h, icon, ib, sheet, closeSheet, sheetOpen, toast, seg, toggle, range, minutes, debounce } from 'bd/ui';
import { EpubBook } from 'bd/epub';
import { TextView } from 'bd/textview';
import { PdfView, PdfTextBook, openPdf, outline } from 'bd/pdf';

export const COLORS = ['kuning', 'hijau', 'biru', 'merah'];
export const THEMES = [['light', 'Putih'], ['paper', 'Kertas'], ['sepia', 'Sepia'], ['dark', 'Malam'], ['black', 'Hitam']];
const FONTS = [['serif', 'Serif'], ['sans', 'Sans'], ['round', 'Bulat'], ['mono', 'Mesin tik'], ['book', 'Asli buku']];
const Awake = plugin('KeepAwake'), Share = plugin('Share'), Keys = keys, Bar = plugin('StatusBar');

export async function shareText(text, title) {
  try {
    if (Share) await Share.share({ title, text });
    else if (navigator.share) await navigator.share({ title, text });
    else { await navigator.clipboard.writeText(text); toast('Disalin.'); }
  } catch { /* dibatalkan */ }
}
export const copyText = (t) => navigator.clipboard.writeText(t).then(() => toast('Disalin.'), () => toast('Gagal menyalin.'));

export class Reader {
  constructor(root, book, { target, onclose }) {
    Object.assign(this, { root, book, onclose, target, hist: [], lastAct: Date.now() });
    this.build();
    this.start().catch((e) => this.fail(e));
  }

  // ── Kerangka ──
  build() {
    const b = this.book;
    this.host = h('div', { class: 'stage' });
    this.dim = h('div', { class: 'dim' });
    this.bmBtn = ib('mark', 'Tandai halaman', () => this.toggleBookmark());
    this.modeBtn = h('button', { type: 'button', class: 'ib txt', onclick: () => this.switchMode() });
    this.top = h('div', { class: 'bar top' },
      ib('back', 'Kembali ke perpustakaan', () => (location.hash = '#/')),
      h('div', { class: 'bt' }, b.title),
      this.modeBtn, ib('search', 'Cari di buku ini', () => this.searchSheet()), this.bmBtn);
    this.slider = h('input', { type: 'range', min: '0', max: '100', step: '0.1', 'aria-label': 'Posisi di buku' });
    this.slider.addEventListener('input', () => { this.sliding = true; this.where.textContent = `${Math.round(this.slider.value)}%`; });
    this.slider.addEventListener('change', () => this.toPercent(+this.slider.value).finally(() => { this.sliding = false; this.moved(); }));
    this.where = h('span');
    this.left = h('span');
    this.ttsBtn = ib('ear', 'Dengarkan', () => (this.speaking ? this.stopTts() : this.startTts()));
    this.setBtn = h('button', { type: 'button', class: 'ib txt', 'aria-label': 'Tampilan dan huruf', onclick: () => this.lookSheet() }, 'Aa');
    this.bottom = h('div', { class: 'bar bottom' }, h('div', { class: 'pos' }, this.where, this.left), this.slider,
      h('div', { class: 'tools' }, ib('list', 'Daftar isi dan catatan', () => this.tocSheet()), this.ttsBtn, this.setBtn));
    this.foot = h('div', { class: 'foot', 'aria-hidden': 'true' }, h('span'), h('span'));
    this.load = h('div', { class: 'loading' }, h('div', { class: 'loadbox' }, h('b', {}, b.title), h('div', { class: 'track' }, h('i')), h('span', {}, 'Membuka buku…')));
    this.selbar = h('div', { class: 'selbar', hidden: true });
    this.backPill = h('button', { class: 'pill', hidden: true, onclick: () => this.goBack() }, '↩ Kembali ke halaman tadi');
    this.ttsBar = h('div', { class: 'ttsbar', hidden: true });
    this.el = h('div', { class: 'reader', tabindex: '-1' }, this.host, this.foot, this.top, this.bottom, this.backPill, this.ttsBar, this.selbar, this.dim, this.load);
    this.root.append(this.el);
    this.el.focus({ preventScroll: true });

    this.offs = [];
    const on = (t, ev, fn, o) => { t.addEventListener(ev, fn, o); this.offs.push(() => t.removeEventListener(ev, fn, o)); };
    on(document, 'keydown', (e) => this.key(e));
    on(document, 'selectionchange', debounce(() => this.onSelect(), 180));
    on(document, 'visibilitychange', () => { if (document.hidden) { this.persist(); sync(true).catch(() => {}); } else { this.lastAct = Date.now(); this.awake(true); } });
    on(this.el, 'pointerdown', () => { this.lastAct = Date.now(); }, { passive: true });
    let wheel = 0;
    on(this.host, 'wheel', (e) => { if (this.view instanceof TextView && S.settings.flow === 'page' && Date.now() - wheel > 350 && Math.abs(e.deltaY) > 8) { wheel = Date.now(); this.turn(e.deltaY > 0); } }, { passive: true });
    this.offs.push(Narator.onInterrupt(() => this.stopTts()));
    if (Keys) Keys.addListener('volume', (e) => this.turn(e.down)).then((l) => this.offs.push(() => l.remove()));
    this.clock = setInterval(() => {
      if (!document.hidden && this.view && (this.speaking || Date.now() - this.lastAct < 180000)) addSeconds(10);
    }, 10000);
    this.applyLook();
    this.awake(true);
    this.chrome(true);
  }
  busy(text, p) {
    this.load.hidden = false;
    this.load.querySelector('span').textContent = text;
    this.load.querySelector('.track').classList.toggle('wait', p === undefined);
    this.load.querySelector('i').style.width = p === undefined ? '' : `${Math.round(p * 100)}%`;
  }
  fail(e) {
    console.error(e);
    if (this.closed) return;
    this.load.hidden = false;
    this.load.replaceChildren(h('div', { class: 'loadbox' }, h('b', {}, 'Buku belum bisa dibuka'), h('p', {}, e?.message || 'Terjadi kesalahan.'), h('button', { class: 'btn', onclick: () => { this.load.replaceWith(this.load = h('div', { class: 'loading' }, h('div', { class: 'loadbox' }, h('b', {}, this.book.title), h('div', { class: 'track' }, h('i')), h('span')))); this.start().catch((x) => this.fail(x)); } }, 'Coba lagi'), h('button', { class: 'btn soft', onclick: () => (location.hash = '#/') }, 'Kembali')));
  }

  // ── Membuka ──
  async start() {
    const st = S.states[this.book.id];
    const loc = this.target || st?.locator;
    let mode = loc?.m || (this.book.formats.includes('epub') ? 'epub' : 'pdf');
    if (mode === 'epub' && !this.book.formats.includes('epub')) mode = 'pdf';
    await this.open(mode, loc?.m === mode ? loc : null);
    if (!st) toast('Ketuk tengah layar untuk menu, sisi layar untuk pindah halaman.');
    setTimeout(() => { if (!sheetOpen() && !this.closed) this.chrome(false); }, 2500);
  }
  async file(f) {
    this.busy('Membuka buku…');
    return bookFile(this.book, f, (p) => this.busy(hasFile(this.book, f) ? 'Membuka buku…' : `Mengunduh, sekali saja… ${Math.round(p * 100)}%`, p));
  }
  async open(mode, loc) {
    this.stopTts();
    this.busy('Membuka buku…');
    const pdf = mode !== 'epub';
    if (pdf && !this.doc) { this.doc = await openPdf(await this.file('pdf')); this.outline = await outline(this.doc); }
    const src = mode === 'epub' ? await EpubBook.open(await this.file('epub'))
      : mode === 'txt' ? await PdfTextBook.open(this.doc, this.book.id, this.book.title, this.outline, (p) => this.busy(`Menyiapkan Mode teks… ${Math.round(p * 100)}%`, p)) : null;
    if (this.closed) { src?.destroy(); return; }
    this.view?.destroy();
    this.view = null;
    this.mode = mode;
    this.el.dataset.mode = mode;
    const hooks = {
      move: () => this.moved(), tap: (z) => this.tap(z), end: () => this.finish(), mark: (id) => this.markSheet(S.marks[id]), image: (img) => this.zoomImage(img),
      link: (s, id) => { this.remember(); this.view.show(s, id ? { id } : {}); },
      pdfPage: (p) => this.open('pdf', { p }).catch((e) => this.fail(e)),
    };
    if (src) {
      this.toc = src.toc;
      const v = new TextView(this.host, src, hooks);
      v.setMarks(this.highlights());
      await v.style(S.settings);
      this.view = v;
      await v.show(loc?.s ?? (loc?.p ? src.find(loc.p).s : 0), loc?.p && loc.s === undefined ? { id: `pg${loc.p}` } : { c: loc?.c ?? loc?.a ?? 0 });
    } else {
      this.toc = this.outline;
      const v = new PdfView(this.host, this.doc, hooks);
      this.view = v;
      await v.init(loc?.p || 1, loc?.f || 0);
    }
    this.modeBtn.hidden = mode === 'epub' && !this.book.formats.includes('pdf');
    this.modeBtn.textContent = mode === 'pdf' ? 'Teks' : 'PDF';
    this.modeBtn.setAttribute('aria-label', mode === 'pdf' ? 'Pindah ke tampilan teks' : 'Lihat halaman PDF asli');
    this.setBtn.hidden = false;
    this.ttsBtn.hidden = mode === 'pdf';
    this.load.hidden = true;
    this.moved();
  }
  async switchMode() {
    const from = this.mode;
    try {
      if (from === 'pdf') {
        const epub = this.book.formats.includes('epub');
        // EPUB dan PDF tidak berbagi nomor halaman: pindah lewat persentase.
        const pc = this.view.progress(), p = this.view.page;
        await this.open(epub ? 'epub' : 'txt', epub ? null : { p });
        if (epub) await this.view.toPercent(pc);
      } else {
        const pc = this.view.progress();
        const p = from === 'txt' ? this.pdfPage() : null;
        await this.open('pdf', p ? { p } : null);
        if (!p) await this.toPercent(pc);
      }
    } catch (e) {
      if (this.view) { this.load.hidden = true; toast(e.message); } else this.fail(e);
    }
  }
  pdfPage() {
    let p = this.view.book.sections[this.view.s].from;
    for (const a of this.view.bk.querySelectorAll('.pgmark')) { if (this.view.offsetOf(a, 0) > this.view.at) break; p = +a.dataset.page; }
    return p;
  }

  // ── Posisi ──
  locator() {
    if (this.mode === 'pdf') return { m: 'pdf', p: this.view.page, f: +this.view.frac.toFixed(3) };
    const l = { m: this.mode, s: this.view.s, c: this.view.at || 0 };
    if (this.mode === 'txt') l.p = this.pdfPage();
    return l;
  }
  moved() {
    if (!this.view || this.closed) return;
    const v = this.view, pc = v.progress();
    this.pct = pc;
    this.lastAct = Date.now();
    const text = this.mode !== 'pdf';
    const title = text ? v.book.sections[v.s].title : this.toc.findLast((t) => t.p <= v.page)?.label || '';
    const left = text ? v.pages - v.page - 1 : this.doc.numPages - v.page;
    const spot = text ? (left ? `${left} hal. lagi di bagian ini` : 'Akhir bagian ini') : `Hal. ${v.page} dari ${this.doc.numPages}`;
    if (!this.sliding) { this.slider.value = pc; this.where.textContent = `${Math.round(pc)}%${title ? ` · ${title}` : ''}`; }
    if (text) {
      const sum = v.book.sections.reduce((a, x) => a + x.len, 0);
      this.left.textContent = pc >= 100 ? 'Tamat' : `± ${minutes((60 * sum * (1 - pc / 100)) / S.settings.cpm)} lagi`;
      this.pace();
    } else this.left.textContent = spot;
    this.foot.firstChild.textContent = text ? spot : title;
    this.foot.lastChild.textContent = text ? `${Math.round(pc)}%` : `${v.page} / ${this.doc.numPages}`;
    this.bm = this.currentBookmark();
    this.bmBtn.classList.toggle('on', !!this.bm);
    this.bmBtn.setAttribute('aria-pressed', String(!!this.bm));
    (this.persistSoon ??= debounce(() => this.persist(), 900))();
  }
  persist() {
    if (!this.view || this.closed) return;
    const locator = this.locator(), old = S.states[this.book.id];
    if (old && JSON.stringify(old.locator) === JSON.stringify(locator)) return;
    setState(this.book.id, { locator, percent: +this.pct.toFixed(2), finished: old?.finished || this.pct >= 99.5 });
  }
  /** Belajar kecepatan baca dari lama tiap halaman dibuka. */
  pace() {
    const v = this.view, now = Date.now(), last = this.lastPage;
    if (last && last.s === v.s && v.page === last.page + 1 && !this.speaking) {
      const t = (now - last.t) / 60000, n = v.at - last.at;
      if (t > 0.08 && t < 3 && n > 150) { const cpm = n / t; if (cpm > 250 && cpm < 4000) { S.settings.cpm = Math.round(S.settings.cpm * 0.9 + cpm * 0.1); save('settings'); } }
    }
    if (!last || last.s !== v.s || last.page !== v.page) this.lastPage = { s: v.s, page: v.page, at: v.at, t: now };
  }
  async toPercent(p) {
    if (this.mode === 'pdf') { const n = (p / 100) * this.doc.numPages; this.view.to(Math.min(this.doc.numPages, Math.floor(n) + 1), n % 1); } else await this.view.toPercent(p);
  }
  remember() { this.hist.push(this.locator()); this.backPill.hidden = false; clearTimeout(this.pt); this.pt = setTimeout(() => { this.backPill.hidden = true; }, 8000); }
  goBack() { const l = this.hist.pop(); this.backPill.hidden = !this.hist.length; if (l) this.goTo(l); }
  async goTo(l) {
    const m = l.m || this.mode;
    if (m !== this.mode) return this.open(m, l).catch((e) => this.fail(e));
    if (m === 'pdf') this.view.to(l.p, l.f || 0);
    else if (l.id) await this.view.show(l.s, { id: l.id });
    else await this.view.show(l.s, { c: l.c ?? l.a ?? 0 });
  }
  turn(fwd) { this.lastAct = Date.now(); if (!this.view || sheetOpen()) return; if (fwd) this.view.next(); else this.view.prev(); this.chrome(false); }
  tap(zone) {
    if (!this.selbar.hidden) { this.selbar.hidden = true; return; }
    if (this.shown || zone === 'mid' || S.settings.flow !== 'page') return this.chrome(!this.shown);
    this.turn(zone === 'right' || S.settings.onehand);
  }
  key(e) {
    if (sheetOpen() || /INPUT|TEXTAREA/.test(e.target.tagName) || e.ctrlKey || e.metaKey) return;
    const f = { ArrowRight: 1, PageDown: 1, ' ': e.shiftKey ? 0 : 1, ArrowLeft: 0, PageUp: 0 }[e.key];
    if (f !== undefined) { e.preventDefault(); this.turn(!!f); } else if (e.key === 'Escape') this.chrome(!this.shown);
  }
  chrome(on) {
    this.shown = on;
    this.el.classList.toggle('show', on);
    this.top.inert = this.bottom.inert = !on;
    if (Bar) (on ? Bar.show() : Bar.hide()).catch(() => {});
  }
  finish() {
    const st = S.states[this.book.id];
    setState(this.book.id, { locator: this.locator(), percent: 100, finished: true });
    sheet('Buku ini selesai', [h('p', { class: 'lead' }, `“${this.book.title}” sudah kamu tamatkan${st?.finished ? ' lagi' : ''}.`),
      h('div', { class: 'row2' }, h('button', { class: 'btn soft', onclick: () => { closeSheet(); this.goTo({ m: this.mode, s: 0, c: 0, p: 1 }); } }, 'Baca dari awal'), h('button', { class: 'btn', onclick: () => { closeSheet(); (location.hash = '#/'); } }, 'Ke perpustakaan'))]);
  }

  // ── Tampilan ──
  applyLook() {
    const s = S.settings;
    this.el.dataset.theme = s.theme;
    document.documentElement.dataset.app = ['dark', 'black'].includes(s.theme) ? 'dark' : 'light'; // lembar setelan ikut warna halaman
    this.dim.style.opacity = s.dim / 100;
    const bg = getComputedStyle(this.el).getPropertyValue('--bg').trim();
    document.querySelector('meta[name=theme-color]')?.setAttribute('content', bg);
    paint(bg);
    if (Bar) Bar.setStyle({ style: ['dark', 'black'].includes(s.theme) ? 'DARK' : 'LIGHT' }).catch(() => {});
    if (Keys) Keys.capture({ on: !!s.volume && !this.speaking }).catch(() => {});
  }
  look(k, v, relayout = true) {
    S.settings[k] = v;
    save('settings');
    this.applyLook();
    if (relayout && this.view?.style) (this.styleSoon ??= debounce(() => this.view?.style?.(S.settings), 60))();
  }
  lookSheet() {
    const s = S.settings, text = this.mode !== 'pdf';
    const size = h('output', {}, s.size);
    const bump = (d) => { const v = Math.min(36, Math.max(13, s.size + d)); size.textContent = v; this.look('size', v); };
    sheet('Tampilan', [
      h('div', { class: 'swatches', role: 'radiogroup', 'aria-label': 'Warna halaman' }, THEMES.map(([k, t]) => h('button', { 'data-theme': k, role: 'radio', 'aria-checked': String(s.theme === k), onclick: (e) => { e.currentTarget.parentNode.querySelectorAll('button').forEach((x) => x.setAttribute('aria-checked', String(x === e.currentTarget))); this.look('theme', k, false); } }, h('i', {}, 'Aa'), t))),
      text && h('div', { class: 'field' }, h('span', {}, 'Ukuran huruf'), h('div', { class: 'stepper' }, h('button', { 'aria-label': 'Kecilkan huruf', style: 'font-size:15px', onclick: () => bump(-1) }, 'A'), size, h('button', { 'aria-label': 'Besarkan huruf', style: 'font-size:23px', onclick: () => bump(1) }, 'A'))),
      text && seg('Jenis huruf', FONTS.filter(([k]) => k !== 'book' || this.mode === 'epub').map(([k, t]) => [k, t, `font-family:var(--f-${k})`]), s.font, (v) => this.look('font', v)),
      range('Redupkan layar', 0, 75, 5, s.dim, (v) => this.look('dim', v, false), (v) => (v ? `${v}%` : 'mati')),
      text && seg('Cara pindah', [['page', 'Balik halaman'], ['scroll', 'Gulir']], s.flow, (v) => this.look('flow', v)),
      text && seg('Jarak baris', [[1.4, 'Rapat'], [1.6, 'Sedang'], [1.85, 'Lega']], s.line, (v) => this.look('line', v)),
      text && seg('Tepi halaman', [[14, 'Tipis'], [22, 'Sedang'], [36, 'Lebar']], s.margin, (v) => this.look('margin', v)),
      text && seg('Perataan', [['auto', 'Kiri'], ['justify', 'Kiri-kanan']], s.align, (v) => this.look('align', v)),
      ...(this.ttsBtn.hidden ? [] : this.narratorFields()),
      toggle('Layar tetap menyala', s.awake, (v) => { this.look('awake', v, false); this.awake(true); }),
      text && toggle('Mode satu tangan', s.onehand, (v) => this.look('onehand', v, false), 'Ketuk sisi mana pun untuk maju'),
      native && Keys && toggle('Tombol volume untuk pindah halaman', s.volume, (v) => this.look('volume', v, false)),
    ], { clear: true });
  }
  async awake(on) {
    on = on && S.settings.awake && !this.closed;
    try {
      if (Awake) return void (on ? await Awake.keepAwake() : await Awake.allowSleep());
      if (!on) { await this.lock?.release(); this.lock = null; } else if (!this.lock || this.lock.released) this.lock = await navigator.wakeLock?.request('screen');
    } catch { /* hemat daya menolak: abaikan */ }
  }
  zoomImage(img) {
    const big = h('img', { src: img.src, alt: img.alt });
    const v = h('div', { class: 'lightbox', role: 'dialog', 'aria-label': 'Gambar diperbesar' }, h('div', {}, big), ib('close', 'Tutup', () => v.remove()));
    big.onclick = () => big.classList.toggle('big');
    this.el.append(v);
  }

  // ── Daftar isi & catatan ──
  tocSheet(tab = 'toc') {
    const body = h('div');
    const draw = (t) => {
      if (t === 'toc') {
        const v = this.view;
        const now = this.mode === 'pdf' ? this.toc.findLastIndex((x) => x.p <= v.page) : this.toc.findLastIndex((x) => x.s <= v.s);
        body.replaceChildren(this.toc.length ? h('ul', { class: 'toc' }, this.toc.map((x, i) => h('li', {}, h('button', { class: i === now ? 'on' : '', 'aria-current': i === now ? 'true' : null, style: `padding-left:${12 + x.depth * 18}px`, onclick: () => { closeSheet(); this.remember(); this.goTo(this.mode === 'pdf' ? { p: x.p } : { s: x.s, id: x.id }); } }, x.label)))) : h('p', { class: 'empty' }, 'PDF ini tidak punya daftar isi. Pakai penggeser di bawah untuk melompat.'));
        setTimeout(() => body.querySelector('.on')?.scrollIntoView({ block: 'center' }));
      } else {
        const list = marksOf(this.book.id, t === 'bm' ? 'bookmark' : 'highlight').sort((a, b) => (a.locator.s ?? a.locator.p) - (b.locator.s ?? b.locator.p) || (a.locator.a ?? a.locator.c ?? 0) - (b.locator.a ?? b.locator.c ?? 0));
        body.replaceChildren(list.length ? h('ul', { class: 'marks' }, list.map((m) => markItem(m, () => { closeSheet(); this.remember(); this.goTo(m.locator); }, () => { dropMark(m); this.refreshMarks(); draw(t); })))
          : h('p', { class: 'empty' }, t === 'bm' ? 'Belum ada penanda. Ketuk ikon pita di atas untuk menandai halaman.' : 'Belum ada sorotan. Tekan lama pada teks, lalu pilih warna.'));
      }
    };
    sheet(this.book.title, [seg('Lihat', [['toc', 'Daftar isi'], ['bm', 'Penanda'], ['hl', 'Sorotan']], tab, draw), body], { tall: true });
    draw(tab);
  }
  refreshMarks() { if (this.mode !== 'pdf') this.view.setMarks(this.highlights()); this.moved(); }
  highlights() { return marksOf(this.book.id, 'highlight').filter((m) => m.locator.m === this.mode); }
  currentBookmark() {
    const v = this.view;
    const list = marksOf(this.book.id, 'bookmark').filter((m) => m.locator.m === this.mode);
    if (this.mode === 'pdf') return list.find((m) => m.locator.p === v.page);
    const here = list.filter((m) => m.locator.s === v.s);
    if (!here.length) return undefined;
    const end = v.flow === 'page' ? v.endOffset() : v.at + 900;
    return here.find((m) => m.locator.c >= v.at && m.locator.c < Math.max(end, v.at + 1));
  }
  async toggleBookmark() {
    if (!this.view) return;
    if (this.bm) { dropMark(this.bm); toast('Penanda dihapus.'); } else {
      const l = this.locator();
      const excerpt = this.mode === 'pdf' ? `Halaman ${l.p}` : (await this.view.book.text(l.s)).slice(l.c, l.c + 140).replace(/\s+/g, ' ').trim();
      putMark({ book_id: this.book.id, kind: 'bookmark', locator: l, excerpt });
      toast('Halaman ditandai.');
    }
    this.moved();
  }

  // ── Sorotan ──
  onSelect() {
    if (this.closed || this.mode === 'pdf' || !this.view?.selection) return;
    const sel = this.view.selection();
    this.sel = sel;
    this.selbar.hidden = !sel;
    if (!sel) return;
    this.chrome(false);
    const act = (name, label, fn) => h('button', { type: 'button', onpointerdown: (e) => e.preventDefault(), onclick: () => { const x = this.sel; this.clearSel(); if (x) fn(x); } }, icon(name, 20), label);
    this.selbar.replaceChildren(
      h('div', { class: 'dots' }, COLORS.map((c) => h('button', { type: 'button', class: `dot ${c}`, 'aria-label': `Sorot ${c}`, onpointerdown: (e) => e.preventDefault(), onclick: () => { const x = this.sel; this.clearSel(); if (x) this.addHighlight(x, c); } }))),
      h('div', { class: 'acts' },
        act('note', 'Catatan', (x) => this.markSheet(this.addHighlight(x, 'kuning'))),
        act('copy', 'Salin', (x) => copyText(x.text)),
        act('share', 'Bagikan', (x) => shareText(`“${x.text}”\n— ${[this.book.title, this.book.author].filter(Boolean).join(', ')}`, this.book.title)),
        !this.ttsBtn.hidden && act('ear', 'Dengar', (x) => this.startTts(x.a)),
        sel.text.length < 40 && act('search', 'Arti', (x) => window.open(`https://www.google.com/search?q=${encodeURIComponent(`arti kata ${x.text}`)}`, '_blank', 'noopener'))));
  }
  clearSel() { getSelection().removeAllRanges(); this.selbar.hidden = true; this.sel = null; }
  addHighlight(x, color) {
    const m = putMark({ book_id: this.book.id, kind: 'highlight', locator: { m: this.mode, s: x.s, a: x.a, b: x.b }, excerpt: x.text.slice(0, 1900), color });
    this.refreshMarks();
    return m;
  }
  markSheet(m) {
    if (!m) return;
    let cur = m;
    const ta = h('textarea', { rows: '4', maxlength: '4900', placeholder: 'Tulis catatanmu…', 'aria-label': 'Catatan' });
    ta.value = m.note || '';
    const store = () => { if (cur && (cur.note || '') !== ta.value.trim()) { cur = putMark({ ...cur, note: ta.value.trim() || null }); this.refreshMarks(); } };
    sheet('Sorotan', [h('blockquote', { class: `quote ${m.color}` }, m.excerpt), h('div', { class: 'dots' }, COLORS.map((c) => h('button', { class: `dot ${c}`, 'aria-label': `Warna ${c}`, onclick: (e) => { cur = putMark({ ...cur, color: c }); this.refreshMarks(); e.currentTarget.closest('.sheet').querySelector('.quote').className = `quote ${c}`; } }))), ta,
      h('div', { class: 'row2' }, h('button', { class: 'btn danger', onclick: () => { dropMark(cur); cur = null; this.refreshMarks(); closeSheet(); } }, 'Hapus'), h('button', { class: 'btn', onclick: () => closeSheet() }, 'Simpan'))], { onclose: store });
  }

  // ── Cari ──
  searchSheet() {
    const input = h('input', { type: 'search', placeholder: 'Kata atau kalimat', 'aria-label': 'Cari di buku ini', enterkeyhint: 'search', value: this.query || '' });
    const out = h('div');
    const run = async () => {
      const q = (this.query = input.value.trim());
      const id = (this.sr = Symbol('cari'));
      if (q.length < 2) { out.replaceChildren(); return; }
      const ul = h('ul', { class: 'marks' });
      const info = h('p', { class: 'hint' }, 'Mencari…');
      out.replaceChildren(info, ul);
      const nq = q.toLowerCase();
      let n = 0;
      const pdf = this.mode === 'pdf';
      const count = pdf ? this.doc.numPages : this.view.book.sections.length;
      for (let i = 0; i < count && n < 200; i++) {
        const text = pdf ? await this.pdfText(i + 1) : await this.view.book.text(i);
        if (this.sr !== id || this.closed) return;
        const low = text.toLowerCase();
        for (let at = low.indexOf(nq); at >= 0 && n < 200; at = low.indexOf(nq, at + nq.length)) {
          n++;
          const a = at;
          ul.append(h('li', {}, h('button', { onclick: async () => { closeSheet(); this.remember(); if (pdf) this.view.to(i + 1); else { await this.view.show(i, { c: a }); this.view.flash(a, a + q.length); } this.chrome(false); } },
            h('small', {}, pdf ? `Halaman ${i + 1}` : this.view.book.sections[i].title), h('span', {}, '…', text.slice(Math.max(0, a - 45), a).replace(/\s+/g, ' '), h('b', {}, text.slice(a, a + q.length)), text.slice(a + q.length, a + q.length + 70).replace(/\s+/g, ' '), '…'))));
        }
      }
      info.textContent = n ? `${n >= 200 ? 'Lebih dari 200' : n} hasil` : `“${q}” tidak ada di buku ini.`;
    };
    input.addEventListener('input', debounce(run, 300));
    sheet('Cari di buku ini', [h('div', { class: 'find' }, icon('search', 20), input), out], { tall: true });
    input.focus();
    if (this.query) run();
  }
  async pdfText(n) {
    this.pt2 ??= new Map();
    if (!this.pt2.has(n)) this.pt2.set(n, (await (await this.doc.getPage(n)).getTextContent()).items.map((i) => i.str + (i.hasEOL ? ' ' : '')).join(''));
    return this.pt2.get(n);
  }

  // ── Dengarkan ──
  async startTts(from) {
    if (this.mode === 'pdf' || !this.view) return;
    this.stopTts();
    Narator.unlock(this.book.title);
    const run = (this.speaking = Symbol('suara'));
    this.waiting = true;
    this.applyLook();
    this.drawTts(true);
    const v = this.view;
    let c = from ?? v.at ?? 0, s = v.s;
    this.spot = { s, a: c };
    try {
      if (!(await Narator.ready())) { if (this.speaking === run) { this.stopTts(); this.voiceSheet(c); } return; }
      while (this.speaking === run) {
        const text = await v.book.text(s);
        this.lang = await wanted(v.book, text);
        if (this.speaking !== run) return;
        this.voice = S.settings[this.lang === 'id' ? 'voiceId' : 'voiceEn'];
        this.drawTts(true);
        const all = [...sentences(text, c, blockStarts(await v.book.element(s)))];
        for (const [i, [a, b]] of all.entries()) {
          if (this.speaking !== run) return;
          v.flash(a, b);
          if (!v.visible(a)) v.jump(a, true);
          this.spot = { s, a };
          const said = this.say(text.slice(a, b), run);
          for (const [x, y] of all.slice(i + 1, i + 9)) if (this.speaking === run) Narator.prepare(text.slice(x, y), this.lang, this.voice);
          if (i === Math.max(0, all.length - 5) && this.sleepAt !== 'bab') this.nextPart(s + 1, run).catch(() => {});
          await said;
        }
        if (this.speaking !== run) return;
        if (this.sleepAt === 'bab' || s >= v.book.sections.length - 1) break;
        s++; c = 0;
        await v.show(s);
      }
    } catch (e) { console.warn(e); if (this.speaking === run) toast('Narator gagal dijalankan. Coba tutup aplikasi lain, lalu ulangi.'); }
    if (this.speaking === run) this.stopTts();
  }
  /** Kalimat pertama bagian berikutnya disiapkan lebih dulu supaya pergantian bab tidak hening lama. */
  async nextPart(s, run) {
    const { book } = this.view;
    if (s >= book.sections.length) return;
    const text = await book.text(s), lang = await wanted(book, text), cuts = blockStarts(await book.element(s));
    if (this.speaking !== run) return;
    for (const [a, b] of sentences(text, 0, cuts).slice(0, 4)) Narator.prepare(text.slice(a, b), lang, S.settings[lang === 'id' ? 'voiceId' : 'voiceEn']);
  }
  say(text, run) {
    if (this.sleepAt && this.sleepAt !== 'bab' && Date.now() > this.sleepAt) { this.stopTts(); return Promise.resolve(); }
    return Narator.say(text, this.lang, this.voice, () => { if (this.waiting && this.speaking === run) { this.waiting = false; this.drawTts(true); } }, () => {
      if (this.speaking !== run) return;
      if (!this.waiting) { this.waiting = true; this.drawTts(true); }
      if (Narator.struggling() && !this.hinted) { this.hinted = true; toast('Suara lebih lancar lewat aplikasi APK.', { label: 'Lihat', run: () => open('/aplikasi#apk') }); }
    });
  }
  /** Web: suara diunduh sekali. APK sudah membawanya sendiri. */
  async voiceSheet(from) {
    const size = await Narator.size().catch(() => 0);
    if (!size) return toast('Perlu internet sekali untuk memasang suara narator.');
    const stop = new AbortController();
    const bar = h('i', { style: 'width:0' }), note = h('p', { class: 'lead', role: 'status' }, size < 5e7 ? `Perbaikan suara: lebih jernih dan jedanya lebih pendek. Ukurannya ${Math.round(size / 1e6)} MB.` : `Suara wanita dan pria, Indonesia dan English. Ukurannya ${Math.round(size / 1e6)} MB, cukup sekali. Setelah itu narator jalan tanpa internet.`);
    const track = h('div', { class: 'track', hidden: true, style: 'margin-top:14px' }, bar);
    const go = h('button', { class: 'btn', style: 'margin-top:18px', onclick: async () => {
      go.hidden = true; track.hidden = false;
      try {
        await Narator.download((p) => { bar.style.width = `${p * 100}%`; note.textContent = `Memasang suara narator… ${Math.floor(p * 100)}%`; }, stop.signal);
        if (stop.signal.aborted) return;
        closeSheet();
        if (!this.closed) this.startTts(from);
      } catch (e) {
        if (stop.signal.aborted) return;
        console.warn(e);
        note.textContent = e.name === 'QuotaExceededError' ? 'Ruang penyimpanan tidak cukup. Kosongkan sedikit, lalu coba lagi.' : 'Unduhan terputus. Yang sudah masuk tidak diulang.';
        go.textContent = 'Coba lagi'; go.hidden = false;
      }
    } }, size < 5e7 ? 'Perbarui suara' : 'Pasang suara');
    sheet(size < 5e7 ? 'Perbarui suara narator' : 'Pasang suara narator', [note, track, go], { onclose: () => stop.abort() });
  }
  narratorFields() {
    const again = () => { if (this.speaking) this.startTts(this.spot?.a); };
    const pick = (k) => (v) => { this.look(k, v, false); again(); };
    const sex = [['wanita', 'Wanita'], ['pria', 'Pria']], s = S.settings;
    return [
      seg('Bahasa narator', [['auto', 'Ikuti buku'], ['id', 'Indonesia'], ['en', 'English']], s.narrator, pick('narrator')),
      seg('Narator Indonesia', sex, s.voiceId, pick('voiceId')),
      seg('Narator English', sex, s.voiceEn, pick('voiceEn')),
    ];
  }
  drawTts(on) {
    this.ttsBar.hidden = !on;
    this.ttsBtn.classList.toggle('on', on);
    if (!on) return;
    const rate = h('button', { class: 'chip', 'aria-label': 'Kecepatan suara', onclick: () => { const r = [0.8, 1, 1.2, 1.5, 1.8]; S.settings.rate = r[(r.indexOf(S.settings.rate) + 1) % r.length]; save('settings'); rate.textContent = `${String(S.settings.rate).replace('.', ',')}×`; Narator.setRate(S.settings.rate); } }, `${String(S.settings.rate).replace('.', ',')}×`);
    const narrator = h('button', { class: 'chip lang', 'aria-label': 'Pilih narator', onclick: () => sheet('Narator', [...this.narratorFields(), h('p', { class: 'lead', style: 'margin-top:14px' }, 'Suara dibuat oleh komputer di perangkat ini.')], { clear: true }) }, this.waiting ? 'Menyiapkan suara…' : `${langName(this.lang)} · ${this.voice === 'pria' ? 'Pria' : 'Wanita'}`);
    const opts = [[0, 'Timer'], [15, '15 mnt'], [30, '30 mnt'], [60, '60 mnt'], ['bab', 'Akhir bab']];
    const cur = Math.max(0, opts.findIndex(([k]) => k === this.sleepSet));
    const timer = h('button', { class: 'chip', 'aria-label': 'Berhenti otomatis', onclick: () => { const i = (opts.findIndex(([k]) => k === (this.sleepSet || 0)) + 1) % opts.length; const [k, t] = opts[i]; this.sleepSet = k; this.sleepAt = typeof k === 'number' ? (k ? Date.now() + k * 60000 : 0) : k; timer.textContent = t; } }, opts[cur][1]);
    this.ttsBar.replaceChildren(ib('stop', 'Berhenti', () => this.stopTts()), narrator, rate, timer);
  }
  stopTts() {
    if (!this.speaking) return;
    this.speaking = null;
    Narator.hush();
    this.view?.clearFlash?.();
    this.drawTts(false);
    this.applyLook();
  }

  close() {
    this.persist();
    this.stopTts();
    this.closed = true;
    clearInterval(this.clock);
    this.offs.forEach((f) => f());
    if (Keys) Keys.capture({ on: false }).catch(() => {});
    if (Bar) Bar.show().catch(() => {});
    this.awake(false);
    closeSheet();
    this.view?.destroy();
    this.doc?.loadingTask?.destroy();
    this.el.remove();
    sync().catch(() => {});
    this.onclose?.();
  }
}

/** Posisi awal tiap judul, paragraf, dan butir daftar di dalam teks bagian. */
function blockStarts(el) {
  const cuts = new Set(), block = /^(h[1-6]|p|li|div|blockquote|figcaption|td|th|dt|dd|section|br|pre)$/;
  let n = 0;
  const walk = (x) => {
    if (x.nodeType === 3) { n += x.data.length; return; }
    const cut = block.test(x.localName);
    if (cut) cuts.add(n);
    x.childNodes.forEach(walk);
    if (cut) cuts.add(n);
  };
  walk(el);
  return cuts;
}
export function sentences(text, from = 0, cuts = null) {
  if (cuts?.size) {
    const at = [from, ...[...cuts].filter((x) => x > from && x < text.length).sort((a, b) => a - b), text.length];
    return at.slice(0, -1).flatMap((a, i) => sentences(text.slice(a, at[i + 1])).map(([x, y]) => [a + x, a + y]));
  }
  const out = [];
  const re = /[^.!?…\n]+(?:[.!?…]+["”’)\]]*|\n|$)/g;
  re.lastIndex = from;
  for (let m; (m = re.exec(text));) {
    let a = m.index + m[0].search(/\S/);
    const b = m.index + m[0].trimEnd().length;
    if (!/[\p{L}\p{N}]/u.test(m[0])) continue;
    // Mesin suara tersedak pada kalimat yang sangat panjang: potong di koma atau spasi.
    while (b - a > 280) { const cut = Math.max(text.lastIndexOf(', ', a + 260) + 1, text.lastIndexOf(' ', a + 260)); const at = cut > a + 40 ? cut : a + 260; out.push([a, at]); a = at; while (/\s/.test(text[a])) a++; }
    if (b > a) out.push([a, b]);
  }
  return out;
}

export const markItem = (m, go, del) => h('li', { class: m.color || '' }, h('button', { onclick: go }, h('span', {}, m.excerpt || 'Penanda'), m.note && h('em', {}, m.note)), del && ib('trash', 'Hapus', del));
