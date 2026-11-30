package com.custodiapp.campo.ui.pantallas

import android.app.Activity
import android.content.pm.ActivityInfo
import android.graphics.Bitmap
import android.graphics.Canvas
import android.graphics.Paint
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.gestures.detectDragGestures
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.OpenInFull
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.ExperimentalMaterial3ExpressiveApi
import androidx.compose.material3.FilledTonalButton
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.runtime.snapshots.SnapshotStateList
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import com.custodiapp.campo.R

/** Proporción del cuadro de firma (ancho / alto): la misma en el formulario, en pantalla completa y en la imagen que se guarda. */
const val FIRMA_PROPORCION = 2.4f
private val TINTA = Color(0xFF16202B)

/** Cuadro donde se firma con el dedo. Los trazos se guardan en proporción (0 a 1), así se ven igual en cualquier tamaño. */
@Composable
fun LienzoFirma(trazos: SnapshotStateList<List<Offset>>, modifier: Modifier = Modifier, grosor: Float = 5f, porAlto: Boolean = false) {
    Box(modifier.aspectRatio(FIRMA_PROPORCION, matchHeightConstraintsFirst = porAlto).clip(MaterialTheme.shapes.large).background(Color.White).border(1.dp, MaterialTheme.colorScheme.outline, MaterialTheme.shapes.large)
        .pointerInput(Unit) {
            fun n(o: Offset) = Offset((o.x / size.width).coerceIn(0f, 1f), (o.y / size.height).coerceIn(0f, 1f))
            detectDragGestures(onDragStart = { trazos += listOf(n(it)) }, onDrag = { c, _ -> trazos[trazos.lastIndex] = trazos.last() + n(c.position) })
        }) {
        androidx.compose.foundation.Canvas(Modifier.fillMaxSize()) {
            trazos.forEach { t -> if (t.size > 1) drawPath(Path().apply { moveTo(t[0].x * size.width, t[0].y * size.height); t.drop(1).forEach { lineTo(it.x * size.width, it.y * size.height) } }, TINTA, style = Stroke(width = grosor)) }
        }
    }
}

/** Firma en el formulario con el botón «Ampliar» (pantalla completa, teléfono en horizontal). */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun BloqueFirma(trazos: SnapshotStateList<List<Offset>>) {
    var grande by remember { mutableStateOf(false) }
    Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
        LienzoFirma(trazos, Modifier.fillMaxWidth())
        Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
            TextButton({ trazos.clear() }, shapes = androidx.compose.material3.ButtonDefaults.shapes()) { Text(stringResource(R.string.firma_borrar)) }
            Box(Modifier.weight(1f))
            FilledTonalButton({ grande = true }, shapes = ButtonDefaults.shapes()) { Icon(Icons.Rounded.OpenInFull, null); Text("  " + stringResource(R.string.firma_ampliar)) }
        }
    }
    if (grande) FirmaPantallaCompleta(trazos) { grande = false }
}

/** Pantalla completa en horizontal: el cuadro de firma ocupa todo el ancho del teléfono. Al cerrar vuelve a la orientación normal. */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun FirmaPantallaCompleta(trazos: SnapshotStateList<List<Offset>>, cerrar: () -> Unit) {
    val act = LocalContext.current as? Activity
    DisposableEffect(Unit) {
        val antes = act?.requestedOrientation ?: ActivityInfo.SCREEN_ORIENTATION_UNSPECIFIED
        act?.requestedOrientation = ActivityInfo.SCREEN_ORIENTATION_SENSOR_LANDSCAPE
        onDispose { act?.requestedOrientation = antes }
    }
    Dialog(onDismissRequest = cerrar, properties = DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)) {
        Surface(Modifier.fillMaxSize(), color = MaterialTheme.colorScheme.surface) {
            Column(Modifier.fillMaxSize().safeDrawingPadding().padding(horizontal = 12.dp, vertical = 6.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                    Text(stringResource(R.string.firma_ayuda), style = MaterialTheme.typography.titleMediumEmphasized, modifier = Modifier.weight(1f))
                    TextButton({ trazos.clear() }, shapes = androidx.compose.material3.ButtonDefaults.shapes()) { Text(stringResource(R.string.firma_borrar)) }
                    Button(cerrar, shapes = ButtonDefaults.shapes()) { Text(stringResource(R.string.firma_listo)) }
                }
                Box(Modifier.fillMaxWidth().weight(1f), contentAlignment = Alignment.Center) { LienzoFirma(trazos, Modifier.padding(2.dp).fillMaxHeight(), grosor = 7f, porAlto = true) }
            }
        }
    }
}

/** Imagen PNG de la firma (1440×600, fondo blanco) para subirla al servidor. */
fun firmaPng(trazos: List<List<Offset>>, pie: List<String> = emptyList()): ByteArray {
    // 1.5.39: como la web, debajo de la firma (sin taparla) va quién la tomó y su rol, la fecha y hora y la ubicación
    val w = 1440; val h = (w / FIRMA_PROPORCION).toInt(); val fs = w * 0.026f; val pad = fs * 0.6f
    val bh = if (pie.isEmpty()) 0 else (pie.size * fs * 1.35f + pad * 1.6f).toInt()
    val bm = Bitmap.createBitmap(w, h + bh, Bitmap.Config.ARGB_8888); val cv = Canvas(bm); cv.drawColor(android.graphics.Color.WHITE)
    val p = Paint().apply { color = 0xFF16202B.toInt(); strokeWidth = 7f; style = Paint.Style.STROKE; isAntiAlias = true; strokeCap = Paint.Cap.ROUND; strokeJoin = Paint.Join.ROUND }
    trazos.forEach { t -> for (i in 1 until t.size) cv.drawLine(t[i - 1].x * w, t[i - 1].y * h, t[i].x * w, t[i].y * h, p) }
    if (pie.isNotEmpty()) {
        cv.drawRect(0f, h.toFloat(), w.toFloat(), (h + bh).toFloat(), Paint().apply { color = 0xFFF1F3F6.toInt() })
        cv.drawRect(0f, h.toFloat(), w.toFloat(), h + maxOf(1f, fs / 12), Paint().apply { color = 0xFFD5DCE3.toInt() })
        val tp = Paint(Paint.ANTI_ALIAS_FLAG).apply { color = 0xFF16202B.toInt(); textSize = fs; typeface = android.graphics.Typeface.create(android.graphics.Typeface.DEFAULT, android.graphics.Typeface.BOLD) }
        pie.forEachIndexed { i, t -> val linea = android.text.TextUtils.ellipsize(t, android.text.TextPaint(tp), w - pad * 2, android.text.TextUtils.TruncateAt.END).toString()
            cv.drawText(linea, pad, h + pad - tp.ascent() + i * fs * 1.35f, tp) }
    }
    return com.custodiapp.campo.data.Fotos.png(bm)
}

/** 1.5.39: pie de la firma: «Firma tomada por: nombre · rol», fecha y hora, y ubicación (o GPS apagado). */
fun piFirma(ctx: android.content.Context, s: com.custodiapp.campo.data.Servicio, coords: String): List<String> {
    val a = com.custodiapp.campo.data.Campo.almacen; val n = a.nombre
    val rol = when (a.rol) { "admin" -> ctx.getString(com.custodiapp.campo.R.string.rol_coordinador); "operador" -> ctx.getString(com.custodiapp.campo.R.string.rol_operador)
        else -> ctx.getString(if (n.isNotBlank() && listOf("conductor", "conductor2").any { s.persona(it).equals(n, true) }) com.custodiapp.campo.R.string.chofer else com.custodiapp.campo.R.string.custodio) }
    val f = java.time.format.DateTimeFormatter.ofPattern("dd/MM/yyyy, hh:mm:ss a", java.util.Locale.getDefault()).format(java.time.LocalDateTime.now())
    val c = com.custodiapp.campo.data.parCoords(coords)
    return listOf(ctx.getString(com.custodiapp.campo.R.string.firma_por, n, rol), f,
        if (c != null) ctx.getString(com.custodiapp.campo.R.string.firma_ubic, "%.5f, %.5f".format(java.util.Locale.US, c.first, c.second)) else ctx.getString(com.custodiapp.campo.R.string.firma_sin_ubic))
}
