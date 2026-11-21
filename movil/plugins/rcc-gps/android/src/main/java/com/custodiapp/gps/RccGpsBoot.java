package com.custodiapp.gps;

import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import androidx.core.content.ContextCompat;

/** 1.6.96: al reiniciar el teléfono o actualizar la app, si había un servicio en curso vuelve a compartir la ubicación.
 *  1.9.10: también recibe la alarma de respaldo (LATIDO) que despierta el GPS en reposo profundo. */
public class RccGpsBoot extends BroadcastReceiver {
    @Override
    public void onReceive(Context c, Intent i) {
        if (!RccGpsPlugin.prefs(c).getBoolean("activo", false)) return;
        // 1.9.10: la alarma de respaldo (reposo profundo) llega aquí con la acción LATIDO y se la pasa al servicio en curso
        Intent s = new Intent(c, RccGpsService.class); if (RccGpsService.LATIDO.equals(i.getAction())) s.setAction(RccGpsService.LATIDO);
        try { if (RccGpsService.LATIDO.equals(i.getAction())) { try { c.startService(s); return; } catch (Exception e) { /* servicio caído: se vuelve a abrir en primer plano */ } }
              ContextCompat.startForegroundService(c, s); }
        catch (Exception e) { /* Android 14+ puede impedirlo sin permiso de ubicación «siempre»: se reanuda al abrir la app */ }
    }
}
