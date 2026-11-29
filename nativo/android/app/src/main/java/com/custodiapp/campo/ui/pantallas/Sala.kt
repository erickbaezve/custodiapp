package com.custodiapp.campo.ui.pantallas

import com.custodiapp.campo.data.operador
import com.custodiapp.campo.data.rutaCorta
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
                // 1.3.2: el logo de la empresa (Configuración → marca); sin logo, el ícono de la sala
                if (m.optString("logo").isNotBlank()) com.custodiapp.campo.ui.LogoFoto(m.optString("logo"), 44.dp, Icons.Rounded.HeadsetMic)
                else Box(Modifier.size(40.dp).background(MaterialTheme.colorScheme.onSecondaryContainer, MaterialShapes.Cookie9Sided.toShape()), contentAlignment = Alignment.Center) {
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
                    // 1.9.94 (pedido del dueño): el operador de turno no muestra su teléfono, WhatsApp ni Telegram: para eso están los de la sala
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

/** Chat con la sala (1.5.3: al estilo Telegram): el operador de su servicio con llamada, el servicio fijado arriba, burbujas con hora y palomitas. */
@Composable
fun PantallaChat(e: Estado, volver: () -> Unit) {
    val perfil = e.docs.optJSONObject("perfiles/" + Campo.almacen.uid) ?: org.json.JSONObject()
    val cid = chatId(perfil, Campo.almacen.uid); val ctx = LocalContext.current
    val L = remember(e.docs) { mensajes(e.docs, cid) }
    LaunchedEffect(L.size) { Campo.chatLeido() }
    val s = remember(e.docs) { com.custodiapp.campo.data.misServicios(e.docs, perfil).firstOrNull() }
    val op = s?.operador
    val sala = stringResource(R.string.sala_nombre)
    com.custodiapp.campo.ui.FondoChat {
        Column(Modifier.fillMaxSize()) {
            com.custodiapp.campo.ui.CabeceraChat(stringResource(R.string.chat_sala), op?.first.orEmpty(), volver, op?.second?.takeIf { it.isNotBlank() }?.let { t -> { com.custodiapp.campo.ui.abrirUrl(ctx, "tel:" + t) } })
            if (s != null) com.custodiapp.campo.ui.FijadoServicio(listOf(s.numero, s.rutaCorta(e.docs)).filter { it.isNotBlank() }.joinToString(" · "),
                Campo.almacen.ultimaPos.ifBlank { s.ubicacion }, null, Campo.almacen.ultimaPos.ifBlank { s.d.optString("coords") }.takeIf { it.contains(",") }?.let { c -> { com.custodiapp.campo.ui.abrirUrl(ctx, com.custodiapp.campo.ui.mapaDe(c)) } })
            com.custodiapp.campo.ui.MensajesChat(L, { !it.deSala }, com.custodiapp.campo.data.sinLeerDelOtro(e.docs, cid, false), { m -> if (m.deSala) m.nombre.ifEmpty { sala } else "" },
                stringResource(R.string.chat_vacio), Modifier.weight(1f))
            com.custodiapp.campo.ui.BarraChat({ Campo.enviarChat(it) }) { Campo.enviarNota(it) }
        }
    }
}

/** Historial del servicio: los reportes que la sala ya aprobó y envió («Ver historial» de la web). */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun PantallaHistorial(e: Estado, sid: String, volver: () -> Unit) {
    val d = e.docs.optJSONObject("servicios/$sid"); val s = d?.let { Servicio(sid, it) }; val R0 = reportesDe(e.docs, sid)
    // 1.5.10: la sala corrige un reporte del historial (como «Editar reporte» de la web)
    val sala = Campo.esSala() && Campo.almacen.rol != "visitante"
    val ids = remember(e.docs) { e.docs.keys().asSequence().filter { it.startsWith("servicios/$sid/reportes/") }.associateBy { k -> e.docs.optJSONObject(k)?.optString("t").orEmpty() + "|" + e.docs.optJSONObject(k)?.optString("novedadTipo") } }
    var editando by remember { mutableStateOf<Pair<String, org.json.JSONObject>?>(null) }
    editando?.let { (path, r) -> HojaEditarReporte(r, false, { editando = null }) { c -> Campo.encolarDoc("update", path, c.put("editado", com.custodiapp.campo.data.ahoraIso()).put("editadoPor", Campo.almacen.nombre)); Campo.pronto(); null } }
    Scaffold(topBar = { TopAppBar(title = { Column { Text(stringResource(R.string.historial_titulo), style = MaterialTheme.typography.titleLargeEmphasized); s?.let { Text("${it.origen} → ${it.destino}", style = MaterialTheme.typography.bodySmall) } } },
        navigationIcon = { com.custodiapp.campo.ui.BotonAtras(volver) }) }) { pad ->
        LazyColumn(Modifier.fillMaxSize().padding(pad), contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            if (R0.isEmpty()) item { Text(stringResource(R.string.historial_vacio), color = MaterialTheme.colorScheme.onSurfaceVariant) }
            itemsIndexed(R0) { i, r ->
                ListItem(onClick = { if (sala) ids[r.optString("t") + "|" + r.optString("novedadTipo")]?.let { editando = it to r } }, shapes = ListItemDefaults.segmentedShapes(i, R0.size), colors = coloresSegmento(), contentPadding = PaddingValues(horizontal = 14.dp, vertical = 8.dp),
                    leadingContent = { FormaEstado(r.optString("estado"), 36) },
                    overlineContent = { Text(com.custodiapp.campo.data.fechaHora(r.optString("t"), LocalContext.current) + " · " + nombreEstado(r.optString("estado"))) },
                    supportingContent = {
                        Column {
                            if (r.optString("ubicacion").isNotBlank()) Text(r.optString("ubicacion"))
                            if (r.optString("novedad").isNotBlank()) Text(r.optString("novedad"), maxLines = 3, overflow = TextOverflow.Ellipsis)
                            // 1.5.29: antes decía «Aprobado por» con el nombre de quien envió el reporte
                            r.optString("porNombre").takeIf { it.isNotBlank() }?.let { Text(stringResource(R.string.enviado_por, it), style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant) }
                            r.optString("revisadoNombre").takeIf { it.isNotBlank() }?.let { Text(stringResource(R.string.aprobado_por, it), style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.primary) }
                        }
                    }) { Text(nombreNovedad(r.optString("novedadTipo")), style = MaterialTheme.typography.titleMedium) }
            }
        }
    }
}


