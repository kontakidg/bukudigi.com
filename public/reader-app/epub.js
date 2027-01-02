// Membuka EPUB tanpa pustaka luar. Naskah penulis tidak dipercaya: isinya disalin lewat
// daftar tag/atribut yang diizinkan, jadi skrip, iframe, dan gambar pelacak tidak pernah ikut.

export class Zip {
  constructor(buf) {
    this.u8 = new Uint8Array(buf);
    const v = (this.v = new DataView(buf));
    let e = v.byteLength - 22;
    const min = Math.max(0, e - 65535);
    while (e >= min && v.getUint32(e, true) !== 0x06054b50) e--;
    if (e < min) throw new Error('File EPUB rusak.');
    let p = v.getUint32(e + 16, true);
    this.files = new Map();
    for (let n = v.getUint16(e + 10, true); n-- && v.getUint32(p, true) === 0x02014b50;) {
      const len = v.getUint16(p + 28, true);
      const name = new TextDecoder().decode(this.u8.subarray(p + 46, p + 46 + len));
      this.files.set(name, { method: v.getUint16(p + 10, true), size: v.getUint32(p + 20, true), at: v.getUint32(p + 42, true) });
      p += 46 + len + v.getUint16(p + 30, true) + v.getUint16(p + 32, true);
    }
  }
  has(n) { return this.files.has(n); }
  async bytes(name) {
    const f = this.files.get(name);
    if (!f) throw new Error(`Berkas hilang di EPUB: ${name}`);
    const start = f.at + 30 + this.v.getUint16(f.at + 26, true) + this.v.getUint16(f.at + 28, true);
    const raw = this.u8.subarray(start, start + f.size);
    if (f.method === 0) return raw;
    if (typeof DecompressionStream === 'undefined') throw new Error('Perbarui browser atau sistem HP kamu untuk membuka EPUB.');
    const s = new Blob([raw]).stream().pipeThrough(new DecompressionStream('deflate-raw'));
    return new Uint8Array(await new Response(s).arrayBuffer());
  }
  async text(name) { return new TextDecoder().decode(await this.bytes(name)); }
}

const TAGS = new Set('a abbr address article aside b bdi bdo big blockquote br caption center cite code col colgroup dd del details dfn div dl dt em figcaption figure footer h1 h2 h3 h4 h5 h6 header hr i img ins kbd li main mark nav ol p pre q rp rt ruby s samp section small span strong sub summary sup table tbody td tfoot th thead time tr tt u ul var wbr'.split(' '));
const DROP = new Set('script style head title link meta base iframe frame object embed applet form input button select textarea template noscript audio video source track canvas dialog portal'.split(' '));
const ATTRS = new Set('alt title lang dir colspan rowspan start value reversed'.split(' '));
const PROPS = /^(text-(indent|transform|decoration.*)|font-(weight|style|variant.*)|letter-spacing|margin-.*|padding-.*|border-.*|display|float|clear|list-style-type|vertical-align|(-webkit-)?(column-)?break-.*|page-break-.*|width|max-width|white-space)$/;
const IMG = { jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', gif: 'image/gif', webp: 'image/webp', svg: 'image/svg+xml', avif: 'image/avif' };

/** Saring deklarasi CSS: tata letak dipertahankan, warna/ukuran tetap/posisi dibuang agar tema malam dan ukuran huruf selalu jalan. */
function safeCss(style, keepFont) {
  let out = '';
  for (let i = 0; i < style.length; i++) {
    const p = style[i];
    const v = style.getPropertyValue(p).trim();
    if (!v || /url\(|expression|image-set|attr\(/i.test(v)) continue;
    if (p === 'text-align') { if (/center|right|end/.test(v)) out += `${p}:${v};`; continue; }
    if (p === 'font-size') { if (/(em|%)$|smaller|larger/.test(v)) out += `${p}:${v};`; continue; }
    if (p === 'font-family') { if (keepFont) out += `${p}:${v};`; continue; }
    if (p === 'display' && !/^(none|block|inline|inline-block|list-item|table.*)$/.test(v)) continue;
    if (/^border-.*(color|image)/.test(p)) continue;
    if (/^margin-(left|right)$/.test(p) && /^-/.test(v)) continue;
    if (PROPS.test(p)) out += `${p}:${v};`;
  }
  return out;
}

const dirOf = (p) => p.slice(0, p.lastIndexOf('/') + 1);
export function join(base, rel) {
  const out = [];
  let path = rel.split('#')[0].split('?')[0];
  try { path = decodeURIComponent(path); } catch { /* biarkan apa adanya */ }
  for (const s of (path.startsWith('/') ? path : dirOf(base) + path).split('/')) {
    if (s === '..') out.pop(); else if (s && s !== '.') out.push(s);
  }
  return out.join('/');
}
const xml = (t) => new DOMParser().parseFromString(t, 'application/xml');
const all = (n, tag) => [...n.getElementsByTagNameNS('*', tag)];

export class EpubBook {
  static async open(buf) { const b = new EpubBook(); await b.init(new Zip(buf)); return b; }

  async init(zip) {
    this.zip = zip;
    this.urls = [];
    this.cache = new Map();
    const opf = all(xml(await zip.text('META-INF/container.xml')), 'rootfile')[0]?.getAttribute('full-path');
    if (!opf) throw new Error('Isi EPUB tidak lengkap.');
    const doc = xml(await zip.text(opf));
    if (zip.has('META-INF/encryption.xml')) {
      // Font yang disamarkan masih boleh; isi yang dienkripsi berarti buku berkunci DRM.
      const locked = all(xml(await zip.text('META-INF/encryption.xml')), 'EncryptionMethod').some((m) => !/idpf\.org\/2008\/embedding|ns\.adobe\.com\/pdf\/enc/.test(m.getAttribute('Algorithm') || ''));
      if (locked) throw new Error('Buku ini dikunci (DRM) oleh penjualnya, jadi hanya bisa dibuka di aplikasi penjual itu.');
    }
    this.lang = (all(doc, 'language')[0]?.textContent || 'id').trim();
    this.title = all(doc, 'title')[0]?.textContent.trim() || '';
    this.author = all(doc, 'creator').map((x) => x.textContent.trim()).filter(Boolean).join(', ');
    const items = new Map();
    for (const it of all(doc, 'item')) items.set(it.getAttribute('id'), { path: join(opf, it.getAttribute('href') || ''), type: it.getAttribute('media-type') || '', props: it.getAttribute('properties') || '' });
    this.sections = all(doc, 'itemref').map((r) => items.get(r.getAttribute('idref'))).filter((i) => i && zip.has(i.path)).map((i) => ({ path: i.path, title: '', len: 0 }));
    if (!this.sections.length) throw new Error('EPUB ini tidak punya isi.');
    const named = items.get(all(doc, 'meta').find((m) => m.getAttribute('name') === 'cover')?.getAttribute('content'));
    this.coverItem = [[...items.values()].find((i) => /\bcover-image\b/.test(i.props)), named, [...items.entries()].find(([k, i]) => /cover|sampul/i.test(k + i.path) && i.type.startsWith('image/'))?.[1]].find((i) => i?.type.startsWith('image/') && zip.has(i.path)) || null;
    this.css = [...items.values()].filter((i) => i.type === 'text/css' && zip.has(i.path)).map((i) => i.path);

    const nav = [...items.values()].find((i) => /\bnav\b/.test(i.props));
    const ncx = [...items.values()].find((i) => i.type === 'application/x-dtbncx+xml');
    this.toc = [];
    try { if (nav) this.toc = this.navToc(await zip.text(nav.path), nav.path); } catch (e) { console.warn(e); }
    try { if (!this.toc.length && ncx) this.toc = this.ncxToc(await zip.text(ncx.path), ncx.path); } catch (e) { console.warn(e); }

    for (let i = 0; i < this.sections.length; i++) {
      const el = await this.element(i);
      this.sections[i].len = el.textContent.length;
      this.sections[i].title = this.toc.find((t) => t.s === i)?.label || '';
      if (i % 8 === 7) await new Promise((r) => setTimeout(r));
    }
    if (!this.toc.length) {
      for (let i = 0; i < this.sections.length; i++) {
        const h = (await this.element(i)).querySelector('h1,h2,h3')?.textContent.trim();
        this.sections[i].title = h || `Bagian ${i + 1}`;
        this.toc.push({ label: this.sections[i].title, depth: 0, s: i, id: '' });
      }
    }
    for (let i = 1; i < this.sections.length; i++) this.sections[i].title ||= this.sections[i - 1].title;
  }

  entry(label, href, base, depth) {
    const s = this.sections.findIndex((x) => x.path === join(base, href));
    return s < 0 ? null : { label: label.replace(/\s+/g, ' ').trim() || 'Tanpa judul', depth, s, id: href.split('#')[1] || '' };
  }
  navToc(text, base) {
    const d = new DOMParser().parseFromString(text, 'text/html');
    const nav = [...d.querySelectorAll('nav')].find((n) => (n.getAttribute('epub:type') || '').includes('toc')) || d.querySelector('nav');
    const out = [];
    const walk = (ol, depth) => {
      for (const li of ol?.children ?? []) {
        const a = li.querySelector(':scope > a');
        const e = a && this.entry(a.textContent, a.getAttribute('href') || '', base, depth);
        if (e) out.push(e);
        const sub = li.querySelector(':scope > ol');
        if (sub) walk(sub, depth + 1);
      }
    };
    walk(nav?.querySelector('ol'), 0);
    return out;
  }
  ncxToc(text, base) {
    const out = [];
    const walk = (n, depth) => {
      for (const p of n.children) {
        if (p.localName !== 'navPoint') continue;
        const e = this.entry(all(p, 'text')[0]?.textContent || '', all(p, 'content')[0]?.getAttribute('src') || '', base, depth);
        if (e) out.push(e);
        walk(p, depth + 1);
      }
    };
    const map = all(xml(text), 'navMap')[0];
    if (map) walk(map, 0);
    return out;
  }

  /** Isi satu bagian sebagai <div> bersih (gambar belum dimuat). Selalu salinan baru. */
  async element(i) {
    if (!this.cache.has(i)) {
      const path = this.sections[i].path;
      const src = await this.zip.text(path);
      let d = new DOMParser().parseFromString(src, 'application/xhtml+xml');
      if (d.getElementsByTagName('parsererror').length) d = new DOMParser().parseFromString(src.replace(/<(title|script|style|a|div|span|p|i|b|em|strong|td)\b([^<>]*)\/>/gi, '<$1$2></$1>'), 'text/html');
      const out = document.createElement('div');
      const body = d.body || all(d, 'body')[0];
      if (body) this.copy(body, out, path);
      this.cache.set(i, out);
    }
    return this.cache.get(i).cloneNode(true);
  }

  copy(from, to, path) {
    for (const n of from.childNodes) {
      if (n.nodeType === 3 || n.nodeType === 4) { to.append(document.createTextNode(n.data)); continue; }
      if (n.nodeType !== 1) continue;
      const tag = n.localName.toLowerCase();
      if (DROP.has(tag)) continue;
      if (tag === 'svg') { this.svg(n, to, path); continue; }
      if (!TAGS.has(tag)) { this.copy(n, to, path); continue; }
      const el = document.createElement(tag);
      for (const a of n.attributes) {
        const k = a.name.toLowerCase();
        if (k === 'class') el.className = a.value.split(/\s+/).filter(Boolean).map((c) => `b-${c}`).join(' ');
        else if (k === 'id' || (k === 'name' && tag === 'a')) el.id = `bk-${a.value}`;
        else if (k === 'hidden') el.hidden = true;
        else if (k === 'style') { const t = document.createElement('i'); t.style.cssText = a.value; const c = safeCss(t.style); if (c) el.style.cssText = c; }
        else if (k === 'href' && tag === 'a') this.link(el, a.value, path);
        else if (k === 'src' && tag === 'img') { if (!/^[a-z]+:/i.test(a.value)) el.dataset.src = join(path, a.value); }
        else if (k === 'epub:type' && /noteref/.test(a.value)) el.dataset.note = '1';
        else if (ATTRS.has(k)) el.setAttribute(k, a.value);
      }
      this.copy(n, el, path);
      to.append(el);
    }
  }
  link(el, href, path) {
    if (/^(https?:|mailto:)/i.test(href)) { el.href = href; el.target = '_blank'; el.rel = 'noopener noreferrer'; return; }
    if (/^[a-z]+:/i.test(href)) return;
    const s = this.sections.findIndex((x) => x.path === (href.startsWith('#') ? path : join(path, href)));
    if (s >= 0) { el.dataset.s = s; el.dataset.id = href.split('#')[1] || ''; }
  }
  svg(n, to, path) {
    const im = all(n, 'image')[0];
    const href = im && (im.getAttribute('href') || im.getAttributeNS('http://www.w3.org/1999/xlink', 'href'));
    const img = document.createElement('img');
    img.alt = '';
    if (href && !/^[a-z]+:/i.test(href)) img.dataset.src = join(path, href);
    // Di dalam <img>, SVG tidak bisa menjalankan skrip atau memuat sumber luar.
    else if (!im) { if (!n.getAttribute('xmlns')) n.setAttribute('xmlns', 'http://www.w3.org/2000/svg'); img.dataset.svg = new XMLSerializer().serializeToString(n); }
    else return;
    to.append(img);
  }

  url(blob) { const u = URL.createObjectURL(blob); this.urls.push(u); return u; }
  async hydrate(el) {
    this.images ??= new Map();
    await Promise.all([...el.querySelectorAll('img')].map(async (img) => {
      try {
        if (img.dataset.svg) img.src = this.url(new Blob([img.dataset.svg], { type: 'image/svg+xml' }));
        else if (this.zip.has(img.dataset.src)) {
          const p = img.dataset.src;
          if (!this.images.has(p)) this.images.set(p, this.url(new Blob([await this.zip.bytes(p)], { type: IMG[p.split('.').pop().toLowerCase()] || 'image/jpeg' })));
          img.src = this.images.get(p);
        } else { img.remove(); return; }
        await Promise.race([img.decode(), new Promise((r) => setTimeout(r, 2500))]);
      } catch { /* gambar rusak: alt tetap tampil */ }
    }));
  }

  /** CSS penulis yang sudah disaring dan dikurung di dalam .bk */
  async styles(keepFont) {
    let out = '';
    for (const path of this.css) {
      const sh = new CSSStyleSheet();
      try { sh.replaceSync(await this.zip.text(path)); } catch { continue; }
      for (const r of sh.cssRules) {
        if (r instanceof CSSFontFaceRule && keepFont) await this.font(r.style, path);
        if (!(r instanceof CSSStyleRule)) continue;
        const css = safeCss(r.style, keepFont);
        if (!css || /\*|:root|\bhtml\b/.test(r.selectorText)) continue;
        if (/^\s*body\s*$/.test(r.selectorText)) { if (keepFont && r.style.fontFamily) out += `.bk{font-family:${r.style.fontFamily}}\n`; continue; }
        const sel = r.selectorText.replace(/\bbody\b\s*/g, '').replace(/\.([A-Za-z_][\w-]*)/g, '.b-$1').replace(/#([A-Za-z_][\w-]*)/g, '#bk-$1');
        if (sel.trim()) out += `.bk :is(${sel}){${css}}\n`;
      }
    }
    return out;
  }
  async font(style, path) {
    const src = style.getPropertyValue('src').match(/url\(["']?([^"')]+)/)?.[1];
    const file = src && join(path, src);
    if (!file || !this.zip.has(file) || (this.fonts ??= new Set()).has(file)) return;
    this.fonts.add(file);
    try {
      const f = new FontFace(style.getPropertyValue('font-family').replace(/["']/g, ''), await this.zip.bytes(file), { weight: style.getPropertyValue('font-weight') || 'normal', style: style.getPropertyValue('font-style') || 'normal' });
      await f.load();
      document.fonts.add(f);
      (this.faces ??= []).push(f);
    } catch { /* huruf rusak: pakai huruf bawaan */ }
  }

  async text(i) { return (this.texts ??= new Map()).get(i) ?? (this.texts.set(i, (await this.element(i)).textContent), this.texts.get(i)); }
  destroy() { this.urls.forEach((u) => URL.revokeObjectURL(u)); this.faces?.forEach((f) => document.fonts.delete(f)); }
}
