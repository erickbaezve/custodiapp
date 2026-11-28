package com.custodiapp.campo.data

import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import org.json.JSONObject
import java.io.ByteArrayOutputStream
import java.io.IOException
import java.net.HttpURLConnection
import java.net.URL
import java.util.UUID

/** Error del servidor (HTTP ≠ 200) o de red ([sinRed]). [codigo] = campo «error» de la respuesta (captcha, licencia…). */
class ErrorApi(val status: Int, val codigo: String?, mensaje: String, val sinRed: Boolean = false) : Exception(mensaje)

/**
 * Cliente de la API de Custodiapp (la misma de la app web, ver docs/NATIVO-API.md).
 * Guarda el token nuevo cuando el servidor lo rota (cabecera X-RCC-Token).
 */
class Api(private val store: Almacen) {
    private fun url(r: String) = store.servidor.trimEnd('/') + "/api/index.php?r=" + r

    private fun abrir(u: String, metodo: String, timeoutMs: Int): HttpURLConnection =
        (URL(u).openConnection() as HttpURLConnection).apply {
            requestMethod = metodo; connectTimeout = 15000; readTimeout = timeoutMs; useCaches = false
            setRequestProperty("Accept", "application/json")
            setRequestProperty("X-RCC-App", "1")
            store.token.takeIf { it.isNotEmpty() }?.let { setRequestProperty("Authorization", "Bearer $it"); setRequestProperty("X-RCC-Rota", "1") }
        }

    private fun leer(c: HttpURLConnection): JSONObject {
        val code = try { c.responseCode } catch (e: IOException) { throw ErrorApi(-1, null, "sin red", sinRed = true) }
        c.getHeaderField("X-RCC-Token")?.let { nt -> if (Regex("^[0-9a-f]{64}$").matches(nt) && store.token.isNotEmpty() && nt != store.token) store.token = nt }
        val txt = (if (code in 200..299) c.inputStream else c.errorStream)?.bufferedReader()?.use { it.readText() } ?: ""
        val j = try { JSONObject(txt.ifBlank { "{}" }) } catch (e: Exception) { JSONObject() }
        if (code !in 200..299) throw ErrorApi(code, j.optString("error").ifEmpty { null }, j.optString("mensaje").ifEmpty { "Error $code" })
        return j
    }

    suspend fun get(r: String): JSONObject = withContext(Dispatchers.IO) {
        try { leer(abrir(url(r), "GET", 30000)) } catch (e: IOException) { throw ErrorApi(-1, null, "sin red", sinRed = true) }
    }

    suspend fun post(r: String, cuerpo: JSONObject = JSONObject(), timeoutMs: Int = 45000): JSONObject = withContext(Dispatchers.IO) {
        try {
            val c = abrir(url(r), "POST", timeoutMs)
            c.doOutput = true; c.setRequestProperty("Content-Type", "application/json; charset=utf-8")
            c.outputStream.use { it.write(cuerpo.toString().toByteArray()) }
            leer(c)
        } catch (e: IOException) { throw ErrorApi(-1, null, "sin red", sinRed = true) }
    }

    /** Sube una foto o la firma (multipart). El servidor la comprime, le quita los datos ocultos y la sella. */
    suspend fun subirFoto(id: String, carpeta: String, bytes: ByteArray, mime: String, sello: JSONObject?): JSONObject = withContext(Dispatchers.IO) {
        try {
            val b = "----rcc" + UUID.randomUUID().toString().replace("-", "")
            val c = abrir(url("foto_subir"), "POST", 120000)
            c.doOutput = true; c.setRequestProperty("Content-Type", "multipart/form-data; boundary=$b")
            val o = ByteArrayOutputStream()
            fun campo(n: String, v: String) { o.write("--$b\r\nContent-Disposition: form-data; name=\"$n\"\r\n\r\n$v\r\n".toByteArray()) }
            campo("id", id); campo("carpeta", carpeta); sello?.let { campo("sello", it.toString()) }
            o.write("--$b\r\nContent-Disposition: form-data; name=\"archivo\"; filename=\"$id.${when { mime == "image/png" -> "png"; mime.startsWith("audio/") -> "m4a"; else -> "jpg" }}\"\r\nContent-Type: $mime\r\n\r\n".toByteArray())
            o.write(bytes); o.write("\r\n--$b--\r\n".toByteArray())
            c.setFixedLengthStreamingMode(o.size())
            c.outputStream.use { o.writeTo(it) }
            leer(c)
        } catch (e: IOException) { throw ErrorApi(-1, null, "sin red", sinRed = true) }
    }

    /** Descarga una foto o nota de voz del servidor (r=foto, con la sesión). */
    suspend fun bajar(id: String): ByteArray = withContext(Dispatchers.IO) {
        try {
            val c = abrir(url("foto&id=") + java.net.URLEncoder.encode(id, "UTF-8"), "GET", 60000); c.setRequestProperty("Accept", "*/*")
            if (c.responseCode != 200) throw ErrorApi(c.responseCode, null, "Error " + c.responseCode)
            c.inputStream.use { it.readBytes() }
        } catch (e: IOException) { throw ErrorApi(-1, null, "sin red", sinRed = true) }
    }

    /** Punto GPS al url que dio r=gps_app. Devuelve las cabeceras que importan: detener y configuración. */
    fun enviarPunto(u: String, punto: JSONObject): Triple<Int, Boolean, String?> = try {
        val c = (URL(u).openConnection() as HttpURLConnection).apply {
            requestMethod = "POST"; connectTimeout = 15000; readTimeout = 20000; doOutput = true
            setRequestProperty("Content-Type", "application/json")
        }
        c.outputStream.use { it.write(punto.toString().toByteArray()) }
        val code = c.responseCode
        (if (code in 200..299) c.inputStream else c.errorStream)?.close()
        Triple(code, c.getHeaderField("X-RCC-Detener") == "1", c.getHeaderField("X-RCC-Cfg"))
    } catch (e: IOException) { Triple(-1, false, null) }
}
