package com.bukudigi.reader;

import ai.onnxruntime.OnnxTensor;
import ai.onnxruntime.OrtEnvironment;
import ai.onnxruntime.OrtSession;
import android.content.Context;
import android.content.SharedPreferences;
import android.content.res.AssetFileDescriptor;
import java.io.FileInputStream;
import java.io.IOException;
import java.nio.ByteBuffer;
import java.nio.ByteOrder;
import java.nio.FloatBuffer;
import java.nio.LongBuffer;
import java.nio.channels.FileChannel;
import java.util.Arrays;
import java.util.HashMap;
import java.util.Map;
import java.util.Random;

/** Mengubah huruf menjadi suara. Urutannya sama dengan public/reader-app/suara/pekerja.js. */
final class NaratorMesin {

    private static final int RATE = 44100;
    private static final int CHUNK = 3072;
    private static final int DIM = 144;
    private final Context context;
    private final Map<String, OrtSession> model = new HashMap<>();
    private final Map<String, FloatBuffer> styles = new HashMap<>();
    private final Random random = new Random();
    private OrtEnvironment env;

    private NaratorMesin(Context context) {
        this.context = context;
    }

    /** Pustaka yang tidak cocok bisa menutup paksa aplikasi. Setelah dua kali begitu, jangan dicoba lagi di versi aplikasi ini. */
    static NaratorMesin open(Context context) throws Exception {
        SharedPreferences note = context.getSharedPreferences("narator", Context.MODE_PRIVATE);
        String key = "gagal-" + context.getPackageManager().getPackageInfo(context.getPackageName(), 0).lastUpdateTime;
        int failed = note.getInt(key, 0);
        if (failed >= 2) throw new IllegalStateException("tidak didukung perangkat ini");
        note.edit().putInt(key, failed + 1).commit();
        NaratorMesin m = new NaratorMesin(context);
        for (String p : new String[] { "durasi", "teks", "vektor", "vokoder" }) m.part(p);
        note.edit().remove(key).commit();
        return m;
    }

    void close() {
        for (OrtSession s : model.values()) try { s.close(); } catch (Exception ignored) { /* aplikasi sedang ditutup */ }
        model.clear();
    }

    private ByteBuffer asset(String name) throws IOException {
        try (AssetFileDescriptor fd = context.getAssets().openFd("public/reader-app/suara/" + name); FileInputStream in = new FileInputStream(fd.getFileDescriptor())) {
            return in.getChannel().map(FileChannel.MapMode.READ_ONLY, fd.getStartOffset(), fd.getLength()).order(ByteOrder.LITTLE_ENDIAN);
        }
    }

    private OrtSession part(String name) throws Exception {
        OrtSession s = model.get(name);
        if (s == null) {
            if (env == null) env = OrtEnvironment.getEnvironment();
            try (OrtSession.SessionOptions o = new OrtSession.SessionOptions()) {
                o.setIntraOpNumThreads(Math.max(1, Math.min(4, Runtime.getRuntime().availableProcessors() / 2)));
                s = env.createSession(asset(name + ".onnx"), o);
            }
            model.put(name, s);
        }
        return s;
    }

    private OnnxTensor floats(float[] data, long... shape) throws Exception {
        return OnnxTensor.createTensor(env, FloatBuffer.wrap(data), shape);
    }

    private static float[] filled(int n) {
        float[] a = new float[n];
        Arrays.fill(a, 1f);
        return a;
    }

    private static float[] read(OrtSession.Result r) throws Exception {
        FloatBuffer b = ((OnnxTensor) r.get(0)).getFloatBuffer();
        float[] a = new float[b.remaining()];
        b.get(a);
        return a;
    }

    byte[] make(long[] ids, String voice, int steps) throws Exception {
        if (!styles.containsKey(voice)) styles.put(voice, asset(voice + ".bin").asFloatBuffer());
        FloatBuffer style = styles.get(voice).duplicate();
        float[] ttl = new float[12800];
        float[] dp = new float[128];
        style.get(ttl).get(dp);
        int n = ids.length;
        float sec;
        float[] wave;
        try (
            OnnxTensor text = OnnxTensor.createTensor(env, LongBuffer.wrap(ids), new long[] { 1, n });
            OnnxTensor mask = floats(filled(n), 1, 1, n);
            OnnxTensor styleText = floats(ttl, 1, 50, 256);
            OnnxTensor styleTime = floats(dp, 1, 8, 16)
        ) {
            try (OrtSession.Result r = part("durasi").run(Map.of("text_ids", text, "style_dp", styleTime, "text_mask", mask))) {
                sec = read(r)[0];
            }
            int len = (int) Math.ceil((sec * RATE) / CHUNK);
            float[] x = new float[DIM * len];
            for (int i = 0; i < x.length; i++) x[i] = (float) random.nextGaussian();
            try (
                OrtSession.Result emb = part("teks").run(Map.of("text_ids", text, "style_ttl", styleText, "text_mask", mask));
                OnnxTensor latentMask = floats(filled(len), 1, 1, len);
                OnnxTensor total = floats(new float[] { steps }, 1)
            ) {
                for (int i = 0; i < steps; i++) {
                    Map<String, OnnxTensor> in = new HashMap<>();
                    in.put("text_emb", (OnnxTensor) emb.get(0));
                    in.put("style_ttl", styleText);
                    in.put("latent_mask", latentMask);
                    in.put("text_mask", mask);
                    in.put("total_step", total);
                    try (OnnxTensor noisy = floats(x, 1, DIM, len); OnnxTensor step = floats(new float[] { i }, 1)) {
                        in.put("noisy_latent", noisy);
                        in.put("current_step", step);
                        try (OrtSession.Result r = part("vektor").run(in)) {
                            x = read(r);
                        }
                    }
                }
            }
            try (OnnxTensor latent = floats(x, 1, DIM, len); OrtSession.Result r = part("vokoder").run(Map.of("latent", latent))) {
                wave = read(r);
            }
        }
        int size = Math.min(wave.length, (int) (sec * RATE));
        ByteBuffer wav = ByteBuffer.allocate(44 + size * 2).order(ByteOrder.LITTLE_ENDIAN);
        for (int v : new int[] { 0x46464952, 36 + size * 2, 0x45564157, 0x20746d66, 16, 0x10001, RATE, RATE * 2, 0x100002, 0x61746164, size * 2 }) wav.putInt(v);
        for (int i = 0; i < size; i++) wav.putShort((short) (Math.max(-1f, Math.min(1f, wave[i])) * 32767));
        return wav.array();
    }

}
