package com.custodiapp.campo.data

import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.os.Build
import androidx.core.app.NotificationCompat
import androidx.core.content.ContextCompat
import com.custodiapp.campo.R
import org.json.JSONObject
import java.time.Instant
import java.time.LocalDate
import java.time.temporal.ChronoUnit

/**
 * 1.4.0: lo que la app vigila por el custodio o chofer.
 * - Documentos por vencer (licencia, certificado médico, SOAT, revisión): aviso desde 15 días antes.
 * - Avisos en el teléfono: reporte aprobado o no enviado y mensajes de la sala (al sincronizar).
 * - Control de inactividad: en ruta sin reportar en 60 min → «¿Todo bien?»; 15 min después sin reportar → mensaje automático a la sala.
 */
object Vigia {
    const val CANAL = "avisos"
    const val INACT_MIN = 60
    const val INACT_GRACIA = 15

    /** Documentos que vencen en 15 días o menos (o ya vencieron): (campo, días que faltan; negativo = vencido). */
    fun porVencer(campos: JSONObject, hoy: LocalDate = LocalDate.now()): List<Pair<String, Long>> =
        listOf("licVence", "medVence", "soatVence", "tecnoVence").mapNotNull { k ->
            val v = campos.optString(k).take(10); if (v.length < 10) return@mapNotNull null
            val f = try { LocalDate.parse(v) } catch (e: Exception) { return@mapNotNull null }
            val d = ChronoUnit.DAYS.between(hoy, f); if (d <= 15) k to d else null
        }.sortedBy { it.second }

    data class Aviso(val tipo: String, val texto: String, val clave: String)

    /** Qué avisar tras sincronizar: reportes propios que pasaron de «pendiente» a aprobado o no enviado, y mensajes nuevos de la sala. */
    fun avisos(antes: JSONObject, despues: JSONObject, uid: String): List<Aviso> {
        val L = mutableListOf<Aviso>()
        despues.keys().forEach { k ->
            val n = despues.optJSONObject(k) ?: return@forEach
            if (k.startsWith("propuestas/$uid/items/")) {
                val a = antes.optJSONObject(k)?.optString("rev").orEmpty(); val r = n.optString("rev")
                if (a == "pendiente" && r == "aprobado") L += Aviso("aprobado", n.optString("novedadTipo"), k)
                if (a == "pendiente" && r == "rechazado") L += Aviso("rechazado", n.optString("motivo"), k)
            } else if (k.startsWith("chats/") && k.contains("/msgs/") && !antes.has(k) && n.optString("de") == "sala") {
                L += Aviso("mensaje", n.optString("texto").ifBlank { "🎤" }, k)
            }
        }
        return L
    }

    /** 1.5.0: avisos para la sala (coordinador u operador): reporte nuevo por aprobar, mensaje de un custodio o chofer y cambio de datos por aprobar. */
    fun avisosSala(antes: JSONObject, despues: JSONObject): List<Aviso> {
        val L = mutableListOf<Aviso>()
        despues.keys().forEach { k ->
            if (antes.has(k)) return@forEach
            val n = despues.optJSONObject(k) ?: return@forEach
            when {
                k.startsWith("propuestas/") && k.contains("/items/") && n.optString("rev") == "pendiente" ->
                    L += Aviso("por_aprobar", listOf(n.optString("numero"), n.optString("novedadTipo"), n.optString("porNombre")).filter { it.isNotBlank() }.joinToString(" · "), k)
                k.startsWith("chats/") && k.contains("/msgs/") && n.optString("de") == "escolta" -> {
                    val cid = k.split("/")[1]; L += Aviso("mensaje_de", (despues.optJSONObject("chats/$cid")?.optString("nombre").orEmpty() + ": " + n.optString("texto").ifBlank { "🎤" }).trimStart(':', ' '), k)
                }
                k.startsWith("fichacambios/") && n.optString("estado") == "pendiente" -> L += Aviso("ficha", n.optString("nombre"), k)
                // 1.5.19: chat de coordinación: al coordinador le avisan los mensajes de operadores y al operador los del coordinador
                k.startsWith("chatsadm/") && k.contains("/msgs/") && n.optString("de") == (if (Campo.almacen.rol == "admin") "op" else "adm") -> L += Aviso("mensaje_de", n.optString("nombre") + ": " + n.optString("texto").ifBlank { "🎤" }, k)
                // 1.5.17: solicitudes nuevas de clientes y minutas de turno (estas, para el coordinador)
                Regex("^solicitudes/[^/]+$").matches(k) && n.optString("estado") == "pendiente" -> L += Aviso("solicitud", n.optString("cliente") + " · " + n.optString("origen").substringBefore(" (") + " → " + n.optString("destino").substringBefore(" ("), k)
                Regex("^minutas/[^/]+$").matches(k) && Campo.almacen.rol == "admin" && n.optString("uid") != Campo.almacen.uid -> L += Aviso("minuta", n.optString("nombre"), k)
            }
        }
        // una solicitud de «Mis datos» que vuelve a quedar pendiente también avisa
        despues.keys().forEach { k -> if (k.startsWith("fichacambios/") && antes.optJSONObject(k)?.optString("estado") != "pendiente" && antes.has(k) && despues.optJSONObject(k)?.optString("estado") == "pendiente") L += Aviso("ficha", despues.optJSONObject(k)?.optString("nombre").orEmpty(), k) }
        return L
    }

    fun avisarSala(ctx: Context, antes: JSONObject, despues: JSONObject) {
        avisosSala(antes, despues).take(5).forEach { a ->
            val t = when (a.tipo) { "por_aprobar" -> ctx.getString(R.string.notif_por_aprobar); "ficha" -> ctx.getString(R.string.cambios_datos); "solicitud" -> ctx.getString(R.string.notif_solicitud); "minuta" -> ctx.getString(R.string.notif_minuta); else -> ctx.getString(R.string.notif_mensaje) }
            notificar(ctx, 4000 + (a.clave.hashCode() and 0xfff), t, a.texto)
        }
    }

    /** Minutos desde la última actividad del servicio (último reporte aprobado o propio enviado, o el inicio de ruta). */
    fun minutosSinReportar(docs: JSONObject, uid: String, s: Servicio, ahora: Instant = Instant.now()): Long? {
        val ts = mutableListOf(s.d.optString("ultimoRep"), s.inicioRuta)
        docs.keys().forEach { k -> if (k.startsWith("propuestas/$uid/items/")) docs.optJSONObject(k)?.takeIf { it.optString("servicioId") == s.id }?.let { ts += it.optString("t") } }
        val ult = ts.mapNotNull { instante(it) }.maxOrNull() ?: return null
        return ChronoUnit.MINUTES.between(ult, ahora)
    }

    fun canal(ctx: Context) {
        if (Build.VERSION.SDK_INT >= 26) ctx.getSystemService(NotificationManager::class.java)
            .createNotificationChannel(NotificationChannel(CANAL, ctx.getString(R.string.notif_canal), NotificationManager.IMPORTANCE_HIGH))
    }

    fun notificar(ctx: Context, id: Int, titulo: String, texto: String) {
        if (Build.VERSION.SDK_INT >= 33 && ContextCompat.checkSelfPermission(ctx, android.Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) return
        canal(ctx)
        val abrir = PendingIntent.getActivity(ctx, id, Intent(ctx, com.custodiapp.campo.MainActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP), PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT)
        ctx.getSystemService(NotificationManager::class.java).notify(id, NotificationCompat.Builder(ctx, CANAL).setSmallIcon(R.drawable.ic_frente)
            .setContentTitle(titulo).setContentText(texto).setStyle(NotificationCompat.BigTextStyle().bigText(texto))
            .setPriority(NotificationCompat.PRIORITY_HIGH).setAutoCancel(true).setContentIntent(abrir).build())
    }

    /** Avisos al sincronizar (solo custodio o chofer; no en la primera carga). */
    fun avisarCambios(ctx: Context, antes: JSONObject, despues: JSONObject, uid: String) {
        avisos(antes, despues, uid).take(5).forEach { a ->
            val t = when (a.tipo) { "aprobado" -> ctx.getString(R.string.notif_aprobado); "rechazado" -> ctx.getString(R.string.notif_rechazado); else -> ctx.getString(R.string.notif_mensaje) }
            notificar(ctx, 3000 + (a.clave.hashCode() and 0xfff), t, a.texto)
        }
    }

    /** Control de inactividad (lo llama el servicio de GPS cada pocos minutos mientras hay un servicio en ruta). */
    suspend fun revisarInactividad(ctx: Context) {
        val docs = Campo.almacen.docs(); val uid = Campo.almacen.uid
        val s = misServicios(docs, docs.optJSONObject("perfiles/$uid") ?: JSONObject()).firstOrNull { it.enRuta } ?: return
        val min = minutosSinReportar(docs, uid, s) ?: return
        val p = ctx.getSharedPreferences("vigia", Context.MODE_PRIVATE)
        val marca = s.id + "|" + (min / 5)
        if (min < INACT_MIN) { p.edit().remove("pregunto").remove("aviso_sala").apply(); return }
        if (p.getString("pregunto", "") .isNullOrEmpty()) {
            p.edit().putString("pregunto", marca).putLong("pregunto_t", System.currentTimeMillis()).apply()
            notificar(ctx, 2001, ctx.getString(R.string.inact_titulo), ctx.getString(R.string.inact_txt, INACT_MIN))
            return
        }
        val desde = p.getLong("pregunto_t", 0)
        if (System.currentTimeMillis() - desde >= INACT_GRACIA * 60_000L && !p.getBoolean("aviso_sala", false)) {
            p.edit().putBoolean("aviso_sala", true).apply()
            try { Campo.enviarChat(ctx.getString(R.string.inact_sala, min.toInt(), Campo.almacen.ultimaPos.ifBlank { "—" })) } catch (e: Exception) {}
        }
    }

    /** 1.5.17: aviso de servicios sin reportar (más de 60 min); un aviso por servicio y por hora. */
    fun avisarSinReportar(ctx: Context) {
        val p = ctx.getSharedPreferences("vigia", Context.MODE_PRIVATE)
        sinReportar(Campo.almacen.docs()).take(5).forEach { (s, m) ->
            val clave = "sr:" + s.id + ":" + (m / 60)
            if (!p.getBoolean(clave, false)) { p.edit().putBoolean(clave, true).apply()
                notificar(ctx, 5000 + (s.id.hashCode() and 0xfff), ctx.getString(R.string.notif_sin_reportar), listOf(s.numero, s.rutaCorta(Campo.almacen.docs()), ctx.getString(R.string.hace_min, m.toInt())).filter { it.isNotBlank() }.joinToString(" · ")) }
        }
    }
}
