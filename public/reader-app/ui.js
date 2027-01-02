// Potongan antarmuka: pembuat elemen, ikon, lembar bawah, dan pesan singkat.
export function h(tag, props = {}, ...kids) {
  const e = document.createElement(tag);
  for (const [k, v] of Object.entries(props ?? {})) {
    if (v === null || v === undefined || v === false) continue;
    if (k.startsWith('on')) e.addEventListener(k.slice(2), v);
    else if (k === 'class') e.className = v;
    else if (k === 'style') e.style.cssText = v;
    else if (k in e && typeof v !== 'string') e[k] = v;
    else e.setAttribute(k, v === true ? '' : v);
  }
  e.append(...kids.flat(9).filter((c) => c !== null && c !== undefined && c !== false));
  return e;
}
const P = {
  plus: 'M12 5v14M5 12h14',   back: 'M15 5l-7 7 7 7', list: 'M4 6h16M4 12h16M4 18h10', search: 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM20 20l-4-4', mark: 'M7 4h10v16l-5-4-5 4z',
  play: 'M8 5l11 7-11 7z', pause: 'M8 5v14M16 5v14', stop: 'M6 6h12v12H6z', ear: 'M4 13v-1a8 8 0 0 1 16 0v1M4 13h3v6H5a1 1 0 0 1-1-1zM20 13h-3v6h2a1 1 0 0 0 1-1z',
  shelf: 'M5 4v16M9 4v16M13 5l5 15M3 20h18', note: 'M5 4h14v11l-5 5H5zM14 20v-5h5M8 9h8M8 13h4', chart: 'M5 20v-7M12 20V5M19 20v-10', gear: 'M4 7h10M18 7h2M4 17h2M10 17h10M16 9a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM8 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4z',
  close: 'M6 6l12 12M18 6L6 18', down: 'M12 4v11M7 11l5 5 5-5M5 20h14', check: 'M5 12l5 5 9-10', trash: 'M5 7h14M10 7V4h4v3M7 7l1 13h8l1-13', copy: 'M9 9h11v11H9zM5 15H4V4h11v1', share: 'M12 15V4M8 7l4-4 4 4M6 12H5v8h14v-8h-1', page: 'M6 3h9l4 4v14H6zM9 12h6M9 16h6', more: 'M5 12h.01M12 12h.01M19 12h.01', book: 'M12 6c-2-1.500-5-2-8-2v14c3 0 6 .5 8 2 2-1.500 5-2 8-2V4c-3 0-6 .5-8 2zM12 6v14', next: 'M9 5l7 7-7 7', out: 'M14 4h6v6M20 4l-9 9M18 14v6H4V6h6',
};
export function icon(name, size = 24) {
  const s = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
  s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('width', size); s.setAttribute('height', size); s.setAttribute('aria-hidden', 'true'); s.classList.add('ic');
  const p = document.createElementNS('http://www.w3.org/2000/svg', 'path');
  p.setAttribute('d', P[name]);
  s.append(p);
  return s;
}
export const ib = (name, label, onclick, props = {}) => h('button', { type: 'button', class: 'ib', 'aria-label': label, title: label, onclick, ...props }, icon(name));

let open = null;
/** Lembar yang muncul dari bawah; tombol Kembali HP menutupnya. */
export function sheet(title, body, { tall, onclose, clear } = {}) {
  closeSheet();
  const last = document.activeElement;
  const box = h('div', { class: `sheet${tall ? ' tall' : ''}`, role: 'dialog', 'aria-modal': 'true', 'aria-label': title, tabindex: '-1' },
    h('header', {}, h('h2', {}, title), ib('close', 'Tutup', () => closeSheet())), h('div', { class: 'sheet-body' }, body));
  const wrap = h('div', { class: `veil${clear ? ' clear' : ''}`, onclick: (e) => e.target === wrap && closeSheet() }, box);
  let y = null;
  const head = box.firstChild;
  head.addEventListener('touchstart', (e) => { y = e.touches[0].clientY; }, { passive: true });
  head.addEventListener('touchmove', (e) => { box.style.transform = `translateY(${Math.max(0, e.touches[0].clientY - y)}px)`; }, { passive: true });
  head.addEventListener('touchend', (e) => { const d = e.changedTouches[0].clientY - y; box.style.transform = ''; if (d > 90) closeSheet(); });
  document.body.append(wrap);
  box.focus({ preventScroll: true });
  open = { wrap, onclose, last };
  return box;
}
export function closeSheet() {
  if (!open) return false;
  const o = open;
  open = null;
  o.wrap.remove();
  o.onclose?.();
  o.last?.focus?.({ preventScroll: true });
  return true;
}
export const sheetOpen = () => !!open;
addEventListener('keydown', (e) => { if (e.key === 'Escape' && closeSheet()) e.stopImmediatePropagation(); }, true);

let tt;
export function toast(msg, action) {
  document.querySelector('.toast')?.remove();
  const t = h('div', { class: 'toast', role: 'status' }, h('span', {}, msg), action && h('button', { onclick: () => { t.remove(); action.run(); } }, action.label));
  document.body.append(t);
  clearTimeout(tt);
  tt = setTimeout(() => t.remove(), action ? 6000 : 3200);
}
export const confirmSheet = (title, text, yes, run) => sheet(title, [h('p', { class: 'lead' }, text), h('div', { class: 'row2' }, h('button', { class: 'btn soft', onclick: () => closeSheet() }, 'Batal'), h('button', { class: 'btn danger', onclick: () => { closeSheet(); run(); } }, yes))]);
export function seg(label, options, value, onchange) {
  const g = h('div', { class: 'seg', role: 'radiogroup', 'aria-label': label });
  const draw = (v) => g.replaceChildren(...options.map(([k, t, style]) => h('button', { type: 'button', role: 'radio', 'aria-checked': String(k === v), style, onclick: () => { draw(k); onchange(k); } }, t)));
  draw(value);
  return h('div', { class: 'field' }, h('span', {}, label), g);
}
export function toggle(label, value, onchange, hint) {
  return h('label', { class: 'field sw' }, h('span', {}, label, hint && h('small', {}, hint)), h('input', { type: 'checkbox', role: 'switch', checked: !!value, onchange: (e) => onchange(e.target.checked) }));
}
export function range(label, min, max, step, value, onchange, fmt = (v) => v) {
  const out = h('b', {}, fmt(value));
  const i = h('input', { type: 'range', min: String(min), max: String(max), step: String(step), 'aria-label': label });
  i.value = value;
  i.addEventListener('input', () => { out.textContent = fmt(+i.value); onchange(+i.value); });
  return h('div', { class: 'field' }, h('span', {}, label, out), i);
}
export const minutes = (sec) => { const m = Math.round(sec / 60); return m < 60 ? `${m} mnt` : `${Math.floor(m / 60)} jam${m % 60 ? ` ${m % 60} mnt` : ''}`; };
export const debounce = (fn, ms) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };
