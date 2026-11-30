package com.custodiapp.campo.ui.pantallas

import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import com.custodiapp.campo.R
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.background
import androidx.compose.material.icons.rounded.Flag
import androidx.compose.material.icons.rounded.TripOrigin
import androidx.compose.material.icons.rounded.Place
import androidx.compose.material.icons.rounded.Business
import androidx.compose.material.icons.rounded.Warehouse
import androidx.compose.material.icons.rounded.Hotel
import androidx.compose.material.icons.rounded.LocalGasStation
import androidx.compose.material.icons.rounded.Toll
import androidx.compose.material.icons.rounded.Check
import androidx.compose.material.icons.rounded.Warning
import androidx.compose.material.icons.rounded.Route
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.Estado
import com.custodiapp.campo.data.lista
import com.custodiapp.campo.ui.Tono
import org.json.JSONArray
import org.json.JSONObject

/**
 * 1.5.10: Clientes (catalogo/general.clientes, coordinador y operador) y Destinatarios (config/general.destinatarios, solo el coordinador cambia),
 * con buscador y formulario, como en la web. tipo = "clientes" | "destinatarios".
 */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun PantallaCatalogo(e: Estado, tipo: String, cerrar: () -> Unit) {
    // 1.5.24: también rutas (origen, destino, km, horas) y puntos de control (nombre, tipo, coordenadas, vía, km, radio de geocerca), como la web
    // 1.5.39: también ciudades (nombre, estado, GPS) y rutas usadas en servicios (solo lectura; «Guardar como habitual»)
    val cli = tipo == "clientes"; val ruta = tipo == "rutas"; val pto = tipo == "puntos"; val ciu = tipo == "ciudades"; val usadas = tipo == "usadas"; val cat = cli || ruta || pto || ciu
    val doc = if (cat) "catalogo/general" else "config/general"
    val puede = (cat || Campo.almacen.rol == "admin") && Campo.puedeRegistros()
    val L = remember(e.docs) { if (usadas) com.custodiapp.campo.data.rutasUsadas(e.docs) else e.docs.optJSONObject(doc)?.optJSONArray(tipo)?.let { a -> (0 until a.length()).mapNotNull { a.optJSONObject(it) } } ?: emptyList() }
    var q by remember { mutableStateOf("") }; var editar by remember { mutableStateOf<Int?>(null) } // -1 nuevo
    fun guardar(N: List<JSONObject>) { Campo.encolarDoc("update", doc, JSONObject().put(tipo, JSONArray(N))); Campo.pronto() }
    Dialog(onDismissRequest = cerrar, properties = DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)) {
        Scaffold(topBar = { TopAppBar(title = { Text(stringResource(when { cli -> R.string.reg_clientes; ruta -> R.string.rutas_habituales; pto -> R.string.puntos_referencias; ciu -> R.string.ciudades_puntos; usadas -> R.string.rutas_usadas; else -> R.string.reg_destinatarios }) + " · " + L.size) }, navigationIcon = { com.custodiapp.campo.ui.BotonAtras(cerrar) }) },
            floatingActionButton = { if (puede && !usadas) FloatingActionButton({ editar = -1 }, containerColor = Tono.morado, contentColor = Color.White) { Icon(Icons.Rounded.Add, stringResource(if (cli) R.string.nuevo_cliente else R.string.nuevo_destinatario)) } }) { pad ->
            LazyColumn(Modifier.fillMaxSize().padding(pad), contentPadding = PaddingValues(16.dp, 8.dp, 16.dp, 120.dp), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                item { com.custodiapp.campo.ui.CampoBusqueda(q, { q = it }, stringResource(R.string.buscar), Modifier.fillMaxWidth().padding(bottom = 8.dp)) }
                if (!puede) item { Text(stringResource(R.string.solo_coordinador), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.padding(bottom = 8.dp)) }
                val t = q.trim().lowercase(); val F = L.withIndex().filter { (_, x) -> t.isEmpty() || x.toString().lowercase().contains(t) }
                itemsIndexed(F, key = { _, it -> it.index }) { i, (idx, x) ->
                    val n = if (ruta || usadas) x.optString("origen") + " → " + x.optString("destino") else x.optString("nombre").ifBlank { x.optString("correo") }
                    ListItem(onClick = { if (puede && !usadas) editar = idx }, shapes = ListItemDefaults.segmentedShapes(i, F.size), colors = com.custodiapp.campo.ui.coloresSegmento(),
                        leadingContent = { if (ruta || pto || ciu || usadas) { // 1.5.29: ícono propio (las iniciales «B→» se veían mal)
                                val (ic, col) = if (ruta || usadas) Icons.Rounded.Route to Tono.azul else if (ciu) Icons.Rounded.Place to Tono.verde else when (x.optString("tipo", "control")) { "riesgo", "prohibida" -> Icons.Rounded.Warning to Tono.rojo; "peaje" -> Icons.Rounded.Toll to Tono.ambar
                                    "estacion" -> Icons.Rounded.LocalGasStation to Tono.verde; "descanso" -> Icons.Rounded.Hotel to Tono.morado; "base" -> Icons.Rounded.Warehouse to Tono.azul; "cliente" -> Icons.Rounded.Business to Tono.morado; else -> Icons.Rounded.Place to Tono.naranja }
                                Box(Modifier.size(40.dp).background(col.copy(alpha = .16f), androidx.compose.foundation.shape.CircleShape), contentAlignment = Alignment.Center) { Icon(ic, null, tint = col) }
                            } else com.custodiapp.campo.ui.Avatar(n, 40) },
                        supportingContent = { Text(if (usadas) stringResource(R.string.veces_usada, x.optInt("n")) + (if (x.optBoolean("habitual")) " · " + stringResource(R.string.rutas_habituales) else "")
                            else if (ciu) listOf(x.optString("estado"), x.optString("coords")).filter { it.isNotBlank() }.joinToString(" · ")
                            else if (ruta) listOf(x.optString("km").takeIf { it.isNotBlank() }?.let { "$it km" }, x.optString("horas").takeIf { it.isNotBlank() }?.let { "$it h" }).filterNotNull().joinToString(" · ")
                            else if (pto) listOf(nombreTipoPunto(x.optString("tipo", "control")), x.optString("via"), x.optString("coords")).filter { it.isNotBlank() }.joinToString(" · ")
                            else if (cli) listOf(x.optString("abrev"), x.optString("ciudad"), x.optString("tel")).filter { it.isNotBlank() }.joinToString(" · ")
                            else listOf(x.optString("correo"), x.optString("telegram"), x.optString("tel")).filter { it.isNotBlank() }.joinToString(" · "), maxLines = 1) },
                        trailingContent = { if (usadas && !x.optBoolean("habitual") && puede) androidx.compose.material3.TextButton({ val rr = e.docs.optJSONObject("catalogo/general")?.optJSONArray("rutas")?.let { a -> (0 until a.length()).mapNotNull { a.optJSONObject(it) } } ?: emptyList()
                                Campo.encolarDoc("update", "catalogo/general", JSONObject().put("rutas", JSONArray(rr + JSONObject().put("origen", x.optString("origen")).put("destino", x.optString("destino"))))); Campo.pronto() }) { Text(stringResource(R.string.guardar_habitual)) }
                            else if (!cli && !ruta && !pto && !ciu && !usadas && x.optBoolean("auto")) Icon(Icons.Rounded.AutoMode, stringResource(R.string.dest_auto), tint = Tono.verde) }) { Text(n, style = MaterialTheme.typography.titleMedium, maxLines = 1) }
                }
            }
        }
    }
    editar?.let { idx ->
        val x0 = L.getOrNull(idx) ?: JSONObject()
        val campos = if (ruta) listOf("origen" to R.string.lugar_salida, "destino" to R.string.lugar_destino, "km" to R.string.km, "horas" to R.string.horas)
            else if (pto) listOf("nombre" to R.string.nombre, "coords" to R.string.gps_campo, "via" to R.string.via, "km" to R.string.km, "radio" to R.string.radio_m)
            else if (ciu) listOf("nombre" to R.string.nombre, "estado" to R.string.estado_region, "coords" to R.string.gps_campo)
            else if (cli) listOf("nombre" to R.string.cliente, "abrev" to R.string.abrev, "rif" to R.string.rif, "contacto" to R.string.contacto, "tel" to R.string.telefono, "correo" to R.string.correo, "ciudad" to R.string.ciudad)
            else listOf("nombre" to R.string.nombre_opcional, "correo" to R.string.correo, "telegram" to R.string.tg_opcional, "tel" to R.string.wa_opcional)
        val v = remember(idx) { mutableStateMapOf<String, String>().apply { campos.forEach { (k, _) -> put(k, x0.optString(k)) }; put("clientes", lista(x0.opt("clientes")).joinToString(", ")) } }
        // 1.5.39: destinatario: clientes elegibles de la lista y canales por defecto (correo, Telegram, WhatsApp, SMS) como la web
        val cliSel = remember(idx) { androidx.compose.runtime.mutableStateListOf<String>().apply { addAll(lista(x0.opt("clientes"))) } }
        val canal = remember(idx) { mutableStateMapOf<String, Boolean>().apply { listOf("mail", "tg", "wa", "sms").forEach { put(it, x0.opt(it) != false) } } }
        val dests = remember(e.docs) { e.docs.optJSONObject("config/general")?.optJSONArray("destinatarios")?.let { a -> (0 until a.length()).mapNotNull { a.optJSONObject(it) } } ?: emptyList() }
        val destCli = remember(idx) { mutableStateMapOf<Int, Boolean>().apply { val nom = x0.optString("nombre").trim().lowercase(); dests.forEachIndexed { j, d -> put(j, nom.isNotEmpty() && lista(d.opt("clientes")).any { it.trim().lowercase() == nom }) } } }
        var enMapa by remember(idx) { mutableStateOf(false) }
        var auto by remember(idx) { mutableStateOf(x0.optBoolean("auto")) }; var tipoPt by remember(idx) { mutableStateOf(x0.optString("tipo", "control")) }; var malo by remember(idx) { mutableStateOf(false) }
        com.custodiapp.campo.ui.DialogoAncho(onDismissRequest = { editar = null }, title = { Text(stringResource(if (idx < 0) (when { cli -> R.string.nuevo_cliente; ruta -> R.string.nueva_ruta; pto -> R.string.nuevo_punto; ciu -> R.string.nueva_ciudad; else -> R.string.nuevo_destinatario }) else R.string.guardar_cambios)) },
            text = { Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                if (pto) { Text(stringResource(R.string.tipo), style = MaterialTheme.typography.labelLarge)
                    androidx.compose.foundation.layout.FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp)) { TIPOS_PUNTO.forEach { t -> androidx.compose.material3.FilterChip(tipoPt == t, { tipoPt = t }, label = { Text(nombreTipoPunto(t)) }) } } }
                val ciudades = remember(e.docs) { com.custodiapp.campo.data.ciudadesCat(e.docs) }
                campos.forEach { (k, r) -> when {
                    ruta && (k == "origen" || k == "destino") -> CampoLista(v[k].orEmpty(), { v[k] = it }, stringResource(r), if (k == "origen") Icons.Rounded.TripOrigin else Icons.Rounded.Flag, ciudades)
                    (pto || ciu) && k == "coords" -> { CampoGps(v[k].orEmpty(), { v[k] = it; malo = false }, false)
                        // 1.5.39: marcar en el mapa, como en la web (buscar por nombre o tocar el mapa)
                        androidx.compose.material3.FilledTonalButton({ enMapa = true }, modifier = Modifier.fillMaxWidth()) { Icon(Icons.Rounded.Place, null); Spacer(Modifier.width(8.dp)); Text(stringResource(R.string.marcar_mapa)) } }
                    pto && k == "radio" && tipoPt !in listOf("riesgo", "prohibida") -> {}
                    else -> OutlinedTextField(v[k].orEmpty(), { v[k] = it }, label = { Text(stringResource(r)) }, singleLine = true, isError = malo && k == "nombre", shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth()) } }
                if (!cat) {
                    val nombresCli = remember(e.docs) { (e.docs.optJSONObject("catalogo/general")?.optJSONArray("clientes")?.let { a -> (0 until a.length()).mapNotNull { a.optJSONObject(it)?.optString("nombre")?.takeIf { n -> n.isNotBlank() } } } ?: emptyList()) }
                    Text(stringResource(R.string.dest_clientes), style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.primary)
                    Text(stringResource(R.string.dest_clientes_ayuda), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    androidx.compose.foundation.layout.FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        (nombresCli + cliSel.filter { c -> nombresCli.none { it.equals(c, true) } }).distinct().forEach { n -> val on = cliSel.any { it.equals(n, true) }
                            androidx.compose.material3.FilterChip(on, { if (on) cliSel.removeAll { it.equals(n, true) } else cliSel.add(n) }, label = { Text(n) }, leadingIcon = if (on) ({ Icon(Icons.Rounded.Check, null) }) else null) } }
                    Text(stringResource(R.string.canales_defecto), style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.primary)
                    androidx.compose.foundation.layout.FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        listOf("mail" to R.string.canal_correo, "tg" to R.string.canal_telegram, "wa" to R.string.canal_whatsapp, "sms" to R.string.canal_sms).forEach { (k, r) ->
                            val falta = (k == "tg" && v["telegram"].orEmpty().isBlank()) || ((k == "wa" || k == "sms") && v["tel"].orEmpty().isBlank())
                            androidx.compose.material3.FilterChip(canal[k] == true && !falta, { canal[k] = canal[k] != true }, enabled = !falta, label = { Text(stringResource(r).replaceFirstChar { it.uppercase() }) }) } }
                    Text(stringResource(R.string.canales_ayuda), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    Row(verticalAlignment = Alignment.CenterVertically) { Switch(auto, { auto = it }); Spacer(Modifier.width(10.dp)); Text(stringResource(R.string.dest_auto), style = MaterialTheme.typography.bodyMedium) }
                }
                if (cli && dests.isNotEmpty()) {
                    // 1.5.39: destinatarios de este cliente: marcar quién recibe los reportes de sus servicios
                    Text(stringResource(R.string.reg_destinatarios), style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.primary)
                    if (Campo.almacen.rol != "admin") Text(stringResource(R.string.solo_coordinador), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    dests.forEachIndexed { j, d -> Row(verticalAlignment = Alignment.CenterVertically) {
                        Column(Modifier.weight(1f)) { Text(d.optString("nombre").ifBlank { d.optString("correo") }, style = MaterialTheme.typography.bodyLarge, maxLines = 1); Text(d.optString("correo"), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant, maxLines = 1) }
                        Switch(destCli[j] == true, { destCli[j] = it }, enabled = Campo.almacen.rol == "admin") } }
                }
            } },
            confirmButton = { TextButton({
                val ok = when { ruta -> v["origen"].orEmpty().isNotBlank() && v["destino"].orEmpty().isNotBlank() && v["origen"]!!.trim() != v["destino"]!!.trim()
                    pto -> v["nombre"].orEmpty().isNotBlank() && com.custodiapp.campo.data.parCoords(v["coords"].orEmpty()) != null
                    ciu -> v["nombre"].orEmpty().isNotBlank()
                    cli -> v["nombre"].orEmpty().isNotBlank(); else -> com.custodiapp.campo.data.correoValido(v["correo"].orEmpty()) }
                malo = !ok
                if (ok) { val x = JSONObject(x0.toString()); campos.forEach { (k, _) -> x.put(k, v[k].orEmpty().trim()) }
                    if (pto) { x.put("tipo", tipoPt); if (!x.has("id")) x.put("id", java.lang.Long.toString(System.currentTimeMillis(), 36)); if (tipoPt in listOf("riesgo", "prohibida")) x.put("radio", (v["radio"].orEmpty().toIntOrNull() ?: 500).coerceIn(50, 20000)) else x.remove("radio") }
                    if (cli) x.put("abrev", v["abrev"].orEmpty().uppercase().filter { it.isLetterOrDigit() }.take(4)) else if (!cat) { x.put("correo", v["correo"].orEmpty().trim().lowercase()); x.put("auto", auto); x.put("clientes", JSONArray(cliSel.toList())); canal.forEach { (k, on) -> x.put(k, on) } }
                    if (cli && Campo.almacen.rol == "admin" && dests.isNotEmpty()) { val nom = v["nombre"].orEmpty().trim(); val viejo = x0.optString("nombre").trim()
                        val N = dests.mapIndexed { j, d -> val y = JSONObject(d.toString()); val cs = lista(d.opt("clientes")).filter { !it.equals(viejo, true) && !it.equals(nom, true) }.toMutableList(); if (destCli[j] == true) cs.add(nom); y.put("clientes", JSONArray(cs)); y }
                        if (N.map { it.toString() } != dests.map { it.toString() }) { Campo.encolarDoc("update", "config/general", JSONObject().put("destinatarios", JSONArray(N)).put("correos", JSONArray(N.filter { it.optBoolean("auto") }.map { it.optString("correo") }))); Campo.pronto() } }
                    guardar(if (idx < 0) L + x else L.mapIndexed { j, y -> if (j == idx) x else y }); editar = null } }) { Text(stringResource(R.string.guardar)) } },
            dismissButton = { Row {
                if (idx >= 0) TextButton({ guardar(L.filterIndexed { j, _ -> j != idx }); editar = null }) { Text(stringResource(R.string.eliminar), color = MaterialTheme.colorScheme.error) }
                TextButton({ editar = null }) { Text(stringResource(R.string.cancelar)) } } })
        if (enMapa) DialogoElegirPunto(v["nombre"].orEmpty().ifBlank { stringResource(R.string.marcar_mapa) }, v["coords"].orEmpty(), v["coords"].orEmpty(), v["nombre"].orEmpty(), { enMapa = false }) { c, nom -> v["coords"] = c; if (v["nombre"].orEmpty().isBlank()) v["nombre"] = nom; enMapa = false; malo = false }
    }
}

/** Tipos de punto de la web (TIPOS_PUNTO). */
internal val TIPOS_PUNTO = listOf("control", "peaje", "estacion", "descanso", "base", "cliente", "referencia", "riesgo", "prohibida")
@Composable
internal fun nombreTipoPunto(t: String): String = stringResource(when (t) { "peaje" -> R.string.pt_peaje; "estacion" -> R.string.pt_estacion; "descanso" -> R.string.pt_descanso; "base" -> R.string.pt_base
    "cliente" -> R.string.pt_cliente; "referencia" -> R.string.pt_referencia; "riesgo" -> R.string.pt_riesgo; "prohibida" -> R.string.pt_prohibida; else -> R.string.pt_control })
