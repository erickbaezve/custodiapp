package com.custodiapp.campo.ui.pantallas

import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Check
import androidx.compose.material.icons.rounded.Edit
import androidx.compose.material.icons.rounded.PhotoCamera
import androidx.compose.material.icons.rounded.PhotoLibrary
import androidx.compose.ui.Alignment
import com.custodiapp.campo.data.Campo
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import com.custodiapp.campo.R
import androidx.compose.material.icons.rounded.ContentPaste
import androidx.compose.foundation.layout.fillMaxWidth
import com.custodiapp.campo.data.NOVEDADES
import com.custodiapp.campo.data.estadoDe
import com.custodiapp.campo.ui.FormaEstado
import com.custodiapp.campo.ui.Tono
import com.custodiapp.campo.ui.nombreEstado
import com.custodiapp.campo.ui.nombreNovedad
import kotlinx.coroutines.launch
import org.json.JSONObject

/**
 * 1.5.8: corregir un reporte que sigue pendiente. La sala lo revisa y aprueba con los cambios; el custodio o chofer corrige el suyo.
 * guardar(cambios) devuelve null si salió bien o el mensaje de error.
 */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun HojaEditarReporte(p: JSONObject, sala: Boolean, cerrar: () -> Unit, guardar: suspend (JSONObject) -> String?) {
    val alc = rememberCoroutineScope(); val ctx = androidx.compose.ui.platform.LocalContext.current
    // 1.5.18: tomar otra vez la ubicación (GPS en vivo o el último reporte del custodio o chofer) y agregar fotos
    val sv = remember { Campo.almacen.docs().optJSONObject("servicios/" + p.optString("servicioId"))?.let { com.custodiapp.campo.data.Servicio(p.optString("servicioId"), it) } }
    val fotos = remember { mutableStateListOf<String>().apply { val a = p.optJSONArray("fotos"); if (a != null) for (i in 0 until a.length()) add(a.optString(i)) } }
    var subiendo by remember { mutableStateOf(false) }
    fun subir(f: java.io.File) { subiendo = true; alc.launch {
        try { val (mx, q) = com.custodiapp.campo.data.Fotos.calidad(Campo.marca()); val b = kotlinx.coroutines.withContext(kotlinx.coroutines.Dispatchers.IO) { com.custodiapp.campo.data.Fotos.comprimir(f, mx, q) }; fotos.add(Campo.subirFotoFicha(b, "reportes")) }
        catch (x: Throwable) { if (x is kotlinx.coroutines.CancellationException) throw x } finally { f.delete(); subiendo = false } } }
    var pendF by remember { mutableStateOf<java.io.File?>(null) }
    val camara = androidx.activity.compose.rememberLauncherForActivityResult(com.custodiapp.campo.data.CamaraTrasera()) { si -> pendF?.let { f -> if (si && f.length() > 0) subir(f) else f.delete() }; pendF = null }
    val galeria = androidx.activity.compose.rememberLauncherForActivityResult(androidx.activity.result.contract.ActivityResultContracts.PickVisualMedia()) { u -> u?.let {
        val f = java.io.File(ctx.cacheDir, "er" + System.nanoTime() + ".jpg"); try { ctx.contentResolver.openInputStream(it)?.use { i -> f.outputStream().use { o -> i.copyTo(o) } }; subir(f) } catch (x: Exception) {} } }
    var ubic by remember { mutableStateOf(p.optString("ubicacion")) }; var coords by remember { mutableStateOf(p.optString("coords")) }
    var nov by remember { mutableStateOf(p.optString("novedadTipo")) }; var estado by remember { mutableStateOf(p.optString("estado").ifBlank { "ruta" }) }
    var det by remember { mutableStateOf(p.optString("novedad")) }
    var recibe by remember { mutableStateOf(p.optString("recibeNombre")) }; var recibeDoc by remember { mutableStateOf(p.optString("recibeDoc")) }
    var verNov by remember { mutableStateOf(false) }; var ocupado by remember { mutableStateOf(false) }; var err by remember { mutableStateOf("") }
    ModalBottomSheet(onDismissRequest = cerrar) {
        Column(Modifier.fillMaxWidth().verticalScroll(rememberScrollState()).imePadding().padding(start = 20.dp, end = 20.dp, bottom = 28.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            Text(stringResource(if (sala) R.string.revisar_editar else R.string.editar_reporte), style = MaterialTheme.typography.titleLargeEmphasized)
            Text(stringResource(R.string.enviado_por, p.optString("porNombre").ifBlank { p.optString("nombre") }), style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
            OutlinedTextField(ubic, { ubic = it }, label = { Text(stringResource(R.string.ubicacion)) }, modifier = Modifier.fillMaxWidth(), shape = MaterialTheme.shapes.large)
            CampoGps(coords, { coords = it }, sv?.d?.optJSONObject("gpsVivo") == null)
            if (sv != null) {
                val gv = sv.d.optJSONObject("gpsVivo")?.takeIf { com.custodiapp.campo.data.parCoords(it.optString("coords")) != null }
                val opc = listOf("escolta", "escolta2", "conductor", "conductor2").mapNotNull { k -> com.custodiapp.campo.data.ubicacionPersona(Campo.almacen.docs(), sv, k)?.let { u -> sv.d.optJSONObject(k)?.optString("nombre").orEmpty() to u } }
                if (gv != null || opc.isNotEmpty()) {
                    Text(stringResource(R.string.tomar_ubicacion), style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.primary)
                    androidx.compose.foundation.layout.FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        if (gv != null) AssistChip({ coords = gv.optString("coords").replace(" ", "") }, label = { Text(stringResource(R.string.gps_de, gv.optString("quien").ifBlank { stringResource(R.string.custodio) }), maxLines = 1) })
                        opc.forEach { (n, u) -> AssistChip({ ubic = u.first.ifBlank { u.second }; coords = u.second }, label = { Text("📍 " + n, maxLines = 1) }) }
                    }
                }
            }
            val (cN, tN) = if (nov.isEmpty()) MaterialTheme.colorScheme.surfaceContainerHighest to MaterialTheme.colorScheme.onSurface else com.custodiapp.campo.ui.colorFuerte(estadoDe(nov))
            Card(onClick = { verNov = true }, shape = MaterialTheme.shapes.extraLarge, colors = CardDefaults.cardColors(containerColor = cN, contentColor = tN), modifier = Modifier.fillMaxWidth()) {
                Row(Modifier.padding(16.dp)) { Text(if (nov.isEmpty()) stringResource(R.string.novedad) else nombreNovedad(nov), Modifier.weight(1f), style = MaterialTheme.typography.titleMediumEmphasized); Icon(Icons.Rounded.Edit, null) }
            }
            if (estado == "entregado") {
                OutlinedTextField(recibe, { recibe = it }, label = { Text(stringResource(R.string.recibe_nombre)) }, singleLine = true, modifier = Modifier.fillMaxWidth(), shape = MaterialTheme.shapes.large)
                OutlinedTextField(recibeDoc, { recibeDoc = it }, label = { Text(stringResource(R.string.num_documento)) }, singleLine = true, modifier = Modifier.fillMaxWidth(), shape = MaterialTheme.shapes.large)
            } else com.custodiapp.campo.ui.BotonesConectados(listOf("cargue", "ruta", "detenido", "novedad").map { it to nombreEstado(it) }, estado, colores = true) { estado = it }
            OutlinedTextField(det, { det = it }, label = { Text(stringResource(R.string.detalle)) }, minLines = 2, modifier = Modifier.fillMaxWidth(), shape = MaterialTheme.shapes.large)
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
                Text("📷 " + fotos.size, style = MaterialTheme.typography.labelLarge)
                if (subiendo) CircularProgressIndicator(Modifier.size(24.dp))
                FilledTonalIconButton({ val f = java.io.File(java.io.File(ctx.cacheDir, "camara").apply { mkdirs() }, "er" + System.currentTimeMillis() + ".jpg"); pendF = f
                    try { camara.launch(androidx.core.content.FileProvider.getUriForFile(ctx, ctx.packageName + ".fotos", f)) } catch (x: Exception) { pendF = null } }) { Icon(Icons.Rounded.PhotoCamera, stringResource(R.string.tomar_foto)) }
                FilledTonalIconButton({ galeria.launch(androidx.activity.result.PickVisualMediaRequest(androidx.activity.result.contract.ActivityResultContracts.PickVisualMedia.ImageOnly)) }) { Icon(Icons.Rounded.PhotoLibrary, stringResource(R.string.agregar_foto)) }
            }
            if (err.isNotEmpty()) Text(err, color = MaterialTheme.colorScheme.error)
            Button(onClick = {
                ocupado = true; err = ""
                val c = JSONObject().put("ubicacion", ubic.trim()).put("coords", coords.trim()).put("novedadTipo", nov).put("estado", estado).put("novedad", det.trim())
                if (estado == "entregado") c.put("recibeNombre", recibe.trim()).put("recibeDoc", recibeDoc.trim())
                c.put("fotos", org.json.JSONArray(fotos.toList()))
                alc.launch { val m = guardar(c); ocupado = false; if (m == null) cerrar() else err = m }
            }, enabled = !ocupado && !subiendo, modifier = Modifier.fillMaxWidth().height(56.dp), shapes = ButtonDefaults.shapes(),
                colors = ButtonDefaults.buttonColors(containerColor = if (sala) Tono.verde else Tono.morado, contentColor = Color.White)) {
                Icon(Icons.Rounded.Check, null); Spacer(Modifier.width(8.dp)); Text(stringResource(if (sala) R.string.aprobar_cambios else R.string.guardar_cambios), style = MaterialTheme.typography.titleMedium)
            }
        }
    }
    if (verNov) ModalBottomSheet(onDismissRequest = { verNov = false }) {
        LazyColumn(Modifier.fillMaxWidth().padding(bottom = 24.dp)) {
            NOVEDADES.forEach { g ->
                item { Text(when (com.custodiapp.campo.ui.idioma()) { "en" -> g.en; "pt" -> g.pt; else -> g.es }, Modifier.padding(start = 24.dp, top = 14.dp, bottom = 4.dp), style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.primary) }
                items(g.items) { n -> ListItem(onClick = { nov = n.es; estado = n.estado; verNov = false }, leadingContent = { FormaEstado(n.estado, 32) }) { Text(nombreNovedad(n.es)) } }
            }
        }
    }
}

/** 1.5.22: campo de GPS de la sala: acepta coordenadas o un enlace de Google Maps (lo convierte a coordenadas) y tiene botón para pegar.
 *  Si el servicio no tiene GPS (ni en vivo ni de los equipos), lo dice: «pegue aquí las coordenadas o el enlace». */
@androidx.compose.runtime.Composable
internal fun CampoGps(coords: String, cambiar: (String) -> Unit, sinGps: Boolean, etiqueta: Int = R.string.gps_campo) {
    val portapapeles = androidx.compose.ui.platform.LocalClipboardManager.current
    var malo by androidx.compose.runtime.remember { androidx.compose.runtime.mutableStateOf(false) }
    fun poner(t: String) { val c = com.custodiapp.campo.data.coordsDeTexto(t); malo = c == null && t.contains("http"); cambiar(c ?: t) }
    androidx.compose.material3.OutlinedTextField(coords, { poner(it) }, label = { androidx.compose.material3.Text(androidx.compose.ui.res.stringResource(etiqueta)) },
        singleLine = true, modifier = androidx.compose.ui.Modifier.fillMaxWidth(), shape = androidx.compose.material3.MaterialTheme.shapes.large, isError = malo,
        trailingIcon = { androidx.compose.material3.IconButton({ portapapeles.getText()?.text?.let { poner(it) } }) {
            androidx.compose.material3.Icon(androidx.compose.material.icons.Icons.Rounded.ContentPaste, androidx.compose.ui.res.stringResource(R.string.pegar)) } },
        supportingText = { androidx.compose.material3.Text(androidx.compose.ui.res.stringResource(when { malo -> R.string.gps_no_reconocido; sinGps -> R.string.gps_ayuda_sin; else -> R.string.gps_ayuda })) })
}
