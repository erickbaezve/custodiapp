package com.custodiapp.campo.data

import org.json.JSONArray
import org.json.JSONObject
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale
import java.util.TimeZone

/*
 * Reglas del custodio y del chofer, iguales a las de la app web (app/rastreo.html): qué servicios son suyos, qué parada toca,
 * qué exige cada reporte y cómo se arma la propuesta que aprueba la sala. Sin dependencias de Android: se prueban en la JVM.
 */

data class Parada(val i: Int, val nombre: String, val llego: String?, val salio: String?)

data class Servicio(val id: String, val d: JSONObject) {
    val numero get() = d.optString("numero")
    val placa get() = d.optString("placa")
    val cliente get() = d.optString("cliente")
    val origen get() = d.optString("origen")
    val destino get() = d.optString("destino")
    val estado get() = d.optString("estado", "programado").ifEmpty { "programado" }
    val ubicacion get() = d.optString("ubicacion")
    val actualizado get() = d.optString("actualizado")
    /** 1.4.0: iniciado = tiene inicio de ruta y no está «programado» ni «en cargue» (si la sala lo devolvió a cargue, vuelve a pedir «Inicio de ruta»). */
    val enRuta get() = d.optString("inicioRuta").isNotEmpty() && estado !in setOf("entregado", "cargue", "programado")
    val precintos: List<String> get() = lista(d.opt("precintos"))
    fun persona(k: String): String = d.optJSONObject(k)?.optString("nombre").orEmpty()
    fun telefono(k: String): String = d.optJSONObject(k)?.optString("tel").orEmpty()
    val paradas: List<Parada> get() {
        val P = d.optJSONArray("paradasP") ?: JSONArray(); val E = d.optJSONArray("paradasEst") ?: JSONArray()
        return (0 until P.length()).map { i ->
            val p = P.opt(i); val e = E.optJSONObject(i) ?: JSONObject()
            Parada(i, if (p is JSONObject) p.optString("nombre", p.optString("n")) else p?.toString().orEmpty(), e.optString("llego").ifEmpty { null }, e.optString("salio").ifEmpty { null })
        }
    }
}

fun lista(v: Any?): List<String> = when (v) {
    is JSONArray -> (0 until v.length()).map { v.opt(it)?.toString().orEmpty() }.filter { it.isNotBlank() }
    is String -> v.split(',', ';', '\n').map { it.trim() }.filter { it.isNotEmpty() }
    else -> emptyList()
}

fun cedN(c: String) = c.uppercase().replace(Regex("[^0-9A-Z]"), "").replace(Regex("^[A-Z]{1,3}(?=\\d)"), "")

/** Servicios del custodio o chofer (por su escoltaId o su cédula), activos primero. Igual que misServicios() de la web. */
fun misServicios(docs: JSONObject, perfil: JSONObject, todos: Boolean = false): List<Servicio> {
    val id = perfil.optString("escoltaId"); val ced = cedN(perfil.optString("documento")); val ch = perfil.optBoolean("chofer")
    fun es(o: JSONObject?, k: String): Boolean { o ?: return false; return (id.isNotEmpty() && o.optString(k) == id) || (ced.isNotEmpty() && o.optString("cedula").isNotEmpty() && cedN(o.optString("cedula")) == ced) }
    val out = mutableListOf<Servicio>()
    for (p in docs.keys()) {
        val m = Regex("^servicios/([^/]+)$").find(p) ?: continue
        val s = Servicio(m.groupValues[1], docs.optJSONObject(p) ?: continue)
        if (!todos && s.estado == "entregado") continue
        val d = s.d
        if (es(d.optJSONObject("escolta"), "escId") || es(d.optJSONObject("escolta2"), "escId") || (ch && (es(d.optJSONObject("conductor"), "conId") || es(d.optJSONObject("conductor2"), "conId")))) out += s
    }
    val orden = listOf("ruta", "novedad", "detenido", "cargue", "programado", "entregado")
    return out.sortedWith(compareBy({ orden.indexOf(it.estado).let { i -> if (i < 0) 9 else i } }, { it.numero }))
}

fun reportesDe(docs: JSONObject, sid: String): List<JSONObject> =
    docs.keys().asSequence().filter { it.startsWith("servicios/$sid/reportes/") }.mapNotNull { docs.optJSONObject(it) }.sortedByDescending { it.optString("t") }.toList()

/** 1.4.0 (sala): todos los reportes por aprobar de todos los custodios y choferes, el que más espera primero (ruta del documento, datos). */
fun porAprobar(docs: JSONObject): List<Pair<String, JSONObject>> =
    docs.keys().asSequence().filter { it.startsWith("propuestas/") && it.contains("/items/") }.mapNotNull { p -> docs.optJSONObject(p)?.takeIf { it.optString("rev") == "pendiente" }?.let { p to it } }
        .sortedBy { it.second.optString("t") }.toList()

/** 1.4.0 (sala): servicios de la empresa por pestaña: «ruta» = iniciados o en cargue sin entregar; «programados» = sin iniciar. Los que tienen reportes por aprobar, primero. */
fun serviciosSala(docs: JSONObject, pestana: String): List<Servicio> {
    // 1.5.8: entregados, del más reciente al más viejo
    if (pestana == "entregados") return docs.keys().asSequence().filter { it.startsWith("servicios/") && it.count { c -> c == '/' } == 1 }
        .mapNotNull { k -> docs.optJSONObject(k)?.let { Servicio(k.substringAfter('/'), it) } }.filter { it.estado == "entregado" }.sortedByDescending { it.entregadoEn }.toList()
    val pend = porAprobar(docs).map { it.second.optString("servicioId") }.toSet()
    return docs.keys().asSequence().filter { it.startsWith("servicios/") && it.count { c -> c == '/' } == 1 }
        .mapNotNull { k -> docs.optJSONObject(k)?.let { Servicio(k.substringAfter('/'), it) } }
        .filter { s -> s.estado != "entregado" && (if (pestana == "programados") s.inicioRuta.isEmpty() && s.estado == "programado" else s.inicioRuta.isNotEmpty() || s.estado != "programado") }
        .sortedWith(compareBy<Servicio>({ it.id !in pend }, { it.numero })).toList()
}

fun propuestas(docs: JSONObject, uid: String): List<Pair<String, JSONObject>> =
    docs.keys().asSequence().filter { it.startsWith("propuestas/$uid/items/") }.mapNotNull { p -> docs.optJSONObject(p)?.let { p.substringAfterLast('/') to it } }
        .sortedByDescending { it.second.optString("t") }.toList()

/* ---------- paradas (1.9.83–1.9.89 de la web) ---------- */
const val NOV_LLEGA = "Parada autorizada (programada)"
const val NOV_SALE = "Reanuda la marcha tras parada"
val PAR_LL = listOf(NOV_LLEGA, "Parada para descanso", "Parada para comer", "Abastecimiento de combustible", "Pernocta", "Espera de cargue / descargue")

/** La acción que toca: «salio» si están en una parada (llegaron y no salieron); si no, «llego» a la próxima. */
fun paradaProx(s: Servicio): Pair<Int, String>? {
    // 1.5.35: una parada activa (aunque la haya marcado la sala o esté fuera de orden) siempre pide «Reanudar»
    val P = s.paradas
    P.firstOrNull { it.llego != null && it.salio == null }?.let { return it.i to "salio" }
    P.firstOrNull { it.llego == null && !paradaSaltada(P, it.i) }?.let { return it.i to "llego" }
    return null
}
/** 1.5.35: estado de cada parada para la barra: 2 hecha, 1 en parada, 3 quedó atrás sin marcar, 0 pendiente. */
fun estadosParadas(s: Servicio): List<Int> { val P = s.paradas; return P.map { if (it.salio != null) 2 else if (it.llego != null) 1 else if (paradaSaltada(P, it.i)) 3 else 0 } }
/** 1.5.35: la parada activa (llegaron y no salieron), la marque quien la marque. */
fun paradaActiva(s: Servicio): Parada? = s.paradas.firstOrNull { it.llego != null && it.salio == null }
/** 1.5.35: parada que quedó atrás sin marcar (ya se marcó una posterior). */
fun paradaSaltada(P: List<Parada>, i: Int): Boolean = P.getOrNull(i)?.llego == null && P.drop(i + 1).any { it.llego != null }
data class OpcionParada(val valor: String, val accion: String, val i: Int, val nombre: String, val deshabilitada: Boolean = false)
fun paradaOpciones(s: Servicio): List<OpcionParada> = s.paradas.map { p ->
    when {
        p.llego == null -> OpcionParada("llego|${p.i}", "llego", p.i, p.nombre)
        p.salio == null -> OpcionParada("salio|${p.i}", "salio", p.i, p.nombre)
        else -> OpcionParada("", "", p.i, p.nombre, true)
    }
} + OpcionParada("llego|-1", "llego", -1, "")

/* ---------- reporte ---------- */
data class Borrador(
    var ubicacion: String = "", var coords: String = "", var novedadTipo: String = "", var novedad: String = "", var estado: String = "",
    var fotos: MutableList<String> = mutableListOf(), var vel: Int? = null, var parada: OpcionParada? = null, var precintosNuevos: String = "",
    // entrega
    var recibeNombre: String = "", var recibeDocTipo: String = "V", var recibeDoc: String = "", var entregaTipo: String = "completa", var entregaDet: String = "", var firma: String = "",
)

fun estadoDe(novedad: String): String = NOVEDADES.flatMap { it.items }.firstOrNull { it.es == novedad }?.estado.orEmpty()

/** Devuelve la clave del texto de error (nativo/textos.json) o null si el reporte está completo. */
fun validar(b: Borrador, entrega: Boolean): String? {
    if (b.ubicacion.isBlank()) return "err_ubicacion"
    if (!entrega && b.novedadTipo.isBlank()) return "err_novedad"
    if (b.novedadTipo == "Otra novedad" && b.novedad.isBlank()) return "err_otra"
    if (entrega && (b.recibeNombre.isBlank() || b.recibeDoc.isBlank())) return "err_recibe"
    if (entrega && b.entregaTipo in listOf("parcial", "danos") && b.entregaDet.isBlank()) return "err_ent_det" // 1.3.0: sin detalle la sala no sabe qué pasó
    if (entrega && b.firma.isEmpty() && b.fotos.isEmpty()) return "err_firma"
    return null
}

fun ahoraIso(): String = SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ss.SSS'Z'", Locale.US).apply { timeZone = TimeZone.getTimeZone("UTC") }.format(Date())

/** La propuesta que guarda la web (saveProp + repExtras): mismos campos y mismos nombres. */
fun armarPropuesta(s: Servicio, b: Borrador, entrega: Boolean, uid: String, nombre: String, t: String = ahoraIso()): JSONObject {
    val nov = if (entrega) b.novedadTipo.ifBlank { "Llegada a destino" } else b.novedadTipo
    val o = JSONObject()
        .put("servicioId", s.id).put("placa", s.placa).put("numero", s.numero).put("cliente", s.cliente).put("t", t)
        .put("ubicacion", b.ubicacion.trim()).put("coords", b.coords).put("novedadTipo", nov).put("novedad", b.novedad.trim())
        .put("estado", if (entrega) "entregado" else b.estado.ifBlank { estadoDe(nov).ifBlank { s.estado } })
        .put("porId", uid).put("porNombre", nombre).put("rev", "pendiente").put("prueba", false)
    if (b.fotos.isNotEmpty()) o.put("fotos", JSONArray(b.fotos))
    if (b.coords.isNotEmpty()) o.put("fuenteGps", "app")
    b.vel?.takeIf { it in 0..299 }?.let { o.put("vel", it) }
    b.parada?.takeIf { it.valor.isNotEmpty() }?.let { p -> o.put("parada", JSONObject().put("i", p.i).put("a", p.accion).put("n", if (p.i >= 0) p.nombre else b.ubicacion.trim())) }
    val pn = b.precintosNuevos.split(',', ';', '\n').map { it.trim().uppercase() }.filter { it.isNotEmpty() }
    if (pn.isNotEmpty()) o.put("precintosNuevos", JSONArray(pn))
    if (entrega) {
        o.put("recibeNombre", b.recibeNombre.trim()).put("recibeDocTipo", b.recibeDocTipo).put("recibeDoc", b.recibeDoc.trim())
            .put("recibe", b.recibeNombre.trim() + if (b.recibeDoc.isNotBlank()) " · ${b.recibeDocTipo} ${b.recibeDoc.trim()}" else "")
            .put("entregaTipo", if (b.entregaTipo in listOf("parcial", "danos")) b.entregaTipo else "completa")
        if (b.entregaTipo != "completa") o.put("entregaDet", b.entregaDet.trim().take(400))
        if (b.firma.isNotEmpty()) o.put("firma", b.firma)
    }
    return o
}

/** Identificador de foto o de documento: 32 hex (como st.assets.upload y doc() de la web). */
fun nuevoId(): String = java.util.UUID.randomUUID().toString().replace("-", "")

/* ---------- 1.2.0: lo demás del panel web del custodio y chofer ---------- */
val Servicio.marca get() = d.optString("marca")
val Servicio.inicioRuta get() = d.optString("inicioRuta")
val Servicio.tokenPublico get() = d.optString("tokenPublico")
val Servicio.entregadoEn get() = d.optString("entregadoEn").ifEmpty { d.optString("actualizado") }
val Servicio.origenCoords get() = d.optString("origenCoords")
val Servicio.destinoCoords get() = d.optString("destCoords")
/** Operador que monitorea el servicio («Le monitorea» en la web). */
val Servicio.operador: Pair<String, String>? get() = d.optJSONObject("operador")?.let { o -> o.optString("nombre").takeIf { it.isNotBlank() }?.let { it to o.optString("tel") } }
/** Avisos de vía de la sala de las últimas 48 h (los 3 más recientes primero). */
fun Servicio.avisos(ahora: Long = System.currentTimeMillis()): List<JSONObject> {
    val a = d.optJSONArray("avisos") ?: return emptyList()
    return (0 until a.length()).mapNotNull { a.optJSONObject(it) }.filter { x -> val t = parseIso(x.optString("t")); t > 0 && ahora - t < 48 * 3600_000L }.takeLast(3).reversed()
}
fun parseIso(s: String): Long = try { java.time.Instant.parse(s).toEpochMilli() } catch (e: Exception) { 0L }

const val NOV_ESPERA = "En el punto de salida, esperando la carga"
/** En el origen esperando la carga: estado «cargue» o ya mandó ese reporte (y no se lo rechazaron). Igual que la web. */
// 1.5.36: también si otro del mismo servicio (custodio o chofer) ya avisó que está en la salida (el servidor lo deja en «enSalida»):
// antes cada uno veía su propio botón y el chofer decía «Ya estoy en el punto de salida» mientras el custodio decía «Iniciar ruta»
fun enOrigen(s: Servicio, props: List<JSONObject>): Boolean = !s.enRuta &&
    (s.estado == "cargue" || s.d.optJSONObject("enSalida") != null || props.any { it.optString("servicioId") == s.id && it.optString("novedadTipo") == NOV_ESPERA && it.optString("rev") != "rechazado" })
/**
 * 1.3.2, orden de los reportes (pedido del dueño): el primero es «En el punto de salida, esperando la carga»;
 * el segundo, siempre «Inicio de ruta»; después, los reportes normales. Devuelve el modo del formulario.
 */
fun modoReporte(s: Servicio, props: List<JSONObject>): String = when {
    s.enRuta && paradaActiva(s) != null -> "PARADA" // 1.5.35: en una parada, el reporte es «Reanudar marcha»
    s.enRuta || s.estado == "entregado" -> "REPORTE"
    enOrigen(s, props) -> "INICIO"
    else -> "ESPERA"
}
/** Entrega enviada y todavía sin aprobar: el botón de entrega se apaga (como en la web). */
fun entregaPendiente(s: Servicio, props: List<JSONObject>) = props.any { it.optString("servicioId") == s.id && it.optString("estado") == "entregado" && it.optString("rev") == "pendiente" }

fun normPrec(p: String) = p.uppercase().replace(Regex("[^0-9A-Z]"), "")
fun precintoCoincide(s: Servicio, leido: String) = s.precintos.any { normPrec(it) == normPrec(leido) }

/** Entregados del custodio, del más reciente al más viejo, con buscador (guía, placa, cliente, ruta, personas, precintos, fecha). */
fun entregados(docs: JSONObject, perfil: JSONObject, q: String = ""): List<Servicio> {
    val n = q.trim().lowercase()
    return misServicios(docs, perfil, todos = true).filter { it.estado == "entregado" }
        .filter { s -> n.isEmpty() || listOf(s.numero, s.placa, s.marca, s.cliente, s.origen, s.destino, s.persona("conductor"), s.persona("escolta"), s.persona("escolta2"), s.precintos.joinToString(" "), s.d.optString("tokenPublico"), s.entregadoEn.take(10)).any { it.lowercase().contains(n) } }
        .sortedByDescending { it.entregadoEn }
}

/** Enlace del cumplido (pantalla de descarga del enlace público, la misma del correo). Vacío si el servicio aún no tiene enlace. */
fun enlaceCumplido(servidor: String, s: Servicio) = if (s.tokenPublico.isEmpty()) "" else servidor.trimEnd('/') + "/seguimiento.html?t=" + s.tokenPublico + "&imprimir=cumplido"
/** 1.5.22: informe con todas las ubicaciones desde la salida hasta la llegada (el cumplido es otro documento). */
fun enlaceInforme(servidor: String, s: Servicio) = if (s.tokenPublico.isEmpty()) "" else servidor.trimEnd('/') + "/seguimiento.html?t=" + s.tokenPublico + "&imprimir=reporte"
fun enlaceSeguimiento(servidor: String, s: Servicio) = if (s.tokenPublico.isEmpty()) "" else servidor.trimEnd('/') + "/seguimiento.html?t=" + s.tokenPublico

/** Navegación con Google Maps (o la app de mapas): coordenadas si las hay, si no el nombre del lugar. */
fun enlaceNavegar(coords: String, lugar: String): String {
    val c = coords.replace(" ", "")
    return if (Regex("^-?\\d+(\\.\\d+)?,-?\\d+(\\.\\d+)?$").matches(c)) "https://www.google.com/maps/dir/?api=1&destination=$c&travelmode=driving"
    else "https://www.google.com/maps/dir/?api=1&destination=" + java.net.URLEncoder.encode(lugar, "UTF-8") + "&travelmode=driving"
}

/* ---------- chat con la sala ---------- */
/** 1.5.1 (sala): custodios («escoltas»), choferes («conductores») o camiones de la empresa, ordenados por nombre o placa. */
fun registros(docs: JSONObject, col: String): List<Pair<String, JSONObject>> = docs.keys().asSequence().filter { it.startsWith("$col/") && it.count { c -> c == '/' } == 1 }
    .mapNotNull { k -> docs.optJSONObject(k)?.let { k.substringAfter('/') to it } }.sortedBy { (it.second.optString("nombre").ifBlank { it.second.optString("placa") }).lowercase() }.toList()
/** Documento normalizado para comparar (solo letras y números, en mayúscula), como cedN() de la web. */
fun docNorm(s: String) = s.uppercase().filter { it.isLetterOrDigit() }
/** ¿Ya hay otro registro con ese documento (o esa placa)? Devuelve el nombre del que choca. */
fun duplicado(docs: JSONObject, col: String, campo: String, valor: String, exceptoId: String?): String? {
    val v = docNorm(valor); if (v.length < 3) return null
    return registros(docs, col).firstOrNull { (id, x) -> id != exceptoId && docNorm(x.optString(campo)) == v }?.second?.let { it.optString("nombre").ifBlank { it.optString("placa") } }
}
/** Quién tiene acceso a la app (invitación de custodio/chofer con su id de registro). */
fun conAcceso(docs: JSONObject): Set<String> = docs.keys().asSequence().filter { it.startsWith("invitaciones/") }.mapNotNull { docs.optJSONObject(it)?.takeIf { x -> x.optString("rol") == "escolta" }?.optString("escoltaId") }.filter { it.isNotBlank() }.toSet()

/** 1.5.0 (sala): conversaciones con custodios y choferes: primero las no leídas, después la más reciente. */
data class ChatSala(val cid: String, val nombre: String, val ultimo: String, val texto: String, val noLeido: Int)
fun chatsSala(docs: JSONObject): List<ChatSala> = docs.keys().asSequence().filter { it.startsWith("chats/") && it.count { c -> c == '/' } == 1 }
    .mapNotNull { k -> docs.optJSONObject(k)?.let { ChatSala(k.substringAfter('/'), it.optString("nombre").ifBlank { k.substringAfter('/') }, it.optString("ultimo"), it.optString("ultimoTexto"), it.optInt("noLeidoSala", 0)) } }
    .sortedWith(compareByDescending<ChatSala> { it.noLeido > 0 }.thenByDescending { it.ultimo }).toList()
/** 1.5.0 (sala): solicitudes de «Mis datos» pendientes (uid, solicitud). */
fun fichasPendientes(docs: JSONObject): List<Pair<String, JSONObject>> = docs.keys().asSequence().filter { it.startsWith("fichacambios/") }
    .mapNotNull { k -> docs.optJSONObject(k)?.takeIf { it.optString("estado") == "pendiente" }?.let { k.substringAfter('/') to it } }.sortedBy { it.second.optString("t") }.toList()

data class Mensaje(val id: String, val t: String, val deSala: Boolean, val nombre: String, val texto: String, val audio: String = "")
fun chatId(perfil: JSONObject, uid: String) = perfil.optString("escoltaId").ifEmpty { uid }
fun mensajes(docs: JSONObject, cid: String): List<Mensaje> = docs.keys().asSequence().filter { it.startsWith("chats/$cid/msgs/") }.mapNotNull { p ->
    docs.optJSONObject(p)?.let { m -> Mensaje(p.substringAfterLast('/'), m.optString("t"), m.optString("de") != "escolta", m.optString("nombre"), m.optString("texto"), m.optString("audio")) }
}.sortedBy { it.t }.toList()
fun noLeidos(docs: JSONObject, cid: String) = docs.optJSONObject("chats/$cid")?.optInt("noLeidoEsc", 0) ?: 0

/* ---------- 1.2.1: el resto de la tarjeta del servicio de la web ---------- */
val Servicio.origenDir get() = d.optString("origenDir")
val Servicio.destinoDir get() = d.optString("destDir")
val Servicio.destinoExactoCoords get() = if (d.optBoolean("destExacto") || d.optString("destExacto") == "1") d.optString("destCoords") else ""
/** Manifiesto de carga: [descripción, cantidad, unidad, kg]. */
val Servicio.manifiesto: List<List<String>> get() {
    val a = d.optJSONArray("manifiesto") ?: return emptyList()
    return (0 until a.length()).mapNotNull { a.optJSONObject(it) }.map { x -> listOf(x.optString("desc"), x.opt("cant")?.toString().orEmpty().removeSuffix(".0"), x.optString("unidad"), x.opt("peso")?.toString().orEmpty().removeSuffix(".0")) }
}
/** Avance del servicio (0–1): sin iniciar casi vacío; en ruta, inicio + paradas completadas; entregado lleno. */
/** "lat,lon" → par, o null si no es válido. */
fun parCoords(c: String): Pair<Double, Double>? = c.replace(" ", "").split(",").takeIf { it.size == 2 }?.let { (a, b) -> a.toDoubleOrNull()?.let { la -> b.toDoubleOrNull()?.let { lo -> la to lo } } }

/**
 * Avance del camión en la barra del recorrido (1.3.2, pedido del dueño: «si está en cargue, ¿por qué el camión está en la mitad?»).
 * - Sin iniciar ruta (programado o en cargue): al principio.
 * - En ruta con la posición GPS (la del teléfono o la del último reporte) y las coordenadas de salida y entrega:
 *   lo recorrido / (lo recorrido + lo que falta), en línea recta.
 * - Si no hay coordenadas: por las paradas ya hechas (antes, sin paradas, quedaba siempre en la mitad).
 */
fun Servicio.avance(pos: String = ""): Float {
    if (estado == "entregado") return 1f
    if (!enRuta) return 0f
    val P = paradas
    // 1.4.0 (pedido del dueño: «acabo de iniciar y se ve como si estuviera en la parada 3»): con paradas, el camión va por tramos.
    // Las marcas de las paradas están en (i + 1) / (n + 1) de la barra; en una parada (llegó y no salió) el camión queda sobre ella;
    // entre paradas, a un tercio del tramo que está recorriendo. Así nunca se adelanta a una parada que no ha hecho.
    if (P.isNotEmpty()) {
        // 1.5.35: lo hecho cuenta hasta la última parada marcada (las que quedaron atrás sin marcar se dan por pasadas)
        val n = P.size; val ult = P.indexOfLast { it.llego != null }
        val en = P.indexOfFirst { it.llego != null && it.salio == null }
        if (en >= 0) return (en + 1f) / (n + 1f)
        return ((ult + 1 + 0.33f) / (n + 1f)).coerceIn(0.03f, 0.95f)
    }
    // sin paradas: lo recorrido / (lo recorrido + lo que falta), con la posición GPS y las coordenadas de salida y entrega
    val o = parCoords(origenCoords); val dd = parCoords(destinoCoords); val p = parCoords(pos)
    if (o != null && dd != null && p != null) {
        val hecho = metros(o, p); val falta = metros(p, dd)
        if (hecho + falta > 0) return (hecho / (hecho + falta)).toFloat().coerceIn(0.03f, 0.97f)
    }
    return 0.03f
}

/* ---------- 1.2.2: ruta abreviada (como la web: VRS → SAT) ---------- */
/** Abreviatura automática de la web (abrAuto): 3 iniciales, o inicial + 2 letras; sin «de, del, la…». */
fun abrAuto(n: String): String {
    val w = java.text.Normalizer.normalize(n.substringBefore(" ("), java.text.Normalizer.Form.NFD).replace(Regex("\\p{M}"), "").uppercase()
        .replace(Regex("[^A-Z0-9 ]"), " ").split(Regex("\\s+")).filter { it.isNotEmpty() }
    var x = w.filter { !Regex("^(DE|DEL|LA|LAS|LOS|EL|Y|DA|DO|DOS|DAS)$").matches(it) }; if (x.isEmpty()) x = w; if (x.isEmpty()) return ""
    if (x.size >= 3) return x.take(3).joinToString("") { it.take(1) }
    if (x.size == 2) return (x[0].take(1) + x[1].take(2)).take(3)
    val p = x[0]; val c = p.drop(1).replace(Regex("[AEIOU]"), "")
    return (p.take(1) + if (c.length >= 2) c.take(2) else p.drop(1).take(2)).take(3)
}
/** Código de la ciudad, en el orden de la web: tabla del país e IATA, código del catálogo de la empresa, abreviatura automática. */
fun abrevCiudad(c: String, docs: JSONObject): String {
    if (c.isBlank()) return ""
    CODIGOS_CIUDAD[c]?.let { return it }
    val cat = docs.optJSONObject("catalogo/general")?.optJSONArray("ciudades") ?: docs.optJSONObject("config/general")?.optJSONArray("ciudades")
    if (cat != null) for (i in 0 until cat.length()) { val x = cat.optJSONObject(i) ?: continue
        val n = x.optString("nombre") + if (x.optString("estado").isNotEmpty()) " (" + x.optString("estado") + ")" else ""
        if (n == c && x.optString("codigo").isNotBlank()) return x.optString("codigo").uppercase().replace(Regex("[^A-Z0-9]"), "").take(4) }
    return abrAuto(c)
}
fun Servicio.rutaCorta(docs: JSONObject) = abrevCiudad(origen, docs).ifEmpty { "—" } + " → " + abrevCiudad(destino, docs).ifEmpty { "—" }
fun Servicio.rutaLarga() = origen.substringBefore(" (") + " → " + destino.substringBefore(" (")

/* ---------- 1.3.0: convoy (1.9.59 de la web) ---------- */
/** Nombre del convoy del servicio («Convoy Valencia 24-nov»); vacío si sale solo. */
val Servicio.convoy get() = d.optString("convoy").trim()
/** Los camiones del mismo convoy que tiene esta persona y aún no se entregan (incluye el propio), en el orden de la guía. */
fun convoyDe(docs: JSONObject, perfil: JSONObject, s: Servicio): List<Servicio> {
    val c = s.convoy.lowercase(); if (c.isEmpty()) return emptyList()
    return misServicios(docs, perfil).filter { it.convoy.lowercase() == c && it.estado != "entregado" }.sortedBy { it.numero }.takeIf { it.size > 1 } ?: emptyList()
}

/** Tipos de documento de quien recibe (los mismos de la web: TIPOS_DOC). */
val TIPOS_DOC = listOf("V", "E", "CC", "CE", "PA", "PPT", "TI", "RIF", "OT")

/* ---------------- 1.5.3: la sala edita el servicio, sus destinatarios y manda avisos de vía (igual que la web) ---------------- */

/** Destinatarios generales (config/general.destinatarios; los viejos solo tenían «correos»). */
fun destinatariosGenerales(docs: JSONObject): List<JSONObject> {
    val g = docs.optJSONObject("config/general") ?: return emptyList()
    val d = g.optJSONArray("destinatarios")
    if (d != null && d.length() > 0) return (0 until d.length()).mapNotNull { d.optJSONObject(it) }.filter { it.optString("correo").isNotBlank() }
    return lista(g.opt("correos")).map { JSONObject().put("nombre", "").put("correo", it).put("auto", true) }
}
/** Un destinatario general pasado a la lista del servicio (aServicio de la web): canales activos si tiene el dato. */
fun aServicio(x: JSONObject): JSONObject {
    val tg = x.optString("telegram"); val tel = x.optString("tel")
    return JSONObject().put("correo", x.optString("correo").trim().lowercase()).put("nombre", x.optString("nombre")).put("telegram", tg).put("tel", tel)
        .put("activo", !x.optBoolean("baja")).put("mail", x.opt("mail") != false).put("tg", tg.isNotBlank() && x.opt("tg") != false)
        .put("wa", tel.isNotBlank() && x.opt("wa") != false).put("sms", tel.isNotBlank() && x.opt("sms") != false)
}
/** Lista de destinatarios del servicio: la propia (correos) o, si no tiene, los generales automáticos. Segundo valor: true si es propia. */
fun destinatariosServicio(docs: JSONObject, s: Servicio): Pair<List<JSONObject>, Boolean> {
    val a = s.d.optJSONArray("correos")
    if (a != null) return (0 until a.length()).mapNotNull { a.optJSONObject(it) }.filter { it.optString("correo").isNotBlank() } to true
    return destinatariosGenerales(docs).filter { it.optBoolean("auto") }.map { aServicio(it) } to false
}
/** Sugerencias: destinatarios registrados que aún no están en el servicio. */
fun destinatariosSugeridos(docs: JSONObject, L: List<JSONObject>): List<JSONObject> {
    val ya = L.map { it.optString("correo").lowercase() }.toSet()
    return destinatariosGenerales(docs).filter { it.optString("correo").lowercase() !in ya }
}
fun correoValido(c: String) = Regex("^[^@\\s]+@[^@\\s]+\\.[^@\\s]+$").matches(c.trim())
/** Agrega un destinatario (si el correo ya está registrado, completa con sus datos). null si el correo no vale o ya está. */
fun agregarDestinatario(docs: JSONObject, L: List<JSONObject>, correo: String, nombre: String, tg: String, tel: String): List<JSONObject>? {
    val c = correo.trim().lowercase(); if (!correoValido(c) || L.any { it.optString("correo").lowercase() == c }) return null
    val reg = destinatariosGenerales(docs).firstOrNull { it.optString("correo").lowercase() == c } ?: JSONObject()
    val x = JSONObject(reg.toString()).put("correo", c).put("nombre", nombre.trim().ifBlank { reg.optString("nombre") })
        .put("telegram", tg.trim().ifBlank { reg.optString("telegram") }).put("tel", tel.trim().ifBlank { reg.optString("tel") })
    return L + aServicio(x)
}
/** Avisos de vía: el aviso nuevo va al servicio y, si se pide, a los demás en curso con la misma ruta. Devuelve los servicios a avisar. */
fun serviciosParaAviso(docs: JSONObject, s: Servicio, todos: Boolean): List<Servicio> = docs.keys().asSequence()
    .mapNotNull { k -> Regex("^servicios/([^/]+)$").find(k)?.let { Servicio(it.groupValues[1], docs.optJSONObject(k) ?: JSONObject()) } }
    .filter { x -> x.id == s.id || (todos && x.estado != "entregado" && x.origen == s.origen && x.destino == s.destino) }.toList()

/* ---------------- 1.5.3: chat al estilo Telegram ---------------- */

/** Con quién se habla en un chat de la sala: su servicio (el activo más reciente), su papel, teléfono y última ubicación conocida. */
data class InfoChat(val servicio: Servicio?, val rol: String, val tel: String, val coords: String, val ubicacion: String, val t: String)
fun infoChat(docs: JSONObject, cid: String): InfoChat {
    val claves = listOf("escolta" to "escId", "escolta2" to "escId", "conductor" to "conId", "conductor2" to "conId")
    val S = docs.keys().asSequence().mapNotNull { k -> Regex("^servicios/([^/]+)$").find(k)?.let { Servicio(it.groupValues[1], docs.optJSONObject(k) ?: JSONObject()) } }
        .mapNotNull { s -> claves.firstOrNull { (k, id) -> s.d.optJSONObject(k)?.optString(id) == cid }?.let { s to it.first } }.toList()
    val orden = listOf("ruta", "novedad", "detenido", "cargue", "programado", "entregado")
    val (s, k) = S.sortedWith(compareBy<Pair<Servicio, String>> { orden.indexOf(it.first.estado).let { i -> if (i < 0) 9 else i } }.thenByDescending { it.first.actualizado }).firstOrNull()
        ?: return InfoChat(null, "", "", "", "", "")
    val x = s.d.optJSONObject(k) ?: JSONObject()
    return InfoChat(s, if (k.startsWith("escolta")) "custodio" else "chofer", x.optString("tel"), s.d.optString("coords"), s.ubicacion, s.actualizado)
}
/** Cuántos de mis últimos mensajes aún no leyó el otro lado (contador del índice del chat): para las palomitas ✓ / ✓✓. */
fun sinLeerDelOtro(docs: JSONObject, cid: String, soySala: Boolean) = docs.optJSONObject("chats/$cid")?.optInt(if (soySala) "noLeidoEsc" else "noLeidoSala", 0) ?: 0
/** Mensajes con su separador de día (como Telegram): null = el mensaje va sin separador antes. */
fun conSeparadores(M: List<Mensaje>, zona: java.time.ZoneId = java.time.ZoneId.systemDefault()): List<Pair<java.time.LocalDate?, Mensaje>> {
    var antes: java.time.LocalDate? = null
    return M.map { m ->
        val d = try { java.time.Instant.parse(m.t).atZone(zona).toLocalDate() } catch (x: Exception) { null }
        val sep = if (d != null && d != antes) d else null; if (d != null) antes = d; sep to m
    }
}
/** Partes de un mensaje que se pueden tocar: enlaces y coordenadas (abren el mapa). Devuelve (inicio, fin, url). */
fun enlacesDe(t: String): List<Triple<Int, Int, String>> {
    val L = mutableListOf<Triple<Int, Int, String>>()
    Regex("https?://\\S+").findAll(t).forEach { L += Triple(it.range.first, it.range.last + 1, it.value.trimEnd('.', ',', ')')) }
    Regex("(-?\\d{1,2}\\.\\d{3,}),\\s?(-?\\d{1,3}\\.\\d{3,})").findAll(t).forEach { m ->
        if (L.none { m.range.first in it.first until it.second }) L += Triple(m.range.first, m.range.last + 1, "https://www.google.com/maps/search/?api=1&query=" + m.groupValues[1] + "," + m.groupValues[2])
    }
    return L.sortedBy { it.first }
}

/** 1.5.3: paso de la secuencia para la sala (igual que el custodio): mira los reportes de cualquiera del equipo y los ya publicados. */
fun pasoSala(docs: JSONObject, s: Servicio): String {
    val props = docs.keys().asSequence().filter { it.startsWith("propuestas/") && it.contains("/items/") }.mapNotNull { docs.optJSONObject(it) }
        .filter { it.optString("servicioId") == s.id }.toList() + reportesDe(docs, s.id).map { JSONObject(it.toString()).put("servicioId", s.id) }
    return modoReporte(s, props)
}

/* ---------------- 1.5.4: la sala toma la ubicación del custodio o del chofer y crea servicios ---------------- */

/** Última ubicación que mandó una persona del servicio (k = escolta, escolta2, conductor, conductor2) en sus reportes: (ubicación, coords, hora). */
fun ubicacionPersona(docs: JSONObject, s: Servicio, k: String): Triple<String, String, String>? {
    val x = s.d.optJSONObject(k) ?: return null
    val id = x.optString(if (k.startsWith("escolta")) "escId" else "conId"); if (id.isEmpty()) return null
    val uids = docs.keys().asSequence().filter { it.startsWith("perfiles/") && it.count { c -> c == '/' } == 1 }
        .filter { docs.optJSONObject(it)?.optString("escoltaId") == id }.map { it.substringAfter('/') }.toSet()
    return docs.keys().asSequence().filter { p -> uids.any { p.startsWith("propuestas/$it/items/") } }.mapNotNull { docs.optJSONObject(it) }
        .filter { it.optString("servicioId") == s.id && it.optString("coords").contains(",") }.maxByOrNull { it.optString("t") }
        ?.let { Triple(it.optString("ubicacion"), it.optString("coords"), it.optString("t")) }
}

/** Servicio nuevo programado (mismos campos que el formulario de la web). Las personas y el camión salen de los registros. */
fun armarServicio(docs: JSONObject, numero: String, cliente: String, origen: String, destino: String, salidaProg: String, precintos: String,
                  camionId: String?, escoltaId: String?, conductorId: String?, carga: String, obs: String, ahora: String, token: String): JSONObject {
    val o = JSONObject().put("numero", numero.trim()).put("cliente", cliente.trim()).put("origen", origen.trim()).put("destino", destino.trim())
        .put("estado", "programado").put("precintos", JSONArray(lista(precintos))).put("carga", carga.trim()).put("observaciones", obs.trim())
        .put("creado", ahora).put("actualizado", ahora).put("tokenPublico", token)
    if (salidaProg.isNotBlank()) o.put("salidaProg", salidaProg)
    camionId?.let { docs.optJSONObject("camiones/$it") }?.let { c -> o.put("placa", c.optString("placa")).put("marca", c.optString("marca").ifBlank { c.optString("modelo") }).put("camionId", camionId) }
    escoltaId?.let { docs.optJSONObject("escoltas/$it") }?.let { x -> o.put("escolta", JSONObject().put("nombre", x.optString("nombre")).put("escId", escoltaId).put("cedula", x.optString("cedula"))
        .put("tel", x.optString("tel")).put("telegram", x.optString("telegram")).put("vehiculo", x.optString("vehiculo")).put("tipoVeh", x.optString("tipoVeh")).put("armado", x.optBoolean("armado"))) }
        ?: o.put("sinEscolta", true)
    conductorId?.let { docs.optJSONObject("conductores/$it") }?.let { x -> o.put("conductor", JSONObject().put("nombre", x.optString("nombre")).put("conId", conductorId).put("cedula", x.optString("cedula"))
        .put("tel", x.optString("tel")).put("telegram", x.optString("telegram"))) }
    return o
}
/** Lugares ya usados (salidas y destinos de otros servicios) para autocompletar. */
fun lugaresUsados(docs: JSONObject): List<String> = docs.keys().asSequence().filter { Regex("^servicios/[^/]+$").matches(it) }.mapNotNull { docs.optJSONObject(it) }
    .flatMap { sequenceOf(it.optString("origen"), it.optString("destino")) }.filter { it.isNotBlank() }.distinct().sorted().toList()

/* ---------------- 1.5.9: formulario «Nuevo servicio» igual al de la web (guía automática, catálogos, paradas, manifiesto, fotos) ---------------- */

private fun catalogo(docs: JSONObject, k: String): JSONArray? = docs.optJSONObject("catalogo/general")?.optJSONArray(k)?.takeIf { it.length() > 0 } ?: docs.optJSONObject("config/general")?.optJSONArray(k)
private fun objetos(a: JSONArray?): List<JSONObject> = if (a == null) emptyList() else (0 until a.length()).mapNotNull { a.optJSONObject(it) }
/** Clientes registrados (catálogo de la web). */
fun clientesCat(docs: JSONObject): List<String> = objetos(catalogo(docs, "clientes")).map { it.optString("nombre") }.filter { it.isNotBlank() }.distinct().sortedBy { it.lowercase() }
/** Rutas guardadas (habituales). */
data class RutaCat(val origen: String, val destino: String, val km: String, val horas: String)
fun rutasCat(docs: JSONObject): List<RutaCat> = objetos(catalogo(docs, "rutas")).map { RutaCat(it.optString("origen"), it.optString("destino"), it.optString("km"), it.optString("horas")) }.filter { it.origen.isNotBlank() && it.destino.isNotBlank() }
/** Ciudades: las registradas (nombre (estado)) y las ya usadas en servicios. */
fun ciudadesCat(docs: JSONObject): List<String> = (objetos(catalogo(docs, "ciudades")).map { c -> c.optString("nombre") + (if (c.optString("estado").isNotBlank()) " (" + c.optString("estado") + ")" else "") }.filter { it.isNotBlank() } +
    rutasCat(docs).flatMap { listOf(it.origen, it.destino) } + lugaresUsados(docs)).distinct().sortedBy { it.lowercase() }
/** Coordenadas de una ciudad registrada («lat,lon») o "". */
fun coordCiudad(docs: JSONObject, nombre: String): String = objetos(catalogo(docs, "ciudades")).firstOrNull { c ->
    (c.optString("nombre") + (if (c.optString("estado").isNotBlank()) " (" + c.optString("estado") + ")" else "")) == nombre || c.optString("nombre") == nombre.substringBefore(" (") }?.optString("coords")?.replace(" ", "")?.takeIf { parCoords(it) != null }
    ?: COORD_CIUDAD[nombre] ?: COORD_CIUDAD[nombre.substringBefore(" (")] ?: "" // 1.5.18: las ciudades del país (como cityCoord de la web)

/** Abreviatura del cliente (la del catálogo o la automática: iniciales de 3 palabras, sin S.A., C.A., etc.), como abrevCliente() de la web. */
fun abrevCliente(docs: JSONObject, nombre: String): String {
    objetos(catalogo(docs, "clientes")).firstOrNull { docNorm(it.optString("nombre")) == docNorm(nombre) }?.optString("abrev")?.uppercase()?.filter { it.isLetterOrDigit() }?.take(4)?.takeIf { it.isNotEmpty() }?.let { return it }
    val w = java.text.Normalizer.normalize(nombre, java.text.Normalizer.Form.NFD).replace(Regex("\\p{M}"), "").uppercase().replace(Regex("[^A-Z0-9 ]"), " ")
        .split(Regex("\\s+")).filter { it.isNotEmpty() && it !in setOf("SA", "CA", "SAS", "SRL", "LTDA", "CIA", "INC", "LLC", "C", "A", "S") }
    if (w.isEmpty()) return ""
    return if (w.size >= 3) w.take(3).joinToString("") { it.take(1) } else (if (w[0].length >= 3) w[0] else w.joinToString("")).take(3)
}
/** Guía automática: ABREV-AAMMDD-NNN (siguiente número del día), como nuevaGuia() de la web. */
fun nuevaGuia(docs: JSONObject, cliente: String, hoy: java.time.LocalDate = java.time.LocalDate.now()): String {
    val k = hoy.format(java.time.format.DateTimeFormatter.ofPattern("yyMMdd")); val re = Regex("(^|-)$k-(\\d+)$")
    val n = docs.keys().asSequence().filter { Regex("^servicios/[^/]+$").matches(it) }.mapNotNull { re.find(docs.optJSONObject(it)?.optString("numero").orEmpty())?.groupValues?.get(2)?.toIntOrNull() }.maxOrNull() ?: 0
    val a = if (cliente.isBlank()) "" else abrevCliente(docs, cliente)
    return (if (a.isNotEmpty()) "$a-" else "") + k + "-" + (n + 1).toString().padStart(3, '0')
}
data class ItemManifiesto(val desc: String, val cant: String, val unidad: String, val peso: String)
/** Errores antes de guardar (null si está bien): guía repetida o precinto ya asignado. */
fun validarServicio(docs: JSONObject, numero: String, precintos: List<String>, excepto: String = ""): String? {
    docs.keys().asSequence().filter { Regex("^servicios/[^/]+$").matches(it) && it != "servicios/$excepto" }.mapNotNull { docs.optJSONObject(it) }.forEach { o ->
        if (docNorm(o.optString("numero")) == docNorm(numero)) return "guia:" + numero
        val P = lista(o.opt("precintos")).map { docNorm(it) }
        precintos.firstOrNull { docNorm(it) in P }?.let { return "precinto:" + it + ":" + o.optString("numero") }
    }
    return null
}
/** Completa el servicio armado con lo que pone la web: coordenadas, paradas, manifiesto, fotos y destinatarios automáticos. */
fun completarServicio(docs: JSONObject, o: JSONObject, paradas: List<String>, manifiesto: List<ItemManifiesto>, fotos: List<String>, sinPrecinto: Boolean, coordsParadas: List<String> = emptyList()): JSONObject {
    coordCiudad(docs, o.optString("origen")).takeIf { it.isNotEmpty() }?.let { o.put("origenCoords", it) }
    coordCiudad(docs, o.optString("destino")).takeIf { it.isNotEmpty() }?.let { o.put("destCoords", it) }
    // 1.5.25: la parada marcada en el mapa trae sus coordenadas; si no, las de la ciudad (o el texto si son coordenadas)
    o.put("paradasP", JSONArray(paradas.mapIndexed { i, n -> n.trim() to coordsParadas.getOrNull(i).orEmpty().replace(" ", "") }.filter { it.first.isNotEmpty() }.take(20).map { (n, c) ->
        JSONObject().put("n", n).put("min", "").put("coords", c.takeIf { parCoords(it) != null } ?: coordCiudad(docs, n).ifEmpty { if (parCoords(n) != null) n.replace(" ", "") else "" }) }))
    fun num(v: String) = v.replace(",", ".").toDoubleOrNull()
    o.put("manifiesto", JSONArray(manifiesto.filter { it.desc.isNotBlank() }.map { JSONObject().put("desc", it.desc.trim().take(120)).put("cant", num(it.cant) ?: JSONObject.NULL).put("unidad", it.unidad.trim().take(20)).put("peso", num(it.peso) ?: JSONObject.NULL) }))
    o.put("fotosSoporte", JSONArray(fotos)); o.put("sinPrecinto", sinPrecinto); if (sinPrecinto) o.put("precintos", JSONArray())
    o.put("precintosN", JSONArray(lista(o.opt("precintos")).map { docNorm(it) })); o.put("numero", o.optString("numero").uppercase())
    o.put("correos", JSONArray(destinatariosGenerales(docs).filter { it.optBoolean("auto") }.map { aServicio(it) }))
    o.put("ubicacion", "").put("coords", "")
    return o
}

/** 1.5.10: al editar, lo que no se toca del servicio guardado (estado, enlace, destinatarios, ubicación, fechas de creación). */
fun cambiosEdicion(o: JSONObject): JSONObject {
    listOf("estado", "creado", "creadoPor", "tokenPublico", "correos", "ubicacion", "coords").forEach { o.remove(it) }
    return o.put("actualizado", ahoraIso())
}
/** Itinerario: programados por fecha y hora de salida (los sin fecha al final). */
fun itinerario(docs: JSONObject): List<Servicio> = serviciosSala(docs, "programados").sortedWith(compareBy<Servicio> { it.d.optString("salidaProg").ifBlank { "9999" } }.thenBy { it.numero })

/* ---------------- 1.5.17: servicios sin reportar, minutas de turno ---------------- */

/** Servicios en ruta (en ruta, detenido o con novedad) con más de [limite] minutos sin actividad: (servicio, minutos), el más viejo primero. */
fun sinReportar(docs: JSONObject, limite: Long = 60, ahora: java.time.Instant = java.time.Instant.now()): List<Pair<Servicio, Long>> =
    serviciosSala(docs, "ruta").filter { it.estado in setOf("ruta", "detenido", "novedad") }.mapNotNull { s ->
        val ult = listOf(s.d.optString("ultimoRep"), s.actualizado, s.inicioRuta).mapNotNull { t -> try { java.time.Instant.parse(t) } catch (x: Exception) { null } }.maxOrNull() ?: return@mapNotNull null
        val m = java.time.Duration.between(ult, ahora).toMinutes(); if (m >= limite) s to m else null
    }.sortedByDescending { it.second }
/** Minutas de turno (entradas y salidas de los operadores), la más reciente primero. */
fun minutas(docs: JSONObject): List<Pair<String, JSONObject>> = docs.keys().asSequence().filter { Regex("^minutas/[^/]+$").matches(it) }
    .mapNotNull { k -> docs.optJSONObject(k)?.let { k.substringAfter('/') to it } }.sortedByDescending { it.second.optString("t") }.toList()
/** ¿Este operador está en turno? (turno/actual es suyo) */
fun enTurno(docs: JSONObject, uid: String) = docs.optJSONObject("turno/actual")?.optString("uid") == uid

/* ---------------- 1.5.18: posición actual y ruta del servicio como en la web ---------------- */

/** Posición actual del servicio (posActual de la web): el GPS en vivo del custodio o chofer si es más nuevo que el último reporte; si no, la del reporte. (coords, de quién, hora) */
fun posActual(s: Servicio): Triple<String, String, String>? {
    val g = s.d.optJSONObject("gpsVivo"); val gc = g?.optString("coords")?.replace(" ", "")?.takeIf { parCoords(it) != null }
    if (gc != null && (s.actualizado.isBlank() || g.optString("t") >= s.actualizado)) return Triple(gc, g.optString("quien"), g.optString("t"))
    s.d.optString("coords").replace(" ", "").takeIf { parCoords(it) != null }?.let { return Triple(it, "", s.actualizado) }
    return gc?.let { Triple(it, g.optString("quien"), g.optString("t")) }
}
/** Puntos de la ruta planificada: salida, paradas y destino (srvO / paradas / srvD de la web). */
fun puntosRuta(docs: JSONObject, s: Servicio): List<Pair<Double, Double>> {
    val o = parCoords(s.origenCoords) ?: parCoords(coordCiudad(docs, s.origen)); val d = parCoords(s.d.optString("destCoords")) ?: parCoords(coordCiudad(docs, s.destino))
    val P = s.d.optJSONArray("paradasP"); val par = (0 until (P?.length() ?: 0)).mapNotNull { i -> P?.optJSONObject(i)?.let { x -> parCoords(x.optString("coords")) ?: parCoords(coordCiudad(docs, x.optString("n").ifBlank { x.optString("nombre") })) } }
    return if (o != null && d != null) listOf(o) + par + listOf(d) else emptyList()
}

/* ---------------- 1.5.19: chat coordinador ↔ operador (chatsadm, como la web) ---------------- */

/** Clave de cada persona en el chat de administración (miCadId de la web): el «invitado» del perfil o su uid. */
fun cadId(docs: JSONObject, uid: String) = docs.optJSONObject("perfiles/$uid")?.optString("invitado")?.ifBlank { null } ?: uid
/** Hilos de chat con la administración: el coordinador ve los suyos con cada operador; el operador los suyos con cada coordinador. */
data class HiloAdm(val clave: String, val nombre: String, val ultimo: String, val texto: String, val noLeido: Int)
fun hilosAdm(docs: JSONObject, uid: String, coordinador: Boolean): List<HiloAdm> {
    val me = cadId(docs, uid)
    return docs.keys().asSequence().filter { Regex("^chatsadm/[^/]+$").matches(it) }.mapNotNull { k ->
        val key = k.substringAfter('/'); val p = key.split("__"); val x = docs.optJSONObject(k) ?: return@mapNotNull null
        val mio = if (coordinador) (p.size == 1 || p[1] == me) else p[0] == me
        if (!mio) null else HiloAdm(key, if (coordinador) x.optString("nombre").ifBlank { p[0] } else x.optString("adminNombre").ifBlank { "Coordinación" }, x.optString("ultimo"), x.optString("ultimoTexto"), x.optInt(if (coordinador) "noLeidoAdm" else "noLeidoOp", 0))
    }.sortedWith(compareByDescending<HiloAdm> { it.noLeido > 0 }.thenByDescending { it.ultimo }).toList()
}
/** Mensajes de un hilo de administración (de = "adm" coordinador, "op" operador). */
fun mensajesAdm(docs: JSONObject, clave: String): List<Mensaje> = docs.keys().asSequence().filter { it.startsWith("chatsadm/$clave/msgs/") }.mapNotNull { p ->
    docs.optJSONObject(p)?.let { m -> Mensaje(p.substringAfterLast('/'), m.optString("t"), m.optString("de") == "adm", m.optString("nombre"), m.optString("texto"), m.optString("audio")) } }.sortedBy { it.t }.toList()
/** Operadores (para que el coordinador abra un chat) y coordinadores (directorio/admins, para el operador). (clave, nombre) */
fun operadores(docs: JSONObject): List<Pair<String, String>> = docs.keys().asSequence().filter { Regex("^perfiles/[^/]+$").matches(it) }.mapNotNull { k ->
    docs.optJSONObject(k)?.takeIf { it.optString("rol") == "operador" }?.let { (it.optString("invitado").ifBlank { k.substringAfter('/') }) to it.optString("nombre").ifBlank { it.optString("usuario") } } }.sortedBy { it.second.lowercase() }.toList()
fun coordinadores(docs: JSONObject): List<Pair<String, String>> = docs.optJSONObject("directorio/admins")?.optJSONArray("lista")?.let { a ->
    (0 until a.length()).mapNotNull { a.optJSONObject(it) }.map { it.optString("id") to it.optString("nombre") }.filter { it.first.isNotBlank() } } ?: emptyList()

/** 1.5.22: coordenadas «lat,lng» desde lo que pegue la sala: coordenadas sueltas o un enlace de Google Maps (lugar !3d!4d, @lat,lng, q=, query=, ll=, destination=).
 *  null si no se encuentran (p. ej. enlace corto maps.app.goo.gl, que no trae las coordenadas). */
fun coordsDeTexto(texto: String): String? {
    val t = try { java.net.URLDecoder.decode(texto.trim(), "UTF-8") } catch (_: Exception) { texto.trim() }
    val n = "(-?\\d{1,3}(?:\\.\\d+)?)"
    val pats = listOf("!3d$n!4d$n", "[?&](?:q|query|ll|destination|daddr|center)=(?:loc:)?$n\\s*,\\s*$n", "@$n,$n", "^$n\\s*[,;\\s]\\s*$n$", "geo:$n,$n")
    for (p in pats) { val m = Regex(p).find(t) ?: continue
        val la = m.groupValues[1].toDoubleOrNull() ?: continue; val lo = m.groupValues[2].toDoubleOrNull() ?: continue
        if (la in -90.0..90.0 && lo in -180.0..180.0 && !(la == 0.0 && lo == 0.0)) return m.groupValues[1] + "," + m.groupValues[2] }
    return null
}

/* ---------------- 1.5.22: lo que faltaba del formulario de la web (convoy, punto exacto, frecuencia, entrega pactada, 2.º chofer y custodio, mercancía) ---------------- */

data class ExtrasServicio(
    val convoy: String = "", val origenDir: String = "", val origenPt: String = "", val destinoDir: String = "", val destinoPt: String = "",
    val frecuencia: Int = 30, val ventHasta: String = "", val ventDesde: String = "",
    val sinEscolta: Boolean = false, val esc2: String? = null, val con2: String? = null,
    val peso: String = "", val volumen: String = "", val bultos: String = "",
    val hazmat: Boolean = false, val hazmatInfo: String = "", val frio: Boolean = false, val tMin: String = "", val tMax: String = "",
)
/** Frecuencias de reporte de la web (minutos). */
val FRECUENCIAS = listOf(15, 30, 60, 120)
/** Frecuencia por omisión de la empresa (config/general.frecuencia) o 30. */
fun frecuenciaPorOmision(docs: JSONObject): Int = docs.optJSONObject("config/general")?.optInt("frecuencia", 30)?.takeIf { it > 0 } ?: 30

/** Lee los extras de un servicio guardado (para editarlo). */
fun extrasDe(d: JSONObject?, docs: JSONObject): ExtrasServicio = if (d == null) ExtrasServicio(frecuencia = frecuenciaPorOmision(docs)) else ExtrasServicio(
    d.optString("convoy"), d.optString("origenDir"), d.optString("origenCoords").takeIf { it.isNotBlank() && it.replace(" ", "") != coordCiudad(docs, d.optString("origen")) }.orEmpty(),
    d.optString("destDir"), if (d.optBoolean("destExacto")) d.optString("destCoords") else "",
    d.optInt("frecuencia", frecuenciaPorOmision(docs)).takeIf { it > 0 } ?: 30, d.optString("ventHasta"), d.optString("ventDesde"),
    d.optBoolean("sinEscolta"), d.optJSONObject("escolta2")?.optString("escId")?.ifBlank { null }, d.optJSONObject("conductor2")?.optString("conId")?.ifBlank { null },
    d.optString("peso"), d.optString("volumen"), d.optString("bultos"), d.optBoolean("hazmat"), d.optString("hazmatInfo"), d.optBoolean("frio"), d.optString("tMin"), d.optString("tMax"))

/** Pone los extras en el servicio con los mismos nombres que saveSrv() de la web. Va después de completarServicio (el punto exacto gana a la ciudad). */
fun aplicarExtras(docs: JSONObject, o: JSONObject, x: ExtrasServicio): JSONObject {
    fun dec(v: String) = v.trim().replace(",", ".")
    o.put("convoy", x.convoy.trim().replace(Regex("\\s+"), " ").take(40))
    o.put("origenDir", x.origenDir.trim()).put("destDir", x.destinoDir.trim())
    coordsDeTexto(x.origenPt)?.let { o.put("origenCoords", it) }
    val dp = coordsDeTexto(x.destinoPt); if (dp != null) o.put("destCoords", dp); o.put("destExacto", dp != null)
    o.put("frecuencia", x.frecuencia.takeIf { it in FRECUENCIAS } ?: frecuenciaPorOmision(docs))
    o.put("ventHasta", x.ventHasta.trim()).put("ventDesde", x.ventDesde.trim())
    o.put("peso", dec(x.peso)).put("volumen", dec(x.volumen)).put("bultos", x.bultos.trim())
    o.put("hazmat", x.hazmat).put("hazmatInfo", if (x.hazmat) x.hazmatInfo.trim() else "")
    o.put("frio", x.frio).put("tMin", if (x.frio) dec(x.tMin) else "").put("tMax", if (x.frio) dec(x.tMax) else "")
    o.put("sinEscolta", x.sinEscolta)
    if (x.sinEscolta) o.put("escolta", JSONObject())
    val e2 = if (x.sinEscolta) null else x.esc2?.takeIf { it != o.optJSONObject("escolta")?.optString("escId") }?.let { id -> docs.optJSONObject("escoltas/$id")?.let { id to it } }
    o.put("escolta2", e2?.let { (id, e) -> JSONObject().put("nombre", e.optString("nombre")).put("cedula", e.optString("cedula")).put("tel", e.optString("tel")).put("vehiculo", e.optString("vehiculo")).put("tipoVeh", e.optString("tipoVeh").ifBlank { "moto" }).put("armado", e.optBoolean("armado")).put("escId", id) } ?: JSONObject())
    val c2 = x.con2?.takeIf { it != o.optJSONObject("conductor")?.optString("conId") }?.let { id -> docs.optJSONObject("conductores/$id")?.let { id to it } }
    o.put("conductor2", c2?.let { (id, c) -> JSONObject().put("nombre", c.optString("nombre")).put("cedula", c.optString("cedula")).put("tel", c.optString("tel")).put("conId", id) } ?: JSONObject())
    return o
}

/* ---------------- 1.5.24: mapa de la sala estilo «Personas» (cada quien con GPS abajo; al elegirlo, su ubicación, su recorrido y el servicio) ---------------- */

data class PersonaGps(val servicio: Servicio, val nombre: String, val rol: String, val coords: String, val t: String, val ubicacion: String, val tel: String)

/** Custodios y choferes con ubicación en servicios activos (en ruta o programados), la más reciente primero. */
fun personasGps(docs: JSONObject): List<PersonaGps> = (serviciosSala(docs, "ruta") + serviciosSala(docs, "programados")).mapNotNull { s ->
    val p = posActual(s) ?: return@mapNotNull null
    val quien = p.second.trim()
    val esChofer = quien.isNotEmpty() && listOf("conductor", "conductor2").any { s.persona(it).equals(quien, true) }
    val nombre = quien.ifEmpty { s.persona("escolta").ifEmpty { s.persona("conductor") } }.ifEmpty { s.numero }
    val rol = if (esChofer || (quien.isEmpty() && s.persona("escolta").isEmpty())) "chofer" else "custodio"
    val tel = if (rol == "chofer") s.telefono("conductor").ifEmpty { s.telefono("escolta") } else s.telefono("escolta").ifEmpty { s.telefono("conductor") }
    PersonaGps(s, nombre, rol, p.first, p.third, if (p.second.isEmpty()) s.ubicacion else s.ubicacion.ifBlank { "" }, tel)
}.sortedByDescending { it.t }

/** Recorrido hecho según los reportes con coordenadas (cuando el servidor no da el del GPS), del más viejo al más nuevo. */
fun recorridoReportes(docs: JSONObject, s: Servicio): List<Pair<Double, Double>> =
    reportesDe(docs, s.id).reversed().mapNotNull { parCoords(it.optString("coords")) }

/** Minutos desde una fecha ISO (o -1). */
fun minutosDesde(iso: String, ahora: java.time.Instant = java.time.Instant.now()): Long =
    try { java.time.Duration.between(java.time.Instant.parse(iso), ahora).toMinutes().coerceAtLeast(0) } catch (e: Exception) { -1 }

/** Distancia en metros entre dos puntos (lat, lon). */
fun distanciaM(a: Pair<Double, Double>, b: Pair<Double, Double>): Double {
    val r = 6371000.0; val p = Math.PI / 180; val x = Math.sin((b.first - a.first) * p / 2).let { it * it } + Math.cos(a.first * p) * Math.cos(b.first * p) * Math.sin((b.second - a.second) * p / 2).let { it * it }
    return 2 * r * Math.asin(Math.min(1.0, Math.sqrt(x)))
}
/** 1.5.25: recorrido limpio para dibujar: sin saltos sueltos del GPS (un punto lejos de los dos de al lado) ni puntos casi en el mismo lugar
 *  (el GPS parado tiembla y, con varios teléfonos del mismo servicio, el trazo salía como un garabato). */
fun limpiarRecorrido(pts: List<Pair<Double, Double>>, minM: Double = 40.0, saltoM: Double = 1500.0): List<Pair<Double, Double>> {
    if (pts.size < 3) return pts
    val sinSaltos = pts.filterIndexed { i, p -> if (i == 0 || i == pts.size - 1) true else { val a = pts[i - 1]; val c = pts[i + 1]
        !(distanciaM(a, p) > saltoM && distanciaM(p, c) > saltoM && distanciaM(a, c) < saltoM) } }
    val o = mutableListOf(sinSaltos.first()); sinSaltos.drop(1).forEach { if (distanciaM(o.last(), it) >= minM) o.add(it) }
    if (o.last() != sinSaltos.last()) o.add(sinSaltos.last())
    return o
}


/* ---------- 1.5.36: minuta con el resumen de servicios ya escrito (igual que turnoTextos de la web) ---------- */
private fun todosServicios(docs: JSONObject) = docs.keys().asSequence().filter { it.startsWith("servicios/") && it.count { c -> c == '/' } == 1 }
    .mapNotNull { k -> docs.optJSONObject(k)?.let { Servicio(k.substringAfter('/'), it) } }.filter { !it.d.optBoolean("ejemplo") }.toList()
fun esPreSalida(s: Servicio) = s.estado in listOf("programado", "cargue") && s.inicioRuta.isEmpty()
private fun lineaMinuta(s: Servicio) = "• " + s.numero.ifBlank { "s/g" } + " · " + s.origen.substringBefore(" (") + " → " + s.destino.substringBefore(" (") +
    (if (s.placa.isNotBlank()) " · " + s.placa else "") + (if (s.cliente.isNotBlank()) " · " + s.cliente else "")
/**
 * Textos de la minuta por campo (la clave es el nombre del campo en español, como en la web): servicios en ruta, por salir,
 * con novedad o detenidos y (al salir) los entregados durante el turno. [desde] = inicio del turno (ISO).
 */
fun textosMinuta(docs: JSONObject, entrada: Boolean, desde: String = ""): Map<String, String> {
    val S = todosServicios(docs); val enRuta = S.filter { it.estado != "entregado" && !esPreSalida(it) }; val porSalir = S.filter { esPreSalida(it) }
    val nov = enRuta.filter { it.estado == "novedad" || it.estado == "detenido" }
    val ini = instante(desde)?.toEpochMilli() ?: (System.currentTimeMillis() - 12 * 3600_000L)
    val ent = S.filter { it.estado == "entregado" && (instante(it.entregadoEn)?.toEpochMilli() ?: 0L) >= ini }
    fun bloque(t: String, L: List<Servicio>, extra: (Servicio) -> String = { "" }) = "$t (${L.size}):" + if (L.isEmpty()) " ninguno" else "\n" + L.joinToString("\n") { lineaMinuta(it) + extra(it) }
    val sal: (Servicio) -> String = { x -> x.d.optString("salidaProg").takeIf { it.length >= 16 }?.let { " · sale " + it.substring(8, 10) + "/" + it.substring(5, 7) + " " + it.substring(11, 16) }.orEmpty() }
    val novX: (Servicio) -> String = { x -> x.d.optString("ultimaNovedad").takeIf { it.isNotBlank() }?.let { " · $it" }.orEmpty() }
    return if (entrada) mapOf("Servicios en curso que recibe" to bloque("En ruta", enRuta) + "\n\n" + bloque("Por salir", porSalir, sal),
        "Pendientes recibidos" to (if (nov.isNotEmpty()) bloque("Con novedad o detenidos", nov, novX) else ""))
    else mapOf("Resumen de su turno" to bloque("Entregados en el turno", ent) + "\n\n" + bloque("En ruta", enRuta) + "\n\n" + bloque("Por salir", porSalir, sal),
        "Novedades ocurridas" to (if (nov.isNotEmpty()) bloque("Con novedad o detenidos", nov, novX) else "Sin novedades críticas."),
        "Pendientes que entrega" to (if (porSalir.isNotEmpty()) "Despachar las salidas programadas pendientes." else ""))
}


/** 1.5.39: rutas usadas en servicios (origen → destino), con cuántas veces y si ya es habitual (como «Rutas usadas en servicios» de la web). */
fun rutasUsadas(docs: JSONObject): List<JSONObject> {
    val hab = objetos(catalogo(docs, "rutas")).map { (it.optString("origen") + "→" + it.optString("destino")).lowercase() }.toSet()
    val c = LinkedHashMap<String, Pair<String, String>>(); val n = HashMap<String, Int>()
    docs.keys().asSequence().filter { it.startsWith("servicios/") && it.count { ch -> ch == '/' } == 1 }.forEach { k -> val d = docs.optJSONObject(k) ?: return@forEach
        val o = d.optString("origen").trim(); val de = d.optString("destino").trim(); if (o.isEmpty() || de.isEmpty() || d.optBoolean("ejemplo")) return@forEach
        val key = (o + "→" + de).lowercase(); c.putIfAbsent(key, o to de); n[key] = (n[key] ?: 0) + 1 }
    return c.entries.sortedByDescending { n[it.key] ?: 0 }.map { (k, v) -> JSONObject().put("origen", v.first).put("destino", v.second).put("n", n[k] ?: 0).put("habitual", k in hab) }
}

/**
 * 1.5.40 (pedido del dueño: «los números de teléfono en los formularios deben tener indicativo todos»): códigos de país, los mismos de la
 * web (PAISES + TEL_ABR de rastreo.html). El número se guarda como en la web: «+58 4141234567» (sin el 0 inicial).
 */
val TEL_PAISES = listOf("58" to "VE", "57" to "CO", "51" to "PE", "593" to "EC", "56" to "CL", "54" to "AR", "52" to "MX", "507" to "PA", "506" to "CR",
    "1" to "US", "502" to "GT", "504" to "HN", "503" to "SV", "505" to "NI", "591" to "BO", "595" to "PY", "598" to "UY", "55" to "BR", "34" to "ES")
/** Código de país de un número «+CC …» (el más largo que coincida) o null si no empieza con «+». Igual a telCC de la web. */
fun telCC(v: String): String? { val t = v.replace(" ", ""); if (!t.startsWith("+")) return null; return TEL_PAISES.map { it.first }.filter { t.startsWith("+$it") }.maxByOrNull { it.length } }
/** Une código de país y número: «+58 4141234567»; quita un código anterior, lo que no es dígito y los ceros iniciales. Igual a telArmar de la web. */
fun telArmar(cc: String, v: String): String {
    var t = v.trim(); telCC(t)?.let { old -> t = t.replace(" ", "").drop(old.length + 1) }
    t = t.filter { it.isDigit() }.trimStart('0'); return if (t.isEmpty()) "" else "+$cc $t"
}
/** El número sin el código de país (lo que se escribe en el campo). */
fun telNumero(v: String): String { val cc = telCC(v) ?: return v.trim(); return v.replace(" ", "").drop(cc.length + 1) }

/** 1.5.40 (dueño: «Telegram debe ir con arroba al inicio»): «@usuario» sin espacios; un número (id de chat o teléfono) queda tal cual. */
fun tgArmar(v: String): String { val t = v.trim().replace(" ", "").trimStart('@'); return when { t.isEmpty() -> ""; t.trimStart('+').all { it.isDigit() } -> t; else -> "@$t" } }
