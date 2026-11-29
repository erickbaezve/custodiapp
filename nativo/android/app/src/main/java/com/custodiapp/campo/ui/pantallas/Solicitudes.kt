package com.custodiapp.campo.ui.pantallas

import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.*
import androidx.compose.material.icons.automirrored.rounded.Send
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import com.custodiapp.campo.R
import com.custodiapp.campo.data.*
import com.custodiapp.campo.ui.Tono
import kotlinx.coroutines.launch
import org.json.JSONObject

/** 1.5.16: solicitudes de los clientes (portal y visitantes): pendientes primero; «Crear servicio» con los datos ya puestos o «Rechazar» con el motivo. */
fun solicitudes(docs: JSONObject): List<Pair<String, JSONObject>> = docs.keys().asSequence().filter { Regex("^solicitudes/[^/]+$").matches(it) }
    .mapNotNull { k -> docs.optJSONObject(k)?.let { k.substringAfter('/') to it } }
    .sortedWith(compareBy<Pair<String, JSONObject>> { it.second.optString("estado") != "pendiente" }.thenByDescending { it.second.optString("t") }).toList()

@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun PantallaSolicitudes(e: Estado, aviso: SnackbarHostState, cerrar: () -> Unit) {
    val L = remember(e.docs) { solicitudes(e.docs).take(60) }; val ctx = LocalContext.current
    var crear by remember { mutableStateOf<Pair<String, JSONObject>?>(null) }; var rechazar by remember { mutableStateOf<String?>(null) }; var motivo by remember { mutableStateOf("") }
    fun marcar(id: String, c: JSONObject) { Campo.encolarDoc("update", "solicitudes/$id", c.put("revisadoPor", Campo.almacen.uid).put("revisadoNombre", Campo.almacen.nombre).put("revisadoEn", ahoraIso())); Campo.pronto() }
    Dialog(onDismissRequest = cerrar, properties = DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)) {
        Scaffold(topBar = { TopAppBar(title = { Text(stringResource(R.string.solicitudes) + " · " + L.count { it.second.optString("estado") == "pendiente" }) }, navigationIcon = { com.custodiapp.campo.ui.BotonAtras(cerrar) }) }) { pad ->
            LazyColumn(Modifier.fillMaxSize().padding(pad), contentPadding = PaddingValues(16.dp, 8.dp, 16.dp, 40.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                if (L.isEmpty()) item { Text(stringResource(R.string.sin_solicitudes), Modifier.padding(24.dp)) }
                items(L, key = { it.first }) { (id, x) ->
                    val est = x.optString("estado"); val pend = est == "pendiente"
                    val (cE, tE) = when (est) { "aceptada" -> Tono.verde to Color.White; "rechazada" -> Tono.rojo to Color.White; else -> Tono.ambar to Color(0xFF231A00) }
                    Card(shape = MaterialTheme.shapes.extraLarge, colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceContainerLow)) {
                        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Text(x.optString("origen").substringBefore(" (") + " → " + x.optString("destino").substringBefore(" ("), style = MaterialTheme.typography.titleMediumEmphasized, modifier = Modifier.weight(1f))
                                Surface(shape = MaterialTheme.shapes.small, color = cE, contentColor = tE) { Text(stringResource(when (est) { "aceptada" -> R.string.sol_aceptada; "rechazada" -> R.string.sol_rechazada; else -> R.string.sol_pendiente }), Modifier.padding(horizontal = 8.dp, vertical = 2.dp), style = MaterialTheme.typography.labelMedium) }
                            }
                            Text(listOf(x.optString("cliente"), x.optString("fecha").takeIf { it.isNotBlank() }?.let { stringResource(R.string.fecha_salida) + " " + fechaHora(it, ctx) }, x.optString("carga"),
                                x.optInt("camiones", 1).takeIf { it > 1 }?.let { stringResource(R.string.camiones_n, it) }).filterNotNull().filter { it.isNotBlank() }.joinToString(" · "), style = MaterialTheme.typography.bodyMedium)
                            if (x.optString("notas").isNotBlank()) Text(x.optString("notas"), style = MaterialTheme.typography.bodySmall)
                            if (x.optString("contacto").isNotBlank()) Text("☎ " + x.optString("contacto"), style = MaterialTheme.typography.bodySmall)
                            if (est == "aceptada" && x.optString("numero").isNotBlank()) Text("✅ " + x.optString("numero"), style = MaterialTheme.typography.labelLarge, color = Tono.verde)
                            if (est == "rechazada" && x.optString("motivo").isNotBlank()) Text(stringResource(R.string.motivo, x.optString("motivo")), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.error)
                            Text(x.optString("nombre") + " · " + fechaHora(x.optString("t"), ctx), style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                            if (pend) Row(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.padding(top = 6.dp)) {
                                Button(onClick = { crear = id to x }, modifier = Modifier.weight(1f), shapes = ButtonDefaults.shapes(), colors = ButtonDefaults.buttonColors(containerColor = Tono.verde, contentColor = Color.White)) { Icon(Icons.Rounded.Add, null); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.crear_servicio)) }
                                OutlinedButton(onClick = { rechazar = id; motivo = "" }, modifier = Modifier.weight(1f), shapes = ButtonDefaults.shapes()) { Text(stringResource(R.string.rechazar)) }
                            }
                        }
                    }
                }
            }
        }
    }
    crear?.let { (id, x) -> DialogoNuevoServicio(e, aviso, null, x, { sid, num -> marcar(id, JSONObject().put("estado", "aceptada").put("servicioId", sid).put("numero", num)) }) { crear = null } }
    rechazar?.let { id -> AlertDialog(properties = androidx.compose.ui.window.DialogProperties(usePlatformDefaultWidth = false), modifier = androidx.compose.ui.Modifier.fillMaxWidth().padding(horizontal = 16.dp), onDismissRequest = { rechazar = null }, title = { Text(stringResource(R.string.rechazar)) },
        text = { OutlinedTextField(motivo, { motivo = it }, label = { Text(stringResource(R.string.motivo_rechazo)) }, minLines = 2, modifier = Modifier.fillMaxWidth()) },
        confirmButton = { TextButton({ if (motivo.isNotBlank()) { marcar(id, JSONObject().put("estado", "rechazada").put("motivo", motivo.trim().take(300))); rechazar = null } }, enabled = motivo.isNotBlank()) { Text(stringResource(R.string.rechazar)) } },
        dismissButton = { TextButton({ rechazar = null }) { Text(stringResource(R.string.cancelar)) } }) }
}

/** 1.5.16: el visitante (cliente) pide un servicio, como en el portal de la web. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun DialogoSolicitar(e: Estado, aviso: SnackbarHostState, cerrar: () -> Unit) {
    val alc = rememberCoroutineScope(); val ctx = LocalContext.current
    val perfil = e.docs.optJSONObject("perfiles/" + Campo.almacen.uid) ?: JSONObject()
    val empresas = lista(perfil.opt("empresas")).ifEmpty { clientesCat(e.docs) }; val ciudades = remember(e.docs) { ciudadesCat(e.docs) }
    var cliente by remember { mutableStateOf(empresas.firstOrNull().orEmpty()) }; var origen by remember { mutableStateOf("") }; var destino by remember { mutableStateOf("") }
    var fecha by remember { mutableStateOf(java.time.LocalDate.now().plusDays(1).toString()) }; var carga by remember { mutableStateOf("") }; var camiones by remember { mutableStateOf("1") }
    var contacto by remember { mutableStateOf(perfil.optString("tel")) }; var notas by remember { mutableStateOf("") }; var err by remember { mutableStateOf("") }
    Dialog(onDismissRequest = cerrar, properties = DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)) {
        Scaffold(topBar = { TopAppBar(title = { Text(stringResource(R.string.solicitar_servicio)) }, navigationIcon = { IconButton(cerrar) { Icon(Icons.Rounded.Close, stringResource(R.string.cancelar)) } }) },
            floatingActionButton = { ExtendedFloatingActionButton(text = { Text(stringResource(R.string.enviar)) }, icon = { Icon(androidx.compose.material.icons.Icons.AutoMirrored.Rounded.Send, null) }, containerColor = Tono.morado, contentColor = Color.White, onClick = {
                if (cliente.isBlank() || origen.isBlank() || destino.isBlank()) { err = ctx.getString(R.string.err_sol); return@ExtendedFloatingActionButton }
                Campo.guardarRegistro("solicitudes", null, JSONObject().put("uid", Campo.almacen.uid).put("nombre", Campo.almacen.nombre).put("cliente", cliente.trim()).put("origen", origen.trim()).put("destino", destino.trim())
                    .put("fecha", fecha).put("carga", carga.trim()).put("camiones", (camiones.toIntOrNull() ?: 1).coerceAtLeast(1)).put("contacto", contacto.trim()).put("notas", notas.trim().take(600)).put("estado", "pendiente").put("t", ahoraIso()))
                cerrar(); alc.launch { aviso.showSnackbar(ctx.getString(R.string.solicitud_enviada)) } }) }) { pad ->
            Column(Modifier.fillMaxSize().padding(pad).imePadding().verticalScroll(rememberScrollState()).padding(16.dp, 8.dp, 16.dp, 120.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                BloqueForm(Icons.Rounded.Business, stringResource(R.string.empresa), Tono.morado) { CampoLista(cliente, { cliente = it }, stringResource(R.string.empresa), Icons.Rounded.Business, empresas) }
                BloqueForm(Icons.Rounded.Route, stringResource(R.string.lugar_salida) + " → " + stringResource(R.string.lugar_destino), Tono.azul) {
                    CampoLista(origen, { origen = it }, stringResource(R.string.lugar_salida), Icons.Rounded.TripOrigin, ciudades, Tono.azul)
                    CampoLista(destino, { destino = it }, stringResource(R.string.lugar_destino), Icons.Rounded.Flag, ciudades, Tono.rojo)
                }
                BloqueForm(Icons.Rounded.Inventory2, stringResource(R.string.carga), Tono.ambar) {
                    OutlinedTextField(fecha, { fecha = it.take(10) }, label = { Text(stringResource(R.string.fecha_salida)) }, singleLine = true, shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth())
                    OutlinedTextField(carga, { carga = it }, label = { Text(stringResource(R.string.carga)) }, singleLine = true, shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth())
                    OutlinedTextField(camiones, { camiones = it.filter { c -> c.isDigit() }.take(2) }, label = { Text(stringResource(R.string.num_camiones)) }, singleLine = true, shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth())
                    OutlinedTextField(contacto, { contacto = it }, label = { Text(stringResource(R.string.contacto)) }, singleLine = true, shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth())
                    OutlinedTextField(notas, { notas = it }, label = { Text(stringResource(R.string.notas)) }, minLines = 2, shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth())
                }
                if (err.isNotEmpty()) Text(err, color = MaterialTheme.colorScheme.error)
            }
        }
    }
}

/** 1.5.16: analítica rápida de la sala (lo esencial del tablero de la web). */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun PantallaAnalitica(e: Estado, cerrar: () -> Unit) {
    val hoy = java.time.LocalDate.now().toString(); val mes = hoy.take(7)
    val S = remember(e.docs) { e.docs.keys().asSequence().filter { Regex("^servicios/[^/]+$").matches(it) }.mapNotNull { k -> e.docs.optJSONObject(k)?.let { Servicio(k.substringAfter('/'), it) } }.toList() }
    val ent = S.filter { it.estado == "entregado" }; val entHoy = ent.count { it.entregadoEn.startsWith(hoy) }; val entMes = ent.filter { it.entregadoEn.startsWith(mes) }
    val datos = listOf(Triple(R.string.tab_en_ruta, S.count { it.estado in setOf("ruta", "detenido", "novedad") }, Tono.azul), Triple(R.string.tab_programados, S.count { it.estado in setOf("programado", "cargue") }, Tono.ambar),
        Triple(R.string.con_novedad, S.count { it.estado == "novedad" }, Tono.rojo), Triple(R.string.sala_aprobar, porAprobar(e.docs).size, Tono.naranja),
        Triple(R.string.entregados_hoy, entHoy, Tono.verde), Triple(R.string.entregados_mes, entMes.size, Tono.verde))
    val top = entMes.groupingBy { it.cliente.ifBlank { "—" } }.eachCount().entries.sortedByDescending { it.value }.take(6)
    Dialog(onDismissRequest = cerrar, properties = DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)) {
        Scaffold(topBar = { TopAppBar(title = { Text(stringResource(R.string.analitica)) }, navigationIcon = { com.custodiapp.campo.ui.BotonAtras(cerrar) }) }) { pad ->
            Column(Modifier.fillMaxSize().padding(pad).verticalScroll(rememberScrollState()).padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                datos.chunked(2).forEach { par -> Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) { par.forEach { (r, n, c) ->
                    Card(Modifier.weight(1f), shape = MaterialTheme.shapes.extraLarge, colors = CardDefaults.cardColors(containerColor = c.copy(alpha = .14f))) {
                        Column(Modifier.padding(16.dp)) { Text(n.toString(), style = MaterialTheme.typography.displaySmall, color = c); Text(stringResource(r), style = MaterialTheme.typography.labelLarge) } } } } }
                if (top.isNotEmpty()) {
                    Text(stringResource(R.string.top_clientes), style = MaterialTheme.typography.titleMediumEmphasized, color = MaterialTheme.colorScheme.primary)
                    val max = top.first().value.toFloat()
                    top.forEach { (cli, n) -> Column { Row { Text(cli, Modifier.weight(1f), maxLines = 1); Text(n.toString(), style = MaterialTheme.typography.labelLarge) }
                        LinearProgressIndicator(progress = { n / max }, modifier = Modifier.fillMaxWidth().padding(top = 4.dp), color = Tono.morado) } }
                }
            }
        }
    }
}
