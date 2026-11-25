package com.custodiapp.gps;

import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.app.Service;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.ServiceInfo;
import android.location.Location;
import android.os.Build;
import android.os.IBinder;
import android.os.Looper;
import android.os.Handler;
import android.os.HandlerThread;
import android.os.PowerManager;
import android.app.AlarmManager;
import android.os.SystemClock;
import android.net.ConnectivityManager;
import android.net.NetworkCapabilities;
import android.content.pm.PackageManager;
import android.telephony.SmsManager;
import java.util.Locale;
import javax.crypto.Mac;
import javax.crypto.spec.SecretKeySpec;
import androidx.core.app.NotificationCompat;
import com.google.android.gms.location.FusedLocationProviderClient;
import com.google.android.gms.location.LocationCallback;
import com.google.android.gms.location.LocationRequest;
import com.google.android.gms.location.LocationResult;
import com.google.android.gms.location.LocationServices;
import com.google.android.gms.location.Priority;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;
import org.json.JSONArray;
import org.json.JSONObject;

/** 1.6.96: servicio en primer plano que toma la ubicación y la envía directo al servidor, aunque la app esté cerrada.
 *  Sin señal guarda hasta 500 puntos y los envía en orden al volver.
 *  1.9.10: cada cuánto se envía (GPS) y cada cuánto sale el SMS sin señal lo define el coordinador u operador en el panel
 *  (cabecera «X-RCC-Cfg: seg=300;sms=30» en la respuesta del servidor). Un latido cada minuto (y una alarma que funciona en
 *  reposo profundo) pide la ubicación aunque el teléfono esté quieto: antes, con el camión detenido no llegaba ninguna
 *  posición nueva (filtro de 30 m) y por eso dejaban de salir el GPS y también el SMS. */
public class RccGpsService extends Service {
    private static final String CANAL = "rcc_gps";
    private FusedLocationProviderClient fused;
    private LocationCallback cb;
    private final ExecutorService red = Executors.newSingleThreadExecutor();
    private volatile boolean enviando = false;
    private HandlerThread hilo;
    private Handler latidos;
    private PowerManager.WakeLock wl;
    private int segActual = 0;
    static final String LATIDO = "com.custodiapp.gps.LATIDO";

    /** Segundos entre envíos de GPS (configurado en el panel; 5 min por defecto). */
    static int intervalo(Context c) { return Math.max(30, Math.min(3600, RccGpsPlugin.prefs(c).getInt("seg", 300))); }
    /** Minutos entre SMS sin señal (configurado en el panel; 30 por defecto). */
    static int smsMin(Context c) { return Math.max(5, Math.min(240, RccGpsPlugin.prefs(c).getInt("sms_min", 30))); }

    @Override public IBinder onBind(Intent i) { return null; }

    /** 1.9.8: textos de las notificaciones en el idioma del teléfono (español, inglés o portugués). */
    static String tr(String es, String en, String pt) { String l = Locale.getDefault().getLanguage(); return "en".equals(l) ? en : "pt".equals(l) ? pt : es; }

    @Override
    public int onStartCommand(Intent intent, int flags, int startId) {
        SharedPreferences p = RccGpsPlugin.prefs(this);
        if (!p.getBoolean("activo", false)) { stopSelf(); return START_NOT_STICKY; }
        Notification n = aviso();
        if (Build.VERSION.SDK_INT >= 29) startForeground(7101, n, ServiceInfo.FOREGROUND_SERVICE_TYPE_LOCATION); else startForeground(7101, n);
        if (cb == null) pedirUbicaciones();
        despertar();
        if (latidos == null) { hilo = new HandlerThread("rcc-gps"); hilo.start(); latidos = new Handler(hilo.getLooper()); latidos.postDelayed(this::latido, 60000); }
        if (intent != null && LATIDO.equals(intent.getAction())) latidos.post(this::latido); // la alarma despertó el teléfono
        programarAlarma();
        return START_STICKY; // si Android lo cierra por memoria, lo vuelve a abrir
    }

    /** Pide la ubicación cada «intervalo» segundos, sin distancia mínima (también con el vehículo detenido). */
    private void pedirUbicaciones() {
        int seg = intervalo(this); segActual = seg;
        if (fused == null) fused = LocationServices.getFusedLocationProviderClient(this);
        if (cb != null) fused.removeLocationUpdates(cb);
        LocationRequest req = new LocationRequest.Builder(Priority.PRIORITY_HIGH_ACCURACY, seg * 1000L).setMinUpdateDistanceMeters(0f)
            .setMinUpdateIntervalMillis(Math.max(15, seg / 2) * 1000L).setMaxUpdateDelayMillis(seg * 1000L).setWaitForAccurateLocation(false).build();
        cb = new LocationCallback() { @Override public void onLocationResult(LocationResult r) { Location l = r.getLastLocation(); if (l != null) guardar(l); } };
        try { fused.requestLocationUpdates(req, cb, Looper.getMainLooper()); } catch (SecurityException e) { stopSelf(); }
    }

    /** Mantiene el procesador despierto mientras dura el servicio (se renueva en cada latido; con la batería sin restricciones también en reposo). */
    private void despertar() {
        try {
            if (wl == null) { wl = ((PowerManager) getSystemService(Context.POWER_SERVICE)).newWakeLock(PowerManager.PARTIAL_WAKE_LOCK, "custodiapp:gps"); wl.setReferenceCounted(false); }
            wl.acquire(3 * 60 * 1000L);
        } catch (Exception ignored) {}
    }

    /** Respaldo para el reposo profundo de Android (Doze): una alarma permitida en reposo despierta el servicio cada intervalo. */
    private void programarAlarma() {
        try {
            AlarmManager am = (AlarmManager) getSystemService(Context.ALARM_SERVICE);
            Intent i = new Intent(this, RccGpsBoot.class).setAction(LATIDO);
            PendingIntent pi = PendingIntent.getBroadcast(this, 7102, i, PendingIntent.FLAG_IMMUTABLE | PendingIntent.FLAG_UPDATE_CURRENT);
            am.setAndAllowWhileIdle(AlarmManager.ELAPSED_REALTIME_WAKEUP, SystemClock.elapsedRealtime() + Math.max(60, intervalo(this)) * 1000L, pi);
        } catch (Exception ignored) {}
    }
    private void quitarAlarma() {
        try {
            Intent i = new Intent(this, RccGpsBoot.class).setAction(LATIDO);
            ((AlarmManager) getSystemService(Context.ALARM_SERVICE)).cancel(PendingIntent.getBroadcast(this, 7102, i, PendingIntent.FLAG_IMMUTABLE | PendingIntent.FLAG_UPDATE_CURRENT));
        } catch (Exception ignored) {}
    }

    /** Cada minuto: si pasó el intervalo sin posición nueva la pide, reintenta lo pendiente y, sin datos ni wifi, manda el SMS. */
    private void latido() {
        try {
            SharedPreferences p = RccGpsPlugin.prefs(this);
            if (!p.getBoolean("activo", false)) return;
            despertar();
            if (segActual != intervalo(this)) new Handler(Looper.getMainLooper()).post(this::pedirUbicaciones); // el panel cambió el intervalo
            long ahora = System.currentTimeMillis();
            if (ahora - p.getLong("ult_guardado", 0) >= intervalo(this) * 1000L + 20000L) forzarUbicacion();
            if (cola(this).length() > 0) enviar();
            else if (!hayInternet()) smsSinRed();
        } catch (Exception ignored) {
        } finally { if (latidos != null && RccGpsPlugin.prefs(this).getBoolean("activo", false)) latidos.postDelayed(this::latido, 60000); }
    }

    private void forzarUbicacion() {
        try {
            if (fused == null) fused = LocationServices.getFusedLocationProviderClient(this);
            fused.getCurrentLocation(Priority.PRIORITY_HIGH_ACCURACY, null).addOnSuccessListener(l -> { if (l != null) guardar(l); });
        } catch (SecurityException ignored) {}
    }

    @Override public void onTaskRemoved(Intent rootIntent) { /* el custodio cerró la app: el servicio sigue */ }

    @Override
    public void onDestroy() {
        if (fused != null && cb != null) fused.removeLocationUpdates(cb);
        cb = null;
        if (latidos != null) latidos.removeCallbacksAndMessages(null);
        latidos = null;
        if (hilo != null) hilo.quitSafely();
        if (!RccGpsPlugin.prefs(this).getBoolean("activo", false)) quitarAlarma();
        try { if (wl != null && wl.isHeld()) wl.release(); } catch (Exception ignored) {}
        red.shutdown();
        super.onDestroy();
    }

    private Notification aviso() {
        NotificationManager nm = (NotificationManager) getSystemService(Context.NOTIFICATION_SERVICE);
        if (Build.VERSION.SDK_INT >= 26 && nm.getNotificationChannel(CANAL) == null)
            nm.createNotificationChannel(new NotificationChannel(CANAL, tr("Servicio en curso", "Service in progress", "Serviço em andamento"), NotificationManager.IMPORTANCE_LOW));
        Intent abrir = getPackageManager().getLaunchIntentForPackage(getPackageName());
        PendingIntent pi = abrir != null ? PendingIntent.getActivity(this, 0, abrir, PendingIntent.FLAG_IMMUTABLE) : null;
        int ico = getApplicationInfo().icon != 0 ? getApplicationInfo().icon : android.R.drawable.ic_menu_mylocation;
        return aviso(texto(null), pi, ico);
    }

    /** 1.9.6: texto de la notificación fija (lo único que ve el custodio con la app cerrada). */
    private String texto(String extra) {
        boolean sms = !RccGpsPlugin.prefs(this).getString("sms_num", "").isEmpty();
        int m = Math.max(1, Math.round(intervalo(this) / 60f)), sm = smsMin(this);
        return extra != null ? extra : tr("Compartiendo su ubicación con la sala de control cada " + m + " min.", "Sharing your location with the control room every " + m + " min.", "Compartilhando sua localização com a sala de controle a cada " + m + " min.")
            + (sms ? tr(" Sin señal se envía sola por SMS cada " + sm + " min.", " Without signal it is sent automatically by SMS every " + sm + " min.", " Sem sinal é enviada automaticamente por SMS a cada " + sm + " min.") : "");
    }
    private Notification aviso(String txt, PendingIntent pi, int ico) {
        return new NotificationCompat.Builder(this, CANAL).setContentTitle(tr("Custodiapp · servicio en curso", "Custodiapp · service in progress", "Custodiapp · serviço em andamento"))
            .setContentText(txt).setStyle(new NotificationCompat.BigTextStyle().bigText(txt)).setSmallIcon(ico).setOngoing(true).setOnlyAlertOnce(true)
            .setContentIntent(pi).setPriority(NotificationCompat.PRIORITY_LOW).build();
    }
    /** Cambia el texto de la notificación fija (con señal / sin señal y hora del último SMS). */
    private void avisoTexto(String extra) {
        try {
            Intent abrir = getPackageManager().getLaunchIntentForPackage(getPackageName());
            PendingIntent pi = abrir != null ? PendingIntent.getActivity(this, 0, abrir, PendingIntent.FLAG_IMMUTABLE) : null;
            int ico = getApplicationInfo().icon != 0 ? getApplicationInfo().icon : android.R.drawable.ic_menu_mylocation;
            ((NotificationManager) getSystemService(Context.NOTIFICATION_SERVICE)).notify(7101, aviso(texto(extra), pi, ico));
        } catch (Exception ignored) {}
    }

    static synchronized JSONArray cola(Context c) {
        try { return new JSONArray(RccGpsPlugin.prefs(c).getString("cola", "[]")); } catch (Exception e) { return new JSONArray(); }
    }
    static synchronized void guardarCola(Context c, JSONArray a) {
        JSONArray b = a;
        if (a.length() > 500) { b = new JSONArray(); for (int i = a.length() - 500; i < a.length(); i++) b.put(a.opt(i)); }
        RccGpsPlugin.prefs(c).edit().putString("cola", b.toString()).apply();
    }
    static int pendientes(Context c) { return cola(c).length(); }

    private void guardar(Location l) {
        SharedPreferences pp = RccGpsPlugin.prefs(this); long ahora = System.currentTimeMillis();
        if (ahora - pp.getLong("ult_guardado", 0) < intervalo(this) * 800L) return; // un punto por intervalo (80 %)
        pp.edit().putLong("ult_guardado", ahora).apply();
        try {
            JSONObject o = new JSONObject();
            o.put("lat", Math.round(l.getLatitude() * 1e6) / 1e6);
            o.put("lon", Math.round(l.getLongitude() * 1e6) / 1e6);
            o.put("t", l.getTime() / 1000);
            if (l.hasSpeed()) o.put("vel", Math.round(l.getSpeed() * 36) / 10.0);
            if (l.hasBearing()) o.put("course", Math.round(l.getBearing()));
            if (l.hasAltitude()) o.put("alt", Math.round(l.getAltitude()));
            JSONArray q = cola(this); q.put(o); guardarCola(this, q);
        } catch (Exception ignored) {}
        enviar();
    }

    private void enviar() {
        if (enviando) return;
        enviando = true;
        red.execute(() -> {
            try {
                SharedPreferences p = RccGpsPlugin.prefs(this);
                for (int n = 0; n < 50; n++) {
                    JSONArray q = cola(this);
                    if (q.length() == 0) break;
                    JSONObject o = q.getJSONObject(0);
                    o.put("imei", p.getString("imei", "")); o.put("clave", RccSecreto.leer(p, "clave"));
                    String[] cfg = new String[1];
                    int[] rs = post(p.getString("url", ""), o.toString(), cfg); int code = rs[0];
                    if (cfg[0] != null) aplicarCfg(cfg[0]);
                    if (code == 200 && rs[1] == 1) { detener(); return; } // 1.9.4: el servidor dice que ya no hay servicio en curso
                    if (code == 200 || code == 400) { // 400 = punto inválido: se descarta
                        JSONArray r = new JSONArray(); for (int i = 1; i < q.length(); i++) r.put(q.opt(i)); guardarCola(this, r);
                        p.edit().putLong("ultimo_ok", System.currentTimeMillis()).putLong("sms_desde", 0).putInt("sms_n", 0).apply();
                        if (p.getBoolean("sin_senal", false)) { p.edit().putBoolean("sin_senal", false).apply(); avisoTexto(null); } // volvió la señal
                    } else { if (code == 401) p.edit().putBoolean("clave_mala", true).apply(); if (code == -1) smsSinRed(); break; } // sin red o clave vencida: se reintenta con el próximo punto
                }
            } catch (Exception ignored) {
            } finally { enviando = false; }
        });
    }

    /** 1.9.10: «seg=300;sms=30» que manda el servidor (lo configura el coordinador u operador en el panel de GPS). */
    private void aplicarCfg(String v) {
        try {
            SharedPreferences p = RccGpsPlugin.prefs(this); int seg = p.getInt("seg", 300), sms = p.getInt("sms_min", 30);
            for (String par : v.split(";")) { String[] kv = par.trim().split("="); if (kv.length != 2) continue;
                if ("seg".equals(kv[0])) seg = Math.max(30, Math.min(3600, Integer.parseInt(kv[1].trim())));
                if ("sms".equals(kv[0])) sms = Math.max(5, Math.min(240, Integer.parseInt(kv[1].trim()))); }
            if (seg == p.getInt("seg", 300) && sms == p.getInt("sms_min", 30)) return;
            p.edit().putInt("seg", seg).putInt("sms_min", sms).apply();
            new Handler(Looper.getMainLooper()).post(() -> { pedirUbicaciones(); programarAlarma(); avisoTexto(null); });
        } catch (Exception ignored) {}
    }

    /** 1.9.4: sin datos ni wifi, manda solo un SMS firmado con la última ubicación al número de la sala (cada «sms_min» minutos).
     *  Mismo formato que la app web («CU1 equipo lat lon hora firma»); el servidor lo verifica con HMAC y no acepta repetidos. */
    private synchronized void smsSinRed() {
        try {
            SharedPreferences p = RccGpsPlugin.prefs(this);
            String num = p.getString("sms_num", ""), eid = p.getString("sms_eid", ""), sk = RccSecreto.leer(p, "sms_sk");
            if (num.isEmpty() || eid.isEmpty() || sk.isEmpty()) return;
            if (checkSelfPermission(android.Manifest.permission.SEND_SMS) != PackageManager.PERMISSION_GRANTED) return;
            if (hayInternet()) return; // falló el servidor, no la señal: no se gasta un SMS
            if (!p.getBoolean("activo", false)) return; // sin servicio en curso no se manda nada
            long ahora = System.currentTimeMillis(), cada = smsMin(this) * 60000L;
            if (p.getInt("sms_n", 0) >= Math.max(48, 1440 / smsMin(this))) return; // tope: 24 h de SMS por corte de señal
            if (ahora - p.getLong("sms_ultimo", 0) < cada) return;
            if (ahora - Math.max(p.getLong("ultimo_ok", 0), p.getLong("sms_desde", 0)) < cada) { if (p.getLong("sms_desde", 0) == 0) p.edit().putLong("sms_desde", ahora).apply(); return; } // corte breve: se espera
            JSONArray q = cola(this); if (q.length() == 0) return;
            JSONObject o = q.getJSONObject(q.length() - 1);
            String la = String.format(Locale.US, "%.5f", o.getDouble("lat")), lo = String.format(Locale.US, "%.5f", o.getDouble("lon")), t = Long.toString(o.getLong("t"), 36);
            String msg = eid + "|" + la + "|" + lo + "|" + t;
            Mac mac = Mac.getInstance("HmacSHA256"); mac.init(new SecretKeySpec(sk.getBytes(StandardCharsets.UTF_8), "HmacSHA256"));
            byte[] h = mac.doFinal(msg.getBytes(StandardCharsets.UTF_8)); StringBuilder hx = new StringBuilder(); for (byte b : h) hx.append(String.format("%02x", b));
            String cuerpo = "Custodiapp ubicación CU1 " + eid + " " + la + " " + lo + " " + t + " " + hx.substring(0, 10);
            SmsManager sm = Build.VERSION.SDK_INT >= 31 ? getSystemService(SmsManager.class) : SmsManager.getDefault();
            sm.sendTextMessage(num, null, cuerpo, null, null);
            p.edit().putLong("sms_ultimo", ahora).putInt("sms_n", p.getInt("sms_n", 0) + 1).putBoolean("sin_senal", true).apply();
            int smn = smsMin(this);
            avisoTexto(tr("Sin señal: su ubicación se está enviando por SMS cada " + smn + " min. Último SMS: ", "No signal: your location is being sent by SMS every " + smn + " min. Last SMS: ", "Sem sinal: sua localização está sendo enviada por SMS a cada " + smn + " min. Último SMS: ") + new java.text.SimpleDateFormat("HH:mm", Locale.getDefault()).format(new java.util.Date(ahora)) + ".");
        } catch (Exception ignored) {}
    }

    private boolean hayInternet() {
        try {
            ConnectivityManager cm = (ConnectivityManager) getSystemService(Context.CONNECTIVITY_SERVICE);
            NetworkCapabilities nc = cm.getNetworkCapabilities(cm.getActiveNetwork());
            return nc != null && nc.hasCapability(NetworkCapabilities.NET_CAPABILITY_INTERNET) && nc.hasCapability(NetworkCapabilities.NET_CAPABILITY_VALIDATED);
        } catch (Exception e) { return false; }
    }

    /** 1.9.4: sin servicio en curso no se envía ni GPS ni SMS: se apaga el servicio y se vacía la cola. Vuelve a arrancar cuando la app vea un servicio nuevo. */
    private void detener() {
        RccGpsPlugin.prefs(this).edit().putBoolean("activo", false).putString("cola", "[]").putLong("sms_desde", 0).apply();
        quitarAlarma();
        new android.os.Handler(Looper.getMainLooper()).post(() -> { if (fused != null && cb != null) fused.removeLocationUpdates(cb); cb = null; stopForeground(true); stopSelf(); });
    }

    /** Devuelve {código HTTP, 1 si el servidor pide detener}; en cfg[0] la configuración que manda el panel (X-RCC-Cfg). */
    private static int[] post(String u, String json, String[] cfg) {
        HttpURLConnection c = null;
        try {
            c = (HttpURLConnection) new URL(u).openConnection();
            c.setConnectTimeout(15000); c.setReadTimeout(15000); c.setRequestMethod("POST"); c.setDoOutput(true);
            c.setRequestProperty("Content-Type", "application/json");
            try (OutputStream os = c.getOutputStream()) { os.write(json.getBytes(StandardCharsets.UTF_8)); }
            int code = c.getResponseCode();
            cfg[0] = c.getHeaderField("X-RCC-Cfg");
            return new int[] { code, "1".equals(c.getHeaderField("X-RCC-Detener")) ? 1 : 0 };
        } catch (Exception e) { return new int[] { -1, 0 }; } finally { if (c != null) c.disconnect(); }
    }
}
