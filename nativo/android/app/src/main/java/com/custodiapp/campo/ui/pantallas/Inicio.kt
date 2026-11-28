package com.custodiapp.campo.ui.pantallas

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
fun PantallaInicio(e: Estado, abrirChat: () -> Unit = {}, reportar: (String) -> Unit = {}, abrir: (String) -> Unit) {
    val perfil = e.docs.optJSONObject("perfiles/" + Campo.almacen.uid) ?: JSONObject()
    val nombre = perfil.optString("nombre").ifEmpty { Campo.almacen.nombre }.substringBefore(' ')
    val servicios = misServicios(e.docs, perfil)
    var pestana by remember { mutableIntStateOf(0) }; var busca by remember { mutableStateOf("") }; var salir by remember { mutableStateOf(false) }; var actualizando by remember { mutableStateOf(false) }
    val desp = TopAppBarDefaults.exitUntilCollapsedScrollBehavior(); val alc = rememberCoroutineScope(); val tirar = rememberPullToRefreshState()
    // barra flotante (Material 3 Expressive): se esconde al bajar por la lista y vuelve al subir
    val barra = androidx.compose.material3.FloatingToolbarDefaults.exitAlwaysScrollBehavior(exitDirection = androidx.compose.material3.FloatingToolbarExitDirection.Bottom)
    Scaffold(
        modifier = Modifier.nestedScroll(desp.nestedScrollConnection).nestedScroll(barra),
        topBar = {
            MediumFlexibleTopAppBar(
                title = { Text(stringResource(R.string.hola, nombre), style = MaterialTheme.typography.headlineLargeEmphasized, maxLines = 1, overflow = TextOverflow.Ellipsis) },
                subtitle = { Text(stringResource(R.string.app_nombre), style = MaterialTheme.typography.titleSmallEmphasized, color = MaterialTheme.colorScheme.primary) },
                actions = { IconButton({ salir = true }) { Icon(Icons.AutoMirrored.Rounded.Logout, stringResource(R.string.salir)) } },
                scrollBehavior = desp,
            )
        },
    ) { pad ->
        PullToRefreshBox(
            isRefreshing = actualizando, onRefresh = { actualizando = true; alc.launch { Campo.sincronizar(); actualizando = false } },
            modifier = Modifier.fillMaxSize().padding(top = pad.calculateTopPadding()), state = tirar,
            indicator = { PullToRefreshDefaults.LoadingIndicator(state = tirar, isRefreshing = actualizando, modifier = Modifier.align(Alignment.TopCenter)) },
        ) {
            LazyColumn(Modifier.fillMaxSize(), contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 4.dp, bottom = pad.calculateBottomPadding() + 120.dp), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                item { ChipConexion(e); Spacer(Modifier.height(4.dp)) }
                if (pestana == 0) {
                    item(key = "sala") { Box(Modifier.animateItem().aparecer(0)) { TarjetaSala(e, servicios.firstNotNullOfOrNull { it.operador }, abrirChat) }; Spacer(Modifier.height(8.dp)) }
                    if (servicios.isEmpty()) item { Vacio(stringResource(R.string.sin_servicios)) }
                    val (hero, resto) = servicios.firstOrNull() to servicios.drop(1)
                    hero?.let { s -> item(key = "hero") { Box(Modifier.animateItem().aparecer(1)) { Protagonista(s, s.rutaCorta(e.docs)) { abrir(s.id) } }; Spacer(Modifier.height(8.dp)) } }
                    itemsIndexed(resto, key = { _, s -> s.id }) { i, s ->
                        ListItem(
                            modifier = Modifier.animateItem().aparecer(i + 2),
                            onClick = { abrir(s.id) }, shapes = ListItemDefaults.segmentedShapes(i, resto.size), contentPadding = PaddingValues(horizontal = 14.dp, vertical = 8.dp), colors = com.custodiapp.campo.ui.coloresSegmento(),
                            leadingContent = { FormaEstado(s.estado, 38) },
                            supportingContent = { Column { Text(s.rutaLarga(), maxLines = 1, overflow = TextOverflow.Ellipsis); Text(listOf(stringResource(R.string.guia) + " " + s.numero, s.placa, nombreEstado(s.estado)).filter { it.isNotBlank() }.joinToString(" · "), style = MaterialTheme.typography.bodySmall) } },
                            trailingContent = { Icon(Icons.AutoMirrored.Rounded.ArrowForward, null) },
                        ) { Text(s.rutaCorta(e.docs), style = MaterialTheme.typography.headlineSmallEmphasized, maxLines = 1) }
                    }
                } else if (pestana == 2) {
                    item(key = "busca") { OutlinedTextField(busca, { busca = it }, placeholder = { Text(stringResource(R.string.buscar_entregados)) }, singleLine = true, modifier = Modifier.fillMaxWidth().padding(bottom = 8.dp), shape = MaterialTheme.shapes.extraLarge, leadingIcon = { Icon(Icons.Rounded.Search, null) }) }
                    val E = entregados(e.docs, perfil, busca)
                    if (E.isEmpty()) item { Vacio(stringResource(R.string.sin_entregados)) }
                    itemsIndexed(E, key = { _, s -> "e" + s.id }) { i, s -> Box(Modifier.animateItem().aparecer(i)) { FilaEntregado(s, i, E.size) } }
                } else {
                    val activos = servicios.map { it.id }.toSet()
                    val P = propuestas(e.docs, Campo.almacen.uid).filter { it.second.optString("servicioId") in activos }
                    if (P.isEmpty()) item { Vacio("—") }
                    itemsIndexed(P, key = { _, p -> p.first }) { i, (_, p) ->
                        val rev = p.optString("rev")
                        ListItem(
                            modifier = Modifier.animateItem().aparecer(i),
                            onClick = {}, shapes = ListItemDefaults.segmentedShapes(i, P.size), contentPadding = PaddingValues(horizontal = 14.dp, vertical = 8.dp), colors = com.custodiapp.campo.ui.coloresSegmento(),
                            leadingContent = { FormaEstado(p.optString("estado"), 38) },
                            overlineContent = { Text(listOf(stringResource(R.string.guia) + " " + p.optString("numero"), p.optString("t").take(16).replace('T', ' ')).joinToString(" · ")) },
                            supportingContent = {
                                Column {
                                    if (p.optString("ubicacion").isNotBlank()) Text(p.optString("ubicacion"), maxLines = 1, overflow = TextOverflow.Ellipsis)
                                    Text(when (rev) { "aprobado" -> stringResource(R.string.rev_aprobado); "rechazado" -> stringResource(R.string.rev_rechazado); else -> stringResource(R.string.rev_pendiente) },
                                        style = MaterialTheme.typography.labelLargeEmphasized, color = if (rev == "rechazado") MaterialTheme.colorScheme.error else MaterialTheme.colorScheme.primary)
                                    if (rev == "rechazado" && p.optString("motivo").isNotBlank()) Text(stringResource(R.string.motivo, p.optString("motivo")))
                                }
                            },
                        ) { Text(nombreNovedad(p.optString("novedadTipo")), style = MaterialTheme.typography.titleMediumEmphasized) }
                    }
                }
            }
            BarraFlotante(pestana, { pestana = it }, barra, servicios.firstOrNull()?.let { s -> { reportar(s.id) } }, abrirChat, Modifier.align(Alignment.BottomCenter).padding(bottom = pad.calculateBottomPadding() + 16.dp))
        }
    }
    if (salir) AlertDialog(onDismissRequest = { salir = false },
        title = { Text(stringResource(R.string.salir)) },
        text = { if (e.pendientes > 0) Text(stringResource(R.string.salir_pend, e.pendientes)) },
        confirmButton = { TextButton({ salir = false; alc.launch { Campo.salir() } }) { Text(stringResource(R.string.salir)) } },
        dismissButton = { TextButton({ salir = false }) { Text(stringResource(R.string.cancelar)) } })
}

@Composable
private fun Vacio(t: String) { Text(t, Modifier.padding(24.dp), style = MaterialTheme.typography.bodyLarge, color = MaterialTheme.colorScheme.onSurfaceVariant) }

/** El servicio en curso, protagonista: gran contenedor de color, forma de estado grande y un botón que se deforma al tocarlo. */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun Protagonista(s: Servicio, corta: String, alTocar: () -> Unit) {
    val (fondo, tinta) = colorEstado(s.estado)
    Card(onClick = alTocar, shape = MaterialTheme.shapes.extraLarge, colors = CardDefaults.cardColors(containerColor = fondo, contentColor = tinta), modifier = Modifier.fillMaxWidth()) {
        Column(Modifier.padding(horizontal = 18.dp, vertical = 16.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                // la forma del estado gira despacio mientras el servicio va en ruta (movimiento sutil, como los íconos de Material 3 Expressive)
                val giro = androidx.compose.animation.core.rememberInfiniteTransition(label = "giro").animateFloat(0f, if (s.estado == "ruta" && com.custodiapp.campo.ui.Movimiento.continuo) 360f else 0f, androidx.compose.animation.core.infiniteRepeatable(androidx.compose.animation.core.tween(14000, easing = androidx.compose.animation.core.LinearEasing)), label = "g")
                Box(Modifier.size(52.dp), contentAlignment = Alignment.Center) {
                    Box(Modifier.size(52.dp).graphicsLayer { rotationZ = giro.value }.background(tinta, MaterialShapes.SoftBurst.toShape()))
                    Icon(iconoEstado(s.estado), null, tint = fondo, modifier = Modifier.size(26.dp))
                }
                Spacer(Modifier.width(14.dp))
                Column {
                    Text(nombreEstado(s.estado), style = MaterialTheme.typography.titleLargeEmphasized)
                    Text(stringResource(R.string.guia) + " " + s.numero + " · " + s.placa, style = MaterialTheme.typography.bodyMedium)
                }
            }
            // ruta abreviada en grande (VRS → SAT) y la completa debajo, más pequeña
            Text(corta, style = MaterialTheme.typography.displaySmallEmphasized, maxLines = 1)
            Text(s.rutaLarga(), style = MaterialTheme.typography.bodyLarge, maxLines = 2, overflow = TextOverflow.Ellipsis)
            if (s.ubicacion.isNotBlank()) Row(verticalAlignment = Alignment.CenterVertically) {
                Icon(Icons.Rounded.Place, null, Modifier.size(18.dp)); Spacer(Modifier.width(4.dp)); Text(s.ubicacion, style = MaterialTheme.typography.bodyLarge, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
            val (fR, eR) = com.custodiapp.campo.ui.rememberRebote()
            Button(onClick = alTocar, shapes = ButtonDefaults.shapes(), interactionSource = fR, modifier = Modifier.fillMaxWidth().padding(top = 4.dp).then(eR), colors = ButtonDefaults.buttonColors(containerColor = tinta, contentColor = fondo)) {
                Text(stringResource(R.string.ver_servicio), style = MaterialTheme.typography.titleMedium)
                Spacer(Modifier.width(8.dp)); Icon(Icons.AutoMirrored.Rounded.ArrowForward, null)
            }
        }
    }
}

/** Servicio entregado: ruta, guía, fecha de entrega y «Descargar cumplido» (pantalla de descarga del enlace público, como en el correo). */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
private fun FilaEntregado(s: Servicio, i: Int, n: Int) {
    val ctx = LocalContext.current; val cum = enlaceCumplido(Campo.almacen.servidor, s)
    ListItem(onClick = { abrir(ctx, enlaceSeguimiento(Campo.almacen.servidor, s)) }, enabled = true, shapes = ListItemDefaults.segmentedShapes(i, n), colors = com.custodiapp.campo.ui.coloresSegmento(),
        contentPadding = PaddingValues(horizontal = 14.dp, vertical = 8.dp),
        leadingContent = { FormaEstado("entregado", 38) },
        overlineContent = { Text(s.entregadoEn.take(16).replace('T', ' ')) },
        supportingContent = {
            Column {
                Text(listOf(stringResource(R.string.guia) + " " + s.numero, s.placa, s.cliente).filter { it.isNotBlank() }.joinToString(" · "), maxLines = 2, overflow = TextOverflow.Ellipsis)
                if (cum.isNotEmpty()) FilledTonalButton({ abrir(ctx, cum) }, shapes = ButtonDefaults.shapes(), modifier = Modifier.padding(top = 4.dp)) { Icon(Icons.Rounded.Download, null, Modifier.size(18.dp)); Text(" " + stringResource(R.string.descargar_cumplido)) }
                else Text(stringResource(R.string.sin_cumplido), style = MaterialTheme.typography.bodySmall)
            }
        },
    ) { Column { Text(s.rutaCorta(Campo.almacen.docs()), style = MaterialTheme.typography.titleLargeEmphasized, maxLines = 1); Text(s.rutaLarga(), style = MaterialTheme.typography.bodySmall, maxLines = 1, overflow = TextOverflow.Ellipsis) } }
}

/**
 * Barra flotante en forma de píldora (HorizontalFloatingToolbar de Material 3 Expressive) con las tres pestañas y, pegado a ella,
 * el botón de reporte del servicio en curso (o el chat con la sala si no hay servicio). La pestaña elegida muestra su nombre.
 */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
private fun BarraFlotante(pestana: Int, elegir: (Int) -> Unit, barra: androidx.compose.material3.FloatingToolbarScrollBehavior, reportar: (() -> Unit)?, chat: () -> Unit, modifier: Modifier) {
    val (fF, eF) = com.custodiapp.campo.ui.rememberRebote()
    androidx.compose.material3.HorizontalFloatingToolbar(
        expanded = true, modifier = modifier, scrollBehavior = barra,
        colors = androidx.compose.material3.FloatingToolbarDefaults.vibrantFloatingToolbarColors(),
        floatingActionButton = {
            androidx.compose.material3.FloatingToolbarDefaults.VibrantFloatingActionButton(onClick = { reportar?.invoke() ?: chat() }, modifier = eF, interactionSource = fF) {
                Icon(if (reportar != null) Icons.Rounded.AddComment else Icons.Rounded.Chat, stringResource(if (reportar != null) R.string.nuevo_reporte else R.string.chat_sala))
            }
        },
    ) {
        listOf(Triple(Icons.Rounded.LocalShipping, R.string.servicios_tab, 0), Triple(Icons.Rounded.Inbox, R.string.reportes_tab, 1), Triple(Icons.Rounded.TaskAlt, R.string.entregados, 2)).forEach { (ic, txt, i) ->
            val sel = pestana == i
            val fondo by androidx.compose.animation.animateColorAsState(if (sel) MaterialTheme.colorScheme.onPrimaryContainer.copy(alpha = .14f) else androidx.compose.ui.graphics.Color.Transparent, label = "pest")
            val (fP, eP) = com.custodiapp.campo.ui.rememberRebote()
            androidx.compose.material3.Surface(onClick = { elegir(i) }, shape = MaterialTheme.shapes.extraLarge, color = fondo, interactionSource = fP, modifier = eP.animateContentSize(androidx.compose.animation.core.spring(dampingRatio = 0.7f, stiffness = 500f))) {
                Row(Modifier.padding(horizontal = 12.dp, vertical = 10.dp), verticalAlignment = Alignment.CenterVertically) {
                    Icon(ic, stringResource(txt))
                    if (sel) { Spacer(Modifier.width(6.dp)); Text(stringResource(txt), style = MaterialTheme.typography.labelLargeEmphasized, maxLines = 1) }
                }
            }
        }
    }
}
