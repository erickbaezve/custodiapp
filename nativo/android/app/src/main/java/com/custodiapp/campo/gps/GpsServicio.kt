package com.custodiapp.campo.gps

import android.Manifest
import android.annotation.SuppressLint
import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.app.Service
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.content.pm.ServiceInfo
import android.os.Build
import android.os.IBinder
import android.os.Looper
import androidx.core.app.NotificationCompat
import androidx.core.content.ContextCompat
import com.custodiapp.campo.MainActivity
import com.custodiapp.campo.R
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.ErrorApi
import com.google.android.gms.location.LocationCallback
import com.google.android.gms.location.LocationRequest
import com.google.android.gms.location.LocationResult
import com.google.android.gms.location.LocationServices
import com.google.android.gms.location.Priority
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.launch
import org.json.JSONArray
import org.json.JSONObject

/**
 * Ubicación del custodio o chofer mientras tiene un servicio en curso, también con la pantalla apagada.
 * Registra el teléfono como equipo GPS (r=gps_app) y envía cada punto al url que le dio el servidor.
 * El servidor responde «X-RCC-Detener: 1» cuando ya no hay servicio en curso (se apaga solo) y «X-RCC-Cfg: seg=…» con la frecuencia.
 * Sin señal, los puntos quedan en cola (hasta 500) y salen al volver la conexión.
 */
class GpsServicio : Service() {
    private val alcance = CoroutineScope(SupervisorJob() + Dispatchers.IO)
    private val cliente by lazy { LocationServices.getFusedLocationProviderClient(this) }
    private var seg = 60
    private var vigia: kotlinx.coroutines.Job? = null

    private val cb = object : LocationCallback() {
        override fun onLocationResult(r: LocationResult) {
            val l = r.lastLocation ?: return
            Campo.almacen.ultimaPos = "%.6f,%.6f".format(java.util.Locale.US, l.latitude, l.longitude)
            val o = JSONObject().put("lat", Math.round(l.latitude * 1e6) / 1e6).put("lon", Math.round(l.longitude * 1e6) / 1e6).put("t", l.time / 1000)
            if (l.hasSpeed()) o.put("vel", Math.round(l.speed * 36) / 10.0)
            if (l.hasBearing()) o.put("course", Math.round(l.bearing))
            if (l.hasAltitude()) o.put("alt", Math.round(l.altitude))
            val c = cola(); c.put(o); guardar(c)
            alcance.launch { enviar() }
        }
    }

    override fun onBind(i: Intent?): IBinder? = null

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        Campo.iniciar(this)
        if (intent?.action == DETENER) { apagar(); return START_NOT_STICKY }
        // 1.4.0: tras el pánico, la ubicación va cada 5 s durante 10 min (la sala sigue al camión casi en vivo); luego vuelve a lo normal
        if (intent?.action == PANICO) { prefs().edit().putLong("panico_hasta", System.currentTimeMillis() + 10 * 60_000L).apply(); seg = 5; pedir()
            alcance.launch { kotlinx.coroutines.delay(10 * 60_000L); seg = try { JSONObject(Campo.almacen.gps).optInt("segundos", 60).coerceIn(10, 900) } catch (e: Exception) { 60 }; pedir() } }
        // 1.4.0: control de inactividad cada 5 min mientras el servicio de GPS esté encendido
        if (vigia == null) vigia = alcance.launch { while (true) { kotlinx.coroutines.delay(5 * 60_000L); try { com.custodiapp.campo.data.Vigia.revisarInactividad(this@GpsServicio) } catch (e: Exception) {} } }
        prefs().edit().putBoolean("activo", true).apply() // 1.3.0: para el indicador discreto del inicio
        val n = notificacion()
        if (Build.VERSION.SDK_INT >= 29) startForeground(1, n, ServiceInfo.FOREGROUND_SERVICE_TYPE_LOCATION) else startForeground(1, n)
        alcance.launch {
            try {
                if (Campo.almacen.gps.isEmpty()) Campo.almacen.gps = Campo.api.post("gps_app").toString()
                seg = if (prefs().getLong("panico_hasta", 0) > System.currentTimeMillis()) 5 else JSONObject(Campo.almacen.gps).optInt("segundos", 60).coerceIn(10, 900)
                // SMS sin señal: número de la sala y clave para firmar (estable por persona); vacío si la empresa no lo usa
                try { val c = Campo.api.post("gps_sms_clave"); prefs().edit().putString("sms_num", c.optString("sms")).putString("sms_eid", c.optString("eid")).putString("sms_sk", c.optString("sk")).putInt("sms_min", c.optInt("minutos", 30).coerceIn(5, 240)).apply() } catch (e: ErrorApi) {}
                pedir()
            } catch (e: ErrorApi) { if (e.status in 400..499) apagar() else pedir() } // sin red: igual guarda los puntos
        }
        return START_STICKY
    }

    @SuppressLint("MissingPermission")
    private fun pedir() {
        if (ContextCompat.checkSelfPermission(this, Manifest.permission.ACCESS_FINE_LOCATION) != PackageManager.PERMISSION_GRANTED) { apagar(); return }
        cliente.removeLocationUpdates(cb)
        val req = LocationRequest.Builder(Priority.PRIORITY_HIGH_ACCURACY, seg * 1000L).setMinUpdateIntervalMillis(seg * 800L).setMinUpdateDistanceMeters(0f).build()
        cliente.requestLocationUpdates(req, cb, Looper.getMainLooper())
    }

    private fun prefs() = getSharedPreferences("gps", Context.MODE_PRIVATE)
    @Synchronized private fun cola() = try { JSONArray(prefs().getString("cola", "[]")) } catch (e: Exception) { JSONArray() }
    @Synchronized private fun guardar(a: JSONArray) {
        val b = if (a.length() > 500) JSONArray().also { n -> for (i in a.length() - 500 until a.length()) n.put(a.opt(i)) } else a
        prefs().edit().putString("cola", b.toString()).apply()
    }

    @Synchronized private fun enviar() {
        val g = try { JSONObject(Campo.almacen.gps) } catch (e: Exception) { return }
        repeat(50) {
            val c = cola(); if (c.length() == 0) return
            val o = c.getJSONObject(0).put("imei", g.optString("imei")).put("clave", g.optString("clave"))
            val (code, detener, cfg) = Campo.api.enviarPunto(g.optString("url"), o)
            cfg?.let { Regex("seg=(\\d+)").find(it)?.groupValues?.get(1)?.toIntOrNull()?.coerceIn(10, 900)?.let { s -> if (s != seg) { seg = s; android.os.Handler(Looper.getMainLooper()).post { pedir() } } } }
            if (code == 200 && detener) { guardar(JSONArray()); apagar(); return }
            if (code == 200 || code == 400) { guardar(JSONArray().also { r -> for (i in 1 until c.length()) r.put(c.opt(i)) }); prefs().edit().putLong("ultimo_ok", System.currentTimeMillis()).putLong("sms_desde", 0).putInt("sms_n", 0).apply() }
            else { if (code == 401) Campo.almacen.gps = ""; if (code == -1) smsSinRed(); return } // sin red o clave vencida: se reintenta con el próximo punto
        }
    }

    /** Sin datos ni wifi: un SMS firmado con la última ubicación al número de la sala, cada «sms_min» minutos (mismo formato que la app
     *  actual y la web: «Custodiapp ubicación CU1 equipo lat lon hora firma»; el servidor lo verifica con HMAC y no acepta repetidos). */
    @Synchronized private fun smsSinRed() {
        try {
            val p = prefs(); val num = p.getString("sms_num", "").orEmpty(); val eid = p.getString("sms_eid", "").orEmpty(); val sk = p.getString("sms_sk", "").orEmpty()
            if (num.isEmpty() || eid.isEmpty() || sk.isEmpty()) return
            if (ContextCompat.checkSelfPermission(this, Manifest.permission.SEND_SMS) != PackageManager.PERMISSION_GRANTED) return
            if (hayInternet()) return // falló el servidor, no la señal: no se gasta un SMS
            val min = p.getInt("sms_min", 30); val ahora = System.currentTimeMillis(); val cada = min * 60000L
            if (p.getInt("sms_n", 0) >= maxOf(48, 1440 / min)) return // tope: 24 h de SMS por corte de señal
            if (ahora - p.getLong("sms_ultimo", 0) < cada) return
            if (ahora - maxOf(p.getLong("ultimo_ok", 0), p.getLong("sms_desde", 0)) < cada) { if (p.getLong("sms_desde", 0) == 0L) p.edit().putLong("sms_desde", ahora).apply(); return } // corte breve: se espera
            val q = cola(); if (q.length() == 0) return; val o = q.getJSONObject(q.length() - 1)
            val cuerpo = mensajeSms(eid, sk, o.getDouble("lat"), o.getDouble("lon"), o.getLong("t"))
            val sm = if (Build.VERSION.SDK_INT >= 31) getSystemService(android.telephony.SmsManager::class.java) else @Suppress("DEPRECATION") android.telephony.SmsManager.getDefault()
            sm.sendTextMessage(num, null, cuerpo, null, null)
            p.edit().putLong("sms_ultimo", ahora).putInt("sms_n", p.getInt("sms_n", 0) + 1).apply()
            getSystemService(NotificationManager::class.java).notify(1, NotificationCompat.Builder(this, CANAL).setSmallIcon(R.drawable.ic_frente).setContentTitle(getString(R.string.app_nombre))
                .setContentText(getString(R.string.sms_activo, min)).setOngoing(true).build())
        } catch (e: Exception) {}
    }
    private fun hayInternet(): Boolean = try {
        val cm = getSystemService(android.net.ConnectivityManager::class.java); val nc = cm.getNetworkCapabilities(cm.activeNetwork)
        nc != null && nc.hasCapability(android.net.NetworkCapabilities.NET_CAPABILITY_INTERNET) && nc.hasCapability(android.net.NetworkCapabilities.NET_CAPABILITY_VALIDATED)
    } catch (e: Exception) { false }

    private fun apagar() { prefs().edit().putBoolean("activo", false).apply(); cliente.removeLocationUpdates(cb); stopForeground(STOP_FOREGROUND_REMOVE); stopSelf() }

    private fun notificacion(): Notification {
        val nm = getSystemService(NotificationManager::class.java)
        nm.createNotificationChannel(NotificationChannel(CANAL, getString(R.string.gps_canal), NotificationManager.IMPORTANCE_LOW))
        val pi = PendingIntent.getActivity(this, 0, Intent(this, MainActivity::class.java), PendingIntent.FLAG_IMMUTABLE)
        return NotificationCompat.Builder(this, CANAL).setSmallIcon(R.drawable.ic_frente).setContentTitle(getString(R.string.app_nombre))
            .setContentText(getString(R.string.gps_activo)).setOngoing(true).setContentIntent(pi).setForegroundServiceBehavior(NotificationCompat.FOREGROUND_SERVICE_IMMEDIATE).build()
    }

    override fun onDestroy() { cliente.removeLocationUpdates(cb); super.onDestroy() }

    companion object {
        /** Texto del SMS firmado (HMAC-SHA256 de «equipo|lat|lon|hora36», 10 primeros hex). Público para la prueba. */
        fun mensajeSms(eid: String, sk: String, lat: Double, lon: Double, tSeg: Long): String {
            val la = String.format(java.util.Locale.US, "%.5f", lat); val lo = String.format(java.util.Locale.US, "%.5f", lon); val t = tSeg.toString(36)
            val mac = javax.crypto.Mac.getInstance("HmacSHA256"); mac.init(javax.crypto.spec.SecretKeySpec(sk.toByteArray(), "HmacSHA256"))
            val h = mac.doFinal("$eid|$la|$lo|$t".toByteArray()).joinToString("") { "%02x".format(it) }
            return "Custodiapp ubicación CU1 $eid $la $lo $t ${h.take(10)}"
        }
        const val CANAL = "gps"; const val DETENER = "detener"; const val PANICO = "panico"
        fun panico(c: Context) {
            if (ContextCompat.checkSelfPermission(c, Manifest.permission.ACCESS_FINE_LOCATION) != PackageManager.PERMISSION_GRANTED) return
            ContextCompat.startForegroundService(c, Intent(c, GpsServicio::class.java).setAction(PANICO))
        }
        fun encender(c: Context) {
            if (ContextCompat.checkSelfPermission(c, Manifest.permission.ACCESS_FINE_LOCATION) != PackageManager.PERMISSION_GRANTED) return
            ContextCompat.startForegroundService(c, Intent(c, GpsServicio::class.java))
        }
        /** Indicador del inicio: ¿encendido?, última vez que el servidor recibió un punto (ms) y si va por SMS. */
        fun estado(c: Context): Triple<Boolean, Long, Boolean> = c.getSharedPreferences("gps", Context.MODE_PRIVATE).let { p -> Triple(p.getBoolean("activo", false), p.getLong("ultimo_ok", 0), p.getInt("sms_n", 0) > 0) }
        fun apagar(c: Context) { c.startService(Intent(c, GpsServicio::class.java).setAction(DETENER)) }
    }
}
