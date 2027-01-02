package com.bukudigi.reader;

import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.content.IntentFilter;
import android.media.AudioAttributes;
import android.media.AudioFocusRequest;
import android.media.AudioManager;
import android.media.MediaDataSource;
import android.media.MediaPlayer;
import android.os.Handler;
import android.os.Looper;
import com.getcapacitor.JSArray;
import com.getcapacitor.JSObject;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;
import java.io.IOException;
import java.util.LinkedHashMap;
import java.util.Map;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

/** Suara narator yang dibawa aplikasi sendiri. Urutannya sama dengan public/reader-app/suara/pekerja.js. */
@CapacitorPlugin(name = "Narator")
public class NaratorPlugin extends Plugin {

    private final ExecutorService worker = Executors.newSingleThreadExecutor();
    private NaratorMesin mesin; // dibuat saat narator pertama dipakai: kalau pustakanya bermasalah, membaca tetap bisa

    // ── Memutar: lewat pemutar Android, sebab WebView membisukan suaranya saat layar mati ──
    private final Handler main = new Handler(Looper.getMainLooper());
    private final Map<Integer, byte[]> clips = new LinkedHashMap<>();
    private int lastClip = 0;
    private MediaPlayer player;
    private PluginCall playing;
    private boolean active = false;
    private AudioFocusRequest focus;
    private final BroadcastReceiver unplugged = new BroadcastReceiver() {
        @Override
        public void onReceive(Context context, Intent intent) {
            notifyListeners("berhenti", new JSObject()); // earphone dicabut
        }
    };

    private int keep(byte[] wav) {
        synchronized (clips) {
            clips.put(++lastClip, wav);
            if (clips.size() > 32) clips.remove(clips.keySet().iterator().next());
            return lastClip;
        }
    }

    private void begin(String title) {
        if (active) return;
        active = true;
        AudioManager audio = getContext().getSystemService(AudioManager.class);
        focus = new AudioFocusRequest.Builder(AudioManager.AUDIOFOCUS_GAIN)
            .setAudioAttributes(voice())
            .setWillPauseWhenDucked(true)
            .setOnAudioFocusChangeListener((change) -> {
                if (change == AudioManager.AUDIOFOCUS_LOSS) notifyListeners("berhenti", new JSObject());
                else if (player == null) return;
                else if (change == AudioManager.AUDIOFOCUS_GAIN) player.start();
                else player.pause(); // telepon masuk: lanjut lagi sesudahnya
            }, main)
            .build();
        audio.requestAudioFocus(focus);
        getContext().registerReceiver(unplugged, new IntentFilter(AudioManager.ACTION_AUDIO_BECOMING_NOISY));
        try {
            getContext().startForegroundService(new Intent(getContext(), NaratorService.class).putExtra("title", title));
        } catch (IllegalStateException e) {
            /* Android menolak: suara tetap jalan selama aplikasi terbuka */
        }
    }

    private static AudioAttributes voice() {
        return new AudioAttributes.Builder().setUsage(AudioAttributes.USAGE_MEDIA).setContentType(AudioAttributes.CONTENT_TYPE_SPEECH).build();
    }

    private void release() {
        if (player != null) player.release();
        player = null;
        if (playing != null) playing.resolve();
        playing = null;
    }

    private void end() {
        release();
        if (!active) return;
        active = false;
        getContext().getSystemService(AudioManager.class).abandonAudioFocusRequest(focus);
        getContext().unregisterReceiver(unplugged);
        getContext().stopService(new Intent(getContext(), NaratorService.class));
    }

    /** Selesai (resolve) saat potongan ini habis dibacakan atau dihentikan. */
    @PluginMethod
    public void play(PluginCall call) {
        final byte[] wav;
        synchronized (clips) {
            wav = clips.get(call.getInt("clip", 0));
        }
        if (wav == null) {
            call.reject("Suara sudah dibuang");
            return;
        }
        main.post(() -> {
            release();
            begin(call.getString("title", ""));
            MediaPlayer p = new MediaPlayer();
            player = p;
            playing = call;
            try {
                p.setAudioAttributes(voice());
                p.setDataSource(new MediaDataSource() {
                    @Override
                    public int readAt(long at, byte[] buffer, int offset, int size) {
                        if (at >= wav.length) return -1;
                        int n = (int) Math.min(size, wav.length - at);
                        System.arraycopy(wav, (int) at, buffer, offset, n);
                        return n;
                    }

                    @Override
                    public long getSize() {
                        return wav.length;
                    }

                    @Override
                    public void close() {}
                });
                p.setOnCompletionListener((x) -> release());
                p.setOnErrorListener((x, what, extra) -> {
                    playing = null;
                    release();
                    call.reject("Pemutar suara: " + what);
                    return true;
                });
                p.prepare();
                p.setPlaybackParams(p.getPlaybackParams().setSpeed(call.getFloat("rate", 1f)));
                p.start();
            } catch (IOException | IllegalStateException e) {
                playing = null;
                release();
                call.reject("Pemutar suara: " + e.getMessage());
            }
        });
    }

    @PluginMethod
    public void rate(PluginCall call) {
        main.post(() -> {
            if (player != null && player.isPlaying()) player.setPlaybackParams(player.getPlaybackParams().setSpeed(call.getFloat("rate", 1f)));
            call.resolve();
        });
    }

    @PluginMethod
    public void stop(PluginCall call) {
        main.post(() -> {
            end();
            call.resolve();
        });
    }

    @PluginMethod
    public void speak(PluginCall call) {
        worker.execute(() -> {
            try {
                JSArray ids = call.getArray("ids");
                long[] text = new long[ids.length()];
                for (int i = 0; i < text.length; i++) text[i] = ids.getLong(i);
                JSObject out = new JSObject();
                if (mesin == null) mesin = NaratorMesin.open(getContext());
                byte[] wav = mesin.make(text, "pria".equals(call.getString("voice")) ? "pria" : "wanita", call.getInt("steps", 5), call.getFloat("tail", 0.2f));
                out.put("clip", keep(wav));
                out.put("sec", (wav.length - 44) / 88200.0);
                call.resolve(out);
            } catch (Exception | OutOfMemoryError | UnsatisfiedLinkError e) {
                call.reject("Narator: " + e.getMessage());
            }
        });
    }

    @Override
    protected void handleOnDestroy() {
        end();
        worker.execute(() -> {
            if (mesin != null) mesin.close();
            mesin = null;
        });
        worker.shutdown();
    }
}
