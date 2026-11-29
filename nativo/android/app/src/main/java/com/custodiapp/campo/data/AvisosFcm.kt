package com.custodiapp.campo.data

import android.content.Context
import com.google.firebase.FirebaseApp
import com.google.firebase.FirebaseOptions
import com.google.firebase.messaging.FirebaseMessaging
import com.google.firebase.messaging.FirebaseMessagingService
import com.google.firebase.messaging.RemoteMessage
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.tasks.await
import org.json.JSONObject

/**
 * 1.5.29: avisos al instante (Firebase Cloud Messaging). Antes, con la app cerrada, los avisos llegaban cada 15 minutos.
 * La app no lleva google-services.json: pide al servidor los datos del proyecto de Firebase de la empresa («push_fcm_app»,
 * appIdNativa = la app com.custodiapp.campo) y se configura sola; los guarda para arrancar Firebase aunque la app esté cerrada.
 * El servidor manda los avisos (pánico, novedades, mensajes, reportes por aprobar) a los teléfonos registrados.
 */
object AvisosFcm {
    private const val PREF = "fcm"
    private fun prefs(c: Context) = c.getSharedPreferences(PREF, Context.MODE_PRIVATE)

    /** Arranca Firebase con los datos guardados (al abrir la app o cuando llega un aviso con la app cerrada). */
    fun iniciar(c: Context): Boolean {
        if (FirebaseApp.getApps(c).isNotEmpty()) return true
        val j = prefs(c).getString("cfg", null)?.let { try { JSONObject(it) } catch (e: Exception) { null } } ?: return false
        return try {
            FirebaseApp.initializeApp(c, FirebaseOptions.Builder().setApplicationId(j.getString("appIdNativa")).setApiKey(j.getString("apiKeyNativa"))
                .setProjectId(j.getString("projectId")).setGcmSenderId(j.getString("senderId")).build()); true
        } catch (e: Exception) { Fallos.guardar(e, "firebase"); false }
    }

    /** Pide la configuración al servidor, arranca Firebase y registra este teléfono. Si la empresa no configuró Firebase, no hace nada. */
    suspend fun registrar(c: Context, api: Api) {
        val fb = try { api.get("push_fcm_app").optJSONObject("firebase") } catch (e: Exception) { null } ?: return
        if (fb.optString("appIdNativa").isEmpty()) return // el google-services.json de la empresa no trae la app nativa
        val antes = prefs(c).getString("cfg", "")
        if (antes != fb.toString()) prefs(c).edit().putString("cfg", fb.toString()).apply()
        if (!iniciar(c)) return
        val tok = try { FirebaseMessaging.getInstance().token.await() } catch (e: Exception) { Fallos.guardar(e, "firebase"); return }
        val viejo = prefs(c).getString("token", "").orEmpty()
        val hecho = prefs(c).getString("enviado", "").orEmpty()
        if (tok == viejo && hecho == Campo.almacen.uid) return // ya registrado para este usuario
        try { api.post("push_fcm_registrar", JSONObject().put("token", tok).put("anterior", viejo)); prefs(c).edit().putString("token", tok).putString("enviado", Campo.almacen.uid).apply() }
        catch (e: Exception) { }
    }
    /** Al cerrar sesión: otro usuario del teléfono vuelve a registrarse. */
    fun olvidar(c: Context) { prefs(c).edit().remove("enviado").apply() }
}

/** Recibe los avisos de Firebase y los muestra como notificación (título «t», texto «b»). */
class ServicioAvisos : FirebaseMessagingService() {
    override fun onMessageReceived(m: RemoteMessage) {
        val d = m.data; val t = d["t"] ?: m.notification?.title ?: return; val b = d["b"] ?: m.notification?.body ?: ""
        Vigia.notificar(applicationContext, 7000 + ((d["id"] ?: t + b).hashCode() and 0xfff), t, b)
        // trae los datos nuevos para que al abrir la app ya estén
        try { Campo.iniciar(applicationContext); Campo.pronto() } catch (e: Exception) {}
    }
    override fun onNewToken(token: String) {
        getSharedPreferences("fcm", MODE_PRIVATE).edit().remove("enviado").apply()
        CoroutineScope(Dispatchers.IO).launch { try { Campo.iniciar(applicationContext); Campo.registrarAvisos() } catch (e: Exception) {} }
    }
}
