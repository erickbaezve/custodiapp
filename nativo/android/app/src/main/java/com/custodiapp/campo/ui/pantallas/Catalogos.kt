package com.custodiapp.campo.ui.pantallas

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.Chat
import androidx.compose.material.icons.automirrored.rounded.Send
import androidx.compose.material.icons.rounded.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.runtime.snapshots.SnapshotStateMap
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import com.custodiapp.campo.R
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.Estado
import com.custodiapp.campo.data.correoValido
import com.custodiapp.campo.data.lista
import com.custodiapp.campo.data.parCoords
import com.custodiapp.campo.ui.Tono
import kotlinx.coroutines.launch
import org.json.JSONArray
import org.json.JSONObject

/**
 * 1.5.10: Clientes (catalogo/general.clientes, coordinador y operador) y Destinatarios (config/general.destinatarios, solo el coordinador cambia),
 * con buscador y formulario, como en la web. tipo = "clientes" | "destinatarios" | "rutas" | "puntos" | "ciudades" | "usadas".
 * 1.5.40 (pedido del dueño: «al editar no hay mucho Material Expressive»): la ficha se edita en pantalla completa con tarjetas por sección,
 * íconos, teclado según el dato, el error debajo del campo que falla, «Guardar» flotante y confirmación antes de eliminar.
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
    val dests = remember(e.docs) { e.docs.optJSONObject("config/general")?.optJSONArray("destinatarios")?.let { a -> (0 until a.length()).mapNotNull { a.optJSONObject(it) } } ?: emptyList() }
    var q by remember { mutableStateOf("") }; var editar by remember { mutableStateOf<Int?>(null) } // -1 nuevo
    val aviso = remember { SnackbarHostState() }; val alc = rememberCoroutineScope()
    val txtGuardado = stringResource(R.string.guardado_ok); val txtEliminado = stringResource(R.string.eliminado_ok)
    fun guardar(N: List<JSONObject>) { Campo.encolarDoc("update", doc, JSONObject().put(tipo, JSONArray(N))); Campo.pronto() }
    val nuevoTxt = stringResource(when { cli -> R.string.nuevo_cliente; ruta -> R.string.nueva_ruta; pto -> R.string.nuevo_punto; ciu -> R.string.nueva_ciudad; else -> R.string.nuevo_destinatario })
    Dialog(onDismissRequest = cerrar, properties = DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)) {
        Scaffold(topBar = { TopAppBar(title = { Text(stringResource(when { cli -> R.string.reg_clientes; ruta -> R.string.rutas_habituales; pto -> R.string.puntos_referencias; ciu -> R.string.ciudades_puntos; usadas -> R.string.rutas_usadas; else -> R.string.reg_destinatarios }) + " · " + L.size, style = MaterialTheme.typography.titleLargeEmphasized) }, navigationIcon = { com.custodiapp.campo.ui.BotonAtras(cerrar) }) },
            snackbarHost = { SnackbarHost(aviso) },
            // 1.5.40: botón con texto («Nuevo cliente»): se entiende sin adivinar qué hace el «+»
            floatingActionButton = { if (puede && !usadas) ExtendedFloatingActionButton(text = { Text(nuevoTxt) }, icon = { Icon(Icons.Rounded.Add, null) }, onClick = { editar = -1 }, containerColor = Tono.morado, contentColor = Color.White) }) { pad ->
            LazyColumn(Modifier.fillMaxSize().padding(pad), contentPadding = PaddingValues(16.dp, 8.dp, 16.dp, 120.dp), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                item { com.custodiapp.campo.ui.CampoBusqueda(q, { q = it }, stringResource(R.string.buscar), Modifier.fillMaxWidth().padding(bottom = 8.dp)) }
                if (!puede) item { Text(stringResource(R.string.solo_coordinador), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.padding(bottom = 8.dp)) }
                val t = q.trim().lowercase(); val F = L.withIndex().filter { (_, x) -> t.isEmpty() || x.toString().lowercase().contains(t) }
                if (F.isEmpty()) item { ListaVacia(if (L.isEmpty()) stringResource(R.string.sin_registros) else stringResource(R.string.sin_resultados)) }
                itemsIndexed(F, key = { _, it -> it.index }) { i, (idx, x) ->
                    val n = if (ruta || usadas) x.optString("origen") + " → " + x.optString("destino") else x.optString("nombre").ifBlank { x.optString("correo") }
                    ListItem(onClick = { if (puede && !usadas) editar = idx }, shapes = ListItemDefaults.segmentedShapes(i, F.size), colors = com.custodiapp.campo.ui.coloresSegmento(),
                        leadingContent = { if (ruta || pto || ciu || usadas) { // 1.5.29: ícono propio (las iniciales «B→» se veían mal)
                                val (ic, col) = if (ruta || usadas) Icons.Rounded.Route to Tono.azul else if (ciu) Icons.Rounded.Place to Tono.verde else iconoPunto(x.optString("tipo", "control"))
                                Box(Modifier.size(40.dp).background(col.copy(alpha = .16f), androidx.compose.foundation.shape.CircleShape), contentAlignment = Alignment.Center) { Icon(ic, null, tint = col) }
                            } else com.custodiapp.campo.ui.Avatar(n, 40) },
                        supportingContent = { Column {
                            Text(if (usadas) stringResource(R.string.veces_usada, x.optInt("n")) + (if (x.optBoolean("habitual")) " · " + stringResource(R.string.rutas_habituales) else "")
                                else if (ciu) listOf(x.optString("codigo"), x.optString("estado"), x.optString("coords")).filter { it.isNotBlank() }.joinToString(" · ")
                                else if (ruta) listOf(x.optString("km").takeIf { it.isNotBlank() }?.let { "$it km" }, x.optString("horas").takeIf { it.isNotBlank() }?.let { "$it h" }).filterNotNull().joinToString(" · ")
                                else if (pto) listOf(nombreTipoPunto(x.optString("tipo", "control")), x.optString("via"), x.optString("coords")).filter { it.isNotBlank() }.joinToString(" · ")
                                else if (cli) listOf(x.optString("abrev"), x.optString("ciudad"), x.optString("tel")).filter { it.isNotBlank() }.joinToString(" · ")
                                else x.optString("correo"), maxLines = 1)
                            // 1.5.40: a simple vista, por dónde le llegan los reportes (destinatario) o cuántos destinatarios tiene (cliente)
                            if (!cat && !usadas) CanalesFila(x)
                            if (cli) { val nd = destinatariosDe(dests, x.optString("nombre")); if (nd > 0) Text(stringResource(R.string.n_destinatarios, nd), style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.primary) }
                        } },
                        trailingContent = { if (usadas && !x.optBoolean("habitual") && puede) TextButton({ val rr = e.docs.optJSONObject("catalogo/general")?.optJSONArray("rutas")?.let { a -> (0 until a.length()).mapNotNull { a.optJSONObject(it) } } ?: emptyList()
                                Campo.encolarDoc("update", "catalogo/general", JSONObject().put("rutas", JSONArray(rr + JSONObject().put("origen", x.optString("origen")).put("destino", x.optString("destino"))))); Campo.pronto() }, shapes = ButtonDefaults.shapes()) { Text(stringResource(R.string.guardar_habitual)) }
                            else if (!cat && !usadas && x.optBoolean("auto")) Icon(Icons.Rounded.AutoMode, stringResource(R.string.dest_auto), tint = Tono.verde)
                            else if (puede && !usadas) Icon(Icons.Rounded.Edit, stringResource(R.string.editar), tint = MaterialTheme.colorScheme.onSurfaceVariant) }) { Text(n, style = MaterialTheme.typography.titleMedium, maxLines = 1) }
                }
            }
        }
        editar?.let { idx ->
            EditorCatalogo(e, tipo, L, idx, dests, cerrar = { editar = null },
                guardar = { N -> guardar(N); editar = null; alc.launch { aviso.showSnackbar(txtGuardado) } },
                eliminar = { guardar(L.filterIndexed { j, _ -> j != idx }); editar = null; alc.launch { aviso.showSnackbar(txtEliminado) } })
        }
    }
}

/** 1.5.40: qué campo impide guardar (null = se puede guardar). Las mismas reglas de antes, ahora con el campo para marcarlo. */
internal fun catalogoError(tipo: String, v: Map<String, String>): String? = when (tipo) {
    "rutas" -> { val o = v["origen"].orEmpty().trim(); val d = v["destino"].orEmpty().trim(); if (o.isEmpty()) "origen" else if (d.isEmpty() || d.equals(o, true)) "destino" else null }
    "puntos" -> if (v["nombre"].orEmpty().isBlank()) "nombre" else if (parCoords(v["coords"].orEmpty()) == null) "coords" else null
    "ciudades", "clientes" -> if (v["nombre"].orEmpty().isBlank()) "nombre" else null
    else -> if (!correoValido(v["correo"].orEmpty())) "correo" else null
}

/** 1.5.40: cuántos destinatarios reciben los reportes de un cliente (por nombre, sin distinguir mayúsculas). */
internal fun destinatariosDe(dests: List<JSONObject>, cliente: String): Int { val n = cliente.trim(); return if (n.isEmpty()) 0 else dests.count { d -> lista(d.opt("clientes")).any { it.trim().equals(n, true) } } }

@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class, ExperimentalLayoutApi::class)
@Composable
internal fun EditorCatalogo(e: Estado, tipo: String, L: List<JSONObject>, idx: Int, dests: List<JSONObject>, cerrar: () -> Unit, guardar: (List<JSONObject>) -> Unit, eliminar: () -> Unit) {
    val cli = tipo == "clientes"; val ruta = tipo == "rutas"; val pto = tipo == "puntos"; val ciu = tipo == "ciudades"; val cat = cli || ruta || pto || ciu
    val x0 = L.getOrNull(idx) ?: JSONObject()
    val campos = if (ruta) listOf("origen", "destino", "km", "horas") else if (pto) listOf("nombre", "coords", "via", "km", "radio") else if (ciu) listOf("nombre", "codigo", "estado", "coords")
        else if (cli) listOf("nombre", "abrev", "rif", "contacto", "tel", "correo", "ciudad") else listOf("nombre", "correo", "telegram", "tel")
    val v = remember(idx) { mutableStateMapOf<String, String>().apply { campos.forEach { k -> put(k, x0.optString(k)) } } }
    // 1.5.39: destinatario: clientes elegibles de la lista y canales por defecto (correo, Telegram, WhatsApp, SMS) como la web
    val cliSel = remember(idx) { mutableStateListOf<String>().apply { addAll(lista(x0.opt("clientes"))) } }
    val canal = remember(idx) { mutableStateMapOf<String, Boolean>().apply { listOf("mail", "tg", "wa", "sms").forEach { put(it, x0.opt(it) != false) } } }
    val destCli = remember(idx) { mutableStateMapOf<Int, Boolean>().apply { val nom = x0.optString("nombre").trim().lowercase(); dests.forEachIndexed { j, d -> put(j, nom.isNotEmpty() && lista(d.opt("clientes")).any { it.trim().lowercase() == nom }) } } }
    var enMapa by remember(idx) { mutableStateOf(false) }; var borrar by remember(idx) { mutableStateOf(false) }
    var auto by remember(idx) { mutableStateOf(x0.optBoolean("auto")) }; var tipoPt by remember(idx) { mutableStateOf(x0.optString("tipo", "control")) }
    var malo by remember(idx) { mutableStateOf<String?>(null) }
    val nuevo = idx < 0
    val titulo = stringResource(when { cli -> if (nuevo) R.string.nuevo_cliente else R.string.editar_cliente; ruta -> if (nuevo) R.string.nueva_ruta else R.string.editar_ruta
        pto -> if (nuevo) R.string.nuevo_punto else R.string.editar_punto; ciu -> if (nuevo) R.string.nueva_ciudad else R.string.editar_ciudad; else -> if (nuevo) R.string.nuevo_destinatario else R.string.editar_destinatario })
    val errTxt = when (malo) { "correo" -> stringResource(R.string.err_correo); "origen", "destino" -> stringResource(R.string.err_ruta_igual); "coords" -> stringResource(R.string.err_coords); null -> null; else -> stringResource(R.string.err_nombre) }
    fun err(k: String) = if (malo == k) errTxt else null
    fun alGuardar() {
        malo = catalogoError(tipo, v); if (malo != null) return
        val x = JSONObject(x0.toString()); campos.forEach { k -> x.put(k, v[k].orEmpty().trim()) }
        if (pto) { x.put("tipo", tipoPt); if (!x.has("id")) x.put("id", java.lang.Long.toString(System.currentTimeMillis(), 36)); if (tipoPt in listOf("riesgo", "prohibida")) x.put("radio", (v["radio"].orEmpty().toIntOrNull() ?: 500).coerceIn(50, 20000)) else x.remove("radio") }
        if (ciu) x.put("codigo", v["codigo"].orEmpty().uppercase().filter { it.isLetterOrDigit() }.take(4)) // como la web
        if (cli) x.put("abrev", v["abrev"].orEmpty().uppercase().filter { it.isLetterOrDigit() }.take(4)) else if (!cat) { x.put("correo", v["correo"].orEmpty().trim().lowercase()); x.put("auto", auto); x.put("clientes", JSONArray(cliSel.toList())); canal.forEach { (k, on) -> x.put(k, on) } }
        if (cli && Campo.almacen.rol == "admin" && dests.isNotEmpty()) { val nom = v["nombre"].orEmpty().trim(); val viejo = x0.optString("nombre").trim()
            val N = dests.mapIndexed { j, d -> val y = JSONObject(d.toString()); val cs = lista(d.opt("clientes")).filter { !it.equals(viejo, true) && !it.equals(nom, true) }.toMutableList(); if (destCli[j] == true) cs.add(nom); y.put("clientes", JSONArray(cs)); y }
            if (N.map { it.toString() } != dests.map { it.toString() }) { Campo.encolarDoc("update", "config/general", JSONObject().put("destinatarios", JSONArray(N)).put("correos", JSONArray(N.filter { it.optBoolean("auto") }.map { it.optString("correo") }))); Campo.pronto() } }
        guardar(if (nuevo) L + x else L.mapIndexed { j, y -> if (j == idx) x else y })
    }
    Dialog(onDismissRequest = cerrar, properties = DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)) {
        Scaffold(topBar = { TopAppBar(title = { Text(titulo, style = MaterialTheme.typography.titleLargeEmphasized) }, navigationIcon = { com.custodiapp.campo.ui.BotonAtras(cerrar) },
                actions = { if (!nuevo) IconButton({ borrar = true }) { Icon(Icons.Rounded.Delete, stringResource(R.string.eliminar), tint = MaterialTheme.colorScheme.error) } }) },
            floatingActionButton = { MediumExtendedFloatingActionButton(text = { Text(stringResource(R.string.guardar)) }, icon = { Icon(Icons.Rounded.Check, null) }, onClick = { alGuardar() }, containerColor = Tono.morado, contentColor = Color.White) }) { pad ->
            Column(Modifier.fillMaxSize().padding(top = pad.calculateTopPadding()).imePadding().verticalScroll(rememberScrollState()).padding(16.dp, 8.dp, 16.dp, 140.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                val ciudades = remember(e.docs) { com.custodiapp.campo.data.ciudadesCat(e.docs) }
                when {
                    cli -> {
                        Tarjeta(stringResource(R.string.datos_cliente), Icons.Rounded.Business) {
                            CampoCat(v, "nombre", R.string.cliente, Icons.Rounded.Business, error = err("nombre"), palabras = true)
                            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) { CampoCat(v, "abrev", R.string.abrev, null, mayus = true, modifier = Modifier.weight(1f)); CampoCat(v, "rif", R.string.rif, null, mayus = true, modifier = Modifier.weight(1f)) }
                            CampoCat(v, "ciudad", R.string.ciudad, Icons.Rounded.Place, palabras = true)
                        }
                        Tarjeta(stringResource(R.string.contacto), Icons.Rounded.Person) {
                            CampoCat(v, "contacto", R.string.contacto, Icons.Rounded.Person, palabras = true)
                            com.custodiapp.campo.ui.CampoTelefono(v["tel"].orEmpty(), { v["tel"] = it }, stringResource(R.string.telefono), Modifier.fillMaxWidth())
                            CampoCat(v, "correo", R.string.correo, Icons.Rounded.Email, KeyboardType.Email)
                        }
                        if (dests.isNotEmpty()) Tarjeta(stringResource(R.string.recibe_reportes), Icons.Rounded.MarkEmailRead) {
                            // 1.5.39: destinatarios de este cliente: marcar quién recibe los reportes de sus servicios
                            Ayuda(stringResource(if (Campo.almacen.rol == "admin") R.string.recibe_reportes_ayuda else R.string.solo_coordinador))
                            // 1.5.40 (dueño: «quién recibe debe tener un buscador porque la lista es larga»): buscador y los elegidos primero
                            var qd by remember(idx) { mutableStateOf("") }
                            if (dests.size > 5) com.custodiapp.campo.ui.CampoBusqueda(qd, { qd = it }, stringResource(R.string.buscar))
                            Text(stringResource(R.string.n_seleccionados, destCli.count { it.value }), style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.primary)
                            val tq = qd.trim().lowercase()
                            val vistos = dests.withIndex().filter { (_, d) -> tq.isEmpty() || (d.optString("nombre") + " " + d.optString("correo")).lowercase().contains(tq) }.sortedByDescending { destCli[it.index] == true }
                            if (vistos.isEmpty()) Ayuda(stringResource(R.string.sin_resultados))
                            Column(verticalArrangement = Arrangement.spacedBy(2.dp)) {
                                vistos.forEachIndexed { pos, (j, d) -> val nom = d.optString("nombre").ifBlank { d.optString("correo") }
                                    ListItem(onClick = { if (Campo.almacen.rol == "admin") destCli[j] = destCli[j] != true }, shapes = ListItemDefaults.segmentedShapes(pos, vistos.size), colors = ListItemDefaults.segmentedColors(containerColor = MaterialTheme.colorScheme.surfaceContainerHighest),
                                        leadingContent = { com.custodiapp.campo.ui.Avatar(nom, 36) }, supportingContent = { Text(d.optString("correo"), maxLines = 1) },
                                        trailingContent = { Switch(destCli[j] == true, { destCli[j] = it }, enabled = Campo.almacen.rol == "admin", thumbContent = { if (destCli[j] == true) Icon(Icons.Rounded.Check, null, Modifier.size(SwitchDefaults.IconSize)) }) }) { Text(nom, maxLines = 1) }
                                }
                            }
                        }
                    }
                    ruta -> {
                        // 1.5.40 (dueño: «en rutas habituales debe verse el mapa con la ruta marcada y llenar solos la distancia y el tiempo»)
                        val a = parCoords(com.custodiapp.campo.data.coordCiudad(e.docs, v["origen"].orEmpty())); val b = parCoords(com.custodiapp.campo.data.coordCiudad(e.docs, v["destino"].orEmpty()))
                        var calc by remember(idx) { mutableStateOf("") } // "" | calc | ok | sin
                        LaunchedEffect(a, b) {
                            if (a == null || b == null) { calc = ""; return@LaunchedEffect }
                            // al abrir una ruta guardada con km y horas se respetan; si cambia la salida o el destino (o faltan), se calculan
                            val igual = v["origen"] == x0.optString("origen") && v["destino"] == x0.optString("destino") && v["km"].orEmpty().isNotBlank() && v["horas"].orEmpty().isNotBlank()
                            if (igual) return@LaunchedEffect
                            calc = "calc"; val r = com.custodiapp.campo.data.rutaDatos(a, b)
                            if (r == null) calc = "sin" else { v["km"] = com.custodiapp.campo.data.kmTxt(r.first); v["horas"] = com.custodiapp.campo.data.horasTxt(r.second); calc = "ok" }
                        }
                        Tarjeta(stringResource(R.string.ruta), Icons.Rounded.Route) {
                            CampoLista(v["origen"].orEmpty(), { v["origen"] = it; malo = null }, stringResource(R.string.lugar_salida), Icons.Rounded.TripOrigin, ciudades)
                            CampoLista(v["destino"].orEmpty(), { v["destino"] = it; malo = null }, stringResource(R.string.lugar_destino), Icons.Rounded.Flag, ciudades)
                            if (malo == "origen" || malo == "destino") errTxt?.let { ErrorTxt(it) }
                            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) { CampoCat(v, "km", R.string.km, Icons.Rounded.Straighten, KeyboardType.Decimal, modifier = Modifier.weight(1f)); CampoCat(v, "horas", R.string.horas, Icons.Rounded.Schedule, KeyboardType.Decimal, modifier = Modifier.weight(1f)) }
                            when (calc) { "calc" -> Row(verticalAlignment = Alignment.CenterVertically) { LoadingIndicator(Modifier.size(28.dp)); Spacer(Modifier.width(8.dp)); Ayuda(stringResource(R.string.ruta_calculando)) }
                                "ok" -> Ayuda(stringResource(R.string.ruta_calculada)); "sin" -> ErrorTxt(stringResource(R.string.ruta_sin_senal)) }
                        }
                        Tarjeta(stringResource(R.string.ubicacion), Icons.Rounded.Map) {
                            if (a != null && b != null) MapaParadas(a, b, emptyList(), emptyList(), Modifier.fillMaxWidth().height(260.dp).clip(MaterialTheme.shapes.large))
                            else Ayuda(stringResource(R.string.ruta_sin_coords))
                        }
                    }
                    pto || ciu -> {
                        if (pto) Tarjeta(stringResource(R.string.tipo), iconoPunto(tipoPt).first) {
                            FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp)) { TIPOS_PUNTO.forEach { t -> val (ic, col) = iconoPunto(t)
                                FilterChip(tipoPt == t, { tipoPt = t }, label = { Text(nombreTipoPunto(t)) }, leadingIcon = { Icon(if (tipoPt == t) Icons.Rounded.Check else ic, null, Modifier.size(FilterChipDefaults.IconSize), tint = col) }) } }
                        }
                        Tarjeta(stringResource(R.string.datos_lugar), Icons.Rounded.Place) {
                            CampoCat(v, "nombre", R.string.nombre, Icons.Rounded.Place, error = err("nombre"), palabras = true)
                            // 1.5.40 (dueño: «en ciudad falta la abreviación»): código de 3 letras de la ciudad (el que usan la guía y las tarjetas: VRO → SAT)
                            if (ciu) CampoCat(v, "codigo", R.string.codigo_ciudad, Icons.Rounded.Tag, mayus = true)
                            if (ciu) CampoCat(v, "estado", R.string.estado_region, Icons.Rounded.Map, palabras = true)
                            if (pto) Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) { CampoCat(v, "via", R.string.via, Icons.Rounded.AddRoad, modifier = Modifier.weight(1.4f)); CampoCat(v, "km", R.string.km, null, KeyboardType.Decimal, modifier = Modifier.weight(1f)) }
                            if (pto && tipoPt in listOf("riesgo", "prohibida")) CampoCat(v, "radio", R.string.radio_m, Icons.Rounded.Radar, KeyboardType.Number)
                        }
                        Tarjeta(stringResource(R.string.ubicacion), Icons.Rounded.MyLocation) {
                            CampoGps(v["coords"].orEmpty(), { v["coords"] = it; malo = null }, false)
                            err("coords")?.let { ErrorTxt(it) }
                            // 1.5.39: marcar en el mapa, como en la web (buscar por nombre o tocar el mapa)
                            FilledTonalButton({ enMapa = true }, modifier = Modifier.fillMaxWidth(), shapes = ButtonDefaults.shapes()) { Icon(Icons.Rounded.Map, null); Spacer(Modifier.width(8.dp)); Text(stringResource(R.string.marcar_mapa)) }
                        }
                    }
                    else -> {
                        Tarjeta(stringResource(R.string.datos_destinatario), Icons.Rounded.Person) {
                            CampoCat(v, "nombre", R.string.nombre_opcional, Icons.Rounded.Person, palabras = true)
                            CampoCat(v, "correo", R.string.correo, Icons.Rounded.Email, KeyboardType.Email, error = err("correo"))
                            com.custodiapp.campo.ui.CampoTelegram(v["telegram"].orEmpty(), { v["telegram"] = it }, stringResource(R.string.tg_opcional), Modifier.fillMaxWidth())
                            com.custodiapp.campo.ui.CampoTelefono(v["tel"].orEmpty(), { v["tel"] = it }, stringResource(R.string.wa_opcional), Modifier.fillMaxWidth())
                        }
                        Tarjeta(stringResource(R.string.canales_defecto), Icons.Rounded.Campaign) {
                            fun sinDato(k: String) = (k == "tg" && v["telegram"].orEmpty().isBlank()) || ((k == "wa" || k == "sms") && v["tel"].orEmpty().isBlank())
                            FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                CANALES.forEach { (k, r, ic) -> val on = canal[k] == true && !sinDato(k)
                                    FilterChip(on, { canal[k] = canal[k] != true }, enabled = !sinDato(k), label = { Text(stringResource(r).replaceFirstChar { it.uppercase() }) }, leadingIcon = { Icon(if (on) Icons.Rounded.Check else ic, null, Modifier.size(FilterChipDefaults.IconSize)) }) }
                            }
                            Ayuda(stringResource(R.string.canales_ayuda))
                            if (CANALES.any { (k, _, _) -> sinDato(k) }) Ayuda(stringResource(R.string.falta_dato_canal))
                            if (CANALES.none { (k, _, _) -> canal[k] == true && !sinDato(k) }) ErrorTxt(stringResource(R.string.sin_canal_dest))
                        }
                        val nombresCli = remember(e.docs) { (e.docs.optJSONObject("catalogo/general")?.optJSONArray("clientes")?.let { a -> (0 until a.length()).mapNotNull { a.optJSONObject(it)?.optString("nombre")?.takeIf { n -> n.isNotBlank() } } } ?: emptyList()) }
                        Tarjeta(stringResource(R.string.dest_clientes), Icons.Rounded.Business) {
                            Ayuda(stringResource(R.string.dest_clientes_ayuda))
                            // 1.5.40 (dueño: «lo mismo para clientes de este destinatario»): buscador y los elegidos primero
                            var qc by remember(idx) { mutableStateOf("") }
                            val todosCli = (nombresCli + cliSel.filter { c -> nombresCli.none { it.equals(c, true) } }).distinct()
                            if (todosCli.size > 8) com.custodiapp.campo.ui.CampoBusqueda(qc, { qc = it }, stringResource(R.string.buscar))
                            Text(stringResource(R.string.n_seleccionados, cliSel.size), style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.primary)
                            val tc = qc.trim().lowercase(); val vistosCli = todosCli.filter { tc.isEmpty() || it.lowercase().contains(tc) }.sortedByDescending { n -> cliSel.any { it.equals(n, true) } }
                            if (vistosCli.isEmpty()) Ayuda(stringResource(R.string.sin_resultados))
                            FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                                vistosCli.forEach { n -> val on = cliSel.any { it.equals(n, true) }
                                    FilterChip(on, { if (on) cliSel.removeAll { it.equals(n, true) } else cliSel.add(n) }, label = { Text(n) }, leadingIcon = if (on) ({ Icon(Icons.Rounded.Check, null, Modifier.size(FilterChipDefaults.IconSize)) }) else null) }
                            }
                        }
                        Tarjeta(stringResource(R.string.dest_auto), Icons.Rounded.AutoMode) {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Text(stringResource(R.string.dest_auto_ayuda), Modifier.weight(1f), style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant); Spacer(Modifier.width(12.dp))
                                Switch(auto, { auto = it }, thumbContent = { if (auto) Icon(Icons.Rounded.Check, null, Modifier.size(SwitchDefaults.IconSize)) })
                            }
                        }
                    }
                }
            }
        }
        if (enMapa) DialogoElegirPunto(v["nombre"].orEmpty().ifBlank { stringResource(R.string.marcar_mapa) }, v["coords"].orEmpty(), v["coords"].orEmpty(), v["nombre"].orEmpty(), { enMapa = false }) { c, nom -> v["coords"] = c; if (v["nombre"].orEmpty().isBlank()) v["nombre"] = nom; enMapa = false; malo = null }
        if (borrar) { val nom = (if (ruta) x0.optString("origen") + " → " + x0.optString("destino") else x0.optString("nombre").ifBlank { x0.optString("correo") })
            com.custodiapp.campo.ui.DialogoAncho(onDismissRequest = { borrar = false }, icon = { Icon(Icons.Rounded.Delete, null, tint = Tono.rojo) },
                title = { Text(stringResource(R.string.eliminar_confirmar_t, nom)) }, text = { Text(stringResource(R.string.eliminar_confirmar)) },
                confirmButton = { Button({ borrar = false; eliminar() }, colors = ButtonDefaults.buttonColors(containerColor = MaterialTheme.colorScheme.error, contentColor = MaterialTheme.colorScheme.onError), shapes = ButtonDefaults.shapes()) { Text(stringResource(R.string.eliminar)) } },
                dismissButton = { TextButton({ borrar = false }, shapes = ButtonDefaults.shapes()) { Text(stringResource(R.string.cancelar)) } }) }
    }
}

/** Canales de un destinatario: clave, nombre e ícono. */
private val CANALES = listOf(Triple("mail", R.string.canal_correo, Icons.Rounded.Email), Triple("tg", R.string.canal_telegram, Icons.AutoMirrored.Rounded.Send),
    Triple("wa", R.string.canal_whatsapp, Icons.AutoMirrored.Rounded.Chat), Triple("sms", R.string.canal_sms, Icons.Rounded.Sms))

/** Íconos de los canales activos de un destinatario (en la lista). */
@Composable
private fun CanalesFila(x: JSONObject) {
    val on = CANALES.filter { (k, _, _) -> x.opt(k) != false && when (k) { "tg" -> x.optString("telegram").isNotBlank(); "wa", "sms" -> x.optString("tel").isNotBlank(); else -> true } }
    if (on.isNotEmpty()) Row(Modifier.padding(top = 4.dp), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
        on.forEach { (_, r, ic) -> Icon(ic, stringResource(r), Modifier.size(16.dp), tint = MaterialTheme.colorScheme.primary) }
    }
}

@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
private fun Tarjeta(t: String, icono: ImageVector, c: @Composable ColumnScope.() -> Unit) {
    Card(shape = MaterialTheme.shapes.extraLarge, colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceContainerLow), modifier = Modifier.fillMaxWidth()) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Box(Modifier.size(36.dp).background(MaterialTheme.colorScheme.primaryContainer, MaterialShapes.Cookie6Sided.toShape()), contentAlignment = Alignment.Center) { Icon(icono, null, Modifier.size(20.dp), tint = MaterialTheme.colorScheme.onPrimaryContainer) }
                Spacer(Modifier.width(12.dp)); Text(t, style = MaterialTheme.typography.titleMediumEmphasized, color = MaterialTheme.colorScheme.primary)
            }
            c()
        }
    }
}

@Composable
private fun CampoCat(v: SnapshotStateMap<String, String>, k: String, r: Int, icono: ImageVector?, tipo: KeyboardType = KeyboardType.Text, error: String? = null, mayus: Boolean = false, palabras: Boolean = false, modifier: Modifier = Modifier.fillMaxWidth()) {
    OutlinedTextField(v[k].orEmpty(), { v[k] = if (mayus) it.uppercase() else it }, label = { Text(stringResource(r)) }, singleLine = true, isError = error != null,
        supportingText = error?.let { { Text(it) } }, leadingIcon = icono?.let { { Icon(it, null, tint = if (error != null) MaterialTheme.colorScheme.error else MaterialTheme.colorScheme.primary) } },
        keyboardOptions = KeyboardOptions(keyboardType = tipo, capitalization = when { mayus -> KeyboardCapitalization.Characters; palabras -> KeyboardCapitalization.Words; else -> KeyboardCapitalization.None }),
        shape = MaterialTheme.shapes.large, modifier = modifier)
}

@Composable private fun Ayuda(t: String) = Text(t, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
@Composable private fun ErrorTxt(t: String) = Text(t, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.error)

/** Lista vacía: ícono grande en forma Expressive y el texto, en vez de una pantalla en blanco. */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
private fun ListaVacia(t: String) {
    Column(Modifier.fillMaxWidth().padding(vertical = 40.dp), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(12.dp)) {
        Box(Modifier.size(72.dp).background(MaterialTheme.colorScheme.secondaryContainer, MaterialShapes.Cookie9Sided.toShape()), contentAlignment = Alignment.Center) { Icon(Icons.Rounded.Inbox, null, Modifier.size(36.dp), tint = MaterialTheme.colorScheme.onSecondaryContainer) }
        Text(t, style = MaterialTheme.typography.bodyLarge, color = MaterialTheme.colorScheme.onSurfaceVariant)
    }
}

/** Ícono y color de cada tipo de punto (lista y chips). */
private fun iconoPunto(t: String): Pair<ImageVector, Color> = when (t) { "riesgo", "prohibida" -> Icons.Rounded.Warning to Tono.rojo; "peaje" -> Icons.Rounded.Toll to Tono.ambar
    "estacion" -> Icons.Rounded.LocalGasStation to Tono.verde; "descanso" -> Icons.Rounded.Hotel to Tono.morado; "base" -> Icons.Rounded.Warehouse to Tono.azul; "cliente" -> Icons.Rounded.Business to Tono.morado; else -> Icons.Rounded.Place to Tono.naranja }

/** Tipos de punto de la web (TIPOS_PUNTO). */
internal val TIPOS_PUNTO = listOf("control", "peaje", "estacion", "descanso", "base", "cliente", "referencia", "riesgo", "prohibida")
@Composable
internal fun nombreTipoPunto(t: String): String = stringResource(when (t) { "peaje" -> R.string.pt_peaje; "estacion" -> R.string.pt_estacion; "descanso" -> R.string.pt_descanso; "base" -> R.string.pt_base
    "cliente" -> R.string.pt_cliente; "referencia" -> R.string.pt_referencia; "riesgo" -> R.string.pt_riesgo; "prohibida" -> R.string.pt_prohibida; else -> R.string.pt_control })
