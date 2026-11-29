package com.custodiapp.campo.data

import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import org.json.JSONArray
import org.json.JSONObject
import java.net.HttpURLConnection
import java.net.URL
import java.net.URLEncoder

/** 1.5.25: buscar lugares y nombrar un punto del mapa con Nominatim (OpenStreetMap), el mismo servicio que usa la web. */
object Geocodificar {
    data class Lugar(val nombre: String, val coords: String)
    private fun leer(u: String): String { val c = URL(u).openConnection() as HttpURLConnection
        c.setRequestProperty("User-Agent", "Custodiapp/" + com.custodiapp.campo.BuildConfig.VERSION_NAME + " (Android)"); c.connectTimeout = 10000; c.readTimeout = 15000
        return c.inputStream.bufferedReader().use { it.readText() } }
    private fun idioma() = java.util.Locale.getDefault().language.let { if (it in listOf("en", "pt")) it else "es" }

    suspend fun buscar(q: String): List<Lugar> = withContext(Dispatchers.IO) { try {
        val a = JSONArray(leer("https://nominatim.openstreetmap.org/search?format=json&limit=6&accept-language=" + idioma() + "&q=" + URLEncoder.encode(q, "UTF-8")))
        (0 until a.length()).mapNotNull { a.optJSONObject(it) }.map { Lugar(corto(it.optString("display_name")), "%.6f,%.6f".format(java.util.Locale.US, it.optDouble("lat"), it.optDouble("lon"))) }
    } catch (e: Exception) { emptyList() } }

    suspend fun nombre(lat: Double, lon: Double): String = withContext(Dispatchers.IO) { try {
        corto(JSONObject(leer("https://nominatim.openstreetmap.org/reverse?format=json&zoom=18&accept-language=" + idioma() + "&lat=$lat&lon=$lon")).optString("display_name"))
    } catch (e: Exception) { "" } }

    /** «Calle 1, Barrio, Ciudad, Estado, 5001, País» → las 3 primeras partes (como la web). */
    fun corto(n: String) = n.split(",").map { it.trim() }.filter { it.isNotEmpty() && !it.all { c -> c.isDigit() } }.take(3).joinToString(", ")
}
