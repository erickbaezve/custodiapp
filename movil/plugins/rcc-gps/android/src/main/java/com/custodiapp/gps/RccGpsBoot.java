package com.custodiapp.gps;

import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import androidx.core.content.ContextCompat;

/** 1.6.96: al reiniciar el teléfono o actualizar la app, si había un servicio en curso vuelve a compartir la ubicación. */
public class RccGpsBoot extends BroadcastReceiver {
    @Override
    public void onReceive(Context c, Intent i) {
        if (!RccGpsPlugin.prefs(c).getBoolean("activo", false)) return;
        try { ContextCompat.startForegroundService(c, new Intent(c, RccGpsService.class)); }
        catch (Exception e) { /* Android 14+ puede impedirlo sin permiso de ubicación «siempre»: se reanuda al abrir la app */ }
    }
}
