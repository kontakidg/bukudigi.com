// Menata teks buku menjadi halaman (kolom CSS) atau gulungan, dan menerjemahkan posisi layar
// menjadi posisi huruf, sehingga posisi baca tetap tepat walau huruf atau layar berubah.
const el = (c) => { const d = document.createElement('div'); d.className = c; return d; };

export class TextView {
  constructor(host, book, hooks) {
    Object.assign(this, { host, book, hooks, s: 0, page: 0, pages: 1, marks: [] });
    this.clip = el('clip');
    this.bk = el('bk');
    this.sheet = document.createElement('style');
    this.prevBtn = el('chap');
    this.nextBtn = el('chap');
    this.clip.append(this.prevBtn, this.bk, this.nextBtn);
    host.append(this.sheet, this.clip);
    this.clip.addEventListener('scroll', () => {
      if (this.flow === 'page') { this.clip.scrollLeft = this.clip.scrollTop = 0; return; }
      clearTimeout(this.st);
      this.st = setTimeout(() => this.moved(), 120);
    });
    this.ro = new ResizeObserver(() => { clearTimeout(this.rt); this.rt = setTimeout(() => this.relayout(), 120); });
    this.ro.observe(host);
    this.gestures();
  }

  async style(set) {
    const fontChanged = this.set?.font !== set.font;
    this.set = { ...set };
    this.flow = set.flow;
    if (fontChanged) this.sheet.textContent = await this.book.styles?.(set.font === 'book') ?? '';
    await this.relayout();
  }

  vars() {
    const { clip, bk, set } = this;
    const W = clip.clientWidth, H = clip.clientHeight;
    const paged = this.flow === 'page';
    clip.classList.toggle('paged', paged);
    bk.style.fontSize = `${set.size}px`;
    bk.style.lineHeight = set.line;
    bk.dataset.font = set.font;
    bk.style.textAlign = set.align === 'auto' ? '' : set.align;
    const max = Math.max(set.size * 36, 320);
    if (paged) {
      const two = W >= 900 && W > H;
      const m = Math.max(set.margin, two ? (W - max * 2 - set.margin * 2) / 2 : (W - max) / 2);
      const gap = two ? Math.max(48, set.margin * 2) : m * 2;
      const inner = W - m * 2;
      this.colW = Math.floor(two ? (inner - gap) / 2 : inner);
      this.gap = gap;
      this.per = two ? 2 : 1;
      this.step = (this.colW + gap) * this.per;
      bk.style.cssText += `;width:${this.colW * this.per + gap * (this.per - 1)}px;height:${H}px;column-width:${this.colW}px;column-gap:${gap}px;margin-left:${m}px`;
      bk.style.setProperty('--ph', `${H}px`);
    } else {
      for (const p of ['width', 'height', 'column-width', 'column-gap', 'margin-left', 'transform']) bk.style.removeProperty(p);
      bk.style.maxWidth = `${max}px`;
      bk.style.padding = `0 ${set.margin}px`;
      bk.style.setProperty('--ph', `${H}px`);
    }
    if (paged) { bk.style.maxWidth = 'none'; bk.style.padding = '0'; }
  }
  measure() {
    if (this.flow !== 'page') { this.pages = Math.max(1, Math.ceil(this.bk.offsetHeight / Math.max(1, this.clip.clientHeight))); return; }
    const cols = Math.max(1, Math.round((this.bk.scrollWidth + this.gap) / (this.colW + this.gap)));
    this.pages = Math.ceil(cols / this.per);
  }
  async relayout() {
    if (!this.set || !this.ready || !this.clip.clientWidth) return;
    const at = this.at ?? this.offset();
    this.vars();
    this.measure();
    this.jump(at, false);
  }

  /** Tampilkan bagian s. target: {c: huruf} | {id} | {end: true} */
  async show(s, target = {}) {
    const run = (this.run = Symbol('run'));
    s = Math.min(Math.max(0, s), this.book.sections.length - 1);
    const fresh = await this.book.element(s);
    await this.book.hydrate(fresh);
    if (run !== this.run) return;
    this.clearFlash();
    this.s = s;
    this.bk.style.transition = 'none';
    this.bk.replaceChildren(...fresh.childNodes);
    this.bk.lang = this.book.lang;
    this.ready = true;
    this.chapterButtons();
    this.vars();
    this.index();
    this.paintMarks();
    this.measure();
    this.clip.classList.remove('in');
    void this.clip.offsetWidth;
    this.clip.classList.add('in');
    if (target.end) { if (this.flow === 'page') this.go(this.pages - 1, false); else { this.clip.scrollTop = this.clip.scrollHeight; this.moved(); } } else if (target.id) {
      const a = this.bk.querySelector(`#${CSS.escape(`bk-${target.id}`)}`);
      this.jump(a ? this.offsetOf(a, 0) : 0, false, a);
    } else this.jump(target.c || 0, false);
  }
  chapterButtons() {
    const { sections } = this.book;
    this.prevBtn.textContent = this.s > 0 ? '↑ Bagian sebelumnya' : '';
    this.nextBtn.textContent = this.s < sections.length - 1 ? 'Lanjut ke bagian berikutnya ↓' : 'Selesai. Terima kasih sudah membaca.';
    this.prevBtn.onclick = (e) => { e.stopPropagation(); if (this.s > 0) this.show(this.s - 1, { end: true }); };
    this.nextBtn.onclick = (e) => { e.stopPropagation(); this.s < sections.length - 1 ? this.show(this.s + 1) : this.hooks.end?.(); };
  }

  // ── Posisi huruf ↔ posisi layar ──
  index() {
    this.nodes = [];
    let at = 0;
    const w = document.createTreeWalker(this.bk, NodeFilter.SHOW_TEXT);
    for (let n; (n = w.nextNode());) { this.nodes.push({ n, at }); at += n.data.length; }
    this.total = at;
  }
  nodeAt(c) {
    let lo = 0, hi = this.nodes.length - 1;
    while (lo < hi) { const m = (lo + hi + 1) >> 1; if (this.nodes[m].at <= c) lo = m; else hi = m - 1; }
    return lo;
  }
  offsetOf(node, off) {
    const r = document.createRange();
    r.setStart(this.bk, 0);
    r.setEnd(node, off);
    return r.toString().length;
  }
  range(a, b) {
    const r = document.createRange();
    const i = this.nodes[this.nodeAt(a)], j = this.nodes[this.nodeAt(Math.max(a, b - 1))];
    if (!i) return null;
    r.setStart(i.n, Math.min(a - i.at, i.n.data.length));
    r.setEnd(j.n, Math.min(b - j.at, j.n.data.length));
    return r;
  }
  /** Kotak huruf ke-c, atau huruf terlihat pertama sesudahnya. */
  rect(c) {
    const r = document.createRange();
    for (let i = this.nodeAt(c), tries = 0; i < this.nodes.length && tries < 60; i++, tries++) {
      const { n, at } = this.nodes[i];
      let o = Math.max(0, c - at);
      while (o < n.data.length && /\s/.test(n.data[o])) o++;
      if (o >= n.data.length) continue;
      r.setStart(n, o);
      r.setEnd(n, o + 1);
      const q = r.getClientRects()[0];
      if (q && q.height) return q;
    }
    return null;
  }
  pageOf(q) { return Math.min(this.pages - 1, Math.max(0, Math.floor((q.left - this.bk.getBoundingClientRect().left + 2) / this.step))); }
  /** Huruf pertama yang terlihat sekarang. */
  offset() {
    if (!this.total) return 0;
    const top = this.clip.getBoundingClientRect().top;
    const seen = (c) => { const q = this.rect(c); return !q || (this.flow === 'page' ? this.pageOf(q) >= this.page : q.bottom > top + 4); };
    let lo = 0, hi = this.total - 1;
    while (lo < hi) { const m = (lo + hi) >> 1; if (seen(m)) hi = m; else lo = m + 1; }
    return lo;
  }
  endOffset() {
    if (this.flow !== 'page' || this.page >= this.pages - 1) return this.total;
    const keep = this.page;
    this.page++;
    const c = this.offset();
    this.page = keep;
    return c;
  }
  jump(c, smooth, anchor) {
    const q = anchor?.getClientRects()[0] ?? this.rect(c);
    if (this.flow === 'page') this.go(q ? this.pageOf(q) : 0, smooth, c);
    else {
      this.clip.scrollTop = c === 0 && !anchor ? this.bk.offsetTop : this.clip.scrollTop + (q ? q.top - this.clip.getBoundingClientRect().top - 12 : 0);
      this.moved(c);
    }
  }
  visible(c) {
    const q = this.rect(c);
    if (!q) return true;
    if (this.flow === 'page') return this.pageOf(q) === this.page;
    const r = this.clip.getBoundingClientRect();
    return q.top >= r.top && q.bottom <= r.bottom - 60;
  }

  // ── Pindah halaman ──
  go(p, smooth = true, c) {
    this.page = Math.min(Math.max(0, p), this.pages - 1);
    const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
    this.bk.style.transition = smooth && !calm ? 'transform .24s cubic-bezier(.2,.7,.3,1)' : 'none';
    this.bk.style.transform = `translate3d(${-this.page * this.step}px,0,0)`;
    if (!smooth) void this.bk.offsetWidth;
    // Saat animasi, kotak huruf masih bergeser relatif ke .bk secara sama, jadi hitungan tetap benar.
    this.moved(c);
  }
  next() {
    if (this.flow !== 'page') {
      if (this.clip.scrollTop + this.clip.clientHeight >= this.clip.scrollHeight - 8) return this.nextBtn.onclick(new Event('x'));
      return this.clip.scrollBy({ top: this.clip.clientHeight * 0.88, behavior: 'smooth' });
    }
    if (this.page < this.pages - 1) this.go(this.page + 1);
    else if (this.s < this.book.sections.length - 1) return this.show(this.s + 1);
    else { this.go(this.page); this.hooks.end?.(); }
  }
  prev() {
    if (this.flow !== 'page') {
      if (this.clip.scrollTop <= 4 && this.s > 0) return this.show(this.s - 1, { end: true });
      return this.clip.scrollBy({ top: -this.clip.clientHeight * 0.88, behavior: 'smooth' });
    }
    if (this.page > 0) this.go(this.page - 1);
    else if (this.s > 0) return this.show(this.s - 1, { end: true });
    else this.go(0);
  }
  moved(c) {
    if (this.flow !== 'page') this.page = Math.min(this.pages - 1, Math.floor(Math.max(0, this.clip.scrollTop - this.bk.offsetTop) / Math.max(1, this.clip.clientHeight)));
    this.at = c ?? this.offset();
    this.hooks.move?.();
  }
  progress() {
    const len = this.book.sections.map((x) => x.len + 200);
    const sum = len.reduce((a, b) => a + b, 0);
    const before = len.slice(0, this.s).reduce((a, b) => a + b, 0);
    const last = this.s === this.book.sections.length - 1 && this.page >= this.pages - 1;
    return last ? 100 : (100 * (before + len[this.s] * (this.total ? this.at / this.total : this.page / this.pages))) / sum;
  }
  async toPercent(p) {
    const len = this.book.sections.map((x) => x.len + 200);
    let left = (p / 100) * len.reduce((a, b) => a + b, 0);
    let s = 0;
    while (s < len.length - 1 && left >= len[s]) left -= len[s++];
    const c = Math.floor((left / len[s]) * this.book.sections[s].len);
    if (s === this.s && this.ready) this.jump(c, false); else await this.show(s, { c });
  }

  // ── Sorotan ──
  wrap(a, b, cls, id) {
    const made = [];
    for (let i = this.nodeAt(a); i < this.nodes.length && this.nodes[i].at < b; i++) {
      let { n, at } = this.nodes[i];
      const from = Math.max(0, a - at), to = Math.min(n.data.length, b - at);
      if (from >= to || !n.data.slice(from, to).trim()) continue;
      if (to < n.data.length) n.splitText(to);
      if (from > 0) n = n.splitText(from);
      const m = document.createElement('mark');
      m.className = cls;
      if (id) m.dataset.m = id;
      n.replaceWith(m);
      m.append(n);
      made.push(m);
    }
    this.index();
    return made;
  }
  unwrap(sel) {
    this.bk.querySelectorAll(sel).forEach((m) => { const p = m.parentNode; m.replaceWith(...m.childNodes); p.normalize(); });
    this.index();
  }
  setMarks(list) { this.marks = list; if (this.ready) this.paintMarks(); }
  paintMarks() {
    this.unwrap('mark.hl');
    for (const m of this.marks) if (m.locator.s === this.s) this.wrap(m.locator.a, m.locator.b, `hl ${m.color}${m.note ? ' noted' : ''}`, m.uuid);
  }
  clearFlash() { if (this.bk.querySelector('mark.now')) this.unwrap('mark.now'); }
  flash(a, b) { this.clearFlash(); if (b > a) this.wrap(a, b, 'now'); }
  selection() {
    const sel = getSelection();
    if (!sel || sel.isCollapsed || !sel.rangeCount) return null;
    const r = sel.getRangeAt(0);
    if (!this.bk.contains(r.commonAncestorContainer)) return null;
    const a = this.offsetOf(r.startContainer, r.startOffset), b = this.offsetOf(r.endContainer, r.endOffset);
    const text = sel.toString().trim();
    return b > a && text ? { s: this.s, a, b, text } : null;
  }

  // ── Sentuhan ──
  gestures() {
    let t = null;
    const { clip, bk } = this;
    clip.addEventListener('touchstart', (e) => {
      t = e.touches.length === 1 && this.flow === 'page' ? { x: e.touches[0].clientX, y: e.touches[0].clientY, at: Date.now(), dx: 0 } : null;
    }, { passive: true });
    clip.addEventListener('touchmove', (e) => {
      if (!t) return;
      if (!getSelection().isCollapsed) { t = null; this.go(this.page); return; }
      const dx = e.touches[0].clientX - t.x, dy = e.touches[0].clientY - t.y;
      if (!t.on && Math.abs(dx) > 10 && Math.abs(dx) > Math.abs(dy)) t.on = true;
      if (!t.on) return;
      e.preventDefault();
      t.dx = dx;
      const edge = (dx > 0 && this.page === 0) || (dx < 0 && this.page === this.pages - 1);
      bk.style.transition = 'none';
      bk.style.transform = `translate3d(${-this.page * this.step + (edge ? dx * 0.35 : dx)}px,0,0)`;
    }, { passive: false });
    const end = () => {
      if (!t?.on) { t = null; return; }
      const fast = Math.abs(t.dx) > 24 && Date.now() - t.at < 280;
      const turn = fast || Math.abs(t.dx) > clip.clientWidth * 0.22;
      const dir = t.dx;
      t = null;
      this.swiped = Date.now();
      if (!turn) this.go(this.page); else if (dir < 0) this.next(); else this.prev();
    };
    clip.addEventListener('touchend', end);
    clip.addEventListener('touchcancel', end);
    clip.addEventListener('click', (e) => {
      if (Date.now() - (this.swiped || 0) < 350) return;
      const a = e.target.closest('a');
      if (a && bk.contains(a)) {
        if (a.dataset.s !== undefined) { e.preventDefault(); this.hooks.link?.(+a.dataset.s, a.dataset.id, a); return; }
        if (a.dataset.page) { e.preventDefault(); this.hooks.pdfPage?.(+a.dataset.page); return; }
        if (a.href) return;
      }
      const m = e.target.closest('mark.hl');
      if (m) { this.hooks.mark?.(m.dataset.m); return; }
      if (!getSelection().isCollapsed) return;
      const img = e.target.closest('img');
      const r = clip.getBoundingClientRect();
      const x = (e.clientX - r.left) / r.width;
      if (img && img.naturalWidth > 200 && x > 0.3 && x < 0.7) { this.hooks.image?.(img); return; }
      this.hooks.tap?.(x < 0.28 ? 'left' : x > 0.72 ? 'right' : 'mid');
    });
  }
  destroy() { this.ro.disconnect(); clearTimeout(this.st); clearTimeout(this.rt); this.book.destroy?.(); this.host.replaceChildren(); }
}
