package com.custodiapp.campo.ui.pantallas

import androidx.compose.material.icons.rounded.TaskAlt
import androidx.compose.material.icons.rounded.Download
import androidx.compose.animation.core.Animatable
import androidx.compose.animation.core.tween
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.ExperimentalLayoutApi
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
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.ArrowBack
import androidx.compose.material.icons.rounded.Call
import androidx.compose.material.icons.rounded.CheckCircle
import androidx.compose.material.icons.rounded.Draw
import androidx.compose.material.icons.rounded.History
import androidx.compose.material.icons.rounded.HourglassTop
import androidx.compose.material.icons.rounded.LocalParking
import androidx.compose.material.icons.rounded.Navigation
import androidx.compose.material.icons.rounded.PlayArrow
import androidx.compose.material.icons.rounded.QrCodeScanner
import androidx.compose.material.icons.rounded.Send
import androidx.compose.material.icons.rounded.Sos
import androidx.compose.material.icons.rounded.Warning
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularWavyProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ExperimentalMaterial3ExpressiveApi
import androidx.compose.material3.FilledIconButton
import androidx.compose.material3.FilledTonalButton
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.MediumFlexibleTopAppBar
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Scaffold
import androidx.compose.material3.SnackbarHost
import androidx.compose.material3.SnackbarHostState
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.input.nestedscroll.nestedScroll
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.hapticfeedback.HapticFeedbackType
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalHapticFeedback
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.custodiapp.campo.R
import androidx.compose.ui.draw.drawBehind
import androidx.compose.foundation.layout.heightIn
import androidx.compose.material.icons.rounded.Business
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.material.icons.rounded.TripOrigin
import androidx.compose.material.icons.rounded.KeyboardArrowDown
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.ErrorApi
import com.custodiapp.campo.data.Estado
import com.custodiapp.campo.data.Servicio
import com.custodiapp.campo.data.avisos
import com.custodiapp.campo.data.enOrigen
import com.custodiapp.campo.data.enlaceNavegar
import com.custodiapp.campo.data.entregaPendiente
import com.custodiapp.campo.data.inicioRuta
import com.custodiapp.campo.data.marca
import com.custodiapp.campo.data.operador
import com.custodiapp.campo.data.origenCoords
import com.custodiapp.campo.data.destinoCoords
import com.custodiapp.campo.data.paradaProx
import com.custodiapp.campo.data.propuestas
import com.custodiapp.campo.data.reportesDe
import com.custodiapp.campo.data.rutaCorta
import com.custodiapp.campo.data.rutaLarga
import com.custodiapp.campo.data.avance
import com.custodiapp.campo.data.origenDir
import com.custodiapp.campo.data.destinoDir
import com.custodiapp.campo.data.destinoExactoCoords
import com.custodiapp.campo.data.manifiesto
import com.custodiapp.campo.ui.aparecer
import com.custodiapp.campo.ui.TarjetaCamion
import com.custodiapp.campo.ui.TarjetaRecorrido
import com.custodiapp.campo.ui.LineaParadas
import com.custodiapp.campo.ui.VehiculoCustodio
import androidx.compose.animation.animateContentSize
import androidx.compose.foundation.clickable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import com.custodiapp.campo.ui.FormaEstado
import com.custodiapp.campo.ui.nombreEstado
import com.custodiapp.campo.ui.nombreNovedad
import com.google.mlkit.vision.codescanner.GmsBarcodeScanning
import kotlinx.coroutines.launch

/** Modo del formulario de reporte que abre cada botón. */
enum class Modo { REPORTE, PARADA, ENTREGA, ESPERA, INICIO }

/*
 * Detalle del servicio con los botones del panel web del custodio, por orden de importancia según el momento:
 * antes de llegar al origen «Navegar a la salida» y «Ya estoy en el punto de salida»; en el origen, el reporte de inicio;
 * en ruta primero «Enviar reporte» (el más grande), luego «Navegar al destino», «Registrar entrega», parada, precinto, pánico e historial.
 */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class, ExperimentalLayoutApi::class)
@Composable
fun PantallaServicio(e: Estado, sid: String, volver: () -> Unit, historial: () -> Unit = {}, chat: () -> Unit = {}, navegar: (String) -> Unit = {}, reportar: (Modo) -> Unit) {
    val d = e.docs.optJSONObject("servicios/$sid") ?: run { volver(); return }
    val s = Servicio(sid, d); val ctx = LocalContext.current
    val aviso = remember { SnackbarHostState() }; val alc = rememberCoroutineScope()
    val props = propuestas(e.docs, Campo.almacen.uid).map { it.second }
    val ultimaProp = propuestas(e.docs, Campo.almacen.uid).firstOrNull { it.second.optString("servicioId") == sid }?.second
    val enRuta = s.enRuta; val origen = enOrigen(s, props); val antes = !enRuta && !origen
    // 1.5.36: antes de salir (y al iniciar) se guardan la ruta y el mapa del recorrido para navegar sin señal
    var mapaEst by remember { mutableStateOf(com.custodiapp.campo.data.MapaSinSenal.estado[sid]) }
    androidx.compose.runtime.LaunchedEffect(sid, s.estado) { if (s.estado != "entregado" && com.custodiapp.campo.data.MapaSinSenal.extremos(e.docs, s) != null) {
        if (com.custodiapp.campo.data.MapaSinSenal.estado[sid] != "listo") mapaEst = "guardando"
        com.custodiapp.campo.data.MapaSinSenal.precargar(ctx, e.docs, s); mapaEst = com.custodiapp.campo.data.MapaSinSenal.estado[sid] } }
    // 1.5.38: si otro del servicio (o yo) ya envió esta llegada o salida de parada y espera aprobación, el botón lo dice y no deja repetirla
    val paradaEspera = s.d.optJSONObject("paradaPend")?.takeIf { p -> com.custodiapp.campo.data.paradaProx(s)?.let { (i, a) -> p.optInt("i", -9) == i && p.optString("a") == a } == true }
    val msgEspera = paradaEspera?.let { stringResource(R.string.parada_espera, it.optString("por").ifBlank { "—" }) }.orEmpty()
    val msgOk = stringResource(R.string.panico_enviado); val msgMal = stringResource(R.string.panico_error)
    val precOk = stringResource(R.string.precinto_ok, "%s"); val precMal = stringResource(R.string.precinto_mal, "%s")
    val lista = androidx.compose.foundation.lazy.rememberLazyListState(); val desp = androidx.compose.material3.TopAppBarDefaults.pinnedScrollBehavior()
    // el botón flotante se achica a solo ícono mientras se desplaza la pantalla y se vuelve a abrir al parar
    val fabAbierto by androidx.compose.runtime.remember { androidx.compose.runtime.derivedStateOf { !lista.isScrollInProgress } }
    Scaffold(
        modifier = Modifier.nestedScroll(desp.nestedScrollConnection),
        floatingActionButton = {
            if (s.estado != "entregado") {
                val (fF, eF) = com.custodiapp.campo.ui.rememberRebote()
                val paso = com.custodiapp.campo.data.modoReporte(s, props)
                androidx.compose.material3.MediumExtendedFloatingActionButton(
                    text = { Text(if (paso == "PARADA" && paradaEspera != null) stringResource(R.string.reanudar_espera) else stringResource(when (paso) { "REPORTE" -> R.string.enviar_reporte_btn; "PARADA" -> R.string.reanudar_marcha; "INICIO" -> R.string.iniciar_ruta; else -> R.string.fab_en_salida }), maxLines = 1, style = MaterialTheme.typography.titleMediumEmphasized) },
                    icon = { Icon(when (paso) { "ESPERA" -> Icons.Rounded.HourglassTop; "INICIO", "PARADA" -> Icons.Rounded.PlayArrow; else -> Icons.Rounded.Send }, null) }, onClick = { if (paso == "PARADA" && paradaEspera != null) alc.launch { aviso.showSnackbar(msgEspera) } else reportar(Modo.valueOf(paso)) }, expanded = fabAbierto,
                    // 1.4.0: el botón de abajo sigue la secuencia: «Ya estoy en el punto de salida» (naranja) → «Iniciar ruta» (azul) → «Enviar reporte»
                    containerColor = when (paso) { "ESPERA", "PARADA" -> com.custodiapp.campo.ui.Tono.naranja; "INICIO" -> com.custodiapp.campo.ui.Tono.azul; else -> com.custodiapp.campo.ui.Tono.morado },
                    contentColor = androidx.compose.ui.graphics.Color.White,
                    modifier = eF, interactionSource = fF)
            }
        },
        topBar = {
            // 1.3.2: una sola fila a la altura del botón atrás: logo del cliente, el cliente y la ruta abreviada (gana espacio)
            androidx.compose.material3.TopAppBar(scrollBehavior = desp,
                title = { Row(verticalAlignment = Alignment.CenterVertically) {
                    com.custodiapp.campo.ui.LogoFoto(s.d.optString("clienteLogo"), 40.dp, Icons.Rounded.Business, MaterialTheme.colorScheme.primaryContainer, MaterialTheme.colorScheme.onPrimaryContainer)
                    Spacer(Modifier.width(10.dp))
                    Column {
                        if (s.cliente.isNotBlank()) Text(s.cliente, style = MaterialTheme.typography.labelLargeEmphasized, color = MaterialTheme.colorScheme.primary, maxLines = 1, overflow = TextOverflow.Ellipsis)
                        Text(s.rutaCorta(e.docs), style = MaterialTheme.typography.titleLargeEmphasized, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    }
                } },
                navigationIcon = { com.custodiapp.campo.ui.BotonAtras(volver) }
            )        },
        snackbarHost = { SnackbarHost(aviso) },
    ) { pad ->
        LazyColumn(Modifier.fillMaxSize().padding(top = pad.calculateTopPadding()), state = lista, contentPadding = PaddingValues(16.dp, 4.dp, 16.dp, 120.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            // 1.3.3 (pedido del dueño): primero la guía y los precintos, después el estado y el avance
            item {
                Column(Modifier.aparecer(0), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    com.custodiapp.campo.ui.GuiaBarras(s.numero)
                    com.custodiapp.campo.ui.Sellos(s.precintos, stringResource(R.string.sin_precinto), stringResource(R.string.precinto))
                }
            }
            // estado actual
            item {
                Card(shape = MaterialTheme.shapes.extraLarge, colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.primaryContainer), modifier = Modifier.aparecer(0)) {
                    Row(Modifier.padding(horizontal = 16.dp, vertical = 12.dp).fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                        FormaEstado(s.estado, 48); Spacer(Modifier.width(12.dp))
                        Column(Modifier.weight(1f)) {
                            Text(nombreEstado(s.estado), style = MaterialTheme.typography.titleLargeEmphasized)
                            Text(stringResource(R.string.ultima_ubicacion) + ": " + s.ubicacion.ifBlank { stringResource(R.string.sin_reportar) }, style = MaterialTheme.typography.bodyMedium, maxLines = 2, overflow = TextOverflow.Ellipsis)
                            if (s.actualizado.isNotBlank()) Text(com.custodiapp.campo.data.fechaHora(s.actualizado, ctx), style = MaterialTheme.typography.labelSmall)
                        }
                    }
                }
            }
            // guía con código de barras, precintos como sellos y avance del servicio (como la tarjeta de la web)
            item {
                Column(Modifier.aparecer(1), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    com.custodiapp.campo.ui.ProgresoServicio(s.avance(Campo.almacen.ultimaPos.ifEmpty { reportesDe(e.docs, s.id).firstOrNull { it.optString("coords").isNotEmpty() }?.optString("coords").orEmpty() }), if (s.inicioRuta.isEmpty()) stringResource(R.string.sin_iniciar) else s.origen.substringBefore(" ("), s.destino.substringBefore(" ("), com.custodiapp.campo.data.estadosParadas(s))
                    ultimaProp?.let { p -> Text(stringResource(R.string.ultimo_enviado, com.custodiapp.campo.data.fechaHora(p.optString("t"), ctx), revTxt(p.optString("rev"))), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant) }
                }
            }
            // avisos de vía de la sala
            s.avisos().forEach { a ->
                item {
                    val crit = a.optString("nivel") == "crit"
                    Card(colors = CardDefaults.cardColors(containerColor = if (crit) MaterialTheme.colorScheme.errorContainer else MaterialTheme.colorScheme.tertiaryContainer), shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth()) {
                        // 1.5.32: a todo el ancho y el lugar en su propia línea (antes se cortaba)
                        Row(Modifier.fillMaxWidth().padding(12.dp)) {
                            Icon(Icons.Rounded.Warning, null); Spacer(Modifier.width(8.dp))
                            Column(Modifier.weight(1f)) { Text(stringResource(R.string.aviso_via), style = MaterialTheme.typography.titleSmallEmphasized)
                                a.optString("lugar").takeIf { it.isNotBlank() }?.let { Text("📍 $it", style = MaterialTheme.typography.labelLarge) }
                                Text(a.optString("texto"), style = MaterialTheme.typography.bodyMedium)
                                Text(a.optString("por").ifBlank { stringResource(R.string.sala_nombre) } + " · " + com.custodiapp.campo.data.fechaHora(a.optString("t"), ctx), style = MaterialTheme.typography.labelSmall) }
                        }
                    }
                }
            }
            // ACCIONES, en el orden del panel web
            item {
                Column(Modifier.aparecer(2), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                    if (s.estado != "entregado") mapaEst?.let { st -> Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(horizontal = 4.dp)) {
                        if (st == "guardando") androidx.compose.material3.CircularProgressIndicator(Modifier.size(14.dp), strokeWidth = 2.dp)
                        else Icon(if (st == "listo") Icons.Rounded.CheckCircle else Icons.Rounded.Warning, null, Modifier.size(16.dp), tint = if (st == "listo") com.custodiapp.campo.ui.Tono.verde else com.custodiapp.campo.ui.Tono.naranja)
                        Spacer(Modifier.width(6.dp))
                        Text(stringResource(when (st) { "guardando" -> R.string.mapa_guardando; "listo" -> R.string.mapa_listo; else -> R.string.mapa_sin }), style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant) } }
                    if (s.estado != "entregado") {
                        if (antes) {
                            if (s.origenCoords.isNotBlank() || s.origen.isNotBlank()) Accion(Icons.Rounded.Navigation, stringResource(R.string.navegar_salida), color = "salida") { navegar("salida") }
                        }
                        // 1.4.0: «Ya estoy en el punto de salida» e «Iniciar ruta» van en el botón de abajo, en secuencia (pedido del dueño).
                        // Antes de salir, cualquier incidencia (varado, suspendido, en espera, carga no lista) se reporta aquí.
                        if (!enRuta) Accion(Icons.Rounded.Warning, stringResource(R.string.reportar_novedad)) { reportar(Modo.REPORTE) }
                        // «Enviar reporte» es el botón flotante de abajo (siempre a mano)
                        if (enRuta) {
                            NavegarDividido(s, navegar)
                            val pend = entregaPendiente(s, props)
                            Accion(Icons.Rounded.CheckCircle, stringResource(if (pend) R.string.entrega_pendiente else R.string.registrar_entrega), activo = !pend, color = "entrega") { reportar(Modo.ENTREGA) }
                            // 1.3.1: con paradas programadas, un botón «Paradas · n/N» abre la hoja con todas y sus botones; sin paradas, «Registrar parada»
                            if (s.paradas.isNotEmpty()) BotonParadas(s, enRuta) { if (paradaEspera != null) alc.launch { aviso.showSnackbar(msgEspera) } else reportar(Modo.PARADA) }
                            else Accion(Icons.Rounded.LocalParking, stringResource(R.string.registrar_parada), color = "ruta") { reportar(Modo.PARADA) }
                        }
                        // «Escanear precinto» ya no va suelto: se verifica en la entrega («Precintos al llegar») y al cambiarlo en un reporte
                    }
                    // 1.5.35: entregado: el cumplido y el informe a la mano (antes no aparecían en el servicio entregado)
                    if (s.estado == "entregado") {
                        Accion(androidx.compose.material.icons.Icons.Rounded.TaskAlt, stringResource(R.string.descargar_cumplido), color = "entrega") { com.custodiapp.campo.ui.abrirDocServicio(ctx, alc, s, "cumplido") }
                        Accion(androidx.compose.material.icons.Icons.Rounded.Download, stringResource(R.string.descargar_informe), tono = true) { com.custodiapp.campo.ui.abrirDocServicio(ctx, alc, s, "reporte") }
                    }
                    BotonPanico { com.custodiapp.campo.gps.GpsServicio.panico(ctx); alc.launch { val m = try { Campo.panico(sid); msgOk } catch (x: ErrorApi) { msgMal }; aviso.showSnackbar(m) } }
                    Accion(Icons.Rounded.History, stringResource(R.string.ver_historial)) { historial() }
                }
            }
            // 1.3.0: el camión resaltado, el equipo con la placa y el vehículo del custodio, la salida y la entrega con sus íconos, y las paradas
            item { TarjetaCamion(s.placa, s.marca, s.d.optString("carga")) }
            // convoy: los demás camiones que salen con este (el reporte puede ir a todos; la entrega, a cada uno)
            val cv = com.custodiapp.campo.data.convoyDe(e.docs, e.docs.optJSONObject("perfiles/" + Campo.almacen.uid) ?: org.json.JSONObject(), s)
            if (cv.isNotEmpty()) item {
                Card(shape = MaterialTheme.shapes.large, colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.secondaryContainer), modifier = Modifier.fillMaxWidth()) {
                    Column(Modifier.padding(horizontal = 16.dp, vertical = 12.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        Text("🚚 " + stringResource(R.string.convoy) + " · " + s.d.optString("convoy") + " · " + stringResource(R.string.convoy_camiones, cv.size), style = MaterialTheme.typography.titleSmallEmphasized)
                        FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) { cv.forEach { com.custodiapp.campo.ui.Placa(it.placa.ifBlank { it.numero }) } }
                    }
                }
            }
            item {
                Seccion(stringResource(R.string.equipo)) {
                    Persona(stringResource(R.string.chofer), s.persona("conductor"), s.telefono("conductor"), s.d.optJSONObject("conductor")?.optString("telegram").orEmpty())
                    if (s.persona("conductor2").isNotBlank()) Persona(stringResource(R.string.chofer) + " 2", s.persona("conductor2"), s.telefono("conductor2"))
                    listOf("escolta", "escolta2").forEachIndexed { n, k -> val x = s.d.optJSONObject(k)
                        if (x != null && x.optString("nombre").isNotBlank() && !(k == "escolta" && s.d.optBoolean("sinEscolta")))
                            Persona(stringResource(R.string.custodio) + (if (n == 1) " 2" else ""), x.optString("nombre"), x.optString("tel"), x.optString("telegram")) {
                                VehiculoCustodio(x.optString("vehiculo"), x.optString("tipoVeh"), if (x.has("armado")) x.optBoolean("armado") else null)
                            }
                    }
                    s.operador?.let { (n, _) -> Persona(stringResource(R.string.le_monitorea), n, "") } // sin teléfono del operador: se contacta a la sala
                }
            }
            item { TarjetaRecorrido(s.origenDir.ifBlank { s.origen }, s.destinoDir.ifBlank { s.destino }, { navegar("salida") }, { navegar("destino") }) }
            if (s.manifiesto.isNotEmpty()) item { Manifiesto(s.manifiesto) }
            val R0 = reportesDe(e.docs, sid).firstOrNull()
            if (R0 != null) item {
                Seccion(stringResource(R.string.ultimo_reporte)) {
                    Text(nombreNovedad(R0.optString("novedadTipo")), style = MaterialTheme.typography.titleMedium)
                    Text(listOf(R0.optString("ubicacion"), com.custodiapp.campo.data.fechaHora(R0.optString("t"), ctx)).filter { it.isNotBlank() }.joinToString(" · "), style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
            }
            item { TarjetaSala(e, s.operador, chat) }
        }
    }
}

/** Botón de acción con ícono y texto a todo el ancho (los secundarios, en tono suave o con borde). */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
internal fun Accion(ic: ImageVector, txt: String, tono: Boolean = false, activo: Boolean = true, color: String? = null, alTocar: () -> Unit) {
    val (fuente, escala) = com.custodiapp.campo.ui.rememberRebote()
    val m = Modifier.fillMaxWidth().height(52.dp).then(escala)
    val c: @Composable () -> Unit = { Icon(ic, null, Modifier.size(20.dp)); Spacer(Modifier.width(10.dp)); Text(txt, style = MaterialTheme.typography.titleSmall, maxLines = 2, overflow = TextOverflow.Ellipsis) }
    if (color != null) com.custodiapp.campo.ui.colorFuerte(color).let { (cf, ct) -> androidx.compose.material3.Button(onClick = alTocar, modifier = m, enabled = activo, shapes = ButtonDefaults.shapes(), interactionSource = fuente,
        colors = ButtonDefaults.buttonColors(containerColor = cf, contentColor = ct)) { c() } }
    else if (tono) FilledTonalButton(onClick = alTocar, modifier = m, enabled = activo, shapes = ButtonDefaults.shapes(), interactionSource = fuente) { c() } else OutlinedButton(onClick = alTocar, modifier = m, enabled = activo, shapes = ButtonDefaults.shapes(), interactionSource = fuente) { c() }
}

@Composable
internal fun Seccion(titulo: String? = null, contenido: @Composable () -> Unit) {
    Card(shape = MaterialTheme.shapes.large, colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceContainerLow), modifier = Modifier.aparecer(3).animateContentSize()) {
        Column(Modifier.padding(horizontal = 16.dp, vertical = 12.dp).fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(6.dp)) {
            titulo?.let { Text(it, style = MaterialTheme.typography.titleMediumEmphasized, color = MaterialTheme.colorScheme.primary) }
            contenido()
        }
    }
}

@Composable
private fun Dato(k: String, v: String) {
    if (v.isBlank()) return
    Column { Text(k, style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant); Text(v, style = MaterialTheme.typography.bodyLarge) }
}

/** Persona del servicio con botones de llamar y WhatsApp (como la fila de contacto de la web). */
@Composable
internal fun Persona(k: String, nombre: String, tel: String, tg: String = "", extra: (@Composable () -> Unit)? = null) {
    if (nombre.isBlank()) return
    Row(verticalAlignment = Alignment.CenterVertically) {
        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) { Text(k, style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant); Text(nombre, style = MaterialTheme.typography.bodyLarge); extra?.invoke() }
        if (tel.isNotBlank()) com.custodiapp.campo.ui.BotonesContacto(tel, telegram = tg, tam = 40.dp)
    }
}

/** Pánico: hay que mantenerlo presionado ~1,5 s (el anillo ondulado se llena); así no se envía por un toque sin querer. */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
private fun BotonPanico(enviar: () -> Unit) {
    // 1.3.2: al mantenerlo presionado se mueve TODO el botón: crece, se llena de rojo de izquierda a derecha, vibra en cada cuarto
    // y, al completarse, da una sacudida; si se suelta antes, vuelve con un resorte
    val prog = remember { Animatable(0f) }; val sacudida = remember { Animatable(0f) }; val alc = rememberCoroutineScope(); val vib = LocalHapticFeedback.current
    var presionado by remember { mutableStateOf(false) }
    val escala by androidx.compose.animation.core.animateFloatAsState(if (presionado) 1.04f else 1f, androidx.compose.animation.core.spring(dampingRatio = 0.45f, stiffness = 300f), label = "panico")
    // 1.3.2: rojo lleno (el botón más importante), no rosado; el relleno más oscuro avanza DENTRO de la forma (antes se salía
    // como una franja roja detrás del botón al crecer)
    val rojo = MaterialTheme.colorScheme.error; val oscuro = androidx.compose.ui.graphics.lerp(rojo, androidx.compose.ui.graphics.Color.Black, 0.35f)
    val texto = MaterialTheme.colorScheme.onError; val forma = MaterialTheme.shapes.extraLarge
    Surface(color = androidx.compose.ui.graphics.Color.Transparent, contentColor = texto, shape = forma, modifier = Modifier.fillMaxWidth()
        .graphicsLayer { scaleX = escala; scaleY = escala; translationX = sacudida.value; shape = forma; clip = true }
        .drawBehind { drawRect(rojo); drawRect(oscuro, size = androidx.compose.ui.geometry.Size(size.width * prog.value, size.height)) }
        .pointerInput(Unit) {
            detectTapGestures(onPress = {
                presionado = true; vib.performHapticFeedback(HapticFeedbackType.TextHandleMove)
                val j = alc.launch {
                    var cuarto = 0
                    prog.animateTo(1f, tween(1500, easing = androidx.compose.animation.core.LinearEasing)) { val c = (value * 4).toInt(); if (c > cuarto) { cuarto = c; vib.performHapticFeedback(HapticFeedbackType.TextHandleMove) } }
                    vib.performHapticFeedback(HapticFeedbackType.LongPress); enviar()
                    repeat(3) { sacudida.animateTo(14f, tween(45)); sacudida.animateTo(-14f, tween(45)) }; sacudida.animateTo(0f, tween(45))
                    prog.animateTo(0f, tween(400))
                }
                tryAwaitRelease(); presionado = false
                if (prog.value < 1f) { j.cancel(); alc.launch { prog.animateTo(0f, androidx.compose.animation.core.spring(stiffness = 400f)) } }
            })
        }) {
        Row(Modifier.padding(horizontal = 14.dp, vertical = 8.dp), verticalAlignment = Alignment.CenterVertically) {
            Box(contentAlignment = Alignment.Center) {
                CircularWavyProgressIndicator(progress = { prog.value }, modifier = Modifier.size(50.dp), color = MaterialTheme.colorScheme.onError, trackColor = MaterialTheme.colorScheme.onError.copy(alpha = 0.3f))
                FilledIconButton(onClick = {}, modifier = Modifier.size(36.dp).graphicsLayer { rotationZ = prog.value * 360f }, colors = androidx.compose.material3.IconButtonDefaults.filledIconButtonColors(containerColor = MaterialTheme.colorScheme.onError, contentColor = rojo)) { Icon(Icons.Rounded.Sos, null) }
            }
            Spacer(Modifier.width(14.dp))
            Column { Text(stringResource(R.string.panico), style = MaterialTheme.typography.titleMediumEmphasized, color = texto)
                Text(stringResource(R.string.panico_mantener), style = MaterialTheme.typography.bodySmall, color = texto) }
        }
    }
}

@Composable
private fun revTxt(r: String) = stringResource(when (r) { "aprobado" -> R.string.rev_aprobado; "rechazado" -> R.string.rev_rechazado; else -> R.string.rev_pendiente })

/** Punto exacto de salida o de entrega: toca para abrirlo en el mapa. */
@Composable
private fun Lugar(k: String, dir: String, coords: String) {
    if (dir.isBlank() && coords.isBlank()) return
    val ctx = LocalContext.current
    Column(Modifier.fillMaxWidth().clickable { abrir(ctx, enlaceNavegar(coords, dir)) }) {
        Text(k, style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
        Text(dir.ifBlank { coords }, style = MaterialTheme.typography.bodyLarge, color = MaterialTheme.colorScheme.primary)
    }
}

/** Manifiesto de carga plegable (se abre con animación). */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
internal fun Manifiesto(L: List<List<String>>) {
    var abierto by remember { mutableStateOf(false) }
    val kg = L.sumOf { it[3].replace(",", ".").toDoubleOrNull() ?: 0.0 }
    Card(onClick = { abierto = !abierto }, shape = MaterialTheme.shapes.large, colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceContainerLow), modifier = Modifier.fillMaxWidth().animateContentSize()) {
        Column(Modifier.padding(horizontal = 16.dp, vertical = 12.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
            Text("📦 " + stringResource(R.string.manifiesto) + " · " + L.size + (if (kg > 0) " · " + (if (kg % 1.0 == 0.0) kg.toLong().toString() else kg.toString()) + " kg" else ""), style = MaterialTheme.typography.titleMediumEmphasized, color = MaterialTheme.colorScheme.primary)
            if (abierto) L.forEach { r -> Row(Modifier.fillMaxWidth()) {
                Text(r[0], Modifier.weight(1f), style = MaterialTheme.typography.bodyMedium)
                Text(listOf(r[1], r[2]).filter { it.isNotBlank() }.joinToString(" "), style = MaterialTheme.typography.bodyMedium)
                if (r[3].isNotBlank()) Text("  " + r[3] + " kg", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            } }
        }
    }
}

/**
 * 1.3.1: Split Button de Material 3 Expressive: «Navegar al destino» (Google Maps) y la flecha con otras opciones
 * (navegar a la salida). Todo dentro de la app (1.3.2): la flecha gira al abrir el menú.
 */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
private fun NavegarDividido(s: Servicio, navegar: (String) -> Unit) {
    val ctx = LocalContext.current; var menu by remember { mutableStateOf(false) }
    val destino = s.destinoExactoCoords.ifBlank { s.destinoCoords }
    // 1.3.2: ya en ruta la salida quedó atrás (pedido del dueño: «navegar a la salida desaparece»), así que el menú
    // del botón dividido sobraba: un solo botón lleno, a todo el ancho, con el color principal (la acción más usada en ruta).
    androidx.compose.material3.Button(onClick = { navegar("destino") }, modifier = Modifier.fillMaxWidth().height(56.dp), shapes = androidx.compose.material3.ButtonDefaults.shapes(), colors = androidx.compose.material3.ButtonDefaults.buttonColors(containerColor = com.custodiapp.campo.ui.Tono.naranja, contentColor = androidx.compose.ui.graphics.Color.White)) {
        Icon(Icons.Rounded.Navigation, null, Modifier.size(22.dp)); Spacer(Modifier.width(10.dp)); Text(stringResource(R.string.navegar_destino), style = MaterialTheme.typography.titleMedium)
    }
}

/** 1.3.1: «Paradas · 2/11 · Próxima: La Parada»: abre una hoja inferior con todas las paradas y su botón «Llegué» / «Salí». */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
internal fun BotonParadas(s: Servicio, enRuta: Boolean, marcar: () -> Unit) {
    var abierta by remember { mutableStateOf(false) }
    val P = s.paradas; val prox = com.custodiapp.campo.data.paradaProx(s)?.let { P[it.first] }; val en = prox != null && prox.llego != null
    val (f, esc) = com.custodiapp.campo.ui.rememberRebote()
    // 1.4.0 (pedido del dueño): al marcar «Llegué», el botón entero pasa a «Reiniciar ruta» (naranja): un toque abre la salida de esa parada.
    // Al salir, vuelve a ser «Paradas» (azul) para la próxima.
    if (en && enRuta && prox != null) {
        androidx.compose.material3.Button(marcar, modifier = Modifier.fillMaxWidth().heightIn(min = 56.dp).then(esc), shapes = ButtonDefaults.shapes(), interactionSource = f,
            colors = ButtonDefaults.buttonColors(containerColor = com.custodiapp.campo.ui.Tono.naranja, contentColor = androidx.compose.ui.graphics.Color.White)) {
            Icon(Icons.Rounded.PlayArrow, null, Modifier.size(22.dp)); Spacer(Modifier.width(10.dp))
            Column(Modifier.weight(1f)) {
                Text(stringResource(R.string.reiniciar_ruta), style = MaterialTheme.typography.titleMedium)
                Text(stringResource(R.string.en_parada_toque, (prox.i + 1).toString() + " · " + prox.nombre), style = MaterialTheme.typography.bodySmall, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
        }
        return
    }
    androidx.compose.material3.Button({ abierta = true }, modifier = Modifier.fillMaxWidth().heightIn(min = 52.dp).then(esc), shapes = ButtonDefaults.shapes(), interactionSource = f,
        colors = ButtonDefaults.buttonColors(containerColor = com.custodiapp.campo.ui.Tono.azul, contentColor = androidx.compose.ui.graphics.Color.White)) { // 1.3.2: paradas en azul
        Icon(Icons.Rounded.LocalParking, null, Modifier.size(20.dp)); Spacer(Modifier.width(10.dp))
        Column(Modifier.weight(1f)) {
            Text(stringResource(R.string.paradas) + " · " + P.count { it.salio != null } + "/" + P.size, style = MaterialTheme.typography.titleSmall)
            prox?.let { Text(stringResource(if (en) R.string.parada_en else R.string.parada_proxima) + ": " + it.nombre, style = MaterialTheme.typography.bodySmall, maxLines = 1, overflow = TextOverflow.Ellipsis) }
        }
        Icon(Icons.Rounded.KeyboardArrowDown, null)
    }
    if (abierta) androidx.compose.material3.ModalBottomSheet(onDismissRequest = { abierta = false }) {
        LazyColumn(contentPadding = PaddingValues(16.dp, 0.dp, 16.dp, 28.dp)) { item { LineaParadas(P, enRuta && s.estado != "entregado") { abierta = false; marcar() } } }
    }
}
