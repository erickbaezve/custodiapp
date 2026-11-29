package com.custodiapp.campo.data

import android.content.Context
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import java.time.Instant
import java.time.ZoneId
import java.time.format.DateTimeFormatter
import java.util.Locale

/**
 * Preferencias del menú (como «Preferencias» del panel web): formato de hora, apariencia e idioma.
 * Se guardan aparte de la sesión: cerrar sesión no las borra. Son estado de Compose: cambiar una redibuja la app.
 */
object Pref {
    private var p: android.content.SharedPreferences? = null
    var hora by mutableStateOf("auto"); private set       // auto | 12 | 24
    var tema by mutableStateOf("auto"); private set       // auto | claro | oscuro
    var colores by mutableStateOf("telefono"); private set // 1.4.3: telefono (Material You) | empresa | azul | verde | morado | naranja
    var idioma by mutableStateOf(""); private set         // "" (el del teléfono) | es | en | pt
    var vista by mutableStateOf("tarjetas"); private set
    var bloqueo by mutableStateOf(false); private set     // 1.3.1: pedir huella, rostro o PIN al abrir  // tarjetas | lista (botones de vista de las listas)
    /** Zona horaria para mostrar las horas (las pruebas la fijan para que las capturas no dependan del equipo). */
    var zona: ZoneId = ZoneId.systemDefault()

    fun iniciar(ctx: Context) {
        if (p != null) return
        p = ctx.applicationContext.getSharedPreferences("pref", Context.MODE_PRIVATE)
        hora = p!!.getString("hora", "auto")!!; tema = p!!.getString("tema", "auto")!!; colores = p!!.getString("colores", "telefono")!!; idioma = p!!.getString("idioma", "")!!; vista = p!!.getString("vista", "tarjetas")!!; bloqueo = p!!.getBoolean("bloqueo", false)
    }
    fun ponerHora(v: String) { hora = v; p?.edit()?.putString("hora", v)?.apply() }
    fun ponerTema(v: String) { tema = v; p?.edit()?.putString("tema", v)?.apply() }
    fun ponerColores(v: String) { colores = v; p?.edit()?.putString("colores", v)?.apply() }
    fun ponerBloqueo(v: Boolean) { bloqueo = v; p?.edit()?.putBoolean("bloqueo", v)?.apply() }
    fun ponerVista(v: String) { vista = v; p?.edit()?.putString("vista", v)?.apply() }
    fun ponerIdioma(v: String) { idioma = v; p?.edit()?.putString("idioma", v)?.apply() }
}

/** ¿Reloj de 24 horas? «auto» sigue al teléfono (o, sin contexto, al idioma). */
fun usa24(ctx: Context? = null): Boolean = when (Pref.hora) { "12" -> false; "24" -> true; else -> ctx?.let { android.text.format.DateFormat.is24HourFormat(it) } ?: true }

/** Instante de un texto ISO del servidor o de la web («…Z» o «…+00:00»). null si no se entiende. */
// 1.5.35: la web guarda algunas horas (paradas) en milisegundos: «1795967211000» se veía tal cual
fun instante(iso: String): Instant? = if (iso.isBlank()) null else if (iso.all { it.isDigit() } && iso.length in 10..13) (if (iso.length == 13) Instant.ofEpochMilli(iso.toLong()) else Instant.ofEpochSecond(iso.toLong())) else try { Instant.parse(iso) } catch (e: Exception) {
    try { java.time.OffsetDateTime.parse(iso).toInstant() } catch (e2: Exception) { null }
}

/**
 * Fecha y hora LOCALES de un ISO (antes se mostraba la hora UTC: 03:06 en vez de 22:06 del día anterior en Colombia).
 * Hoy: solo la hora; otro día: «28 nov 10:06 p. m.» o «28 nov 22:06».
 */
fun fechaHora(iso: String, ctx: Context? = null, conFecha: Boolean = true): String {
    val i = instante(iso) ?: return iso.take(16).replace('T', ' ')
    val loc = Locale.getDefault(); val z = i.atZone(Pref.zona)
    val h = DateTimeFormatter.ofPattern(if (usa24(ctx)) "HH:mm" else "h:mm a", loc).format(z)
    val hoy = java.time.LocalDate.now(Pref.zona) == z.toLocalDate()
    return if (!conFecha || hoy) h else DateTimeFormatter.ofPattern("d MMM", loc).format(z).replace(".", "") + " " + h
}

/** Minutos desde un ISO o desde una marca en milisegundos. */
fun minutosDesde(ms: Long): Long = if (ms <= 0) -1 else (System.currentTimeMillis() - ms) / 60000
