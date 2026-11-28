package com.custodiapp.campo.data

import android.content.Context
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.async
import kotlinx.coroutines.awaitAll
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock
import org.json.JSONArray
import org.json.JSONObject
import java.io.File

/** Estado que ve la interfaz. */
data class Estado(
    val docs: JSONObject = JSONObject(), val enLinea: Boolean = true, val pendientes: Int = 0,
    val sesion: Boolean = false, val vencida: Boolean = false, val version: Long = 0,
)

/**
 * Corazón de la app: sesión, sincronización cada 20 s (igual que rcc-offline.js), cola de fotos y reportes sin internet.
 * Las fotos suben primero (de a 3) y un reporte que nombra una foto que aún no subió espera en la cola.
 */
object Campo {
    lateinit var almacen: Almacen; lateinit var api: Api
    private val alcance = CoroutineScope(SupervisorJob() + Dispatchers.IO)
    private val mutex = Mutex(); private var lazo: Job? = null
    private val _estado = MutableStateFlow(Estado())
    val estado: StateFlow<Estado> = _estado

    fun iniciar(ctx: Context) {
        if (::almacen.isInitialized) return
        almacen = Almacen(ctx.applicationContext); api = Api(almacen)
        publicar()
        if (almacen.token.isNotEmpty()) arrancar()
    }

    private fun publicar(enLinea: Boolean = _estado.value.enLinea, vencida: Boolean = false) {
        _estado.value = Estado(almacen.docs(), enLinea, almacen.cola().length(), almacen.token.isNotEmpty(), vencida, System.nanoTime())
    }

    fun perfil(): JSONObject = almacen.docs().optJSONObject("perfiles/" + almacen.uid) ?: JSONObject()
    fun marca(): JSONObject = almacen.docs().optJSONObject("config/general")?.optJSONObject("marca") ?: JSONObject()

    fun arrancar() {
        lazo?.cancel()
        lazo = alcance.launch { while (isActive) { sincronizar(); delay(20_000) } }
    }
    fun pronto() { alcance.launch { sincronizar() } }

    /* ---------------- ingreso ---------------- */
    suspend fun probarServidor(dir: String): Boolean {
        var u = dir.trim().trimEnd('/'); if (u.isEmpty()) return false
        val opciones = if (u.startsWith("http")) listOf(u) else listOf("https://$u", "http://$u")
        for (o in opciones) {
            almacen.servidor = o
            try { val e = api.get("estado"); if (e.has("instalado")) return true } catch (e: ErrorApi) { /* siguiente */ }
        }
        almacen.servidor = ""; return false
    }

    suspend fun captcha(): JSONObject? {
        val e = api.get("estado")
        if (e.optString("recaptcha").isNotEmpty()) return JSONObject().put("recaptcha", e.optString("recaptcha")).put("v", e.optString("recaptcha_v", "v2"))
        if (!e.optBoolean("captcha_propio")) return null
        return api.get("captcha_img")
    }

    /** Paso 1 (usuario + captcha): devuelve el «paso» de un solo uso. */
    suspend fun pasoIngreso(doc: String, captcha: String): String = api.post("login_paso", JSONObject().put("usuario", doc).put("captcha", captcha)).optString("paso")

    /** Paso 2: sin código pide que se envíe uno; con código entra. Devuelve la respuesta (requiere_codigo o token). */
    suspend fun ingresar(doc: String, tipo: String, paso: String, codigo: String = "", metodo: String = ""): JSONObject {
        val b = JSONObject().put("cedula", doc).put("tipo", tipo).put("usuario", doc).put("paso", paso)
        if (codigo.isNotEmpty()) b.put("codigo", codigo); if (metodo.isNotEmpty()) b.put("metodo", metodo)
        val r = api.post("login_escolta", b)
        if (r.optString("token").isNotEmpty()) {
            almacen.token = r.getString("token")
            r.optJSONObject("usuario")?.let { almacen.uid = it.optString("id"); almacen.nombre = it.optString("nombre") }
            almacen.cursor = 0; publicar(); arrancar()
        }
        return r
    }

    suspend fun salir() {
        lazo?.cancel(); try { api.post("logout") } catch (e: ErrorApi) {}
        almacen.cerrarSesion(); publicar()
    }

    /* ---------------- cola ---------------- */
    fun encolarDoc(k: String, path: String, data: JSONObject) {
        almacen.encolar(JSONObject().put("id", nuevoId()).put("k", k).put("path", path).put("data", data).put("t", System.currentTimeMillis()))
        // se ve en el teléfono enseguida, aunque no haya señal
        val d = almacen.docs(); val prev = d.optJSONObject(path)
        d.put(path, if (k == "update" && prev != null) JSONObject(prev.toString()).also { m -> data.keys().forEach { m.put(it, data.get(it)) } } else data)
        almacen.guardarDocs(d); publicar(); pronto()
    }

    /** Guarda la foto (ya comprimida) en el teléfono y la deja en la cola. Devuelve su id. */
    fun encolarFoto(bytes: ByteArray, carpeta: String, mime: String, sello: JSONObject?): String {
        val id = nuevoId(); File(almacen.fotosDir, "$id.img").writeBytes(bytes)
        almacen.encolar(JSONObject().put("id", nuevoId()).put("k", "foto").put("fid", id).put("carpeta", carpeta).put("mime", mime).put("sello", sello ?: JSONObject()))
        publicar(); return id
    }
    fun fotoLocal(id: String): File? = File(almacen.fotosDir, "$id.img").takeIf { it.exists() }

    /** Envía un reporte: propuesta para la sala (la aprueba un operador o el bot). */
    fun enviarReporte(s: Servicio, b: Borrador, entrega: Boolean) {
        val uid = almacen.uid; val nom = perfil().optString("nombre").ifEmpty { almacen.nombre }
        encolarDoc("set", "propuestas/$uid", JSONObject().put("nombre", nom).put("escoltaId", perfil().optString("escoltaId")).put("t", ahoraIso()))
        encolarDoc("set", "propuestas/$uid/items/" + nuevoId(), armarPropuesta(s, b, entrega, uid, nom))
    }

    /* ---------------- sincronización ---------------- */
    suspend fun sincronizar() = mutex.withLock {
        if (almacen.token.isEmpty()) return@withLock
        try {
            val cola = almacen.cola(); val ops = (0 until cola.length()).map { cola.getJSONObject(it) }
            // 1) fotos, de a 3 a la vez
            val pend = mutableSetOf<String>(); val hechas = mutableSetOf<String>()
            ops.filter { it.optString("k") == "foto" }.chunked(3).forEach { grupo ->
                grupo.map { o -> alcance.async {
                    val f = File(almacen.fotosDir, o.optString("fid") + ".img")
                    if (!f.exists()) { synchronized(hechas) { hechas += o.optString("id") }; return@async }
                    try { api.subirFoto(o.optString("fid"), o.optString("carpeta"), f.readBytes(), o.optString("mime", "image/jpeg"), o.optJSONObject("sello")); synchronized(hechas) { hechas += o.optString("id") } }
                    catch (e: ErrorApi) {
                        if (e.status == 401) throw e
                        if (e.status in 400..499 && e.status !in listOf(408, 429)) synchronized(hechas) { hechas += o.optString("id") } // rechazo definitivo: no frena lo demás
                        else synchronized(pend) { pend += o.optString("fid") }
                    }
                } }.awaitAll()
            }
            if (hechas.isNotEmpty()) almacen.quitarDeCola(hechas)
            // 2) cambios (los que nombran una foto pendiente esperan)
            val listos = ops.filter { it.optString("k") != "foto" && pend.none { p -> it.optJSONObject("data")?.toString()?.contains(p) == true } }.take(200)
            val r = api.post("sync", JSONObject().put("cursor", almacen.cursor).put("ops", JSONArray(listos.map { JSONObject().put("id", it.getString("id")).put("k", it.getString("k")).put("path", it.getString("path")).put("data", it.opt("data")).put("t", it.opt("t")) })))
            val ok = mutableSetOf<String>()
            r.optJSONArray("resultados")?.let { a -> for (i in 0 until a.length()) { val x = a.getJSONObject(i); if (!x.optBoolean("retry")) ok += x.optString("id") } }
            if (ok.isNotEmpty()) almacen.quitarDeCola(ok)
            // 3) documentos: el custodio recibe siempre su conjunto completo
            val docs = r.optJSONArray("docs") ?: JSONArray()
            if (r.optBoolean("completo") || docs.length() > 0) {
                val d = if (r.optBoolean("completo")) JSONObject() else almacen.docs()
                for (i in 0 until docs.length()) { val x = docs.getJSONObject(i); if (x.optInt("del") == 1) d.remove(x.getString("p")) else d.put(x.getString("p"), x.opt("d")) }
                // lo que aún está en la cola sigue viéndose (el servidor todavía no lo tiene)
                val c2 = almacen.cola(); for (i in 0 until c2.length()) { val o = c2.getJSONObject(i); if (o.optString("k") in listOf("set", "update")) d.put(o.getString("path"), o.get("data")) }
                almacen.guardarDocs(d)
            }
            almacen.cursor = r.optLong("cursor", almacen.cursor)
            publicar(enLinea = true)
        } catch (e: ErrorApi) {
            if (e.status == 401) { lazo?.cancel(); almacen.cerrarSesion(); publicar(enLinea = true, vencida = true) } else publicar(enLinea = !e.sinRed)
        }
    }

    /* ---------------- chat con la sala (mismo formato que la web) ---------------- */
    fun enviarChat(texto: String) {
        val uid = almacen.uid; val cid = chatId(perfil(), uid); val t = ahoraIso(); val txt = texto.trim(); if (txt.isEmpty()) return
        encolarDoc("set", "chats/$cid/msgs/" + nuevoId(), JSONObject().put("t", t).put("de", "escolta").put("nombre", "").put("texto", txt).put("audio", ""))
        val cur = almacen.docs().optJSONObject("chats/$cid") ?: JSONObject()
        encolarDoc("set", "chats/$cid", JSONObject(cur.toString()).put("ultimo", t).put("ultimoTexto", txt.take(80)).put("de", "escolta")
            .put("nombre", perfil().optString("nombre").ifEmpty { almacen.nombre }).put("noLeidoSala", cur.optInt("noLeidoSala", 0) + 1))
    }
    fun chatLeido() {
        val cid = chatId(perfil(), almacen.uid); val cur = almacen.docs().optJSONObject("chats/$cid") ?: return
        if (cur.optInt("noLeidoEsc", 0) > 0) encolarDoc("set", "chats/$cid", JSONObject(cur.toString()).put("noLeidoEsc", 0))
    }

    /** Escaneo de precinto: si no coincide con el registrado, avisa a la sala con un reporte de novedad (igual que la web). */
    fun verificarPrecinto(s: Servicio, leido: String): Boolean {
        if (precintoCoincide(s, leido)) return true
        val uid = almacen.uid; val nom = perfil().optString("nombre").ifEmpty { almacen.nombre }; val t = ahoraIso()
        encolarDoc("set", "propuestas/$uid", JSONObject().put("nombre", nom).put("escoltaId", perfil().optString("escoltaId")).put("t", t))
        encolarDoc("set", "propuestas/$uid/items/" + nuevoId(), JSONObject().put("servicioId", s.id).put("placa", s.placa).put("numero", s.numero).put("cliente", s.cliente).put("t", t)
            .put("ubicacion", s.ubicacion).put("coords", almacen.ultimaPos).put("estado", "novedad").put("novedadTipo", "Precinto no coincide")
            .put("novedad", "Precinto leído: $leido. Registrado: " + (s.precintos.joinToString(", ").ifEmpty { "sin precinto" }) + ".").put("porId", uid).put("porNombre", nom).put("rev", "pendiente"))
        return false
    }

    suspend fun panico(sid: String): JSONObject = api.post("panico", JSONObject().put("servicioId", sid).put("coords", almacen.ultimaPos), 20000)
}
