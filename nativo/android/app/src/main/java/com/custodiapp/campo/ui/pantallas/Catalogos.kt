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
    val cli = tipo == "clientes"; val ruta = tipo == "rutas"; val pto = tipo == "puntos"; val cat = cli || ruta || pto
    val doc = if (cat) "catalogo/general" else "config/general"
    val puede = cat || Campo.almacen.rol == "admin"
    val L = remember(e.docs) { e.docs.optJSONObject(doc)?.optJSONArray(tipo)?.let { a -> (0 until a.length()).mapNotNull { a.optJSONObject(it) } } ?: emptyList() }
    var q by remember { mutableStateOf("") }; var editar by remember { mutableStateOf<Int?>(null) } // -1 nuevo
    fun guardar(N: List<JSONObject>) { Campo.encolarDoc("update", doc, JSONObject().put(tipo, JSONArray(N))); Campo.pronto() }
    Dialog(onDismissRequest = cerrar, properties = DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)) {
        Scaffold(topBar = { TopAppBar(title = { Text(stringResource(when { cli -> R.string.reg_clientes; ruta -> R.string.reg_rutas; pto -> R.string.reg_puntos; else -> R.string.reg_destinatarios }) + " · " + L.size) }, navigationIcon = { com.custodiapp.campo.ui.BotonAtras(cerrar) }) },
            floatingActionButton = { if (puede) FloatingActionButton({ editar = -1 }, containerColor = Tono.morado, contentColor = Color.White) { Icon(Icons.Rounded.Add, stringResource(if (cli) R.string.nuevo_cliente else R.string.nuevo_destinatario)) } }) { pad ->
            LazyColumn(Modifier.fillMaxSize().padding(pad), contentPadding = PaddingValues(16.dp, 8.dp, 16.dp, 120.dp), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                item { com.custodiapp.campo.ui.CampoBusqueda(q, { q = it }, stringResource(R.string.buscar), Modifier.fillMaxWidth().padding(bottom = 8.dp)) }
                if (!puede) item { Text(stringResource(R.string.solo_coordinador), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.padding(bottom = 8.dp)) }
                val t = q.trim().lowercase(); val F = L.withIndex().filter { (_, x) -> t.isEmpty() || x.toString().lowercase().contains(t) }
                itemsIndexed(F, key = { _, it -> it.index }) { i, (idx, x) ->
                    val n = if (ruta) x.optString("origen") + " → " + x.optString("destino") else x.optString("nombre").ifBlank { x.optString("correo") }
                    ListItem(onClick = { if (puede) editar = idx }, shapes = ListItemDefaults.segmentedShapes(i, F.size), colors = com.custodiapp.campo.ui.coloresSegmento(),
                        leadingContent = { if (ruta || pto) { // 1.5.29: ícono propio (las iniciales «B→» se veían mal)
                                val (ic, col) = if (ruta) Icons.Rounded.Route to Tono.azul else when (x.optString("tipo", "control")) { "riesgo", "prohibida" -> Icons.Rounded.Warning to Tono.rojo; "peaje" -> Icons.Rounded.Toll to Tono.ambar
                                    "estacion" -> Icons.Rounded.LocalGasStation to Tono.verde; "descanso" -> Icons.Rounded.Hotel to Tono.morado; "base" -> Icons.Rounded.Warehouse to Tono.azul; "cliente" -> Icons.Rounded.Business to Tono.morado; else -> Icons.Rounded.Place to Tono.naranja }
                                Box(Modifier.size(40.dp).background(col.copy(alpha = .16f), androidx.compose.foundation.shape.CircleShape), contentAlignment = Alignment.Center) { Icon(ic, null, tint = col) }
                            } else com.custodiapp.campo.ui.Avatar(n, 40) },
                        supportingContent = { Text(if (ruta) listOf(x.optString("km").takeIf { it.isNotBlank() }?.let { "$it km" }, x.optString("horas").takeIf { it.isNotBlank() }?.let { "$it h" }).filterNotNull().joinToString(" · ")
                            else if (pto) listOf(nombreTipoPunto(x.optString("tipo", "control")), x.optString("via"), x.optString("coords")).filter { it.isNotBlank() }.joinToString(" · ")
                            else if (cli) listOf(x.optString("abrev"), x.optString("ciudad"), x.optString("tel")).filter { it.isNotBlank() }.joinToString(" · ")
                            else listOf(x.optString("correo"), x.optString("telegram"), x.optString("tel")).filter { it.isNotBlank() }.joinToString(" · "), maxLines = 1) },
                        trailingContent = { if (!cli && x.optBoolean("auto")) Icon(Icons.Rounded.AutoMode, stringResource(R.string.dest_auto), tint = Tono.verde) }) { Text(n, style = MaterialTheme.typography.titleMedium, maxLines = 1) }
                }
            }
        }
    }
    editar?.let { idx ->
        val x0 = L.getOrNull(idx) ?: JSONObject()
        val campos = if (ruta) listOf("origen" to R.string.lugar_salida, "destino" to R.string.lugar_destino, "km" to R.string.km, "horas" to R.string.horas)
            else if (pto) listOf("nombre" to R.string.nombre, "coords" to R.string.gps_campo, "via" to R.string.via, "km" to R.string.km, "radio" to R.string.radio_m)
            else if (cli) listOf("nombre" to R.string.cliente, "abrev" to R.string.abrev, "rif" to R.string.rif, "contacto" to R.string.contacto, "tel" to R.string.telefono, "correo" to R.string.correo, "ciudad" to R.string.ciudad)
            else listOf("nombre" to R.string.nombre_opcional, "correo" to R.string.correo, "telegram" to R.string.tg_opcional, "tel" to R.string.wa_opcional)
        val v = remember(idx) { mutableStateMapOf<String, String>().apply { campos.forEach { (k, _) -> put(k, x0.optString(k)) }; put("clientes", lista(x0.opt("clientes")).joinToString(", ")) } }
        var auto by remember(idx) { mutableStateOf(x0.optBoolean("auto")) }; var tipoPt by remember(idx) { mutableStateOf(x0.optString("tipo", "control")) }; var malo by remember(idx) { mutableStateOf(false) }
        com.custodiapp.campo.ui.DialogoAncho(onDismissRequest = { editar = null }, title = { Text(stringResource(if (idx < 0) (when { cli -> R.string.nuevo_cliente; ruta -> R.string.nueva_ruta; pto -> R.string.nuevo_punto; else -> R.string.nuevo_destinatario }) else R.string.guardar_cambios)) },
            text = { Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                if (pto) { Text(stringResource(R.string.tipo), style = MaterialTheme.typography.labelLarge)
                    androidx.compose.foundation.layout.FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp)) { TIPOS_PUNTO.forEach { t -> androidx.compose.material3.FilterChip(tipoPt == t, { tipoPt = t }, label = { Text(nombreTipoPunto(t)) }) } } }
                val ciudades = remember(e.docs) { com.custodiapp.campo.data.ciudadesCat(e.docs) }
                campos.forEach { (k, r) -> when {
                    ruta && (k == "origen" || k == "destino") -> CampoLista(v[k].orEmpty(), { v[k] = it }, stringResource(r), if (k == "origen") Icons.Rounded.TripOrigin else Icons.Rounded.Flag, ciudades)
                    pto && k == "coords" -> CampoGps(v[k].orEmpty(), { v[k] = it; malo = false }, false)
                    pto && k == "radio" && tipoPt !in listOf("riesgo", "prohibida") -> {}
                    else -> OutlinedTextField(v[k].orEmpty(), { v[k] = it }, label = { Text(stringResource(r)) }, singleLine = true, isError = malo && k == "nombre", shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth()) } }
                if (!cat) {
                    OutlinedTextField(v["clientes"].orEmpty(), { v["clientes"] = it }, label = { Text(stringResource(R.string.clientes_coma)) }, shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth())
                    Row(verticalAlignment = Alignment.CenterVertically) { Switch(auto, { auto = it }); Spacer(Modifier.width(10.dp)); Text(stringResource(R.string.dest_auto), style = MaterialTheme.typography.bodyMedium) }
                }
            } },
            confirmButton = { TextButton({
                val ok = when { ruta -> v["origen"].orEmpty().isNotBlank() && v["destino"].orEmpty().isNotBlank() && v["origen"]!!.trim() != v["destino"]!!.trim()
                    pto -> v["nombre"].orEmpty().isNotBlank() && com.custodiapp.campo.data.parCoords(v["coords"].orEmpty()) != null
                    cli -> v["nombre"].orEmpty().isNotBlank(); else -> com.custodiapp.campo.data.correoValido(v["correo"].orEmpty()) }
                malo = !ok
                if (ok) { val x = JSONObject(x0.toString()); campos.forEach { (k, _) -> x.put(k, v[k].orEmpty().trim()) }
                    if (pto) { x.put("tipo", tipoPt); if (!x.has("id")) x.put("id", java.lang.Long.toString(System.currentTimeMillis(), 36)); if (tipoPt in listOf("riesgo", "prohibida")) x.put("radio", (v["radio"].orEmpty().toIntOrNull() ?: 500).coerceIn(50, 20000)) else x.remove("radio") }
                    if (cli) x.put("abrev", v["abrev"].orEmpty().uppercase().filter { it.isLetterOrDigit() }.take(4)) else if (!cat) { x.put("correo", v["correo"].orEmpty().trim().lowercase()); x.put("auto", auto); x.put("clientes", JSONArray(lista(v["clientes"]))) }
                    guardar(if (idx < 0) L + x else L.mapIndexed { j, y -> if (j == idx) x else y }); editar = null } }) { Text(stringResource(R.string.guardar)) } },
            dismissButton = { Row {
                if (idx >= 0) TextButton({ guardar(L.filterIndexed { j, _ -> j != idx }); editar = null }) { Text(stringResource(R.string.eliminar), color = MaterialTheme.colorScheme.error) }
                TextButton({ editar = null }) { Text(stringResource(R.string.cancelar)) } } })
    }
}

/** Tipos de punto de la web (TIPOS_PUNTO). */
internal val TIPOS_PUNTO = listOf("control", "peaje", "estacion", "descanso", "base", "cliente", "referencia", "riesgo", "prohibida")
@Composable
internal fun nombreTipoPunto(t: String): String = stringResource(when (t) { "peaje" -> R.string.pt_peaje; "estacion" -> R.string.pt_estacion; "descanso" -> R.string.pt_descanso; "base" -> R.string.pt_base
    "cliente" -> R.string.pt_cliente; "referencia" -> R.string.pt_referencia; "riesgo" -> R.string.pt_riesgo; "prohibida" -> R.string.pt_prohibida; else -> R.string.pt_control })
