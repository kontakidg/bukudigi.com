package com.bukudigi.reader;

import android.content.Intent;
import android.graphics.Color;
import android.speech.tts.TextToSpeech;
import android.speech.tts.Voice;
import android.view.View;
import com.getcapacitor.JSObject;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;
import java.util.ArrayList;
import java.util.List;
import java.util.Locale;
import java.util.Set;

/** Tombol volume untuk pindah halaman; hanya aktif selama layar baca terbuka. */
@CapacitorPlugin(name = "ReaderKeys")
public class ReaderKeysPlugin extends Plugin {

    static volatile boolean capture = false;

    @PluginMethod
    public void capture(PluginCall call) {
        capture = Boolean.TRUE.equals(call.getBoolean("on", false));
        call.resolve();
    }

    /** Warna di balik bilah status dan navigasi, supaya menyatu dengan halaman buku. */
    @PluginMethod
    public void paint(PluginCall call) {
        final int color;
        try {
            color = Color.parseColor(call.getString("color", "#15141d"));
        } catch (IllegalArgumentException e) {
            call.reject("Warna tidak dikenal");
            return;
        }
        getActivity().runOnUiThread(() -> {
            getActivity().getWindow().getDecorView().setBackgroundColor(color);
            getBridge().getWebView().setBackgroundColor(color);
            ((View) getBridge().getWebView().getParent()).setBackgroundColor(color);
            call.resolve();
        });
    }

    private TextToSpeech tts;

    /** Suara terbaik untuk satu bahasa. index mengikuti urutan nama suara, sama seperti plugin TextToSpeech. */
    @PluginMethod
    public void voice(PluginCall call) {
        if (tts != null) {
            pick(call);
            return;
        }
        final TextToSpeech[] made = new TextToSpeech[1];
        made[0] = new TextToSpeech(getContext(), (status) ->
            getActivity().runOnUiThread(() -> {
                if (status != TextToSpeech.SUCCESS) {
                    call.reject("Mesin suara tidak tersedia");
                    return;
                }
                tts = made[0];
                pick(call);
            })
        );
    }

    private void pick(PluginCall call) {
        String want = new Locale(call.getString("lang", "id")).getISO3Language();
        boolean online = Boolean.TRUE.equals(call.getBoolean("online", true));
        Set<Voice> all = tts.getVoices();
        List<Voice> voices = new ArrayList<>();
        if (all != null) voices.addAll(all);
        voices.sort((a, b) -> a.getName().compareTo(b.getName()));
        int best = -1;
        int top = -1;
        for (int i = 0; i < voices.size(); i++) {
            Voice v = voices.get(i);
            boolean network = v.isNetworkConnectionRequired();
            boolean missing = v.getFeatures() != null && v.getFeatures().contains(TextToSpeech.Engine.KEY_FEATURE_NOT_INSTALLED);
            if (missing || (network && !online) || !want.equals(iso3(v.getLocale()))) continue;
            int score = v.getQuality() + (network ? 0 : 1000) + ("US".equals(v.getLocale().getCountry()) ? 50 : 0);
            if (score > top) {
                top = score;
                best = i;
            }
        }
        JSObject out = new JSObject();
        out.put("index", best);
        out.put("tag", best < 0 ? "" : voices.get(best).getLocale().toLanguageTag());
        call.resolve(out);
    }

    private static String iso3(Locale locale) {
        try {
            return locale.getISO3Language();
        } catch (java.util.MissingResourceException e) {
            return "";
        }
    }

    @PluginMethod
    public void voiceSettings(PluginCall call) {
        try {
            getActivity().startActivity(new Intent("com.android.settings.TTS_SETTINGS"));
            call.resolve();
        } catch (android.content.ActivityNotFoundException e) {
            call.reject("Pengaturan suara tidak ditemukan");
        }
    }

    @Override
    protected void handleOnDestroy() {
        if (tts != null) tts.shutdown();
        tts = null;
    }

    void volume(boolean down) {
        JSObject data = new JSObject();
        data.put("down", down);
        notifyListeners("volume", data);
    }
}
