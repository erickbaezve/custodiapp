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
    /** 1.3.0: membresía de la empresa vencida o suspendida (el servidor responde 402 «licencia»): el aviso para mostrar. */
    val licencia: String = "",
)

/**
 * Corazón de la app: sesión, sincronización cada 20 s (igual que rcc-offline.js), cola de fotos y reportes sin internet.
 * Las fotos suben primero (de a 3) y un reporte que nombra una foto que aún no subió espera en la cola.
 */
object Campo {
    lateinit var almacen: Almacen; lateinit var api: Api
    private var appCtx: Context? = null
    private val alcance = CoroutineScope(SupervisorJob() + Dispatchers.IO)
    private val mutex = Mutex(); private var lazo: Job? = null
    private val _estado = MutableStateFlow(Estado())
    val estado: StateFlow<Estado> = _estado

    fun iniciar(ctx: Context) {
        if (::almacen.isInitialized) return
        appCtx = ctx.applicationContext; almacen = Almacen(ctx.applicationContext); api = Api(almacen)
        publicar()
        if (almacen.token.isNotEmpty()) arrancar()
    }

    private fun publicar(enLinea: Boolean = _estado.value.enLinea, vencida: Boolean = false, licencia: String = "") {
        _estado.value = Estado(almacen.docs(), enLinea, almacen.cola().length(), almacen.token.isNotEmpty(), vencida, System.nanoTime(), licencia)
    }

    fun perfil(): JSONObject = almacen.docs().optJSONObject("perfiles/" + almacen.uid) ?: JSONObject()
    fun marca(): JSONObject = almacen.docs().optJSONObject("config/general")?.optJSONObject("marca") ?: JSONObject()

    fun arrancar() {
        lazo?.cancel()
        lazo = alcance.launch { try { Fallos.enviar(api) } catch (e: Exception) {}; registrarAvisos(); while (isActive) { sincronizar(); delay(20_000) } } // 1.5.29: los fallos guardados van al servidor
    }
    fun pronto() { alcance.launch { sincronizar() } }
    /** 1.5.29: registra el teléfono para los avisos al instante (Firebase), si la empresa lo configuró. */
    suspend fun registrarAvisos() { val c = appCtx ?: return; try { AvisosFcm.registrar(c, api) } catch (e: Exception) {} }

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
    suspend fun pasoIngreso(doc: String, captcha: String): JSONObject = api.post("login_paso", JSONObject().put("usuario", doc).put("captcha", captcha))

    /** 1.4.0: ingreso universal. El servidor decide en el paso 1: con «escolta» sigue el custodio o chofer (documento); si no, es un usuario
     *  (coordinador, operador o visitante) que entra con su código de verificación (correo, SMS, WhatsApp, Telegram o app de códigos). */
    /** 1.4.0: la sala aprueba o no envía un reporte del custodio (mismo camino que Telegram en el servidor: copia al servicio, correo y aviso). */
    suspend fun resolverPropuesta(path: String, aprobar: Boolean, motivo: String = "", cambios: JSONObject? = null): JSONObject {
        val r = nuevo404 { api.post("propuesta_resolver", JSONObject().put("path", path).put("aprobar", aprobar).put("motivo", motivo).apply { cambios?.let { put("cambios", it) } }) }; pronto(); return r
    }
    /** 1.5.7: funciones de la sala que llegaron con el servidor 1.9.96–1.9.98: si el servidor es más viejo responde 404; se explica qué hacer. */
    private inline fun <T> nuevo404(f: () -> T): T = try { f() } catch (x: ErrorApi) {
        if (x.status == 404) throw ErrorApi(404, x.codigo, appCtx?.getString(com.custodiapp.campo.R.string.servidor_viejo) ?: (x.message ?: "404")) else throw x }
    /** 1.5.8: corregir un reporte pendiente (r=propuesta_editar; custodio el suyo, sala cualquiera). */
    suspend fun editarPropuesta(path: String, cambios: JSONObject): JSONObject { val r = nuevo404 { api.post("propuesta_editar", JSONObject().put("path", path).put("cambios", cambios)) }; pronto(); return r }
    /** 1.5.17: suspender o cancelar el servicio (r=servicio_cerrar): último reporte al cliente y pasa al historial. */
    /** 1.9.107: correos que se dieron de baja (correo en minúsculas → {t, reactivado}) y reactivar uno que la sala vuelve a agregar a sabiendas. */
    suspend fun bajasCorreo(): Map<String, JSONObject> { val a = api.get("correos_baja").optJSONArray("bajas") ?: return emptyMap()
        return (0 until a.length()).mapNotNull { a.optJSONObject(it) }.associateBy { it.optString("correo").lowercase() } }
    suspend fun reactivarCorreo(c: String) { try { api.post("correos_baja", JSONObject().put("accion", "reactivar").put("correo", c.trim().lowercase())) } catch (e: Exception) {} }
    /** 1.9.106: token del enlace público del servicio (lo crea el servidor si aún no tiene), para el informe y el cumplido. */
    suspend fun enlaceServicio(sid: String): String = api.post("enlace_servicio", JSONObject().put("servicioId", sid)).optString("token")
    suspend fun cerrarServicio(sid: String, tipo: String, motivo: String): JSONObject { val r = nuevo404 { api.post("servicio_cerrar", JSONObject().put("servicioId", sid).put("tipo", tipo).put("motivo", motivo)) }; pronto(); return r }
    /** 1.5.17: minuta de turno del operador (igual que la web): entrada o salida con sus campos; el coordinador la ve en «Minutas». */
    fun minuta(entrada: Boolean, campos: JSONObject) {
        val t = ahoraIso(); val docs = almacen.docs()
        val activos = docs.keys().asSequence().filter { Regex("^servicios/[^/]+$").matches(it) }.count { docs.optJSONObject(it)?.optString("estado") != "entregado" }
        encolarDoc("set", "minutas/" + nuevoId(), JSONObject().put("uid", almacen.uid).put("nombre", almacen.nombre).put("tipo", if (entrada) "inicio" else "entrega").put("t", t)
            .put("campos", campos).put("activos", activos).put("leida", false).put("inicioTurno", if (entrada) t else docs.optJSONObject("turno/actual")?.optString("desde").orEmpty()))
        encolarDoc("set", "turno/actual", if (entrada) JSONObject().put("uid", almacen.uid).put("nombre", almacen.nombre).put("desde", t) else JSONObject().put("uid", "").put("nombre", "").put("desde", ""))
    }
    /** 1.5.19: mensaje en el chat de administración (chatsadm, como enviarChatAdm de la web). */
    fun enviarChatAdm(clave: String, texto: String, audio: String = "", nombreOtro: String = "") {
        val t = ahoraIso(); val txt = texto.trim(); if (clave.isEmpty() || (txt.isEmpty() && audio.isEmpty())) return
        val coord = almacen.rol == "admin"
        encolarDoc("set", "chatsadm/$clave/msgs/" + nuevoId(), JSONObject().put("t", t).put("de", if (coord) "adm" else "op").put("nombre", almacen.nombre).put("texto", txt).put("audio", audio))
        val cur = almacen.docs().optJSONObject("chatsadm/$clave") ?: JSONObject(); val kp = clave.split("__")
        val idx = JSONObject(cur.toString()).put("ultimo", t).put("ultimoTexto", txt.ifEmpty { "Nota de voz" }.take(80)).put("de", if (coord) "adm" else "op").put("op", kp[0])
        if (kp.size > 1) idx.put("adm", kp[1])
        if (coord) idx.put("adminNombre", almacen.nombre).put("noLeidoOp", cur.optInt("noLeidoOp", 0) + 1).put("nombre", cur.optString("nombre").ifBlank { nombreOtro })
        else idx.put("nombre", almacen.nombre).put("adminNombre", cur.optString("adminNombre").ifBlank { nombreOtro }).put("noLeidoAdm", cur.optInt("noLeidoAdm", 0) + 1)
        encolarDoc("set", "chatsadm/$clave", idx)
    }
    fun enviarNotaAdm(clave: String, bytes: ByteArray) { if (bytes.size >= 800) enviarChatAdm(clave, "", encolarFoto(bytes, "chat", "audio/mp4", null)) }
    fun chatAdmLeido(clave: String) { val cur = almacen.docs().optJSONObject("chatsadm/$clave") ?: return; val k = if (almacen.rol == "admin") "noLeidoAdm" else "noLeidoOp"
        if (cur.optInt(k, 0) > 0) encolarDoc("set", "chatsadm/$clave", JSONObject(cur.toString()).put(k, 0)) }
    fun esSala(): Boolean = almacen.rol in setOf("admin", "operador", "visitante")

    /** Paso 2: sin código pide que se envíe uno; con código entra. Devuelve la respuesta (requiere_codigo o token). */
    suspend fun ingresar(doc: String, tipo: String, paso: String, codigo: String = "", metodo: String = "", passkey: JSONObject? = null, directo: Boolean = false): JSONObject {
        val b = JSONObject().put("cedula", doc).put("tipo", tipo).put("usuario", doc).put("paso", paso)
        if (codigo.isNotEmpty()) b.put("codigo", codigo); if (metodo.isNotEmpty()) b.put("metodo", metodo)
        passkey?.let { b.put("passkey", it) }; if (directo) b.put("pk_directo", true) // 1.5.34: passkey también para custodios y choferes
        val r = api.post("login_escolta", b)
        return tomarSesion(r)
    }

    /** 1.4.0: ingreso de un usuario de la sala (coordinador, operador o visitante): mismo paso 1, después `login` con su código. */
    suspend fun ingresarUsuario(usuario: String, paso: String, codigo: String = "", metodo: String = "", passkey: JSONObject? = null, directo: Boolean = false): JSONObject {
        val b = JSONObject().put("usuario", usuario).put("paso", paso)
        if (codigo.isNotEmpty()) b.put("codigo", codigo); if (metodo.isNotEmpty()) b.put("metodo", metodo)
        passkey?.let { b.put("passkey", it) }; if (directo) b.put("pk_directo", true) // 1.5.23: passkey dentro de la app
        if (almacen.dispositivo.isNotEmpty()) b.put("dispositivo", almacen.dispositivo)
        val r = api.post("login", b)
        r.optString("dispositivo").takeIf { it.isNotEmpty() }?.let { almacen.dispositivo = it }
        return tomarSesion(r)
    }

    /** 1.5.23: seguridad de la cuenta de la sala (métodos de verificación y passkeys registradas). */
    suspend fun seguridad(): JSONObject = api.get("dos_pasos")
    /** 1.5.24: recorrido real del servicio (GPS de los equipos o, si no hay, los reportes), como el mapa del correo. Solo coordinador y operador. */
    suspend fun recorrido(sid: String): List<Pair<Double, Double>> { val a = api.get("servicio_recorrido&sid=" + java.net.URLEncoder.encode(sid, "UTF-8")).optJSONArray("puntos") ?: return emptyList()
        return (0 until a.length()).mapNotNull { i -> a.optJSONArray(i)?.let { p -> if (p.length() >= 2) p.optDouble(0) to p.optDouble(1) else null } } }
    suspend fun passkeyOpciones(): JSONObject = api.post("dos_pasos", JSONObject().put("accion", "passkey_opciones"))
    suspend fun passkeyRegistrar(r: JSONObject, nombre: String): JSONObject = api.post("dos_pasos", JSONObject(r.toString()).put("accion", "passkey_registrar").put("nombre", nombre))

    private fun tomarSesion(r: JSONObject): JSONObject {
        if (r.optString("token").isNotEmpty()) {
            almacen.token = r.getString("token")
            r.optJSONObject("usuario")?.let { almacen.uid = it.optString("id"); almacen.nombre = it.optString("nombre"); almacen.rol = it.optString("rol", "escolta") }
            almacen.cursor = 0; publicar(); arrancar()
        }
        return r
    }

    suspend fun salir() {
        lazo?.cancel(); try { api.post("logout") } catch (e: ErrorApi) {}
        appCtx?.let { AvisosFcm.olvidar(it) }; almacen.cerrarSesion(); Pref.ponerBloqueo(false); publicar() // 1.5.10: la huella es de cada usuario: al salir se apaga y el que entre la activa la suya
    }

    /* ---------------- cola ---------------- */
    fun encolarDoc(k: String, path: String, data: JSONObject) {
        almacen.encolar(JSONObject().put("id", nuevoId()).put("k", k).put("path", path).put("data", data).put("t", System.currentTimeMillis()))
        // se ve en el teléfono enseguida, aunque no haya señal
        val d = almacen.docs(); val prev = d.optJSONObject(path)
        d.put(path, if (k == "update" && prev != null) JSONObject(prev.toString()).also { m -> data.keys().forEach { m.put(it, data.get(it)) } } else data)
        almacen.guardarDocs(d); publicar(); pronto()
    }

    /** 1.5.24: elimina el servicio y sus reportes (como delSrv de la web; el servidor revisa el permiso «eliminar»). */
    fun eliminarServicio(id: String) {
        val d = almacen.docs()
        d.keys().asSequence().filter { it.startsWith("servicios/$id/reportes/") }.toList().forEach { p -> almacen.encolar(JSONObject().put("id", nuevoId()).put("k", "delete").put("path", p).put("data", JSONObject()).put("t", System.currentTimeMillis())); d.remove(p) }
        almacen.encolar(JSONObject().put("id", nuevoId()).put("k", "delete").put("path", "servicios/$id").put("data", JSONObject()).put("t", System.currentTimeMillis())); d.remove("servicios/$id")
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
    fun enviarReporte(s: Servicio, b: Borrador, entrega: Boolean, convoy: List<Servicio> = emptyList()) {
        val uid = almacen.uid; val nom = perfil().optString("nombre").ifEmpty { almacen.nombre }; val t = ahoraIso()
        encolarDoc("set", "propuestas/$uid", JSONObject().put("nombre", nom).put("escoltaId", perfil().optString("escoltaId")).put("t", t))
        // 1.3.0: «Reporte para todo el convoy»: el mismo reporte para cada camión, con el mismo grupo (la sala lo aprueba de una vez).
        // La entrega nunca va al convoy: cada camión tiene su firma y sus precintos.
        val otros = if (entrega) emptyList() else convoy.filter { it.id != s.id }
        val grupo = if (otros.isNotEmpty()) "cv" + System.currentTimeMillis().toString(36) else ""
        (listOf(s) + otros).forEach { x -> val o = armarPropuesta(x, b, entrega, uid, nom, t)
            if (grupo.isNotEmpty()) o.put("convoyGrupo", grupo).put("convoy", s.convoy)
            encolarDoc("set", "propuestas/$uid/items/" + nuevoId(), o) }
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
            r.optJSONArray("resultados")?.let { a -> for (i in 0 until a.length()) { val x = a.getJSONObject(i); if (!x.optBoolean("retry")) ok += x.optString("id")
                // 1.5.38: si el servidor no aceptó el reporte (p. ej. «ya hay un Reanudar marcha de esta parada esperando aprobación»), se le dice a la persona
                if (!x.optBoolean("ok", true) && !x.optBoolean("retry") && x.optString("error").isNotBlank()) appCtx?.let { c -> try { Vigia.notificar(c, 7300 + i, c.getString(com.custodiapp.campo.R.string.reporte_no_aceptado), x.optString("error")) } catch (e: Exception) {} } } }
            if (ok.isNotEmpty()) almacen.quitarDeCola(ok)
            // 3) documentos: el custodio recibe siempre su conjunto completo
            val docs = r.optJSONArray("docs") ?: JSONArray()
            if (r.optBoolean("completo") || docs.length() > 0) {
                val antes = almacen.docs(); val primera = almacen.cursor == 0L
                val d = if (r.optBoolean("completo")) JSONObject() else almacen.docs()
                for (i in 0 until docs.length()) { val x = docs.getJSONObject(i); if (x.optInt("del") == 1) d.remove(x.getString("p")) else d.put(x.getString("p"), x.opt("d")) }
                // lo que aún está en la cola sigue viéndose (el servidor todavía no lo tiene)
                val c2 = almacen.cola(); for (i in 0 until c2.length()) { val o = c2.getJSONObject(i); if (o.optString("k") in listOf("set", "update")) d.put(o.getString("path"), o.get("data")) }
                almacen.guardarDocs(d)
                // 1.4.0: avisos en el teléfono (reporte aprobado o no enviado, mensaje de la sala); no en la primera carga ni para la sala
                if (!primera && !esSala()) appCtx?.let { c -> try { Vigia.avisarCambios(c, antes, d, almacen.uid) } catch (x: Exception) {} }
                // 1.5.0: la sala (coordinador u operador) recibe avisos de reportes por aprobar, mensajes y cambios de datos
                if (!primera && almacen.rol in setOf("admin", "operador")) appCtx?.let { c -> try { Vigia.avisarSala(c, antes, d) } catch (x: Exception) {} }
            }
            almacen.cursor = r.optLong("cursor", almacen.cursor)
            publicar(enLinea = true)
        } catch (e: ErrorApi) {
            if (e.status == 401) { lazo?.cancel(); almacen.cerrarSesion(); publicar(enLinea = true, vencida = true) }
            // membresía vencida: no se cierra la sesión ni se borra nada; lo registrado queda en el teléfono hasta que la empresa renueve
            else if (e.status == 402 && e.codigo == "licencia") publicar(enLinea = true, licencia = e.message.orEmpty())
            else publicar(enLinea = !e.sinRed)
        }
    }

    /* ---------------- chat con la sala (mismo formato que la web) ---------------- */
    fun enviarChat(texto: String, audio: String = "") {
        val uid = almacen.uid; val cid = chatId(perfil(), uid); val t = ahoraIso(); val txt = texto.trim(); if (txt.isEmpty() && audio.isEmpty()) return
        encolarDoc("set", "chats/$cid/msgs/" + nuevoId(), JSONObject().put("t", t).put("de", "escolta").put("nombre", "").put("texto", txt).put("audio", audio))
        val cur = almacen.docs().optJSONObject("chats/$cid") ?: JSONObject()
        encolarDoc("set", "chats/$cid", JSONObject(cur.toString()).put("ultimo", t).put("ultimoTexto", txt.ifEmpty { "Nota de voz" }.take(80)).put("de", "escolta")
            .put("nombre", perfil().optString("nombre").ifEmpty { almacen.nombre }).put("noLeidoSala", cur.optInt("noLeidoSala", 0) + 1))
    }
    /* ---------------- 1.5.0: sala de control en la app (coordinador y operador) ---------------- */
    /** Mensaje de la sala a un custodio o chofer (mismo formato que la web: el índice suma «no leído» para el custodio). */
    fun enviarChatSala(cid: String, texto: String, audio: String = "") {
        val t = ahoraIso(); val txt = texto.trim(); if (cid.isEmpty() || (txt.isEmpty() && audio.isEmpty())) return
        encolarDoc("set", "chats/$cid/msgs/" + nuevoId(), JSONObject().put("t", t).put("de", "sala").put("nombre", almacen.nombre).put("texto", txt).put("audio", audio))
        val cur = almacen.docs().optJSONObject("chats/$cid") ?: JSONObject()
        encolarDoc("set", "chats/$cid", JSONObject(cur.toString()).put("ultimo", t).put("ultimoTexto", txt.ifEmpty { "Nota de voz" }.take(80)).put("de", "sala")
            .put("operador", almacen.nombre).put("noLeidoEsc", cur.optInt("noLeidoEsc", 0) + 1))
    }
    /** 1.5.3: nota de voz de la sala (igual que la del custodio: el audio sube primero). */
    fun enviarNotaSala(cid: String, bytes: ByteArray) { if (bytes.size < 800) return; enviarChatSala(cid, "", encolarFoto(bytes, "chat", "audio/mp4", null)) }
    fun chatLeidoSala(cid: String) {
        val cur = almacen.docs().optJSONObject("chats/$cid") ?: return
        if (cur.optInt("noLeidoSala", 0) > 0) encolarDoc("set", "chats/$cid", JSONObject(cur.toString()).put("noLeidoSala", 0))
    }
    /** Reporte de la sala: sale directo al cliente (servidor r=reporte_sala, mismo camino que Telegram). */
    suspend fun reporteSala(sid: String, ubicacion: String, coords: String, estado: String, novedadTipo: String, novedad: String, recibe: String = "", recibeDoc: String = "", fotos: List<String> = emptyList(), parada: JSONObject? = null): JSONObject {
        val r = nuevo404 { api.post("reporte_sala", JSONObject().put("servicioId", sid).put("ubicacion", ubicacion).put("coords", coords).put("estado", estado).put("novedadTipo", novedadTipo).put("novedad", novedad).put("recibeNombre", recibe).put("recibeDoc", recibeDoc).put("fotos", org.json.JSONArray(fotos)).apply { parada?.let { put("parada", it) } }) }; pronto(); return r
    }
    /** 1.5.1: ¿puede crear y cambiar custodios, choferes y camiones? Coordinador siempre; operador si tiene el permiso «registros». */
    /** 1.5.39: permiso del operador (crearSrv, eliminar, aprobar, registros, flota); el coordinador puede todo, el visitante nada. */
    fun puede(k: String): Boolean = when (almacen.rol) { "admin" -> true; "operador" -> almacen.docs().optJSONObject("perfiles/" + almacen.uid)?.optJSONObject("permisos")?.optBoolean(k, true) != false; else -> false }
    fun puedeRegistros(): Boolean = when (almacen.rol) { "admin" -> true; "operador" -> almacen.docs().optJSONObject("perfiles/" + almacen.uid)?.optJSONObject("permisos")?.optBoolean("registros", true) != false; else -> false }
    /** Guarda un custodio, chofer o camión (como la web: nuevo con «creado»; existente, solo los campos cambiados). Devuelve el id. */
    fun guardarRegistro(col: String, id: String?, cuerpo: JSONObject): String {
        val t = ahoraIso(); cuerpo.put("actualizado", t)
        val nid = id ?: nuevoId()
        if (id == null) encolarDoc("set", "$col/$nid", cuerpo.put("creado", t).put("creadoPor", almacen.uid)) else encolarDoc("update", "$col/$nid", cuerpo)
        pronto(); return nid
    }
    /** 1.5.3: cambios de la sala al servicio (datos, destinatarios, contacto para visitantes); van por la cola como en la web. */
    fun actualizarServicio(sid: String, cambios: JSONObject) { encolarDoc("update", "servicios/$sid", cambios); pronto() }
    /** 1.5.3: aviso de vía (igual que saveAviso de la web): queda en el servicio y le llega al custodio por el chat. */
    fun avisoVia(L: List<Servicio>, texto: String, lugar: String, nivel: String): Int {
        val av = JSONObject().put("t", ahoraIso()).put("texto", texto.trim().take(500)).put("lugar", lugar.trim()).put("nivel", nivel).put("por", almacen.nombre)
        L.forEach { x ->
            val A = org.json.JSONArray(); val v = x.d.optJSONArray("avisos") ?: org.json.JSONArray()
            (maxOf(0, v.length() - 19) until v.length()).forEach { A.put(v.opt(it)) }; A.put(av)
            encolarDoc("update", "servicios/${x.id}", JSONObject().put("avisos", A))
            val e = x.d.optJSONObject("escolta"); val cid = e?.optString("escId").orEmpty()
            if (cid.isNotEmpty() && !x.d.optBoolean("sinEscolta")) enviarChatSala(cid, "⚠ AVISO DE VÍA" + (if (lugar.isNotBlank()) " (" + lugar.trim() + ")" else "") + ": " + texto.trim())
        }
        pronto(); return L.size
    }
    /** 1.5.36: corregir (texto != null) o quitar (texto == null) un aviso de vía; al corregir, el custodio recibe el texto nuevo por el chat. */
    fun avisoCambiar(s: Servicio, t: String, texto: String?, lugar: String = "", nivel: String = "prec") {
        val v = s.d.optJSONArray("avisos") ?: org.json.JSONArray(); val A = org.json.JSONArray()
        for (i in 0 until v.length()) { val a = v.optJSONObject(i) ?: continue
            if (a.optString("t") != t) { A.put(a); continue }
            if (texto != null) A.put(JSONObject(a.toString()).put("texto", texto.trim().take(500)).put("lugar", lugar.trim()).put("nivel", nivel).put("editado", ahoraIso()).put("editadoPor", almacen.nombre)) }
        encolarDoc("update", "servicios/${s.id}", JSONObject().put("avisos", A))
        val cid = s.d.optJSONObject("escolta")?.optString("escId").orEmpty()
        if (texto != null && cid.isNotEmpty() && !s.d.optBoolean("sinEscolta")) enviarChatSala(cid, "⚠ AVISO DE VÍA (corregido)" + (if (lugar.isNotBlank()) " (" + lugar.trim() + ")" else "") + ": " + texto.trim())
        pronto()
    }
    /** Acceso a la app para un custodio o chofer (entra con su documento): r=escolta_habilitar, el mismo de la web. */
    suspend fun habilitarAcceso(escoltaId: String, x: JSONObject, chofer: Boolean): JSONObject = api.post("escolta_habilitar", JSONObject().put("rol", "escolta").put("escoltaId", escoltaId)
        .put("nombre", x.optString("nombre")).put("documento", x.optString("cedula")).put("docTipo", x.optString("docTipo")).put("tel", x.optString("tel")).put("correo", x.optString("correo"))
        .put("telegram", x.optString("telegram")).put("empresa", x.optString("empresa")).put("chofer", chofer))

    /** «Cambios de datos por aprobar» (Mis datos de custodios y choferes): r=ficha_resolver. */
    suspend fun resolverFicha(uid: String, aprobar: Boolean, motivo: String = ""): JSONObject {
        val r = api.post("ficha_resolver", JSONObject().put("uid", uid).put("aprobar", aprobar).put("motivo", motivo)); pronto(); return r
    }

    /** 1.3.0: nota de voz (AAC en MP4, como la web en iPhone): el audio sube primero y el mensaje sale cuando ya está en el servidor. */
    fun enviarNota(bytes: ByteArray) { if (bytes.size < 800) return; enviarChat("", encolarFoto(bytes, "chat", "audio/mp4", null)) }
    /** Archivo del servidor (foto o nota de voz) para verlo o escucharlo; queda en caché. */
    suspend fun archivo(id: String, cache: java.io.File): java.io.File {
        fotoLocal(id)?.let { return it }
        val f = java.io.File(cache, "a_$id"); if (f.exists() && f.length() > 0) return f
        f.writeBytes(api.bajar(id)); return f
    }

    /* ---------------- 1.3.0: mis datos (la sala aprueba los cambios de la ficha) ---------------- */
    suspend fun fichaMia(): JSONObject = api.post("ficha_mia")
    /** 1.4.0: la ficha para el aviso de documentos por vencer (se pide una vez cada 6 horas; sin red, la última conocida). */
    private var fichaGuardada: Pair<Long, JSONObject>? = null
    suspend fun fichaParaAvisos(): JSONObject? {
        if (almacen.servidor.isEmpty() || almacen.token.isEmpty() || esSala()) return null
        fichaGuardada?.let { (t, f) -> if (System.currentTimeMillis() - t < 6 * 3600_000L) return f }
        return try { fichaMia().also { fichaGuardada = System.currentTimeMillis() to it } } catch (e: Exception) { fichaGuardada?.second }
    }
    suspend fun fichaSolicitar(campos: JSONObject, nota: String): JSONObject = api.post("ficha_solicitar", JSONObject().put("campos", campos).put("nota", nota))
    /** Foto de la ficha: sube enseguida (la solicitud la nombra). Devuelve su id. */
    suspend fun subirFotoFicha(bytes: ByteArray, carpeta: String): String { val id = nuevoId(); api.subirFoto(id, carpeta, bytes, "image/jpeg", null); return id }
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
