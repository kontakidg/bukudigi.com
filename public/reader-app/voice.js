// Memilih suara narator: bahasa dikenali dari isi buku, lalu dicarikan suara yang benar-benar berbahasa itu.
import { S, native, plugin, keys } from 'bd/store';

const Tts = plugin('TextToSpeech');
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
  return (book.spoken = detect(t) || base(book.lang) || 'id');
}
export const wanted = async (book, text) => (S.settings.narrator === 'auto' ? detect(text) || bookLang(book) : S.settings.narrator);
export const langName = (l) => ({ id: 'Indonesia', en: 'English' }[l] || new Intl.DisplayNames(['id'], { type: 'language' }).of(l));

// Chrome baru mengisi daftar suaranya beberapa saat setelah halaman terbuka.
const loaded = () => new Promise((ok) => {
  const now = speechSynthesis.getVoices();
  if (now.length) return ok(now);
  const done = () => { clearTimeout(t); speechSynthesis.removeEventListener('voiceschanged', done); ok(speechSynthesis.getVoices()); };
  const t = setTimeout(done, 2500);
  speechSynthesis.addEventListener('voiceschanged', done);
});
const best = (list, lang) => {
  const score = (v) => (/natural|neural|enhanced|premium/i.test(v.name) ? 4 : 0) + (/google/i.test(v.name) ? 2 : 0) + (/^(id|in|en)[-_](id|us)$/i.test(v.lang) ? 1 : 0);
  return list.filter((v) => base(v.lang) === lang && (v.localService || navigator.onLine)).sort((a, b) => score(b) - score(a))[0] || null;
};

/** Suara untuk bahasa ini, atau null kalau perangkat tidak punya. */
export async function findVoice(lang) {
  if (keys) {
    const r = await keys.voice({ lang, online: navigator.onLine });
    return r.index >= 0 ? { index: r.index, tag: r.tag } : null;
  }
  if (native) {
    const { voices } = await Tts.getSupportedVoices();
    const v = best(voices, lang);
    return v && { index: voices.indexOf(v), tag: v.lang };
  }
  const v = best(await loaded(), lang);
  return v && { voice: v, tag: v.lang.replace('_', '-') };
}

export function installSteps() {
  const ua = navigator.userAgent;
  if (/iPhone|iPad/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)) return ['Buka Pengaturan iPhone, lalu Aksesibilitas.', 'Pilih Konten Terucap, lalu Suara.', 'Pilih bahasanya, unduh satu suara, lalu buka lagi aplikasi ini.'];
  if (/Android/.test(ua)) return ['Buka Setelan HP, lalu cari “text-to-speech”.', 'Pilih mesin “Speech Services by Google” (atau “Layanan Ucapan Google”).', 'Ketuk ikon roda gigi, pilih Instal data suara, lalu unduh bahasanya.'];
  return ['Paling mudah: buka aplikasi ini di Microsoft Edge atau Google Chrome saat ada internet.', 'Atau di Windows: Setelan, Waktu & bahasa, Ucapan, lalu Tambahkan suara.', 'Tutup dan buka lagi browsernya setelah suara terpasang.'];
}
