package com.custodiapp.campo.data

import org.json.JSONArray
import org.json.JSONObject
import kotlin.math.atan2
import kotlin.math.cos
import kotlin.math.sin
import kotlin.math.sqrt

/**
 * 1.3.2: navegación dentro de la app (pedido del dueño: «nada de Waze o Google Maps: que se queden en la app»).
 * La ruta la calcula el servidor (r=nav_ruta, la misma de la web: OSRM, ruta más corta por carretera, pasos con maniobra).
 */
data class Paso(val tipo: String, val mod: String, val salida: Int?, val calle: String, val ref: String, val dist: Int, val lat: Double, val lon: Double)
data class Ruta(val dist: Int, val dur: Int, val puntos: List<Pair<Double, Double>>, val pasos: List<Paso>)

fun rutaDe(j: JSONObject): Ruta {
    val P = j.optJSONArray("puntos") ?: JSONArray(); val S = j.optJSONArray("pasos") ?: JSONArray()
    return Ruta(j.optInt("dist"), j.optInt("dur"),
        (0 until P.length()).mapNotNull { P.optJSONArray(it)?.let { p -> p.optDouble(0) to p.optDouble(1) } },
        (0 until S.length()).mapNotNull { S.optJSONObject(it) }.map { s ->
            val en = s.optJSONArray("en") ?: JSONArray()
            Paso(s.optString("tipo"), s.optString("mod").ifEmpty { "straight" }, if (s.isNull("salida")) null else s.optInt("salida"), s.optString("calle"), s.optString("ref"), s.optInt("dist"), en.optDouble(0), en.optDouble(1))
        })
}

/** Distancia en metros (haversine). */
fun metros(a: Pair<Double, Double>, b: Pair<Double, Double>): Double {
    val r = 6371000.0; val dLa = Math.toRadians(b.first - a.first); val dLo = Math.toRadians(b.second - a.second)
    val h = sin(dLa / 2) * sin(dLa / 2) + cos(Math.toRadians(a.first)) * cos(Math.toRadians(b.first)) * sin(dLo / 2) * sin(dLo / 2)
    return 2 * r * atan2(sqrt(h), sqrt(1 - h))
}

/** Distancia del punto a la ruta (al vértice más cercano; suficiente con las rutas densas de OSRM). */
fun fueraDeRuta(pos: Pair<Double, Double>, r: Ruta): Double = r.puntos.minOfOrNull { metros(pos, it) } ?: 0.0

/** Siguiente maniobra: la primera cuyo punto aún no se alcanzó (a más de 25 m) siguiendo el orden de la ruta. */
fun pasoActual(pos: Pair<Double, Double>, r: Ruta, desde: Int): Int {
    var i = desde.coerceIn(0, (r.pasos.size - 1).coerceAtLeast(0))
    while (i < r.pasos.lastIndex && metros(pos, r.pasos[i].lat to r.pasos[i].lon) < 25) i++
    return i
}

/** Clave del texto de la maniobra (los textos van en es/en/pt en strings.xml), como navTexto() de la web. */
fun claveManiobra(p: Paso): String {
    val t = p.tipo; val m = p.mod
    return when {
        t == "depart" -> "nav_inicie"
        t == "arrive" -> if ("right" in m) "nav_llego_der" else if ("left" in m) "nav_llego_izq" else "nav_llego"
        t == "roundabout" || t == "rotary" -> if (p.salida != null) "nav_rotonda_salida" else "nav_rotonda"
        t == "exit roundabout" || t == "exit rotary" -> "nav_salga_rotonda"
        t == "fork" -> if ("right" in m) "nav_mantengase_der" else if ("left" in m) "nav_mantengase_izq" else "nav_straight"
        t == "merge" -> "nav_incorporese"
        t == "on ramp" -> "nav_rampa"
        t == "off ramp" -> if ("left" in m) "nav_salida_izq" else "nav_salida_der"
        (t == "continue" || t == "new name") && m == "straight" -> "nav_continue"
        else -> when (m) { "uturn" -> "nav_uturn"; "sharp right" -> "nav_sharp_right"; "right" -> "nav_right"; "slight right" -> "nav_slight_right"
            "slight left" -> "nav_slight_left"; "left" -> "nav_left"; "sharp left" -> "nav_sharp_left"; else -> "nav_straight" }
    }
}

/** Ángulo de la flecha de la maniobra (como navIco de la web). */
fun giroManiobra(p: Paso): Float = when (p.mod) { "uturn" -> 180f; "sharp right" -> 135f; "right" -> 90f; "slight right" -> 45f; "slight left" -> -45f; "left" -> -90f; "sharp left" -> -135f; else -> 0f }

fun distTxt(m: Double): String = if (m >= 1000) String.format(java.util.Locale.getDefault(), "%.1f km", m / 1000) else "${(m / 10).toInt() * 10} m"

/** 1.5.2: rumbo (grados desde el norte, 0–360) de a hacia b: para orientar el mapa según la vía. */
fun rumbo(a: Pair<Double, Double>, b: Pair<Double, Double>): Float {
    val f1 = Math.toRadians(a.first); val f2 = Math.toRadians(b.first); val dl = Math.toRadians(b.second - a.second)
    val y = sin(dl) * cos(f2); val x = cos(f1) * sin(f2) - sin(f1) * cos(f2) * cos(dl)
    return ((Math.toDegrees(atan2(y, x)) + 360) % 360).toFloat()
}
/** Rumbo de la vía en la posición: hacia un punto de la ruta unos 40 m más adelante del más cercano. */
fun rumboVia(pos: Pair<Double, Double>, r: Ruta): Float? {
    if (r.puntos.size < 2) return null
    val i = r.puntos.indices.minByOrNull { metros(pos, r.puntos[it]) } ?: return null
    var j = i; while (j < r.puntos.lastIndex && metros(r.puntos[i], r.puntos[j]) < 40) j++
    return if (j == i) null else rumbo(r.puntos[i], r.puntos[j])
}


/** 1.5.18: ruta por carretera que pasa por todos los puntos (OSRM, como osrmRuta de la web). Se guarda en memoria; null si no responde. */
object RutasOsrm {
    private val cache = java.util.concurrent.ConcurrentHashMap<String, List<Pair<Double, Double>>>()
    suspend fun ruta(pts: List<Pair<Double, Double>>): List<Pair<Double, Double>>? = kotlinx.coroutines.withContext(kotlinx.coroutines.Dispatchers.IO) {
        if (pts.size < 2) return@withContext null
        val k = pts.joinToString(";") { "%.5f,%.5f".format(java.util.Locale.US, it.second, it.first) }
        cache[k]?.let { return@withContext it }
        try {
            val c = java.net.URL("https://router.project-osrm.org/route/v1/driving/$k?overview=full&geometries=geojson").openConnection() as java.net.HttpURLConnection
            c.connectTimeout = 12000; c.readTimeout = 20000; c.setRequestProperty("User-Agent", "Custodiapp")
            if (c.responseCode != 200) return@withContext null
            val j = org.json.JSONObject(c.inputStream.bufferedReader().readText())
            val a = j.optJSONArray("routes")?.optJSONObject(0)?.optJSONObject("geometry")?.optJSONArray("coordinates") ?: return@withContext null
            val L = (0 until a.length()).map { val p = a.getJSONArray(it); p.getDouble(1) to p.getDouble(0) }
            if (L.size >= 2) cache[k] = L; L
        } catch (x: Exception) { null }
    }
}
