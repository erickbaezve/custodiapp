package com.custodiapp.campo.ui.pantallas

import androidx.compose.material.icons.automirrored.rounded.Send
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
import androidx.compose.material3.Card
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.CardDefaults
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
import androidx.compose.material.icons.rounded.Check
import androidx.compose.material.icons.rounded.ArrowDropDown
import com.custodiapp.campo.data.Borrador
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.convoy
import com.custodiapp.campo.data.Estado
import com.custodiapp.campo.data.Fotos
import com.custodiapp.campo.data.NOVEDADES
import com.custodiapp.campo.data.inicioRuta
import com.custodiapp.campo.data.NOV_LLEGA
import com.custodiapp.campo.data.NOV_SALE
import com.custodiapp.campo.data.Servicio
import com.custodiapp.campo.data.estadoDe
import com.custodiapp.campo.data.paradaOpciones
import com.custodiapp.campo.data.paradaProx
import com.custodiapp.campo.data.validar
import com.custodiapp.campo.data.rutaCorta
import com.custodiapp.campo.data.rutaLarga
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
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.material.icons.rounded.ExpandMore

@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class, ExperimentalLayoutApi::class)
@Composable
fun PantallaReporte(e: Estado, sid: String, modo: Modo, volver: () -> Unit) {
    val d = e.docs.optJSONObject("servicios/$sid") ?: run { volver(); return }
    val s = Servicio(sid, d); val ctx = LocalContext.current; val alc = rememberCoroutineScope()
    val b = remember { Borrador(estado = s.estado) }
    var ubic by remember { mutableStateOf("") }; var coords by remember { mutableStateOf("") }; var buscando by remember { mutableStateOf(false) }
    var nov by remember { mutableStateOf(when (modo) { Modo.ENTREGA -> "Llegada a destino"; Modo.ESPERA -> com.custodiapp.campo.data.NOV_ESPERA; Modo.INICIO -> "Inicio de ruta"; Modo.REPORTE -> if (s.enRuta && com.custodiapp.campo.data.paradaActiva(s) == null) "Sin novedad" else ""; else -> "" }) }; var det by remember { mutableStateOf("") }
    var estado by remember { mutableStateOf(when (modo) { Modo.ENTREGA -> "entregado"; Modo.ESPERA -> "cargue"; Modo.INICIO -> "ruta"; else -> s.estado }) }
    val fotos = remember { mutableStateListOf<String>() }
    val chk = remember { mutableStateListOf<Int>() } // 1.4.0: revisión antes de salir (solo «Iniciar ruta»)
    var verNov by remember { mutableStateOf(false) }; var err by remember { mutableStateOf<String?>(null) }; var ocupado by remember { mutableStateOf(false) }
    // paradas
    val opPar = remember(sid) { paradaOpciones(s) }
    var parada by remember { mutableStateOf(if (modo == Modo.PARADA) paradaProx(s)?.let { (i, a) -> opPar.firstOrNull { it.i == i && it.accion == a } } ?: opPar.lastOrNull() else null) }
    LaunchedEffect(parada) { parada?.let { p -> nov = if (p.accion == "salio") NOV_SALE else NOV_LLEGA; estado = estadoDe(nov); if (p.i >= 0 && (ubic.isEmpty() || ubic in opPar.map { it.nombre })) ubic = p.nombre } }
    // entrega
    var recNom by remember { mutableStateOf("") }; var recTipo by remember { mutableStateOf(if (Campo.marca().optString("cc") == "57") "CC" else "V") }; var recDoc by remember { mutableStateOf("") }
    var entTipo by remember { mutableStateOf("completa") }; var entDet by remember { mutableStateOf("") }; var precN by remember { mutableStateOf("") }
    val trazos = remember { mutableStateListOf<List<Offset>>() }
    var verif by remember { mutableStateOf("") }
    val precOk = stringResource(R.string.precinto_ok, "%s"); val precMal = stringResource(R.string.precinto_mal, "%s")
    val convoy = remember(sid, e.version) { com.custodiapp.campo.data.convoyDe(e.docs, e.docs.optJSONObject("perfiles/" + Campo.almacen.uid) ?: JSONObject(), s) }
    var aTodo by remember { mutableStateOf(false) } // 1.4.0: apagado por defecto (encendido, cada reporte salía repetido por camión)

    // ubicación actual (GPS del teléfono) + dirección del Geocoder de Android
    var permVez by remember { mutableStateOf(0) }
    val permUbic = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { r -> if (r.values.any { it }) permVez++ }
    @SuppressLint("MissingPermission")
    fun ubicar() {
        if (ContextCompat.checkSelfPermission(ctx, Manifest.permission.ACCESS_FINE_LOCATION) != PackageManager.PERMISSION_GRANTED) {
            permUbic.launch(arrayOf(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION)); return
        }
        buscando = true
        alc.launch {
            // 1.5.38 (pedido del dueño: «en la vía es complicado enviar un reporte y estar pendiente de la vía»):
            // 1) la última posición conocida aparece al instante (la del GPS del servicio o la del teléfono, si tiene menos de 3 min);
            // 2) se afina con una posición nueva (máximo 8 s); 3) el nombre del lugar: punto del catálogo o parada cercana, dirección del
            // teléfono o de OpenStreetMap; nunca solo las coordenadas si hay cómo nombrarlo (si no, el servidor lo nombra al recibirlo).
            val cli = LocationServices.getFusedLocationProviderClient(ctx)
            suspend fun nombrar(lat: Double, lon: Double) {
                val n = com.custodiapp.campo.data.lugarCercano(e.docs, s, lat, lon)
                    ?: withContext(Dispatchers.IO) { try { @Suppress("DEPRECATION") Geocoder(ctx).getFromLocation(lat, lon, 1)?.firstOrNull()?.let { listOfNotNull(it.thoroughfare, it.subLocality, it.locality ?: it.subAdminArea).distinct().joinToString(", ") }?.ifBlank { null } } catch (x: Exception) { null } }
                    ?: com.custodiapp.campo.data.Geocodificar.nombre(lat, lon).ifBlank { null }
                if (ubic.isBlank() || modo != Modo.PARADA || com.custodiapp.campo.data.pareceCoords(ubic)) ubic = n ?: ubic.ifBlank { coords }
            }
            try {
                val ult = try { cli.lastLocation.await() } catch (x: Exception) { null }
                val previa = ult?.takeIf { System.currentTimeMillis() - it.time < 180_000 }?.let { it.latitude to it.longitude } ?: com.custodiapp.campo.data.parCoords(Campo.almacen.ultimaPos)
                if (previa != null && coords.isBlank()) { coords = "%.6f,%.6f".format(java.util.Locale.US, previa.first, previa.second); if (ubic.isBlank()) ubic = com.custodiapp.campo.data.lugarCercano(e.docs, s, previa.first, previa.second) ?: "" }
                val l = kotlinx.coroutines.withTimeoutOrNull(8000) { cli.getCurrentLocation(Priority.PRIORITY_HIGH_ACCURACY, null).await() }
                if (l != null) {
                    coords = "%.6f,%.6f".format(java.util.Locale.US, l.latitude, l.longitude); Campo.almacen.ultimaPos = coords
                    if (l.hasSpeed()) b.vel = (l.speed * 3.6f).toInt()
                    buscando = false; nombrar(l.latitude, l.longitude)
                } else previa?.let { buscando = false; nombrar(it.first, it.second) }
            } catch (x: Exception) { }
            buscando = false
        }
    }
    // 1.4.0 (pedido del dueño): la ubicación (coordenadas) se toma sola en TODOS los reportes, también en las paradas; el botón solo la actualiza.
    // En una parada el nombre del lugar sigue siendo el de la parada; las coordenadas son las del GPS.
    LaunchedEffect(permVez) { ubicar() }

    // cámara: foto completa a un archivo, comprimida según «Calidad de las fotos nuevas»
    var archivoCam by remember { mutableStateOf<File?>(null) }
    val camara = rememberLauncherForActivityResult(com.custodiapp.campo.data.CamaraTrasera()) { ok ->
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

    val msgChk = stringResource(R.string.chk_falta); val msgChkOk = stringResource(R.string.chk_detalle)
    val msgs = mapOf("err_ubicacion" to stringResource(R.string.err_ubicacion), "err_novedad" to stringResource(R.string.err_novedad), "err_otra" to stringResource(R.string.err_otra),
        "err_recibe" to stringResource(R.string.err_recibe), "err_firma" to stringResource(R.string.err_firma), "err_ent_det" to stringResource(R.string.err_ent_det))
    val titulo = stringResource(when (modo) { Modo.ENTREGA -> R.string.registrar_entrega; Modo.PARADA -> if (parada?.accion == "salio") R.string.reanudar_marcha else R.string.registrar_parada; Modo.ESPERA -> R.string.ya_en_salida; Modo.INICIO -> R.string.reporte_inicio; else -> R.string.nuevo_reporte })

    Scaffold(topBar = {
        MediumFlexibleTopAppBar(title = { Text(titulo, style = MaterialTheme.typography.headlineSmallEmphasized) }, subtitle = { Text(s.rutaCorta(e.docs) + " · " + s.rutaLarga() + " · " + s.placa, maxLines = 2) },
            navigationIcon = { com.custodiapp.campo.ui.BotonAtras(volver) })
    }) { pad ->
        Column(Modifier.fillMaxSize().padding(pad).imePadding().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 4.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            if (modo == Modo.PARADA) {
                // 1.3.1: la parada que toca ya viene elegida (llegada o salida); las demás, en una hoja con «Cambiar»
                val txtDe: @Composable (com.custodiapp.campo.data.OpcionParada) -> String = { o -> when { o.deshabilitada -> "✓ " + stringResource(R.string.parada_n, o.i + 1, o.nombre); o.i < 0 -> stringResource(R.string.parada_otra)
                    o.accion == "salio" -> stringResource(R.string.parada_salida, stringResource(R.string.parada_n, o.i + 1, o.nombre)); else -> stringResource(R.string.parada_llegada, stringResource(R.string.parada_n, o.i + 1, o.nombre)) } }
                var cambiar by remember { mutableStateOf(false) }
                Card(colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.secondaryContainer), shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth()) {
                    Row(Modifier.padding(horizontal = 14.dp, vertical = 10.dp), verticalAlignment = Alignment.CenterVertically) {
                        com.custodiapp.campo.ui.FormaEstado(if (parada?.accion == "salio") "ruta" else "detenido", 40); Spacer(Modifier.width(12.dp))
                        Column(Modifier.weight(1f)) { Text(stringResource(R.string.parada_cual), style = MaterialTheme.typography.labelMedium); Text(parada?.let { txtDe(it) } ?: "—", style = MaterialTheme.typography.titleMediumEmphasized) }
                        if (opPar.size > 1) androidx.compose.material3.TextButton({ cambiar = true }, shapes = ButtonDefaults.shapes()) { Text(stringResource(R.string.cambiar)) }
                    }
                }
                if (cambiar) ModalBottomSheet(onDismissRequest = { cambiar = false }) {
                    LazyColumn(Modifier.fillMaxWidth(), contentPadding = androidx.compose.foundation.layout.PaddingValues(16.dp, 0.dp, 16.dp, 28.dp)) {
                        itemsIndexed(opPar) { i, o ->
                            ListItem(onClick = { if (!o.deshabilitada) { parada = o; cambiar = false } }, enabled = !o.deshabilitada, shapes = ListItemDefaults.segmentedShapes(i, opPar.size), contentPadding = androidx.compose.foundation.layout.PaddingValues(horizontal = 12.dp, vertical = 6.dp), colors = com.custodiapp.campo.ui.coloresSegmento(),
                                leadingContent = { RadioButton(parada == o, null, enabled = !o.deshabilitada) }) { Text(txtDe(o), style = MaterialTheme.typography.titleMedium) }
                        }
                    }
                }
            }
            // 1.3.2 (pedido del dueño: «más Material Expressive»): el reporte por bloques — dónde, qué pasó, detalle y fotos
            Bloque(stringResource(R.string.ubicacion)) {
            OutlinedTextField(ubic, { ubic = it }, placeholder = { Text(stringResource(R.string.ubicacion)) }, modifier = Modifier.fillMaxWidth(), shape = MaterialTheme.shapes.large,
                trailingIcon = { IconButton(::ubicar, shapes = androidx.compose.material3.IconButtonDefaults.shapes()) { Icon(Icons.Rounded.MyLocation, stringResource(R.string.usar_mi_ubicacion)) } },
                supportingText = { if (buscando) Text(stringResource(R.string.buscando_ubicacion)) else if (coords.isNotEmpty()) Text("📍 $coords") })
            }
            if (modo == Modo.REPORTE || modo == Modo.ESPERA || modo == Modo.INICIO) {
                Bloque(stringResource(R.string.novedad)) {
                    // la novedad: tarjeta que se toca, con la forma y el color de su estado; sin elegir, invita a elegir
                    val (cN, tN) = if (nov.isEmpty()) MaterialTheme.colorScheme.surfaceContainerHighest to MaterialTheme.colorScheme.onSurface else com.custodiapp.campo.ui.colorFuerte(estadoDe(nov))
                    val (fN, eN) = com.custodiapp.campo.ui.rememberRebote()
                    Card(onClick = { verNov = true }, interactionSource = fN, shape = MaterialTheme.shapes.extraLarge, modifier = Modifier.fillMaxWidth().then(eN),
                        colors = CardDefaults.cardColors(containerColor = cN, contentColor = tN)) {
                        Row(Modifier.padding(horizontal = 14.dp, vertical = 12.dp), verticalAlignment = Alignment.CenterVertically) {
                            com.custodiapp.campo.ui.FormaEstado(if (nov.isEmpty()) "" else estadoDe(nov), 44); Spacer(Modifier.width(12.dp))
                            Column(Modifier.weight(1f)) {
                                Text(if (nov.isEmpty()) stringResource(R.string.err_novedad) else nombreNovedad(nov), style = MaterialTheme.typography.titleMediumEmphasized, maxLines = 2, overflow = androidx.compose.ui.text.style.TextOverflow.Ellipsis)
                                if (nov.isNotEmpty()) Text(nombreEstado(estadoDe(nov)), style = MaterialTheme.typography.bodySmall)
                            }
                            Icon(Icons.Rounded.ExpandMore, null)
                        }
                    }
                    Text(stringResource(R.string.estado), style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    com.custodiapp.campo.ui.BotonesConectados(listOf("cargue", "ruta", "detenido", "novedad").map { it to nombreEstado(it) }, estado, colores = true) { estado = it }
                }
            }
            if (modo == Modo.ENTREGA) {
                // 1.3.0: la entrega por partes, como un acta: quién recibe, cómo llegó la carga, precintos, firma y fotos
                Bloque(stringResource(R.string.ent_quien)) {
                    OutlinedTextField(recNom, { recNom = it }, label = { Text(stringResource(R.string.recibe_nombre)) }, modifier = Modifier.fillMaxWidth(), singleLine = true,
                        keyboardOptions = androidx.compose.foundation.text.KeyboardOptions(capitalization = androidx.compose.ui.text.input.KeyboardCapitalization.Words))
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
                        var abierto by remember { mutableStateOf(false) }
                        // 1.3.1: el tipo son abreviaturas (V, E, CC…): angosto; el documento ocupa el resto, ambos de una línea y la misma altura
                        Box(Modifier.width(100.dp)) {
                            OutlinedTextField(recTipo, {}, readOnly = true, label = { Text(stringResource(R.string.ingreso_tipo)) }, singleLine = true, modifier = Modifier.fillMaxWidth(),
                                trailingIcon = { Icon(Icons.Rounded.ArrowDropDown, stringResource(R.string.doc_tipo)) })
                            Box(Modifier.matchParentSize().clickable { abierto = true })
                            androidx.compose.material3.DropdownMenu(abierto, { abierto = false }) { com.custodiapp.campo.data.TIPOS_DOC.forEach { k -> androidx.compose.material3.DropdownMenuItem(text = { Text(k) }, onClick = { recTipo = k; abierto = false }) } }
                        }
                        OutlinedTextField(recDoc, { recDoc = it }, label = { Text(stringResource(R.string.documento), maxLines = 1) }, modifier = Modifier.weight(1f), singleLine = true,
                            keyboardOptions = androidx.compose.foundation.text.KeyboardOptions(keyboardType = androidx.compose.ui.text.input.KeyboardType.Number))
                    }
                }
                Bloque(stringResource(R.string.ent_carga)) {
                    com.custodiapp.campo.ui.BotonesConectados(listOf("completa" to stringResource(R.string.entrega_completa), "parcial" to stringResource(R.string.entrega_parcial), "danos" to stringResource(R.string.entrega_danos)), entTipo, colores = true) { entTipo = it }
                    androidx.compose.animation.AnimatedVisibility(entTipo != "completa") {
                        OutlinedTextField(entDet, { entDet = it }, label = { Text(stringResource(if (entTipo == "danos") R.string.ent_det_danos else R.string.ent_det_parcial)) }, modifier = Modifier.fillMaxWidth(), minLines = 2, isError = entDet.isBlank())
                    }
                }
                Bloque(stringResource(R.string.ent_precintos)) {
                    com.custodiapp.campo.ui.Sellos(s.precintos, stringResource(R.string.sin_precinto), stringResource(R.string.precinto))
                    Text(stringResource(R.string.ent_precintos_ayuda), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    if (verif.isNotEmpty()) Text(verif, style = MaterialTheme.typography.bodyMedium)
                    androidx.compose.material3.FilledTonalButton({ GmsBarcodeScanning.getClient(ctx).startScan().addOnSuccessListener { c -> c.rawValue?.trim()?.takeIf { it.isNotEmpty() }?.let { v ->
                        verif = (if (Campo.verificarPrecinto(s, v)) precOk else precMal).replace("%s", v) } } }, shapes = ButtonDefaults.shapes()) {
                        Icon(Icons.Rounded.QrCodeScanner, null, Modifier.size(18.dp)); Spacer(Modifier.width(8.dp)); Text(stringResource(R.string.ent_verificar))
                    }
                    OutlinedTextField(precN, { precN = it }, label = { Text(stringResource(R.string.precintos_nuevos)) }, modifier = Modifier.fillMaxWidth(),
                        trailingIcon = { IconButton(::escanear, shapes = androidx.compose.material3.IconButtonDefaults.shapes()) { Icon(Icons.Rounded.QrCodeScanner, stringResource(R.string.escanear)) } })
                }
                Bloque(stringResource(R.string.firma)) { BloqueFirma(trazos) }
            } else {
                // 1.3.0: convoy (como «Reporte para todo el convoy» de la web): el mismo reporte para cada camión del convoy
                if (convoy.isNotEmpty()) Card(colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.secondaryContainer), shape = MaterialTheme.shapes.large) {
                    Row(Modifier.padding(horizontal = 14.dp, vertical = 10.dp), verticalAlignment = Alignment.CenterVertically) {
                        Column(Modifier.weight(1f)) {
                            Text("🚚 " + stringResource(R.string.convoy_todo) + " · " + s.convoy, style = MaterialTheme.typography.titleSmallEmphasized)
                            Text(stringResource(R.string.convoy_detalle, convoy.size, convoy.joinToString(", ") { it.placa.ifBlank { it.numero } }), style = MaterialTheme.typography.bodySmall)
                        }
                        androidx.compose.material3.Switch(aTodo, { aTodo = it }, thumbContent = { if (aTodo) Icon(Icons.Rounded.Check, null, Modifier.size(androidx.compose.material3.SwitchDefaults.IconSize)) })
                    }
                }
            }
            // 1.4.0: revisión antes de salir: obligatoria para «Iniciar ruta»; queda escrita en el detalle del reporte
            if (modo == Modo.INICIO) Bloque(stringResource(R.string.chk_titulo)) {
                CHK.forEachIndexed { i, r ->
                    Row(Modifier.fillMaxWidth().clickable { if (i in chk) chk.remove(i) else chk.add(i) }, verticalAlignment = Alignment.CenterVertically) {
                        androidx.compose.material3.Checkbox(i in chk, { if (it) chk.add(i) else chk.remove(i) }); Text(stringResource(r), style = MaterialTheme.typography.bodyLarge)
                    }
                }
            }
            Bloque(stringResource(if (modo == Modo.ENTREGA) R.string.observaciones else R.string.detalle)) {
            if (modo != Modo.ENTREGA) OutlinedTextField(precN, { precN = it }, label = { Text(stringResource(R.string.precintos_nuevos)) }, modifier = Modifier.fillMaxWidth(), shape = MaterialTheme.shapes.large,
                trailingIcon = { IconButton(::escanear, shapes = androidx.compose.material3.IconButtonDefaults.shapes()) { Icon(Icons.Rounded.QrCodeScanner, stringResource(R.string.escanear)) } })
            OutlinedTextField(det, { det = it }, placeholder = { Text(stringResource(if (modo == Modo.ENTREGA) R.string.observaciones else R.string.detalle)) }, modifier = Modifier.fillMaxWidth(), minLines = 2, shape = MaterialTheme.shapes.large)
            }
            // fotos: la miniatura se ve en el acto, antes de enviar
            Bloque(stringResource(R.string.fotos)) {
            if (modo == Modo.ENTREGA) Text(stringResource(R.string.ent_fotos_ayuda), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            LazyRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                items(fotos.toList()) { id ->
                    Box {
                        val bm = remember(id) { Campo.fotoLocal(id)?.let { BitmapFactory.decodeFile(it.path, BitmapFactory.Options().apply { inSampleSize = 4 }) } }
                        bm?.let { Image(it.asImageBitmap(), null, Modifier.size(80.dp).clip(MaterialTheme.shapes.medium), contentScale = ContentScale.Crop) }
                        IconButton({ fotos.remove(id) }, Modifier.align(Alignment.TopEnd).size(32.dp).background(MaterialTheme.colorScheme.surface.copy(alpha = .8f), MaterialTheme.shapes.small)) { Icon(Icons.Rounded.Close, stringResource(R.string.quitar)) }
                    }
                }
                item { FilledTonalButton(onClick = ::tomarFoto, modifier = Modifier.size(88.dp), shapes = ButtonDefaults.shapes()) { Icon(Icons.Rounded.AddAPhoto, stringResource(R.string.tomar_foto), Modifier.size(28.dp)) } }
            }
            }
            err?.let { Text(it, color = MaterialTheme.colorScheme.error) }
            BotonGrande(stringResource(R.string.enviar_reporte), ocupado, icono = Icons.AutoMirrored.Rounded.Send, color = if (modo == Modo.ENTREGA) com.custodiapp.campo.ui.Tono.verde else com.custodiapp.campo.ui.Tono.morado) {
                ocupado = true
                alc.launch {
                    if (modo == Modo.ENTREGA && trazos.isNotEmpty())
                        b.firma = Campo.encolarFoto(firmaPng(trazos.toList(), piFirma(ctx, s, coords)), "firmas", "image/png", JSONObject().put("t", System.currentTimeMillis()).put("canal", "app Android").put("sid", sid))
                    if (modo == Modo.INICIO && chk.size < CHK.size) { err = msgChk; ocupado = false; return@launch }
                    val detFinal = if (modo == Modo.INICIO) listOf(det.trim(), "✓ " + msgChkOk + ": " + CHK.joinToString(", ") { ctx.getString(it) }).filter { it.isNotBlank() }.joinToString("\n") else det
                    b.ubicacion = ubic; b.coords = coords; b.novedadTipo = nov; b.novedad = detFinal; b.estado = estado; b.fotos = fotos.toMutableList(); b.parada = parada; b.precintosNuevos = precN
                    b.recibeNombre = recNom; b.recibeDocTipo = recTipo; b.recibeDoc = recDoc; b.entregaTipo = entTipo; b.entregaDet = entDet
                    val v = validar(b, modo == Modo.ENTREGA)
                    if (v != null) { err = msgs[v]; ocupado = false; return@launch }
                    Campo.enviarReporte(s, b, modo == Modo.ENTREGA, if (aTodo) convoy else emptyList()); ocupado = false; volver()
                }
            }
            Spacer(Modifier.height(12.dp))
        }
    }
    // 1.3.2: novedades por sección en acordeón (pedido del dueño: «que no se vea tanta información»).
    // Arriba, abiertas, las sugeridas para el momento del servicio; cada sección se abre o se cierra con un toque.
    // Ya iniciada la ruta no se ofrecen «En el punto de salida» ni «Inicio de ruta» (van primero y segundo, una sola vez).
    if (verNov) ModalBottomSheet(onDismissRequest = { verNov = false }) {
        val enRutaYa = s.enRuta
        val oculta = if (enRutaYa) setOf(com.custodiapp.campo.data.NOV_ESPERA, "Inicio de ruta") else emptySet()
        val todas = NOVEDADES.flatMap { it.items }
        val sug = (if (enRutaYa) listOf("Sin novedad", "Paso por punto de control", "Parada autorizada (programada)", "Congestión vehicular")
            else listOf(com.custodiapp.campo.data.NOV_ESPERA, "Inicio de ruta", "Carga no lista, demora en el cargue", "Servicio en espera (stand by)", "Vehículo varado antes de salir", "Servicio suspendido")).mapNotNull { n -> todas.firstOrNull { it.es == n } }
        val abiertos = remember { mutableStateListOf("_sug").apply { NOVEDADES.firstOrNull { g -> g.items.any { it.es == nov } }?.let { add(it.es) } } }
        val grupos = listOf(Triple("_sug", stringResource(R.string.nov_sugeridas), sug)) +
            NOVEDADES.map { g -> Triple(g.es, when (idioma()) { "en" -> g.en; "pt" -> g.pt; else -> g.es }, g.items.filter { it.es !in oculta }) }.filter { it.third.isNotEmpty() }
        LazyColumn(Modifier.fillMaxWidth().padding(bottom = 24.dp)) {
            grupos.forEach { (clave, nombre, items) ->
                val ab = clave in abiertos
                item(key = "g_$clave") {
                    val giro by androidx.compose.animation.core.animateFloatAsState(if (ab) 180f else 0f, label = "giro")
                    ListItem(onClick = { if (ab) abiertos.remove(clave) else abiertos.add(clave) }, modifier = Modifier.padding(horizontal = 16.dp, vertical = 2.dp).animateItem(),
                        shapes = ListItemDefaults.segmentedShapes(0, 1), colors = com.custodiapp.campo.ui.coloresSegmento(),
                        trailingContent = { Icon(Icons.Rounded.ExpandMore, null, Modifier.graphicsLayer { rotationZ = giro }) },
                        supportingContent = { Text(items.size.toString()) }) {
                        Text(nombre, style = MaterialTheme.typography.titleMedium, color = if (ab) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.onSurface)
                    }
                }
                if (ab) itemsIndexed(items, key = { _, n -> clave + "/" + n.es }) { i, n -> ListItem(onClick = { nov = n.es; estado = n.estado; verNov = false },
                    modifier = Modifier.padding(start = 28.dp, end = 16.dp, top = 1.dp, bottom = 1.dp).animateItem(),
                    shapes = ListItemDefaults.segmentedShapes(i, items.size), colors = com.custodiapp.campo.ui.coloresSegmento(),
                    leadingContent = { com.custodiapp.campo.ui.FormaEstado(n.estado, 32) }, supportingContent = { Text(nombreEstado(n.estado)) }) { Text(nombreNovedad(n.es), style = MaterialTheme.typography.titleSmall) } }
            }
        }
    }
}


/** Bloque del formulario (tarjeta con título), para que la entrega se lea por partes y no como una lista de campos sueltos. */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
private fun Bloque(titulo: String, contenido: @Composable () -> Unit) {
    Card(shape = MaterialTheme.shapes.large, colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceContainerLow), modifier = Modifier.fillMaxWidth()) {
        Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) { Text(titulo, style = MaterialTheme.typography.titleSmallEmphasized, color = MaterialTheme.colorScheme.primary); contenido() }
    }
}

/** 1.4.0: puntos de la revisión antes de salir. */
private val CHK = listOf(R.string.chk_precintos, R.string.chk_fotos, R.string.chk_docs, R.string.chk_mecanica, R.string.chk_combustible)

