package com.custodiapp.campo.ui.pantallas

import androidx.compose.material3.toShape
import androidx.compose.material.icons.rounded.LocalShipping
import androidx.compose.material.icons.rounded.Shield
import androidx.compose.material.icons.rounded.PhotoCamera
import androidx.compose.material.icons.rounded.Description
import androidx.compose.material.icons.rounded.CreditCard
import androidx.compose.material.icons.rounded.Badge
import androidx.compose.material.icons.rounded.ContactPhone
import androidx.compose.material.icons.rounded.Business
import androidx.compose.material.icons.rounded.Email
import androidx.compose.material.icons.rounded.Phone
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
import androidx.compose.ui.draw.clip
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.clickable
import androidx.compose.runtime.saveable.rememberSaveable

/** Campos de foto de la ficha, en el orden del formulario de la web. */
internal val FOTOS_LIC = listOf("licF" to R.string.adelante, "licT" to R.string.atras_lado)
internal val FOTOS_DOCS = listOf("tarjF" to R.string.tarjeta_adelante, "tarjT" to R.string.tarjeta_atras, "soatF" to R.string.soat_foto, "tecnoF" to R.string.tecno_foto)
internal val FOTOS_VEH = listOf("vehF" to R.string.adelante, "vehA" to R.string.atras_lado, "vehI" to R.string.lado_izq, "vehD" to R.string.lado_der)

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
    val ed = remember { mutableStateMapOf<String, Any>() }; val sel = rememberSelectorFotos(ed); var nota by remember { mutableStateOf("") }
    val msgSin = stringResource(R.string.mis_datos_sin_cambios); val msgOk = stringResource(R.string.mis_datos_enviado)
    LaunchedEffect(Unit) {
        try { val r = inicial ?: Campo.fichaMia(); if (r.optBoolean("ok")) { ficha = r; val c = r.optJSONObject("campos") ?: JSONObject(); c.keys().forEach { k -> if (!ed.containsKey(k)) ed[k] = c.get(k) } } else error = r.optString("mensaje") }
        catch (x: ErrorApi) { error = when { x.sinRed -> ctx.getString(R.string.error_red); x.status == 404 -> ctx.getString(R.string.servidor_viejo); else -> x.message.orEmpty() } } // 404: servidor anterior a 1.9.94 (sin r=ficha_*)
    }
    val sol = e.docs.optJSONObject("fichacambios/" + Campo.almacen.uid) ?: ficha?.optJSONObject("solicitud")
    val desp = TopAppBarDefaults.exitUntilCollapsedScrollBehavior()
    Scaffold(
        modifier = Modifier.nestedScroll(desp.nestedScrollConnection),
        topBar = { MediumFlexibleTopAppBar(title = { Text(stringResource(R.string.mis_datos), style = MaterialTheme.typography.headlineMediumEmphasized) },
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
            // 1.4.3 (pedido del dueño: «la pantalla de perfil debe verse como una pantalla de perfil»): cabecera con la foto grande, el nombre y el estado
            item { CabeceraPerfil(f, esC, ed, sel, sol) }
            item { Text(stringResource(R.string.mis_datos_ayuda) + " " + stringResource(R.string.mis_datos_identidad), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.padding(horizontal = 4.dp)) }
            item {
                Bloque(stringResource(R.string.contacto), 1, Icons.Rounded.ContactPhone) {
                    com.custodiapp.campo.ui.CampoTelefono(ed["tel"]?.toString().orEmpty(), { ed["tel"] = it }, stringResource(R.string.telefono), Modifier.fillMaxWidth()); CampoTexto(ed, "correo", R.string.correo, KeyboardType.Email, icono = Icons.Rounded.Email)
                    com.custodiapp.campo.ui.CampoTelegram(ed["telegram"]?.toString().orEmpty(), { ed["telegram"] = it }, stringResource(R.string.telegram), Modifier.fillMaxWidth()); CampoTexto(ed, "empresa", R.string.empresa, icono = Icons.Rounded.Business)
                }
            }
            if (esC) item {
                Bloque(stringResource(R.string.vehiculo_armamento), 2, Icons.Rounded.TwoWheeler) {
                    Row(verticalAlignment = Alignment.CenterVertically) { CampoTexto(ed, "vehiculo", R.string.placa_vehiculo, mayus = true, modifier = Modifier.weight(1f)); Spacer(Modifier.width(10.dp)); Placa(ed["vehiculo"]?.toString().orEmpty()) }
                    CampoTexto(ed, "vehModelo", R.string.modelo_vehiculo)
                    Etiq(R.string.tipo_vehiculo); BotonesConectados(listOf("moto" to stringResource(R.string.moto), "carro" to stringResource(R.string.carro)), ed["tipoVeh"]?.toString() ?: "moto") { ed["tipoVeh"] = it }
                    Etiq(R.string.custodio_armado); BotonesConectados(listOf("1" to stringResource(R.string.si), "0" to stringResource(R.string.no)), if (ed["armado"] == true) "1" else "0") { ed["armado"] = it == "1" }
                    Fecha(ed, "permVence", R.string.vence_permiso)
                }
            }
            item {
                Bloque(stringResource(R.string.licencia_docs), 3, Icons.Rounded.Badge) {
                    if (!esC) CampoTexto(ed, "licencia", R.string.licencia_num)
                    Fecha(ed, "licVence", R.string.vence_licencia)
                    if (esC) { Fecha(ed, "soatVence", R.string.vence_soat); Fecha(ed, "tecnoVence", R.string.vence_tecno) } else Fecha(ed, "medVence", R.string.vence_medico)
                }
            }
            item { Bloque(stringResource(R.string.fotos_licencia), 4, Icons.Rounded.CreditCard) { FilaFotos(FOTOS_LIC, ed, if (esC) "custodios" else "choferes", sel) } }
            if (esC) {
                item { Bloque(stringResource(R.string.fotos_docs_vehiculo), 5, Icons.Rounded.Description) { FilaFotos(FOTOS_DOCS, ed, "custodios", sel) } }
                item { Bloque(stringResource(R.string.fotos_vehiculo), 6, Icons.Rounded.PhotoCamera) { FilaFotos(FOTOS_VEH, ed, "custodios", sel) } }
            }
            item { SeccionSeguridad() } // 1.5.34: passkeys del custodio o chofer (entrar con huella, rostro o PIN)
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
internal fun Bloque(t: String, i: Int, icono: androidx.compose.ui.graphics.vector.ImageVector? = null, c: @Composable () -> Unit) {
    Card(shape = MaterialTheme.shapes.extraLarge, colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceContainerLow), modifier = Modifier.fillMaxWidth().aparecer(i)) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                icono?.let { Box(Modifier.size(36.dp).background(MaterialTheme.colorScheme.primaryContainer, androidx.compose.material3.MaterialShapes.Cookie6Sided.toShape()), contentAlignment = Alignment.Center) { Icon(it, null, Modifier.size(20.dp), tint = MaterialTheme.colorScheme.onPrimaryContainer) }; Spacer(Modifier.width(10.dp)) }
                Text(t, style = MaterialTheme.typography.titleMediumEmphasized, color = MaterialTheme.colorScheme.primary)
            }
            c() }
    }
}

@Composable private fun Etiq(r: Int) { Text(stringResource(r), style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.onSurfaceVariant) }

@Composable
internal fun CampoTexto(ed: MutableMap<String, Any>, k: String, r: Int, tipo: KeyboardType = KeyboardType.Text, mayus: Boolean = false, modifier: Modifier = Modifier.fillMaxWidth(), icono: androidx.compose.ui.graphics.vector.ImageVector? = null) {
    OutlinedTextField(ed[k]?.toString().orEmpty(), { ed[k] = if (mayus) it.uppercase() else it }, label = { Text(stringResource(r)) }, singleLine = true, modifier = modifier, shape = MaterialTheme.shapes.large,
        leadingIcon = icono?.let { { Icon(it, null, tint = MaterialTheme.colorScheme.primary) } },
        keyboardOptions = KeyboardOptions(keyboardType = tipo, capitalization = if (mayus) KeyboardCapitalization.Characters else KeyboardCapitalization.None))
}

/** Fecha de vencimiento con el calendario de Material 3 (se guarda AAAA-MM-DD, como la web). */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
internal fun Fecha(ed: MutableMap<String, Any>, k: String, r: Int) {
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

/**
 * 1.3.2: cámara y galería de «Mis datos» con UN solo juego de lanzadores para toda la pantalla (antes había uno por fila
 * dentro de la lista y la app se cerraba al tomar o elegir la foto). Lo pendiente (campo, carpeta, archivo) va en
 * rememberSaveable: si Android cierra la pantalla mientras la cámara está abierta, al volver la foto igual se carga.
 * La copia y la compresión van fuera del hilo principal y cualquier fallo (incluida la falta de memoria) se avisa sin cerrar la app.
 */
class SelectorFotos(val subiendo: String, val camara: (String, String) -> Unit, val galeria: (String, String) -> Unit)

@Composable
fun rememberSelectorFotos(ed: MutableMap<String, Any>): SelectorFotos {
    val ctx = LocalContext.current; val alc = rememberCoroutineScope()
    var pend by rememberSaveable { mutableStateOf("") } // "campo|carpeta|ruta del archivo"
    var subiendo by remember { mutableStateOf("") }
    fun aviso(r: Int) = android.widget.Toast.makeText(ctx, ctx.getString(r), android.widget.Toast.LENGTH_LONG).show()
    fun tomar(): List<String>? { val p = pend.split("|"); pend = ""; return if (p.size == 3) p else null }
    fun subir(k: String, carpeta: String, f: File, origen: android.net.Uri?) { subiendo = k; alc.launch {
        try {
            val b = withContext(Dispatchers.IO) {
                if (origen != null) ctx.contentResolver.openInputStream(origen)?.use { i -> f.outputStream().use { i.copyTo(it) } } ?: throw java.io.IOException("uri")
                val (mx, q) = Fotos.calidad(Campo.marca()); Fotos.comprimir(f, mx, q)
            }
            ed[k] = Campo.subirFotoFicha(b, carpeta)
        } catch (x: ErrorApi) { aviso(if (x.sinRed) R.string.error_red else R.string.foto_no_sube) }
        catch (x: Throwable) { if (x is kotlinx.coroutines.CancellationException) throw x; aviso(R.string.foto_no_sube) }
        finally { f.delete(); subiendo = "" } } }
    val camara = rememberLauncherForActivityResult(com.custodiapp.campo.data.CamaraTrasera()) { ok -> val p = tomar() ?: return@rememberLauncherForActivityResult
        val f = File(p[2]); if (ok && f.length() > 0) subir(p[0], p[1], f, null) else f.delete() }
    val galeria = rememberLauncherForActivityResult(ActivityResultContracts.PickVisualMedia()) { uri -> val p = tomar() ?: return@rememberLauncherForActivityResult
        if (uri != null) subir(p[0], p[1], File(p[2]), uri) }
    fun abrirCamara() { val p = pend.split("|"); if (p.size != 3) return
        try { camara.launch(FileProvider.getUriForFile(ctx, ctx.packageName + ".fotos", File(p[2]))) } catch (x: Exception) { pend = ""; aviso(R.string.foto_no_abre) } }
    val permiso = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { if (it) abrirCamara() else pend = "" }
    fun nuevo(k: String, carpeta: String, pre: String) { pend = k + "|" + carpeta + "|" + File(File(ctx.cacheDir, "camara").apply { mkdirs() }, pre + System.currentTimeMillis() + ".jpg").path }
    return SelectorFotos(subiendo,
        camara = { k, carpeta -> nuevo(k, carpeta, "m")
            if (ContextCompat.checkSelfPermission(ctx, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED) abrirCamara()
            else try { permiso.launch(Manifest.permission.CAMERA) } catch (x: Exception) { pend = ""; aviso(R.string.foto_no_abre) } },
        galeria = { k, carpeta -> nuevo(k, carpeta, "g")
            try { galeria.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly)) } catch (x: Exception) { pend = ""; aviso(R.string.foto_no_abre) } })
}

/** Fotos de la ficha: miniaturas de 2 en 2 a todo el ancho (sin hueco a la derecha), con cámara y galería debajo. */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
internal fun FilaFotos(L: List<Pair<String, Int>>, ed: MutableMap<String, Any>, carpeta: String, sel: SelectorFotos) {
    val ctx = LocalContext.current
    Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
        L.chunked(2).forEach { par ->
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                par.forEach { (k, r) ->
                    Column(Modifier.weight(1f)) {
                        Text(stringResource(r), style = MaterialTheme.typography.labelMedium, maxLines = 2, minLines = if (L.size > 1) 2 else 1)
                        Spacer(Modifier.height(4.dp))
                        Box(Modifier.fillMaxWidth().aspectRatio(1.45f).clip(MaterialTheme.shapes.large).background(MaterialTheme.colorScheme.surfaceContainerHighest)
                            .clickable { sel.camara(k, carpeta) }, contentAlignment = Alignment.Center) {
                            val id = ed[k]?.toString().orEmpty()
                            var bm by remember(id) { mutableStateOf<android.graphics.Bitmap?>(null) }
                            LaunchedEffect(id) { if (id.isNotEmpty()) bm = try { val f = Campo.archivo(id, ctx.cacheDir); withContext(Dispatchers.Default) { BitmapFactory.decodeFile(f.path, BitmapFactory.Options().apply { inSampleSize = 4 }) } } catch (x: Throwable) { null } }
                            when {
                                sel.subiendo == k -> LoadingIndicator()
                                bm != null -> Image(bm!!.asImageBitmap(), null, Modifier.fillMaxSize(), contentScale = ContentScale.Crop)
                                else -> Icon(Icons.Rounded.AddAPhoto, null, tint = MaterialTheme.colorScheme.onSurfaceVariant)
                            }
                        }
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceEvenly) {
                            IconButton({ sel.camara(k, carpeta) }, shapes = androidx.compose.material3.IconButtonDefaults.shapes()) { Icon(Icons.Rounded.AddAPhoto, stringResource(R.string.tomar_foto)) }
                            IconButton({ sel.galeria(k, carpeta) }, shapes = androidx.compose.material3.IconButtonDefaults.shapes()) { Icon(Icons.Rounded.PhotoLibrary, stringResource(R.string.agregar_foto)) }
                            if (ed[k]?.toString().orEmpty().isNotEmpty()) IconButton({ ed[k] = "" }, shapes = androidx.compose.material3.IconButtonDefaults.shapes()) { Icon(Icons.Rounded.Close, stringResource(R.string.quitar)) }
                        }
                    }
                }
                if (par.size == 1) Spacer(Modifier.weight(1f))
            }
        }
    }
}

/**
 * 1.4.3: cabecera de perfil: banda de color, foto grande con forma expresiva (botón de cámara encima para cambiarla: tomar o galería),
 * nombre, documento y chips del rol y del estado de la solicitud.
 */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
private fun CabeceraPerfil(f: JSONObject, esC: Boolean, ed: MutableMap<String, Any>, sel: SelectorFotos, sol: JSONObject?) {
    val ctx = LocalContext.current; var menu by remember { mutableStateOf(false) }
    val id = ed["foto"]?.toString().orEmpty(); var bm by remember(id) { mutableStateOf<android.graphics.Bitmap?>(null) }
    LaunchedEffect(id) { if (id.isNotEmpty()) bm = try { val fi = Campo.archivo(id, ctx.cacheDir); withContext(Dispatchers.Default) { BitmapFactory.decodeFile(fi.path, BitmapFactory.Options().apply { inSampleSize = 2 }) } } catch (x: Throwable) { null } }
    val carpeta = if (esC) "custodios" else "choferes"; val forma = androidx.compose.material3.MaterialShapes.Cookie9Sided.toShape()
    Card(shape = MaterialTheme.shapes.extraLarge, modifier = Modifier.fillMaxWidth(), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceContainerLow)) {
        Box(Modifier.fillMaxWidth()) {
            Box(Modifier.fillMaxWidth().height(96.dp).background(androidx.compose.ui.graphics.Brush.horizontalGradient(listOf(MaterialTheme.colorScheme.primaryContainer, MaterialTheme.colorScheme.tertiaryContainer))))
            Column(Modifier.fillMaxWidth().padding(top = 36.dp, bottom = 18.dp), horizontalAlignment = Alignment.CenterHorizontally) {
                Box {
                    Box(Modifier.size(124.dp).background(MaterialTheme.colorScheme.surface, forma).padding(5.dp).clip(forma).background(MaterialTheme.colorScheme.secondaryContainer).clickable { menu = true }, contentAlignment = Alignment.Center) {
                        when {
                            sel.subiendo == "foto" -> LoadingIndicator()
                            bm != null -> Image(bm!!.asImageBitmap(), null, Modifier.fillMaxSize(), contentScale = ContentScale.Crop)
                            else -> Text(f.optString("nombre").split(" ").filter { it.isNotBlank() }.take(2).joinToString("") { it.take(1).uppercase() }, style = MaterialTheme.typography.displaySmall, color = MaterialTheme.colorScheme.onSecondaryContainer)
                        }
                    }
                    androidx.compose.material3.SmallFloatingActionButton({ menu = true }, Modifier.align(Alignment.BottomEnd), containerColor = MaterialTheme.colorScheme.primary, contentColor = MaterialTheme.colorScheme.onPrimary) { Icon(Icons.Rounded.PhotoCamera, stringResource(R.string.cambiar_foto)) }
                    androidx.compose.material3.DropdownMenu(menu, { menu = false }) {
                        androidx.compose.material3.DropdownMenuItem(text = { Text(stringResource(R.string.tomar_foto)) }, leadingIcon = { Icon(Icons.Rounded.AddAPhoto, null) }, onClick = { menu = false; sel.camara("foto", carpeta) })
                        androidx.compose.material3.DropdownMenuItem(text = { Text(stringResource(R.string.agregar_foto)) }, leadingIcon = { Icon(Icons.Rounded.PhotoLibrary, null) }, onClick = { menu = false; sel.galeria("foto", carpeta) })
                    }
                }
                Spacer(Modifier.height(12.dp))
                Text(f.optString("nombre"), style = MaterialTheme.typography.headlineSmallEmphasized, textAlign = androidx.compose.ui.text.style.TextAlign.Center, modifier = Modifier.padding(horizontal = 16.dp))
                Text(stringResource(R.string.perfil_doc, f.optString("cedula")), style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                Spacer(Modifier.height(10.dp))
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    androidx.compose.material3.AssistChip({}, label = { Text(stringResource(if (esC) R.string.rol_custodio else R.string.rol_chofer)) }, leadingIcon = { Icon(if (esC) Icons.Rounded.Shield else Icons.Rounded.LocalShipping, null, Modifier.size(18.dp)) })
                    sol?.let { s ->
                        val (c, r) = when (s.optString("estado")) { "pendiente" -> com.custodiapp.campo.ui.Tono.ambar to R.string.chip_pendiente; "rechazado" -> com.custodiapp.campo.ui.Tono.rojo to R.string.chip_rechazado; else -> com.custodiapp.campo.ui.Tono.verde to R.string.chip_aprobado }
                        androidx.compose.material3.AssistChip({}, label = { Text(stringResource(r)) }, leadingIcon = { Box(Modifier.size(10.dp).background(c, androidx.compose.foundation.shape.CircleShape)) })
                    }
                }
                sol?.takeIf { it.optString("estado") == "rechazado" && it.optString("motivo").isNotBlank() }?.let { Text(stringResource(R.string.mis_datos_rechazado, it.optString("motivo")), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.error, modifier = Modifier.padding(16.dp, 8.dp, 16.dp, 0.dp), textAlign = androidx.compose.ui.text.style.TextAlign.Center) }
            }
        }
    }
}

