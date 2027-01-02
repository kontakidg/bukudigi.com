// Mesin suara narator di browser. Jalan di pekerja terpisah supaya halaman buku tetap lancar.
import * as ort from './ort.js';

const at = (f) => new URL(f, import.meta.url).href;
const bytes = async (f) => {
  const r = (await caches.match(at(f))) || (await fetch(at(f)));
  if (!r.ok) throw new Error(`${f}: ${r.status}`);
  return new Uint8Array(await r.arrayBuffer());
};
ort.env.wasm.initTimeout = 12000;
ort.env.wasm.numThreads = self.crossOriginIsolated && self.name !== 'satu' ? Math.min(4, Math.max(1, (navigator.hardwareConcurrency || 2) - 1)) : 1;
const F = (data, dims) => new ort.Tensor('float32', data, dims);
const styles = {};
let model;
const load = () => (model ??= (async () => {
  ort.env.wasm.wasmBinary = (await bytes('ort.wasm')).buffer;
  ort.env.wasm.wasmPaths = { mjs: at('ort-benang.js') };
  const m = {};
  for (const n of ['durasi', 'teks', 'vektor', 'vokoder2']) m[n] = await ort.InferenceSession.create(await bytes(`${n}.onnx`), { executionProviders: ['wasm'] });
  return m;
})());
/** Acakan tetap: karakter suara sama di setiap kalimat. */
function dice(seed = 7) {
  return () => { seed = (seed + 0x6d2b79f5) | 0; let t = Math.imul(seed ^ (seed >>> 15), 1 | seed); t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t; return ((t ^ (t >>> 14)) >>> 0) / 4294967296; };
}
/** Buang hening di kedua ujung, samakan volumenya, dan haluskan tepinya. */
function tidy(pcm, tail) {
  const F = 441, n = Math.floor(pcm.length / F), loud = new Float32Array(n);
  let top = 0;
  for (let i = 0; i < n; i++) { let e = 0; for (let j = i * F; j < (i + 1) * F; j++) e += pcm[j] * pcm[j]; loud[i] = Math.sqrt(e / F); top = Math.max(top, loud[i]); }
  let a = 0, b = n - 1, sum = 0, count = 0;
  while (a < b && loud[a] < top * 0.008) a++;
  while (b > a && loud[b] < top * 0.008) b--;
  for (let i = a; i <= b; i++) if (loud[i] > top * 0.1) { sum += loud[i] * loud[i]; count++; }
  const from = Math.max(0, a * F - 1764), to = Math.min(pcm.length, (b + 1) * F + 882), out = new Float32Array(to - from + Math.round(tail * 44100));
  let peak = 0;
  for (let i = from; i < to; i++) peak = Math.max(peak, Math.abs(pcm[i]));
  const gain = Math.min(0.09 / Math.sqrt(sum / (count || 1) || 1), 0.95 / (peak || 1), 3), len = to - from;
  for (let i = 0; i < len; i++) out[i] = pcm[from + i] * gain * Math.min(1, i / 441, (len - i) / 441);
  return out;
}
async function speak({ ids, voice, steps, tail }) {
  const m = await load();
  const s = (styles[voice] ??= new Float32Array((await bytes(`${voice}.bin`)).buffer));
  const ttl = F(s.slice(0, 12800), [1, 50, 256]), n = ids.length;
  const text_ids = new ort.Tensor('int64', BigInt64Array.from(ids, BigInt), [1, n]), text_mask = F(new Float32Array(n).fill(1), [1, 1, n]);
  const sec = (await m.durasi.run({ text_ids, style_dp: F(s.slice(12800), [1, 8, 16]), text_mask })).duration.data[0];
  const { text_emb } = await m.teks.run({ text_ids, style_ttl: ttl, text_mask });
  const len = Math.ceil((sec * 44100) / 3072);
  const rnd = dice();
  const noise = Float32Array.from({ length: 144 * len }, () => Math.sqrt(-2 * Math.log(1 - rnd())) * Math.cos(2 * Math.PI * rnd()));
  let x = F(noise, [1, 144, len]);
  const latent_mask = F(new Float32Array(len).fill(1), [1, 1, len]);
  for (let i = 0; i < steps; i++) x = (await m.vektor.run({ noisy_latent: x, text_emb, style_ttl: ttl, latent_mask, text_mask, current_step: F([i], [1]), total_step: F([steps], [1]) })).denoised_latent;
  const pcm = tidy((await m.vokoder2.run({ latent: x })).wav_tts.data.subarray(0, Math.floor(sec * 44100)), tail);
  const wav = new DataView(new ArrayBuffer(44 + pcm.length * 2));
  [0x46464952, 36 + pcm.length * 2, 0x45564157, 0x20746d66, 16, 0x10001, 44100, 88200, 0x100002, 0x61746164, pcm.length * 2].forEach((v, i) => wav.setUint32(i * 4, v, true));
  for (let i = 0; i < pcm.length; i++) wav.setInt16(44 + i * 2, Math.max(-1, Math.min(1, pcm[i])) * 32767, true);
  return wav.buffer;
}
onmessage = async ({ data }) => {
  try { const wav = await speak(data); postMessage({ wav }, [wav]); } catch (e) { model = null; postMessage({ error: String(e?.message || e) }); }
};
