package com.custodiapp.campo.ui.pantallas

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
import androidx.compose.material.icons.rounded.Edit
import androidx.compose.material.icons.rounded.Email
import androidx.compose.material.icons.rounded.Search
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
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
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
internal fun AccionesSalaServicio(e: Estado, s: Servicio, aviso: SnackbarHostState) {
    val ctx = LocalContext.current; val alc = rememberCoroutineScope()
    var avisoVia by remember { mutableStateOf(false) }; var editar by remember { mutableStateOf(false) }
    val enlace = enlaceSeguimiento(Campo.almacen.servidor, s)
    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
        if (s.estado != "entregado") Accion(Icons.Rounded.Warning, stringResource(R.string.aviso_via), color = "detenido") { avisoVia = true }
        Accion(Icons.Rounded.Edit, stringResource(R.string.editar_servicio)) { editar = true }
        if (s.estado == "entregado" && s.tokenPublico.isNotEmpty()) Accion(Icons.Rounded.Download, stringResource(R.string.descargar_informe), tono = true) { abrir(ctx, enlaceCumplido(Campo.almacen.servidor, s)) }
    }
    if (enlace.isNotEmpty()) Seccion(stringResource(R.string.compartir_servicio)) {
        val txt = s.numero.let { if (it.isBlank()) "" else "$it · " } + s.origen.substringBefore(" (") + " → " + s.destino.substringBefore(" (") + "\n" + enlace
        val copiado = stringResource(R.string.enlace_copiado)
        Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
            FilledTonalIconButton({ copiar(ctx, enlace); alc.launch { aviso.showSnackbar(copiado) } }, shapes = IconButtonDefaults.shapes()) { Icon(Icons.Rounded.ContentCopy, stringResource(R.string.copiar_enlace)) }
            FilledTonalIconButton({ intentar(ctx, Intent(Intent.ACTION_SENDTO, Uri.parse("mailto:")).putExtra(Intent.EXTRA_SUBJECT, s.numero.ifBlank { s.cliente }).putExtra(Intent.EXTRA_TEXT, txt)) }, shapes = IconButtonDefaults.shapes()) { Icon(Icons.Rounded.Email, stringResource(R.string.correo)) }
            FilledTonalIconButton({ intentar(ctx, Intent(Intent.ACTION_VIEW, Uri.parse("https://wa.me/?text=" + Uri.encode(txt)))) }, shapes = IconButtonDefaults.shapes(),
                colors = IconButtonDefaults.filledTonalIconButtonColors(containerColor = Tono.verde, contentColor = Color.White)) { Icon(Icons.AutoMirrored.Rounded.Send, stringResource(R.string.whatsapp)) }
            FilledTonalIconButton({ intentar(ctx, Intent(Intent.ACTION_VIEW, Uri.parse("https://t.me/share/url?url=" + Uri.encode(enlace) + "&text=" + Uri.encode(txt.substringBefore("\n"))))) }, shapes = IconButtonDefaults.shapes(),
                colors = IconButtonDefaults.filledTonalIconButtonColors(containerColor = Tono.azul, contentColor = Color.White)) { Icon(Icons.AutoMirrored.Rounded.Send, stringResource(R.string.telegram)) }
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
    if (editar) DialogoEditarServicio(s, aviso) { editar = false }
}

private fun copiar(ctx: Context, t: String) { (ctx.getSystemService(Context.CLIPBOARD_SERVICE) as ClipboardManager).setPrimaryClip(ClipData.newPlainText("enlace", t)) }
private fun intentar(ctx: Context, i: Intent) { try { ctx.startActivity(i) } catch (x: Exception) {} }

/** Destinatarios del servicio: envío activo o pausado, editar, quitar, agregar y agregar desde los registrados (correosCard de la web). */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
private fun Destinatarios(e: Estado, s: Servicio, aviso: SnackbarHostState) {
    val (L, propia) = remember(e.docs, s.d) { destinatariosServicio(e.docs, s) }
    var form by remember { mutableStateOf<Int?>(null) } // -1 = nuevo
    fun guardar(N: List<JSONObject>) = Campo.actualizarServicio(s.id, JSONObject().put("correos", JSONArray(N.map { JSONObject(it.toString()) })))
    Seccion(stringResource(R.string.destinatarios)) {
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
            OutlinedTextField(q, { q = it }, placeholder = { Text(stringResource(R.string.desde_registrados)) }, leadingIcon = { Icon(Icons.Rounded.Search, null) }, singleLine = true,
                shape = MaterialTheme.shapes.extraLarge, modifier = Modifier.fillMaxWidth().padding(top = 6.dp))
            val t = q.trim().lowercase()
            if (t.isNotEmpty()) sug.filter { x -> listOf("nombre", "correo", "empresa", "telegram", "tel").any { x.optString(it).lowercase().contains(t) } || lista(x.opt("clientes")).any { it.lowercase().contains(t) } }.take(6).forEach { x ->
                androidx.compose.material3.ListItem(onClick = { agregarDestinatario(e.docs, L, x.optString("correo"), "", "", "")?.let { guardar(it) }; q = "" },
                    leadingContent = { com.custodiapp.campo.ui.Avatar(x.optString("nombre").ifBlank { x.optString("correo") }, 36) },
                    supportingContent = { Text(x.optString("correo"), maxLines = 1, overflow = TextOverflow.Ellipsis) },
                    trailingContent = { Icon(Icons.Rounded.Add, stringResource(R.string.agregar_destinatario), tint = Tono.morado) }) {
                    Text(x.optString("nombre").ifBlank { x.optString("correo") }, maxLines = 1, overflow = TextOverflow.Ellipsis)
                }
            }
        }
    }
    form?.let { i ->
        val x = L.getOrNull(i)
        DialogoDestinatario(x, cerrar = { form = null }) { correo, nombre, tg, tel ->
            if (x == null) agregarDestinatario(e.docs, L, correo, nombre, tg, tel)?.also { guardar(it) } != null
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
    AlertDialog(onDismissRequest = cerrar, title = { Text(stringResource(if (x == null) R.string.agregar_destinatario else R.string.editar_destinatario)) },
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
private fun DialogoAviso(e: Estado, s: Servicio, aviso: SnackbarHostState, cerrar: () -> Unit) {
    val alc = rememberCoroutineScope(); val ctx = LocalContext.current
    var texto by remember { mutableStateOf("") }; var lugar by remember { mutableStateOf("") }; var nivel by remember { mutableStateOf("prec") }; var todos by remember { mutableStateOf(false) }
    AlertDialog(onDismissRequest = cerrar, icon = { Icon(Icons.Rounded.Warning, null, tint = Tono.naranja) }, title = { Text(stringResource(R.string.aviso_via)) },
        text = { Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            OutlinedTextField(texto, { texto = it.take(500) }, label = { Text(stringResource(R.string.aviso_texto)) }, placeholder = { Text(stringResource(R.string.aviso_ej)) }, minLines = 3, modifier = Modifier.fillMaxWidth())
            OutlinedTextField(lugar, { lugar = it }, label = { Text(stringResource(R.string.aviso_lugar)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
            Text(stringResource(R.string.importancia), style = MaterialTheme.typography.labelLarge)
            val N = listOf("info" to R.string.nivel_info, "prec" to R.string.nivel_prec, "crit" to R.string.nivel_crit)
            SingleChoiceSegmentedButtonRow(Modifier.fillMaxWidth()) { N.forEachIndexed { i, (k, r) -> SegmentedButton(nivel == k, { nivel = k }, SegmentedButtonDefaults.itemShape(i, N.size)) { Text(stringResource(r), maxLines = 1) } } }
            Row(verticalAlignment = Alignment.CenterVertically) { Checkbox(todos, { todos = it }); Text(stringResource(R.string.aviso_todos), style = MaterialTheme.typography.bodyMedium) }
        } },
        confirmButton = { TextButton({ if (texto.isNotBlank()) { val n = Campo.avisoVia(serviciosParaAviso(e.docs, s, todos), texto, lugar, nivel); cerrar(); alc.launch { aviso.showSnackbar(ctx.getString(R.string.aviso_enviado, n)) } } }, enabled = texto.isNotBlank()) { Text(stringResource(R.string.enviar)) } },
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

/** Botón que abre una lista con buscador para elegir un registro (custodio, chofer, camión). */
@Composable
internal fun SelectorRegistro(titulo: String, items: List<Pair<String, String>>, elegido: String?, permitirNinguno: Boolean = true, alElegir: (String?) -> Unit) {
    var abierto by remember { mutableStateOf(false) }; var q by remember { mutableStateOf("") }
    val txt = items.firstOrNull { it.first == elegido }?.second ?: stringResource(R.string.ninguno)
    OutlinedTextField(txt, {}, readOnly = true, label = { Text(titulo) }, modifier = Modifier.fillMaxWidth(), enabled = false,
        colors = androidx.compose.material3.OutlinedTextFieldDefaults.colors(disabledTextColor = MaterialTheme.colorScheme.onSurface, disabledLabelColor = MaterialTheme.colorScheme.primary, disabledBorderColor = MaterialTheme.colorScheme.outline),
        trailingIcon = { Icon(Icons.Rounded.Edit, null) }, interactionSource = remember { androidx.compose.foundation.interaction.MutableInteractionSource() })
    TextButton({ abierto = true }, modifier = Modifier.fillMaxWidth()) { Text(stringResource(R.string.elegir) + " · " + titulo) }
    if (abierto) AlertDialog(onDismissRequest = { abierto = false }, title = { Text(titulo) },
        text = { Column {
            OutlinedTextField(q, { q = it }, placeholder = { Text(stringResource(R.string.buscar_servicio)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
            androidx.compose.foundation.lazy.LazyColumn(Modifier.padding(top = 8.dp).fillMaxWidth().height(360.dp)) {
                if (permitirNinguno) item { TextButton({ alElegir(null); abierto = false }) { Text(stringResource(R.string.ninguno)) } }
                val L = items.filter { q.isBlank() || it.second.lowercase().contains(q.trim().lowercase()) }
                items(L.size) { i -> val (id, n) = L[i]; TextButton({ alElegir(id); abierto = false }, modifier = Modifier.fillMaxWidth()) { Text(n, Modifier.fillMaxWidth(), maxLines = 2) } }
            }
        } }, confirmButton = { TextButton({ abierto = false }) { Text(stringResource(R.string.cancelar)) } })
}

/** 1.5.4: nuevo servicio programado desde la app (coordinador y operador): cliente, guía, ruta, salida, camión, custodio, chofer, precintos. */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun DialogoNuevoServicio(e: Estado, aviso: SnackbarHostState, cerrar: () -> Unit) {
    val alc = rememberCoroutineScope(); val ok = stringResource(R.string.servicio_creado); val errTxt = stringResource(R.string.err_ruta_cliente)
    var numero by remember { mutableStateOf("") }; var cliente by remember { mutableStateOf("") }
    var origen by remember { mutableStateOf("") }; var destino by remember { mutableStateOf("") }
    var fecha by remember { mutableStateOf(java.time.LocalDate.now().toString()) }; var hora by remember { mutableStateOf("") }
    var precintos by remember { mutableStateOf("") }; var carga by remember { mutableStateOf("") }; var obs by remember { mutableStateOf("") }
    var cam by remember { mutableStateOf<String?>(null) }; var esc by remember { mutableStateOf<String?>(null) }; var con by remember { mutableStateOf<String?>(null) }
    var err by remember { mutableStateOf("") }
    val lugares = remember(e.docs) { com.custodiapp.campo.data.lugaresUsados(e.docs) }
    val clientes = remember(e.docs) { com.custodiapp.campo.data.registros(e.docs, "clientes").map { it.second.optString("nombre") }.filter { it.isNotBlank() } }
    fun guardar() {
        if (cliente.isBlank() || origen.isBlank() || destino.isBlank()) { err = errTxt; return }
        val tk = java.security.SecureRandom().let { r -> (1..24).map { "0123456789abcdef"[r.nextInt(16)] }.joinToString("") }
        val sp = if (Regex("^\\d{4}-\\d{2}-\\d{2}$").matches(fecha)) fecha + "T" + (if (Regex("^\\d{2}:\\d{2}$").matches(hora)) hora else "00:00") else ""
        Campo.guardarRegistro("servicios", null, com.custodiapp.campo.data.armarServicio(e.docs, numero, cliente, origen, destino, sp, precintos, cam, esc, con, carga, obs, com.custodiapp.campo.data.ahoraIso(), tk))
        cerrar(); alc.launch { aviso.showSnackbar(ok) }
    }
    @Composable fun Sugerencias(v: String, L: List<String>, poner: (String) -> Unit) {
        val S = if (v.length < 2) emptyList() else L.filter { it.lowercase().contains(v.lowercase()) && it != v }.take(4)
        if (S.isNotEmpty()) FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp)) { S.forEach { s -> AssistChip({ poner(s) }, label = { Text(s, maxLines = 1) }) } }
    }
    Dialog(onDismissRequest = cerrar, properties = DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)) {
        Scaffold(topBar = { TopAppBar(title = { Text(stringResource(R.string.nuevo_servicio)) }, navigationIcon = { IconButton(cerrar) { Icon(Icons.Rounded.Close, stringResource(R.string.cancelar)) } }) },
            floatingActionButton = { androidx.compose.material3.MediumExtendedFloatingActionButton(text = { Text(stringResource(R.string.guardar)) }, icon = { Icon(Icons.Rounded.Check, null) },
                onClick = { guardar() }, containerColor = Tono.morado, contentColor = Color.White) }) { pad ->
            Column(Modifier.fillMaxSize().padding(pad).verticalScroll(rememberScrollState()).padding(PaddingValues(16.dp, 8.dp, 16.dp, 120.dp)), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                OutlinedTextField(cliente, { cliente = it; err = "" }, label = { Text(stringResource(R.string.cliente)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                Sugerencias(cliente, clientes) { cliente = it }
                OutlinedTextField(numero, { numero = it }, label = { Text(stringResource(R.string.guia)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(origen, { origen = it; err = "" }, label = { Text(stringResource(R.string.lugar_salida)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                Sugerencias(origen, lugares) { origen = it }
                OutlinedTextField(destino, { destino = it; err = "" }, label = { Text(stringResource(R.string.lugar_destino)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                Sugerencias(destino, lugares) { destino = it }
                Text(stringResource(R.string.salida_programada), style = MaterialTheme.typography.labelLarge)
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    OutlinedTextField(fecha, { fecha = it.take(10) }, label = { Text(stringResource(R.string.fecha_aaaa)) }, singleLine = true, modifier = Modifier.weight(1.3f))
                    OutlinedTextField(hora, { hora = it.take(5) }, label = { Text(stringResource(R.string.hora_hhmm)) }, singleLine = true, modifier = Modifier.weight(1f))
                }
                SelectorRegistro(stringResource(R.string.camion_reg), com.custodiapp.campo.data.registros(e.docs, "camiones").map { (id, c) -> id to listOf(c.optString("placa"), c.optString("marca")).filter { it.isNotBlank() }.joinToString(" · ") }, cam) { cam = it }
                SelectorRegistro(stringResource(R.string.custodio), com.custodiapp.campo.data.registros(e.docs, "escoltas").map { (id, x) -> id to x.optString("nombre") + " · " + x.optString("cedula") }, esc) { esc = it }
                SelectorRegistro(stringResource(R.string.chofer), com.custodiapp.campo.data.registros(e.docs, "conductores").map { (id, x) -> id to x.optString("nombre") + " · " + x.optString("cedula") }, con) { con = it }
                OutlinedTextField(carga, { carga = it }, label = { Text(stringResource(R.string.carga)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(precintos, { precintos = it }, label = { Text(stringResource(R.string.precintos_coma)) }, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(obs, { obs = it }, label = { Text(stringResource(R.string.observaciones)) }, minLines = 2, modifier = Modifier.fillMaxWidth())
                if (err.isNotEmpty()) Text(err, color = MaterialTheme.colorScheme.error)
            }
        }
    }
}
