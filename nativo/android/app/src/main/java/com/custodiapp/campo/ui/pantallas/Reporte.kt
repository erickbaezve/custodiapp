package com.custodiapp.campo.ui.pantallas

import android.Manifest
import android.annotation.SuppressLint
import android.content.pm.PackageManager
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.Canvas
import android.graphics.Paint
import android.location.Geocoder
import android.net.Uri
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.border
import androidx.compose.foundation.gestures.detectDragGestures
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.material3.ListItemDefaults
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.ArrowBack
import androidx.compose.material.icons.rounded.AddAPhoto
import androidx.compose.material.icons.rounded.Close
import androidx.compose.material.icons.rounded.MyLocation
import androidx.compose.material.icons.rounded.QrCodeScanner
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ExperimentalMaterial3ExpressiveApi
import androidx.compose.material3.FilledTonalButton
import androidx.compose.material3.FilterChip
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.ListItem
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.MediumFlexibleTopAppBar
import androidx.compose.material3.ModalBottomSheet
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.RadioButton
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.layout.onSizeChanged
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.IntSize
import androidx.compose.ui.unit.dp
import androidx.core.content.ContextCompat
import androidx.core.content.FileProvider
import com.custodiapp.campo.R
import com.custodiapp.campo.data.Borrador
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.Estado
import com.custodiapp.campo.data.Fotos
import com.custodiapp.campo.data.NOVEDADES
import com.custodiapp.campo.data.NOV_LLEGA
import com.custodiapp.campo.data.NOV_SALE
import com.custodiapp.campo.data.Servicio
import com.custodiapp.campo.data.estadoDe
import com.custodiapp.campo.data.paradaOpciones
import com.custodiapp.campo.data.paradaProx
import com.custodiapp.campo.data.validar
import com.custodiapp.campo.ui.idioma
import com.custodiapp.campo.ui.nombreEstado
import com.custodiapp.campo.ui.nombreNovedad
import com.google.android.gms.location.LocationServices
import com.google.android.gms.location.Priority
import com.google.mlkit.vision.codescanner.GmsBarcodeScanning
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.tasks.await
import kotlinx.coroutines.withContext
import org.json.JSONObject
import java.io.File

@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class, ExperimentalLayoutApi::class)
@Composable
fun PantallaReporte(e: Estado, sid: String, modo: Modo, volver: () -> Unit) {
    val d = e.docs.optJSONObject("servicios/$sid") ?: run { volver(); return }
    val s = Servicio(sid, d); val ctx = LocalContext.current; val alc = rememberCoroutineScope()
    val b = remember { Borrador(estado = s.estado) }
    var ubic by remember { mutableStateOf("") }; var coords by remember { mutableStateOf("") }; var buscando by remember { mutableStateOf(false) }
    var nov by remember { mutableStateOf(if (modo == Modo.ENTREGA) "Llegada a destino" else "") }; var det by remember { mutableStateOf("") }
    var estado by remember { mutableStateOf(if (modo == Modo.ENTREGA) "entregado" else s.estado) }
    val fotos = remember { mutableStateListOf<String>() }
    var verNov by remember { mutableStateOf(false) }; var err by remember { mutableStateOf<String?>(null) }; var ocupado by remember { mutableStateOf(false) }
    // paradas
    val opPar = remember(sid) { paradaOpciones(s) }
    var parada by remember { mutableStateOf(if (modo == Modo.PARADA) paradaProx(s)?.let { (i, a) -> opPar.firstOrNull { it.i == i && it.accion == a } } ?: opPar.lastOrNull() else null) }
    LaunchedEffect(parada) { parada?.let { p -> nov = if (p.accion == "salio") NOV_SALE else NOV_LLEGA; estado = estadoDe(nov); if (p.i >= 0 && (ubic.isEmpty() || ubic in opPar.map { it.nombre })) ubic = p.nombre } }
    // entrega
    var recNom by remember { mutableStateOf("") }; var recTipo by remember { mutableStateOf("V") }; var recDoc by remember { mutableStateOf("") }
    var entTipo by remember { mutableStateOf("completa") }; var entDet by remember { mutableStateOf("") }; var precN by remember { mutableStateOf("") }
    val trazos = remember { mutableStateListOf<List<Offset>>() }; var lienzo by remember { mutableStateOf(IntSize.Zero) }

    // ubicación actual (GPS del teléfono) + dirección del Geocoder de Android
    val permUbic = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { }
    @SuppressLint("MissingPermission")
    fun ubicar() {
        if (ContextCompat.checkSelfPermission(ctx, Manifest.permission.ACCESS_FINE_LOCATION) != PackageManager.PERMISSION_GRANTED) {
            permUbic.launch(arrayOf(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION)); return
        }
        buscando = true
        alc.launch {
            try {
                val l = LocationServices.getFusedLocationProviderClient(ctx).getCurrentLocation(Priority.PRIORITY_HIGH_ACCURACY, null).await()
                if (l != null) {
                    coords = "%.6f,%.6f".format(java.util.Locale.US, l.latitude, l.longitude); Campo.almacen.ultimaPos = coords
                    if (l.hasSpeed()) b.vel = (l.speed * 3.6f).toInt()
                    @Suppress("DEPRECATION")
                    val dir = withContext(Dispatchers.IO) { try { Geocoder(ctx).getFromLocation(l.latitude, l.longitude, 1)?.firstOrNull() } catch (x: Exception) { null } }
                    if (ubic.isBlank() || modo != Modo.PARADA) ubic = dir?.let { listOfNotNull(it.thoroughfare, it.subLocality, it.locality ?: it.subAdminArea).distinct().joinToString(", ") }?.ifBlank { null } ?: coords
                }
            } catch (x: Exception) { }
            buscando = false
        }
    }
    LaunchedEffect(Unit) { if (modo != Modo.PARADA || parada?.i == -1) ubicar() }

    // cámara: foto completa a un archivo, comprimida según «Calidad de las fotos nuevas»
    var archivoCam by remember { mutableStateOf<File?>(null) }
    val camara = rememberLauncherForActivityResult(ActivityResultContracts.TakePicture()) { ok ->
        val f = archivoCam ?: return@rememberLauncherForActivityResult
        if (ok && f.length() > 0) alc.launch {
            val (mx, q) = Fotos.calidad(Campo.marca())
            val bytes = withContext(Dispatchers.Default) { Fotos.comprimir(f, mx, q) }; f.delete()
            val ll = coords.split(',').mapNotNull { it.trim().toDoubleOrNull() }
            val sello = JSONObject().put("t", System.currentTimeMillis()).put("canal", "app Android").put("sid", sid).apply { if (ll.size == 2) { put("lat", ll[0]); put("lon", ll[1]) } }
            fotos += Campo.encolarFoto(bytes, "reportes", "image/jpeg", sello)
        }
    }
    val permCam = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { if (it) archivoCam?.let { f -> camara.launch(FileProvider.getUriForFile(ctx, ctx.packageName + ".fotos", f)) } }
    fun tomarFoto() {
        val f = File(File(ctx.cacheDir, "camara").apply { mkdirs() }, "f${System.currentTimeMillis()}.jpg"); archivoCam = f
        if (ContextCompat.checkSelfPermission(ctx, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED) camara.launch(FileProvider.getUriForFile(ctx, ctx.packageName + ".fotos", f))
        else permCam.launch(Manifest.permission.CAMERA)
    }
    fun escanear() { GmsBarcodeScanning.getClient(ctx).startScan().addOnSuccessListener { c -> c.rawValue?.let { v -> precN = listOf(precN, v.trim().uppercase()).filter { it.isNotBlank() }.joinToString(", ") } } }

    val msgs = mapOf("err_ubicacion" to stringResource(R.string.err_ubicacion), "err_novedad" to stringResource(R.string.err_novedad), "err_otra" to stringResource(R.string.err_otra),
        "err_recibe" to stringResource(R.string.err_recibe), "err_firma" to stringResource(R.string.err_firma))
    val titulo = stringResource(when (modo) { Modo.ENTREGA -> R.string.registrar_entrega; Modo.PARADA -> if (parada?.accion == "salio") R.string.reanudar_marcha else R.string.registrar_parada; else -> R.string.nuevo_reporte })

    Scaffold(topBar = {
        MediumFlexibleTopAppBar(title = { Text(titulo, style = MaterialTheme.typography.headlineSmallEmphasized) }, subtitle = { Text("${s.origen} → ${s.destino} · ${s.placa}") },
            navigationIcon = { IconButton(volver) { Icon(Icons.AutoMirrored.Rounded.ArrowBack, stringResource(R.string.atras)) } })
    }) { pad ->
        Column(Modifier.fillMaxSize().padding(pad).imePadding().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 4.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            if (modo == Modo.PARADA) {
                Text(stringResource(R.string.parada_cual), style = MaterialTheme.typography.titleMedium)
                opPar.forEachIndexed { i, o ->
                    val txt = when { o.deshabilitada -> "✓ " + stringResource(R.string.parada_n, o.i + 1, o.nombre); o.i < 0 -> stringResource(R.string.parada_otra)
                        o.accion == "salio" -> stringResource(R.string.parada_salida, stringResource(R.string.parada_n, o.i + 1, o.nombre)); else -> stringResource(R.string.parada_llegada, stringResource(R.string.parada_n, o.i + 1, o.nombre)) }
                    // lista segmentada (Expressive): cada opción es un elemento con esquinas que se juntan; la elegida se marca
                    ListItem(onClick = { if (!o.deshabilitada) parada = o }, enabled = !o.deshabilitada, shapes = ListItemDefaults.segmentedShapes(i, opPar.size), contentPadding = androidx.compose.foundation.layout.PaddingValues(horizontal = 12.dp, vertical = 6.dp), colors = com.custodiapp.campo.ui.coloresSegmento(),
                        leadingContent = { RadioButton(parada == o, null, enabled = !o.deshabilitada) },
                        trailingContent = { com.custodiapp.campo.ui.FormaEstado(if (o.accion == "salio") "ruta" else if (o.deshabilitada) "entregado" else "detenido", 36) },
                    ) { Text(txt, style = MaterialTheme.typography.titleMedium) }
                }
            }
            OutlinedTextField(ubic, { ubic = it }, label = { Text(stringResource(R.string.ubicacion)) }, modifier = Modifier.fillMaxWidth(),
                trailingIcon = { IconButton(::ubicar) { Icon(Icons.Rounded.MyLocation, stringResource(R.string.usar_mi_ubicacion)) } },
                supportingText = { if (buscando) Text(stringResource(R.string.buscando_ubicacion)) else if (coords.isNotEmpty()) Text("📍 $coords") })
            if (modo == Modo.REPORTE) {
                OutlinedButton({ verNov = true }, Modifier.fillMaxWidth().height(56.dp), shape = MaterialTheme.shapes.medium) {
                    Text(if (nov.isEmpty()) stringResource(R.string.novedad) else nombreNovedad(nov), style = MaterialTheme.typography.titleMedium)
                }
                Text(stringResource(R.string.estado), style = MaterialTheme.typography.titleSmall)
                com.custodiapp.campo.ui.BotonesConectados(listOf("cargue", "ruta", "detenido", "novedad").map { it to nombreEstado(it) }, estado) { estado = it }
            }
            if (modo == Modo.ENTREGA) {
                OutlinedTextField(recNom, { recNom = it }, label = { Text(stringResource(R.string.recibe_nombre)) }, modifier = Modifier.fillMaxWidth(), singleLine = true)
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedTextField(recTipo, { recTipo = it.uppercase().take(3) }, label = { Text(stringResource(R.string.ingreso_tipo)) }, modifier = Modifier.weight(0.3f), singleLine = true)
                    OutlinedTextField(recDoc, { recDoc = it }, label = { Text(stringResource(R.string.recibe_doc)) }, modifier = Modifier.weight(0.7f), singleLine = true)
                }
                Text(stringResource(R.string.entrega_tipo), style = MaterialTheme.typography.titleSmall)
                com.custodiapp.campo.ui.BotonesConectados(listOf("completa" to stringResource(R.string.entrega_completa), "parcial" to stringResource(R.string.entrega_parcial), "danos" to stringResource(R.string.entrega_danos)), entTipo) { entTipo = it }
                if (entTipo != "completa") OutlinedTextField(entDet, { entDet = it }, label = { Text(stringResource(R.string.entrega_det)) }, modifier = Modifier.fillMaxWidth(), minLines = 2)
                Text(stringResource(R.string.firma), style = MaterialTheme.typography.titleSmall)
                Box(Modifier.fillMaxWidth().height(170.dp).clip(MaterialTheme.shapes.large).background(Color.White).border(1.dp, MaterialTheme.colorScheme.outline, MaterialTheme.shapes.large)
                    .onSizeChanged { lienzo = it }
                    .pointerInput(Unit) { detectDragGestures(onDragStart = { trazos += listOf(it) }, onDrag = { c, _ -> trazos[trazos.lastIndex] = trazos.last() + c.position }) }) {
                    androidx.compose.foundation.Canvas(Modifier.fillMaxSize()) {
                        trazos.forEach { t -> if (t.size > 1) drawPath(Path().apply { moveTo(t[0].x, t[0].y); t.drop(1).forEach { lineTo(it.x, it.y) } }, Color(0xFF16202B), style = Stroke(width = 5f)) }
                    }
                }
                TextButton({ trazos.clear() }) { Text(stringResource(R.string.firma_borrar)) }
            }
            OutlinedTextField(det, { det = it }, label = { Text(stringResource(R.string.detalle)) }, modifier = Modifier.fillMaxWidth(), minLines = 2)
            OutlinedTextField(precN, { precN = it }, label = { Text(stringResource(R.string.precintos_nuevos)) }, modifier = Modifier.fillMaxWidth(),
                trailingIcon = { IconButton(::escanear) { Icon(Icons.Rounded.QrCodeScanner, stringResource(R.string.escanear)) } })
            // fotos: la miniatura se ve en el acto, antes de enviar
            Text(stringResource(R.string.fotos), style = MaterialTheme.typography.titleSmall)
            LazyRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                items(fotos.toList()) { id ->
                    Box {
                        val bm = remember(id) { Campo.fotoLocal(id)?.let { BitmapFactory.decodeFile(it.path, BitmapFactory.Options().apply { inSampleSize = 4 }) } }
                        bm?.let { Image(it.asImageBitmap(), null, Modifier.size(80.dp).clip(MaterialTheme.shapes.medium), contentScale = ContentScale.Crop) }
                        IconButton({ fotos.remove(id) }, Modifier.align(Alignment.TopEnd).size(32.dp).background(MaterialTheme.colorScheme.surface.copy(alpha = .8f), MaterialTheme.shapes.small)) { Icon(Icons.Rounded.Close, stringResource(R.string.quitar)) }
                    }
                }
                item { FilledTonalButton(::tomarFoto, Modifier.size(80.dp), shape = MaterialTheme.shapes.medium) { Icon(Icons.Rounded.AddAPhoto, stringResource(R.string.tomar_foto)) } }
            }
            err?.let { Text(it, color = MaterialTheme.colorScheme.error) }
            BotonGrande(stringResource(R.string.enviar_reporte), ocupado) {
                ocupado = true
                alc.launch {
                    if (modo == Modo.ENTREGA && trazos.isNotEmpty() && lienzo.width > 0) {
                        val bm = Bitmap.createBitmap(lienzo.width, lienzo.height, Bitmap.Config.ARGB_8888); val cv = Canvas(bm); cv.drawColor(android.graphics.Color.WHITE)
                        val p = Paint().apply { color = 0xFF16202B.toInt(); strokeWidth = 5f; style = Paint.Style.STROKE; isAntiAlias = true }
                        trazos.forEach { t -> for (i in 1 until t.size) cv.drawLine(t[i - 1].x, t[i - 1].y, t[i].x, t[i].y, p) }
                        b.firma = Campo.encolarFoto(Fotos.png(bm), "firmas", "image/png", JSONObject().put("t", System.currentTimeMillis()).put("canal", "app Android").put("sid", sid))
                    }
                    b.ubicacion = ubic; b.coords = coords; b.novedadTipo = nov; b.novedad = det; b.estado = estado; b.fotos = fotos.toMutableList(); b.parada = parada; b.precintosNuevos = precN
                    b.recibeNombre = recNom; b.recibeDocTipo = recTipo; b.recibeDoc = recDoc; b.entregaTipo = entTipo; b.entregaDet = entDet
                    val v = validar(b, modo == Modo.ENTREGA)
                    if (v != null) { err = msgs[v]; ocupado = false; return@launch }
                    Campo.enviarReporte(s, b, modo == Modo.ENTREGA); ocupado = false; volver()
                }
            }
            Spacer(Modifier.height(12.dp))
        }
    }
    // novedades por grupo, en una hoja inferior
    if (verNov) ModalBottomSheet(onDismissRequest = { verNov = false }) {
        LazyColumn(Modifier.fillMaxWidth().padding(bottom = 24.dp)) {
            NOVEDADES.forEach { g ->
                item { Text(when (idioma()) { "en" -> g.en; "pt" -> g.pt; else -> g.es }, Modifier.padding(start = 24.dp, top = 16.dp, bottom = 4.dp), style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.primary) }
                itemsIndexed(g.items) { i, n -> ListItem(onClick = { nov = n.es; estado = n.estado; verNov = false }, modifier = Modifier.padding(horizontal = 16.dp, vertical = 1.dp),
                    shapes = ListItemDefaults.segmentedShapes(i, g.items.size), colors = com.custodiapp.campo.ui.coloresSegmento(),
                    leadingContent = { com.custodiapp.campo.ui.FormaEstado(n.estado, 36) }, supportingContent = { Text(nombreEstado(n.estado)) }) { Text(nombreNovedad(n.es), style = MaterialTheme.typography.titleMedium) } }
            }
        }
    }
}

