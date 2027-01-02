package com.bukudigi.reader;

import android.graphics.Color;
import android.view.View;
import com.getcapacitor.JSObject;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;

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

    void volume(boolean down) {
        JSObject data = new JSObject();
        data.put("down", down);
        notifyListeners("volume", data);
    }
}
