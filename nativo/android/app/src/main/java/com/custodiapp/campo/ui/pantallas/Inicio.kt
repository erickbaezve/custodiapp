package com.custodiapp.campo.ui.pantallas

import androidx.compose.foundation.clickable
import androidx.compose.material.icons.rounded.Sync
import androidx.compose.material.icons.rounded.Description
import androidx.compose.material.icons.rounded.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.ArrowForward
import androidx.compose.material.icons.automirrored.rounded.Logout
import androidx.compose.material.icons.rounded.Inbox
import androidx.compose.material.icons.rounded.EventBusy
import androidx.compose.material.icons.rounded.LocalShipping
import androidx.compose.material.icons.rounded.Place
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ExperimentalMaterial3ExpressiveApi
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MediumFlexibleTopAppBar
import androidx.compose.material3.ListItem
import androidx.compose.material3.ListItemDefaults
import androidx.compose.material3.MaterialShapes
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBarDefaults
import androidx.compose.material3.pulltorefresh.PullToRefreshBox
import androidx.compose.material3.pulltorefresh.PullToRefreshDefaults
import androidx.compose.material3.pulltorefresh.rememberPullToRefreshState
import androidx.compose.material3.toShape
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.input.nestedscroll.nestedScroll
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.custodiapp.campo.R
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.Estado
import com.custodiapp.campo.data.Servicio
import com.custodiapp.campo.data.misServicios
import com.custodiapp.campo.data.propuestas
import com.custodiapp.campo.data.rutaCorta
import com.custodiapp.campo.data.rutaLarga
import com.custodiapp.campo.data.entregados
import com.custodiapp.campo.data.operador
import com.custodiapp.campo.data.entregadoEn
import com.custodiapp.campo.data.enlaceCumplido
import com.custodiapp.campo.data.enlaceSeguimiento
import androidx.compose.material.icons.rounded.TaskAlt
import androidx.compose.material.icons.rounded.Search
import androidx.compose.material.icons.rounded.Download
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.FilledTonalButton
import androidx.compose.ui.platform.LocalContext
import com.custodiapp.campo.ui.ChipConexion
import com.custodiapp.campo.ui.aparecer
import androidx.compose.animation.animateContentSize
import androidx.compose.animation.core.animateFloat
import androidx.compose.material.icons.rounded.AddComment
import androidx.compose.material.icons.rounded.Chat
import androidx.compose.material.icons.rounded.Menu
import androidx.compose.material3.Surface
import androidx.compose.foundation.layout.widthIn
import androidx.compose.material.icons.rounded.Business
import androidx.compose.material3.FloatingActionButtonMenuItem
import androidx.compose.runtime.LaunchedEffect
import com.custodiapp.campo.data.inicioRuta
import androidx.compose.material.icons.rounded.Schedule
import androidx.compose.material.icons.rounded.Add
import androidx.compose.material.icons.rounded.CheckCircle
import androidx.compose.material.icons.rounded.CloudUpload
import androidx.compose.material.icons.rounded.CloudOff
import androidx.compose.material.icons.rounded.ViewAgenda
import androidx.compose.material.icons.rounded.ViewHeadline
import androidx.compose.material.icons.automirrored.rounded.ViewList
import com.custodiapp.campo.data.Pref
import com.custodiapp.campo.data.convoy
import com.custodiapp.campo.ui.FormaEstado
import com.custodiapp.campo.ui.colorEstado
import com.custodiapp.campo.ui.iconoEstado
import com.custodiapp.campo.ui.nombreEstado
import com.custodiapp.campo.ui.nombreNovedad
import kotlinx.coroutines.launch
import org.json.JSONObject

/*
 * Inicio con el lenguaje de Material 3 Expressive: tarjeta protagonista del servicio en curso (color fuerte, forma grande,
 * tipografía enfatizada), los demás en una lista segmentada (esquinas que se juntan entre elementos), barra de navegación corta
 * y «deslizar para actualizar» con el indicador de carga que cambia de forma.
 */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun PantallaInicio(e: Estado, abrirChat: () -> Unit = {}, reportar: (String) -> Unit = {}, misDatos: () -> Unit = {}, cambiarIdioma: (String) -> Unit = {}, menuAbierto: Boolean = false, fabAbierto: Boolean = false, pestana0: Int = 0, abrir: (String) -> Unit) {
    val perfil = e.docs.optJSONObject("perfiles/" + Campo.almacen.uid) ?: JSONObject()
    val nombre = perfil.optString("nombre").ifEmpty { Campo.almacen.nombre }.substringBefore(' ')
    val servicios = misServicios(e.docs, perfil)
    // 1.5.8: corregir un reporte propio que sigue pendiente
    var editando by remember { mutableStateOf<Pair<String, org.json.JSONObject>?>(null) }; val ctxE = LocalContext.current
    editando?.let { (pid, p) -> HojaEditarReporte(p, false, { editando = null }) { c ->
        try { Campo.editarPropuesta("propuestas/" + Campo.almacen.uid + "/items/" + pid, c); android.widget.Toast.makeText(ctxE, ctxE.getString(R.string.reporte_corregido), android.widget.Toast.LENGTH_SHORT).show(); null }
        catch (x: com.custodiapp.campo.data.ErrorApi) { if (x.sinRed) ctxE.getString(R.string.error_red) else x.message.orEmpty() } } }
    PedirPasskey(com.custodiapp.campo.pkCampoEmpresa(e.docs)) // 1.5.34: si la empresa lo pide, el custodio o chofer sin passkey la registra al entrar
    var pestana by remember { mutableIntStateOf(pestana0) }; var busca by remember { mutableStateOf("") }; var salir by remember { mutableStateOf(false) }; var actualizando by remember { mutableStateOf(false) }
    // 1.3.2: el encabezado no se encoge (encogido, el saludo y la fecha se cortaban junto al estado de la derecha)
    val desp = TopAppBarDefaults.pinnedScrollBehavior(); val alc = rememberCoroutineScope(); val tirar = rememberPullToRefreshState()
    // barra flotante (Material 3 Expressive): se esconde al bajar por la lista y vuelve al subir
    val barra = androidx.compose.material3.FloatingToolbarDefaults.exitAlwaysScrollBehavior(exitDirection = androidx.compose.material3.FloatingToolbarExitDirection.Bottom)
    // 1.3.0: menú lateral (el «menú hamburguesa» del panel web)
    val cajon = androidx.compose.material3.rememberDrawerState(if (menuAbierto) androidx.compose.material3.DrawerValue.Open else androidx.compose.material3.DrawerValue.Closed)
    androidx.compose.material3.ModalNavigationDrawer(drawerState = cajon, drawerContent = {
        MenuLateral(e, cerrar = { alc.launch { cajon.close() } }, misDatos = misDatos, chat = abrirChat, sincronizar = { alc.launch { Campo.sincronizar() } }, salir = { salir = true }, cambiarIdioma = cambiarIdioma)
    }) {
    Scaffold(
        modifier = Modifier.nestedScroll(desp.nestedScrollConnection).nestedScroll(barra),
        topBar = {
            MediumFlexibleTopAppBar(
                title = { Text(stringResource(R.string.hola, nombre), style = MaterialTheme.typography.headlineLargeEmphasized, maxLines = 1, overflow = TextOverflow.Ellipsis) },
                subtitle = { RelojHoy() }, // 1.3.1: día y hora como en la PWA
                // 1.3.1 (pedido del dueño): «Al día», la última ubicación y la versión, arriba a la derecha y en pequeño
                actions = { EstadoArriba(e, servicios.any { it.enRuta }) },
                navigationIcon = { androidx.compose.material3.FilledTonalIconButton({ alc.launch { cajon.open() } }, modifier = Modifier.padding(start = 4.dp), shapes = androidx.compose.material3.IconButtonDefaults.shapes()) { Icon(Icons.Rounded.Menu, stringResource(R.string.menu)) } },
                scrollBehavior = desp,
            )
        },
    ) { pad ->
        PullToRefreshBox(
            isRefreshing = actualizando, onRefresh = { actualizando = true; alc.launch { Campo.sincronizar(); actualizando = false } },
            modifier = Modifier.fillMaxSize().padding(top = pad.calculateTopPadding()), state = tirar,
            indicator = { PullToRefreshDefaults.LoadingIndicator(state = tirar, isRefreshing = actualizando, modifier = Modifier.align(Alignment.TopCenter)) },
        ) {
            val venc by androidx.compose.runtime.produceState(emptyList<Pair<String, Long>>(), e.sesion) { value = Campo.fichaParaAvisos()?.optJSONObject("campos")?.let { com.custodiapp.campo.data.Vigia.porVencer(it) } ?: emptyList() }
            LazyColumn(Modifier.fillMaxSize(), contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 4.dp, bottom = pad.calculateBottomPadding() + 120.dp), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                item { Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) { Text(stringResource(R.string.mis_servicios), style = MaterialTheme.typography.titleMediumEmphasized, modifier = Modifier.weight(1f)); BotonesVista() }; Spacer(Modifier.height(6.dp)) }
                if (e.licencia.isNotEmpty()) item(key = "lic") {
                    androidx.compose.material3.Card(colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.errorContainer, contentColor = MaterialTheme.colorScheme.onErrorContainer), shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth().padding(bottom = 10.dp)) {
                        Column(Modifier.padding(14.dp)) { Text(stringResource(R.string.licencia_titulo), style = MaterialTheme.typography.titleMediumEmphasized); Text(stringResource(R.string.licencia_texto), style = MaterialTheme.typography.bodyMedium) }
                    }
                }
                // 1.4.0: documentos que vencen en 15 días o menos (o ya vencieron): aviso con acceso a «Mis datos»
                if (pestana == 0 && venc.isNotEmpty()) item(key = "venc") {
                    val vencido = venc.first().second < 0
                    androidx.compose.material3.Card(onClick = misDatos, shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth().padding(bottom = 10.dp),
                        colors = CardDefaults.cardColors(containerColor = if (vencido) MaterialTheme.colorScheme.errorContainer else MaterialTheme.colorScheme.tertiaryContainer, contentColor = if (vencido) MaterialTheme.colorScheme.onErrorContainer else MaterialTheme.colorScheme.onTertiaryContainer)) {
                        Row(Modifier.padding(14.dp), verticalAlignment = Alignment.CenterVertically) {
                            androidx.compose.material3.Icon(androidx.compose.material.icons.Icons.Rounded.EventBusy, null); Spacer(Modifier.width(12.dp))
                            Column(Modifier.weight(1f)) {
                                Text(stringResource(R.string.docs_por_vencer), style = MaterialTheme.typography.titleMediumEmphasized)
                                venc.forEach { (k, d) -> val n = stringResource(when (k) { "licVence" -> R.string.doc_licencia; "medVence" -> R.string.doc_medico; "soatVence" -> R.string.doc_soat; else -> R.string.doc_tecno })
                                    Text(when { d < 0 -> stringResource(R.string.doc_vencido, n); d == 0L -> stringResource(R.string.doc_vence_hoy, n); else -> stringResource(R.string.doc_vence_en, n, d.toInt()) }, style = MaterialTheme.typography.bodyMedium) }
                                Text(stringResource(R.string.actualizar_datos), style = MaterialTheme.typography.labelLarge)
                            }
                        }
                    }
                }
                if (pestana == 0) {
                    item(key = "sala") { Box(Modifier.animateItem().aparecer(0)) { TarjetaSala(e, servicios.firstNotNullOfOrNull { it.operador }, abrirChat) }; Spacer(Modifier.height(12.dp)) }
                    if (servicios.isEmpty()) item { Vacio(stringResource(R.string.sin_servicios)) }
                    // 1.3.0: todos los servicios con el mismo tamaño (ninguno pesa más que otro); el color y la forma dicen el estado.
                    // Botones de vista: tarjetas (con ruta y ubicación) o lista compacta.
                    if (Pref.vista == "compacta") itemsIndexed(servicios, key = { _, s -> "c" + s.id }) { i, s -> Box(Modifier.animateItem()) { FilaServicioCompacta(s, e.docs, i, servicios.size) { abrir(s.id) } } }
                    else if (Pref.vista == "lista") itemsIndexed(servicios, key = { _, s -> s.id }) { i, s ->
                        ListItem(
                            modifier = Modifier.animateItem().aparecer(i + 1),
                            onClick = { abrir(s.id) }, shapes = ListItemDefaults.segmentedShapes(i, servicios.size), contentPadding = PaddingValues(horizontal = 14.dp, vertical = 8.dp), colors = com.custodiapp.campo.ui.coloresSegmentoEstado(s.estado),
                            leadingContent = { FormaEstado(s.estado, 40) },
                            overlineContent = { Text(nombreEstado(s.estado) + (if (s.cliente.isNotBlank()) " · " + s.cliente else ""), maxLines = 1, overflow = TextOverflow.Ellipsis) },
                            supportingContent = { Text(s.rutaLarga(), maxLines = 1, overflow = TextOverflow.Ellipsis) },
                            trailingContent = { Icon(Icons.AutoMirrored.Rounded.ArrowForward, null) },
                        ) { Text(s.rutaCorta(e.docs), style = MaterialTheme.typography.titleLargeEmphasized, maxLines = 1) }
                    } else itemsIndexed(servicios, key = { _, s -> s.id }) { i, s ->
                        Box(Modifier.animateItem().aparecer(i + 1).padding(bottom = 10.dp)) { TarjetaServicio(s, s.rutaCorta(e.docs)) { abrir(s.id) } }
                    }
                } else if (pestana == 2) {
                    item(key = "busca") { com.custodiapp.campo.ui.CampoBusqueda(busca, { busca = it }, stringResource(R.string.buscar_entregados), Modifier.fillMaxWidth().padding(bottom = 8.dp), escanear = true) }
                    val E = entregados(e.docs, perfil, busca)
                    if (E.isEmpty()) item { Vacio(stringResource(R.string.sin_entregados)) }
                    itemsIndexed(E, key = { _, s -> "e" + s.id }) { i, s -> Box(Modifier.animateItem().aparecer(i)) { FilaEntregado(s, i, E.size) } }
                } else {
                    val activos = servicios.map { it.id }.toSet()
                    val P = propuestas(e.docs, Campo.almacen.uid).filter { it.second.optString("servicioId") in activos }
                    if (P.isEmpty()) item { Vacio("—") }
                    itemsIndexed(P, key = { _, p -> p.first }) { i, (pid, p) ->
                        val rev = p.optString("rev")
                        ListItem(
                            modifier = Modifier.animateItem().aparecer(i),
                            onClick = { if (rev == "pendiente") editando = pid to p }, shapes = ListItemDefaults.segmentedShapes(i, P.size), contentPadding = PaddingValues(horizontal = 14.dp, vertical = 8.dp), colors = com.custodiapp.campo.ui.coloresSegmento(),
                            leadingContent = { FormaEstado(p.optString("estado"), 38) },
                            overlineContent = { Text(listOf(stringResource(R.string.guia) + " " + p.optString("numero"), com.custodiapp.campo.data.fechaHora(p.optString("t"), LocalContext.current)).joinToString(" · ")) },
                            supportingContent = {
                                Column {
                                    if (Pref.vista != "lista" && p.optString("ubicacion").isNotBlank()) Text(p.optString("ubicacion"), maxLines = 1, overflow = TextOverflow.Ellipsis)
                                    Text(when (rev) { "aprobado" -> stringResource(R.string.rev_aprobado); "rechazado" -> stringResource(R.string.rev_rechazado); else -> stringResource(R.string.rev_pendiente) },
                                        style = MaterialTheme.typography.labelLargeEmphasized, color = if (rev == "rechazado") MaterialTheme.colorScheme.error else MaterialTheme.colorScheme.primary)
                                    if (rev == "rechazado" && p.optString("motivo").isNotBlank()) Text(stringResource(R.string.motivo, p.optString("motivo")))
                                    if (rev == "pendiente") Text("✏️ " + stringResource(R.string.editar_pendiente), style = MaterialTheme.typography.labelMedium)
                                }
                            },
                        ) { Text(nombreNovedad(p.optString("novedadTipo")), style = MaterialTheme.typography.titleMediumEmphasized) }
                    }
                }
            }
            val pend = propuestas(e.docs, Campo.almacen.uid).count { it.second.optString("rev") == "pendiente" }
            BarraFlotante(pestana, { pestana = it }, barra, pend, Modifier.align(Alignment.BottomStart).padding(start = 12.dp, end = 84.dp, bottom = pad.calculateBottomPadding() + 16.dp).fillMaxWidth())
            // 1.3.1: el «+» abre un menú (FAB Menu de Material 3 Expressive) para elegir a qué servicio hacerle el reporte
            MenuReporte(servicios, e, reportar, abrirChat, fabAbierto, Modifier.align(Alignment.BottomEnd).padding(end = 8.dp, bottom = pad.calculateBottomPadding()))
        }
    }
    }
    if (salir) com.custodiapp.campo.ui.DialogoAncho(onDismissRequest = { salir = false },
        title = { Text(stringResource(R.string.salir)) },
        text = { if (e.pendientes > 0) Text(stringResource(R.string.salir_pend, e.pendientes)) },
        confirmButton = { TextButton({ salir = false; alc.launch { Campo.salir() } }, shapes = androidx.compose.material3.ButtonDefaults.shapes()) { Text(stringResource(R.string.salir)) } },
        dismissButton = { TextButton({ salir = false }, shapes = androidx.compose.material3.ButtonDefaults.shapes()) { Text(stringResource(R.string.cancelar)) } })
}

@Composable
private fun Vacio(t: String) { Text(t, Modifier.padding(24.dp), style = MaterialTheme.typography.bodyLarge, color = MaterialTheme.colorScheme.onSurfaceVariant) }

/**
 * Tarjeta de un servicio (1.3.0: todas iguales; antes el primero era más grande). El color y la forma dicen el estado,
 * la ruta abreviada va en grande y la completa debajo; toda la tarjeta se toca para abrirla.
 */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun TarjetaServicio(s: Servicio, corta: String, alTocar: () -> Unit) {
    val (fondo, tinta) = colorEstado(s.estado); val (fT, eT) = com.custodiapp.campo.ui.rememberRebote()
    Card(onClick = alTocar, shape = MaterialTheme.shapes.large, colors = CardDefaults.cardColors(containerColor = fondo, contentColor = tinta), interactionSource = fT, modifier = Modifier.fillMaxWidth().then(eT)) {
        Column(Modifier.padding(horizontal = 16.dp, vertical = 14.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                // la forma del estado gira despacio mientras el servicio va en ruta (movimiento sutil, como los íconos de Material 3 Expressive)
                // sin animación infinita cuando no hace falta (no va en ruta, o en las capturas): una transición infinita nunca deja la pantalla quieta
                val giro: androidx.compose.runtime.State<Float> = if (s.estado == "ruta" && com.custodiapp.campo.ui.Movimiento.continuo) androidx.compose.animation.core.rememberInfiniteTransition(label = "giro").animateFloat(0f, 360f, androidx.compose.animation.core.infiniteRepeatable(androidx.compose.animation.core.tween(14000, easing = androidx.compose.animation.core.LinearEasing)), label = "g") else androidx.compose.runtime.remember { androidx.compose.runtime.mutableFloatStateOf(0f) }
                Box(Modifier.size(42.dp), contentAlignment = Alignment.Center) {
                    Box(Modifier.size(42.dp).graphicsLayer { rotationZ = giro.value }.background(tinta, MaterialShapes.SoftBurst.toShape()))
                    Icon(iconoEstado(s.estado), null, tint = fondo, modifier = Modifier.size(22.dp))
                }
                Spacer(Modifier.width(12.dp))
                // 1.3.1 (pedido del dueño): estado y cliente arriba; la placa ya se ve en el servicio
                Column(Modifier.weight(1f)) {
                    Text(nombreEstado(s.estado), style = MaterialTheme.typography.titleMediumEmphasized)
                    Text(stringResource(R.string.guia) + " " + s.numero, style = MaterialTheme.typography.bodySmall, maxLines = 1, overflow = TextOverflow.Ellipsis)
                }
                // el cliente a la derecha, donde iba la placa (la placa se ve dentro del servicio)
                if (s.cliente.isNotBlank()) Surface(color = tinta.copy(alpha = .12f), contentColor = tinta, shape = MaterialTheme.shapes.small, modifier = Modifier.padding(start = 8.dp).widthIn(max = 170.dp)) {
                    Row(Modifier.padding(horizontal = 8.dp, vertical = 4.dp), verticalAlignment = Alignment.CenterVertically) {
                        if (s.d.optString("clienteLogo").isNotBlank()) com.custodiapp.campo.ui.LogoFoto(s.d.optString("clienteLogo"), 22.dp, Icons.Rounded.Business) else Icon(Icons.Rounded.Business, null, Modifier.size(14.dp)); Spacer(Modifier.width(4.dp))
                        Text(s.cliente, style = MaterialTheme.typography.labelLargeEmphasized, maxLines = 2, overflow = TextOverflow.Ellipsis)
                    }
                }
            }
            Spacer(Modifier.height(2.dp))
            // ruta abreviada en grande (VRS → SAT) y la completa debajo, más pequeña
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(corta, style = MaterialTheme.typography.headlineMediumEmphasized, maxLines = 1, modifier = Modifier.weight(1f))
                Icon(Icons.AutoMirrored.Rounded.ArrowForward, stringResource(R.string.ver_servicio))
            }
            Text(s.rutaLarga(), style = MaterialTheme.typography.bodyMedium, maxLines = 2, overflow = TextOverflow.Ellipsis)
            if (s.convoy.isNotEmpty()) Text("🚚 " + s.convoy, style = MaterialTheme.typography.labelLarge)
            // 1.3.1: la hora siempre a la vista (salida programada o último movimiento)
            val ctx = LocalContext.current; val prog = s.d.optString("salidaProg")
            val hora = if (s.inicioRuta.isEmpty() && prog.isNotBlank()) stringResource(R.string.salida) + " " + com.custodiapp.campo.data.fechaHora(prog, ctx) else if (s.actualizado.isNotBlank()) stringResource(R.string.actualizado) + " " + com.custodiapp.campo.data.fechaHora(s.actualizado, ctx) else ""
            if (hora.isNotEmpty()) Row(verticalAlignment = Alignment.CenterVertically) { Icon(Icons.Rounded.Schedule, null, Modifier.size(16.dp)); Spacer(Modifier.width(4.dp)); Text(hora, style = MaterialTheme.typography.bodyMedium) }
            if (s.ubicacion.isNotBlank()) Row(verticalAlignment = Alignment.CenterVertically) {
                Icon(Icons.Rounded.Place, null, Modifier.size(16.dp)); Spacer(Modifier.width(4.dp)); Text(s.ubicacion, style = MaterialTheme.typography.bodyMedium, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
        }
    }
}

/** Botones de vista de las listas (como en el panel web): tarjetas o lista compacta. Se recuerda la elección. */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
internal fun BotonesVista() {
    Row(horizontalArrangement = Arrangement.spacedBy(2.dp)) {
        // 1.5.19: tercera vista, compacta (una fila por servicio)
        listOf(Triple("tarjetas", Icons.Rounded.ViewAgenda, R.string.vista_tarjetas), Triple("lista", Icons.AutoMirrored.Rounded.ViewList, R.string.vista_lista), Triple("compacta", Icons.Rounded.ViewHeadline, R.string.vista_compacta)).forEach { (k, ic, r) ->
            com.custodiapp.campo.ui.ConAyuda(stringResource(r)) {
            androidx.compose.material3.IconToggleButton(checked = Pref.vista == k, onCheckedChange = { Pref.ponerVista(k) }, shapes = androidx.compose.material3.IconButtonDefaults.toggleableShapes(), modifier = Modifier.size(40.dp),
                colors = androidx.compose.material3.IconButtonDefaults.filledTonalIconToggleButtonColors()) { Icon(ic, stringResource(r)) } }
        }
    }
}

/** Servicio entregado: ruta, guía, fecha de entrega, «Descargar informe» y «Descargar cumplido» (1.5.35: siempre; el enlace se pide si falta). */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
private fun FilaEntregado(s: Servicio, i: Int, n: Int) {
    val ctx = LocalContext.current; val alc = rememberCoroutineScope()
    if (Pref.vista != "tarjetas") { BotonesFilaEntregado(s, i, n, Pref.vista == "compacta") { com.custodiapp.campo.ui.abrirDocServicio(ctx, alc, s, "") }; return }
    ListItem(onClick = { com.custodiapp.campo.ui.abrirDocServicio(ctx, alc, s, "") }, enabled = true, shapes = ListItemDefaults.segmentedShapes(i, n), colors = com.custodiapp.campo.ui.coloresSegmento(),
        contentPadding = PaddingValues(horizontal = 14.dp, vertical = 8.dp),
        leadingContent = { FormaEstado("entregado", 38) },
        overlineContent = { Text(com.custodiapp.campo.data.fechaHora(s.entregadoEn, ctx)) },
        supportingContent = {
            Column {
                Text(listOf(stringResource(R.string.guia) + " " + s.numero, s.placa, s.cliente).filter { it.isNotBlank() }.joinToString(" · "), maxLines = 2, overflow = TextOverflow.Ellipsis)
                androidx.compose.foundation.layout.FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.padding(top = 4.dp)) {
                    FilledTonalButton({ com.custodiapp.campo.ui.abrirDocServicio(ctx, alc, s, "cumplido") }, shapes = ButtonDefaults.shapes()) { Icon(Icons.Rounded.TaskAlt, null, Modifier.size(18.dp)); Text(" " + stringResource(R.string.descargar_cumplido)) }
                    androidx.compose.material3.OutlinedButton({ com.custodiapp.campo.ui.abrirDocServicio(ctx, alc, s, "reporte") }, shapes = ButtonDefaults.shapes()) { Icon(Icons.Rounded.Download, null, Modifier.size(18.dp)); Text(" " + stringResource(R.string.descargar_informe)) }
                }
            }
        },
    ) { Column { Text(s.rutaCorta(Campo.almacen.docs()), style = MaterialTheme.typography.titleLargeEmphasized, maxLines = 1); Text(s.rutaLarga(), style = MaterialTheme.typography.bodySmall, maxLines = 1, overflow = TextOverflow.Ellipsis) } }
}

/** 1.5.32: entregado en vista de lista o compacta (fila de lista con «Descargar cumplido» como ícono). */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
internal fun BotonesFilaEntregado(s: Servicio, i: Int, n: Int, compacta: Boolean, abrirFila: () -> Unit) {
    val ctx = LocalContext.current; val alc = rememberCoroutineScope()
    val accion: @Composable () -> Unit = { Row {
        com.custodiapp.campo.ui.ConAyuda(stringResource(R.string.descargar_informe)) {
            androidx.compose.material3.IconButton({ com.custodiapp.campo.ui.abrirDocServicio(ctx, alc, s, "reporte") }, shapes = androidx.compose.material3.IconButtonDefaults.shapes(), modifier = if (compacta) Modifier.size(36.dp) else Modifier) {
                Icon(Icons.Rounded.Download, stringResource(R.string.descargar_informe), Modifier.size(if (compacta) 18.dp else 24.dp)) } }
        com.custodiapp.campo.ui.ConAyuda(stringResource(R.string.descargar_cumplido)) {
            androidx.compose.material3.FilledTonalIconButton({ com.custodiapp.campo.ui.abrirDocServicio(ctx, alc, s, "cumplido") }, shapes = androidx.compose.material3.IconButtonDefaults.shapes(), modifier = if (compacta) Modifier.size(36.dp) else Modifier) {
                Icon(Icons.Rounded.TaskAlt, stringResource(R.string.descargar_cumplido), Modifier.size(if (compacta) 18.dp else 24.dp)) } } } }
    val docs = Campo.almacen.docs()
    if (compacta) FilaServicioCompacta(s, docs, i, n, accion = accion, abrir = abrirFila)
    else FilaServicioLista(s, docs, i, n, accion = accion, abrir = abrirFila)
}

/**
 * Barra flotante en forma de píldora (HorizontalFloatingToolbar de Material 3 Expressive) con las tres pestañas.
 * La elegida muestra su nombre; «Reportes» lleva una insignia con los pendientes de aprobación. El «+» va aparte (FAB Menu).
 */
@OptIn(ExperimentalMaterial3ExpressiveApi::class, ExperimentalMaterial3Api::class)
@Composable
private fun BarraFlotante(pestana: Int, elegir: (Int) -> Unit, barra: androidx.compose.material3.FloatingToolbarScrollBehavior, pendientes: Int, modifier: Modifier) {
    // 1.5.14: como la barra de Telegram (ícono y nombre en cada sección)
    com.custodiapp.campo.ui.BarraTelegram(listOf(com.custodiapp.campo.ui.ItemBarra(Icons.Rounded.LocalShipping, stringResource(R.string.servicios_tab)),
        com.custodiapp.campo.ui.ItemBarra(Icons.Rounded.Inbox, stringResource(R.string.reportes_tab), pendientes), com.custodiapp.campo.ui.ItemBarra(Icons.Rounded.TaskAlt, stringResource(R.string.entregados))), pestana, elegir, modifier)
}

/** FAB Menu: el «+» se transforma en «×» y despliega un elemento por servicio (ruta, guía y placa) y el chat con la sala. */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
private fun MenuReporte(servicios: List<Servicio>, e: Estado, reportar: (String) -> Unit, chat: () -> Unit, inicial: Boolean, modifier: Modifier) {
    var abierto by remember { mutableStateOf(inicial) }
    androidx.activity.compose.BackHandler(abierto) { abierto = false }
    androidx.compose.material3.FloatingActionButtonMenu(
        expanded = abierto, modifier = modifier, horizontalAlignment = Alignment.End,
        button = {
            androidx.compose.material3.ToggleFloatingActionButton(checked = abierto, onCheckedChange = { abierto = it }, containerColor = { com.custodiapp.campo.ui.Tono.morado }, containerCornerRadius = { 28.dp }) {
                val giro = checkedProgress * 135f
                Icon(Icons.Rounded.Add, stringResource(if (abierto) R.string.cancelar else R.string.nuevo_reporte), Modifier.graphicsLayer { rotationZ = giro }, tint = androidx.compose.ui.graphics.Color.White)
            }
        },
    ) {
        servicios.forEach { s ->
            FloatingActionButtonMenuItem(onClick = { abierto = false; reportar(s.id) },
                icon = { Icon(iconoEstado(s.estado), null) },
                text = { Text(s.rutaCorta(e.docs) + "  ·  " + s.placa.ifBlank { s.numero }, maxLines = 1) })
        }
        FloatingActionButtonMenuItem(onClick = { abierto = false; chat() }, icon = { Icon(Icons.Rounded.Chat, null) }, text = { Text(stringResource(R.string.chat_sala)) })
    }
}

/** Día y hora de ahora (se actualiza cada 20 s), en el formato elegido (12 o 24 h): «sáb, 28 nov · 12:38 a. m.». */
@Composable
private fun RelojHoy() {
    val ctx = LocalContext.current; var ahora by remember { mutableStateOf(System.currentTimeMillis()) }
    LaunchedEffect(Unit) { while (com.custodiapp.campo.ui.Movimiento.continuo) { kotlinx.coroutines.delay(20_000); ahora = System.currentTimeMillis() } }
    val z = java.time.Instant.ofEpochMilli(ahora).atZone(com.custodiapp.campo.data.Pref.zona); val loc = java.util.Locale.getDefault()
    val txt = java.time.format.DateTimeFormatter.ofPattern("EEE, d MMM", loc).format(z).replace(".", "") + " · " + java.time.format.DateTimeFormatter.ofPattern(if (com.custodiapp.campo.data.usa24(ctx)) "HH:mm" else "h:mm a", loc).format(z)
    Text(txt, style = MaterialTheme.typography.titleSmallEmphasized, color = MaterialTheme.colorScheme.primary)
}

/** Arriba a la derecha: conexión («Al día» / «3 por enviar» / «Sin conexión»), ubicación y versión de la app, en letra pequeña. */
@Composable
private fun EstadoArriba(e: Estado, enServicio: Boolean) {
    val (ic, txt, col) = when {
        !e.enLinea -> Triple(Icons.Rounded.CloudOff, stringResource(R.string.sin_conexion_corto), MaterialTheme.colorScheme.error)
        e.pendientes > 0 -> Triple(Icons.Rounded.CloudUpload, stringResource(R.string.por_enviar, e.pendientes), MaterialTheme.colorScheme.tertiary)
        else -> Triple(Icons.Rounded.CheckCircle, stringResource(R.string.al_dia), MaterialTheme.colorScheme.primary)
    }
    // 1.4.0: «por enviar» se toca y muestra qué falta (reportes, fotos, mensajes) con «Enviar ahora»; al vaciarse, «Todo enviado»
    var verCola by remember { mutableStateOf(false) }; val ctx = androidx.compose.ui.platform.LocalContext.current
    var antes by remember { mutableStateOf(e.pendientes) }; val msgTodo = stringResource(R.string.todo_enviado)
    LaunchedEffect(e.pendientes) { if (antes > 0 && e.pendientes == 0 && e.enLinea) android.widget.Toast.makeText(ctx, msgTodo, android.widget.Toast.LENGTH_SHORT).show(); antes = e.pendientes }
    if (verCola) ColaEnvios { verCola = false }
    // dos líneas cortas que caben en la barra (con tres se cortaban arriba y abajo)
    Column(Modifier.padding(end = 12.dp).clickable(enabled = e.pendientes > 0) { verCola = true }, horizontalAlignment = Alignment.End) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Icon(ic, null, Modifier.size(13.dp), tint = col); Spacer(Modifier.width(3.dp)); Text(txt, style = MaterialTheme.typography.labelSmall, color = col, maxLines = 1)
            if (enServicio) { Spacer(Modifier.width(8.dp)); IndicadorUbicacion(true, compacto = true) }
        }
        Text("v" + com.custodiapp.campo.BuildConfig.VERSION_NAME, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant, maxLines = 1)
    }
}

/** 1.4.0: lo que espera enviarse (se envía solo apenas hay señal; nada se pierde). */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
private fun ColaEnvios(cerrar: () -> Unit) {
    val c = remember { Campo.almacen.cola() }
    val L = (0 until c.length()).map { c.getJSONObject(it) }.map { o ->
        val path = o.optString("path")
        when {
            o.optString("k") == "foto" -> Icons.Rounded.Image to R.string.cola_foto
            path.startsWith("propuestas/") -> Icons.Rounded.Description to R.string.cola_reporte
            path.startsWith("chats/") -> Icons.Rounded.Chat to R.string.cola_mensaje
            else -> Icons.Rounded.Sync to R.string.cola_otro
        }
    }.groupingBy { it }.eachCount()
    androidx.compose.material3.ModalBottomSheet(onDismissRequest = cerrar) {
        Column(Modifier.fillMaxWidth().padding(start = 20.dp, end = 20.dp, bottom = 28.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Text(stringResource(R.string.cola_titulo), style = MaterialTheme.typography.titleLargeEmphasized)
            Text(stringResource(R.string.cola_ayuda), style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
            L.forEach { (k, n) -> Row(verticalAlignment = Alignment.CenterVertically) { androidx.compose.material3.Icon(k.first, null); Spacer(Modifier.width(12.dp)); Text(stringResource(k.second) + " × " + n, style = MaterialTheme.typography.titleMedium) } }
            androidx.compose.material3.Button(onClick = { Campo.pronto(); cerrar() }, modifier = Modifier.fillMaxWidth().height(52.dp), shapes = androidx.compose.material3.ButtonDefaults.shapes()) {
                androidx.compose.material3.Icon(Icons.Rounded.CloudUpload, null); Spacer(Modifier.width(8.dp)); Text(stringResource(R.string.enviar_ahora))
            }
        }
    }
}


/** 1.5.3: fila de la vista de lista (custodio y sala): estado con su color, cliente, ruta. */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
internal fun FilaServicioLista(s: Servicio, docs: org.json.JSONObject, i: Int, n: Int, pendiente: Boolean = false, accion: (@Composable () -> Unit)? = null, abrir: () -> Unit) {
    ListItem(
        onClick = abrir, shapes = ListItemDefaults.segmentedShapes(i, n), contentPadding = PaddingValues(horizontal = 14.dp, vertical = 8.dp), colors = com.custodiapp.campo.ui.coloresSegmentoEstado(s.estado),
        leadingContent = { FormaEstado(s.estado, 40) },
        overlineContent = { Text(listOf(s.numero, nombreEstado(s.estado), s.cliente).filter { it.isNotBlank() }.joinToString(" · "), maxLines = 1, overflow = TextOverflow.Ellipsis) },
        supportingContent = { Text(listOf(s.placa, s.persona("escolta"), s.ubicacion).filter { it.isNotBlank() }.joinToString(" · ").ifBlank { s.rutaLarga() }, maxLines = 1, overflow = TextOverflow.Ellipsis) },
        trailingContent = { if (accion != null) accion() else if (pendiente) androidx.compose.material3.Badge(containerColor = com.custodiapp.campo.ui.Tono.naranja, contentColor = androidx.compose.ui.graphics.Color.White) { Text("!") } else Icon(Icons.AutoMirrored.Rounded.ArrowForward, null) },
    ) { Text(s.rutaCorta(docs), style = MaterialTheme.typography.titleLargeEmphasized, maxLines = 1) }
}

/** 1.5.19: vista compacta (una fila por servicio, como Google Drive): ícono de estado, ruta y guía · placa; para ver muchos servicios a la vez. */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
internal fun FilaServicioCompacta(s: Servicio, docs: org.json.JSONObject, i: Int, n: Int, pendiente: Boolean = false, accion: (@Composable () -> Unit)? = null, abrir: () -> Unit) {
    // 1.5.22: fila propia (el ListItem segmentado dejaba mucho alto vacío abajo): una línea de ruta y otra de guía, centradas y juntas.
    val g = 18.dp; val c = 4.dp
    val forma = androidx.compose.foundation.shape.RoundedCornerShape(if (i == 0) g else c, if (i == 0) g else c, if (i == n - 1) g else c, if (i == n - 1) g else c)
    val fondo = androidx.compose.ui.graphics.lerp(MaterialTheme.colorScheme.surfaceContainerHigh, com.custodiapp.campo.ui.colorEstado(s.estado).first, 0.4f)
    androidx.compose.material3.Surface(onClick = abrir, shape = forma, color = fondo, modifier = Modifier.fillMaxWidth()) {
        Row(Modifier.padding(horizontal = 12.dp, vertical = 8.dp), verticalAlignment = Alignment.CenterVertically) {
            FormaEstado(s.estado, 28)
            Spacer(Modifier.width(10.dp))
            Column(Modifier.weight(1f)) {
                Text(s.rutaCorta(docs), style = MaterialTheme.typography.titleSmallEmphasized, maxLines = 1, overflow = TextOverflow.Ellipsis)
                Text(listOf(s.numero, s.placa, s.cliente).filter { it.isNotBlank() }.joinToString(" · "), style = MaterialTheme.typography.bodySmall, maxLines = 1, overflow = TextOverflow.Ellipsis, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
            if (pendiente) androidx.compose.material3.Badge(containerColor = com.custodiapp.campo.ui.Tono.naranja, contentColor = androidx.compose.ui.graphics.Color.White) { Text("!") }
            accion?.invoke()
        }
    }
}
