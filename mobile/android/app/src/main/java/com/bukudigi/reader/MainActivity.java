package com.bukudigi.reader;

import android.os.Bundle;
import android.view.KeyEvent;
import androidx.activity.EdgeToEdge;
import com.getcapacitor.BridgeActivity;
import com.getcapacitor.PluginHandle;

public class MainActivity extends BridgeActivity {

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        registerPlugin(ReaderKeysPlugin.class);
        registerPlugin(NaratorPlugin.class);
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
    }

    @Override
    public boolean dispatchKeyEvent(KeyEvent event) {
        int code = event.getKeyCode();
        boolean volume = code == KeyEvent.KEYCODE_VOLUME_DOWN || code == KeyEvent.KEYCODE_VOLUME_UP;
        if (volume && ReaderKeysPlugin.capture && getBridge() != null) {
            PluginHandle handle = getBridge().getPlugin("ReaderKeys");
            if (handle != null) {
                if (event.getAction() == KeyEvent.ACTION_DOWN && event.getRepeatCount() == 0) {
                    ((ReaderKeysPlugin) handle.getInstance()).volume(code == KeyEvent.KEYCODE_VOLUME_DOWN);
                }
                return true;
            }
        }
        return super.dispatchKeyEvent(event);
    }
}
