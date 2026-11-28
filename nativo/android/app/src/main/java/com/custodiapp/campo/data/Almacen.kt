package com.custodiapp.campo.data

import android.content.Context
import org.json.JSONArray
import org.json.JSONObject
import java.io.File

/**
 * Lo que la app guarda en el teléfono: servidor, sesión, documentos recibidos (para trabajar sin internet) y la cola de envíos.
 * La cola sobrevive a cerrar la app o apagar el teléfono; cada foto pendiente queda como archivo en files/fotos/.
 */
class Almacen(ctx: Context) {
    private val p = ctx.getSharedPreferences("campo", Context.MODE_PRIVATE)
    private val dir = ctx.filesDir
    val fotosDir = File(dir, "fotos").apply { mkdirs() }

    var servidor: String get() = p.getString("servidor", "") ?: ""; set(v) { p.edit().putString("servidor", v).apply() }
    var token: String get() = p.getString("token", "") ?: ""; set(v) { p.edit().putString("token", v).apply() }
    var uid: String get() = p.getString("uid", "") ?: ""; set(v) { p.edit().putString("uid", v).apply() }
    var nombre: String get() = p.getString("nombre", "") ?: ""; set(v) { p.edit().putString("nombre", v).apply() }
    var cursor: Long get() = p.getLong("cursor", 0); set(v) { p.edit().putLong("cursor", v).apply() }
    var gps: String get() = p.getString("gps", "") ?: ""; set(v) { p.edit().putString("gps", v).apply() } // {imei, clave, url, segundos}
    /** 1.4.0: rol de la sesión (escolta = custodio o chofer; admin = coordinador; operador; visitante). Vacío = escolta (sesiones viejas). */
    var rol: String get() = p.getString("rol", "") ?: ""; set(v) { p.edit().putString("rol", v).apply() }
    /** 1.4.0: equipo de confianza del usuario (lo da el servidor tras verificar el código): la próxima vez no pide código. Sobrevive al cerrar sesión. */
    var dispositivo: String get() = p.getString("disp", "") ?: ""; set(v) { p.edit().putString("disp", v).apply() }
    var ultimaPos: String get() = p.getString("ult_pos", "") ?: ""; set(v) { p.edit().putString("ult_pos", v).apply() }

    @Synchronized fun docs(): JSONObject = leerJson("docs.json")
    @Synchronized fun guardarDocs(d: JSONObject) = escribir("docs.json", d.toString())
    @Synchronized fun cola(): JSONArray = try { JSONArray(File(dir, "cola.json").takeIf { it.exists() }?.readText() ?: "[]") } catch (e: Exception) { JSONArray() }
    @Synchronized fun guardarCola(a: JSONArray) = escribir("cola.json", a.toString())
    @Synchronized fun encolar(op: JSONObject) { val a = cola(); a.put(op); guardarCola(a) }
    @Synchronized fun quitarDeCola(ids: Set<String>) {
        val a = cola(); val b = JSONArray()
        for (i in 0 until a.length()) { val o = a.getJSONObject(i); if (o.optString("id") !in ids) b.put(o) else if (o.optString("k") == "foto") File(fotosDir, o.optString("fid") + ".img").delete() }
        guardarCola(b)
    }

    private fun leerJson(n: String) = try { JSONObject(File(dir, n).takeIf { it.exists() }?.readText() ?: "{}") } catch (e: Exception) { JSONObject() }
    private fun escribir(n: String, s: String) { val t = File(dir, "$n.tmp"); t.writeText(s); t.renameTo(File(dir, n)) }

    /** Cerrar sesión: se borra todo menos el servidor (se pide una sola vez). */
    fun cerrarSesion() {
        val srv = servidor; val disp = dispositivo; p.edit().clear().apply(); servidor = srv; dispositivo = disp
        File(dir, "docs.json").delete(); File(dir, "cola.json").delete(); fotosDir.listFiles()?.forEach { it.delete() }
    }
}
