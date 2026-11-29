package com.custodiapp.campo.ui.pantallas

import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.rounded.QrCodeScanner
import androidx.compose.ui.text.input.KeyboardType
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
    val paradasC = remember { mutableStateListOf<String>().apply { val a = editar?.d?.optJSONArray("paradasP"); editar?.paradas?.forEachIndexed { i, _ -> add(a?.optJSONObject(i)?.optString("coords").orEmpty()) } } }
    var elegirPt by remember { mutableStateOf<String?>(null) } // 1.5.25: «origen», «destino», «p<i>» o «pnueva»
    val man = remember { mutableStateListOf<ItemManifiesto>().apply { d0?.optJSONArray("manifiesto")?.let { a -> (0 until a.length()).mapNotNull { a.optJSONObject(it) }.forEach { x ->
        add(ItemManifiesto(x.optString("desc"), x.opt("cant")?.takeIf { it != org.json.JSONObject.NULL }?.toString().orEmpty(), x.optString("unidad"), x.opt("peso")?.takeIf { it != org.json.JSONObject.NULL }?.toString().orEmpty())) } } } }
    val fotosPrevias = remember { lista(d0?.opt("fotosSoporte")) }
    // 1.5.22: lo que faltaba de la web: convoy, punto exacto, entrega pactada, frecuencia, 2.º chofer y custodio, mercancía, destinatarios
    var x by remember { mutableStateOf(com.custodiapp.campo.data.extrasDe(d0, e.docs)) }
    var ver2c by remember { mutableStateOf(x.con2 != null) }; var ver2e by remember { mutableStateOf(x.esc2 != null) }
    val correos = remember { mutableStateListOf<org.json.JSONObject>().apply { addAll(com.custodiapp.campo.data.destinatariosGenerales(e.docs).filter { it.optBoolean("auto") }.map { com.custodiapp.campo.data.aServicio(it) }) } }
    var correosPropios by remember { mutableStateOf(false) }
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
    val tomarFoto = com.custodiapp.campo.ui.rememberTomarFoto("srv") { f -> agregarFoto(f) }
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
        val o = armarServicio(e.docs, numero, cliente, origen, destino, sp, precintos, cam, if (x.sinEscolta) null else esc, con, carga, obs, ahoraIso(), tk)
        val c = com.custodiapp.campo.data.aplicarExtras(e.docs, completarServicio(e.docs, o, paradas.toList(), man.toList(), fotosPrevias + fotos.map { it.first }, sinPrecinto, paradasC.toList()), x.copy(sinEscolta = x.sinEscolta || esc == null && !x.sinEscolta && o.optBoolean("sinEscolta")))
        if (editar == null) c.put("correos", org.json.JSONArray(correos.map { org.json.JSONObject(it.toString()) }))
        if (editar != null) Campo.actualizarServicio(editar.id, cambiosEdicion(c)) else creado(Campo.guardarRegistro("servicios", null, c), c.optString("numero"))
        cerrar(); alc.launch { aviso.showSnackbar(if (editar != null) ctx.getString(R.string.servicio_guardado) else ok) }
    }
    elegirPt?.let { k ->
        val i = k.removePrefix("p").toIntOrNull()
        val ini = when (k) { "origen" -> x.origenPt; "destino" -> x.destinoPt; else -> i?.let { paradasC.getOrNull(it) }.orEmpty() }
        val centro = when (k) { "origen" -> com.custodiapp.campo.data.coordCiudad(e.docs, origen); "destino" -> com.custodiapp.campo.data.coordCiudad(e.docs, destino); else -> com.custodiapp.campo.data.coordCiudad(e.docs, origen).ifBlank { com.custodiapp.campo.data.coordCiudad(e.docs, destino) } }
        DialogoElegirPunto(stringResource(when (k) { "origen" -> R.string.pt_salida; "destino" -> R.string.pt_entrega; else -> R.string.paradas }), ini, centro,
            when (k) { "origen" -> x.origenDir; "destino" -> x.destinoDir; else -> i?.let { paradas.getOrNull(it) }.orEmpty() }, { elegirPt = null }) { c, n ->
            when (k) { "origen" -> x = x.copy(origenPt = c, origenDir = x.origenDir.ifBlank { n }); "destino" -> x = x.copy(destinoPt = c, destinoDir = x.destinoDir.ifBlank { n })
                "pnueva" -> { paradas.add(n.ifBlank { c }); paradasC.add(c) }
                else -> i?.let { while (paradasC.size <= it) paradasC.add(""); paradasC[it] = c; if (paradas[it].isBlank()) paradas[it] = n.ifBlank { c } } }
            elegirPt = null }
    }
    Dialog(onDismissRequest = cerrar, properties = DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)) {
        Scaffold(topBar = { TopAppBar(title = { Text(stringResource(if (editar != null) R.string.editar_servicio else R.string.nuevo_servicio)) }, navigationIcon = { IconButton(cerrar) { Icon(Icons.Rounded.Close, stringResource(R.string.cancelar)) } }) },
            floatingActionButton = { MediumExtendedFloatingActionButton(text = { Text(stringResource(R.string.guardar)) }, icon = { Icon(Icons.Rounded.Check, null) }, onClick = { guardar() }, containerColor = Tono.morado, contentColor = Color.White) }) { pad ->
            Column(Modifier.fillMaxSize().padding(pad).imePadding().verticalScroll(rememberScrollState()).padding(PaddingValues(16.dp, 8.dp, 16.dp, 120.dp)), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                val forma = MaterialTheme.shapes.large; val pendTxt = stringResource(R.string.pendiente)
                BloqueForm(Icons.Rounded.Business, stringResource(R.string.cliente), Tono.morado, plegable = true, abierto0 = true, resumen = listOf(cliente, numero).filter { it.isNotBlank() }.joinToString(" · ").ifBlank { pendTxt }) {
                    CampoLista(cliente, { cliente = it; err = "" }, stringResource(R.string.cliente), Icons.Rounded.Business, clientes)
                    OutlinedTextField(numero, { numero = it.uppercase(); guiaPropia = true }, label = { Text(stringResource(R.string.guia)) }, leadingIcon = { Icon(Icons.Rounded.QrCode, null) },
                        supportingText = { Text(stringResource(R.string.guia_auto)) }, trailingIcon = { Row { // 1.5.27: escanear la guía (código de barras o QR) o volver a la automática
                            IconButton({ com.custodiapp.campo.ui.escanearCodigo(ctx) { v -> numero = v.uppercase(); guiaPropia = true; err = "" } }) { Icon(Icons.Rounded.QrCodeScanner, stringResource(R.string.escanear_codigo), tint = Tono.morado) }
                            IconButton({ guiaPropia = false; numero = nuevaGuia(e.docs, cliente) }) { Icon(Icons.Rounded.Refresh, null) } } },
                        singleLine = true, shape = forma, modifier = Modifier.fillMaxWidth())
                    val convoyes = remember(e.docs) { com.custodiapp.campo.data.serviciosSala(e.docs, "ruta").plus(com.custodiapp.campo.data.itinerario(e.docs)).map { it.d.optString("convoy") }.filter { it.isNotBlank() }.distinct() }
                    CampoLista(x.convoy, { x = x.copy(convoy = it.take(40)) }, stringResource(R.string.convoy_opcional), Icons.Rounded.LocalShipping, convoyes)
                }
                BloqueForm(Icons.Rounded.Route, stringResource(R.string.lugar_salida) + " → " + stringResource(R.string.lugar_destino), Tono.azul, plegable = true, abierto0 = false, resumen = if (origen.isNotBlank() && destino.isNotBlank()) origen.substringBefore(" (") + " → " + destino.substringBefore(" (") else pendTxt) {
                    if (rutas.isNotEmpty()) CampoLista(ruta, { v -> ruta = v; rutas.firstOrNull { it.origen + " → " + it.destino == v }?.let { origen = it.origen; destino = it.destino } },
                        stringResource(R.string.ruta_guardada), Icons.Rounded.Route, rutas.map { it.origen + " → " + it.destino })
                    CampoLista(origen, { origen = it; err = "" }, stringResource(R.string.lugar_salida), Icons.Rounded.TripOrigin, ciudades, Tono.azul)
                    CampoLista(destino, { destino = it; err = "" }, stringResource(R.string.lugar_destino), Icons.Rounded.Flag, ciudades, Tono.rojo)
                }
                BloqueForm(Icons.Rounded.Place, stringResource(R.string.punto_exacto), Tono.rojo, plegable = true, abierto0 = false, resumen = listOf(x.origenPt, x.destinoPt).count { it.isNotBlank() }.let { if (it == 0) "" else "$it/2" }) {
                    Text(stringResource(R.string.punto_ayuda), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    OutlinedTextField(x.origenDir, { x = x.copy(origenDir = it) }, label = { Text(stringResource(R.string.dir_carga)) }, leadingIcon = { Icon(Icons.Rounded.TripOrigin, null, tint = Tono.azul) }, shape = forma, modifier = Modifier.fillMaxWidth())
                    CampoGps(x.origenPt, { x = x.copy(origenPt = it) }, false, R.string.pt_salida)
                    OutlinedButton({ elegirPt = "origen" }, shapes = ButtonDefaults.shapes(), modifier = Modifier.fillMaxWidth()) { Icon(Icons.Rounded.Place, null, tint = Tono.azul); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.marcar_mapa)) }
                    OutlinedTextField(x.destinoDir, { x = x.copy(destinoDir = it) }, label = { Text(stringResource(R.string.dir_entrega)) }, leadingIcon = { Icon(Icons.Rounded.Flag, null, tint = Tono.rojo) }, shape = forma, modifier = Modifier.fillMaxWidth())
                    CampoGps(x.destinoPt, { x = x.copy(destinoPt = it) }, false, R.string.pt_entrega)
                    OutlinedButton({ elegirPt = "destino" }, shapes = ButtonDefaults.shapes(), modifier = Modifier.fillMaxWidth()) { Icon(Icons.Rounded.Place, null, tint = Tono.rojo); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.marcar_mapa)) }
                }
                BloqueForm(Icons.Rounded.Schedule, stringResource(R.string.salida_programada), Tono.naranja, plegable = true, abierto0 = false, resumen = fecha + (if (hora.isNotBlank()) " $hora" else "")) {
                    var verFecha by remember { mutableStateOf(false) }; var verHora by remember { mutableStateOf(false) }
                    Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                        FilledTonalButton({ verFecha = true }, shapes = ButtonDefaults.shapes(), modifier = Modifier.weight(1.2f).height(56.dp)) { Icon(Icons.Rounded.CalendarMonth, null); Spacer(Modifier.width(8.dp)); Text(fecha, maxLines = 1) }
                        FilledTonalButton({ verHora = true }, shapes = ButtonDefaults.shapes(), modifier = Modifier.weight(1f).height(56.dp)) { Icon(Icons.Rounded.Schedule, null); Spacer(Modifier.width(8.dp)); Text(hora.ifBlank { stringResource(R.string.hora_hhmm) }, maxLines = 1) }
                    }
                    if (verFecha) { val st = rememberDatePickerState(initialSelectedDateMillis = try { java.time.LocalDate.parse(fecha).atStartOfDay(java.time.ZoneOffset.UTC).toInstant().toEpochMilli() } catch (x: Exception) { null })
                        DatePickerDialog(onDismissRequest = { verFecha = false }, confirmButton = { TextButton({ st.selectedDateMillis?.let { fecha = java.time.Instant.ofEpochMilli(it).atZone(java.time.ZoneOffset.UTC).toLocalDate().toString() }; verFecha = false }) { Text(stringResource(R.string.guardar)) } },
                            dismissButton = { TextButton({ verFecha = false }) { Text(stringResource(R.string.cancelar)) } }) { DatePicker(st) } }
                    if (verHora) { val st = rememberTimePickerState(hora.take(2).toIntOrNull() ?: 8, hora.drop(3).toIntOrNull() ?: 0, true)
                        com.custodiapp.campo.ui.DialogoAncho(onDismissRequest = { verHora = false }, text = { TimePicker(st) }, confirmButton = { TextButton({ hora = "%02d:%02d".format(st.hour, st.minute); verHora = false }) { Text(stringResource(R.string.guardar)) } },
                            dismissButton = { TextButton({ verHora = false }) { Text(stringResource(R.string.cancelar)) } }) }
                }
                BloqueForm(Icons.Rounded.Alarm, stringResource(R.string.programacion), Tono.naranja, plegable = true, abierto0 = false, resumen = x.ventHasta.replace("T", " ")) {
                    SelectorFechaHora(stringResource(R.string.entrega_hasta), x.ventHasta) { x = x.copy(ventHasta = it) }
                    Text(stringResource(R.string.entrega_hasta_ayuda), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    SelectorFechaHora(stringResource(R.string.entrega_desde), x.ventDesde) { x = x.copy(ventDesde = it) }
                    Text(stringResource(R.string.frecuencia_rep), style = MaterialTheme.typography.labelLarge, color = Tono.naranja)
                    androidx.compose.foundation.layout.FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp)) { com.custodiapp.campo.data.FRECUENCIAS.forEach { f ->
                        androidx.compose.material3.FilterChip(x.frecuencia == f, { x = x.copy(frecuencia = f) }, label = { Text(when (f) { 60 -> stringResource(R.string.cada_hora); 120 -> stringResource(R.string.cada_2h); else -> stringResource(R.string.cada_min, f) }) }) } }
                    Text(stringResource(R.string.frecuencia_ayuda), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
                BloqueForm(Icons.Rounded.Groups, stringResource(R.string.equipo), Tono.verde, plegable = true, abierto0 = false, resumen = if (con == null) pendTxt else "") {
                    SelectorRegistro(stringResource(R.string.camion_reg), registros(e.docs, "camiones").map { (id, c) -> id to listOf(c.optString("placa"), c.optString("marca")).filter { it.isNotBlank() }.joinToString(" · ") }, cam, Icons.Rounded.LocalShipping, Tono.ambar) { cam = it }
                    val choferes = registros(e.docs, "conductores").map { (id, r) -> id to r.optString("nombre") + " · " + r.optString("cedula") }
                    val custodios = registros(e.docs, "escoltas").map { (id, r) -> id to r.optString("nombre") + " · " + r.optString("cedula") }
                    SelectorRegistro(stringResource(R.string.chofer), choferes, con, Icons.Rounded.Badge, Tono.azul) { con = it }
                    if (ver2c) Row(verticalAlignment = Alignment.CenterVertically) { Box(Modifier.weight(1f)) { SelectorRegistro(stringResource(R.string.segundo_chofer), choferes.filter { it.first != con }, x.con2, Icons.Rounded.Badge, Tono.azul) { x = x.copy(con2 = it) } }
                        IconButton({ ver2c = false; x = x.copy(con2 = null) }) { Icon(Icons.Rounded.Delete, stringResource(R.string.quitar)) } }
                    else TextButton({ ver2c = true }) { Icon(Icons.Rounded.Add, null); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.agregar_segundo_chofer)) }
                    Row(verticalAlignment = Alignment.CenterVertically) { Switch(!x.sinEscolta, { x = x.copy(sinEscolta = !it) }); Spacer(Modifier.width(10.dp)); Text(stringResource(R.string.con_custodio)) }
                    if (x.sinEscolta) Text(stringResource(R.string.sin_custodio_ayuda), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    else {
                        SelectorRegistro(stringResource(R.string.custodio), custodios, esc, Icons.Rounded.Shield, Tono.morado) { esc = it }
                        if (ver2e) Row(verticalAlignment = Alignment.CenterVertically) { Box(Modifier.weight(1f)) { SelectorRegistro(stringResource(R.string.segundo_custodio), custodios.filter { it.first != esc }, x.esc2, Icons.Rounded.Shield, Tono.morado) { x = x.copy(esc2 = it) } }
                            IconButton({ ver2e = false; x = x.copy(esc2 = null) }) { Icon(Icons.Rounded.Delete, stringResource(R.string.quitar)) } }
                        else TextButton({ ver2e = true }) { Icon(Icons.Rounded.Add, null); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.agregar_segundo_custodio)) }
                    }
                }
                BloqueForm(Icons.Rounded.LocalParking, stringResource(R.string.paradas), Tono.azul, plegable = true, abierto0 = false, resumen = if (paradas.isEmpty()) "" else paradas.size.toString()) {
                    // 1.5.34: mapa con la ruta que pasa por las paradas y «Ordenar por recorrido» (como la web)
                    val ptA = com.custodiapp.campo.data.parCoords(x.origenPt.ifBlank { com.custodiapp.campo.data.coordCiudad(e.docs, origen) })
                    val ptB = com.custodiapp.campo.data.parCoords(x.destinoPt.ifBlank { com.custodiapp.campo.data.coordCiudad(e.docs, destino) })
                    val ptsP = paradas.indices.map { com.custodiapp.campo.data.parCoords(paradasC.getOrNull(it).orEmpty()) }
                    if (ptsP.any { it != null }) {
                        MapaParadas(ptA, ptB, ptsP, paradas.toList(), Modifier.fillMaxWidth().height(220.dp).clip(MaterialTheme.shapes.large))
                        if (ptsP.count { it != null } >= 2) OutlinedButton({ alc.launch {
                            val linea = if (ptA != null && ptB != null) com.custodiapp.campo.data.rutaPorPuntos(listOf(ptA, ptB)) else null
                            val orden = com.custodiapp.campo.data.ordenParadas(ptA, linea, ptsP)
                            val n = orden.map { paradas[it] }; val c = orden.map { paradasC.getOrNull(it).orEmpty() }
                            paradas.clear(); paradas.addAll(n); paradasC.clear(); paradasC.addAll(c) } }, shapes = ButtonDefaults.shapes(), modifier = Modifier.fillMaxWidth()) {
                            Icon(Icons.Rounded.Route, null); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.ordenar_recorrido)) }
                    }
                    paradas.forEachIndexed { i, p -> Row(verticalAlignment = Alignment.CenterVertically) {
                        // 1.5.11: campo simple con sugerencias debajo (el menú desplegable dentro de la fila cerraba la app)
                        Column(Modifier.weight(1f)) {
                            OutlinedTextField(p, { paradas[i] = it }, label = { Text(stringResource(R.string.parada_num, i + 1)) }, leadingIcon = { Icon(Icons.Rounded.LocalParking, null, tint = Tono.azul) }, singleLine = true, shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth())
                            val S = if (p.length < 2) emptyList() else ciudades.filter { it.lowercase().contains(p.lowercase()) && it != p }.take(3)
                            if (S.isNotEmpty()) Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) { S.forEach { c -> SuggestionChip({ paradas[i] = c }, label = { Text(c, maxLines = 1) }) } }
                        }
                        IconButton({ elegirPt = "p$i" }) { Icon(Icons.Rounded.Place, stringResource(R.string.marcar_mapa), tint = if (com.custodiapp.campo.data.parCoords(paradasC.getOrNull(i).orEmpty()) != null) Tono.verde else MaterialTheme.colorScheme.onSurfaceVariant) }
                        IconButton({ paradas.removeAt(i); if (i < paradasC.size) paradasC.removeAt(i) }) { Icon(Icons.Rounded.Delete, stringResource(R.string.quitar)) } } }
                    if (paradas.size < 20) Button({ elegirPt = "pnueva" }, shapes = ButtonDefaults.shapes(), modifier = Modifier.fillMaxWidth(), colors = ButtonDefaults.buttonColors(containerColor = Tono.azul, contentColor = Color.White)) {
                        Icon(Icons.Rounded.Place, null); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.parada_en_mapa)) }
                    if (paradas.size < 20) OutlinedButton({ paradas.add(""); paradasC.add("") }, shapes = ButtonDefaults.shapes(), modifier = Modifier.fillMaxWidth()) { Icon(Icons.Rounded.Add, null); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.agregar_parada)) }
                }
                BloqueForm(Icons.Rounded.Inventory2, stringResource(R.string.carga), Tono.ambar, plegable = true, abierto0 = false, resumen = carga) {
                    OutlinedTextField(carga, { carga = it }, label = { Text(stringResource(R.string.tipo_carga)) }, singleLine = true, shape = forma, modifier = Modifier.fillMaxWidth())
                    Text(stringResource(R.string.detalle_mercancia), style = MaterialTheme.typography.labelLarge, color = Tono.ambar)
                    val num = KeyboardOptions(keyboardType = KeyboardType.Decimal)
                    Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        OutlinedTextField(x.peso, { x = x.copy(peso = it) }, label = { Text(stringResource(R.string.peso_kg)) }, singleLine = true, keyboardOptions = num, shape = forma, modifier = Modifier.weight(1f))
                        OutlinedTextField(x.volumen, { x = x.copy(volumen = it) }, label = { Text(stringResource(R.string.volumen_m3)) }, singleLine = true, keyboardOptions = num, shape = forma, modifier = Modifier.weight(1f))
                        OutlinedTextField(x.bultos, { x = x.copy(bultos = it) }, label = { Text(stringResource(R.string.bultos)) }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number), shape = forma, modifier = Modifier.weight(1f)) }
                    Row(verticalAlignment = Alignment.CenterVertically) { Switch(x.hazmat, { x = x.copy(hazmat = it) }); Spacer(Modifier.width(10.dp)); Text(stringResource(R.string.hazmat)) }
                    if (x.hazmat) OutlinedTextField(x.hazmatInfo, { x = x.copy(hazmatInfo = it) }, label = { Text(stringResource(R.string.hazmat_info)) }, singleLine = true, shape = forma, modifier = Modifier.fillMaxWidth())
                    Row(verticalAlignment = Alignment.CenterVertically) { Switch(x.frio, { x = x.copy(frio = it) }); Spacer(Modifier.width(10.dp)); Text(stringResource(R.string.cadena_frio)) }
                    if (x.frio) Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        OutlinedTextField(x.tMin, { x = x.copy(tMin = it) }, label = { Text(stringResource(R.string.t_min)) }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Text), shape = forma, modifier = Modifier.weight(1f))
                        OutlinedTextField(x.tMax, { x = x.copy(tMax = it) }, label = { Text(stringResource(R.string.t_max)) }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Text), shape = forma, modifier = Modifier.weight(1f)) }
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
                BloqueForm(Icons.Rounded.Lock, stringResource(R.string.precintos), Tono.rojo, plegable = true, abierto0 = false, resumen = if (sinPrecinto) "—" else precL.count { it.isNotBlank() }.let { if (it == 0) pendTxt else it.toString() }) {
                    // 1.5.11: un campo por precinto (a veces llevan 2 o 3), como en la web
                    if (!sinPrecinto) {
                        precL.forEachIndexed { i, pr -> Row(verticalAlignment = Alignment.CenterVertically) {
                            OutlinedTextField(pr, { precL[i] = it.uppercase().trim(); err = "" }, label = { Text(stringResource(R.string.precinto_n, i + 1)) }, leadingIcon = { Icon(Icons.Rounded.Lock, null, tint = Tono.rojo) },
                                trailingIcon = { IconButton({ com.custodiapp.campo.ui.escanearCodigo(ctx) { v -> precL[i] = v.uppercase().trim(); err = "" } }) { Icon(Icons.Rounded.QrCodeScanner, stringResource(R.string.escanear_codigo), tint = Tono.rojo) } }, singleLine = true, shape = forma, modifier = Modifier.weight(1f))
                            if (precL.size > 1) IconButton({ precL.removeAt(i) }) { Icon(Icons.Rounded.Delete, stringResource(R.string.quitar)) } } }
                        if (precL.size < 10) OutlinedButton({ precL.add("") }, shapes = ButtonDefaults.shapes(), modifier = Modifier.fillMaxWidth()) { Icon(Icons.Rounded.Add, null); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.agregar_precinto)) }
                    }
                    Row(verticalAlignment = Alignment.CenterVertically) { Switch(sinPrecinto, { sinPrecinto = it; err = "" }); Spacer(Modifier.width(10.dp)); Text(stringResource(R.string.sin_precinto)) }
                }
                BloqueForm(Icons.Rounded.PhotoCamera, stringResource(R.string.fotos_soporte), Tono.morado, plegable = true, abierto0 = false, resumen = if (fotos.isEmpty() && fotosPrevias.isEmpty()) "" else (fotos.size + fotosPrevias.size).toString()) {
                    if (fotos.isNotEmpty()) LazyRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) { items(fotos, key = { it.first }) { (id, bm) ->
                        Box { if (bm != null) Image(bm.asImageBitmap(), null, Modifier.size(96.dp).clip(MaterialTheme.shapes.large), contentScale = ContentScale.Crop)
                            FilledIconButton({ fotos.removeAll { it.first == id } }, Modifier.align(Alignment.TopEnd).size(28.dp)) { Icon(Icons.Rounded.Close, stringResource(R.string.quitar), Modifier.size(16.dp)) } } } }
                    Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                        FilledTonalButton({ tomarFoto() }, shapes = ButtonDefaults.shapes(), modifier = Modifier.weight(1f)) { Icon(Icons.Rounded.PhotoCamera, null); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.tomar_foto)) }
                        FilledTonalButton({ galeria.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly)) }, shapes = ButtonDefaults.shapes(), modifier = Modifier.weight(1f)) { Icon(Icons.Rounded.PhotoLibrary, null); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.agregar_foto)) }
                    }
                }
                BloqueForm(Icons.Rounded.Notes, stringResource(R.string.observaciones), Tono.verde, plegable = true, abierto0 = false, resumen = obs.take(20)) {
                    OutlinedTextField(obs, { obs = it }, label = { Text(stringResource(R.string.observaciones)) }, minLines = 2, shape = forma, modifier = Modifier.fillMaxWidth())
                }
                if (editar == null) BloqueForm(Icons.Rounded.Email, stringResource(R.string.destinatarios), Tono.azul, plegable = true, abierto0 = false, resumen = correos.count { it.optBoolean("activo", true) }.toString()) {
                    EditorDestinatarios(e, correos.toList(), correosPropios) { N -> correos.clear(); correos.addAll(N); correosPropios = true }
                }
                if (err.isNotEmpty()) Card(colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.errorContainer), shape = forma) { Text(err, Modifier.padding(14.dp), color = MaterialTheme.colorScheme.onErrorContainer) }
            }
        }
    }
}

/** 1.5.22: fecha y hora («AAAA-MM-DDTHH:MM», como fechaHora() de la web); vacío = sin fecha. */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
internal fun SelectorFechaHora(etiqueta: String, valor: String, cambiar: (String) -> Unit) {
    val f = valor.take(10).takeIf { Regex("^\\d{4}-\\d{2}-\\d{2}$").matches(it) }.orEmpty(); val h = valor.takeIf { it.length >= 16 }?.substring(11, 16).orEmpty()
    var verFecha by remember { mutableStateOf(false) }; var verHora by remember { mutableStateOf(false) }
    Text(etiqueta, style = MaterialTheme.typography.labelLarge)
    Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
        FilledTonalButton({ verFecha = true }, shapes = ButtonDefaults.shapes(), modifier = Modifier.weight(1.2f).height(52.dp)) { Icon(Icons.Rounded.CalendarMonth, null); Spacer(Modifier.width(8.dp)); Text(f.ifBlank { stringResource(R.string.fecha) }, maxLines = 1) }
        FilledTonalButton({ verHora = true }, shapes = ButtonDefaults.shapes(), enabled = f.isNotBlank(), modifier = Modifier.weight(1f).height(52.dp)) { Icon(Icons.Rounded.Schedule, null); Spacer(Modifier.width(8.dp)); Text(h.ifBlank { stringResource(R.string.hora_hhmm) }, maxLines = 1) }
        if (valor.isNotBlank()) IconButton({ cambiar("") }) { Icon(Icons.Rounded.Close, stringResource(R.string.quitar)) }
    }
    if (verFecha) { val st = rememberDatePickerState(initialSelectedDateMillis = try { java.time.LocalDate.parse(f).atStartOfDay(java.time.ZoneOffset.UTC).toInstant().toEpochMilli() } catch (x: Exception) { null })
        DatePickerDialog(onDismissRequest = { verFecha = false }, confirmButton = { TextButton({ st.selectedDateMillis?.let { cambiar(java.time.Instant.ofEpochMilli(it).atZone(java.time.ZoneOffset.UTC).toLocalDate().toString() + "T" + h.ifBlank { "00:00" }) }; verFecha = false }) { Text(stringResource(R.string.guardar)) } },
            dismissButton = { TextButton({ verFecha = false }) { Text(stringResource(R.string.cancelar)) } }) { DatePicker(st) } }
    if (verHora) { val st = rememberTimePickerState(h.take(2).toIntOrNull() ?: 18, h.drop(3).toIntOrNull() ?: 0, true)
        com.custodiapp.campo.ui.DialogoAncho(onDismissRequest = { verHora = false }, text = { TimePicker(st) }, confirmButton = { TextButton({ cambiar(f + "T" + "%02d:%02d".format(st.hour, st.minute)); verHora = false }) { Text(stringResource(R.string.guardar)) } },
            dismissButton = { TextButton({ verHora = false }) { Text(stringResource(R.string.cancelar)) } }) }
}
