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
  for (const n of ['durasi', 'teks', 'vektor', 'vokoder']) m[n] = await ort.InferenceSession.create(await bytes(`${n}.onnx`), { executionProviders: ['wasm'] });
  return m;
})());
async function speak({ ids, voice, steps }) {
  const m = await load();
  const s = (styles[voice] ??= new Float32Array((await bytes(`${voice}.bin`)).buffer));
  const ttl = F(s.slice(0, 12800), [1, 50, 256]), n = ids.length;
  const text_ids = new ort.Tensor('int64', BigInt64Array.from(ids, BigInt), [1, n]), text_mask = F(new Float32Array(n).fill(1), [1, 1, n]);
  const sec = (await m.durasi.run({ text_ids, style_dp: F(s.slice(12800), [1, 8, 16]), text_mask })).duration.data[0];
  const { text_emb } = await m.teks.run({ text_ids, style_ttl: ttl, text_mask });
  const len = Math.ceil((sec * 44100) / 3072);
  const noise = Float32Array.from({ length: 144 * len }, () => Math.sqrt(-2 * Math.log(1 - Math.random())) * Math.cos(2 * Math.PI * Math.random()));
  let x = F(noise, [1, 144, len]);
  const latent_mask = F(new Float32Array(len).fill(1), [1, 1, len]);
  for (let i = 0; i < steps; i++) x = (await m.vektor.run({ noisy_latent: x, text_emb, style_ttl: ttl, latent_mask, text_mask, current_step: F([i], [1]), total_step: F([steps], [1]) })).denoised_latent;
  const pcm = (await m.vokoder.run({ latent: x })).wav_tts.data.subarray(0, Math.floor(sec * 44100));
  const wav = new DataView(new ArrayBuffer(44 + pcm.length * 2));
  [0x46464952, 36 + pcm.length * 2, 0x45564157, 0x20746d66, 16, 0x10001, 44100, 88200, 0x100002, 0x61746164, pcm.length * 2].forEach((v, i) => wav.setUint32(i * 4, v, true));
  for (let i = 0; i < pcm.length; i++) wav.setInt16(44 + i * 2, Math.max(-1, Math.min(1, pcm[i])) * 32767, true);
  return wav.buffer;
}
onmessage = async ({ data }) => {
  try { const wav = await speak(data); postMessage({ wav }, [wav]); } catch (e) { model = null; postMessage({ error: String(e?.message || e) }); }
};
