package com.custodiapp.campo.ui.pantallas

import android.Manifest
import android.content.pm.PackageManager
import android.graphics.BitmapFactory
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.ArrowBack
import androidx.compose.material.icons.automirrored.rounded.Send
import androidx.compose.material.icons.rounded.AddAPhoto
import androidx.compose.material.icons.rounded.CalendarMonth
import androidx.compose.material.icons.rounded.Close
import androidx.compose.material.icons.rounded.DirectionsCar
import androidx.compose.material.icons.rounded.HourglassTop
import androidx.compose.material.icons.rounded.PhotoLibrary
import androidx.compose.material.icons.rounded.TwoWheeler
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularWavyProgressIndicator
import androidx.compose.material3.DatePicker
import androidx.compose.material3.DatePickerDialog
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ExperimentalMaterial3ExpressiveApi
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.LoadingIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.MediumExtendedFloatingActionButton
import androidx.compose.material3.MediumFlexibleTopAppBar
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.SnackbarHost
import androidx.compose.material3.SnackbarHostState
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBarDefaults
import androidx.compose.material3.rememberDatePickerState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateMapOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.input.nestedscroll.nestedScroll
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.core.content.ContextCompat
import androidx.core.content.FileProvider
import com.custodiapp.campo.R
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.ErrorApi
import com.custodiapp.campo.data.Estado
import com.custodiapp.campo.data.Fotos
import com.custodiapp.campo.ui.BotonesConectados
import com.custodiapp.campo.ui.Placa
import com.custodiapp.campo.ui.aparecer
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import org.json.JSONObject
import java.io.File

/** Campos de foto de la ficha, en el orden del formulario de la web. */
private val FOTOS_LIC = listOf("licF" to R.string.adelante, "licT" to R.string.atras_lado)
private val FOTOS_DOCS = listOf("tarjF" to R.string.tarjeta_adelante, "tarjT" to R.string.tarjeta_atras, "soatF" to R.string.soat_foto, "tecnoF" to R.string.tecno_foto)
private val FOTOS_VEH = listOf("vehF" to R.string.adelante, "vehA" to R.string.atras_lado, "vehI" to R.string.lado_izq, "vehD" to R.string.lado_der)

/** Diferencia entre lo actual y lo editado: solo viaja lo que cambió (el servidor vuelve a comprobarlo). */
fun cambiosFicha(actual: JSONObject, editado: Map<String, Any>): JSONObject {
    val o = JSONObject()
    editado.forEach { (k, v) -> if (!actual.has(k)) return@forEach
        val n = if (v is Boolean) v else v.toString().trim().let { if (k == "vehiculo") it.uppercase().replace(Regex("[^A-Z0-9-]"), "") else it }
        val a = if (v is Boolean) actual.optBoolean(k) else actual.optString(k)
        if (n != a) o.put(k, n) }
    return o
}

/**
 * «Mis datos»: el custodio o el chofer corrige su ficha (vehículo, placa, armado, licencia, vencimientos, fotos).
 * No cambia nada directo: envía una solicitud que la sala aprueba («Cambios de datos por aprobar» del panel web).
 */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class, ExperimentalLayoutApi::class)
@Composable
fun PantallaMisDatos(e: Estado, inicial: JSONObject? = null, volver: () -> Unit) {
    val ctx = LocalContext.current; val alc = rememberCoroutineScope(); val aviso = remember { SnackbarHostState() }
    var ficha by remember { mutableStateOf<JSONObject?>(null) }; var error by remember { mutableStateOf("") }; var enviando by remember { mutableStateOf(false) }
    val ed = remember { mutableStateMapOf<String, Any>() }; var nota by remember { mutableStateOf("") }
    val msgSin = stringResource(R.string.mis_datos_sin_cambios); val msgOk = stringResource(R.string.mis_datos_enviado)
    LaunchedEffect(Unit) {
        try { val r = inicial ?: Campo.fichaMia(); if (r.optBoolean("ok")) { ficha = r; val c = r.optJSONObject("campos") ?: JSONObject(); c.keys().forEach { k -> ed[k] = c.get(k) } } else error = r.optString("mensaje") }
        catch (x: ErrorApi) { error = when { x.sinRed -> ctx.getString(R.string.error_red); x.status == 404 -> ctx.getString(R.string.servidor_viejo); else -> x.message.orEmpty() } } // 404: servidor anterior a 1.9.94 (sin r=ficha_*)
    }
    val sol = e.docs.optJSONObject("fichacambios/" + Campo.almacen.uid) ?: ficha?.optJSONObject("solicitud")
    val desp = TopAppBarDefaults.exitUntilCollapsedScrollBehavior()
    Scaffold(
        modifier = Modifier.nestedScroll(desp.nestedScrollConnection),
        topBar = { MediumFlexibleTopAppBar(title = { Text(stringResource(R.string.mis_datos), style = MaterialTheme.typography.headlineMediumEmphasized) },
            subtitle = { ficha?.let { Text(it.optString("nombre") + " · " + it.optString("cedula")) } },
            navigationIcon = { com.custodiapp.campo.ui.BotonAtras(volver) }, scrollBehavior = desp) },
        floatingActionButton = {
            if (ficha != null) MediumExtendedFloatingActionButton(text = { Text(stringResource(R.string.mis_datos_enviar)) }, icon = { if (enviando) CircularWavyProgressIndicator(Modifier.size(24.dp)) else Icon(Icons.AutoMirrored.Rounded.Send, null) }, onClick = {
                val c = cambiosFicha(ficha!!.optJSONObject("campos") ?: JSONObject(), ed)
                if (c.length() == 0) { alc.launch { aviso.showSnackbar(msgSin) }; return@MediumExtendedFloatingActionButton }
                enviando = true
                alc.launch { val m = try { val r = Campo.fichaSolicitar(c, nota); ficha!!.put("solicitud", r.optJSONObject("solicitud")); nota = ""; Campo.pronto(); msgOk } catch (x: ErrorApi) { if (x.sinRed) ctx.getString(R.string.error_red) else x.message.orEmpty() }; enviando = false; aviso.showSnackbar(m) }
            })
        },
        snackbarHost = { SnackbarHost(aviso) },
    ) { pad ->
        val f = ficha
        if (f == null) { Box(Modifier.fillMaxSize().padding(pad), contentAlignment = Alignment.Center) { if (error.isNotEmpty()) Text(error, Modifier.padding(24.dp), color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodyLarge, textAlign = androidx.compose.ui.text.style.TextAlign.Center) else LoadingIndicator() }; return@Scaffold }
        val esC = f.optString("tipo") == "custodio"
        LazyColumn(Modifier.fillMaxSize().padding(top = pad.calculateTopPadding()), contentPadding = PaddingValues(16.dp, 4.dp, 16.dp, 120.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            item { Text(stringResource(R.string.mis_datos_ayuda) + " " + stringResource(R.string.mis_datos_identidad), style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant) }
            sol?.let { s -> item { EstadoSolicitud(s) } }
            item { Bloque(stringResource(R.string.foto_perfil), 0) { FilaFotos(listOf("foto" to R.string.foto_perfil), ed, if (esC) "custodios" else "choferes") } }
            item {
                Bloque(stringResource(R.string.contacto), 1) {
                    CampoTexto(ed, "tel", R.string.telefono, KeyboardType.Phone); CampoTexto(ed, "correo", R.string.correo, KeyboardType.Email)
                    CampoTexto(ed, "telegram", R.string.telegram); CampoTexto(ed, "empresa", R.string.empresa)
                }
            }
            if (esC) item {
                Bloque(stringResource(R.string.vehiculo_armamento), 2) {
                    Row(verticalAlignment = Alignment.CenterVertically) { CampoTexto(ed, "vehiculo", R.string.placa_vehiculo, mayus = true, modifier = Modifier.weight(1f)); Spacer(Modifier.width(10.dp)); Placa(ed["vehiculo"]?.toString().orEmpty()) }
                    CampoTexto(ed, "vehModelo", R.string.modelo_vehiculo)
                    Etiq(R.string.tipo_vehiculo); BotonesConectados(listOf("moto" to stringResource(R.string.moto), "carro" to stringResource(R.string.carro)), ed["tipoVeh"]?.toString() ?: "moto") { ed["tipoVeh"] = it }
                    Etiq(R.string.custodio_armado); BotonesConectados(listOf("1" to stringResource(R.string.si), "0" to stringResource(R.string.no)), if (ed["armado"] == true) "1" else "0") { ed["armado"] = it == "1" }
                    Fecha(ed, "permVence", R.string.vence_permiso)
                }
            }
            item {
                Bloque(stringResource(R.string.licencia_docs), 3) {
                    if (!esC) CampoTexto(ed, "licencia", R.string.licencia_num)
                    Fecha(ed, "licVence", R.string.vence_licencia)
                    if (esC) { Fecha(ed, "soatVence", R.string.vence_soat); Fecha(ed, "tecnoVence", R.string.vence_tecno) } else Fecha(ed, "medVence", R.string.vence_medico)
                }
            }
            item { Bloque(stringResource(R.string.fotos_licencia), 4) { FilaFotos(FOTOS_LIC, ed, if (esC) "custodios" else "choferes") } }
            if (esC) {
                item { Bloque(stringResource(R.string.fotos_docs_vehiculo), 5) { FilaFotos(FOTOS_DOCS, ed, "custodios") } }
                item { Bloque(stringResource(R.string.fotos_vehiculo), 6) { FilaFotos(FOTOS_VEH, ed, "custodios") } }
            }
            item { OutlinedTextField(nota, { nota = it }, label = { Text(stringResource(R.string.mis_datos_nota)) }, modifier = Modifier.fillMaxWidth(), shape = MaterialTheme.shapes.large, minLines = 2) }
        }
    }
}

@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
private fun EstadoSolicitud(s: JSONObject) {
    val ctx = LocalContext.current
    val (fondo, tinta, txt) = when (s.optString("estado")) {
        "pendiente" -> Triple(MaterialTheme.colorScheme.tertiaryContainer, MaterialTheme.colorScheme.onTertiaryContainer, stringResource(R.string.mis_datos_pendiente, com.custodiapp.campo.data.fechaHora(s.optString("t"), ctx)))
        "rechazado" -> Triple(MaterialTheme.colorScheme.errorContainer, MaterialTheme.colorScheme.onErrorContainer, stringResource(R.string.mis_datos_rechazado, s.optString("motivo")))
        else -> Triple(MaterialTheme.colorScheme.primaryContainer, MaterialTheme.colorScheme.onPrimaryContainer, stringResource(R.string.mis_datos_aprobado))
    }
    Card(colors = CardDefaults.cardColors(containerColor = fondo, contentColor = tinta), shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth()) {
        Row(Modifier.padding(14.dp), verticalAlignment = Alignment.CenterVertically) { if (s.optString("estado") == "pendiente") { Icon(Icons.Rounded.HourglassTop, null); Spacer(Modifier.width(10.dp)) }; Text(txt, style = MaterialTheme.typography.bodyMedium) }
    }
}

@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
private fun Bloque(t: String, i: Int, c: @Composable () -> Unit) {
    Card(shape = MaterialTheme.shapes.extraLarge, colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceContainerLow), modifier = Modifier.fillMaxWidth().aparecer(i)) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) { Text(t, style = MaterialTheme.typography.titleMediumEmphasized, color = MaterialTheme.colorScheme.primary); c() }
    }
}

@Composable private fun Etiq(r: Int) { Text(stringResource(r), style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.onSurfaceVariant) }

@Composable
private fun CampoTexto(ed: MutableMap<String, Any>, k: String, r: Int, tipo: KeyboardType = KeyboardType.Text, mayus: Boolean = false, modifier: Modifier = Modifier.fillMaxWidth()) {
    OutlinedTextField(ed[k]?.toString().orEmpty(), { ed[k] = if (mayus) it.uppercase() else it }, label = { Text(stringResource(r)) }, singleLine = true, modifier = modifier, shape = MaterialTheme.shapes.medium,
        keyboardOptions = KeyboardOptions(keyboardType = tipo, capitalization = if (mayus) KeyboardCapitalization.Characters else KeyboardCapitalization.None))
}

/** Fecha de vencimiento con el calendario de Material 3 (se guarda AAAA-MM-DD, como la web). */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun Fecha(ed: MutableMap<String, Any>, k: String, r: Int) {
    var abierto by remember { mutableStateOf(false) }; val v = ed[k]?.toString().orEmpty()
    Surface(onClick = { abierto = true }, shape = MaterialTheme.shapes.medium, color = MaterialTheme.colorScheme.surfaceContainerHigh, modifier = Modifier.fillMaxWidth()) {
        Row(Modifier.padding(horizontal = 14.dp, vertical = 10.dp), verticalAlignment = Alignment.CenterVertically) {
            Icon(Icons.Rounded.CalendarMonth, null, tint = MaterialTheme.colorScheme.primary); Spacer(Modifier.width(10.dp))
            Column(Modifier.weight(1f)) { Text(stringResource(r), style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant); Text(v.ifEmpty { "—" }, style = MaterialTheme.typography.bodyLarge) }
        }
    }
    if (abierto) {
        val ms = try { java.time.LocalDate.parse(v).atStartOfDay(java.time.ZoneOffset.UTC).toInstant().toEpochMilli() } catch (x: Exception) { null }
        val st = rememberDatePickerState(initialSelectedDateMillis = ms)
        DatePickerDialog(onDismissRequest = { abierto = false }, confirmButton = { TextButton({ st.selectedDateMillis?.let { ed[k] = java.time.Instant.ofEpochMilli(it).atZone(java.time.ZoneOffset.UTC).toLocalDate().toString() }; abierto = false }, shapes = androidx.compose.material3.ButtonDefaults.shapes()) { Text(stringResource(R.string.aceptar)) } },
            dismissButton = { TextButton({ abierto = false }, shapes = androidx.compose.material3.ButtonDefaults.shapes()) { Text(stringResource(R.string.cancelar)) } }) { DatePicker(st) }
    }
}

/** Fotos de la ficha: miniatura (baja del servidor), cámara o galería; la foto nueva sube enseguida y queda en la solicitud. */
@OptIn(ExperimentalLayoutApi::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
private fun FilaFotos(L: List<Pair<String, Int>>, ed: MutableMap<String, Any>, carpeta: String) {
    val ctx = LocalContext.current; val alc = rememberCoroutineScope(); var cual by remember { mutableStateOf("") }; var subiendo by remember { mutableStateOf("") }
    var archivo by remember { mutableStateOf<File?>(null) }
    fun subir(f: File) { val k = cual; subiendo = k; alc.launch {
        try { val (mx, q) = Fotos.calidad(Campo.marca()); val b = withContext(Dispatchers.Default) { Fotos.comprimir(f, mx, q) }; f.delete(); ed[k] = Campo.subirFotoFicha(b, carpeta) }
        catch (x: Exception) { android.widget.Toast.makeText(ctx, ctx.getString(R.string.error_red), android.widget.Toast.LENGTH_LONG).show() } finally { subiendo = "" } } }
    val camara = rememberLauncherForActivityResult(ActivityResultContracts.TakePicture()) { ok -> archivo?.let { if (ok && it.length() > 0) subir(it) } }
    val galeria = rememberLauncherForActivityResult(ActivityResultContracts.PickVisualMedia()) { uri -> uri ?: return@rememberLauncherForActivityResult
        val f = File(File(ctx.cacheDir, "camara").apply { mkdirs() }, "g${System.currentTimeMillis()}.jpg"); ctx.contentResolver.openInputStream(uri)?.use { i -> f.outputStream().use { i.copyTo(it) } }; subir(f) }
    val permiso = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { if (it) archivo?.let { f -> camara.launch(FileProvider.getUriForFile(ctx, ctx.packageName + ".fotos", f)) } }
    FlowRow(horizontalArrangement = Arrangement.spacedBy(10.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
        L.forEach { (k, r) ->
            Column(Modifier.width(140.dp)) {
                Text(stringResource(r), style = MaterialTheme.typography.labelMedium, maxLines = 1)
                Box(Modifier.size(140.dp, 100.dp).background(MaterialTheme.colorScheme.surfaceContainerHighest, MaterialTheme.shapes.medium), contentAlignment = Alignment.Center) {
                    val id = ed[k]?.toString().orEmpty()
                    var bm by remember(id) { mutableStateOf<android.graphics.Bitmap?>(null) }
                    LaunchedEffect(id) { if (id.isNotEmpty()) bm = try { val f = Campo.archivo(id, ctx.cacheDir); withContext(Dispatchers.Default) { BitmapFactory.decodeFile(f.path, BitmapFactory.Options().apply { inSampleSize = 4 }) } } catch (x: Exception) { null } }
                    when {
                        subiendo == k -> LoadingIndicator()
                        bm != null -> Image(bm!!.asImageBitmap(), null, Modifier.fillMaxSize().background(MaterialTheme.colorScheme.surfaceContainerHighest, MaterialTheme.shapes.medium), contentScale = ContentScale.Crop)
                        else -> Icon(Icons.Rounded.AddAPhoto, null, tint = MaterialTheme.colorScheme.onSurfaceVariant)
                    }
                }
                Row {
                    IconButton({ cual = k; val f = File(File(ctx.cacheDir, "camara").apply { mkdirs() }, "m${System.currentTimeMillis()}.jpg"); archivo = f
                        if (ContextCompat.checkSelfPermission(ctx, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED) camara.launch(FileProvider.getUriForFile(ctx, ctx.packageName + ".fotos", f)) else permiso.launch(Manifest.permission.CAMERA) }, shapes = androidx.compose.material3.IconButtonDefaults.shapes()) { Icon(Icons.Rounded.AddAPhoto, stringResource(R.string.tomar_foto)) }
                    IconButton({ cual = k; galeria.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly)) }, shapes = androidx.compose.material3.IconButtonDefaults.shapes()) { Icon(Icons.Rounded.PhotoLibrary, stringResource(R.string.agregar_foto)) }
                    if (ed[k]?.toString().orEmpty().isNotEmpty()) IconButton({ ed[k] = "" }, shapes = androidx.compose.material3.IconButtonDefaults.shapes()) { Icon(Icons.Rounded.Close, stringResource(R.string.quitar)) }
                }
            }
        }
    }
}
