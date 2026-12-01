package com.custodiapp.campo.data

import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import org.json.JSONObject

/**
 * 1.5.34: paradas en el orden del recorrido (como la web, pmOrdenar): cada parada se ubica sobre la línea de la ruta
 * de origen a destino; si aún no hay ruta, por distancia al origen. Las paradas sin coordenadas quedan al final, en su orden.
 * Devuelve los índices en el orden nuevo.
 */
fun ordenParadas(origen: Pair<Double, Double>?, linea: List<Pair<Double, Double>>?, pts: List<Pair<Double, Double>?>): List<Int> {
    val paso = if (linea.isNullOrEmpty()) 1 else maxOf(1, linea.size / 400)
    fun pos(p: Pair<Double, Double>?): Double = when {
        p == null -> Double.MAX_VALUE
        !linea.isNullOrEmpty() -> { var bi = 0; var bd = Double.MAX_VALUE; var k = 0; while (k < linea.size) { val d = metros(p, linea[k]); if (d < bd) { bd = d; bi = k }; k += paso }; bi.toDouble() }
        origen != null -> metros(origen, p)
        else -> 0.0
    }
    return pts.indices.sortedWith(compareBy({ pos(pts[it]) }, { it }))
}

/** Ruta por carretera que pasa por los puntos (OSRM público, como la web). null si no hay señal o el servicio no responde. */
suspend fun rutaPorPuntos(pts: List<Pair<Double, Double>>): List<Pair<Double, Double>>? = if (pts.size < 2) null else withContext(Dispatchers.IO) {
    try {
        val u = java.net.URL("https://router.project-osrm.org/route/v1/driving/" + pts.joinToString(";") { "${it.second},${it.first}" } + "?overview=full&geometries=geojson")
        val c = (u.openConnection() as java.net.HttpURLConnection).apply { connectTimeout = 8000; readTimeout = 12000; setRequestProperty("User-Agent", "Custodiapp") }
        val j = JSONObject(c.inputStream.bufferedReader().use { it.readText() })
        val g = j.optJSONArray("routes")?.optJSONObject(0)?.optJSONObject("geometry")?.optJSONArray("coordinates") ?: return@withContext null
        (0 until g.length()).mapNotNull { g.optJSONArray(it)?.let { p -> p.optDouble(1) to p.optDouble(0) } }
    } catch (e: Exception) { null }
}


/** 1.5.38: ¿el texto es solo coordenadas («7.661782,-72.596685»)? */
fun pareceCoords(t: String) = Regex("^\\s*-?\\d{1,3}\\.\\d+\\s*,\\s*-?\\d{1,3}\\.\\d+\\s*$").matches(t)
/**
 * 1.5.38: nombre del lugar sin internet: la parada programada del servicio o el punto del catálogo (o ciudad) a menos de 300 m.
 * Igual que el servidor (lugar_punto): primero lo que la empresa ya nombró.
 */
fun lugarCercano(docs: JSONObject, s: Servicio?, lat: Double, lon: Double, radioM: Double = 300.0): String? {
    val L = mutableListOf<Pair<String, Pair<Double, Double>>>()
    s?.d?.optJSONArray("paradasP")?.let { a -> for (i in 0 until a.length()) a.optJSONObject(i)?.let { p -> val c = parCoords(p.optString("coords")); val n = p.optString("nombre", p.optString("n")); if (c != null && n.isNotBlank()) L += n to c } }
    val cat = docs.optJSONObject("catalogo/general")
    for (k in listOf("puntos", "ciudades")) { val a = cat?.optJSONArray(k) ?: continue
        for (i in 0 until a.length()) a.optJSONObject(i)?.let { p -> val c = parCoords(p.optString("coords")); val n = p.optString("nombre"); if (c != null && n.isNotBlank()) L += n to c } }
    return L.map { it.first to metros(lat to lon, it.second) }.filter { it.second <= radioM }.minByOrNull { it.second }?.first
}

/** 1.5.40: distancia (km) y tiempo (horas) por carretera entre dos puntos (OSRM, como la web: distance/1000 y duration/3600). null sin señal. */
suspend fun rutaDatos(a: Pair<Double, Double>, b: Pair<Double, Double>): Pair<Double, Double>? = withContext(Dispatchers.IO) {
    try {
        val u = java.net.URL("https://router.project-osrm.org/route/v1/driving/${a.second},${a.first};${b.second},${b.first}?overview=false")
        val c = (u.openConnection() as java.net.HttpURLConnection).apply { connectTimeout = 8000; readTimeout = 12000; setRequestProperty("User-Agent", "Custodiapp") }
        val r = JSONObject(c.inputStream.bufferedReader().use { it.readText() }).optJSONArray("routes")?.optJSONObject(0) ?: return@withContext null
        r.optDouble("distance") / 1000 to r.optDouble("duration") / 3600
    } catch (e: Exception) { null }
}
/** Km y horas como texto para el formulario: «18», «120»; «0.5», «4.2» (un decimal, con punto como la web). */
fun kmTxt(km: Double) = if (km < 10) String.format(java.util.Locale.US, "%.1f", km) else Math.round(km).toString()
fun horasTxt(h: Double) = String.format(java.util.Locale.US, "%.1f", maxOf(h, 0.1))
