// PDF: tampilan halaman asli (gulir, cubit untuk memperbesar) dan "Mode teks" yang mengalirkan
// ulang isi PDF supaya nyaman dibaca di layar HP dengan semua fitur pembaca teks.
import { files } from 'bd/store';

let lib;
async function pdfjs() {
  if (!lib) {
    lib = await import('/reader-app/pdfjs/pdf.min.js');
    lib.GlobalWorkerOptions.workerSrc = '/reader-app/pdfjs/pdf.worker.min.js';
  }
  return lib;
}
export async function openPdf(buf) {
  const L = await pdfjs();
  // PDF penulis tidak dipercaya: formulir XFA dimatikan, dan skrip di dalam PDF tidak pernah dijalankan.
  return L.getDocument({ data: new Uint8Array(buf.slice(0)), enableXfa: false, wasmUrl: '/reader-app/pdfjs/wasm/', standardFontDataUrl: '/reader-app/pdfjs/standard_fonts/' }).promise;
}
export async function outline(doc) {
  const out = [];
  const walk = async (items, depth) => {
    for (const it of items ?? []) {
      try {
        const dest = typeof it.dest === 'string' ? await doc.getDestination(it.dest) : it.dest;
        if (dest?.[0]) out.push({ label: it.title.trim() || 'Tanpa judul', depth, p: (typeof dest[0] === 'object' ? await doc.getPageIndex(dest[0]) : dest[0]) + 1 });
      } catch { /* tautan daftar isi rusak: lewati */ }
      if (depth < 3) await walk(it.items, depth + 1);
    }
  };
  await walk(await doc.getOutline().catch(() => null), 0);
  return out;
}

export class PdfView {
  constructor(host, doc, hooks) {
    Object.assign(this, { host, doc, hooks, zoom: 1, page: 1 });
    this.box = document.createElement('div');
    this.box.className = 'pdf';
    this.inner = document.createElement('div');
    this.inner.className = 'pdf-in';
    this.box.append(this.inner);
    host.append(this.box);
    this.live = new Map();
    this.box.addEventListener('scroll', () => { cancelAnimationFrame(this.raf); this.raf = requestAnimationFrame(() => this.update()); }, { passive: true });
    this.ro = new ResizeObserver(() => { clearTimeout(this.rt); this.rt = setTimeout(() => this.layout(), 150); });
    this.gestures();
  }
  async init(p, f = 0) {
    const v = (await this.doc.getPage(1)).getViewport({ scale: 1 });
    this.sizes = Array.from({ length: this.doc.numPages }, () => ({ w: v.width, h: v.height }));
    this.els = this.sizes.map((_, i) => { const d = document.createElement('div'); d.className = 'pg'; d.dataset.n = i + 1; return d; });
    this.inner.append(...this.els);
    this.page = p;
    this.frac = f;
    this.layout();
    this.ro.observe(this.box);
  }
  layout() {
    const W = this.box.clientWidth;
    if (!W) return;
    const { page, frac } = this;
    this.width = Math.min(W - 16, 900) * this.zoom;
    this.inner.style.width = `${Math.max(W, this.width + 16)}px`;
    this.els.forEach((d, i) => this.size(d, i));
    this.free();
    this.to(page, frac);
  }
  size(d, i) { const s = this.sizes[i]; d.style.width = `${this.width}px`; d.style.height = `${(this.width * s.h) / s.w}px`; }
  free() { for (const [n, r] of this.live) { r.task?.cancel(); this.els[n - 1].replaceChildren(); } this.live.clear(); }
  to(p, f = 0) {
    const d = this.els[Math.min(Math.max(1, p), this.els.length) - 1];
    this.box.scrollTop = d.offsetTop - 8 + f * d.offsetHeight;
    this.update();
  }
  update() {
    const top = this.box.scrollTop, H = this.box.clientHeight;
    let lo = 0, hi = this.els.length - 1;
    while (lo < hi) { const m = (lo + hi) >> 1; if (this.els[m].offsetTop + this.els[m].offsetHeight > top + 12) hi = m; else lo = m + 1; }
    const d = this.els[lo];
    this.page = lo + 1;
    this.frac = Math.max(0, (top + 8 - d.offsetTop) / d.offsetHeight);
    const want = new Set();
    for (let i = Math.max(0, lo - 1); i < this.els.length && (want.size < 2 || this.els[i].offsetTop < top + H * 1.8); i++) want.add(i + 1);
    for (const [n, r] of this.live) if (!want.has(n)) { r.task?.cancel(); this.els[n - 1].replaceChildren(); this.live.delete(n); }
    want.forEach((n) => this.render(n));
    this.hooks.move?.();
  }
  async render(n) {
    if (this.live.has(n)) return;
    const r = {};
    this.live.set(n, r);
    try {
      const pg = await this.doc.getPage(n);
      if (this.live.get(n) !== r) return;
      const v1 = pg.getViewport({ scale: 1 });
      const s = this.sizes[n - 1];
      if (Math.abs(s.h / s.w - v1.height / v1.width) > 0.002) {
        const keep = [this.page, this.frac];
        this.sizes[n - 1] = { w: v1.width, h: v1.height };
        this.size(this.els[n - 1], n - 1);
        if (n < keep[0]) this.to(...keep);
      }
      // Batas kanvas iPhone sekitar 16 juta piksel.
      let scale = (this.width / v1.width) * Math.min(devicePixelRatio || 1, 2.5);
      scale = Math.min(scale, Math.sqrt(12e6 / (v1.width * v1.height)));
      const v = pg.getViewport({ scale });
      const c = document.createElement('canvas');
      c.width = Math.floor(v.width);
      c.height = Math.floor(v.height);
      r.task = pg.render({ canvas: c, viewport: v });
      await r.task.promise;
      if (this.live.get(n) === r) this.els[n - 1].replaceChildren(c);
    } catch (e) { if (e?.name !== 'RenderingCancelledException') console.warn('halaman', n, e); }
  }
  setZoom(z, cx = this.box.clientWidth / 2, cy = this.box.clientHeight / 2) {
    z = Math.min(5, Math.max(1, z));
    if (Math.abs(z - this.zoom) < 0.01) { this.inner.style.transform = ''; return; }
    const k = z / this.zoom;
    const d = this.els[this.page - 1];
    const y = this.box.scrollTop + cy, x = this.box.scrollLeft + cx;
    const inPage = (y - d.offsetTop) / d.offsetHeight;
    this.zoom = z;
    this.inner.style.transform = '';
    this.layout();
    this.box.scrollTop = d.offsetTop + inPage * d.offsetHeight - cy;
    this.box.scrollLeft = x * k - cx;
    this.update();
  }
  next() { this.box.scrollBy({ top: this.box.clientHeight * 0.9, behavior: 'smooth' }); }
  prev() { this.box.scrollBy({ top: -this.box.clientHeight * 0.9, behavior: 'smooth' }); }
  progress() { return this.box.scrollTop + this.box.clientHeight >= this.box.scrollHeight - 30 ? 100 : (100 * (this.page - 1 + Math.min(1, this.frac))) / this.els.length; }
  gestures() {
    const b = this.box;
    let g = null, last = 0, tap = null;
    const dist = (t) => Math.hypot(t[0].clientX - t[1].clientX, t[0].clientY - t[1].clientY);
    b.addEventListener('touchstart', (e) => {
      if (e.touches.length !== 2) return;
      const r = b.getBoundingClientRect();
      g = { d: dist(e.touches), x: (e.touches[0].clientX + e.touches[1].clientX) / 2 - r.left, y: (e.touches[0].clientY + e.touches[1].clientY) / 2 - r.top, k: 1 };
      this.inner.style.transformOrigin = `${b.scrollLeft + g.x}px ${b.scrollTop + g.y}px`;
    }, { passive: true });
    b.addEventListener('touchmove', (e) => {
      if (!g || e.touches.length !== 2) return;
      e.preventDefault();
      g.k = Math.min(5 / this.zoom, Math.max(0.8 / this.zoom, dist(e.touches) / g.d));
      this.inner.style.transform = `scale(${g.k})`;
    }, { passive: false });
    b.addEventListener('touchend', (e) => { if (g && e.touches.length < 2) { const q = g; g = null; last = Date.now(); this.setZoom(this.zoom * q.k, q.x, q.y); } });
    b.addEventListener('click', (e) => {
      if (Date.now() - last < 400) return;
      const r = b.getBoundingClientRect();
      const x = e.clientX - r.left, y = e.clientY - r.top;
      if (tap) { clearTimeout(tap); tap = null; this.setZoom(this.zoom > 1.1 ? 1 : 2, x, y); return; }
      tap = setTimeout(() => { tap = null; this.hooks.tap?.('mid'); }, 260);
    });
  }
  destroy() { this.ro.disconnect(); this.free(); this.host.replaceChildren(); }
}

// ── Mode teks ──────────────────────────────────────────────────────────
const MARKER = /Dibeli oleh:.*Order BD-/i; // watermark pembeli: tetap ada di halaman asli

export async function pageLines(doc, n) {
  const pg = await doc.getPage(n);
  const H = pg.getViewport({ scale: 1 }).height;
  const { items } = await pg.getTextContent();
  const lines = [];
  let cur = null;
  for (const it of items) {
    if (!it.str || Math.abs(it.transform[1]) > 0.5 || MARKER.test(it.str)) continue;
    const [, , , d, x, y] = it.transform;
    const size = Math.abs(d) || it.height;
    if (cur && Math.abs(cur.y - y) < Math.max(size, cur.size) * 0.45 && x >= cur.x1 - size) {
      if (x - cur.x1 > size * 0.16 && !/\s$/.test(cur.t) && !/^\s/.test(it.str)) cur.t += ' ';
      cur.t += it.str;
      cur.x1 = x + it.width;
      if (it.str.trim()) cur.size = Math.max(cur.size, size);
    } else if (it.str.trim()) {
      cur = { t: it.str, x0: x, x1: x + it.width, y, size, top: 1 - y / H };
      lines.push(cur);
    }
  }
  pg.cleanup();
  return lines.map((l) => ({ ...l, t: l.t.replace(/\s+/g, ' ').trim() })).filter((l) => l.t);
}

/** Susun baris-baris PDF menjadi paragraf. */
export function toBlocks(pages) {
  const sizes = new Map(), heads = new Map();
  const key = (t) => t.replace(/\d+/g, '#').toLowerCase();
  for (const ls of pages) {
    ls.forEach((l) => sizes.set(Math.round(l.size * 2) / 2, (sizes.get(Math.round(l.size * 2) / 2) || 0) + l.t.length));
    new Set([ls[0], ls.at(-1)].filter((l) => l && (l.top < 0.12 || l.top > 0.88)).map((l) => key(l.t))).forEach((k) => heads.set(k, (heads.get(k) || 0) + 1));
  }
  const body = [...sizes].sort((a, b) => b[1] - a[1])[0]?.[0] || 11;
  const repeat = new Set([...heads].filter(([k, c]) => c > Math.max(2, pages.length * 0.25) || /^(hal(aman)?\.?\s*)?[#ivxlc\s\-–|/]+$/.test(k)).map(([k]) => k));
  const out = [];
  let para = null;
  pages.forEach((raw, i) => {
    const ls = raw.filter((l, j) => !((j === 0 || j === raw.length - 1) && (l.top < 0.12 || l.top > 0.88) && repeat.has(key(l.t))));
    const marker = { t: 'pg', p: i + 1 };
    const chars = ls.reduce((a, l) => a + l.t.length, 0);
    if (chars < 25) { para = null; out.push(marker, { t: 'img', p: i + 1 }); return; }
    const right = Math.max(...ls.map((l) => l.x1)), left = Math.min(...ls.map((l) => l.x0));
    const gaps = ls.slice(1).map((l, j) => ls[j].y - l.y).filter((g) => g > 0).sort((a, b) => a - b);
    const gap = gaps[gaps.length >> 1] || body * 1.4;
    let prev = null;
    let placed = false;
    for (const l of ls) {
      const head = l.size > body * 1.16 && l.t.length < 140;
      const bullet = /^([•●▪◦‣–-]|\d{1,2}[.)])\s/.test(l.t);
      const fresh = !para || head !== (para.t === 'h') || (head && prev && Math.abs(prev.size - l.size) > 1) || bullet
        || (prev ? prev.y - l.y > gap * 1.38 || prev.y < l.y || (prev.x1 < right - (right - left) * 0.18 && /[.!?:”"]$/.test(prev.t)) || (l.x0 > prev.x0 + body * 0.9 && l.x0 < left + (right - left) * 0.3 && !para.bullet)
          : !(para.t === 'p' && !/[.!?:”"]$/.test(para.x) && /^[a-zà-ÿ,]/.test(l.t)));
      if (fresh) {
        if (!placed) { out.push(marker); placed = true; }
        para = { t: head ? 'h' : 'p', x: l.t, bullet };
        out.push(para);
      } else {
        const m = para.x.match(/([\p{L}]+)-$/u);
        // "buku-" + "buku" adalah kata ulang; selain itu tanda hubung hanya pemenggalan baris.
        if (m) para.x = (l.t.toLowerCase().startsWith(m[1].toLowerCase()) || m[1].length < 2 ? para.x : para.x.slice(0, -1)) + l.t;
        else para.x += ` ${l.t}`;
      }
      prev = l;
    }
    if (!placed) out.push(marker); // seluruh halaman menyambung paragraf sebelumnya
  });
  return out;
}

export class PdfTextBook {
  static async open(doc, key, title, toc, onProgress) {
    const b = new PdfTextBook();
    Object.assign(b, { doc, title, lang: 'id', urls: [] });
    const cacheKey = `${key}:teks1`;
    let blocks = await files.get(cacheKey).catch(() => null);
    if (!blocks) {
      const pages = [];
      for (let n = 1; n <= doc.numPages; n++) { pages.push(await pageLines(doc, n)); onProgress?.(n / doc.numPages); }
      if (pages.reduce((a, p) => a + p.reduce((c, l) => c + l.t.length, 0), 0) < doc.numPages * 40) throw new Error('PDF ini berupa gambar, jadi Mode teks tidak tersedia.');
      blocks = toBlocks(pages);
      files.put(cacheKey, blocks).catch(() => {});
    }
    // Bagian mengikuti daftar isi PDF; kalau tidak ada, dipotong tiap 12 halaman.
    const top = toc.filter((t) => t.depth === 0);
    const starts = top.length >= 3 ? [...new Set([1, ...top.map((t) => t.p)])].sort((x, y) => x - y) : Array.from({ length: Math.ceil(doc.numPages / 12) }, (_, i) => i * 12 + 1);
    b.sections = starts.map((p, i) => ({ from: p, to: (starts[i + 1] ?? doc.numPages + 1) - 1, title: top.findLast((t) => t.p <= p)?.label || `Halaman ${p}–${(starts[i + 1] ?? doc.numPages + 1) - 1}`, blocks: [], len: 0 }));
    let s = 0;
    for (const k of blocks) {
      if (k.t === 'pg') while (s < b.sections.length - 1 && k.p > b.sections[s].to) s++;
      b.sections[s].blocks.push(k);
      b.sections[s].len += k.x?.length || 0;
    }
    b.toc = (toc.length ? toc : b.sections.map((x) => ({ label: x.title, depth: 0, p: x.from }))).map((t) => ({ ...t, ...b.find(t.p) }));
    return b;
  }
  find(p) { const s = Math.max(0, this.sections.findLastIndex((x) => x.from <= p)); return { s, id: `pg${p}` }; }
  async element(i) {
    const d = document.createElement('div');
    for (const k of this.sections[i].blocks) {
      if (k.t === 'pg') { const a = document.createElement('a'); a.className = 'pgmark'; a.id = `bk-pg${k.p}`; a.dataset.page = k.p; a.setAttribute('aria-label', `Buka halaman asli ${k.p}`); d.append(a); } else if (k.t === 'img') { const m = document.createElement('img'); m.dataset.p = k.p; m.alt = `Halaman ${k.p}`; d.append(m); } else {
        const e = document.createElement(k.t === 'h' ? 'h2' : 'p');
        if (k.bullet) e.className = 'bullet';
        e.textContent = k.x;
        d.append(e);
      }
    }
    return d;
  }
  async hydrate(el) {
    for (const img of el.querySelectorAll('img')) {
      try {
        const pg = await this.doc.getPage(+img.dataset.p);
        const v = pg.getViewport({ scale: 1000 / pg.getViewport({ scale: 1 }).width });
        const c = document.createElement('canvas');
        c.width = v.width; c.height = v.height;
        await pg.render({ canvas: c, viewport: v }).promise;
        const u = URL.createObjectURL(await new Promise((r) => c.toBlob(r, 'image/jpeg', 0.85)));
        this.urls.push(u);
        img.src = u;
        await img.decode();
      } catch { img.remove(); }
    }
  }
  async text(i) { return this.sections[i].blocks.map((k) => k.x || '').join(''); }
  destroy() { this.urls.forEach((u) => URL.revokeObjectURL(u)); }
}
