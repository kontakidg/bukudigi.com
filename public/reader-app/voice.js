// Apa yang dibacakan: mengenali bahasa buku, lalu mengubah angka dan singkatan menjadi kata.
import { S } from 'bd/store';

const WORDS = {
  id: /\b(yang|dan|di|ini|itu|dengan|untuk|tidak|dari|adalah|pada|akan|kamu|anda|saya|dia|mereka|bisa|sudah|karena|dalam|ke)\b/gi,
  en: /\b(the|and|of|is|that|with|for|not|from|was|you|this|are|he|she|they|have|it|to|in|as)\b/gi,
};
// Android lama menulis bahasa Indonesia sebagai "in" dan memakai garis bawah: in_ID.
export const base = (tag) => String(tag || '').replace('_', '-').toLowerCase().split('-')[0].replace(/^(in|ind)$/, 'id').replace(/^eng$/, 'en');

/** Bahasa teks ini, atau null kalau teksnya terlalu sedikit atau campur. */
export function detect(text) {
  const t = text.slice(0, 20000);
  const id = t.match(WORDS.id)?.length || 0, en = t.match(WORDS.en)?.length || 0;
  if (id + en >= 8 && Math.max(id, en) >= 2 * Math.min(id, en)) return id > en ? 'id' : 'en';
  return null;
}
/** Bahasa keseluruhan buku dari beberapa bagian pertamanya; label di berkas dipakai hanya kalau isinya tidak cukup jelas. */
async function bookLang(book) {
  if (book.spoken) return book.spoken;
  let t = '';
  for (let i = 0; i < Math.min(book.sections.length, 40) && t.length < 12000; i++) t += ` ${await book.text(i).catch(() => '')}`;
  return (book.spoken = detect(t) || (base(book.lang) === 'en' ? 'en' : 'id'));
}
export const wanted = async (book, text) => (S.settings.narrator === 'auto' ? detect(text) || bookLang(book) : S.settings.narrator);
export const langName = (l) => ({ id: 'Indonesia', en: 'English' }[l]);

// ── Angka menjadi kata: mesin suara sering salah membaca angka ──
const ID = ['nol', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];
const EN = ['zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];
const TENS = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];
const rest = (n, f) => (n ? ` ${f(n)}` : '');
function idNum(n) {
  if (n < 12) return ID[n];
  if (n < 20) return `${ID[n - 10]} belas`;
  if (n < 100) return `${ID[Math.floor(n / 10)]} puluh${rest(n % 10, idNum)}`;
  if (n < 200) return `seratus${rest(n - 100, idNum)}`;
  if (n < 1000) return `${ID[Math.floor(n / 100)]} ratus${rest(n % 100, idNum)}`;
  if (n < 2000) return `seribu${rest(n - 1000, idNum)}`;
  for (const [v, t] of [[1e12, 'triliun'], [1e9, 'miliar'], [1e6, 'juta'], [1e3, 'ribu']]) if (n >= v) return `${idNum(Math.floor(n / v))} ${t}${rest(n % v, idNum)}`;
}
function enNum(n) {
  if (n < 20) return EN[n];
  if (n < 100) return TENS[Math.floor(n / 10)] + rest(n % 10, enNum);
  if (n < 1000) return `${EN[Math.floor(n / 100)]} hundred${rest(n % 100, enNum)}`;
  for (const [v, t] of [[1e12, 'trillion'], [1e9, 'billion'], [1e6, 'million'], [1e3, 'thousand']]) if (n >= v) return `${enNum(Math.floor(n / v))} ${t}${rest(n % v, enNum)}`;
}
const enYear = (n) => (n % 1000 < 10 ? enNum(n) : `${enNum(Math.floor(n / 100))} ${n % 100 ? (n % 100 < 10 ? `oh ${EN[n % 100]}` : enNum(n % 100)) : 'hundred'}`);
const ORD = { one: 'first', two: 'second', three: 'third', five: 'fifth', eight: 'eighth', nine: 'ninth', twelve: 'twelfth' };
const enOrd = (n) => enNum(n).replace(/\w+$/, (w) => ORD[w] || (w.endsWith('y') ? `${w.slice(0, -1)}ieth` : `${w}th`));

/** Satu bilangan seperti tertulis ("1.250", "12,5", "0812…") menjadi kata. */
function number(raw, lang) {
  const say = lang === 'id' ? idNum : enNum, digits = (t) => [...t].map((d) => say(+d)).join(' ');
  const [group, point] = lang === 'id' ? ['.', ','] : [',', '.'];
  let whole = raw, frac = '';
  if (new RegExp(`^\\d{1,3}(\\${group}\\d{3})+(\\${point}\\d+)?$`).test(raw)) [whole, frac = ''] = raw.replaceAll(group, '').split(point);
  else if (/^\d+[.,]\d+$/.test(raw)) [whole, frac] = raw.split(/[.,]/);
  else if (/[.,]/.test(raw)) return raw.split(/[.,]/).map((p) => number(p, lang)).join(lang === 'id' ? ' titik ' : ' point '); // 1.2.3
  if (whole.length > 15 || (whole.length > 1 && whole[0] === '0')) return digits(whole) + (frac ? ` ${digits(frac)}` : '');
  const w = lang === 'en' && !frac && raw.length === 4 && ((+raw >= 1100 && +raw < 2000) || (+raw > 2009 && +raw < 2100)) ? enYear(+raw) : say(+whole);
  return w + (frac ? ` ${lang === 'id' ? 'koma' : 'point'} ${digits(frac)}` : '');
}
const NUM = '\\d+(?:[.,]\\d+)*', SCALE = { id: 'ribu|juta|miliar|milyar|triliun', en: 'thousand|million|billion|trillion' };
const COIN = { id: { Rp: 'rupiah', IDR: 'rupiah', $: 'dolar', US$: 'dolar', '€': 'euro' }, en: { Rp: 'rupiah', IDR: 'rupiah', $: 'dollars', US$: 'dollars', '€': 'euros', '£': 'pounds' } };
const SHORT = {
  id: [[/\bdll\b\.?/gi, 'dan lain-lain'], [/\bdsb\b\.?/gi, 'dan sebagainya'], [/\bdst\b\.?/gi, 'dan seterusnya'], [/\bhlm\b\.?/gi, 'halaman'], [/\bs\/d\b/gi, 'sampai dengan'], [/\bPT\b\.?/g, 'pe te'], [/&/g, ' dan ']],
  en: [[/\be\.g\.,?/gi, 'for example,'], [/\bi\.e\.,?/gi, 'that is,'], [/\betc\b\.?/gi, 'et cetera'], [/\bMr\./g, 'Mister'], [/\bMrs\./g, 'Missus'], [/\bDr\./g, 'Doctor'], [/&/g, ' and ']],
};
/** Teks siap ucap. Kosong kalau tidak ada yang bisa diucapkan, misalnya hiasan "* * *". */
export function spoken(text, lang) {
  const id = lang === 'id', num = (n) => number(n, lang);
  let t = text.normalize('NFC').replace(/\u00ad/g, '').replace(/https?:\/\/(\S+)/g, '$1');
  for (const [a, b] of SHORT[lang]) t = t.replace(a, b);
  t = t.replace(new RegExp(`(US\\$|\\$|€|£|\\bRp\\.?|\\bIDR)\\s?(${NUM})(?:\\s(${SCALE[lang]})\\b)?(,-)?`, 'g'), (m, c, n, s) => `${num(n)}${s ? ` ${s}` : ''} ${COIN[lang][c.replace('.', '')] || ''}`);
  if (id) {
    t = t.replace(/\b(pukul|jam)\s(\d{1,2})[.:](\d{2})\b/gi, (m, p, a, b) => `${p} ${idNum(+a)}${+b ? ` lewat ${idNum(+b)}` : ''}`);
    t = t.replace(/\bke-(\d{1,4})\b/gi, (m, n) => `ke${idNum(+n)}`).replace(/\b(\d{2,4})-an\b/g, (m, n) => `${idNum(+n)}an`);
  } else t = t.replace(/\b(\d{1,4})(st|nd|rd|th)\b/g, (m, n) => enOrd(+n)).replace(/\b(\d{1,2}):(\d{2})\b/g, (m, a, b) => `${enNum(+a)} ${+b ? (+b < 10 ? `oh ${EN[+b]}` : enNum(+b)) : "o'clock"}`);
  t = t.replace(new RegExp(`(${NUM})\\s?[-–]\\s?(?=\\d)`, 'g'), id ? '$1 sampai ' : '$1 to ');
  t = t.replace(/(\d)\s?%/g, id ? '$1 persen' : '$1 percent').replace(new RegExp(NUM, 'g'), (n) => ` ${num(n)} `);
  t = t.replace(/[“”«»]/g, '"').replace(/[‘’´`]/g, "'").replace(/[–—]/g, ', ').replace(/[_|/#*•●▪→←<>[\]{}~^=©®™\\]/g, ' ').replace(/\p{Extended_Pictographic}/gu, '');
  t = t.replace(/\s+/g, ' ').replace(/ ([,.!?;:])/g, '$1').trim();
  return /\p{L}/u.test(t) ? t : '';
}
