package com.custodiapp.campo.ui

import android.content.Intent
import android.net.Uri
import androidx.compose.animation.core.RepeatMode
import androidx.compose.animation.core.animateFloat
import androidx.compose.animation.core.infiniteRepeatable
import androidx.compose.animation.core.rememberInfiniteTransition
import androidx.compose.animation.core.tween
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.ArrowBack
import androidx.compose.material.icons.automirrored.rounded.Send
import androidx.compose.material.icons.rounded.Call
import androidx.compose.material.icons.rounded.Close
import androidx.compose.material.icons.rounded.Done
import androidx.compose.material.icons.rounded.DoneAll
import androidx.compose.material.icons.rounded.LocalShipping
import androidx.compose.material.icons.rounded.Map
import androidx.compose.material.icons.rounded.Mic
import androidx.compose.material.icons.rounded.Place
import androidx.compose.material3.ExperimentalMaterial3ExpressiveApi
import androidx.compose.material3.FilledIconButton
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.IconButtonDefaults
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextField
import androidx.compose.material3.TextFieldDefaults
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.LinkAnnotation
import androidx.compose.ui.text.SpanStyle
import androidx.compose.ui.text.TextLinkStyles
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.text.style.TextDecoration
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.text.withLink
import androidx.compose.ui.unit.dp
import com.custodiapp.campo.R
import com.custodiapp.campo.data.Mensaje
import com.custodiapp.campo.data.conSeparadores
import com.custodiapp.campo.data.enlacesDe
import java.time.LocalDate
import java.time.format.DateTimeFormatter
import java.time.format.FormatStyle

/**
 * 1.5.3: chat al estilo Telegram para la sala y para el custodio o chofer: fondo con color, cabecera en píldora con foto
 * (iniciales), quién es y qué servicio lleva, llamada; mensaje fijado con el servicio y la última ubicación; separadores
 * de día; burbujas con la hora y las palomitas por dentro; enlaces y coordenadas que se tocan y abren el mapa.
 */
@Composable
fun FondoChat(contenido: @Composable () -> Unit) {
    val c = MaterialTheme.colorScheme
    Box(Modifier.fillMaxSize().background(c.surface).background(Brush.linearGradient(listOf(c.primaryContainer.copy(alpha = .55f), c.tertiaryContainer.copy(alpha = .45f), c.secondaryContainer.copy(alpha = .5f))))) { contenido() }
}

fun iniciales(n: String) = n.split(" ").filter { it.isNotBlank() }.take(2).joinToString("") { it.take(1).uppercase() }.ifEmpty { "?" }
private val COLORES_AVATAR = listOf(Color(0xFF1E88E5), Color(0xFF43A047), Color(0xFFE53935), Color(0xFF8E24AA), Color(0xFFF4511E), Color(0xFF00897B), Color(0xFF3949AB))
fun colorAvatar(n: String) = COLORES_AVATAR[(n.hashCode() and 0x7fffffff) % COLORES_AVATAR.size]

@Composable
fun Avatar(nombre: String, tam: Int = 44) {
    Box(Modifier.size(tam.dp).background(colorAvatar(nombre), CircleShape), contentAlignment = Alignment.Center) {
        Text(iniciales(nombre), color = Color.White, style = if (tam >= 44) MaterialTheme.typography.titleMedium else MaterialTheme.typography.labelLarge)
    }
}

/** Cabecera en píldora: atrás, foto, nombre y subtítulo (qué servicio lleva), y llamar. */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun CabeceraChat(nombre: String, sub: String, volver: () -> Unit, llamar: (() -> Unit)? = null) {
    val fondo = MaterialTheme.colorScheme.surfaceContainerLowest.copy(alpha = .92f)
    Row(Modifier.fillMaxWidth().statusBarsPadding().padding(horizontal = 10.dp, vertical = 8.dp), verticalAlignment = Alignment.CenterVertically) {
        Surface(shape = CircleShape, color = fondo, shadowElevation = 2.dp) { IconButton(volver) { Icon(Icons.AutoMirrored.Rounded.ArrowBack, stringResource(R.string.atras)) } }
        Spacer(Modifier.width(8.dp))
        Surface(shape = RoundedCornerShape(28.dp), color = fondo, shadowElevation = 2.dp, modifier = Modifier.weight(1f)) {
            Row(Modifier.padding(6.dp), verticalAlignment = Alignment.CenterVertically) {
                Avatar(nombre, 40); Spacer(Modifier.width(10.dp))
                Column(Modifier.weight(1f)) {
                    Text(nombre, style = MaterialTheme.typography.titleMediumEmphasized, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    if (sub.isNotBlank()) Text(sub, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant, maxLines = 1, overflow = TextOverflow.Ellipsis)
                }
            }
        }
        if (llamar != null) { Spacer(Modifier.width(8.dp)); Surface(shape = CircleShape, color = fondo, shadowElevation = 2.dp) { IconButton(llamar) { Icon(Icons.Rounded.Call, stringResource(R.string.llamar)) } } }
    }
}

/** Mensaje fijado bajo la cabecera: el servicio que lleva y dónde va (última ubicación); tocar abre el servicio, el botón abre el mapa. */
@Composable
fun FijadoServicio(linea1: String, linea2: String, alTocar: (() -> Unit)?, mapa: (() -> Unit)?) {
    Surface(color = MaterialTheme.colorScheme.surfaceContainerLowest.copy(alpha = .94f), shape = RoundedCornerShape(18.dp), shadowElevation = 1.dp,
        modifier = Modifier.fillMaxWidth().padding(horizontal = 10.dp).let { if (alTocar != null) it.clickable(onClick = alTocar) else it }) {
        Row(Modifier.padding(horizontal = 12.dp, vertical = 8.dp), verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.width(3.dp).height(38.dp).background(MaterialTheme.colorScheme.primary, RoundedCornerShape(2.dp))); Spacer(Modifier.width(10.dp))
            Column(Modifier.weight(1f)) {
                Row(verticalAlignment = Alignment.CenterVertically) { Icon(Icons.Rounded.LocalShipping, null, Modifier.size(16.dp), tint = MaterialTheme.colorScheme.primary); Spacer(Modifier.width(6.dp))
                    Text(linea1, style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.primary, maxLines = 1, overflow = TextOverflow.Ellipsis) }
                if (linea2.isNotBlank()) Row(verticalAlignment = Alignment.CenterVertically) { Icon(Icons.Rounded.Place, null, Modifier.size(16.dp), tint = Tono.rojo); Spacer(Modifier.width(6.dp))
                    Text(linea2, style = MaterialTheme.typography.bodySmall, maxLines = 2, overflow = TextOverflow.Ellipsis) }
            }
            if (mapa != null) FilledIconButton(mapa, modifier = Modifier.size(40.dp), colors = IconButtonDefaults.filledIconButtonColors(containerColor = Tono.naranja, contentColor = Color.White)) { Icon(Icons.Rounded.Map, stringResource(R.string.ver_en_mapa), Modifier.size(20.dp)) }
        }
    }
}

fun abrirUrl(ctx: android.content.Context, url: String) { try { ctx.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(url))) } catch (x: Exception) {} }
fun mapaDe(coords: String) = "https://www.google.com/maps/search/?api=1&query=" + coords.replace(" ", "")

@Composable
private fun SeparadorDia(d: LocalDate) {
    val hoy = LocalDate.now()
    val t = when (d) { hoy -> stringResource(R.string.hoy); hoy.minusDays(1) -> stringResource(R.string.ayer)
        else -> d.format(if (d.year == hoy.year) DateTimeFormatter.ofPattern("d MMMM") else DateTimeFormatter.ofLocalizedDate(FormatStyle.LONG)) }
    Box(Modifier.fillMaxWidth().padding(vertical = 6.dp), contentAlignment = Alignment.Center) {
        Surface(shape = CircleShape, color = MaterialTheme.colorScheme.primary.copy(alpha = .75f)) { Text(t, Modifier.padding(horizontal = 12.dp, vertical = 4.dp), color = MaterialTheme.colorScheme.onPrimary, style = MaterialTheme.typography.labelLarge) }
    }
}

private fun hora(t: String): String = try { java.time.Instant.parse(t).atZone(java.time.ZoneId.systemDefault()).toLocalTime().format(DateTimeFormatter.ofLocalizedTime(FormatStyle.SHORT)) } catch (x: Exception) { "" }

/**
 * Lista de mensajes. propio(m) dice si el mensaje es mío (va a la derecha); sinLeer = cuántos de mis últimos mensajes no ha leído el otro (✓ en vez de ✓✓);
 * nombreDe(m) = el nombre a mostrar sobre la burbuja (los de otros operadores, en la sala).
 */
@Composable
fun MensajesChat(M: List<Mensaje>, propio: (Mensaje) -> Boolean, sinLeer: Int, nombreDe: (Mensaje) -> String, vacio: String, modifier: Modifier = Modifier) {
    val lista = rememberLazyListState(); val ctx = LocalContext.current
    LaunchedEffect(M.size) { if (M.isNotEmpty()) lista.animateScrollToItem(M.size - 1) }
    val mios = M.filter(propio); val noLeidos = mios.takeLast(sinLeer).map { it.id }.toSet()
    val S = remember(M) { conSeparadores(M) }
    LazyColumn(modifier.fillMaxWidth(), state = lista, contentPadding = PaddingValues(10.dp, 8.dp, 10.dp, 8.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
        if (M.isEmpty()) item { Box(Modifier.fillMaxWidth().padding(top = 48.dp), contentAlignment = Alignment.Center) {
            Surface(shape = RoundedCornerShape(18.dp), color = MaterialTheme.colorScheme.primary.copy(alpha = .7f)) { Text(vacio, Modifier.padding(16.dp), color = MaterialTheme.colorScheme.onPrimary) } } }
        items(S, key = { it.second.id }) { (sep, m) ->
            Column {
                sep?.let { SeparadorDia(it) }
                Burbuja(m, propio(m), m.id !in noLeidos, nombreDe(m)) { abrirUrl(ctx, it) }
            }
        }
    }
}

@Composable
private fun Burbuja(m: Mensaje, mio: Boolean, leido: Boolean, nombre: String, abrir: (String) -> Unit) {
    val c = MaterialTheme.colorScheme
    val fondo = if (mio) c.primaryContainer else c.surfaceContainerLowest; val tinta = if (mio) c.onPrimaryContainer else c.onSurface
    val enlace = TextLinkStyles(SpanStyle(color = if (mio) c.primary else Tono.azul, textDecoration = TextDecoration.Underline))
    Row(Modifier.fillMaxWidth(), horizontalArrangement = if (mio) Arrangement.End else Arrangement.Start) {
        Surface(color = fondo, contentColor = tinta, shadowElevation = 1.dp, shape = RoundedCornerShape(18.dp, 18.dp, if (mio) 4.dp else 18.dp, if (mio) 18.dp else 4.dp), modifier = Modifier.widthIn(min = 90.dp, max = 310.dp)) {
            Column(Modifier.padding(start = 12.dp, end = 10.dp, top = 7.dp, bottom = 5.dp)) {
                if (nombre.isNotBlank()) Text(nombre, style = MaterialTheme.typography.labelLarge, color = colorAvatar(nombre))
                if (m.audio.isNotEmpty()) NotaVoz(m.audio, c.primary)
                if (m.texto.isNotEmpty()) {
                    val L = enlacesDe(m.texto)
                    val t = buildAnnotatedString {
                        var i = 0
                        L.forEach { (a, b, url) -> if (a >= i) { append(m.texto.substring(i, a)); withLink(LinkAnnotation.Url(url, enlace) { abrir(url) }) { append(m.texto.substring(a, b)) }; i = b } }
                        append(m.texto.substring(i))
                    }
                    Text(t, style = MaterialTheme.typography.bodyLarge)
                }
                Row(Modifier.align(Alignment.End), verticalAlignment = Alignment.CenterVertically) {
                    Text(hora(m.t), style = MaterialTheme.typography.labelSmall, color = tinta.copy(alpha = .65f))
                    if (mio) { Spacer(Modifier.width(3.dp)); Icon(if (leido) Icons.Rounded.DoneAll else Icons.Rounded.Done, stringResource(if (leido) R.string.chat_leido else R.string.chat_entregado), Modifier.size(16.dp), tint = if (leido) Tono.azul else tinta.copy(alpha = .65f)) }
                }
            }
        }
    }
}

/**
 * Barra de escribir en píldora (como Telegram): con texto, «Enviar»; vacía, el micrófono para una nota de voz.
 * Al grabar se ve el tiempo con un punto rojo que late; tocar de nuevo la envía y la ✕ la descarta.
 */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun BarraChat(enviarTexto: (String) -> Unit, enviarNota: (ByteArray) -> Unit) {
    val ctx = LocalContext.current; var txt by remember { mutableStateOf("") }
    var grab by remember { mutableStateOf<Grabadora?>(null) }; var seg by remember { mutableStateOf(0) }
    val sinPermiso = stringResource(R.string.nota_permiso)
    val pedir = androidx.activity.compose.rememberLauncherForActivityResult(androidx.activity.result.contract.ActivityResultContracts.RequestPermission()) { ok ->
        if (ok) grab = Grabadora.iniciar(ctx) else android.widget.Toast.makeText(ctx, sinPermiso, android.widget.Toast.LENGTH_LONG).show() }
    LaunchedEffect(grab) { seg = 0; while (grab != null) { kotlinx.coroutines.delay(1000); seg++; if (seg >= 180) { grab?.terminar()?.let(enviarNota); grab = null } } }
    DisposableEffect(Unit) { onDispose { grab?.descartar() } }
    Row(Modifier.fillMaxWidth().navigationBarsPadding().imePadding().padding(horizontal = 8.dp, vertical = 6.dp), verticalAlignment = Alignment.Bottom) {
        Surface(shape = RoundedCornerShape(26.dp), color = MaterialTheme.colorScheme.surfaceContainerLowest, shadowElevation = 2.dp, modifier = Modifier.weight(1f)) {
            if (grab != null) Row(Modifier.height(52.dp).padding(horizontal = 6.dp), verticalAlignment = Alignment.CenterVertically) {
                IconButton({ grab?.descartar(); grab = null }) { Icon(Icons.Rounded.Close, stringResource(R.string.nota_cancelar)) }
                val pulso by rememberInfiniteTransition(label = "rec").animateFloat(1f, if (Movimiento.continuo) .3f else 1f, infiniteRepeatable(tween(700), RepeatMode.Reverse), label = "p")
                Box(Modifier.size(12.dp).background(MaterialTheme.colorScheme.error.copy(alpha = pulso), CircleShape)); Spacer(Modifier.width(8.dp))
                Text("%d:%02d · ".format(seg / 60, seg % 60) + stringResource(R.string.nota_grabando), style = MaterialTheme.typography.bodyLarge)
            } else TextField(txt, { txt = it }, placeholder = { Text(stringResource(R.string.chat_mensaje)) }, maxLines = 5, modifier = Modifier.fillMaxWidth(),
                colors = TextFieldDefaults.colors(focusedContainerColor = Color.Transparent, unfocusedContainerColor = Color.Transparent, focusedIndicatorColor = Color.Transparent, unfocusedIndicatorColor = Color.Transparent))
        }
        Spacer(Modifier.width(6.dp))
        val (fB, eB) = rememberRebote()
        val azul = IconButtonDefaults.filledIconButtonColors(containerColor = Tono.azul, contentColor = Color.White)
        when {
            grab != null -> FilledIconButton({ grab?.terminar()?.let(enviarNota); grab = null }, modifier = Modifier.size(52.dp).then(eB), interactionSource = fB, shapes = IconButtonDefaults.shapes(),
                colors = IconButtonDefaults.filledIconButtonColors(containerColor = MaterialTheme.colorScheme.error)) { Icon(Icons.AutoMirrored.Rounded.Send, stringResource(R.string.chat_enviar)) }
            txt.isNotBlank() -> FilledIconButton({ enviarTexto(txt); txt = "" }, modifier = Modifier.size(52.dp).then(eB), interactionSource = fB, shapes = IconButtonDefaults.shapes(), colors = azul) { Icon(Icons.AutoMirrored.Rounded.Send, stringResource(R.string.chat_enviar)) }
            else -> FilledIconButton({
                if (androidx.core.content.ContextCompat.checkSelfPermission(ctx, android.Manifest.permission.RECORD_AUDIO) == android.content.pm.PackageManager.PERMISSION_GRANTED) grab = Grabadora.iniciar(ctx)
                else pedir.launch(android.Manifest.permission.RECORD_AUDIO)
            }, modifier = Modifier.size(52.dp).then(eB), interactionSource = fB, shapes = IconButtonDefaults.shapes(), colors = azul) { Icon(Icons.Rounded.Mic, stringResource(R.string.nota_voz)) }
        }
    }
}
