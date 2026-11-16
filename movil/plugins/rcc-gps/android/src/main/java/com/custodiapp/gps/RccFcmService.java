package com.custodiapp.gps;

import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.content.Context;
import android.content.Intent;
import android.os.Build;
import androidx.core.app.NotificationCompat;
import com.google.firebase.messaging.FirebaseMessagingService;
import com.google.firebase.messaging.RemoteMessage;
import java.util.Map;

/** 1.9.7: recibe los avisos de la sala de control (Firebase Cloud Messaging, mensajes de datos) y los muestra, también con la app cerrada. */
public class RccFcmService extends FirebaseMessagingService {
    static final String CANAL = "rcc_avisos";

    static void canal(Context c) {
        NotificationManager nm = (NotificationManager) c.getSystemService(Context.NOTIFICATION_SERVICE);
        if (Build.VERSION.SDK_INT >= 26 && nm.getNotificationChannel(CANAL) == null)
            nm.createNotificationChannel(new NotificationChannel(CANAL, RccGpsService.tr("Avisos de la sala de control", "Control room alerts", "Avisos da sala de controle"), NotificationManager.IMPORTANCE_HIGH));
    }

    @Override
    public void onMessageReceived(RemoteMessage m) {
        Map<String, String> d = m.getData();
        String t = d.get("t"), b = d.get("b");
        if ((t == null || t.isEmpty()) && m.getNotification() != null) { t = m.getNotification().getTitle(); b = m.getNotification().getBody(); }
        if (t == null || t.isEmpty()) return;
        canal(this);
        Intent abrir = getPackageManager().getLaunchIntentForPackage(getPackageName());
        PendingIntent pi = abrir != null ? PendingIntent.getActivity(this, 1, abrir, PendingIntent.FLAG_IMMUTABLE | PendingIntent.FLAG_UPDATE_CURRENT) : null;
        int ico = getApplicationInfo().icon != 0 ? getApplicationInfo().icon : android.R.drawable.ic_dialog_info;
        NotificationCompat.Builder n = new NotificationCompat.Builder(this, CANAL).setSmallIcon(ico).setContentTitle(t).setContentText(b == null ? "" : b)
            .setStyle(new NotificationCompat.BigTextStyle().bigText(b == null ? "" : b)).setAutoCancel(true).setPriority(NotificationCompat.PRIORITY_HIGH).setContentIntent(pi);
        try { ((NotificationManager) getSystemService(Context.NOTIFICATION_SERVICE)).notify((int) (System.currentTimeMillis() % 100000), n.build()); } catch (SecurityException ignored) { /* sin permiso de notificaciones */ }
    }

    /** Google cambió el identificador del teléfono: la app lo vuelve a registrar en el servidor al abrirse. */
    @Override
    public void onNewToken(String token) { RccGpsPlugin.prefs(this).edit().putString("fcm_token_nuevo", token).apply(); }
}
