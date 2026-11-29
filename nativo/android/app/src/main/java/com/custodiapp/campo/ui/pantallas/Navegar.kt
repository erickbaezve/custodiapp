package com.custodiapp.campo.ui.pantallas

import android.annotation.SuppressLint
import android.os.Looper
import android.speech.tts.TextToSpeech
import android.view.WindowManager
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.VolumeOff
import androidx.compose.material.icons.automirrored.rounded.VolumeUp
import androidx.compose.material.icons.rounded.Close
import androidx.compose.material.icons.rounded.Flag
import androidx.compose.material.icons.rounded.MyLocation
import androidx.compose.material.icons.rounded.Navigation
import androidx.compose.material.icons.rounded.North
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.ExperimentalMaterial3ExpressiveApi
import androidx.compose.material3.FilledTonalIconButton
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButtonDefaults
import androidx.compose.material3.LoadingIndicator
import androidx.compose.material3.MaterialShapes
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.toShape
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.rotate
import androidx.compose.ui.graphics.toArgb
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import com.custodiapp.campo.R
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.ErrorApi
import com.custodiapp.campo.data.Ruta
import com.custodiapp.campo.data.claveManiobra
import com.custodiapp.campo.data.distTxt
import com.custodiapp.campo.data.fueraDeRuta
import com.custodiapp.campo.data.giroManiobra
import com.custodiapp.campo.data.metros
import com.custodiapp.campo.data.pasoActual
import com.custodiapp.campo.data.rutaDe
import com.google.android.gms.location.LocationCallback
import com.google.android.gms.location.LocationRequest
import com.google.android.gms.location.LocationResult
import com.google.android.gms.location.LocationServices
import com.google.android.gms.location.Priority
import org.json.JSONArray
import org.json.JSONObject
import org.osmdroid.config.Configuration
import org.osmdroid.tileprovider.tilesource.TileSourceFactory
import org.osmdroid.util.GeoPoint
import org.osmdroid.views.MapView
import org.osmdroid.views.overlay.Marker
import org.osmdroid.views.overlay.Polyline

/**
 * 1.3.2: navegación dentro de la app (como la de la web, sin abrir Waze ni Google Maps): mapa de OpenStreetMap con la ruta más corta
 * por carretera (r=nav_ruta del servidor), la maniobra siguiente arriba con su flecha y la distancia, la voz que la anuncia,
 * y abajo lo que falta y la hora de llegada. Si se sale de la ruta, la recalcula. La ubicación sigue llegando a la sala (servicio GPS).
 */
@SuppressLint("MissingPermission")
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun PantallaNavegar(sid: String, destino: Pair<Double, Double>?, destinoTxt: String, volver: () -> Unit) {
    val ctx = LocalContext.current
    var rumboGps by remember { mutableStateOf<Float?>(null) } // 1.5.2
    var pos by remember { mutableStateOf<Pair<Double, Double>?>(Campo.almacen.ultimaPos.split(',').mapNotNull { it.trim().toDoubleOrNull() }.takeIf { it.size == 2 }?.let { it[0] to it[1] }) }
    var ruta by remember { mutableStateOf<Ruta?>(null) }; var error by remember { mutableStateOf("") }; var calculando by remember { mutableStateOf(false) }
    var iPaso by remember { mutableIntStateOf(0) }; var voz by remember { mutableStateOf(true) }; var ultimoCalculo by remember { mutableStateOf(0L) }
    val tts = remember { arrayOfNulls<TextToSpeech>(1) }; var anunciado by remember { mutableStateOf("") }
    val textos = mapOf(
        "nav_inicie" to stringResource(R.string.nav_inicie), "nav_llego" to stringResource(R.string.nav_llego), "nav_llego_der" to stringResource(R.string.nav_llego_der), "nav_llego_izq" to stringResource(R.string.nav_llego_izq),
        "nav_rotonda" to stringResource(R.string.nav_rotonda), "nav_salga_rotonda" to stringResource(R.string.nav_salga_rotonda), "nav_mantengase_der" to stringResource(R.string.nav_mantengase_der),
        "nav_mantengase_izq" to stringResource(R.string.nav_mantengase_izq), "nav_incorporese" to stringResource(R.string.nav_incorporese), "nav_rampa" to stringResource(R.string.nav_rampa),
        "nav_salida_der" to stringResource(R.string.nav_salida_der), "nav_salida_izq" to stringResource(R.string.nav_salida_izq), "nav_continue" to stringResource(R.string.nav_continue),
        "nav_uturn" to stringResource(R.string.nav_uturn), "nav_sharp_right" to stringResource(R.string.nav_sharp_right), "nav_right" to stringResource(R.string.nav_right),
        "nav_slight_right" to stringResource(R.string.nav_slight_right), "nav_straight" to stringResource(R.string.nav_straight), "nav_slight_left" to stringResource(R.string.nav_slight_left),
        "nav_left" to stringResource(R.string.nav_left), "nav_sharp_left" to stringResource(R.string.nav_sharp_left))
    val rotondaSalida = stringResource(R.string.nav_rotonda_salida, 99).replace("99", "%d"); val enTxt = stringResource(R.string.nav_en, "%1", "%2"); val porTxt = stringResource(R.string.nav_por, "%1")

    // pantalla encendida, voz y GPS del teléfono mientras se navega
    DisposableEffect(Unit) {
        (ctx as? android.app.Activity)?.window?.addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
        tts[0] = TextToSpeech(ctx) { if (it == TextToSpeech.SUCCESS) tts[0]?.language = java.util.Locale.getDefault() }
        val cli = LocationServices.getFusedLocationProviderClient(ctx)
        // 1.5.2: el rumbo del GPS (si va en movimiento) orienta el mapa según la vía
        val cb = object : LocationCallback() { override fun onLocationResult(r: LocationResult) { r.lastLocation?.let { l -> val antes = pos; pos = l.latitude to l.longitude
            if (l.hasBearing() && l.hasSpeed() && l.speed > 1.5f) rumboGps = l.bearing else if (antes != null && metros(antes, l.latitude to l.longitude) > 8) rumboGps = com.custodiapp.campo.data.rumbo(antes, l.latitude to l.longitude) } } }
        // 1.4.0: arranca con la última ubicación conocida (no espera el primer GPS fresco, que puede tardar)
        if (pos == null) com.custodiapp.campo.data.parCoords(Campo.almacen.ultimaPos)?.let { pos = it }
        try { cli.lastLocation.addOnSuccessListener { l -> if (l != null && pos == null) pos = l.latitude to l.longitude } } catch (e: Exception) {}
        try { cli.requestLocationUpdates(LocationRequest.Builder(Priority.PRIORITY_HIGH_ACCURACY, 2000).setMinUpdateIntervalMillis(1000).build(), cb, Looper.getMainLooper()) } catch (e: Exception) {}
        onDispose { cli.removeLocationUpdates(cb); tts[0]?.shutdown(); (ctx as? android.app.Activity)?.window?.clearFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON) }
    }
    // la ruta: al tener la primera ubicación y cada vez que se sale más de 80 m (máximo una vez cada 20 s)
    LaunchedEffect(pos) {
        val p = pos ?: return@LaunchedEffect; val d = destino ?: return@LaunchedEffect; val r = ruta
        val ahora = System.currentTimeMillis()
        if ((r == null || fueraDeRuta(p, r) > 80) && !calculando && ahora - ultimoCalculo > 20_000) {
            calculando = true; ultimoCalculo = ahora
            try { ruta = rutaDe(Campo.api.post("nav_ruta", JSONObject().put("servicioId", sid).put("desde", JSONArray().put(p.first).put(p.second)).put("hasta", JSONArray().put(d.first).put(d.second)), 30000)); iPaso = 0; error = "" }
            catch (e: ErrorApi) {
                // 1.5.36: sin señal, la ruta que se guardó antes de salir (con sus maniobras); el mapa usa los mosaicos guardados
                val g = if (r == null) com.custodiapp.campo.data.MapaSinSenal.rutaGuardada(ctx, sid) else null
                if (g != null) { ruta = rutaDe(g); iPaso = 0; error = "" } else if (r == null) error = e.message.orEmpty()
            } finally { calculando = false }
        }
        ruta?.let { iPaso = pasoActual(p, it, iPaso) }
    }
    val r = ruta; val paso = r?.pasos?.getOrNull(iPaso)
    fun texto(p: com.custodiapp.campo.data.Paso): String {
        val k = claveManiobra(p); val base = if (k == "nav_rotonda_salida") rotondaSalida.replace("%d", (p.salida ?: 1).toString()) else textos[k].orEmpty()
        val via = listOf(p.ref, p.calle).filter { it.isNotBlank() }.joinToString(" ")
        return if (via.isNotEmpty() && p.tipo != "arrive") base + " " + porTxt.replace("%1", via) else base
    }
    val falta = if (paso != null && pos != null) metros(pos!!, paso.lat to paso.lon) else null
    // la voz anuncia cada maniobra una vez, a ~300 m y al llegar a ella
    LaunchedEffect(iPaso, falta?.let { if (it < 60) 0 else if (it < 350) 1 else 2 }) {
        if (!voz || paso == null || falta == null) return@LaunchedEffect
        val clave = "$iPaso-" + (if (falta < 60) "ya" else if (falta < 350) "pre" else "")
        if (falta < 350 && clave != anunciado) { anunciado = clave
            tts[0]?.speak(if (falta < 60) texto(paso) else enTxt.replace("%1", distTxt(falta)).replace("%2", texto(paso).replaceFirstChar { it.lowercase() }), TextToSpeech.QUEUE_FLUSH, null, "nav") }
    }
    val primario = MaterialTheme.colorScheme.primary.toArgb(); val terciario = MaterialTheme.colorScheme.error.toArgb()
    Box(Modifier.fillMaxSize().background(MaterialTheme.colorScheme.background)) {
        // mapa de OpenStreetMap (osmdroid): la ruta, el destino y su posición; la cámara sigue al vehículo
        AndroidView(modifier = Modifier.fillMaxSize(), factory = { c ->
            com.custodiapp.campo.ui.MapaBase.nuevo(c, false).apply { controller.setZoom(16.5) } // 1.5.24: mosaicos que cargan
        }, update = { m ->
            m.overlays.clear()
            r?.let { rr -> m.overlays.add(Polyline(m).apply { setPoints(rr.puntos.map { GeoPoint(it.first, it.second) }); outlinePaint.color = primario; outlinePaint.strokeWidth = 14f }) }
            destino?.let { d -> m.overlays.add(Marker(m).apply { position = GeoPoint(d.first, d.second); title = destinoTxt; setAnchor(Marker.ANCHOR_CENTER, Marker.ANCHOR_BOTTOM) }) }
            // 1.5.2 (pedido del dueño: «los mapas siempre orientados según la vía»): el mapa gira con el rumbo (lo de adelante queda arriba),
            // el vehículo es una flecha que apunta hacia arriba y va en el tercio de abajo para ver más vía por delante
            pos?.let { p ->
                val rb = rumboGps ?: r?.let { com.custodiapp.campo.data.rumboVia(p, it) }
                rb?.let { m.mapOrientation = -it }
                if (m.height > 0) m.setMapCenterOffset(0, (m.height * 0.28).toInt())
                m.overlays.add(Marker(m).apply { position = GeoPoint(p.first, p.second); setAnchor(Marker.ANCHOR_CENTER, Marker.ANCHOR_CENTER); setFlat(false)
                    icon = androidx.core.content.ContextCompat.getDrawable(m.context, R.drawable.ic_flecha_nav) })
                if (m.zoomLevelDouble < 17.0) m.controller.setZoom(17.5)
                m.controller.animateTo(GeoPoint(p.first, p.second)) }
            m.invalidate()
        })
        // maniobra siguiente (arriba)
        Card(Modifier.statusBarsPadding().padding(12.dp).fillMaxWidth(), shape = MaterialTheme.shapes.extraLarge, colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.primary, contentColor = MaterialTheme.colorScheme.onPrimary)) {
            Row(Modifier.padding(16.dp), verticalAlignment = Alignment.CenterVertically) {
                Box(Modifier.size(56.dp).background(MaterialTheme.colorScheme.onPrimary.copy(alpha = .18f), MaterialShapes.Cookie9Sided.toShape()), contentAlignment = Alignment.Center) {
                    when {
                        paso?.tipo == "arrive" -> Icon(Icons.Rounded.Flag, null, Modifier.size(32.dp))
                        paso != null -> Icon(Icons.Rounded.North, null, Modifier.size(34.dp).rotate(giroManiobra(paso)))
                        else -> LoadingIndicator(Modifier.size(40.dp), color = MaterialTheme.colorScheme.onPrimary)
                    }
                }
                Spacer(Modifier.width(14.dp))
                Column(Modifier.weight(1f)) {
                    // 1.4.0: mientras llega la ruta (o si el servidor de rutas no responde), la distancia en línea recta al destino: nunca queda en blanco
                    val recta = if (falta == null && pos != null && destino != null) metros(pos!!, destino) else null
                    Text(falta?.let { distTxt(it) } ?: recta?.let { distTxt(it) } ?: "", style = MaterialTheme.typography.headlineSmallEmphasized)
                    if (recta != null && paso == null) Text(stringResource(R.string.nav_linea_recta), style = MaterialTheme.typography.labelMedium)
                    Text(when { destino == null -> stringResource(R.string.nav_sin_destino); paso != null -> texto(paso); error.isNotEmpty() -> stringResource(R.string.nav_error); pos == null -> stringResource(R.string.nav_sin_gps); else -> stringResource(R.string.nav_calculando) },
                        style = MaterialTheme.typography.titleMedium, maxLines = 2, overflow = TextOverflow.Ellipsis)
                    if (calculando && r != null) Text(stringResource(R.string.nav_recalculando), style = MaterialTheme.typography.labelMedium)
                }
            }
        }
        // abajo: lo que falta, la llegada y los botones (voz, centrar, salir)
        Card(Modifier.align(Alignment.BottomCenter).navigationBarsPadding().padding(12.dp).fillMaxWidth(), shape = MaterialTheme.shapes.extraLarge, colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceContainerHigh)) {
            Row(Modifier.padding(horizontal = 16.dp, vertical = 12.dp), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                Column(Modifier.weight(1f)) {
                    r?.let { rr ->
                        // lo que falta: proporcional a la parte de la ruta que queda desde la maniobra actual
                        val resto = rr.pasos.drop(iPaso).sumOf { it.dist }.toDouble() + (falta ?: 0.0); val seg = if (rr.dist > 0) rr.dur * resto / rr.dist else 0.0
                        val llegada = java.time.Instant.now().plusSeconds(seg.toLong()).atZone(com.custodiapp.campo.data.Pref.zona)
                        val hora = java.time.format.DateTimeFormatter.ofPattern(if (com.custodiapp.campo.data.usa24(ctx)) "HH:mm" else "h:mm a").format(llegada)
                        Text(stringResource(R.string.nav_restante, distTxt(resto), "${(seg / 60).toInt()} min", hora), style = MaterialTheme.typography.titleMediumEmphasized)
                    }
                    Text(destinoTxt, style = MaterialTheme.typography.bodySmall, maxLines = 1, overflow = TextOverflow.Ellipsis, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    Text(stringResource(R.string.nav_ubicacion_sigue), style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.primary)
                }
                FilledTonalIconButton({ voz = !voz; if (!voz) tts[0]?.stop() }, shapes = IconButtonDefaults.shapes()) { Icon(if (voz) Icons.AutoMirrored.Rounded.VolumeUp else Icons.AutoMirrored.Rounded.VolumeOff, stringResource(R.string.nav_voz)) }
                FilledTonalIconButton(volver, shapes = IconButtonDefaults.shapes(), colors = IconButtonDefaults.filledTonalIconButtonColors(containerColor = MaterialTheme.colorScheme.errorContainer)) { Icon(Icons.Rounded.Close, stringResource(R.string.nav_salir)) }
            }
        }
    }
}
