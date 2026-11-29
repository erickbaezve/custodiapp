package com.custodiapp.campo.ui

import android.media.MediaPlayer
import androidx.compose.animation.animateContentSize
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.ArrowForward
import androidx.compose.material.icons.rounded.CheckCircle
import androidx.compose.material.icons.rounded.DirectionsCar
import androidx.compose.material.icons.rounded.Flag
import androidx.compose.material.icons.rounded.LocalParking
import androidx.compose.material.icons.rounded.LocalShipping
import androidx.compose.material.icons.rounded.Navigation
import androidx.compose.material.icons.rounded.Pause
import androidx.compose.material.icons.rounded.PlayArrow
import androidx.compose.material.icons.rounded.RadioButtonUnchecked
import androidx.compose.material.icons.rounded.Shield
import androidx.compose.material.icons.rounded.TripOrigin
import androidx.compose.material.icons.rounded.TwoWheeler
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.ExperimentalMaterial3ExpressiveApi
import androidx.compose.material3.FilledIconButton
import androidx.compose.material3.FilledTonalButton
import androidx.compose.material3.Icon
import androidx.compose.material3.LinearWavyProgressIndicator
import androidx.compose.material3.MaterialShapes
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.toShape
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableFloatStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.custodiapp.campo.R
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.Parada
import com.custodiapp.campo.data.fechaHora
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

/** Placa como placa: fondo amarillo, borde oscuro y letra de molde (como las de la web, pero pequeña). */
@Composable
fun Placa(texto: String, grande: Boolean = false) {
    if (texto.isBlank()) return
    Surface(color = Color(0xFFF7C51E), contentColor = Color(0xFF14171A), shape = RoundedCornerShape(if (grande) 7.dp else 5.dp), border = BorderStroke(if (grande) 2.dp else 1.5.dp, Color(0xFF14171A))) {
        Text(texto.uppercase(), Modifier.padding(horizontal = if (grande) 10.dp else 6.dp, vertical = if (grande) 3.dp else 1.dp),
            fontFamily = FontFamily.Monospace, fontWeight = FontWeight.Black, fontSize = if (grande) 20.sp else 12.5.sp, letterSpacing = if (grande) 2.sp else 1.sp, maxLines = 1)
    }
}

/** Etiqueta pequeña con ícono (tipo de vehículo, armado…). */
@Composable
fun Etiqueta(ic: ImageVector?, txt: String, fondo: Color = MaterialTheme.colorScheme.surfaceContainerHighest, tinta: Color = MaterialTheme.colorScheme.onSurface) {
    Surface(color = fondo, contentColor = tinta, shape = RoundedCornerShape(50)) {
        Row(Modifier.padding(horizontal = 8.dp, vertical = 3.dp), verticalAlignment = Alignment.CenterVertically) {
            if (ic != null) { Icon(ic, null, Modifier.size(14.dp)); Spacer(Modifier.width(4.dp)) }
            Text(txt, style = MaterialTheme.typography.labelMedium, maxLines = 1)
        }
    }
}

/** Vehículo del custodio: placa, moto o carro y si va armado. */
@OptIn(ExperimentalLayoutApi::class)
@Composable
fun VehiculoCustodio(placa: String, tipo: String, armado: Boolean?) {
    if (placa.isBlank() && tipo.isBlank() && armado == null) return
    FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalArrangement = Arrangement.spacedBy(4.dp), itemVerticalAlignment = Alignment.CenterVertically) {
        Placa(placa)
        if (tipo.isNotBlank()) Etiqueta(if (tipo == "carro") Icons.Rounded.DirectionsCar else Icons.Rounded.TwoWheeler, stringResource(if (tipo == "carro") R.string.carro else R.string.moto))
        when (armado) {
            true -> Etiqueta(Icons.Rounded.Shield, stringResource(R.string.armado), MaterialTheme.colorScheme.errorContainer, MaterialTheme.colorScheme.onErrorContainer)
            false -> Etiqueta(null, stringResource(R.string.no_armado))
            null -> {}
        }
    }
}

/** El camión del servicio resaltado: ícono grande en forma expresiva, placa como placa, marca y carga. */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun TarjetaCamion(placa: String, marca: String, carga: String) {
    if (placa.isBlank() && marca.isBlank()) return
    Card(shape = MaterialTheme.shapes.extraLarge, colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.tertiaryContainer, contentColor = MaterialTheme.colorScheme.onTertiaryContainer), modifier = Modifier.fillMaxWidth().aparecer(3)) {
        Row(Modifier.padding(horizontal = 16.dp, vertical = 14.dp), verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.size(58.dp).background(MaterialTheme.colorScheme.onTertiaryContainer, MaterialShapes.Cookie7Sided.toShape()), contentAlignment = Alignment.Center) {
                Icon(Icons.Rounded.LocalShipping, null, tint = MaterialTheme.colorScheme.tertiaryContainer, modifier = Modifier.size(30.dp))
            }
            Spacer(Modifier.width(14.dp))
            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                Text(stringResource(R.string.camion), style = MaterialTheme.typography.labelLarge)
                Placa(placa, grande = true)
                if (marca.isNotBlank()) Text(marca, style = MaterialTheme.typography.titleMediumEmphasized, maxLines = 1, overflow = TextOverflow.Ellipsis)
                if (carga.isNotBlank()) Text(stringResource(R.string.carga) + ": " + carga, style = MaterialTheme.typography.bodyMedium, maxLines = 2, overflow = TextOverflow.Ellipsis)
            }
        }
    }
}

/** Salida y entrega con sus íconos, unidas por la línea del recorrido. Cada punto se toca para navegar hasta él. */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun TarjetaRecorrido(salida: String, entrega: String, navSalida: () -> Unit, navEntrega: () -> Unit) {
    if (salida.isBlank() && entrega.isBlank()) return
    Card(shape = MaterialTheme.shapes.extraLarge, colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceContainerLow), modifier = Modifier.fillMaxWidth().aparecer(4)) {
        Column(Modifier.padding(horizontal = 12.dp, vertical = 10.dp)) {
            Punto(Icons.Rounded.TripOrigin, stringResource(R.string.salida), salida, MaterialTheme.colorScheme.primary, linea = entrega.isNotBlank(), alTocar = navSalida)
            Punto(Icons.Rounded.Flag, stringResource(R.string.entrega), entrega, MaterialTheme.colorScheme.error, linea = false, alTocar = navEntrega)
        }
    }
}

@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
private fun Punto(ic: ImageVector, k: String, dir: String, color: Color, linea: Boolean, alTocar: () -> Unit) {
    if (dir.isBlank()) return
    Row(Modifier.fillMaxWidth().height(IntrinsicSize.Min).clickable(onClick = alTocar).padding(4.dp)) {
        Column(horizontalAlignment = Alignment.CenterHorizontally, modifier = Modifier.width(40.dp)) {
            Box(Modifier.size(36.dp).background(color.copy(alpha = .16f), MaterialShapes.Circle.toShape()), contentAlignment = Alignment.Center) { Icon(ic, null, tint = color, modifier = Modifier.size(22.dp)) }
            if (linea) Box(Modifier.width(3.dp).weight(1f).padding(top = 4.dp).background(MaterialTheme.colorScheme.outlineVariant, RoundedCornerShape(2.dp)))
        }
        Spacer(Modifier.width(10.dp))
        Column(Modifier.weight(1f).padding(bottom = if (linea) 14.dp else 0.dp)) {
            Text(k, style = MaterialTheme.typography.labelLarge, color = color)
            Text(dir, style = MaterialTheme.typography.bodyLargeEmphasized, maxLines = 3, overflow = TextOverflow.Ellipsis)
        }
        Icon(Icons.Rounded.Navigation, null, Modifier.padding(start = 6.dp, top = 6.dp).size(20.dp), tint = MaterialTheme.colorScheme.onSurfaceVariant)
    }
}

/**
 * Paradas programadas por la sala como una línea de tiempo: hecha (✓ con horas), en parada, la próxima (con el botón para marcarla)
 * y las pendientes. «Llegué» / «Salí» abren el reporte de parada ya elegido, igual que «Registrar parada» del panel web.
 */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun LineaParadas(P: List<Parada>, enRuta: Boolean, marcar: () -> Unit) {
    if (P.isEmpty()) return
    val ctx = LocalContext.current
    // 1.5.35: la que toca: la activa (aunque esté fuera de orden) o la próxima sin marcar que no quedó atrás
    val prox = P.indexOfFirst { it.llego != null && it.salio == null }.takeIf { it >= 0 } ?: P.indexOfFirst { it.llego == null && !com.custodiapp.campo.data.paradaSaltada(P, it.i) }
    Card(shape = MaterialTheme.shapes.extraLarge, colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceContainerLow), modifier = Modifier.fillMaxWidth().aparecer(5).animateContentSize()) {
        Column(Modifier.padding(horizontal = 14.dp, vertical = 12.dp)) {
            Text(stringResource(R.string.paradas) + " · " + P.count { it.salio != null } + "/" + P.size, style = MaterialTheme.typography.titleMediumEmphasized, color = MaterialTheme.colorScheme.primary)
            Text(stringResource(R.string.paradas_ayuda), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.padding(bottom = 6.dp))
            P.forEachIndexed { i, p ->
                val hecha = p.salio != null; val en = p.llego != null && p.salio == null; val esProx = i == prox
                val (ic, col) = when { hecha -> Icons.Rounded.CheckCircle to MaterialTheme.colorScheme.primary; en -> Icons.Rounded.LocalParking to MaterialTheme.colorScheme.tertiary; else -> Icons.Rounded.RadioButtonUnchecked to MaterialTheme.colorScheme.outline }
                Row(Modifier.fillMaxWidth().height(IntrinsicSize.Min)) {
                    Column(horizontalAlignment = Alignment.CenterHorizontally, modifier = Modifier.width(32.dp)) {
                        Icon(ic, null, tint = col, modifier = Modifier.size(24.dp))
                        if (i < P.lastIndex) Box(Modifier.width(2.dp).weight(1f).background(if (hecha) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.outlineVariant))
                    }
                    Spacer(Modifier.width(8.dp))
                    Column(Modifier.weight(1f).padding(bottom = 10.dp)) {
                        Text(stringResource(R.string.parada_n, p.i + 1, p.nombre), style = if (esProx) MaterialTheme.typography.titleSmallEmphasized else MaterialTheme.typography.bodyLarge, maxLines = 2, overflow = TextOverflow.Ellipsis)
                        val horas = listOfNotNull(p.llego?.let { "🅿 " + fechaHora(it, ctx) }, p.salio?.let { "▶ " + fechaHora(it, ctx) }).joinToString("   ")
                        Text(horas.ifEmpty { stringResource(if (esProx) R.string.parada_proxima else if (com.custodiapp.campo.data.paradaSaltada(P, p.i)) R.string.parada_saltada else R.string.parada_pendiente) }, style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        if (esProx && enRuta) FilledTonalButton(marcar, shapes = ButtonDefaults.shapes(), modifier = Modifier.padding(top = 4.dp).height(40.dp)) {
                            Icon(if (en) Icons.Rounded.PlayArrow else Icons.Rounded.LocalParking, null, Modifier.size(18.dp)); Spacer(Modifier.width(6.dp))
                            Text(stringResource(if (en) R.string.parada_sali else R.string.parada_llegue))
                        }
                    }
                    if (en) Etiqueta(null, stringResource(R.string.parada_en), MaterialTheme.colorScheme.tertiaryContainer, MaterialTheme.colorScheme.onTertiaryContainer)
                }
            }
        }
    }
}

/** Nota de voz del chat: botón de reproducir/pausa y avance ondulado (Material 3 Expressive). Baja el audio la primera vez. */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun NotaVoz(id: String, tinta: Color, ancho: Dp = 220.dp) {
    val ctx = LocalContext.current; val alc = rememberCoroutineScope()
    var mp by remember { mutableStateOf<MediaPlayer?>(null) }; var suena by remember { mutableStateOf(false) }
    var prog by remember { mutableFloatStateOf(0f) }; var dur by remember { mutableStateOf(0) }; var error by remember { mutableStateOf(false) }; var bajando by remember { mutableStateOf(false) }
    DisposableEffect(id) { onDispose { mp?.release(); mp = null } }
    LaunchedEffect(suena) { while (suena) { mp?.let { if (it.duration > 0) prog = it.currentPosition / it.duration.toFloat() }; delay(100) } }
    Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.widthIn(min = 180.dp, max = ancho)) {
        FilledIconButton(onClick = {
            val m = mp
            if (m != null) { if (m.isPlaying) { m.pause(); suena = false } else { m.start(); suena = true }; return@FilledIconButton }
            bajando = true
            alc.launch {
                try {
                    val f = Campo.archivo(id, ctx.cacheDir)
                    mp = MediaPlayer().apply { setDataSource(f.path); prepare(); dur = duration; setOnCompletionListener { suena = false; prog = 0f; it.seekTo(0) }; start() }; suena = true
                } catch (e: Exception) { error = true } finally { bajando = false }
            }
        }, modifier = Modifier.size(40.dp), shapes = androidx.compose.material3.IconButtonDefaults.shapes()) { Icon(if (suena) Icons.Rounded.Pause else Icons.Rounded.PlayArrow, stringResource(R.string.nota_voz)) }
        Spacer(Modifier.width(8.dp))
        Column(Modifier.weight(1f)) {
            if (suena || prog > 0f) LinearWavyProgressIndicator(progress = { prog }, modifier = Modifier.fillMaxWidth(), color = tinta)
            else Box(Modifier.fillMaxWidth().height(4.dp).background(tinta.copy(alpha = .25f), RoundedCornerShape(2.dp))) // quieta hasta que suene (la ondulada se mueve sin fin)
            Text(when { error -> stringResource(R.string.nota_error); bajando -> stringResource(R.string.cargando); dur > 0 -> "%d:%02d".format(dur / 60000, dur / 1000 % 60); else -> "🎤 " + stringResource(R.string.nota_voz) },
                style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
}

/** Grabadora de notas de voz: AAC mono 24 kb/s en MP4 (el servidor lo reconoce como audio/mp4, igual que el de la web en iPhone). */
class Grabadora private constructor(private val r: android.media.MediaRecorder, private val f: java.io.File) {
    fun terminar(): ByteArray? = try { r.stop(); r.release(); f.readBytes().also { f.delete() } } catch (e: Exception) { r.release(); f.delete(); null }
    fun descartar() { try { r.stop() } catch (e: Exception) {}; r.release(); f.delete() }
    companion object {
        fun iniciar(ctx: android.content.Context): Grabadora? = try {
            val f = java.io.File(ctx.cacheDir, "nota_" + System.currentTimeMillis() + ".m4a")
            val r = if (android.os.Build.VERSION.SDK_INT >= 31) android.media.MediaRecorder(ctx) else @Suppress("DEPRECATION") android.media.MediaRecorder()
            r.setAudioSource(android.media.MediaRecorder.AudioSource.MIC); r.setOutputFormat(android.media.MediaRecorder.OutputFormat.MPEG_4)
            r.setAudioEncoder(android.media.MediaRecorder.AudioEncoder.AAC); r.setAudioChannels(1); r.setAudioSamplingRate(22050); r.setAudioEncodingBitRate(24000)
            r.setOutputFile(f.path); r.prepare(); r.start(); Grabadora(r, f)
        } catch (e: Exception) { null }
    }
}

/** 1.3.2: logo (foto del servidor) en una forma redonda; mientras no hay foto, el ícono de respaldo. Se guarda en caché. */
@Composable
fun LogoFoto(id: String, tam: Dp, respaldo: ImageVector, fondo: Color = MaterialTheme.colorScheme.surfaceContainerHighest, tinta: Color = MaterialTheme.colorScheme.onSurfaceVariant) {
    val ctx = LocalContext.current
    var bm by remember(id) { mutableStateOf<android.graphics.Bitmap?>(null) }
    LaunchedEffect(id) { if (id.isNotBlank()) bm = try { val f = Campo.archivo(id, ctx.cacheDir); kotlinx.coroutines.withContext(kotlinx.coroutines.Dispatchers.Default) { android.graphics.BitmapFactory.decodeFile(f.path) } } catch (e: Exception) { null } }
    Box(Modifier.size(tam).background(if (bm != null) Color.White else fondo, androidx.compose.foundation.shape.CircleShape).padding(if (bm != null) tam / 10 else 0.dp), contentAlignment = Alignment.Center) {
        val b = bm
        if (b != null) androidx.compose.foundation.Image(b.asImageBitmap(), null, Modifier.fillMaxWidth().clip(androidx.compose.foundation.shape.CircleShape), contentScale = androidx.compose.ui.layout.ContentScale.Fit)
        else Icon(respaldo, null, Modifier.size(tam * 0.55f), tint = tinta)
    }
}
