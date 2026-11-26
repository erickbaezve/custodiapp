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
        val n = notificacion()
        if (Build.VERSION.SDK_INT >= 29) startForeground(1, n, ServiceInfo.FOREGROUND_SERVICE_TYPE_LOCATION) else startForeground(1, n)
        alcance.launch {
            try {
                if (Campo.almacen.gps.isEmpty()) Campo.almacen.gps = Campo.api.post("gps_app").toString()
                seg = JSONObject(Campo.almacen.gps).optInt("segundos", 60).coerceIn(10, 900)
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
            if (code == 200 || code == 400) guardar(JSONArray().also { r -> for (i in 1 until c.length()) r.put(c.opt(i)) })
            else { if (code == 401) Campo.almacen.gps = ""; return } // sin red o clave vencida: se reintenta con el próximo punto
        }
    }

    private fun apagar() { cliente.removeLocationUpdates(cb); stopForeground(STOP_FOREGROUND_REMOVE); stopSelf() }

    private fun notificacion(): Notification {
        val nm = getSystemService(NotificationManager::class.java)
        nm.createNotificationChannel(NotificationChannel(CANAL, getString(R.string.gps_canal), NotificationManager.IMPORTANCE_LOW))
        val pi = PendingIntent.getActivity(this, 0, Intent(this, MainActivity::class.java), PendingIntent.FLAG_IMMUTABLE)
        return NotificationCompat.Builder(this, CANAL).setSmallIcon(R.drawable.ic_frente).setContentTitle(getString(R.string.app_nombre))
            .setContentText(getString(R.string.gps_activo)).setOngoing(true).setContentIntent(pi).setForegroundServiceBehavior(NotificationCompat.FOREGROUND_SERVICE_IMMEDIATE).build()
    }

    override fun onDestroy() { cliente.removeLocationUpdates(cb); super.onDestroy() }

    companion object {
        const val CANAL = "gps"; const val DETENER = "detener"
        fun encender(c: Context) {
            if (ContextCompat.checkSelfPermission(c, Manifest.permission.ACCESS_FINE_LOCATION) != PackageManager.PERMISSION_GRANTED) return
            ContextCompat.startForegroundService(c, Intent(c, GpsServicio::class.java))
        }
        fun apagar(c: Context) { c.startService(Intent(c, GpsServicio::class.java).setAction(DETENER)) }
    }
}
