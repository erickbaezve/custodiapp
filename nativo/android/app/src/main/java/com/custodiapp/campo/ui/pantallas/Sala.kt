package com.custodiapp.campo.ui.pantallas

import android.content.Context
import android.content.Intent
import android.net.Uri
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.ArrowBack
import androidx.compose.material.icons.automirrored.rounded.Send
import androidx.compose.material.icons.rounded.Call
import androidx.compose.material.icons.rounded.Chat
import androidx.compose.material.icons.rounded.Close
import androidx.compose.material.icons.rounded.Mic
import androidx.compose.material.icons.rounded.HeadsetMic
import androidx.compose.material3.Badge
import androidx.compose.material3.BadgedBox
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ExperimentalMaterial3ExpressiveApi
import androidx.compose.material3.FilledIconButton
import androidx.compose.material3.FilledTonalButton
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.ListItem
import androidx.compose.material3.ListItemDefaults
import androidx.compose.material3.MaterialShapes
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TopAppBar
import androidx.compose.material3.toShape
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.animation.core.animateFloat
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.custodiapp.campo.R
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.Estado
import com.custodiapp.campo.data.Servicio
import com.custodiapp.campo.data.chatId
import com.custodiapp.campo.data.mensajes
import com.custodiapp.campo.data.noLeidos
import com.custodiapp.campo.data.reportesDe
import com.custodiapp.campo.ui.FormaEstado
import com.custodiapp.campo.ui.coloresSegmento
import com.custodiapp.campo.ui.nombreEstado
import com.custodiapp.campo.ui.nombreNovedad

fun soloDigitos(t: String) = t.filter { it.isDigit() }
fun llamar(ctx: Context, tel: String) { if (tel.isNotBlank()) ctx.startActivity(Intent(Intent.ACTION_DIAL, Uri.parse("tel:" + tel.filter { it.isDigit() || it == '+' }))) }
fun whatsapp(ctx: Context, tel: String, msg: String = "") { val n = soloDigitos(tel); if (n.isNotEmpty()) ctx.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse("https://wa.me/$n" + if (msg.isNotEmpty()) "?text=" + Uri.encode(msg) else ""))) }
fun abrir(ctx: Context, url: String) { if (url.isNotBlank()) ctx.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(url))) }

/** Tarjeta de la sala de control (como «salaCard» de la web): nombre, teléfono, Llamar, WhatsApp, Chat con la sala y el operador de turno. */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun TarjetaSala(e: Estado, operador: Pair<String, String>?, abrirChat: () -> Unit) {
    val m = e.docs.optJSONObject("config/general")?.optJSONObject("marca") ?: Campo.marca(); val ctx = LocalContext.current
    val tel = m.optString("tel"); val wa = m.optString("wa").ifEmpty { tel }
    val cid = chatId(e.docs.optJSONObject("perfiles/" + Campo.almacen.uid) ?: org.json.JSONObject(), Campo.almacen.uid); val nl = noLeidos(e.docs, cid)
    val nombreYo = (e.docs.optJSONObject("perfiles/" + Campo.almacen.uid)?.optString("nombre")).orEmpty()
    Card(shape = MaterialTheme.shapes.extraLarge, colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.secondaryContainer), modifier = Modifier.fillMaxWidth()) {
        Column(Modifier.padding(horizontal = 16.dp, vertical = 12.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Box(Modifier.size(40.dp).background(MaterialTheme.colorScheme.onSecondaryContainer, MaterialShapes.Cookie9Sided.toShape()), contentAlignment = Alignment.Center) {
                    Icon(Icons.Rounded.HeadsetMic, null, tint = MaterialTheme.colorScheme.secondaryContainer, modifier = Modifier.size(22.dp))
                }
                Spacer(Modifier.width(10.dp))
                Column(Modifier.weight(1f)) {
                    Text(stringResource(R.string.sala_titulo), style = MaterialTheme.typography.labelMedium)
                    Text(m.optString("nombre").ifEmpty { stringResource(R.string.sala_nombre) }, style = MaterialTheme.typography.titleMediumEmphasized, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    if (tel.isNotBlank()) Text(tel, style = MaterialTheme.typography.bodySmall)
                }
            }
            operador?.let { (n, t) ->
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(stringResource(R.string.operador_turno) + ": ", style = MaterialTheme.typography.bodyMedium)
                    Text(n, style = MaterialTheme.typography.bodyMediumEmphasized, modifier = Modifier.weight(1f), maxLines = 1, overflow = TextOverflow.Ellipsis)
                    // un solo botón de llamar para el operador (los de WhatsApp y Telegram ya están en la fila de la sala)
                    if (t.isNotBlank()) androidx.compose.material3.FilledTonalIconButton({ llamar(ctx, t) }, modifier = Modifier.size(36.dp), shapes = androidx.compose.material3.IconButtonDefaults.shapes()) { Icon(Icons.Rounded.Call, stringResource(R.string.llamar), Modifier.size(18.dp)) }
                }
            }
            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                com.custodiapp.campo.ui.BotonesContacto(tel, wa, m.optString("telegram"), "Sala de control: reporte del custodio $nombreYo.")
                Button(abrirChat, shapes = ButtonDefaults.shapes(), modifier = Modifier.weight(1f).height(44.dp), contentPadding = PaddingValues(horizontal = 10.dp)) {
                    BadgedBox(badge = { if (nl > 0) Badge { Text("$nl") } }) { Icon(Icons.Rounded.Chat, null, Modifier.size(18.dp)) }
                    Text(" " + stringResource(R.string.chat_sala), maxLines = 1, overflow = TextOverflow.Ellipsis)
                }
            }
        }
    }
}

/** Chat con la sala: mensajes propios a la derecha, los de la sala a la izquierda con el nombre del operador. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun PantallaChat(e: Estado, volver: () -> Unit) {
    val cid = chatId(e.docs.optJSONObject("perfiles/" + Campo.almacen.uid) ?: org.json.JSONObject(), Campo.almacen.uid)
    val L = mensajes(e.docs, cid); var txt by remember { mutableStateOf("") }; val lista = rememberLazyListState(); val ctx = LocalContext.current
    LaunchedEffect(L.size) { if (L.isNotEmpty()) lista.animateScrollToItem(L.lastIndex); Campo.chatLeido() }
    Scaffold(topBar = { TopAppBar(title = { Text(stringResource(R.string.chat_sala), style = MaterialTheme.typography.titleLargeEmphasized) }, navigationIcon = { IconButton(volver) { Icon(Icons.AutoMirrored.Rounded.ArrowBack, stringResource(R.string.atras)) } }) }) { pad ->
        Column(Modifier.fillMaxSize().padding(pad).imePadding()) {
            LazyColumn(Modifier.weight(1f).fillMaxWidth(), state = lista, contentPadding = PaddingValues(12.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                if (L.isEmpty()) item { Text(stringResource(R.string.chat_vacio), Modifier.padding(16.dp), color = MaterialTheme.colorScheme.onSurfaceVariant) }
                items(L, key = { it.id }) { m ->
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = if (m.deSala) Arrangement.Start else Arrangement.End) {
                        Surface(color = if (m.deSala) MaterialTheme.colorScheme.surfaceContainerHigh else MaterialTheme.colorScheme.primaryContainer,
                            shape = RoundedCornerShape(20.dp, 20.dp, if (m.deSala) 20.dp else 6.dp, if (m.deSala) 6.dp else 20.dp), modifier = Modifier.widthIn(max = 300.dp)) {
                            Column(Modifier.padding(horizontal = 12.dp, vertical = 8.dp)) {
                                Text(if (m.deSala) m.nombre.ifEmpty { stringResource(R.string.sala_nombre) } else stringResource(R.string.chat_usted), style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.primary)
                                if (m.audio.isNotEmpty()) com.custodiapp.campo.ui.NotaVoz(m.audio, MaterialTheme.colorScheme.primary)
                                if (m.texto.isNotEmpty()) Text(m.texto, style = MaterialTheme.typography.bodyLarge)
                                Text(com.custodiapp.campo.data.fechaHora(m.t, ctx), style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                            }
                        }
                    }
                }
            }
            BarraEscribir(txt, { txt = it }) { Campo.enviarChat(txt); txt = "" }
        }
    }
}

/** Historial del servicio: los reportes que la sala ya aprobó y envió («Ver historial» de la web). */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun PantallaHistorial(e: Estado, sid: String, volver: () -> Unit) {
    val d = e.docs.optJSONObject("servicios/$sid"); val s = d?.let { Servicio(sid, it) }; val R0 = reportesDe(e.docs, sid)
    Scaffold(topBar = { TopAppBar(title = { Column { Text(stringResource(R.string.historial_titulo), style = MaterialTheme.typography.titleLargeEmphasized); s?.let { Text("${it.origen} → ${it.destino}", style = MaterialTheme.typography.bodySmall) } } },
        navigationIcon = { IconButton(volver) { Icon(Icons.AutoMirrored.Rounded.ArrowBack, stringResource(R.string.atras)) } }) }) { pad ->
        LazyColumn(Modifier.fillMaxSize().padding(pad), contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            if (R0.isEmpty()) item { Text(stringResource(R.string.historial_vacio), color = MaterialTheme.colorScheme.onSurfaceVariant) }
            itemsIndexed(R0) { i, r ->
                ListItem(onClick = {}, shapes = ListItemDefaults.segmentedShapes(i, R0.size), colors = coloresSegmento(), contentPadding = PaddingValues(horizontal = 14.dp, vertical = 8.dp),
                    leadingContent = { FormaEstado(r.optString("estado"), 36) },
                    overlineContent = { Text(com.custodiapp.campo.data.fechaHora(r.optString("t"), LocalContext.current) + " · " + nombreEstado(r.optString("estado"))) },
                    supportingContent = {
                        Column {
                            if (r.optString("ubicacion").isNotBlank()) Text(r.optString("ubicacion"))
                            if (r.optString("novedad").isNotBlank()) Text(r.optString("novedad"), maxLines = 3, overflow = TextOverflow.Ellipsis)
                            val por = r.optString("revisadoNombre").ifEmpty { r.optString("porNombre") }
                            if (por.isNotBlank()) Text(stringResource(R.string.aprobado_por, por), style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.primary)
                        }
                    }) { Text(nombreNovedad(r.optString("novedadTipo")), style = MaterialTheme.typography.titleMedium) }
            }
        }
    }
}

/**
 * Barra de escribir del chat: con texto, «Enviar»; vacía, el micrófono para una nota de voz (como la web).
 * Al grabar se ve el tiempo con un punto rojo que late; tocar de nuevo la envía y la ✕ la descarta.
 */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
private fun BarraEscribir(txt: String, cambiar: (String) -> Unit, enviar: () -> Unit) {
    val ctx = LocalContext.current; var grab by remember { mutableStateOf<com.custodiapp.campo.ui.Grabadora?>(null) }; var seg by remember { mutableStateOf(0) }
    val sinPermiso = stringResource(R.string.nota_permiso)
    val pedir = androidx.activity.compose.rememberLauncherForActivityResult(androidx.activity.result.contract.ActivityResultContracts.RequestPermission()) { ok ->
        if (ok) grab = com.custodiapp.campo.ui.Grabadora.iniciar(ctx) else android.widget.Toast.makeText(ctx, sinPermiso, android.widget.Toast.LENGTH_LONG).show() }
    LaunchedEffect(grab) { seg = 0; while (grab != null) { kotlinx.coroutines.delay(1000); seg++; if (seg >= 180) { grab?.terminar()?.let { Campo.enviarNota(it) }; grab = null } } }
    androidx.compose.runtime.DisposableEffect(Unit) { onDispose { grab?.descartar() } }
    Row(Modifier.fillMaxWidth().padding(8.dp), verticalAlignment = Alignment.CenterVertically) {
        if (grab != null) {
            IconButton({ grab?.descartar(); grab = null }) { Icon(androidx.compose.material.icons.Icons.Rounded.Close, stringResource(R.string.nota_cancelar)) }
            val pulso by androidx.compose.animation.core.rememberInfiniteTransition(label = "rec").animateFloat(1f, if (com.custodiapp.campo.ui.Movimiento.continuo) .3f else 1f, androidx.compose.animation.core.infiniteRepeatable(androidx.compose.animation.core.tween(700), androidx.compose.animation.core.RepeatMode.Reverse), label = "p")
            Box(Modifier.size(12.dp).background(MaterialTheme.colorScheme.error.copy(alpha = pulso), androidx.compose.foundation.shape.CircleShape))
            Spacer(Modifier.width(8.dp))
            Text("%d:%02d · ".format(seg / 60, seg % 60) + stringResource(R.string.nota_grabando), Modifier.weight(1f), style = MaterialTheme.typography.bodyLarge)
        } else {
            OutlinedTextField(txt, cambiar, placeholder = { Text(stringResource(R.string.chat_escribir)) }, modifier = Modifier.weight(1f), shape = MaterialTheme.shapes.extraLarge, maxLines = 4)
        }
        Spacer(Modifier.width(6.dp))
        val (fB, eB) = com.custodiapp.campo.ui.rememberRebote()
        when {
            grab != null -> FilledIconButton({ grab?.terminar()?.let { Campo.enviarNota(it) }; grab = null }, modifier = Modifier.size(52.dp).then(eB), interactionSource = fB, shapes = androidx.compose.material3.IconButtonDefaults.shapes(),
                colors = androidx.compose.material3.IconButtonDefaults.filledIconButtonColors(containerColor = MaterialTheme.colorScheme.error)) { Icon(Icons.AutoMirrored.Rounded.Send, stringResource(R.string.chat_enviar)) }
            txt.isNotBlank() -> FilledIconButton(enviar, modifier = Modifier.size(52.dp).then(eB), interactionSource = fB, shapes = androidx.compose.material3.IconButtonDefaults.shapes()) { Icon(Icons.AutoMirrored.Rounded.Send, stringResource(R.string.chat_enviar)) }
            else -> FilledIconButton({
                if (androidx.core.content.ContextCompat.checkSelfPermission(ctx, android.Manifest.permission.RECORD_AUDIO) == android.content.pm.PackageManager.PERMISSION_GRANTED) grab = com.custodiapp.campo.ui.Grabadora.iniciar(ctx)
                else pedir.launch(android.Manifest.permission.RECORD_AUDIO)
            }, modifier = Modifier.size(52.dp).then(eB), interactionSource = fB, shapes = androidx.compose.material3.IconButtonDefaults.shapes()) { Icon(androidx.compose.material.icons.Icons.Rounded.Mic, stringResource(R.string.nota_voz)) }
        }
    }
}
