package com.custodiapp.campo.data

import android.content.Context
import org.json.JSONObject
import java.io.File

/**
 * 1.5.29: registro de cierres. Si la app se cierra por un error, se guarda el detalle (versión, teléfono, Android, pantalla y la pila)
 * en el teléfono; al volver a abrirla se manda al servidor (bitácora de auditoría, «app_fallo») y queda para «Enviar informe de fallo».
 * Antes los errores se perdían (la cámara que no abría, editar que cerraba la app).
 */
object Fallos {
    private var dir: File? = null
    fun instalar(ctx: Context) {
        dir = File(ctx.filesDir, "fallos").apply { mkdirs() }
        val previo = Thread.getDefaultUncaughtExceptionHandler()
        Thread.setDefaultUncaughtExceptionHandler { hilo, e ->
            try { guardar(e, "cierre") } catch (x: Throwable) {}
            previo?.uncaughtException(hilo, e)
        }
    }
    /** Guarda un error (también los atrapados que no deberían pasar). */
    fun guardar(e: Throwable, tipo: String = "error") {
        val d = dir ?: return
        val pila = android.util.Log.getStackTraceString(e).lines().take(40).joinToString("\n")
        val j = JSONObject().put("t", java.time.Instant.now().toString()).put("tipo", tipo).put("version", com.custodiapp.campo.BuildConfig.VERSION_NAME)
            .put("android", android.os.Build.VERSION.RELEASE).put("telefono", android.os.Build.MANUFACTURER + " " + android.os.Build.MODEL)
            .put("mensaje", (e.javaClass.simpleName + ": " + (e.message ?: "")).take(300)).put("pila", pila)
        File(d, "f" + System.currentTimeMillis() + ".json").writeText(j.toString())
        d.listFiles()?.sortedByDescending { it.name }?.drop(20)?.forEach { it.delete() } // se guardan los 20 más recientes
    }
    fun pendientes(): List<File> = dir?.listFiles()?.filter { it.name.endsWith(".json") }?.sortedBy { it.name } ?: emptyList()
    /** Texto legible de los últimos fallos (para compartir). */
    fun informe(): String = (dir?.listFiles()?.sortedBy { it.name } ?: emptyList()).takeLast(5).joinToString("\n\n———\n\n") { f -> try { val j = JSONObject(f.readText())
        "${j.optString("t")} · ${j.optString("tipo")} · v${j.optString("version")} · ${j.optString("telefono")} · Android ${j.optString("android")}\n${j.optString("mensaje")}\n${j.optString("pila")}" } catch (e: Exception) { "" } }
    /** Manda al servidor los fallos guardados; los que el servidor recibe se marcan como enviados (se renombran). */
    suspend fun enviar(api: Api) { pendientes().forEach { f -> try { api.post("app_fallo", JSONObject(f.readText())); f.renameTo(File(f.parentFile, f.name.removeSuffix(".json") + ".enviado")) } catch (e: Exception) { return } } }
}
