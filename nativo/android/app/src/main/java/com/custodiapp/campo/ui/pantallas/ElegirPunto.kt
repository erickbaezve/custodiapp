package com.custodiapp.campo.ui.pantallas

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Check
import androidx.compose.material.icons.rounded.Place
import androidx.compose.material.icons.rounded.Search
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ExperimentalMaterial3ExpressiveApi
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TopAppBar
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.luminance
import androidx.compose.ui.graphics.toArgb
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import com.custodiapp.campo.R
import com.custodiapp.campo.data.Geocodificar
import com.custodiapp.campo.data.parCoords
import com.custodiapp.campo.ui.Tono
import kotlinx.coroutines.launch

/**
 * 1.5.25: marcar un punto en el mapa (salida, entrega o parada), como la web: buscar el lugar por nombre o tocar el mapa;
 * el punto se nombra solo con la dirección. Devuelve («lat,lon», nombre).
 */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun DialogoElegirPunto(titulo: String, inicial: String, centro: String, buscarInicial: String = "", cerrar: () -> Unit, elegir: (String, String) -> Unit) {
    val alc = rememberCoroutineScope(); val noche = MaterialTheme.colorScheme.background.luminance() < .5f
    var punto by remember { mutableStateOf(parCoords(inicial)) }; var nombre by remember { mutableStateOf("") }
    var q by remember { mutableStateOf(buscarInicial) }; var res by remember { mutableStateOf<List<Geocodificar.Lugar>>(emptyList()) }; var buscando by remember { mutableStateOf(false) }
    var mapa by remember { mutableStateOf<org.osmdroid.views.MapView?>(null) }
    fun ir(p: Pair<Double, Double>, zoom: Double = 16.0) { mapa?.let { it.controller.setZoom(zoom); it.controller.animateTo(org.osmdroid.util.GeoPoint(p.first, p.second)) } }
    fun marcar(p: Pair<Double, Double>, n: String = "") { punto = p; nombre = n; if (n.isEmpty()) alc.launch { nombre = Geocodificar.nombre(p.first, p.second) } }
    fun buscar() { if (q.isBlank()) return; buscando = true; alc.launch { res = Geocodificar.buscar(q.trim()); buscando = false } }
    LaunchedEffect(Unit) { punto?.let { nombre = Geocodificar.nombre(it.first, it.second) } }
    Dialog(onDismissRequest = cerrar, properties = DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)) {
        Scaffold(topBar = { TopAppBar(title = { Text(titulo, maxLines = 1) }, navigationIcon = { com.custodiapp.campo.ui.BotonAtras(cerrar) }) }) { pad ->
            Box(Modifier.fillMaxSize().padding(pad)) {
                AndroidView(modifier = Modifier.fillMaxSize(), factory = { c ->
                    com.custodiapp.campo.ui.MapaBase.nuevo(c, noche).apply {
                        val ini = parCoords(inicial) ?: parCoords(centro); controller.setZoom(if (parCoords(inicial) != null) 16.0 else if (ini != null) 11.0 else 6.0)
                        ini?.let { controller.setCenter(org.osmdroid.util.GeoPoint(it.first, it.second)) }
                        overlays.add(org.osmdroid.views.overlay.MapEventsOverlay(object : org.osmdroid.events.MapEventsReceiver {
                            override fun singleTapConfirmedHelper(p: org.osmdroid.util.GeoPoint): Boolean { marcar(p.latitude to p.longitude); return true }
                            override fun longPressHelper(p: org.osmdroid.util.GeoPoint): Boolean { marcar(p.latitude to p.longitude); return true } }))
                        mapa = this }
                }, update = { m ->
                    m.overlays.removeAll { it is org.osmdroid.views.overlay.Marker }
                    punto?.let { p -> m.overlays.add(org.osmdroid.views.overlay.Marker(m).apply { position = org.osmdroid.util.GeoPoint(p.first, p.second)
                        setAnchor(org.osmdroid.views.overlay.Marker.ANCHOR_CENTER, org.osmdroid.views.overlay.Marker.ANCHOR_BOTTOM); isDraggable = true
                        setOnMarkerDragListener(object : org.osmdroid.views.overlay.Marker.OnMarkerDragListener {
                            override fun onMarkerDrag(mk: org.osmdroid.views.overlay.Marker) {}
                            override fun onMarkerDragStart(mk: org.osmdroid.views.overlay.Marker) {}
                            override fun onMarkerDragEnd(mk: org.osmdroid.views.overlay.Marker) { marcar(mk.position.latitude to mk.position.longitude) } }) }) }
                    m.invalidate()
                })
                // buscador arriba
                Column(Modifier.align(Alignment.TopCenter).fillMaxWidth().padding(12.dp)) {
                    Surface(shape = MaterialTheme.shapes.extraLarge, color = MaterialTheme.colorScheme.surfaceContainerHigh, shadowElevation = 6.dp) {
                        Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(start = 4.dp)) {
                            androidx.compose.material3.TextField(q, { q = it }, placeholder = { Text(stringResource(R.string.buscar_lugar)) }, singleLine = true, modifier = Modifier.weight(1f),
                                colors = androidx.compose.material3.TextFieldDefaults.colors(focusedContainerColor = Color.Transparent, unfocusedContainerColor = Color.Transparent, focusedIndicatorColor = Color.Transparent, unfocusedIndicatorColor = Color.Transparent),
                                keyboardOptions = androidx.compose.foundation.text.KeyboardOptions(imeAction = androidx.compose.ui.text.input.ImeAction.Search), keyboardActions = androidx.compose.foundation.text.KeyboardActions(onSearch = { buscar() }))
                            if (buscando) androidx.compose.material3.CircularProgressIndicator(Modifier.size(24.dp).padding(end = 4.dp))
                            androidx.compose.material3.IconButton({ buscar() }) { Icon(Icons.Rounded.Search, stringResource(R.string.buscar)) }
                        }
                    }
                    if (res.isNotEmpty()) Surface(Modifier.padding(top = 6.dp), shape = MaterialTheme.shapes.extraLarge, color = MaterialTheme.colorScheme.surfaceContainerHigh, shadowElevation = 6.dp) {
                        LazyColumn(Modifier.heightIn(max = 260.dp)) { items(res) { l -> Row(Modifier.fillMaxWidth().clickable { parCoords(l.coords)?.let { p -> marcar(p, l.nombre); ir(p) }; res = emptyList() }.padding(14.dp), verticalAlignment = Alignment.CenterVertically) {
                            Icon(Icons.Rounded.Place, null, tint = Tono.rojo); Spacer(Modifier.width(10.dp)); Text(l.nombre, maxLines = 2, overflow = TextOverflow.Ellipsis) } } }
                    }
                }
                // abajo: el punto elegido
                Surface(Modifier.align(Alignment.BottomCenter).fillMaxWidth(), shape = androidx.compose.foundation.shape.RoundedCornerShape(topStart = 28.dp, topEnd = 28.dp), color = MaterialTheme.colorScheme.surfaceContainer, shadowElevation = 8.dp) {
                    Column(Modifier.navigationBarsPadding().padding(20.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        Text(if (punto == null) stringResource(R.string.toque_mapa) else nombre.ifBlank { "%.6f, %.6f".format(java.util.Locale.US, punto!!.first, punto!!.second) }, style = MaterialTheme.typography.titleMedium, maxLines = 2, overflow = TextOverflow.Ellipsis)
                        punto?.let { Text("%.6f, %.6f".format(java.util.Locale.US, it.first, it.second), style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant) }
                        Button({ punto?.let { p -> elegir("%.6f,%.6f".format(java.util.Locale.US, p.first, p.second), nombre) } }, enabled = punto != null, shapes = ButtonDefaults.shapes(), modifier = Modifier.fillMaxWidth().height(56.dp),
                            colors = ButtonDefaults.buttonColors(containerColor = Tono.morado, contentColor = Color.White)) { Icon(Icons.Rounded.Check, null); Spacer(Modifier.width(8.dp)); Text(stringResource(R.string.usar_este_punto), style = MaterialTheme.typography.titleMedium) }
                    }
                }
            }
        }
    }
}

/** Círculo con número o letra para los puntos del mapa de paradas. */
private fun iconoNumero(ctx: android.content.Context, txt: String, fondo: Int): android.graphics.drawable.Drawable {
    val d = ctx.resources.displayMetrics.density; val t = (30 * d).toInt()
    val b = android.graphics.Bitmap.createBitmap(t, t, android.graphics.Bitmap.Config.ARGB_8888); val c = android.graphics.Canvas(b)
    val p = android.graphics.Paint(android.graphics.Paint.ANTI_ALIAS_FLAG)
    p.color = android.graphics.Color.WHITE; c.drawCircle(t / 2f, t / 2f, t / 2f, p)
    p.color = fondo; c.drawCircle(t / 2f, t / 2f, t / 2f - 2 * d, p)
    p.color = android.graphics.Color.WHITE; p.textSize = 13 * d; p.textAlign = android.graphics.Paint.Align.CENTER; p.typeface = android.graphics.Typeface.DEFAULT_BOLD
    c.drawText(txt, t / 2f, t / 2f - (p.descent() + p.ascent()) / 2, p)
    return android.graphics.drawable.BitmapDrawable(ctx.resources, b)
}

/**
 * 1.5.34: mapa de las paradas del servicio (como la web): A (salida), paradas numeradas y B (entrega), con la ruta por carretera
 * que pasa por ellas (o una línea punteada si no hay señal). Se vuelve a trazar cuando cambian los puntos.
 */
@androidx.compose.runtime.Composable
internal fun MapaParadas(a: Pair<Double, Double>?, b: Pair<Double, Double>?, pts: List<Pair<Double, Double>?>, nombres: List<String>, modifier: androidx.compose.ui.Modifier) {
    val ctx = androidx.compose.ui.platform.LocalContext.current; val oscuro = androidx.compose.foundation.isSystemInDarkTheme()
    val W = listOfNotNull(a) + pts.filterNotNull() + listOfNotNull(b)
    var linea by androidx.compose.runtime.remember { androidx.compose.runtime.mutableStateOf<List<Pair<Double, Double>>?>(null) }
    androidx.compose.runtime.LaunchedEffect(W) { linea = null; linea = com.custodiapp.campo.data.rutaPorPuntos(W) }
    val azul = com.custodiapp.campo.ui.Tono.azul.toArgb()
    androidx.compose.ui.viewinterop.AndroidView({ c -> com.custodiapp.campo.ui.MapaBase.nuevo(c, oscuro).apply { setMultiTouchControls(true) } }, modifier, update = { m ->
        m.overlays.clear(); val gp = { p: Pair<Double, Double> -> org.osmdroid.util.GeoPoint(p.first, p.second) }
        val L = linea
        if (W.size >= 2) m.overlays.add(org.osmdroid.views.overlay.Polyline(m).apply { setPoints((L ?: W).map(gp)); outlinePaint.color = azul; outlinePaint.strokeWidth = if (L != null) 9f else 5f
            if (L == null) outlinePaint.pathEffect = android.graphics.DashPathEffect(floatArrayOf(18f, 14f), 0f) })
        fun marca(p: Pair<Double, Double>, t: String, col: Int, titulo: String) = m.overlays.add(org.osmdroid.views.overlay.Marker(m).apply { position = gp(p); icon = iconoNumero(ctx, t, col); title = titulo; setAnchor(org.osmdroid.views.overlay.Marker.ANCHOR_CENTER, org.osmdroid.views.overlay.Marker.ANCHOR_CENTER) })
        a?.let { marca(it, "A", android.graphics.Color.rgb(46, 125, 50), "A") }; b?.let { marca(it, "B", android.graphics.Color.rgb(198, 40, 40), "B") }
        pts.forEachIndexed { i, p -> if (p != null) marca(p, (i + 1).toString(), azul, nombres.getOrNull(i).orEmpty()) }
        if (W.size >= 2) m.post { try { m.zoomToBoundingBox(org.osmdroid.util.BoundingBox.fromGeoPoints(W.map(gp)).increaseByScale(1.3f), false) } catch (e: Exception) {} }
        else W.firstOrNull()?.let { m.controller.setZoom(12.0); m.controller.setCenter(gp(it)) }
        m.invalidate()
    })
}
