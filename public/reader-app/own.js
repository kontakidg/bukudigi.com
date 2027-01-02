// Buku milik pembaca sendiri (EPUB/PDF dari HP). Semuanya hanya ada di perangkat ini: file, posisi, dan sorotannya
// tidak pernah dikirim ke server. Id-nya negatif supaya tidak bertabrakan dengan buku bukudigi.
import { S, files, save } from 'bd/store';
import { EpubBook } from 'bd/epub';
import { openPdf } from 'bd/pdf';

const MAX = 200 * 1048576;
const W = 320;

const shrink = async (source, w, h) => {
  const c = document.createElement('canvas');
  c.width = W;
  c.height = Math.min(Math.round((W * h) / w), W * 2);
  const g = c.getContext('2d');
  g.fillStyle = '#fff';
  g.fillRect(0, 0, c.width, c.height);
  await source(c, g);
  return c.toDataURL('image/jpeg', 0.8);
};
async function readEpub(buf) {
  const b = await EpubBook.open(buf);
  try {
    let cover = null;
    if (b.coverItem) {
      try {
        const img = await createImageBitmap(new Blob([await b.zip.bytes(b.coverItem.path)], { type: b.coverItem.type }));
        cover = await shrink((c, g) => g.drawImage(img, 0, 0, c.width, Math.round((c.width * img.height) / img.width)), img.width, img.height);
        img.close();
      } catch (e) { console.warn('sampul tidak terbaca', e); }
    }
    return { title: b.title, author: b.author, cover };
  } finally { b.destroy(); }
}
async function readPdf(buf) {
  let doc;
  try { doc = await openPdf(buf); } catch (e) { throw new Error(e?.name === 'PasswordException' ? 'PDF ini dikunci dengan kata sandi, jadi belum bisa dibuka.' : 'File PDF ini rusak atau tidak bisa dibaca.'); }
  try {
    const info = (await doc.getMetadata().catch(() => null))?.info || {};
    let cover = null;
    try {
      const page = await doc.getPage(1);
      const size = page.getViewport({ scale: 1 });
      cover = await shrink((canvas, canvasContext) => page.render({ canvas, canvasContext, viewport: page.getViewport({ scale: W / size.width }) }).promise, size.width, size.height);
    } catch (e) { console.warn('halaman pertama tidak tergambar', e); }
    // Judul di dalam PDF sering hanya nama berkas kerja, jadi nama file yang dipakai.
    return { title: '', author: String(info.Author || '').trim(), cover, pages: doc.numPages };
  } finally { doc.loadingTask?.destroy(); }
}

/** Tambahkan satu file ke rak. Melempar Error berisi pesan untuk pembaca kalau tidak bisa. */
export async function addOwn(file) {
  if (file.size > MAX) throw new Error('File terlalu besar. Batasnya 200 MB.');
  const buf = await file.arrayBuffer();
  const magic = String.fromCharCode(...new Uint8Array(buf, 0, Math.min(buf.byteLength, 1024)));
  const format = magic.includes('%PDF') ? 'pdf' : magic.startsWith('PK') ? 'epub' : null;
  if (!format) throw new Error('Hanya file EPUB dan PDF yang bisa ditambahkan.');
  const sum = [...new Uint8Array(await crypto.subtle.digest('SHA-256', buf))].map((x) => x.toString(16).padStart(2, '0')).join('');
  const same = S.own.find((b) => b.sum === sum);
  if (same) return { book: same, again: true };

  const meta = format === 'epub' ? await readEpub(buf) : await readPdf(buf);
  let id = -Date.now();
  while (S.own.some((b) => b.id === id)) id--;
  const name = file.name.replace(/\.(epub|pdf)$/i, '').replace(/_+/g, ' ').trim();
  const book = { id, own: true, sum, title: (meta.title || name || 'Tanpa judul').slice(0, 300), author: (meta.author || '').slice(0, 200), category: null, cover: meta.cover, pages: meta.pages || null, formats: [format], preparing: false, can_fetch: false, added: Date.now() };
  const key = `${id}:${format}`;
  try { await files.put(key, buf); } catch (e) { console.warn(e); throw new Error('Memori HP penuh, buku belum tersimpan.'); }
  S.offline[key] = buf.byteLength;
  S.own.unshift(book);
  await save('own', 'offline');
  navigator.storage?.persist?.();
  return { book };
}
export async function editOwn(b, title, author) {
  Object.assign(b, { title: title.trim().slice(0, 300) || b.title, author: author.trim().slice(0, 200) });
  await save('own');
}
export async function removeOwn(b) {
  S.own = S.own.filter((x) => x.id !== b.id);
  delete S.states[b.id];
  for (const [k, m] of Object.entries(S.marks)) if (m.book_id === b.id) delete S.marks[k];
  for (const k of await files.keys()) if (String(k).split(':')[0] === String(b.id)) { await files.del(k); delete S.offline[k]; }
  await save('own', 'offline', 'states', 'marks');
}
