package com.custodiapp.campo.ui.pantallas

import android.graphics.BitmapFactory
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.Image
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import androidx.core.content.FileProvider
import com.custodiapp.campo.R
import com.custodiapp.campo.data.*
import com.custodiapp.campo.ui.Tono
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import java.io.File

/** Campo con lista desplegable que filtra mientras se escribe (clientes, ciudades, rutas). */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
internal fun CampoLista(valor: String, cambiar: (String) -> Unit, etiqueta: String, icono: ImageVector, opciones: List<String>, tinte: Color = Color.Unspecified, modifier: Modifier = Modifier.fillMaxWidth()) {
    var abierto by remember { mutableStateOf(false) }
    val t = valor.trim().lowercase(); val F = opciones.filter { t.isEmpty() || it.lowercase().contains(t) }.filter { it != valor }.take(8)
    ExposedDropdownMenuBox(abierto && F.isNotEmpty(), { abierto = it }, modifier) {
        OutlinedTextField(valor, { cambiar(it); abierto = true }, label = { Text(etiqueta) }, leadingIcon = { Icon(icono, null, tint = if (tinte == Color.Unspecified) LocalContentColor.current else tinte) },
            trailingIcon = { ExposedDropdownMenuDefaults.TrailingIcon(abierto && F.isNotEmpty()) }, singleLine = true, shape = MaterialTheme.shapes.large,
            modifier = Modifier.fillMaxWidth().menuAnchor(ExposedDropdownMenuAnchorType.PrimaryEditable))
        ExposedDropdownMenu(abierto && F.isNotEmpty(), { abierto = false }) { F.forEach { o -> DropdownMenuItem(text = { Text(o, maxLines = 2) }, onClick = { cambiar(o); abierto = false }) } }
    }
}

/**
 * 1.5.9: «Nuevo servicio» igual al de la web: cliente de la lista, guía automática (ABREV-AAMMDD-NNN), ruta guardada o salida y destino
 * de las ciudades registradas, salida programada, equipo, paradas, carga y manifiesto, precintos (o «Sin precinto») y fotos de soporte.
 */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun DialogoNuevoServicio(e: Estado, aviso: SnackbarHostState, editar: Servicio? = null, pre: org.json.JSONObject? = null, creado: (String, String) -> Unit = { _, _ -> }, cerrar: () -> Unit) {
    val d0 = editar?.d ?: pre?.let { p -> org.json.JSONObject().put("cliente", p.optString("cliente")).put("origen", p.optString("origen")).put("destino", p.optString("destino")).put("salidaProg", p.optString("fecha")).put("carga", p.optString("carga")).put("observaciones", listOf(p.optString("notas"), p.optString("contacto")).filter { it.isNotBlank() }.joinToString(" · ")) }
    val ctx = LocalContext.current; val alc = rememberCoroutineScope(); val ok = stringResource(R.string.servicio_creado)
    var cliente by remember { mutableStateOf(d0?.optString("cliente").orEmpty()) }; var numero by remember { mutableStateOf(d0?.optString("numero").orEmpty()) }; var guiaPropia by remember { mutableStateOf(editar != null) }
    var origen by remember { mutableStateOf(d0?.optString("origen").orEmpty()) }; var destino by remember { mutableStateOf(d0?.optString("destino").orEmpty()) }; var ruta by remember { mutableStateOf("") }
    var fecha by remember { mutableStateOf(d0?.optString("salidaProg")?.take(10)?.takeIf { it.length == 10 } ?: java.time.LocalDate.now().toString()) }; var hora by remember { mutableStateOf(d0?.optString("salidaProg")?.takeIf { it.length >= 16 }?.substring(11, 16).orEmpty()) }
    val precL = remember { mutableStateListOf<String>().apply { addAll(lista(d0?.opt("precintos")).ifEmpty { listOf("") }) } }; val precintos = precL.filter { it.isNotBlank() }.joinToString(","); var sinPrecinto by remember { mutableStateOf(d0?.optBoolean("sinPrecinto") == true) }; var carga by remember { mutableStateOf(d0?.optString("carga").orEmpty()) }; var obs by remember { mutableStateOf(d0?.optString("observaciones").orEmpty()) }
    var cam by remember { mutableStateOf(d0?.optString("camionId")?.ifBlank { d0.optString("camId") }?.ifBlank { null }) }; var esc by remember { mutableStateOf(d0?.optJSONObject("escolta")?.optString("escId")?.ifBlank { null }) }; var con by remember { mutableStateOf(d0?.optJSONObject("conductor")?.optString("conId")?.ifBlank { null }) }
    val paradas = remember { mutableStateListOf<String>().apply { editar?.paradas?.forEach { add(it.nombre) } } }
    val man = remember { mutableStateListOf<ItemManifiesto>().apply { d0?.optJSONArray("manifiesto")?.let { a -> (0 until a.length()).mapNotNull { a.optJSONObject(it) }.forEach { x ->
        add(ItemManifiesto(x.optString("desc"), x.opt("cant")?.takeIf { it != org.json.JSONObject.NULL }?.toString().orEmpty(), x.optString("unidad"), x.opt("peso")?.takeIf { it != org.json.JSONObject.NULL }?.toString().orEmpty())) } } } }
    val fotosPrevias = remember { lista(d0?.opt("fotosSoporte")) }
    val fotos = remember { mutableStateListOf<Pair<String, android.graphics.Bitmap?>>() }
    var err by remember { mutableStateOf("") }
    val clientes = remember(e.docs) { clientesCat(e.docs).ifEmpty { registros(e.docs, "clientes").map { it.second.optString("nombre") }.filter { it.isNotBlank() } } }
    val ciudades = remember(e.docs) { ciudadesCat(e.docs) }; val rutas = remember(e.docs) { rutasCat(e.docs) }
    LaunchedEffect(cliente) { if (!guiaPropia && editar == null) numero = nuevaGuia(e.docs, cliente) }
    // fotos de soporte: cámara trasera o galería; se comprimen y suben con la cola (funcionan sin señal)
    fun agregarFoto(f: File) { alc.launch {
        val r = withContext(Dispatchers.IO) { try { val (mx, q) = Fotos.calidad(Campo.marca()); val b = Fotos.comprimir(f, mx, q); val id = Campo.encolarFoto(b, "servicios", "image/jpeg", null)
            id to BitmapFactory.decodeByteArray(b, 0, b.size, BitmapFactory.Options().apply { inSampleSize = 4 }) } catch (x: Throwable) { null } finally { f.delete() } }
        r?.let { fotos.add(it) } } }
    var pend by remember { mutableStateOf<File?>(null) }
    val camara = rememberLauncherForActivityResult(CamaraTrasera()) { si -> pend?.let { f -> if (si && f.length() > 0) agregarFoto(f) else f.delete() }; pend = null }
    val galeria = rememberLauncherForActivityResult(ActivityResultContracts.PickMultipleVisualMedia(6)) { L -> L.forEach { u ->
        val f = File(ctx.cacheDir, "srv" + System.nanoTime() + ".jpg"); try { ctx.contentResolver.openInputStream(u)?.use { i -> f.outputStream().use { i.copyTo(it) } }; agregarFoto(f) } catch (x: Exception) {} } }
    fun guardar() {
        val P = lista(precintos)
        err = when {
            cliente.isBlank() || origen.isBlank() || destino.isBlank() -> ctx.getString(R.string.err_ruta_cliente)
            origen.trim() == destino.trim() -> ctx.getString(R.string.err_misma_ruta)
            !sinPrecinto && P.isEmpty() -> ctx.getString(R.string.err_precinto)
            else -> validarServicio(e.docs, numero, if (sinPrecinto) emptyList() else P, editar?.id.orEmpty())?.let { v -> val x = v.split(":"); if (x[0] == "guia") ctx.getString(R.string.err_guia_rep, x[1]) else ctx.getString(R.string.err_prec_rep, x[1], x.getOrElse(2) { "" }) } ?: ""
        }
        if (err.isNotEmpty()) return
        val tk = java.security.SecureRandom().let { r -> (1..24).map { "0123456789abcdef"[r.nextInt(16)] }.joinToString("") }
        val sp = if (Regex("^\\d{4}-\\d{2}-\\d{2}$").matches(fecha)) fecha + "T" + (if (Regex("^\\d{2}:\\d{2}$").matches(hora)) hora else "00:00") else ""
        val o = armarServicio(e.docs, numero, cliente, origen, destino, sp, precintos, cam, esc, con, carga, obs, ahoraIso(), tk)
        val c = completarServicio(e.docs, o, paradas.toList(), man.toList(), fotosPrevias + fotos.map { it.first }, sinPrecinto)
        if (editar != null) Campo.actualizarServicio(editar.id, cambiosEdicion(c)) else creado(Campo.guardarRegistro("servicios", null, c), c.optString("numero"))
        cerrar(); alc.launch { aviso.showSnackbar(if (editar != null) ctx.getString(R.string.servicio_guardado) else ok) }
    }
    Dialog(onDismissRequest = cerrar, properties = DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)) {
        Scaffold(topBar = { TopAppBar(title = { Text(stringResource(if (editar != null) R.string.editar_servicio else R.string.nuevo_servicio)) }, navigationIcon = { IconButton(cerrar) { Icon(Icons.Rounded.Close, stringResource(R.string.cancelar)) } }) },
            floatingActionButton = { MediumExtendedFloatingActionButton(text = { Text(stringResource(R.string.guardar)) }, icon = { Icon(Icons.Rounded.Check, null) }, onClick = { guardar() }, containerColor = Tono.morado, contentColor = Color.White) }) { pad ->
            Column(Modifier.fillMaxSize().padding(pad).imePadding().verticalScroll(rememberScrollState()).padding(PaddingValues(16.dp, 8.dp, 16.dp, 120.dp)), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                val forma = MaterialTheme.shapes.large
                BloqueForm(Icons.Rounded.Business, stringResource(R.string.cliente), Tono.morado) {
                    CampoLista(cliente, { cliente = it; err = "" }, stringResource(R.string.cliente), Icons.Rounded.Business, clientes)
                    OutlinedTextField(numero, { numero = it.uppercase(); guiaPropia = true }, label = { Text(stringResource(R.string.guia)) }, leadingIcon = { Icon(Icons.Rounded.QrCode, null) },
                        supportingText = { Text(stringResource(R.string.guia_auto)) }, trailingIcon = { IconButton({ guiaPropia = false; numero = nuevaGuia(e.docs, cliente) }) { Icon(Icons.Rounded.Refresh, null) } },
                        singleLine = true, shape = forma, modifier = Modifier.fillMaxWidth())
                }
                BloqueForm(Icons.Rounded.Route, stringResource(R.string.lugar_salida) + " → " + stringResource(R.string.lugar_destino), Tono.azul) {
                    if (rutas.isNotEmpty()) CampoLista(ruta, { v -> ruta = v; rutas.firstOrNull { it.origen + " → " + it.destino == v }?.let { origen = it.origen; destino = it.destino } },
                        stringResource(R.string.ruta_guardada), Icons.Rounded.Route, rutas.map { it.origen + " → " + it.destino })
                    CampoLista(origen, { origen = it; err = "" }, stringResource(R.string.lugar_salida), Icons.Rounded.TripOrigin, ciudades, Tono.azul)
                    CampoLista(destino, { destino = it; err = "" }, stringResource(R.string.lugar_destino), Icons.Rounded.Flag, ciudades, Tono.rojo)
                }
                BloqueForm(Icons.Rounded.Schedule, stringResource(R.string.salida_programada), Tono.naranja) {
                    var verFecha by remember { mutableStateOf(false) }; var verHora by remember { mutableStateOf(false) }
                    Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                        FilledTonalButton({ verFecha = true }, shapes = ButtonDefaults.shapes(), modifier = Modifier.weight(1.2f).height(56.dp)) { Icon(Icons.Rounded.CalendarMonth, null); Spacer(Modifier.width(8.dp)); Text(fecha, maxLines = 1) }
                        FilledTonalButton({ verHora = true }, shapes = ButtonDefaults.shapes(), modifier = Modifier.weight(1f).height(56.dp)) { Icon(Icons.Rounded.Schedule, null); Spacer(Modifier.width(8.dp)); Text(hora.ifBlank { stringResource(R.string.hora_hhmm) }, maxLines = 1) }
                    }
                    if (verFecha) { val st = rememberDatePickerState(initialSelectedDateMillis = try { java.time.LocalDate.parse(fecha).atStartOfDay(java.time.ZoneOffset.UTC).toInstant().toEpochMilli() } catch (x: Exception) { null })
                        DatePickerDialog(onDismissRequest = { verFecha = false }, confirmButton = { TextButton({ st.selectedDateMillis?.let { fecha = java.time.Instant.ofEpochMilli(it).atZone(java.time.ZoneOffset.UTC).toLocalDate().toString() }; verFecha = false }) { Text(stringResource(R.string.guardar)) } },
                            dismissButton = { TextButton({ verFecha = false }) { Text(stringResource(R.string.cancelar)) } }) { DatePicker(st) } }
                    if (verHora) { val st = rememberTimePickerState(hora.take(2).toIntOrNull() ?: 8, hora.drop(3).toIntOrNull() ?: 0, true)
                        AlertDialog(properties = androidx.compose.ui.window.DialogProperties(usePlatformDefaultWidth = false), modifier = androidx.compose.ui.Modifier.fillMaxWidth().padding(horizontal = 16.dp), onDismissRequest = { verHora = false }, text = { TimePicker(st) }, confirmButton = { TextButton({ hora = "%02d:%02d".format(st.hour, st.minute); verHora = false }) { Text(stringResource(R.string.guardar)) } },
                            dismissButton = { TextButton({ verHora = false }) { Text(stringResource(R.string.cancelar)) } }) }
                }
                BloqueForm(Icons.Rounded.Groups, stringResource(R.string.equipo), Tono.verde) {
                    SelectorRegistro(stringResource(R.string.camion_reg), registros(e.docs, "camiones").map { (id, c) -> id to listOf(c.optString("placa"), c.optString("marca")).filter { it.isNotBlank() }.joinToString(" · ") }, cam, Icons.Rounded.LocalShipping, Tono.ambar) { cam = it }
                    SelectorRegistro(stringResource(R.string.custodio), registros(e.docs, "escoltas").map { (id, x) -> id to x.optString("nombre") + " · " + x.optString("cedula") }, esc, Icons.Rounded.Shield, Tono.morado) { esc = it }
                    SelectorRegistro(stringResource(R.string.chofer), registros(e.docs, "conductores").map { (id, x) -> id to x.optString("nombre") + " · " + x.optString("cedula") }, con, Icons.Rounded.Badge, Tono.azul) { con = it }
                }
                BloqueForm(Icons.Rounded.LocalParking, stringResource(R.string.paradas), Tono.azul) {
                    paradas.forEachIndexed { i, p -> Row(verticalAlignment = Alignment.CenterVertically) {
                        // 1.5.11: campo simple con sugerencias debajo (el menú desplegable dentro de la fila cerraba la app)
                        Column(Modifier.weight(1f)) {
                            OutlinedTextField(p, { paradas[i] = it }, label = { Text(stringResource(R.string.parada_n, i + 1)) }, leadingIcon = { Icon(Icons.Rounded.LocalParking, null, tint = Tono.azul) }, singleLine = true, shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth())
                            val S = if (p.length < 2) emptyList() else ciudades.filter { it.lowercase().contains(p.lowercase()) && it != p }.take(3)
                            if (S.isNotEmpty()) Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) { S.forEach { c -> SuggestionChip({ paradas[i] = c }, label = { Text(c, maxLines = 1) }) } }
                        }
                        IconButton({ paradas.removeAt(i) }) { Icon(Icons.Rounded.Delete, stringResource(R.string.quitar)) } } }
                    if (paradas.size < 20) OutlinedButton({ paradas.add("") }, shapes = ButtonDefaults.shapes(), modifier = Modifier.fillMaxWidth()) { Icon(Icons.Rounded.Add, null); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.agregar_parada)) }
                }
                BloqueForm(Icons.Rounded.Inventory2, stringResource(R.string.carga), Tono.ambar) {
                    OutlinedTextField(carga, { carga = it }, label = { Text(stringResource(R.string.carga)) }, singleLine = true, shape = forma, modifier = Modifier.fillMaxWidth())
                    Text(stringResource(R.string.manifiesto), style = MaterialTheme.typography.labelLarge, color = Tono.ambar)
                    man.forEachIndexed { i, m -> Card(shape = forma, colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceContainerHigh)) { Column(Modifier.padding(10.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            OutlinedTextField(m.desc, { man[i] = m.copy(desc = it) }, label = { Text(stringResource(R.string.descripcion)) }, singleLine = true, shape = forma, modifier = Modifier.weight(1f))
                            IconButton({ man.removeAt(i) }) { Icon(Icons.Rounded.Delete, stringResource(R.string.quitar)) } }
                        Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                            OutlinedTextField(m.cant, { man[i] = m.copy(cant = it) }, label = { Text(stringResource(R.string.cantidad)) }, singleLine = true, shape = forma, modifier = Modifier.weight(1f))
                            OutlinedTextField(m.unidad, { man[i] = m.copy(unidad = it) }, label = { Text(stringResource(R.string.unidad)) }, singleLine = true, shape = forma, modifier = Modifier.weight(1f))
                            OutlinedTextField(m.peso, { man[i] = m.copy(peso = it) }, label = { Text(stringResource(R.string.peso_kg)) }, singleLine = true, shape = forma, modifier = Modifier.weight(1f)) }
                    } } }
                    OutlinedButton({ man.add(ItemManifiesto("", "", "", "")) }, shapes = ButtonDefaults.shapes(), modifier = Modifier.fillMaxWidth()) { Icon(Icons.Rounded.Add, null); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.agregar_renglon)) }
                }
                BloqueForm(Icons.Rounded.Lock, stringResource(R.string.precintos), Tono.rojo) {
                    // 1.5.11: un campo por precinto (a veces llevan 2 o 3), como en la web
                    if (!sinPrecinto) {
                        precL.forEachIndexed { i, pr -> Row(verticalAlignment = Alignment.CenterVertically) {
                            OutlinedTextField(pr, { precL[i] = it.uppercase().trim(); err = "" }, label = { Text(stringResource(R.string.precinto_n, i + 1)) }, leadingIcon = { Icon(Icons.Rounded.Lock, null, tint = Tono.rojo) }, singleLine = true, shape = forma, modifier = Modifier.weight(1f))
                            if (precL.size > 1) IconButton({ precL.removeAt(i) }) { Icon(Icons.Rounded.Delete, stringResource(R.string.quitar)) } } }
                        if (precL.size < 10) OutlinedButton({ precL.add("") }, shapes = ButtonDefaults.shapes(), modifier = Modifier.fillMaxWidth()) { Icon(Icons.Rounded.Add, null); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.agregar_precinto)) }
                    }
                    Row(verticalAlignment = Alignment.CenterVertically) { Switch(sinPrecinto, { sinPrecinto = it; err = "" }); Spacer(Modifier.width(10.dp)); Text(stringResource(R.string.sin_precinto)) }
                }
                BloqueForm(Icons.Rounded.PhotoCamera, stringResource(R.string.fotos_soporte), Tono.morado) {
                    if (fotos.isNotEmpty()) LazyRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) { items(fotos, key = { it.first }) { (id, bm) ->
                        Box { if (bm != null) Image(bm.asImageBitmap(), null, Modifier.size(96.dp).clip(MaterialTheme.shapes.large), contentScale = ContentScale.Crop)
                            FilledIconButton({ fotos.removeAll { it.first == id } }, Modifier.align(Alignment.TopEnd).size(28.dp)) { Icon(Icons.Rounded.Close, stringResource(R.string.quitar), Modifier.size(16.dp)) } } } }
                    Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                        FilledTonalButton({ val f = File(File(ctx.cacheDir, "camara").apply { mkdirs() }, "srv" + System.currentTimeMillis() + ".jpg"); pend = f
                            try { camara.launch(FileProvider.getUriForFile(ctx, ctx.packageName + ".fotos", f)) } catch (x: Exception) { pend = null } }, shapes = ButtonDefaults.shapes(), modifier = Modifier.weight(1f)) { Icon(Icons.Rounded.PhotoCamera, null); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.tomar_foto)) }
                        FilledTonalButton({ galeria.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly)) }, shapes = ButtonDefaults.shapes(), modifier = Modifier.weight(1f)) { Icon(Icons.Rounded.PhotoLibrary, null); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.agregar_foto)) }
                    }
                }
                BloqueForm(Icons.Rounded.Notes, stringResource(R.string.observaciones), Tono.verde) {
                    OutlinedTextField(obs, { obs = it }, label = { Text(stringResource(R.string.observaciones)) }, minLines = 2, shape = forma, modifier = Modifier.fillMaxWidth())
                }
                if (err.isNotEmpty()) Card(colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.errorContainer), shape = forma) { Text(err, Modifier.padding(14.dp), color = MaterialTheme.colorScheme.onErrorContainer) }
            }
        }
    }
}
