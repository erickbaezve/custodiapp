package com.custodiapp.campo.ui.pantallas

import com.custodiapp.campo.data.avisos
import android.content.ClipData
import android.content.ClipboardManager
import android.content.Context
import android.content.Intent
import android.net.Uri
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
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
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.Send
import androidx.compose.material.icons.rounded.Add
import androidx.compose.material.icons.rounded.Check
import androidx.compose.material.icons.rounded.Close
import androidx.compose.material.icons.rounded.ContentCopy
import androidx.compose.material.icons.rounded.Delete
import androidx.compose.material.icons.rounded.Download
import androidx.compose.material.icons.rounded.TaskAlt
import androidx.compose.material.icons.rounded.Edit
import androidx.compose.material.icons.rounded.Email
import androidx.compose.material.icons.rounded.Search
import androidx.compose.material.icons.rounded.Business
import androidx.compose.material.icons.rounded.QrCode
import androidx.compose.material.icons.rounded.Route
import androidx.compose.material.icons.rounded.TripOrigin
import androidx.compose.material.icons.rounded.Flag
import androidx.compose.material.icons.rounded.Schedule
import androidx.compose.material.icons.rounded.CalendarMonth
import androidx.compose.material.icons.rounded.Groups
import androidx.compose.material.icons.rounded.LocalShipping
import androidx.compose.material.icons.rounded.Shield
import androidx.compose.material.icons.rounded.Badge
import androidx.compose.material.icons.rounded.Inventory2
import androidx.compose.material.icons.rounded.Lock
import androidx.compose.material.icons.rounded.Share
import androidx.compose.material.icons.rounded.Warning
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.AssistChip
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Checkbox
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ExperimentalMaterial3ExpressiveApi
import androidx.compose.material3.FilledTonalIconButton
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.IconButtonDefaults
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.SegmentedButton
import androidx.compose.material3.SegmentedButtonDefaults
import androidx.compose.material3.SingleChoiceSegmentedButtonRow
import androidx.compose.material3.SnackbarHostState
import androidx.compose.material3.Switch
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBar
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.foundation.background
import androidx.compose.material3.toShape
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.animation.animateContentSize
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.draw.clip
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.material.icons.rounded.Remove
import androidx.compose.material.icons.rounded.Print
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.widthIn
import androidx.compose.material.icons.rounded.KeyboardArrowUp
import androidx.compose.material.icons.rounded.KeyboardArrowDown
import androidx.compose.ui.unit.dp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import com.custodiapp.campo.R
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.Estado
import com.custodiapp.campo.data.Servicio
import com.custodiapp.campo.data.agregarDestinatario
import com.custodiapp.campo.data.correoValido
import com.custodiapp.campo.data.destinatariosServicio
import com.custodiapp.campo.data.destinatariosSugeridos
import com.custodiapp.campo.data.enlaceCumplido
import com.custodiapp.campo.data.enlaceSeguimiento
import com.custodiapp.campo.data.lista
import com.custodiapp.campo.data.tokenPublico
import com.custodiapp.campo.data.serviciosParaAviso
import com.custodiapp.campo.ui.Tono
import kotlinx.coroutines.launch
import org.json.JSONArray
import org.json.JSONObject

/**
 * 1.5.3: lo que la sala hace en el servicio, igual que en el panel web: aviso de vía, editar el servicio, descargar informe,
 * compartir (enlace, correo, WhatsApp, Telegram), contacto para visitantes y destinatarios del servicio.
 */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
internal fun AccionesSalaServicio(e: Estado, s: Servicio, aviso: SnackbarHostState, menu: MenuServicio = remember { MenuServicio() }, volver: () -> Unit = {}) {
    val ctx = LocalContext.current; val alc = rememberCoroutineScope()
    var etiquetas by remember { mutableStateOf(false) }; var avisoVia by remember { mutableStateOf(false) }; var editar by menu.editar; var cierre by menu.cierre; var borrar by menu.borrar
    val enlace = enlaceSeguimiento(Campo.almacen.servidor, s)
    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
        if (s.estado != "entregado") Accion(Icons.Rounded.Warning, stringResource(R.string.aviso_via), color = "detenido") { avisoVia = true }
        // 1.5.24: Editar, Suspender o cancelar y Eliminar van en el menú de tres puntos de arriba
        Accion(Icons.Rounded.Print, stringResource(R.string.imprimir_etiquetas), tono = true) { etiquetas = true }
        // 1.5.35: informe siempre; cumplido al entregar (el enlace se pide al servidor si el servicio aún no tiene)
        if (s.estado == "entregado") Accion(Icons.Rounded.TaskAlt, stringResource(R.string.descargar_cumplido), color = "entrega") { com.custodiapp.campo.ui.abrirDocServicio(ctx, alc, s, "cumplido") }
        Accion(Icons.Rounded.Download, stringResource(R.string.descargar_informe), tono = true) { com.custodiapp.campo.ui.abrirDocServicio(ctx, alc, s, "reporte") }
    }
    if (enlace.isNotEmpty()) Seccion(stringResource(R.string.compartir_servicio)) {
        val txt = s.numero.let { if (it.isBlank()) "" else "$it · " } + s.origen.substringBefore(" (") + " → " + s.destino.substringBefore(" (") + "\n" + enlace
        val copiado = stringResource(R.string.enlace_copiado)
        Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
            FilledTonalIconButton({ copiar(ctx, enlace); alc.launch { aviso.showSnackbar(copiado) } }, shapes = IconButtonDefaults.shapes()) { Icon(Icons.Rounded.ContentCopy, stringResource(R.string.copiar_enlace)) }
            FilledTonalIconButton({ intentar(ctx, Intent(Intent.ACTION_SENDTO, Uri.parse("mailto:")).putExtra(Intent.EXTRA_SUBJECT, s.numero.ifBlank { s.cliente }).putExtra(Intent.EXTRA_TEXT, txt)) }, shapes = IconButtonDefaults.shapes()) { Icon(Icons.Rounded.Email, stringResource(R.string.correo)) }
            FilledTonalIconButton({ intentar(ctx, Intent(Intent.ACTION_VIEW, Uri.parse("https://wa.me/?text=" + Uri.encode(txt)))) }, shapes = IconButtonDefaults.shapes(),
                colors = IconButtonDefaults.filledTonalIconButtonColors(containerColor = Tono.verde, contentColor = Color.White)) { Icon(com.custodiapp.campo.ui.IcoWhatsApp, stringResource(R.string.whatsapp)) }
            FilledTonalIconButton({ intentar(ctx, Intent(Intent.ACTION_VIEW, Uri.parse("https://t.me/share/url?url=" + Uri.encode(enlace) + "&text=" + Uri.encode(txt.substringBefore("\n"))))) }, shapes = IconButtonDefaults.shapes(),
                colors = IconButtonDefaults.filledTonalIconButtonColors(containerColor = Tono.azul, contentColor = Color.White)) { Icon(com.custodiapp.campo.ui.IcoTelegram, stringResource(R.string.telegram)) }
            FilledTonalIconButton({ intentar(ctx, Intent.createChooser(Intent(Intent.ACTION_SEND).setType("text/plain").putExtra(Intent.EXTRA_TEXT, txt), null)) }, shapes = IconButtonDefaults.shapes()) { Icon(Icons.Rounded.Share, stringResource(R.string.mas_opciones)) }
        }
    }
    Seccion {
        val si = s.d.opt("contactoVisitante") != false
        Row(verticalAlignment = Alignment.CenterVertically) {
            Column(Modifier.weight(1f)) {
                Text(stringResource(R.string.contacto_visitantes), style = MaterialTheme.typography.titleSmall)
                Text(stringResource(if (si) R.string.contacto_visitantes_si else R.string.contacto_visitantes_no), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
            Switch(si, { Campo.actualizarServicio(s.id, JSONObject().put("contactoVisitante", it)) })
        }
    }
    Destinatarios(e, s, aviso)
    if (avisoVia) DialogoAviso(e, s, aviso) { avisoVia = false }
    var avisoEd by remember { mutableStateOf<org.json.JSONObject?>(null) }; var avisoQuitar by remember { mutableStateOf<org.json.JSONObject?>(null) }
    avisoEd?.let { a -> DialogoAviso(e, s, aviso, a) { avisoEd = null } }
    avisoQuitar?.let { a -> com.custodiapp.campo.ui.DialogoAncho(onDismissRequest = { avisoQuitar = null }, title = { Text(stringResource(R.string.aviso_quitar_q)) }, text = { Text(a.optString("texto")) },
        confirmButton = { TextButton({ Campo.avisoCambiar(s, a.optString("t"), null); avisoQuitar = null; alc.launch { aviso.showSnackbar(ctx.getString(R.string.aviso_quitado)) } }) { Text(stringResource(R.string.quitar)) } },
        dismissButton = { TextButton({ avisoQuitar = null }) { Text(stringResource(R.string.cancelar)) } }) }
    // 1.5.36 (pedido del dueño): los avisos de vía de la sala se corrigen o se quitan aquí
    val avs = s.avisos()
    if (avs.isNotEmpty()) Column(verticalArrangement = Arrangement.spacedBy(6.dp), modifier = Modifier.padding(top = 6.dp)) { avs.forEach { a -> val crit = a.optString("nivel") == "crit"
        androidx.compose.material3.Card(colors = androidx.compose.material3.CardDefaults.cardColors(containerColor = if (crit) MaterialTheme.colorScheme.errorContainer else MaterialTheme.colorScheme.tertiaryContainer), shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth()) {
            Column(Modifier.padding(12.dp)) {
                Text(stringResource(R.string.aviso_via) + (a.optString("lugar").takeIf { it.isNotBlank() }?.let { " · $it" } ?: ""), style = MaterialTheme.typography.titleSmall)
                Text(a.optString("texto"), style = MaterialTheme.typography.bodyMedium)
                Text(a.optString("por") + " · " + com.custodiapp.campo.data.fechaHora(a.optString("t"), ctx) + (if (a.optString("editado").isNotBlank()) " · " + stringResource(R.string.aviso_editado) else ""), style = MaterialTheme.typography.labelSmall)
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    TextButton({ avisoEd = a }) { Icon(Icons.Rounded.Edit, null, Modifier.size(18.dp)); Spacer(Modifier.width(4.dp)); Text(stringResource(R.string.editar)) }
                    TextButton({ avisoQuitar = a }) { Icon(Icons.Rounded.Delete, null, Modifier.size(18.dp)); Spacer(Modifier.width(4.dp)); Text(stringResource(R.string.quitar)) } }
            } } } }
    if (editar) DialogoNuevoServicio(e, aviso, s) { editar = false }
    if (etiquetas) DialogoEtiquetas(e, s) { etiquetas = false }
    if (borrar) com.custodiapp.campo.ui.DialogoAncho(onDismissRequest = { borrar = false }, icon = { Icon(Icons.Rounded.Delete, null, tint = Tono.rojo) },
        title = { Text(stringResource(R.string.eliminar_servicio)) }, text = { Text(stringResource(R.string.eliminar_servicio_ayuda, s.numero)) },
        dismissButton = { TextButton({ borrar = false }) { Text(stringResource(R.string.cancelar)) } },
        confirmButton = { TextButton({ borrar = false; Campo.eliminarServicio(s.id); volver(); alc.launch { aviso.showSnackbar(ctx.getString(R.string.servicio_eliminado)) } }) { Text(stringResource(R.string.eliminar), color = Tono.rojo) } })
    // 1.5.17: suspender o cancelar: último reporte al cliente con el motivo y pasa al historial
    if (cierre) { var tipo by remember { mutableStateOf("suspendido") }; var motivo by remember { mutableStateOf("") }; var err by remember { mutableStateOf("") }; var ocup by remember { mutableStateOf(false) }
        com.custodiapp.campo.ui.DialogoAncho(onDismissRequest = { if (!ocup) cierre = false }, icon = { Icon(Icons.Rounded.Close, null, tint = Tono.rojo) }, title = { Text(stringResource(R.string.suspender_cancelar)) },
            text = { Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                Text(stringResource(R.string.cierre_ayuda), style = MaterialTheme.typography.bodySmall)
                val T = listOf("suspendido" to R.string.suspendido, "cancelado" to R.string.cancelado)
                SingleChoiceSegmentedButtonRow(Modifier.fillMaxWidth()) { T.forEachIndexed { i, (k, r) -> SegmentedButton(tipo == k, { tipo = k }, SegmentedButtonDefaults.itemShape(i, T.size)) { Text(stringResource(r)) } } }
                OutlinedTextField(motivo, { motivo = it; err = "" }, label = { Text(stringResource(R.string.motivo_campo)) }, minLines = 3, modifier = Modifier.fillMaxWidth())
                if (err.isNotEmpty()) Text(err, color = MaterialTheme.colorScheme.error)
            } },
            confirmButton = { androidx.compose.material3.Button(onClick = { if (motivo.isBlank()) return@Button; ocup = true; alc.launch {
                try { Campo.cerrarServicio(s.id, tipo, motivo.trim()); cierre = false; aviso.showSnackbar(ctx.getString(R.string.servicio_cerrado)) }
                catch (x: com.custodiapp.campo.data.ErrorApi) { err = if (x.sinRed) ctx.getString(R.string.error_red) else x.message.orEmpty() }; ocup = false } },
                enabled = motivo.isNotBlank() && !ocup, colors = ButtonDefaults.buttonColors(containerColor = Tono.rojo, contentColor = Color.White)) { Text(stringResource(R.string.enviar_cerrar)) } },
            dismissButton = { TextButton({ cierre = false }, enabled = !ocup) { Text(stringResource(R.string.cancelar)) } }) }
}

private fun copiar(ctx: Context, t: String) { (ctx.getSystemService(Context.CLIPBOARD_SERVICE) as ClipboardManager).setPrimaryClip(ClipData.newPlainText(ctx.getString(R.string.copiar_enlace), t)) }
private fun intentar(ctx: Context, i: Intent) { try { ctx.startActivity(i) } catch (x: Exception) {} }

/** Destinatarios del servicio: envío activo o pausado, editar, quitar, agregar y agregar desde los registrados (correosCard de la web). */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
private fun Destinatarios(e: Estado, s: Servicio, aviso: SnackbarHostState) {
    val (L, propia) = remember(e.docs, s.d) { destinatariosServicio(e.docs, s) }
    Seccion(stringResource(R.string.destinatarios)) { EditorDestinatarios(e, L, propia) { N -> Campo.actualizarServicio(s.id, JSONObject().put("correos", JSONArray(N.map { JSONObject(it.toString()) }))) } }
}

/** 1.5.22: lista de destinatarios editable (la usa el servicio y el formulario de nuevo servicio). */
@Composable
internal fun EditorDestinatarios(e: Estado, L: List<JSONObject>, propia: Boolean, guardar: (List<JSONObject>) -> Unit) {
    var form by remember { mutableStateOf<Int?>(null) } // -1 = nuevo
    // 1.5.37 (pedido del dueño): si el correo se dio de baja con el enlace del correo, se avisa antes de volver a agregarlo
    var bajas by remember { mutableStateOf<Map<String, JSONObject>>(emptyMap()) }; val alcB = rememberCoroutineScope(); val ctxB = LocalContext.current
    androidx.compose.runtime.LaunchedEffect(Unit) { try { bajas = Campo.bajasCorreo() } catch (x: Exception) {} }
    var pendiente by remember { mutableStateOf<Pair<String, () -> Unit>?>(null) }
    fun conAviso(correo: String, hacer: () -> Unit) { val b = bajas[correo.trim().lowercase()]; if (b == null || b.has("reactivado") && !b.isNull("reactivado")) hacer() else pendiente = correo to hacer }
    pendiente?.let { (c, hacer) -> com.custodiapp.campo.ui.DialogoAncho(onDismissRequest = { pendiente = null }, icon = { Icon(Icons.Rounded.Warning, null, tint = Tono.naranja) },
        title = { Text(stringResource(R.string.baja_titulo)) },
        text = { Text(stringResource(R.string.baja_texto, c, com.custodiapp.campo.data.fechaHora(bajas[c.trim().lowercase()]?.optString("t").orEmpty(), ctxB))) },
        confirmButton = { TextButton({ hacer(); alcB.launch { Campo.reactivarCorreo(c) }; bajas = bajas + (c.trim().lowercase() to JSONObject().put("reactivado", true)); pendiente = null }) { Text(stringResource(R.string.agregar_igual)) } },
        dismissButton = { TextButton({ pendiente = null }) { Text(stringResource(R.string.cancelar)) } }) }
    Text(stringResource(R.string.destinatarios_activos, L.count { it.optBoolean("activo", true) }), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
    if (!propia) Text(stringResource(R.string.destinatarios_generales), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
    if (L.isEmpty()) Text(stringResource(R.string.sin_destinatarios), style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.error)
    L.forEachIndexed { i, c ->
        val act = c.optBoolean("activo", true)
        Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.fillMaxWidth()) {
            Switch(act, { guardar(L.mapIndexed { j, x -> if (j == i) JSONObject(x.toString()).put("activo", it) else x }) }, Modifier.padding(end = 10.dp))
            Column(Modifier.weight(1f)) {
                Text(c.optString("nombre").ifBlank { c.optString("correo") }, style = MaterialTheme.typography.titleSmall, maxLines = 1, overflow = TextOverflow.Ellipsis)
                if (c.optString("nombre").isNotBlank()) Text(c.optString("correo"), style = MaterialTheme.typography.bodySmall, maxLines = 1, overflow = TextOverflow.Ellipsis)
                Text(listOfNotNull(c.optString("telegram").takeIf { it.isNotBlank() }?.let { "Telegram $it" }, c.optString("tel").takeIf { it.isNotBlank() }?.let { "WhatsApp/SMS $it" })
                    .joinToString(" · ").ifBlank { stringResource(if (act) R.string.envio_activo else R.string.envio_pausado) }, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
            IconButton({ form = i }) { Icon(Icons.Rounded.Edit, stringResource(R.string.editar_destinatario)) }
            IconButton({ guardar(L.filterIndexed { j, _ -> j != i }) }) { Icon(Icons.Rounded.Delete, stringResource(R.string.quitar)) }
        }
    }
    androidx.compose.material3.Button({ form = -1 }, shapes = ButtonDefaults.shapes(), modifier = Modifier.fillMaxWidth(),
        colors = ButtonDefaults.buttonColors(containerColor = Tono.morado, contentColor = Color.White)) { Icon(Icons.Rounded.Add, null); Spacer(Modifier.width(8.dp)); Text(stringResource(R.string.agregar_destinatario)) }
    // 1.5.6: buscador de destinatarios registrados (antes salían todos como botones y la pantalla se llenaba)
    val sug = remember(e.docs, L) { destinatariosSugeridos(e.docs, L) }
    if (sug.isNotEmpty()) {
        var q by remember { mutableStateOf("") }
        com.custodiapp.campo.ui.CampoBusqueda(q, { q = it }, stringResource(R.string.buscar_destinatario), Modifier.fillMaxWidth().padding(top = 6.dp))
        val t = q.trim().lowercase()
        if (t.isNotEmpty()) sug.filter { x -> listOf("nombre", "correo", "empresa", "telegram", "tel").any { x.optString(it).lowercase().contains(t) } || lista(x.opt("clientes")).any { it.lowercase().contains(t) } }.take(6).forEach { x ->
            androidx.compose.material3.ListItem(onClick = { conAviso(x.optString("correo")) { agregarDestinatario(e.docs, L, x.optString("correo"), "", "", "")?.let { guardar(it) } }; q = "" },
                leadingContent = { com.custodiapp.campo.ui.Avatar(x.optString("nombre").ifBlank { x.optString("correo") }, 36) },
                supportingContent = { Text(x.optString("correo"), maxLines = 1, overflow = TextOverflow.Ellipsis) },
                trailingContent = { Icon(Icons.Rounded.Add, stringResource(R.string.agregar_destinatario), tint = Tono.morado) }) {
                Text(x.optString("nombre").ifBlank { x.optString("correo") }, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
        }
    }
    form?.let { i ->
        val x = L.getOrNull(i)
        DialogoDestinatario(x, cerrar = { form = null }) { correo, nombre, tg, tel ->
            if (x == null) { val nl = agregarDestinatario(e.docs, L, correo, nombre, tg, tel); if (nl != null) conAviso(correo) { guardar(nl) }; nl != null }
            else { guardar(L.mapIndexed { j, y -> if (j == i) com.custodiapp.campo.data.aServicio(JSONObject(y.toString()).put("nombre", nombre.trim()).put("telegram", tg.trim()).put("tel", tel.trim())).put("activo", y.optBoolean("activo", true)) else y }); true }
        }
    }
}

@Composable
private fun DialogoDestinatario(x: JSONObject?, cerrar: () -> Unit, listo: (String, String, String, String) -> Boolean) {
    var correo by remember { mutableStateOf(x?.optString("correo").orEmpty()) }; var nombre by remember { mutableStateOf(x?.optString("nombre").orEmpty()) }
    var tg by remember { mutableStateOf(x?.optString("telegram").orEmpty()) }; var tel by remember { mutableStateOf(x?.optString("tel").orEmpty()) }
    var error by remember { mutableStateOf("") }
    val eInv = stringResource(R.string.correo_invalido); val eRep = stringResource(R.string.correo_repetido)
    com.custodiapp.campo.ui.DialogoAncho(onDismissRequest = cerrar, title = { Text(stringResource(if (x == null) R.string.agregar_destinatario else R.string.editar_destinatario)) },
        text = { Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            OutlinedTextField(correo, { correo = it; error = "" }, label = { Text(stringResource(R.string.correo)) }, singleLine = true, enabled = x == null, isError = error.isNotEmpty(),
                supportingText = if (error.isNotEmpty()) ({ Text(error) }) else null, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email), modifier = Modifier.fillMaxWidth())
            OutlinedTextField(nombre, { nombre = it }, label = { Text(stringResource(R.string.nombre_opcional)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
            OutlinedTextField(tg, { tg = it }, label = { Text(stringResource(R.string.tg_opcional)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
            OutlinedTextField(tel, { tel = it }, label = { Text(stringResource(R.string.wa_opcional)) }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone), modifier = Modifier.fillMaxWidth())
        } },
        confirmButton = { TextButton({ if (!correoValido(correo)) error = eInv else if (listo(correo, nombre, tg, tel)) cerrar() else error = eRep }) { Text(stringResource(R.string.guardar)) } },
        dismissButton = { TextButton(cerrar) { Text(stringResource(R.string.cancelar)) } })
}

/** Aviso de vía (saveAviso de la web): texto, a la altura de, importancia y, si se quiere, a todos los servicios en curso de la misma ruta. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
internal fun DialogoAviso(e: Estado, s: Servicio, aviso: SnackbarHostState, editar: org.json.JSONObject? = null, cerrar: () -> Unit) {
    val alc = rememberCoroutineScope(); val ctx = LocalContext.current
    var texto by remember { mutableStateOf(editar?.optString("texto").orEmpty()) }; var lugar by remember { mutableStateOf(editar?.optString("lugar").orEmpty()) }; var nivel by remember { mutableStateOf(editar?.optString("nivel")?.ifBlank { null } ?: "prec") }; var todos by remember { mutableStateOf(false) }
    com.custodiapp.campo.ui.DialogoAncho(onDismissRequest = cerrar, icon = { Icon(Icons.Rounded.Warning, null, tint = Tono.naranja) }, title = { Text(stringResource(if (editar != null) R.string.aviso_corregir else R.string.aviso_via)) },
        text = { Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            OutlinedTextField(texto, { texto = it.take(500) }, label = { Text(stringResource(R.string.aviso_texto)) }, placeholder = { Text(stringResource(R.string.aviso_ej)) }, minLines = 3, modifier = Modifier.fillMaxWidth())
            OutlinedTextField(lugar, { lugar = it }, label = { Text(stringResource(R.string.aviso_lugar)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
            Text(stringResource(R.string.importancia), style = MaterialTheme.typography.labelLarge)
            val N = listOf("info" to R.string.nivel_info, "prec" to R.string.nivel_prec, "crit" to R.string.nivel_crit)
            SingleChoiceSegmentedButtonRow(Modifier.fillMaxWidth()) { N.forEachIndexed { i, (k, r) -> SegmentedButton(nivel == k, { nivel = k }, SegmentedButtonDefaults.itemShape(i, N.size)) { Text(stringResource(r), maxLines = 1) } } }
            if (editar == null) Row(verticalAlignment = Alignment.CenterVertically) { Checkbox(todos, { todos = it }); Text(stringResource(R.string.aviso_todos), style = MaterialTheme.typography.bodyMedium) }
        } },
        confirmButton = { if (editar != null) TextButton({ if (texto.isNotBlank()) { Campo.avisoCambiar(s, editar.optString("t"), texto, lugar, nivel); cerrar(); alc.launch { aviso.showSnackbar(ctx.getString(R.string.aviso_corregido)) } } }, enabled = texto.isNotBlank()) { Text(stringResource(R.string.guardar)) }
            else TextButton({ if (texto.isNotBlank()) { val n = Campo.avisoVia(serviciosParaAviso(e.docs, s, todos), texto, lugar, nivel); cerrar(); alc.launch { aviso.showSnackbar(ctx.getString(R.string.aviso_enviado, n)) } } }, enabled = texto.isNotBlank()) { Text(stringResource(R.string.enviar)) } },
        dismissButton = { TextButton(cerrar) { Text(stringResource(R.string.cancelar)) } })
}

/** Editar servicio: guía, cliente, placa, marca, carga, precintos, salida programada y observaciones. La ruta se cambia en la web (mantiene el mapa). */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
private fun DialogoEditarServicio(s: Servicio, aviso: SnackbarHostState, cerrar: () -> Unit) {
    val alc = rememberCoroutineScope(); val ok = stringResource(R.string.servicio_guardado)
    val d = s.d
    var numero by remember { mutableStateOf(d.optString("numero")) }; var cliente by remember { mutableStateOf(d.optString("cliente")) }
    var placa by remember { mutableStateOf(d.optString("placa")) }; var marca by remember { mutableStateOf(d.optString("marca")) }
    var carga by remember { mutableStateOf(d.optString("carga")) }; var precintos by remember { mutableStateOf(lista(d.opt("precintos")).joinToString(", ")) }
    val sp = d.optString("salidaProg")
    var fecha by remember { mutableStateOf(sp.take(10)) }; var hora by remember { mutableStateOf(if (sp.length >= 16) sp.substring(11, 16) else "") }
    var obs by remember { mutableStateOf(d.optString("observaciones")) }
    val fechaOk = fecha.isBlank() || Regex("^\\d{4}-\\d{2}-\\d{2}$").matches(fecha); val horaOk = hora.isBlank() || Regex("^\\d{2}:\\d{2}$").matches(hora)
    fun guardar() {
        val c = JSONObject().put("numero", numero.trim()).put("cliente", cliente.trim()).put("placa", placa.trim().uppercase()).put("marca", marca.trim()).put("carga", carga.trim())
            .put("precintos", JSONArray(lista(precintos))).put("observaciones", obs.trim())
        if (fecha.isNotBlank()) c.put("salidaProg", fecha + "T" + hora.ifBlank { "00:00" })
        Campo.actualizarServicio(s.id, c); cerrar(); alc.launch { aviso.showSnackbar(ok) }
    }
    Dialog(onDismissRequest = cerrar, properties = DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)) {
        Scaffold(topBar = { TopAppBar(title = { Text(stringResource(R.string.editar_servicio)) }, navigationIcon = { IconButton(cerrar) { Icon(Icons.Rounded.Close, stringResource(R.string.cancelar)) } }) },
            floatingActionButton = { androidx.compose.material3.MediumExtendedFloatingActionButton(text = { Text(stringResource(R.string.guardar)) }, icon = { Icon(Icons.Rounded.Check, null) },
                onClick = { if (fechaOk && horaOk) guardar() }, containerColor = Tono.morado, contentColor = Color.White) }) { pad ->
            Column(Modifier.fillMaxSize().padding(pad).verticalScroll(rememberScrollState()).padding(PaddingValues(16.dp, 8.dp, 16.dp, 120.dp)), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                OutlinedTextField(numero, { numero = it }, label = { Text(stringResource(R.string.guia)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(cliente, { cliente = it }, label = { Text(stringResource(R.string.cliente)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    OutlinedTextField(placa, { placa = it }, label = { Text(stringResource(R.string.placa)) }, singleLine = true, modifier = Modifier.weight(1f))
                    OutlinedTextField(marca, { marca = it }, label = { Text(stringResource(R.string.marca_modelo)) }, singleLine = true, modifier = Modifier.weight(1f))
                }
                OutlinedTextField(carga, { carga = it }, label = { Text(stringResource(R.string.carga)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(precintos, { precintos = it }, label = { Text(stringResource(R.string.precintos_coma)) }, modifier = Modifier.fillMaxWidth())
                Text(stringResource(R.string.salida_programada), style = MaterialTheme.typography.labelLarge)
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    OutlinedTextField(fecha, { fecha = it.take(10) }, label = { Text(stringResource(R.string.fecha_aaaa)) }, singleLine = true, isError = !fechaOk, modifier = Modifier.weight(1.3f))
                    OutlinedTextField(hora, { hora = it.take(5) }, label = { Text(stringResource(R.string.hora_hhmm)) }, singleLine = true, isError = !horaOk, modifier = Modifier.weight(1f))
                }
                OutlinedTextField(obs, { obs = it }, label = { Text(stringResource(R.string.observaciones)) }, minLines = 3, modifier = Modifier.fillMaxWidth())
                Text(stringResource(R.string.ruta_en_web), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
        }
    }
}

/** Tarjeta que se toca para elegir un registro (custodio, chofer, camión) en una lista con buscador. Expressive: forma grande, color tonal, avatar. */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
internal fun SelectorRegistro(titulo: String, items: List<Pair<String, String>>, elegido: String?, icono: androidx.compose.ui.graphics.vector.ImageVector = Icons.Rounded.Edit, color: Color = Tono.morado, permitirNinguno: Boolean = true, alElegir: (String?) -> Unit) {
    var abierto by remember { mutableStateOf(false) }; var q by remember { mutableStateOf("") }
    val txt = items.firstOrNull { it.first == elegido }?.second
    androidx.compose.material3.Card(onClick = { abierto = true }, shape = MaterialTheme.shapes.extraLarge, modifier = Modifier.fillMaxWidth(),
        colors = androidx.compose.material3.CardDefaults.cardColors(containerColor = if (txt != null) color.copy(alpha = .14f) else MaterialTheme.colorScheme.surfaceContainerHigh)) {
        Row(Modifier.padding(14.dp), verticalAlignment = Alignment.CenterVertically) {
            if (txt != null) com.custodiapp.campo.ui.Avatar(txt, 44) else androidx.compose.foundation.layout.Box(Modifier.size(44.dp).background(color.copy(alpha = .18f), androidx.compose.foundation.shape.CircleShape), contentAlignment = Alignment.Center) { Icon(icono, null, tint = color) }
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(titulo, style = MaterialTheme.typography.labelLarge, color = color)
                Text(txt ?: stringResource(R.string.elegir), style = MaterialTheme.typography.titleMediumEmphasized, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
            Icon(if (txt != null) Icons.Rounded.Edit else Icons.Rounded.Add, null, tint = color)
        }
    }
    if (abierto) com.custodiapp.campo.ui.DialogoAncho(onDismissRequest = { abierto = false }, icon = { Icon(icono, null, tint = color) }, title = { Text(titulo) },
        text = { Column {
            com.custodiapp.campo.ui.CampoBusqueda(q, { q = it }, stringResource(R.string.buscar), Modifier.fillMaxWidth())
            androidx.compose.foundation.lazy.LazyColumn(Modifier.padding(top = 8.dp).fillMaxWidth().height(360.dp)) {
                if (permitirNinguno) item { androidx.compose.material3.ListItem(onClick = { alElegir(null); abierto = false }, leadingContent = { Icon(Icons.Rounded.Close, null) }) { Text(stringResource(R.string.ninguno)) } }
                val L = items.filter { q.isBlank() || it.second.lowercase().contains(q.trim().lowercase()) }
                items(L.size) { k -> val (id, n) = L[k]
                    androidx.compose.material3.ListItem(onClick = { alElegir(id); abierto = false }, leadingContent = { com.custodiapp.campo.ui.Avatar(n, 36) },
                        trailingContent = { if (id == elegido) Icon(Icons.Rounded.Check, null, tint = color) }) { Text(n, maxLines = 2) } }
            }
        } }, confirmButton = { TextButton({ abierto = false }) { Text(stringResource(R.string.cancelar)) } })
}

/** Bloque del formulario: tarjeta con ícono de color y título (como los bloques del reporte del custodio). */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
internal fun BloqueForm(icono: androidx.compose.ui.graphics.vector.ImageVector, titulo: String, color: Color, plegable: Boolean = false, abierto0: Boolean = true, resumen: String = "", contenido: @Composable () -> Unit) {
    // 1.5.25: acordeón como la web (cada sección se abre y se cierra; cerrada muestra un resumen a la derecha)
    var abierto by androidx.compose.runtime.saveable.rememberSaveable { mutableStateOf(!plegable || abierto0) }
    androidx.compose.material3.Card(shape = MaterialTheme.shapes.extraLarge, colors = androidx.compose.material3.CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceContainerLow), modifier = Modifier.fillMaxWidth().animateContentSize()) {
        Column(Modifier.padding(horizontal = 16.dp, vertical = if (plegable && !abierto) 10.dp else 16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically, modifier = if (plegable) Modifier.fillMaxWidth().clickable { abierto = !abierto } else Modifier) {
                androidx.compose.foundation.layout.Box(Modifier.size(36.dp).background(color, androidx.compose.material3.MaterialShapes.Cookie9Sided.toShape()), contentAlignment = Alignment.Center) { Icon(icono, null, tint = Color.White, modifier = Modifier.size(20.dp)) }
                Spacer(Modifier.width(10.dp)); Text(titulo, style = MaterialTheme.typography.titleMediumEmphasized, modifier = Modifier.weight(1f, fill = plegable))
                if (plegable) { if (!abierto && resumen.isNotBlank()) Text(resumen, style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.widthIn(max = 150.dp).padding(end = 6.dp))
                    Icon(if (abierto) Icons.Rounded.KeyboardArrowUp else Icons.Rounded.KeyboardArrowDown, null) }
            }
            if (abierto) contenido()
        }
    }
}


/** 1.5.24: lo que abre el menú de tres puntos de la pantalla del servicio. */
class MenuServicio { val editar = androidx.compose.runtime.mutableStateOf(false); val cierre = androidx.compose.runtime.mutableStateOf(false); val borrar = androidx.compose.runtime.mutableStateOf(false) }

/** 1.5.28: etiquetas adhesivas del servicio (10 × 15 cm, una por bulto), con vista previa; imprimir o compartir el PDF. */
@Composable
internal fun DialogoEtiquetas(e: Estado, s: Servicio, cerrar: () -> Unit) {
    val ctx = LocalContext.current; val alc = rememberCoroutineScope()
    var n by remember { mutableStateOf(com.custodiapp.campo.ui.Etiquetas.bultos(s)) }; var ocupado by remember { mutableStateOf(false) }
    val d = remember(e.docs, s.d) { com.custodiapp.campo.ui.Etiquetas.datos(e.docs, s, Campo.almacen.servidor) }
    val textos = mapOf("guia" to stringResource(R.string.et_guia), "desde" to stringResource(R.string.et_desde), "para" to stringResource(R.string.et_para), "precintos" to stringResource(R.string.precintos),
        "carga" to stringResource(R.string.carga), "peso" to stringResource(R.string.et_peso), "placa" to stringResource(R.string.et_placa), "fecha" to stringResource(R.string.et_fecha), "rastrear" to stringResource(R.string.et_rastrear), "bulto" to stringResource(R.string.et_bulto))
    val vista = remember(d, n) { val k = 2f; android.graphics.Bitmap.createBitmap((com.custodiapp.campo.ui.Etiquetas.ANCHO * k).toInt(), (com.custodiapp.campo.ui.Etiquetas.ALTO * k).toInt(), android.graphics.Bitmap.Config.ARGB_8888).also { b ->
        val c = android.graphics.Canvas(b); c.scale(k, k); com.custodiapp.campo.ui.Etiquetas.dibujar(c, d, 1, n, textos) } }
    fun hacer(accion: (java.io.File) -> Unit) { ocupado = true; alc.launch { try { val f = kotlinx.coroutines.withContext(kotlinx.coroutines.Dispatchers.Default) { com.custodiapp.campo.ui.Etiquetas.pdf(ctx, d, n) }; accion(f) } catch (x: Exception) {} ; ocupado = false } }
    com.custodiapp.campo.ui.DialogoAncho(onDismissRequest = cerrar, icon = { Icon(Icons.Rounded.Print, null) }, title = { Text(stringResource(R.string.imprimir_etiquetas)) },
        text = { Column(Modifier.verticalScroll(androidx.compose.foundation.rememberScrollState()), verticalArrangement = Arrangement.spacedBy(10.dp), horizontalAlignment = Alignment.CenterHorizontally) {
            androidx.compose.foundation.Image(vista.asImageBitmap(), null, Modifier.fillMaxWidth(0.72f).aspectRatio(com.custodiapp.campo.ui.Etiquetas.ANCHO / com.custodiapp.campo.ui.Etiquetas.ALTO)
                .clip(MaterialTheme.shapes.medium).border(1.dp, MaterialTheme.colorScheme.outlineVariant, MaterialTheme.shapes.medium))
            Text(stringResource(R.string.et_ayuda), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(stringResource(R.string.et_cantidad), style = MaterialTheme.typography.titleSmall, modifier = Modifier.weight(1f))
                androidx.compose.material3.FilledTonalIconButton({ if (n > 1) n-- }) { Icon(Icons.Rounded.Remove, null) }
                Text(n.toString(), style = MaterialTheme.typography.titleLarge, modifier = Modifier.padding(horizontal = 14.dp))
                androidx.compose.material3.FilledTonalIconButton({ if (n < 200) n++ }) { Icon(Icons.Rounded.Add, null) }
            }
        } },
        dismissButton = { TextButton({ hacer { com.custodiapp.campo.ui.Etiquetas.compartir(ctx, it) } }, enabled = !ocupado) { Icon(Icons.Rounded.Share, null); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.et_compartir)) } },
        confirmButton = { androidx.compose.material3.Button({ hacer { com.custodiapp.campo.ui.Etiquetas.imprimir(ctx, it, "Etiquetas " + s.numero); cerrar() } }, enabled = !ocupado, shapes = ButtonDefaults.shapes()) {
            Icon(Icons.Rounded.Print, null); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.imprimir)) } })
}
