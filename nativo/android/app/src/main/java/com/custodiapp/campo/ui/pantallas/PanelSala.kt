package com.custodiapp.campo.ui.pantallas

import android.content.Intent
import android.net.Uri
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.widthIn
import androidx.compose.material.icons.rounded.Route
import androidx.compose.material.icons.rounded.Place
import androidx.compose.material.icons.rounded.MoreVert
import androidx.compose.material.icons.rounded.Block
import androidx.compose.material.icons.rounded.Delete
import androidx.compose.ui.graphics.luminance
import androidx.compose.material.icons.automirrored.rounded.ArrowBack
import androidx.compose.material.icons.rounded.Directions
import androidx.compose.material.icons.rounded.Download
import androidx.compose.material.icons.rounded.Campaign
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.Chat
import androidx.compose.material.icons.automirrored.rounded.Logout
import androidx.compose.material.icons.automirrored.rounded.OpenInNew
import androidx.compose.material.icons.automirrored.rounded.Send
import androidx.compose.material.icons.rounded.Badge
import androidx.compose.material.icons.rounded.Call
import androidx.compose.material.icons.rounded.Check
import androidx.compose.material.icons.rounded.Close
import androidx.compose.material.icons.rounded.EditNote
import androidx.compose.material.icons.rounded.History
import androidx.compose.material.icons.rounded.LocalShipping
import androidx.compose.material.icons.rounded.Map
import androidx.compose.material.icons.rounded.MoreHoriz
import androidx.compose.material.icons.rounded.Search
import androidx.compose.material.icons.rounded.Shield
import androidx.compose.material.icons.rounded.TaskAlt
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Badge
import androidx.compose.material3.BadgedBox
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ExperimentalMaterial3ExpressiveApi
import androidx.compose.material3.FilledTonalButton
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.ListItem
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.ModalBottomSheet
import androidx.compose.material3.NavigationBar
import androidx.compose.material3.NavigationBarItem
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.PrimaryTabRow
import androidx.compose.material3.Scaffold
import androidx.compose.material3.SnackbarHost
import androidx.compose.material3.SnackbarHostState
import androidx.compose.material3.Tab
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBar
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.animation.animateContentSize
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.toArgb
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import com.custodiapp.campo.R
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.ErrorApi
import com.custodiapp.campo.data.Estado
import com.custodiapp.campo.data.NOVEDADES
import com.custodiapp.campo.data.Servicio
import com.custodiapp.campo.data.avance
import com.custodiapp.campo.data.chatsSala
import com.custodiapp.campo.data.estadoDe
import com.custodiapp.campo.data.fechaHora
import com.custodiapp.campo.data.tokenPublico
import com.custodiapp.campo.data.fichasPendientes
import com.custodiapp.campo.data.inicioRuta
import com.custodiapp.campo.data.mensajes
import com.custodiapp.campo.data.parCoords
import androidx.compose.material.icons.rounded.Stop
import androidx.compose.material.icons.rounded.Person
import androidx.compose.material.icons.rounded.KeyboardArrowDown
import androidx.compose.material.icons.rounded.KeyboardArrowUp
import androidx.compose.material.icons.rounded.BarChart
import androidx.compose.material.icons.rounded.Inbox
import androidx.compose.material.icons.rounded.ManageAccounts
import androidx.compose.material.icons.rounded.FactCheck
import androidx.compose.foundation.background
import androidx.compose.material.icons.rounded.Menu
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.material.icons.rounded.PhotoLibrary
import androidx.compose.material.icons.rounded.PhotoCamera
import androidx.compose.material.icons.rounded.Edit
import androidx.compose.material.icons.rounded.Add
import androidx.compose.material.icons.rounded.HourglassTop
import androidx.compose.material.icons.rounded.PlayArrow
import androidx.compose.material.icons.rounded.Warning
import androidx.compose.foundation.lazy.itemsIndexed
import com.custodiapp.campo.data.manifiesto
import com.custodiapp.campo.data.destinoDir
import com.custodiapp.campo.data.origenDir
import com.custodiapp.campo.data.marca
import androidx.compose.material.icons.rounded.LocalParking
import androidx.compose.material.icons.rounded.Business
import androidx.compose.material.icons.rounded.Email
import com.custodiapp.campo.data.porAprobar
import com.custodiapp.campo.data.reportesDe
import com.custodiapp.campo.data.rutaCorta
import com.custodiapp.campo.data.serviciosSala
import com.custodiapp.campo.ui.FormaEstado
import com.custodiapp.campo.ui.Tono
import com.custodiapp.campo.ui.nombreEstado
import com.custodiapp.campo.ui.nombreNovedad
import kotlinx.coroutines.launch
import org.json.JSONObject

/*
 * 1.5.0: módulo de la sala dentro de la app (coordinador, operador y visitante), con el mismo ingreso universal.
 * Barra de abajo: Servicios · Aprobar · Mapa · Chat · Más. El visitante solo ve Servicios y Mapa (solo lectura).
 * - Servicios: «En ruta» (los que esperan aprobación primero, con marca) y «Programados», con buscador.
 * - Aprobar: cada reporte del custodio o chofer con Aprobar (verde) y No enviar (rojo, con motivo): r=propuesta_resolver.
 * - Mapa: todos los servicios con su última posición, del color de su estado; tocar abre el servicio.
 * - Chat: conversaciones con custodios y choferes (no leídas primero) y el chat de cada uno.
 * - Más: «Cambios de datos por aprobar» (Mis datos, r=ficha_resolver), el panel web completo y salir.
 * - Servicio: estado, guía, precintos, avance, equipo (llamar, WhatsApp, chat), «Nuevo reporte» (r=reporte_sala) e historial.
 */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun PantallaSala(e: Estado, abrir: (String) -> Unit, abrirChat: (String) -> Unit = {}, registros: (String) -> Unit = {}, seccion0: String = "servicios", cajonAbierto: Boolean = false, salir: () -> Unit) {
    val rol = Campo.almacen.rol; val visitante = rol == "visitante"
    val pend = remember(e.docs) { porAprobar(e.docs) }
    val chats = remember(e.docs) { if (visitante) emptyList() else chatsSala(e.docs) }
    val fichas = remember(e.docs) { if (visitante) emptyList() else fichasPendientes(e.docs) }
    val secciones = buildList { add("servicios"); if (!visitante) { if (Campo.puede("aprobar")) add("aprobar"); add("mapa"); add("chat") } } // 1.5.25: el visitante sin mapa (como la web) // 1.5.20: sin «Más» (todo está en el menú lateral)
    var sec by remember { mutableStateOf(seccion0) }; val aviso = remember { SnackbarHostState() }; var nuevo by remember { mutableStateOf(false) }
    if (nuevo) DialogoNuevoServicio(e, aviso) { nuevo = false }
    // 1.5.22: «Nuevo reporte» universal: elegir el servicio y abrir su formulario de reporte
    var menuMas by remember { mutableStateOf(false) }; var elegirRep by remember { mutableStateOf(false) }; var reporteDe by remember { mutableStateOf<String?>(null) }
    if (elegirRep) DialogoElegirReporte(e, { elegirRep = false }) { id -> elegirRep = false; reporteDe = id }
    reporteDe?.let { id -> e.docs.optJSONObject("servicios/$id")?.let { d -> FormReporteSala(Servicio(id, d), aviso, "") { reporteDe = null } } ?: run { reporteDe = null } }
    // 1.5.19: chat con la coordinación (coordinador ↔ operador)
    var chatAdm by remember { mutableStateOf<Pair<String, String>?>(null) }; chatAdm?.let { (k, n) -> PantallaChatAdm(e, k, n) { chatAdm = null } }
    val hilos = remember(e.docs) { if (rol == "admin" || rol == "operador") com.custodiapp.campo.data.hilosAdm(e.docs, Campo.almacen.uid, rol == "admin") else emptyList() }
    val miCad = remember(e.docs) { com.custodiapp.campo.data.cadId(e.docs, Campo.almacen.uid) }
    // 1.5.7: nuevo chat: se busca al custodio o chofer y se abre su conversación
    var nuevoChat by remember { mutableStateOf(false) }
    if (nuevoChat) {
        var q by remember { mutableStateOf("") }
        val P = remember(e.docs) { if (rol == "admin") com.custodiapp.campo.data.operadores(e.docs).map { (k, n) -> Triple("adm:" + k + "__" + com.custodiapp.campo.data.cadId(e.docs, Campo.almacen.uid), n, R.string.operadores_chat) }
            else (com.custodiapp.campo.data.coordinadores(e.docs).map { (k, n) -> Triple("adm:" + com.custodiapp.campo.data.cadId(e.docs, Campo.almacen.uid) + "__" + k, n, R.string.coordinadores) } +
            com.custodiapp.campo.data.registros(e.docs, "escoltas").map { (id, x) -> Triple(id, x.optString("nombre"), R.string.custodio) } +
            com.custodiapp.campo.data.registros(e.docs, "conductores").map { (id, x) -> Triple(id, x.optString("nombre"), R.string.chofer) }).filter { it.second.isNotBlank() } }
        androidx.compose.material3.ModalBottomSheet(onDismissRequest = { nuevoChat = false }, sheetState = androidx.compose.material3.rememberModalBottomSheetState(skipPartiallyExpanded = true)) {
            Column(Modifier.fillMaxWidth().padding(horizontal = 16.dp)) {
                Text(stringResource(R.string.nuevo_chat), style = MaterialTheme.typography.headlineSmallEmphasized, modifier = Modifier.padding(start = 8.dp, bottom = 12.dp))
                com.custodiapp.campo.ui.CampoBusqueda(q, { q = it }, stringResource(R.string.buscar_persona), Modifier.fillMaxWidth())
                val t = q.trim().lowercase(); val L = P.filter { t.isEmpty() || it.second.lowercase().contains(t) }
                LazyColumn(Modifier.fillMaxWidth().padding(top = 12.dp), contentPadding = PaddingValues(bottom = 32.dp), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                    listOf(R.string.operadores_chat, R.string.coordinadores, R.string.custodio, R.string.chofer).forEach { tipo ->
                        val G = L.filter { it.third == tipo }
                        if (G.isNotEmpty()) item { Text(stringResource(tipo) + " · " + G.size, style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.primary, modifier = Modifier.padding(start = 8.dp, top = 10.dp, bottom = 6.dp)) }
                        items(G.size) { i -> val (id, n, _) = G[i]; val inf = remember(e.docs, id) { com.custodiapp.campo.data.infoChat(e.docs, id) }
                            ListItem(onClick = { nuevoChat = false; if (id.startsWith("adm:")) chatAdm = id.removePrefix("adm:") to n else abrirChat(id) }, shapes = androidx.compose.material3.ListItemDefaults.segmentedShapes(i, G.size), colors = com.custodiapp.campo.ui.coloresSegmento(),
                                leadingContent = { com.custodiapp.campo.ui.Avatar(n, 44) },
                                supportingContent = { if (!id.startsWith("adm:")) Text(inf.servicio?.let { s -> listOf(s.numero, s.rutaCorta(e.docs), nombreEstado(s.estado)).filter { it.isNotBlank() }.joinToString(" · ") } ?: stringResource(R.string.sin_servicio_activo), maxLines = 1, overflow = TextOverflow.Ellipsis) },
                                trailingContent = { Icon(Icons.AutoMirrored.Rounded.Chat, null, tint = Tono.morado) }) { Text(n, style = MaterialTheme.typography.titleMedium, maxLines = 1) } }
                    }
                }
            }
        }
    }
    // 1.5.12: menú lateral (hamburguesa) como el del custodio, con lo de la sala
    val cajon = androidx.compose.material3.rememberDrawerState(if (cajonAbierto) androidx.compose.material3.DrawerValue.Open else androidx.compose.material3.DrawerValue.Closed); val alcM = rememberCoroutineScope(); val ctxM = LocalContext.current
    var catM by remember { mutableStateOf<String?>(null) }; catM?.let { PantallaCatalogo(e, it) { catM = null } }
    var hubRutas by remember { mutableStateOf(false) }
    var verUsuarios by remember { mutableStateOf(false) }; if (verUsuarios) PantallaUsuarios(e) { verUsuarios = false }
    if (hubRutas && catM == null) MenuRutasPuntos(e, { hubRutas = false }) { catM = it }
    var verSol by remember { mutableStateOf(false) }; var verAna by remember { mutableStateOf(false) }; var pedir by remember { mutableStateOf(false) }
    if (verSol) PantallaSolicitudes(e, aviso) { verSol = false }; if (verAna) PantallaAnalitica(e) { verAna = false }; if (pedir) DialogoSolicitar(e, aviso) { pedir = false }
    val nSol = remember(e.docs) { solicitudes(e.docs).count { it.second.optString("estado") == "pendiente" } }
    var verMin by remember { mutableStateOf(false) }; var verMinutas by remember { mutableStateOf(false) }
    var verPerfil by remember { mutableStateOf(false) }; if (verPerfil) DialogoMiPerfil(e, aviso) { verPerfil = false }
    var verFichas by remember { mutableStateOf(false) }
    if (verFichas) androidx.compose.ui.window.Dialog(onDismissRequest = { verFichas = false }, properties = androidx.compose.ui.window.DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)) {
        Scaffold(topBar = { TopAppBar(title = { Text(stringResource(R.string.cambios_datos)) }, navigationIcon = { com.custodiapp.campo.ui.BotonAtras { verFichas = false } }) }) { pd -> Box(Modifier.padding(pd)) { MasSala(e, fichas, aviso, registros, salir) } } }
    if (verMin) DialogoMinuta(e, aviso) { verMin = false }; if (verMinutas) PantallaMinutas(e) { verMinutas = false }
    val nMin = remember(e.docs) { if (rol == "admin") com.custodiapp.campo.data.minutas(e.docs).count { !it.second.optBoolean("leida") && it.second.optString("uid") != Campo.almacen.uid } else 0 }
    LaunchedEffect(Unit) { if (!visitante) com.custodiapp.campo.data.Vigilante.programar(ctxM) }
    PedirPasskey() // 1.5.23: cada usuario de la sala debe tener passkey; si no la tiene, se le pide al entrar (como la web)
    androidx.compose.material3.ModalNavigationDrawer(drawerState = cajon, drawerContent = {
        MenuLateral(e, cerrar = { alcM.launch { cajon.close() } }, misDatos = {}, chat = {}, sincronizar = { alcM.launch { Campo.sincronizar() } }, salir = salir, cambiarIdioma = {}, sala = true, extras = {
            fun ir(f: () -> Unit) { alcM.launch { cajon.close() }; f() }
            Item(Icons.Rounded.Person, stringResource(R.string.mi_perfil)) { ir { verPerfil = true } }
            if (!visitante) {
                // 1.5.40: el menú en grupos (Operación, Registros, Administración) para encontrar rápido cada cosa
                TituloMenu(stringResource(R.string.menu_operacion))
                Item(Icons.Rounded.Inbox, stringResource(R.string.solicitudes), insignia = if (nSol > 0) nSol.toString() else null) { ir { verSol = true } }
                if (rol == "operador") Item(Icons.Rounded.EditNote, stringResource(R.string.minuta), detalle = { Text(if (com.custodiapp.campo.data.enTurno(e.docs, Campo.almacen.uid)) stringResource(R.string.en_turno_desde, fechaHora(e.docs.optJSONObject("turno/actual")?.optString("desde").orEmpty(), ctxM)) else stringResource(R.string.fuera_turno), style = MaterialTheme.typography.labelSmall) }) { ir { verMin = true } }
                if (rol == "admin") Item(Icons.Rounded.EditNote, stringResource(R.string.minutas), insignia = nMin.takeIf { it > 0 }?.toString()) { ir { verMinutas = true } }
                Item(Icons.Rounded.FactCheck, stringResource(R.string.cambios_datos), insignia = if (fichas.isNotEmpty()) fichas.size.toString() else null) { ir { verFichas = true } }
                TituloMenu(stringResource(R.string.registros))
                if (Campo.puedeRegistros()) {
                Item(androidx.compose.material.icons.Icons.Rounded.Shield, stringResource(R.string.reg_custodios)) { ir { registros("custodios") } }
                Item(Icons.Rounded.Badge, stringResource(R.string.reg_choferes)) { ir { registros("choferes") } }
                Item(Icons.Rounded.LocalShipping, stringResource(R.string.reg_camiones)) { ir { registros("camiones") } }
                Item(Icons.Rounded.Business, stringResource(R.string.reg_clientes)) { ir { catM = "clientes" } }
                Item(Icons.Rounded.Route, stringResource(R.string.rutas_puntos)) { ir { hubRutas = true } } // 1.5.39: un solo menú con submenús, como la web
                }
                Item(Icons.Rounded.Email, stringResource(R.string.reg_destinatarios)) { ir { catM = "destinatarios" } }
                // 1.5.39: el coordinador ve «Usuarios»; el operador solo lo que sus permisos le dejan (como la web)
                if (rol == "admin") { TituloMenu(stringResource(R.string.menu_admin)); Item(Icons.Rounded.ManageAccounts, stringResource(R.string.usuarios)) { ir { verUsuarios = true } } }
            }
            if (visitante) Item(Icons.Rounded.Add, stringResource(R.string.solicitar_servicio)) { ir { pedir = true } }
            Item(Icons.AutoMirrored.Rounded.OpenInNew, stringResource(R.string.abrir_web)) { ir { try { ctxM.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(Campo.almacen.servidor))) } catch (x: Exception) {} } }
        })
    }) {
    Scaffold(
        topBar = { TopAppBar(navigationIcon = { androidx.compose.material3.IconButton({ alcM.launch { cajon.open() } }) { Icon(Icons.Rounded.Menu, stringResource(R.string.menu)) } },
            // 1.5.18: turno del operador arriba a la derecha: verde «Entrada» o rojo «Salida»; abre la minuta
            actions = { if (rol == "operador") { val dentro = com.custodiapp.campo.data.enTurno(e.docs, Campo.almacen.uid)
                androidx.compose.material3.Button(onClick = { verMin = true }, shapes = ButtonDefaults.shapes(), contentPadding = PaddingValues(horizontal = 14.dp), modifier = Modifier.padding(end = 8.dp).height(40.dp),
                    colors = ButtonDefaults.buttonColors(containerColor = if (dentro) Tono.rojo else Tono.verde, contentColor = Color.White)) {
                    Icon(if (dentro) Icons.Rounded.Stop else Icons.Rounded.PlayArrow, null, Modifier.size(18.dp)); Spacer(Modifier.width(4.dp)); Text(stringResource(if (dentro) R.string.btn_salida else R.string.btn_entrada), style = MaterialTheme.typography.labelLarge) } } },
            title = { Column {
                Text(stringResource(R.string.sala_titulo), style = MaterialTheme.typography.titleLargeEmphasized)
                Text(Campo.almacen.nombre + " · " + stringResource(when (rol) { "admin" -> R.string.rol_admin; "operador" -> R.string.rol_operador; else -> R.string.rol_visitante }) +
                    (if (visitante) " · " + stringResource(R.string.solo_lectura) else ""), style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
            } }) },
        snackbarHost = { SnackbarHost(aviso) },
    ) { pad ->
        Box(Modifier.fillMaxSize().padding(top = pad.calculateTopPadding())) {
            // 1.5.29: en tableta el contenido va centrado con un ancho cómodo (antes las tarjetas se estiraban a todo el ancho); el mapa, completo
            if (sec == "mapa") MapaSala(e, abrir) else Box(Modifier.fillMaxSize(), contentAlignment = Alignment.TopCenter) { Box(Modifier.fillMaxHeight().widthIn(max = 760.dp)) {
            when (sec) {
                "aprobar" -> ListaPorAprobar(e, pend, aviso)
                "chat" -> ListaChats(if (rol == "admin") emptyList() else chats, abrirChat, e.docs, hilos) { k, n -> chatAdm = k to n }
                "mas" -> MasSala(e, fichas, aviso, registros, salir)
                else -> ListaServicios(e, pend, abrir) { reporteDe = it }
            }
            } }
            // 1.5.5: menú flotante en píldora, igual al del custodio y chofer (la elegida muestra su nombre)
            // 1.5.16: barra y «+» en la misma fila, misma altura (56 dp) y misma base
            Row(Modifier.align(Alignment.BottomCenter).fillMaxWidth().navigationBarsPadding().padding(start = 12.dp, end = 12.dp, bottom = 16.dp), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(10.dp)) {
            if (secciones.size > 1) com.custodiapp.campo.ui.BarraTelegram(secciones.map { k ->
                com.custodiapp.campo.ui.ItemBarra(when (k) { "servicios" -> Icons.Rounded.LocalShipping; "aprobar" -> Icons.Rounded.TaskAlt; "mapa" -> Icons.Rounded.Map; "chat" -> Icons.AutoMirrored.Rounded.Chat; else -> Icons.Rounded.MoreHoriz },
                    stringResource(when (k) { "servicios" -> R.string.sala_servicios; "aprobar" -> R.string.sala_aprobar; "mapa" -> R.string.sala_mapa; "chat" -> R.string.sala_chat; else -> R.string.sala_mas }),
                    when (k) { "aprobar" -> pend.size; "chat" -> chats.sumOf { it.noLeido }; "mas" -> fichas.size; else -> 0 }) },
                secciones.indexOf(sec), { sec = secciones[it] }, Modifier.weight(1f))
            if (!visitante) Box {
                androidx.compose.material3.FloatingActionButton(onClick = { if (sec == "chat") nuevoChat = true else menuMas = true }, containerColor = Tono.morado, contentColor = Color.White, shape = androidx.compose.foundation.shape.CircleShape, modifier = Modifier.size(56.dp)) {
                    val giro by androidx.compose.animation.core.animateFloatAsState(if (menuMas) 45f else 0f, androidx.compose.animation.core.spring(0.5f, 400f), label = "giro")
                    Icon(Icons.Rounded.Add, stringResource(if (sec == "chat") R.string.nuevo_chat else R.string.nuevo_servicio), Modifier.graphicsLayer { rotationZ = giro }) }
                // 1.5.25: opciones grandes en píldora (como el menú flotante del custodio)
                // 1.5.40 (dueño: «al activar el botón más se corta el menú desplegable»): la ventana era del tamaño justo de las píldoras y
                // recortaba la sombra y la animación (cada píldora entra deslizándose desde abajo). Ahora tiene margen alrededor y abajo
                // (48 dp, más que el deslizamiento) y baja lo mismo para que las píldoras queden en su sitio, sobre el «+».
                if (menuMas) androidx.compose.ui.window.Popup(alignment = Alignment.BottomEnd, offset = androidx.compose.ui.unit.IntOffset(with(androidx.compose.ui.platform.LocalDensity.current) { 12.dp.roundToPx() }, with(androidx.compose.ui.platform.LocalDensity.current) { (-68 + 44).dp.roundToPx() }), onDismissRequest = { menuMas = false }, properties = androidx.compose.ui.window.PopupProperties(focusable = true)) {
                    Column(horizontalAlignment = Alignment.End, verticalArrangement = Arrangement.spacedBy(12.dp), modifier = Modifier.padding(start = 24.dp, top = 24.dp, end = 16.dp, bottom = 48.dp)) {
                        // 1.5.39: entran con animación (escala desde el botón, deslizamiento y escalonado)
                        val opciones = listOfNotNull(Triple(R.string.nuevo_reporte, Icons.Rounded.Campaign, Tono.azul), if (Campo.puede("crearSrv")) Triple(R.string.nuevo_servicio, Icons.Rounded.LocalShipping, Tono.morado) else null)
                        opciones.forEachIndexed { idx, (t, ic, c) ->
                            val vis = remember { androidx.compose.animation.core.MutableTransitionState(false).apply { targetState = true } }
                            val retraso = (opciones.size - 1 - idx) * 60
                            androidx.compose.animation.AnimatedVisibility(vis,
                                enter = androidx.compose.animation.fadeIn(androidx.compose.animation.core.tween(180, retraso)) +
                                    androidx.compose.animation.scaleIn(androidx.compose.animation.core.spring(0.6f, 500f), initialScale = 0.4f, transformOrigin = androidx.compose.ui.graphics.TransformOrigin(1f, 1f)) +
                                    androidx.compose.animation.slideInVertically(androidx.compose.animation.core.tween(260, retraso)) { it / 2 }) {
                            androidx.compose.material3.Surface(onClick = { menuMas = false; if (t == R.string.nuevo_reporte) elegirRep = true else nuevo = true }, shape = androidx.compose.foundation.shape.CircleShape,
                                color = c, contentColor = Color.White, shadowElevation = 6.dp, modifier = Modifier.height(64.dp)) {
                                Row(Modifier.padding(horizontal = 24.dp), verticalAlignment = Alignment.CenterVertically) { Icon(ic, null, Modifier.size(28.dp)); Spacer(Modifier.width(14.dp)); Text(stringResource(t), style = MaterialTheme.typography.titleLargeEmphasized) } } }
                        }
                    }
                }
            }
            }
        }
    }
    }
}

@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
private fun ListaServicios(e: Estado, pend: List<Pair<String, JSONObject>>, abrir: (String) -> Unit, reportar: (String) -> Unit) {
    // 1.5.13: pestañas en píldora con su cantidad (como Telegram / WhatsApp) y se pasa de una a otra deslizando el dedo
    var busca by remember { mutableStateOf("") }; val alc = rememberCoroutineScope()
    val conPend = if (Campo.almacen.rol == "visitante") emptySet() else pend.map { it.second.optString("servicioId") }.toSet() // 1.5.29: el visitante no ve lo interno
    // 1.5.25: el visitante solo ve En ruta y Entregados (como el portal de la web)
    val pags = if (Campo.almacen.rol == "visitante") listOf(0, 2) else listOf(0, 1, 2)
    val pager = androidx.compose.foundation.pager.rememberPagerState { pags.size }
    val q = busca.trim().lowercase()
    val listas = remember(e.docs, busca) { listOf(serviciosSala(e.docs, "ruta"), com.custodiapp.campo.data.itinerario(e.docs), serviciosSala(e.docs, "entregados")).map { L -> L.filter { s ->
        q.isEmpty() || (listOf(s.numero, s.placa, s.cliente, s.origen, s.destino, s.persona("escolta"), s.persona("conductor"), s.d.optString("tokenPublico")) + s.precintos).any { it.lowercase().contains(q) } } } }
    Column(Modifier.fillMaxSize()) {
        Box(Modifier.padding(start = 16.dp, end = 16.dp, top = 4.dp)) { Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) { com.custodiapp.campo.ui.CampoBusqueda(busca, { busca = it }, stringResource(R.string.buscar), Modifier.weight(1f), escanear = true); BotonesVista() } }
        androidx.compose.foundation.lazy.LazyRow(Modifier.fillMaxWidth().padding(vertical = 10.dp), contentPadding = PaddingValues(horizontal = 16.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            items(pags.size) { k -> val sel = pager.currentPage == k; val kk = pags[k]
                val fondo by androidx.compose.animation.animateColorAsState(if (sel) MaterialTheme.colorScheme.primaryContainer else MaterialTheme.colorScheme.surfaceContainerHigh, label = "pil")
                androidx.compose.material3.Surface(onClick = { alc.launch { pager.animateScrollToPage(k) } }, shape = androidx.compose.foundation.shape.CircleShape, color = fondo,
                    border = if (sel) null else androidx.compose.foundation.BorderStroke(1.dp, MaterialTheme.colorScheme.outlineVariant)) {
                    Row(Modifier.padding(horizontal = 12.dp, vertical = 7.dp), verticalAlignment = Alignment.CenterVertically) {
                        Text(stringResource(listOf(R.string.tab_en_ruta, R.string.tab_programados, R.string.entregados)[kk]), style = if (sel) MaterialTheme.typography.labelLargeEmphasized else MaterialTheme.typography.labelLarge,
                            color = if (sel) MaterialTheme.colorScheme.onPrimaryContainer else MaterialTheme.colorScheme.onSurfaceVariant)
                        Spacer(Modifier.width(6.dp))
                        Box(Modifier.background(if (sel) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.outlineVariant, androidx.compose.foundation.shape.CircleShape).padding(horizontal = 7.dp, vertical = 1.dp)) {
                            Text(listas[kk].size.toString(), style = MaterialTheme.typography.labelMedium, color = if (sel) MaterialTheme.colorScheme.onPrimary else MaterialTheme.colorScheme.onSurface) }
                    }
                }
            }
        }
        androidx.compose.foundation.pager.HorizontalPager(pager, Modifier.fillMaxSize(), beyondViewportPageCount = 1) { pgi -> val pg = pags[pgi]
            val L = listas[pg]
            LazyColumn(Modifier.fillMaxSize(), contentPadding = PaddingValues(16.dp, 4.dp, 16.dp, 120.dp), verticalArrangement = Arrangement.spacedBy(if (com.custodiapp.campo.data.Pref.vista == "tarjetas") 10.dp else 3.dp)) {
                // 1.5.17: alerta de servicios sin reportar hace más de 60 min, con llamar y escribir en un toque
                if (pg == 0 && Campo.almacen.rol != "visitante") { val SR = com.custodiapp.campo.data.sinReportar(e.docs); if (SR.isNotEmpty()) item(key = "sinrep") { var abierta by remember { mutableStateOf(false) }; val ctxS = LocalContext.current
                    Card(onClick = { abierta = !abierta }, shape = MaterialTheme.shapes.extraLarge, colors = CardDefaults.cardColors(containerColor = Tono.rojo, contentColor = Color.White)) {
                        Column(Modifier.padding(14.dp)) {
                            Row(verticalAlignment = Alignment.CenterVertically) { Icon(Icons.Rounded.Warning, null); Spacer(Modifier.width(10.dp)); Text(stringResource(R.string.sin_reportar_n, SR.size), style = MaterialTheme.typography.titleSmall, modifier = Modifier.weight(1f)); Icon(if (abierta) Icons.Rounded.KeyboardArrowUp else Icons.Rounded.KeyboardArrowDown, null) }
                            if (abierta) SR.forEach { (sv, m) -> Row(Modifier.fillMaxWidth().padding(top = 8.dp), verticalAlignment = Alignment.CenterVertically) {
                                Column(Modifier.weight(1f).clickable { abrir(sv.id) }) { Text(sv.numero + " · " + sv.rutaCorta(e.docs), style = MaterialTheme.typography.labelLarge, maxLines = 1); Text(listOf(sv.persona("escolta"), stringResource(R.string.hace_min, m.toInt())).filter { it.isNotBlank() }.joinToString(" · "), style = MaterialTheme.typography.bodySmall, maxLines = 1) }
                                val tel = sv.telefono("escolta").ifBlank { sv.telefono("conductor") }
                                androidx.compose.material3.FilledIconButton({ reportar(sv.id) }, colors = androidx.compose.material3.IconButtonDefaults.filledIconButtonColors(containerColor = Tono.naranja, contentColor = Color.White)) { Icon(Icons.Rounded.Campaign, stringResource(R.string.reportar)) }
                                if (tel.isNotBlank()) androidx.compose.material3.FilledIconButton({ com.custodiapp.campo.ui.abrirUrl(ctxS, "tel:$tel") }, colors = androidx.compose.material3.IconButtonDefaults.filledIconButtonColors(containerColor = Color.White, contentColor = Tono.rojo)) { Icon(Icons.Rounded.Call, null) }
                            } }
                        }
                    } } }
                if (L.isEmpty()) item { Text(stringResource(R.string.sin_servicios), Modifier.padding(24.dp), style = MaterialTheme.typography.bodyLarge) }
                // 1.5.22: el visitante ve sus entregados con «Descargar cumplido» a la mano, como el portal del cliente de la web
                if (pg == 2 && Campo.almacen.rol == "visitante" && com.custodiapp.campo.data.Pref.vista == "tarjetas") items(L, key = { it.id }) { s -> TarjetaCumplido(s, e.docs) { abrir(s.id) } }
                // 1.5.32: en lista o compacta el visitante ve filas, con el cumplido como botón de ícono
                else if (pg == 2 && Campo.almacen.rol == "visitante") itemsIndexed(L, key = { _, s -> s.id }) { i, s ->
                    BotonesFilaEntregado(s, i, L.size, com.custodiapp.campo.data.Pref.vista == "compacta") { abrir(s.id) } }
                else if (com.custodiapp.campo.data.Pref.vista == "compacta") itemsIndexed(L, key = { _, s -> s.id }) { i, s -> FilaServicioCompacta(s, e.docs, i, L.size, s.id in conPend) { abrir(s.id) } }
                else if (com.custodiapp.campo.data.Pref.vista == "lista") itemsIndexed(L, key = { _, s -> s.id }) { i, s -> FilaServicioLista(s, e.docs, i, L.size, s.id in conPend) { abrir(s.id) } }
                else items(L, key = { it.id }) { s ->
                    Box {
                        TarjetaServicio(s, s.rutaCorta(e.docs)) { abrir(s.id) }
                        if (s.id in conPend) Badge(Modifier.align(Alignment.BottomEnd).padding(18.dp), containerColor = Tono.naranja, contentColor = Color.White) { Text(stringResource(R.string.tab_por_aprobar)) }
                    }
                }
            }
        }
    }
}

@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
internal fun ListaPorAprobar(e: Estado, pend: List<Pair<String, JSONObject>>, aviso: SnackbarHostState) {
    val ctx = LocalContext.current; val alc = rememberCoroutineScope()
    var ocupado by remember { mutableStateOf("") }; var rechazar by remember { mutableStateOf<String?>(null) }; var motivo by remember { mutableStateOf("") }
    var revisar by remember { mutableStateOf<Pair<String, JSONObject>?>(null) }
    revisar?.let { (path, p) -> HojaEditarReporte(p, true, { revisar = null }) { c ->
        try { Campo.resolverPropuesta(path, true, "", c); aviso.showSnackbar(ctx.getString(R.string.aprobado_ok)); null } catch (x: ErrorApi) { if (x.sinRed) ctx.getString(R.string.error_red) else x.message.orEmpty() } } }
    val okA = stringResource(R.string.aprobado_ok); val okR = stringResource(R.string.rechazado_ok)
    fun resolver(path: String, si: Boolean, m: String = "") { ocupado = path; alc.launch {
        val msg = try { Campo.resolverPropuesta(path, si, m); if (si) okA else okR } catch (x: ErrorApi) { if (x.sinRed) ctx.getString(R.string.error_red) else x.message.orEmpty() }
        ocupado = ""; aviso.showSnackbar(msg) } }
    LazyColumn(Modifier.fillMaxSize(), contentPadding = PaddingValues(16.dp, 12.dp, 16.dp, 120.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
        if (pend.isEmpty()) item { Text(stringResource(R.string.sin_por_aprobar), Modifier.padding(24.dp), style = MaterialTheme.typography.bodyLarge) }
        items(pend, key = { it.first }) { (path, p) ->
            val s = e.docs.optJSONObject("servicios/" + p.optString("servicioId"))?.let { Servicio(p.optString("servicioId"), it) }
            Card(shape = MaterialTheme.shapes.extraLarge, colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceContainerLow), modifier = Modifier.fillMaxWidth()) {
                Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        FormaEstado(p.optString("estado"), 40); Spacer(Modifier.width(12.dp))
                        Column(Modifier.weight(1f)) {
                            Text(nombreNovedad(p.optString("novedadTipo")).ifBlank { nombreEstado(p.optString("estado")) }, style = MaterialTheme.typography.titleMediumEmphasized, maxLines = 2, overflow = TextOverflow.Ellipsis)
                            Text(listOfNotNull(s?.rutaCorta(e.docs), stringResource(R.string.guia) + " " + (s?.numero ?: p.optString("numero"))).joinToString(" · "), style = MaterialTheme.typography.bodySmall)
                        }
                    }
                    if (p.optString("ubicacion").isNotBlank()) Text("📍 " + p.optString("ubicacion"), style = MaterialTheme.typography.bodyMedium)
                    if (p.optString("novedad").isNotBlank()) Text(p.optString("novedad"), style = MaterialTheme.typography.bodyMedium)
                    if (p.optString("convoyGrupo").isNotBlank()) Text(stringResource(R.string.convoy_n, p.optString("convoy")), style = MaterialTheme.typography.labelMedium, color = Tono.naranja)
                    Text(stringResource(R.string.enviado_por, p.optString("porNombre").ifBlank { p.optString("nombre") }) + " · " + fechaHora(p.optString("t"), ctx), style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    Spacer(Modifier.height(4.dp))
                    androidx.compose.material3.OutlinedButton({ revisar = path to p }, modifier = Modifier.fillMaxWidth().height(48.dp), enabled = ocupado.isEmpty(), shapes = ButtonDefaults.shapes()) {
                        Icon(Icons.Rounded.Edit, null); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.revisar_editar)) }
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        Button(onClick = { resolver(path, true) }, modifier = Modifier.weight(1f).height(48.dp), enabled = ocupado.isEmpty(), shapes = ButtonDefaults.shapes(),
                            colors = ButtonDefaults.buttonColors(containerColor = Tono.verde, contentColor = Color.White)) { Icon(Icons.Rounded.Check, null); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.aprobar)) }
                        Button(onClick = { rechazar = path; motivo = "" }, modifier = Modifier.weight(1f).height(48.dp), enabled = ocupado.isEmpty(), shapes = ButtonDefaults.shapes(),
                            colors = ButtonDefaults.buttonColors(containerColor = Tono.rojo, contentColor = Color.White)) { Icon(Icons.Rounded.Close, null); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.no_enviar)) }
                    }
                }
            }
        }
    }
    rechazar?.let { path -> com.custodiapp.campo.ui.DialogoAncho(onDismissRequest = { rechazar = null },
        title = { Text(stringResource(R.string.no_enviar)) },
        text = { OutlinedTextField(motivo, { motivo = it }, label = { Text(stringResource(R.string.motivo_no_envio)) }, minLines = 2, modifier = Modifier.fillMaxWidth()) },
        confirmButton = { TextButton({ if (motivo.isNotBlank()) { rechazar = null; resolver(path, false, motivo.trim()) } }, enabled = motivo.isNotBlank()) { Text(stringResource(R.string.no_enviar)) } },
        dismissButton = { TextButton({ rechazar = null }) { Text(stringResource(R.string.atras)) } }) }
}

/** Mapa en vivo: cada servicio activo en su última posición, del color de su estado; tocar el punto abre el servicio. */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
internal fun MapaSala(e: Estado, abrir: (String) -> Unit) {
    // 1.5.24: estilo «Personas»: cada custodio o chofer con ubicación sale abajo; al elegirlo, el mapa va a su posición,
    // dibuja lo que lleva recorrido (GPS de los equipos o reportes) y la ruta planificada, y abajo sale su ficha con el servicio.
    val ctx = LocalContext.current; val dens = ctx.resources.displayMetrics.density; val noche = MaterialTheme.colorScheme.background.luminance() < .5f
    val P = remember(e.docs) { com.custodiapp.campo.data.personasGps(e.docs) }
    val total = remember(e.docs) { serviciosSala(e.docs, "ruta").size + serviciosSala(e.docs, "programados").size }
    var elegido by remember { mutableStateOf<String?>(null) }
    val sel = P.firstOrNull { it.servicio.id == elegido }
    var recorrido by remember { mutableStateOf<List<Pair<Double, Double>>>(emptyList()) }; var planeada by remember { mutableStateOf<List<Pair<Double, Double>>>(emptyList()) }
    LaunchedEffect(elegido) { recorrido = emptyList(); planeada = emptyList(); val p = P.firstOrNull { it.servicio.id == elegido } ?: return@LaunchedEffect
        recorrido = com.custodiapp.campo.data.recorridoReportes(e.docs, p.servicio)
        if (Campo.almacen.rol != "visitante") try { Campo.recorrido(p.servicio.id).takeIf { it.size >= 2 }?.let { recorrido = it } } catch (x: Exception) {}
        recorrido = com.custodiapp.campo.data.limpiarRecorrido(recorrido)
        val R = com.custodiapp.campo.data.puntosRuta(e.docs, p.servicio); if (R.size >= 2) { planeada = R; com.custodiapp.campo.data.RutasOsrm.ruta(R)?.let { planeada = it } } }
    var mapa by remember { mutableStateOf<org.osmdroid.views.MapView?>(null) }; var ajustado by remember { mutableStateOf(false) }
    fun color(st: String) = (mapOf("ruta" to Tono.azul, "detenido" to Tono.naranja, "novedad" to Tono.rojo, "cargue" to Tono.ambar, "programado" to Tono.morado)[st] ?: Tono.azul).toArgb()
    // marcador: círculo con las iniciales (como la foto en Google Maps) y un pico abajo
    fun icono(nombre: String, c: Int, grande: Boolean): android.graphics.drawable.Drawable {
        val t = ((if (grande) 52 else 40) * dens).toInt(); val h = (t * 1.18f).toInt()
        val b = android.graphics.Bitmap.createBitmap(t, h, android.graphics.Bitmap.Config.ARGB_8888); val cv = android.graphics.Canvas(b)
        val pb = android.graphics.Paint(android.graphics.Paint.ANTI_ALIAS_FLAG).apply { color = android.graphics.Color.WHITE }
        cv.drawPath(android.graphics.Path().apply { moveTo(t * .36f, t * .9f); lineTo(t / 2f, h.toFloat()); lineTo(t * .64f, t * .9f); close() }, pb)
        cv.drawCircle(t / 2f, t / 2f, t / 2f, pb)
        cv.drawCircle(t / 2f, t / 2f, t / 2f - t * .09f, android.graphics.Paint(android.graphics.Paint.ANTI_ALIAS_FLAG).apply { color = c })
        val ini = nombre.split(" ").filter { it.isNotBlank() }.take(2).joinToString("") { it.take(1).uppercase() }.ifEmpty { "?" }
        val pt = android.graphics.Paint(android.graphics.Paint.ANTI_ALIAS_FLAG).apply { color = android.graphics.Color.WHITE; textSize = t * .36f; textAlign = android.graphics.Paint.Align.CENTER; typeface = android.graphics.Typeface.DEFAULT_BOLD }
        cv.drawText(ini, t / 2f, t / 2f - (pt.descent() + pt.ascent()) / 2, pt)
        return android.graphics.drawable.BitmapDrawable(ctx.resources, b) }
    fun gp(p: Pair<Double, Double>) = org.osmdroid.util.GeoPoint(p.first, p.second)
    fun encuadrar(m: org.osmdroid.views.MapView, pts: List<Pair<Double, Double>>, anim: Boolean) { if (pts.isEmpty()) return
        try { if (pts.size == 1) { m.controller.setZoom(15.5); m.controller.animateTo(gp(pts[0])) } else m.zoomToBoundingBox(org.osmdroid.util.BoundingBox.fromGeoPoints(pts.map { gp(it) }).increaseByScale(1.25f), anim, (48 * dens).toInt()) } catch (x: Exception) {} }
    LaunchedEffect(elegido, recorrido) { val m = mapa ?: return@LaunchedEffect; val p = sel ?: return@LaunchedEffect
        val c = parCoords(p.coords) ?: return@LaunchedEffect; encuadrar(m, (recorrido.takeLast(60) + listOf(c)), true) }
    Column(Modifier.fillMaxSize()) {
        Box(Modifier.weight(1f).fillMaxWidth()) {
            AndroidView(modifier = Modifier.fillMaxSize(), factory = { c -> com.custodiapp.campo.ui.MapaBase.nuevo(c, noche).apply { controller.setZoom(6.0); mapa = this } }, update = { m ->
                m.overlays.clear()
                if (sel != null && planeada.size >= 2) m.overlays.add(org.osmdroid.views.overlay.Polyline(m).apply { setPoints(planeada.map { gp(it) })
                    outlinePaint.color = android.graphics.Color.argb(150, 120, 144, 200); outlinePaint.strokeWidth = 5f * dens; outlinePaint.pathEffect = android.graphics.DashPathEffect(floatArrayOf(14f * dens, 10f * dens), 0f) })
                val c0 = sel?.let { parCoords(it.coords) }
                if (sel != null && recorrido.isNotEmpty() && c0 != null) m.overlays.add(org.osmdroid.views.overlay.Polyline(m).apply { setPoints((recorrido + listOf(c0)).map { gp(it) })
                    outlinePaint.color = Tono.verde.copy(alpha = .85f).toArgb(); outlinePaint.strokeWidth = 4f * dens; outlinePaint.strokeCap = android.graphics.Paint.Cap.ROUND; outlinePaint.strokeJoin = android.graphics.Paint.Join.ROUND })
                if (c0 != null) m.overlays.add(org.osmdroid.views.overlay.Polygon(m).apply { points = org.osmdroid.views.overlay.Polygon.pointsAsCircle(gp(c0), 120.0)
                    fillPaint.color = android.graphics.Color.argb(50, 66, 133, 244); outlinePaint.color = android.graphics.Color.argb(140, 66, 133, 244); outlinePaint.strokeWidth = 1.5f * dens })
                P.forEach { p -> parCoords(p.coords)?.let { c ->
                    m.overlays.add(org.osmdroid.views.overlay.Marker(m).apply { position = gp(c); title = p.nombre; setAnchor(org.osmdroid.views.overlay.Marker.ANCHOR_CENTER, org.osmdroid.views.overlay.Marker.ANCHOR_BOTTOM)
                        icon = icono(p.nombre, color(p.servicio.estado), p.servicio.id == elegido); setOnMarkerClickListener { _, _ -> elegido = p.servicio.id; true } }) } }
                if (!ajustado && P.isNotEmpty()) { ajustado = true; val pts = P.mapNotNull { parCoords(it.coords) }
                    m.addOnFirstLayoutListener { _, _, _, _, _ -> encuadrar(m, pts, false) }; if (m.width > 0) encuadrar(m, pts, false) }
                m.invalidate()
            })
            Text(stringResource(R.string.mapa_creditos), Modifier.align(Alignment.BottomStart).padding(8.dp).background(MaterialTheme.colorScheme.surface.copy(alpha = .7f), MaterialTheme.shapes.small).padding(horizontal = 6.dp, vertical = 2.dp), style = MaterialTheme.typography.labelSmall)
            if (sel != null) androidx.compose.material3.FilledTonalIconButton({ elegido = null; mapa?.let { m -> encuadrar(m, P.mapNotNull { parCoords(it.coords) }, true) } }, Modifier.align(Alignment.TopStart).padding(12.dp)) { Icon(Icons.AutoMirrored.Rounded.ArrowBack, stringResource(R.string.atras)) }
        }
        // hoja de abajo
        androidx.compose.material3.Surface(Modifier.fillMaxWidth(), shape = androidx.compose.foundation.shape.RoundedCornerShape(topStart = 28.dp, topEnd = 28.dp), color = MaterialTheme.colorScheme.surfaceContainer, shadowElevation = 8.dp) {
            Column(Modifier.fillMaxWidth().padding(bottom = 92.dp)) {
                Box(Modifier.padding(top = 10.dp, bottom = 6.dp).align(Alignment.CenterHorizontally).size(36.dp, 4.dp).background(MaterialTheme.colorScheme.outlineVariant, androidx.compose.foundation.shape.CircleShape))
                if (sel == null) {
                    Row(Modifier.padding(horizontal = 20.dp, vertical = 4.dp), verticalAlignment = Alignment.CenterVertically) {
                        Text(stringResource(R.string.con_gps_n, P.size), style = MaterialTheme.typography.titleMediumEmphasized, modifier = Modifier.weight(1f))
                        if (total > P.size) Text(stringResource(R.string.sin_ubicacion_mapa, total - P.size), style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant) }
                    if (P.isEmpty()) Text(stringResource(R.string.nadie_gps), Modifier.padding(20.dp), style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    LazyColumn(Modifier.heightIn(max = 300.dp)) { items(P, key = { it.servicio.id }) { p -> FilaPersonaGps(p, e.docs) { elegido = p.servicio.id } } }
                } else FichaPersonaGps(sel, e.docs, recorrido.size, abrir)
            }
        }
    }
}

@Composable
private fun hace(t: String): String { val m = com.custodiapp.campo.data.minutosDesde(t)
    return when { m < 0 -> ""; m < 2 -> stringResource(R.string.ahora_mismo); m < 60 -> stringResource(R.string.hace_min, m.toInt()); m < 1440 -> stringResource(R.string.hace_h, (m / 60).toInt()); else -> stringResource(R.string.hace_d, (m / 1440).toInt()) } }

@Composable
private fun FilaPersonaGps(p: com.custodiapp.campo.data.PersonaGps, docs: JSONObject, elegir: () -> Unit) {
    Row(Modifier.fillMaxWidth().clickable(onClick = elegir).padding(horizontal = 20.dp, vertical = 10.dp), verticalAlignment = Alignment.CenterVertically) {
        Box { com.custodiapp.campo.ui.Avatar(p.nombre, 48)
            Box(Modifier.align(Alignment.BottomEnd).size(14.dp).background(MaterialTheme.colorScheme.surfaceContainer, androidx.compose.foundation.shape.CircleShape).padding(2.dp).background(com.custodiapp.campo.ui.colorEstado(p.servicio.estado).first, androidx.compose.foundation.shape.CircleShape)) }
        Spacer(Modifier.width(14.dp))
        Column(Modifier.weight(1f)) {
            Text(p.nombre, style = MaterialTheme.typography.titleMedium, maxLines = 1, overflow = TextOverflow.Ellipsis)
            Text(p.ubicacion.ifBlank { p.coords }, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant, maxLines = 1, overflow = TextOverflow.Ellipsis)
            Text(stringResource(if (p.rol == "chofer") R.string.chofer else R.string.custodio) + " · " + p.servicio.rutaCorta(docs) + " · " + p.servicio.numero, style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant, maxLines = 1, overflow = TextOverflow.Ellipsis)
        }
        Text(hace(p.t), style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
    }
}

@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
private fun FichaPersonaGps(p: com.custodiapp.campo.data.PersonaGps, docs: JSONObject, nRec: Int, abrir: (String) -> Unit) {
    val ctx = LocalContext.current; val s = p.servicio; val (fondo, tinta) = com.custodiapp.campo.ui.colorEstado(s.estado)
    Column(Modifier.padding(horizontal = 20.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) { com.custodiapp.campo.ui.Avatar(p.nombre, 52); Spacer(Modifier.width(14.dp))
            Column(Modifier.weight(1f)) { Text(p.nombre, style = MaterialTheme.typography.headlineSmall, maxLines = 1, overflow = TextOverflow.Ellipsis)
                Text(stringResource(if (p.rol == "chofer") R.string.chofer else R.string.custodio) + " · " + hace(p.t), style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.onSurfaceVariant) } }
        Text("📍 " + p.ubicacion.ifBlank { p.coords }, style = MaterialTheme.typography.bodyLarge, maxLines = 2, overflow = TextOverflow.Ellipsis)
        // servicio
        Card(onClick = { abrir(s.id) }, shape = MaterialTheme.shapes.extraLarge, colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceContainerHigh), modifier = Modifier.fillMaxWidth()) {
            Row(Modifier.padding(12.dp), verticalAlignment = Alignment.CenterVertically) { FormaEstado(s.estado, 36); Spacer(Modifier.width(10.dp))
                Column(Modifier.weight(1f)) { Text(s.rutaCorta(docs) + "  ·  " + s.numero, style = MaterialTheme.typography.titleSmallEmphasized, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    Text(listOf(s.cliente, s.placa).filter { it.isNotBlank() }.joinToString(" · "), style = MaterialTheme.typography.bodySmall, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    Text(stringResource(R.string.recorrido_puntos, nRec), style = MaterialTheme.typography.labelSmall, color = Tono.verde) }
                androidx.compose.material3.Surface(shape = androidx.compose.foundation.shape.CircleShape, color = fondo) { Text(nombreEstado(s.estado), Modifier.padding(horizontal = 10.dp, vertical = 4.dp), style = MaterialTheme.typography.labelMedium, color = tinta) } } }
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            Button({ abrir(s.id) }, shapes = ButtonDefaults.shapes(), modifier = Modifier.weight(1f), colors = ButtonDefaults.buttonColors(containerColor = Tono.morado, contentColor = Color.White)) { Text(stringResource(R.string.ver_servicio), maxLines = 1) }
            androidx.compose.material3.FilledTonalButton({ com.custodiapp.campo.ui.abrirUrl(ctx, "https://www.google.com/maps/dir/?api=1&destination=" + p.coords.replace(" ", "")) }, shapes = ButtonDefaults.shapes(), modifier = Modifier.weight(1f)) {
                Icon(Icons.Rounded.Directions, null, Modifier.size(18.dp)); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.como_llegar), maxLines = 1) }
            if (p.tel.isNotBlank()) androidx.compose.material3.FilledTonalIconButton({ com.custodiapp.campo.ui.abrirUrl(ctx, "tel:" + p.tel) }) { Icon(Icons.Rounded.Call, stringResource(R.string.llamar)) }
        }
    }
}

@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
internal fun ListaChats(chats: List<com.custodiapp.campo.data.ChatSala>, abrirChat: (String) -> Unit, docs: JSONObject = JSONObject(), hilos: List<com.custodiapp.campo.data.HiloAdm> = emptyList(), abrirAdm: (String, String) -> Unit = { _, _ -> }) {
    val ctx = LocalContext.current
    LazyColumn(Modifier.fillMaxSize(), contentPadding = PaddingValues(16.dp, 12.dp, 16.dp, 120.dp), verticalArrangement = Arrangement.spacedBy(2.dp)) {
        if (hilos.isNotEmpty()) {
            item { Text(stringResource(if (Campo.almacen.rol == "admin") R.string.operadores_chat else R.string.coordinacion), style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.primary, modifier = Modifier.padding(start = 8.dp, bottom = 4.dp)) }
            items(hilos, key = { "adm" + it.clave }) { h -> val i = hilos.indexOf(h)
                ListItem(onClick = { abrirAdm(h.clave, h.nombre) }, shapes = androidx.compose.material3.ListItemDefaults.segmentedShapes(i, hilos.size), colors = com.custodiapp.campo.ui.coloresSegmento(),
                    leadingContent = { com.custodiapp.campo.ui.Avatar(h.nombre, 48) }, supportingContent = { Text(h.texto, maxLines = 1, overflow = TextOverflow.Ellipsis) },
                    trailingContent = { Column(horizontalAlignment = Alignment.End) { Text(fechaHora(h.ultimo, ctx), style = MaterialTheme.typography.labelSmall); if (h.noLeido > 0) Badge(containerColor = Tono.azul, contentColor = Color.White) { Text(h.noLeido.toString()) } } }) {
                    Text(h.nombre, style = if (h.noLeido > 0) MaterialTheme.typography.titleMediumEmphasized else MaterialTheme.typography.titleMedium, maxLines = 1) } }
            if (chats.isNotEmpty()) item { Spacer(Modifier.height(12.dp)); Text(stringResource(R.string.sala_chat), style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.primary, modifier = Modifier.padding(start = 8.dp, bottom = 4.dp)) }
        }
        if (chats.isEmpty() && hilos.isEmpty()) item { Text(stringResource(R.string.sin_chats), Modifier.padding(24.dp), style = MaterialTheme.typography.bodyLarge) }
        items(chats, key = { it.cid }) { c ->
            val i = chats.indexOf(c); val info = remember(docs, c.cid) { com.custodiapp.campo.data.infoChat(docs, c.cid) }
            ListItem(onClick = { abrirChat(c.cid) }, shapes = androidx.compose.material3.ListItemDefaults.segmentedShapes(i, chats.size), colors = com.custodiapp.campo.ui.coloresSegmento(),
                leadingContent = { com.custodiapp.campo.ui.Avatar(c.nombre, 48) },
                overlineContent = info.servicio?.let { s -> { Text(listOf(s.numero, s.rutaCorta(docs), nombreEstado(s.estado)).filter { it.isNotBlank() }.joinToString(" · "), maxLines = 1, overflow = TextOverflow.Ellipsis, color = MaterialTheme.colorScheme.primary) } },
                supportingContent = { Column {
                    // 1.5.11: sin mensajes todavía se muestra el último reporte de su servicio (antes salía un micrófono)
                    val ult = info.servicio?.let { reportesDe(docs, it.id).firstOrNull() }
                    val linea = when { c.texto.isNotBlank() -> c.texto; c.ultimo.isNotBlank() -> "🎤 " + stringResource(R.string.nota_voz); ult != null -> stringResource(R.string.ultimo_reporte) + ": " + nombreNovedad(ult.optString("novedadTipo")) + " · " + fechaHora(ult.optString("t"), ctx); else -> "" }
                    if (linea.isNotBlank()) Text(linea, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    info.ubicacion.ifBlank { info.coords }.takeIf { it.isNotBlank() }?.let { Text("📍 " + it, maxLines = 1, overflow = TextOverflow.Ellipsis, style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant) }
                } },
                trailingContent = { Column(horizontalAlignment = Alignment.End) { Text(fechaHora(c.ultimo, ctx), style = MaterialTheme.typography.labelSmall); if (c.noLeido > 0) Badge(containerColor = Tono.azul, contentColor = Color.White) { Text(c.noLeido.toString()) } } }) {
                Text(c.nombre, style = if (c.noLeido > 0) MaterialTheme.typography.titleMediumEmphasized else MaterialTheme.typography.titleMedium, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
        }
    }
}

@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
private fun MasSala(e: Estado, fichas: List<Pair<String, JSONObject>>, aviso: SnackbarHostState, registros: (String) -> Unit, salir: () -> Unit) {
    val ctx = LocalContext.current; val alc = rememberCoroutineScope(); val visitante = Campo.almacen.rol == "visitante"
    var rechazar by remember { mutableStateOf<String?>(null) }; var motivo by remember { mutableStateOf("") }; var ocupado by remember { mutableStateOf(false) }
    var catalogo by remember { mutableStateOf<String?>(null) }; catalogo?.let { PantallaCatalogo(e, it) { catalogo = null } }
    val okA = stringResource(R.string.cambios_aprobados); val okR = stringResource(R.string.cambios_rechazados)
    fun resolver(uid: String, si: Boolean, m: String = "") { ocupado = true; alc.launch {
        val msg = try { Campo.resolverFicha(uid, si, m); if (si) okA else okR } catch (x: ErrorApi) { if (x.sinRed) ctx.getString(R.string.error_red) else x.message.orEmpty() }
        ocupado = false; aviso.showSnackbar(msg) } }
    LazyColumn(Modifier.fillMaxSize(), contentPadding = PaddingValues(16.dp, 12.dp, 16.dp, 120.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
        if (!visitante) {
            item { Row(verticalAlignment = Alignment.CenterVertically) { Icon(Icons.Rounded.Badge, null, tint = MaterialTheme.colorScheme.primary); Spacer(Modifier.width(8.dp)); Text(stringResource(R.string.cambios_datos), style = MaterialTheme.typography.titleMediumEmphasized, color = MaterialTheme.colorScheme.primary) } }
            if (fichas.isEmpty()) item { Text(stringResource(R.string.sin_cambios_datos), style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant) }
            items(fichas, key = { it.first }) { (uid, f) ->
                Card(shape = MaterialTheme.shapes.extraLarge, colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceContainerLow), modifier = Modifier.fillMaxWidth()) {
                    Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                        Text(f.optString("nombre").ifBlank { uid }, style = MaterialTheme.typography.titleMediumEmphasized)
                        Text(fechaHora(f.optString("t"), ctx), style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        val C = f.optJSONObject("cambios") ?: JSONObject()
                        C.keys().forEach { k -> val x = C.optJSONObject(k); Text("• $k: " + (x?.opt("antes")?.toString().orEmpty().ifBlank { "—" }) + " → " + (x?.opt("despues")?.toString().orEmpty().ifBlank { "—" }), style = MaterialTheme.typography.bodyMedium) }
                        if (f.optString("nota").isNotBlank()) Text("“" + f.optString("nota") + "”", style = MaterialTheme.typography.bodySmall)
                        Spacer(Modifier.height(4.dp))
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            Button(onClick = { resolver(uid, true) }, modifier = Modifier.weight(1f), enabled = !ocupado, colors = ButtonDefaults.buttonColors(containerColor = Tono.verde, contentColor = Color.White)) { Text(stringResource(R.string.aprobar)) }
                            Button(onClick = { rechazar = uid; motivo = "" }, modifier = Modifier.weight(1f), enabled = !ocupado, colors = ButtonDefaults.buttonColors(containerColor = Tono.rojo, contentColor = Color.White)) { Text(stringResource(R.string.rechazar)) }
                        }
                    }
                }
            }
        }
    }
    rechazar?.let { uid -> com.custodiapp.campo.ui.DialogoAncho(onDismissRequest = { rechazar = null }, title = { Text(stringResource(R.string.rechazar)) },
        text = { OutlinedTextField(motivo, { motivo = it }, label = { Text(stringResource(R.string.motivo_rechazo)) }, minLines = 2, modifier = Modifier.fillMaxWidth()) },
        confirmButton = { TextButton({ if (motivo.isNotBlank()) { rechazar = null; resolver(uid, false, motivo.trim()) } }, enabled = motivo.isNotBlank()) { Text(stringResource(R.string.rechazar)) } },
        dismissButton = { TextButton({ rechazar = null }) { Text(stringResource(R.string.atras)) } }) }
}

/**
 * Servicio visto por la sala (1.5.2, igualado al panel del custodio): logo del cliente, guía, precintos, estado (2 líneas), avance,
 * último reporte, botones por color (ver en el mapa naranja, registrar entrega verde, registrar parada azul, nuevo reporte morado),
 * camión, equipo con llamar / WhatsApp / Telegram / chat, recorrido y manifiesto, e historial.
 */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun PantallaServicioSala(e: Estado, sid: String, volver: () -> Unit, historial: () -> Unit, mapa: () -> Unit = {}, chat: (String) -> Unit) {
    val d = e.docs.optJSONObject("servicios/$sid") ?: run { volver(); return }
    val s = Servicio(sid, d); val ctx = LocalContext.current; val visitante = Campo.almacen.rol == "visitante"
    var reportar by remember { mutableStateOf<String?>(null) }; val aviso = remember { SnackbarHostState() }
    val activo = !visitante && s.estado != "entregado"; val menu = remember { MenuServicio() }; var verMenu by remember { mutableStateOf(false) }
    Scaffold(topBar = { TopAppBar(actions = { if (!visitante) Box {
                androidx.compose.material3.IconButton({ verMenu = true }) { Icon(Icons.Rounded.MoreVert, stringResource(R.string.mas_opciones)) }
                androidx.compose.material3.DropdownMenu(verMenu, { verMenu = false }, shape = MaterialTheme.shapes.extraLarge) {
                    androidx.compose.material3.DropdownMenuItem({ Text(stringResource(R.string.editar_servicio)) }, { verMenu = false; menu.editar.value = true }, leadingIcon = { Icon(Icons.Rounded.Edit, null, tint = Tono.ambar) })
                    if (s.estado != "entregado") androidx.compose.material3.DropdownMenuItem({ Text(stringResource(R.string.suspender_cancelar)) }, { verMenu = false; menu.cierre.value = true }, leadingIcon = { Icon(Icons.Rounded.Block, null, tint = Tono.naranja) })
                    androidx.compose.material3.DropdownMenuItem({ Text(stringResource(R.string.eliminar_servicio), color = Tono.rojo) }, { verMenu = false; menu.borrar.value = true }, leadingIcon = { Icon(Icons.Rounded.Delete, null, tint = Tono.rojo) })
                } } },
        title = { Row(verticalAlignment = Alignment.CenterVertically) {
                com.custodiapp.campo.ui.LogoFoto(d.optString("clienteLogo"), 40.dp, androidx.compose.material.icons.Icons.Rounded.Business, MaterialTheme.colorScheme.primaryContainer, MaterialTheme.colorScheme.onPrimaryContainer)
                Spacer(Modifier.width(10.dp))
                Column { if (s.cliente.isNotBlank()) Text(s.cliente, style = MaterialTheme.typography.labelLargeEmphasized, color = MaterialTheme.colorScheme.primary, maxLines = 1); Text(s.rutaCorta(e.docs), style = MaterialTheme.typography.titleLargeEmphasized, maxLines = 1) } } },
            navigationIcon = { com.custodiapp.campo.ui.BotonAtras(volver) }) },
        floatingActionButton = { if (activo) {
            // 1.5.3: la misma secuencia del custodio: «Ya llegó al punto de salida» (naranja) → «Iniciar ruta» (azul) → «Nuevo reporte» (morado)
            val paso = remember(e.docs) { com.custodiapp.campo.data.pasoSala(e.docs, s) }
            androidx.compose.material3.MediumExtendedFloatingActionButton(
                text = { Text(stringResource(when (paso) { "ESPERA" -> R.string.sala_en_salida; "INICIO" -> R.string.iniciar_ruta; else -> R.string.nuevo_reporte_sala }), maxLines = 1, style = MaterialTheme.typography.titleMediumEmphasized) },
                icon = { Icon(when (paso) { "ESPERA" -> Icons.Rounded.HourglassTop; "INICIO" -> Icons.Rounded.PlayArrow; else -> Icons.Rounded.EditNote }, null) },
                onClick = { reportar = when (paso) { "ESPERA" -> com.custodiapp.campo.data.NOV_ESPERA; "INICIO" -> "Inicio de ruta"; else -> "" } },
                containerColor = when (paso) { "ESPERA" -> Tono.naranja; "INICIO" -> Tono.azul; else -> Tono.morado }, contentColor = Color.White)
        } },
        snackbarHost = { SnackbarHost(aviso) }) { pad ->
        Box(Modifier.fillMaxSize(), contentAlignment = Alignment.TopCenter) { LazyColumn(Modifier.fillMaxHeight().widthIn(max = 760.dp).padding(top = pad.calculateTopPadding()), contentPadding = PaddingValues(16.dp, 4.dp, 16.dp, 120.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            item { Column(verticalArrangement = Arrangement.spacedBy(8.dp)) { com.custodiapp.campo.ui.GuiaBarras(s.numero); com.custodiapp.campo.ui.Sellos(s.precintos, stringResource(R.string.sin_precinto), stringResource(R.string.precinto)) } }
            item {
                // 1.5.12: cada estado con su color fuerte (entregado verde, en ruta azul, detenido naranja, novedad rojo, cargue ámbar)
                val (fondo, tinta) = if (d.optString("cierre").isNotBlank()) com.custodiapp.campo.ui.colorFuerte("novedad") else if (s.estado == "programado") com.custodiapp.campo.ui.colorEstado(s.estado) else com.custodiapp.campo.ui.colorFuerte(s.estado)
                Card(shape = MaterialTheme.shapes.extraLarge, colors = CardDefaults.cardColors(containerColor = fondo, contentColor = tinta)) {
                    Row(Modifier.padding(16.dp).fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                        FormaEstado(s.estado, 48); Spacer(Modifier.width(12.dp))
                        Column(Modifier.weight(1f)) {
                            Text(when (d.optString("cierre")) { "cancelado" -> stringResource(R.string.cancelado); "suspendido" -> stringResource(R.string.suspendido); else -> nombreEstado(s.estado) }, style = MaterialTheme.typography.titleLargeEmphasized)
                            if (d.optString("cierreMotivo").isNotBlank()) Text(d.optString("cierreMotivo"), style = MaterialTheme.typography.bodySmall)
                            Text(stringResource(R.string.ultima_ubicacion) + ": " + s.ubicacion.ifBlank { stringResource(R.string.sin_reportar) }, style = MaterialTheme.typography.bodyMedium, maxLines = 2, overflow = TextOverflow.Ellipsis)
                            if (s.actualizado.isNotBlank()) Text(fechaHora(s.actualizado, ctx), style = MaterialTheme.typography.labelSmall)
                        }
                    }
                }
            }
            item { com.custodiapp.campo.ui.ProgresoServicio(s.avance(d.optString("coords")), if (s.inicioRuta.isEmpty()) stringResource(R.string.sin_iniciar) else s.origen.substringBefore(" ("), s.destino.substringBefore(" ("), com.custodiapp.campo.data.estadosParadas(s)) }
            reportesDe(e.docs, sid).firstOrNull()?.let { r0 -> item { Text(stringResource(R.string.ultimo_reporte) + ": " + nombreNovedad(r0.optString("novedadTipo")) + " · " + fechaHora(r0.optString("t"), ctx), style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant, maxLines = 2, overflow = TextOverflow.Ellipsis) } }
            // acciones de la sala con el mismo código de colores que el panel del custodio
            item {
                Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                    if (parCoords(d.optString("coords")) != null) Accion(Icons.Rounded.Map, stringResource(R.string.ver_en_mapa), color = "destino") { mapa() }
                    if (activo && s.enRuta) Accion(Icons.Rounded.Check, stringResource(R.string.registrar_entrega), color = "entrega") { reportar = "Llegada a destino" }
                    // 1.5.12: las paradas como en el panel del custodio: «Paradas · n/N» (azul) y, en una parada, «Reiniciar ruta» (naranja); marca llegada y salida
                    if (activo && s.enRuta && s.paradas.isNotEmpty()) BotonParadas(s, true) { reportar = "PARADA" }
                    else if (activo && s.enRuta) Accion(androidx.compose.material.icons.Icons.Rounded.LocalParking, stringResource(R.string.registrar_parada), color = "ruta") { reportar = "Parada autorizada (programada)" }
                    if (activo && !s.enRuta) Accion(Icons.Rounded.Warning, stringResource(R.string.reportar_novedad), color = "novedad") { reportar = "" }
                    if (!visitante) Accion(Icons.Rounded.History, stringResource(R.string.ver_historial), color = "ruta") { historial() }
                }
            }
            if (!visitante) item { Column(verticalArrangement = Arrangement.spacedBy(10.dp)) { AccionesSalaServicio(e, s, aviso, menu, volver) } }
            if (visitante && s.estado == "entregado") item { val alcD = rememberCoroutineScope(); Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                Accion(Icons.Rounded.TaskAlt, stringResource(R.string.descargar_cumplido), color = "entrega") { com.custodiapp.campo.ui.abrirDocServicio(ctx, alcD, s, "cumplido") }
                Accion(Icons.Rounded.Download, stringResource(R.string.descargar_informe), tono = true) { com.custodiapp.campo.ui.abrirDocServicio(ctx, alcD, s, "reporte") } } }
            item { com.custodiapp.campo.ui.TarjetaCamion(s.placa, s.marca, d.optString("carga")) }
            if (!visitante || d.optBoolean("contactoVisitante")) item {
                Seccion(stringResource(R.string.equipo)) {
                    listOf("conductor" to R.string.chofer, "conductor2" to R.string.chofer, "escolta" to R.string.custodio, "escolta2" to R.string.custodio).forEach { (k, r) ->
                        val x = d.optJSONObject(k) ?: return@forEach; if (x.optString("nombre").isBlank() || (k == "escolta" && d.optBoolean("sinEscolta"))) return@forEach
                        val cid = x.optString("escId").ifBlank { x.optString("conId") }
                        Persona(stringResource(r) + (if (k.endsWith("2")) " 2" else ""), x.optString("nombre"), x.optString("tel"), x.optString("telegram")) {
                            Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                                if (k.startsWith("escolta")) com.custodiapp.campo.ui.VehiculoCustodio(x.optString("vehiculo"), x.optString("tipoVeh"), if (x.has("armado")) x.optBoolean("armado") else null)
                                if (!visitante && cid.isNotBlank()) androidx.compose.material3.FilledTonalButton({ chat(cid) }, contentPadding = PaddingValues(horizontal = 12.dp)) { Icon(Icons.AutoMirrored.Rounded.Chat, null, Modifier.size(18.dp)); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.escribir)) }
                            }
                        }
                    }
                }
            }
            item { com.custodiapp.campo.ui.TarjetaRecorrido(s.origenDir.ifBlank { s.origen }, s.destinoDir.ifBlank { s.destino }, {}, { mapa() }) }
            if (!visitante && s.manifiesto.isNotEmpty()) item { Manifiesto(s.manifiesto) }
        }
        }
    }
    reportar?.let { pre -> FormReporteSala(s, aviso, pre) { reportar = null } }
}

/** «Nuevo reporte» de la sala: ubicación, novedad, estado y detalle; sale directo al cliente. */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
internal fun FormReporteSala(s: Servicio, aviso: SnackbarHostState, pre: String = "", cerrar: () -> Unit) {
    val ctx = LocalContext.current; val alc = rememberCoroutineScope()
    var ubic by remember { mutableStateOf(s.ubicacion) }; var coords by remember { mutableStateOf(s.d.optString("coords")) }
    val par = if (pre == "PARADA") com.custodiapp.campo.data.paradaProx(s) else null
    val pre2 = when { par == null -> if (pre == "PARADA") "Parada autorizada (programada)" else pre; par.second == "salio" -> com.custodiapp.campo.data.NOV_SALE; else -> com.custodiapp.campo.data.NOV_LLEGA }
    var nov by remember { mutableStateOf(pre2) }; var estado by remember { mutableStateOf(if (pre2.isNotEmpty()) estadoDe(pre2) else if (s.estado in listOf("programado", "entregado")) "cargue" else s.estado) }
    val entrega = nov == "Llegada a destino"; var recibe by remember { mutableStateOf("") }; var recibeDoc by remember { mutableStateOf("") }
    var det by remember { mutableStateOf("") }; var verNov by remember { mutableStateOf(false) }; var ocupado by remember { mutableStateOf(false) }; var err by remember { mutableStateOf("") }
    // 1.5.10: fotos del reporte de la sala (se suben al tocarlas, antes de publicar)
    val fotos = remember { androidx.compose.runtime.mutableStateListOf<Pair<String, android.graphics.Bitmap?>>() }; var subiendo by remember { mutableStateOf(false) }
    fun subir(f: java.io.File) { subiendo = true; alc.launch {
        try { val (mx, q) = com.custodiapp.campo.data.Fotos.calidad(Campo.marca()); val b = kotlinx.coroutines.withContext(kotlinx.coroutines.Dispatchers.IO) { com.custodiapp.campo.data.Fotos.comprimir(f, mx, q) }
            val id = Campo.subirFotoFicha(b, "reportes"); fotos.add(id to android.graphics.BitmapFactory.decodeByteArray(b, 0, b.size, android.graphics.BitmapFactory.Options().apply { inSampleSize = 4 })) }
        catch (x: Throwable) { if (x is kotlinx.coroutines.CancellationException) throw x; err = ctx.getString(R.string.foto_no_sube) } finally { f.delete(); subiendo = false } } }
    var pendF by remember { mutableStateOf<java.io.File?>(null) }
    val tomarFoto = com.custodiapp.campo.ui.rememberTomarFoto("rs") { f -> subir(f) }
    val galeria = androidx.activity.compose.rememberLauncherForActivityResult(androidx.activity.result.contract.ActivityResultContracts.PickVisualMedia()) { u -> u?.let {
        val f = java.io.File(ctx.cacheDir, "rs" + System.nanoTime() + ".jpg"); try { ctx.contentResolver.openInputStream(it)?.use { i -> f.outputStream().use { o -> i.copyTo(o) } }; subir(f) } catch (x: Exception) {} } }
    val okTxt = stringResource(R.string.reporte_publicado); val errNov = stringResource(R.string.err_novedad); val errUb = stringResource(R.string.err_ubicacion)
    // 1.5.39: fondo como «Nuevo servicio» para que cada sección (Ubicación, Novedad, Fotos) se vea como tarjeta aparte
    ModalBottomSheet(onDismissRequest = cerrar, sheetState = androidx.compose.material3.rememberModalBottomSheetState(skipPartiallyExpanded = true), containerColor = MaterialTheme.colorScheme.surface) {
        Column(Modifier.fillMaxWidth().verticalScroll(rememberScrollState()).imePadding().padding(start = 16.dp, end = 16.dp, bottom = 28.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            Text(stringResource(R.string.nuevo_reporte_sala), style = MaterialTheme.typography.titleLargeEmphasized)
            par?.let { (i, a) -> val nombre = s.paradas.getOrNull(i)?.nombre.orEmpty()
                Card(colors = CardDefaults.cardColors(containerColor = if (a == "salio") Tono.naranja else Tono.azul, contentColor = Color.White), shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth()) {
                    Text((if (a == "salio") stringResource(R.string.reiniciar_ruta) else stringResource(R.string.registrar_parada)) + " · " + (i + 1) + " · " + nombre, Modifier.padding(14.dp), style = MaterialTheme.typography.titleMediumEmphasized) } }
            BloqueForm(Icons.Rounded.Place, stringResource(R.string.ubicacion), Tono.azul, plegable = true, abierto0 = true, resumen = ubic) {
            OutlinedTextField(ubic, { ubic = it }, label = { Text(stringResource(R.string.ubicacion)) }, modifier = Modifier.fillMaxWidth(), shape = MaterialTheme.shapes.large)
            CampoGps(coords, { coords = it }, s.d.optJSONObject("gpsVivo") == null)
            // 1.5.4: tomar la ubicación del custodio o del chofer (su último reporte con GPS), como «Ubicación del GPS» de la web
            val docsU = Campo.almacen.docs()
            val opc = listOf("escolta", "escolta2", "conductor", "conductor2").mapNotNull { k -> com.custodiapp.campo.data.ubicacionPersona(docsU, s, k)?.let { u -> (s.d.optJSONObject(k)?.optString("nombre").orEmpty()) to u } }
            // 1.5.18: el GPS en vivo del custodio o chofer (si lo tiene activado), como «Ubicación del GPS» de la web
            val gv = s.d.optJSONObject("gpsVivo")?.takeIf { parCoords(it.optString("coords")) != null }
            if (gv != null) androidx.compose.material3.AssistChip({ coords = gv.optString("coords").replace(" ", ""); if (ubic.isBlank()) ubic = gv.optString("coords") },
                label = { Text(stringResource(R.string.gps_de, gv.optString("quien").ifBlank { stringResource(R.string.custodio) } + " · " + fechaHora(gv.optString("t"), ctx)), maxLines = 1) },
                colors = androidx.compose.material3.AssistChipDefaults.assistChipColors(containerColor = Tono.verde.copy(alpha = .15f)))
            if (opc.isNotEmpty() || s.d.optString("coords").isNotBlank()) {
                Text(stringResource(R.string.tomar_ubicacion), style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.primary)
                androidx.compose.foundation.layout.FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    opc.forEach { (n, u) -> androidx.compose.material3.AssistChip({ ubic = u.first.ifBlank { u.second }; coords = u.second }, label = { Text("📍 " + n + " · " + fechaHora(u.third, ctx), maxLines = 1) }) }
                    if (s.d.optString("coords").isNotBlank()) androidx.compose.material3.AssistChip({ ubic = s.ubicacion; coords = s.d.optString("coords") }, label = { Text("📍 " + stringResource(R.string.ubic_servicio)) })
                }
            }
            }
            BloqueForm(Icons.Rounded.Campaign, stringResource(R.string.novedad), Tono.naranja, plegable = true, abierto0 = true, resumen = if (nov.isEmpty()) "" else nombreNovedad(nov)) {
            val (cN, tN) = if (nov.isEmpty()) MaterialTheme.colorScheme.surfaceContainerHighest to MaterialTheme.colorScheme.onSurface else com.custodiapp.campo.ui.colorFuerte(estadoDe(nov))
            Card(onClick = { verNov = true }, shape = MaterialTheme.shapes.extraLarge, colors = CardDefaults.cardColors(containerColor = cN, contentColor = tN), modifier = Modifier.fillMaxWidth()) {
                Text(if (nov.isEmpty()) stringResource(R.string.novedad) else nombreNovedad(nov), Modifier.padding(16.dp), style = MaterialTheme.typography.titleMediumEmphasized)
            }
            if (entrega) {
                // 1.5.2: la sala registra la entrega (sin firma en el teléfono): quién recibe y su documento
                OutlinedTextField(recibe, { recibe = it }, label = { Text(stringResource(R.string.recibe_nombre)) }, singleLine = true, modifier = Modifier.fillMaxWidth(), shape = MaterialTheme.shapes.large)
                OutlinedTextField(recibeDoc, { recibeDoc = it }, label = { Text(stringResource(R.string.num_documento)) }, singleLine = true, modifier = Modifier.fillMaxWidth(), shape = MaterialTheme.shapes.large)
            } else com.custodiapp.campo.ui.BotonesConectados(listOf("cargue", "ruta", "detenido", "novedad").map { it to nombreEstado(it) }, estado, colores = true) { estado = it }
            OutlinedTextField(det, { det = it }, label = { Text(stringResource(R.string.detalle)) }, minLines = 2, modifier = Modifier.fillMaxWidth(), shape = MaterialTheme.shapes.large)
            }
            BloqueForm(Icons.Rounded.PhotoCamera, stringResource(R.string.fotos), Tono.morado, plegable = true, abierto0 = fotos.isNotEmpty(), resumen = if (fotos.isEmpty()) "" else fotos.size.toString()) {
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
                fotos.forEach { (id, bm) -> Box { if (bm != null) androidx.compose.foundation.Image(bm.asImageBitmap(), null, Modifier.size(64.dp).clip(MaterialTheme.shapes.medium), contentScale = androidx.compose.ui.layout.ContentScale.Crop)
                    androidx.compose.material3.FilledIconButton({ fotos.removeAll { it.first == id } }, Modifier.align(Alignment.TopEnd).size(22.dp)) { Icon(Icons.Rounded.Close, stringResource(R.string.quitar), Modifier.size(14.dp)) } } }
                if (subiendo) androidx.compose.material3.CircularProgressIndicator(Modifier.size(28.dp))
                if (fotos.size < 8) {
                    androidx.compose.material3.FilledTonalIconButton({ tomarFoto() }) { Icon(Icons.Rounded.PhotoCamera, stringResource(R.string.tomar_foto)) }
                    androidx.compose.material3.FilledTonalIconButton({ galeria.launch(androidx.activity.result.PickVisualMediaRequest(androidx.activity.result.contract.ActivityResultContracts.PickVisualMedia.ImageOnly)) }) { Icon(Icons.Rounded.PhotoLibrary, stringResource(R.string.agregar_foto)) }
                }
            }
            }
            if (err.isNotEmpty()) Text(err, color = MaterialTheme.colorScheme.error)
            Button(onClick = {
                when { ubic.isBlank() -> { err = errUb; return@Button }; nov.isBlank() -> { err = errNov; return@Button } }
                ocupado = true; err = ""
                alc.launch {
                    try { Campo.reporteSala(s.id, ubic.trim(), coords.trim(), if (entrega) "entregado" else estado, nov, det.trim(), recibe.trim(), recibeDoc.trim(), fotos.map { it.first }, par?.let { (i, a) -> JSONObject().put("a", a).put("i", i).put("n", s.paradas.getOrNull(i)?.nombre.orEmpty()) }); cerrar(); aviso.showSnackbar(okTxt) }
                    catch (x: ErrorApi) { err = if (x.sinRed) ctx.getString(R.string.error_red) else x.message.orEmpty() }
                    ocupado = false
                }
            }, modifier = Modifier.fillMaxWidth().height(56.dp), enabled = !ocupado && !subiendo, shapes = ButtonDefaults.shapes(), colors = ButtonDefaults.buttonColors(containerColor = if (entrega) Tono.verde else Tono.morado, contentColor = Color.White)) {
                Icon(Icons.AutoMirrored.Rounded.Send, null); Spacer(Modifier.width(8.dp)); Text(stringResource(R.string.publicar), style = MaterialTheme.typography.titleMedium)
            }
        }
    }
    if (verNov) ModalBottomSheet(onDismissRequest = { verNov = false }) {
        LazyColumn(Modifier.fillMaxWidth().padding(bottom = 24.dp)) {
            NOVEDADES.forEach { g ->
                item { Text(when (com.custodiapp.campo.ui.idioma()) { "en" -> g.en; "pt" -> g.pt; else -> g.es }, Modifier.padding(start = 24.dp, top = 14.dp, bottom = 4.dp), style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.primary) }
                items(g.items) { n -> ListItem(onClick = { nov = n.es; estado = n.estado.takeIf { it != "entregado" } ?: estado; verNov = false }, leadingContent = { FormaEstado(n.estado, 32) }) { Text(nombreNovedad(n.es)) } }
            }
        }
    }
}

/** Chat de la sala con un custodio o chofer (1.5.3: al estilo Telegram, con su servicio y su última ubicación fijados arriba). */
@Composable
fun PantallaChatSala(e: Estado, cid: String, volver: () -> Unit, abrirServicio: (String) -> Unit = {}) {
    val ctx = LocalContext.current; val M = remember(e.docs) { mensajes(e.docs, cid) }
    val nombre = e.docs.optJSONObject("chats/$cid")?.optString("nombre").orEmpty().ifBlank { cid }
    val info = remember(e.docs) { com.custodiapp.campo.data.infoChat(e.docs, cid) }
    LaunchedEffect(M.size) { Campo.chatLeidoSala(cid) }
    val s = info.servicio
    val rol = when (info.rol) { "custodio" -> stringResource(R.string.custodio); "chofer" -> stringResource(R.string.chofer); else -> "" }
    com.custodiapp.campo.ui.FondoChat {
        Column(Modifier.fillMaxSize()) {
            com.custodiapp.campo.ui.CabeceraChat(nombre, listOf(rol, s?.let { nombreEstado(it.estado) }.orEmpty()).filter { it.isNotBlank() }.joinToString(" · "), volver,
                info.tel.takeIf { it.isNotBlank() }?.let { t -> { com.custodiapp.campo.ui.abrirUrl(ctx, "tel:" + t) } })
            if (s != null) com.custodiapp.campo.ui.FijadoServicio(listOf(s.numero, s.rutaCorta(e.docs)).filter { it.isNotBlank() }.joinToString(" · "),
                (info.ubicacion.ifBlank { info.coords }).let { u -> if (u.isBlank()) "" else u + (if (info.t.isNotBlank()) " · " + fechaHora(info.t, ctx) else "") },
                { abrirServicio(s.id) }, info.coords.takeIf { parCoords(it) != null }?.let { c -> { com.custodiapp.campo.ui.abrirUrl(ctx, com.custodiapp.campo.ui.mapaDe(c)) } })
            else com.custodiapp.campo.ui.FijadoServicio(stringResource(R.string.sin_servicio_activo), "", null, null)
            com.custodiapp.campo.ui.MensajesChat(M, { it.deSala }, com.custodiapp.campo.data.sinLeerDelOtro(e.docs, cid, true),
                { m -> if (m.deSala && m.nombre.isNotBlank() && m.nombre != Campo.almacen.nombre) m.nombre else "" }, stringResource(R.string.chat_vacio), Modifier.weight(1f))
            com.custodiapp.campo.ui.BarraChat({ Campo.enviarChatSala(cid, it); Campo.pronto() }) { Campo.enviarNotaSala(cid, it) }
        }
    }
}

/** 1.5.12: un servicio en el mapa con la ruta trazada (salida → paradas → destino), las paradas, el destino y su última posición. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun PantallaMapaServicio(e: Estado, sid: String, volver: () -> Unit) {
    val d = e.docs.optJSONObject("servicios/$sid") ?: run { volver(); return }; val s = Servicio(sid, d); val ctx = LocalContext.current
    val pa = com.custodiapp.campo.data.posActual(s); val pos = pa?.let { parCoords(it.first) }
    val PR = remember(e.docs) { com.custodiapp.campo.data.puntosRuta(e.docs, s) }; val ori = PR.firstOrNull(); val des = PR.lastOrNull()
    val par = (0 until (d.optJSONArray("paradasP")?.length() ?: 0)).mapNotNull { d.optJSONArray("paradasP")?.optJSONObject(it)?.optString("coords")?.let { c -> parCoords(c) } }
    var ruta by remember { mutableStateOf<List<Pair<Double, Double>>>(emptyList()) }
    LaunchedEffect(sid) { val P = com.custodiapp.campo.data.puntosRuta(e.docs, s); if (P.size >= 2) ruta = com.custodiapp.campo.data.RutasOsrm.ruta(P) ?: P }
    val dens = ctx.resources.displayMetrics.density
    fun punto(color: Int, tamDp: Int, icono: Int?): android.graphics.drawable.Drawable { val t = (tamDp * dens).toInt()
        val b = android.graphics.Bitmap.createBitmap(t, t, android.graphics.Bitmap.Config.ARGB_8888); val cv = android.graphics.Canvas(b)
        cv.drawCircle(t / 2f, t / 2f, t / 2f, android.graphics.Paint(android.graphics.Paint.ANTI_ALIAS_FLAG).apply { this.color = android.graphics.Color.WHITE })
        cv.drawCircle(t / 2f, t / 2f, t / 2f - t * .12f, android.graphics.Paint(android.graphics.Paint.ANTI_ALIAS_FLAG).apply { this.color = color })
        icono?.let { androidx.core.content.ContextCompat.getDrawable(ctx, it)?.mutate()?.apply { setTint(android.graphics.Color.WHITE); setBounds((t * .25f).toInt(), (t * .25f).toInt(), (t * .75f).toInt(), (t * .75f).toInt()); draw(cv) } }
        return android.graphics.drawable.BitmapDrawable(ctx.resources, b) }
    var ajustado by remember { mutableStateOf(false) }; val noche = MaterialTheme.colorScheme.background.luminance() < .5f
    Scaffold(topBar = { TopAppBar(title = { Column { Text(s.rutaCorta(e.docs), style = MaterialTheme.typography.titleLargeEmphasized); Text(s.ubicacion, style = MaterialTheme.typography.labelMedium, maxLines = 1) } }, navigationIcon = { com.custodiapp.campo.ui.BotonAtras(volver) }) }) { pad ->
        // 1.5.39: como el mapa de personas, pero abajo va la ficha del servicio (estado, tripulación, ubicación, último reporte)
        Column(Modifier.fillMaxSize().padding(pad)) {
        AndroidView(modifier = Modifier.weight(1f).fillMaxWidth(), factory = { c ->
            com.custodiapp.campo.ui.MapaBase.nuevo(c, noche).apply { controller.setZoom(7.0) }
        }, update = { m ->
            m.overlays.clear()
            fun gp(p: Pair<Double, Double>) = org.osmdroid.util.GeoPoint(p.first, p.second)
            if (ruta.size >= 2) m.overlays.add(org.osmdroid.views.overlay.Polyline(m).apply { setPoints(ruta.map { gp(it) }); outlinePaint.color = Tono.azul.toArgb(); outlinePaint.strokeWidth = 9f * dens / 2; outlinePaint.strokeCap = android.graphics.Paint.Cap.ROUND })
            fun marca(p: Pair<Double, Double>, ic: android.graphics.drawable.Drawable, t: String) = m.overlays.add(org.osmdroid.views.overlay.Marker(m).apply { position = gp(p); icon = ic; title = t; setAnchor(org.osmdroid.views.overlay.Marker.ANCHOR_CENTER, org.osmdroid.views.overlay.Marker.ANCHOR_CENTER) })
            ori?.let { marca(it, punto(Tono.azul.toArgb(), 22, null), s.origen) }
            par.forEach { marca(it, punto(android.graphics.Color.DKGRAY, 18, null), "P") }
            des?.let { marca(it, punto(Tono.rojo.toArgb(), 26, null), s.destino) }
            pos?.let { marca(it, punto(com.custodiapp.campo.ui.colorFuerte(s.estado).first.toArgb(), 36, R.drawable.ic_frente), s.numero) }
            val todos = listOfNotNull(ori, des, pos) + par + ruta
            if (!ajustado && todos.isNotEmpty()) { ajustado = ruta.size >= 2 || (ori == null || des == null)
                val ir = { try { if (todos.size == 1) { m.controller.setZoom(14.0); m.controller.setCenter(gp(todos[0])) } else m.zoomToBoundingBox(org.osmdroid.util.BoundingBox.fromGeoPoints(todos.map { gp(it) }), false, (48 * dens).toInt()) } catch (x: Exception) {} }
                if (m.width > 0) ir() else m.addOnFirstLayoutListener { _, _, _, _, _ -> ir() } }
            m.invalidate()
        })
        androidx.compose.material3.Surface(Modifier.fillMaxWidth(), shape = androidx.compose.foundation.shape.RoundedCornerShape(topStart = 28.dp, topEnd = 28.dp), color = MaterialTheme.colorScheme.surfaceContainer, shadowElevation = 8.dp) {
            Column(Modifier.fillMaxWidth().navigationBarsPadding().padding(bottom = 16.dp)) {
                Box(Modifier.padding(top = 10.dp, bottom = 6.dp).align(Alignment.CenterHorizontally).size(36.dp, 4.dp).background(MaterialTheme.colorScheme.outlineVariant, androidx.compose.foundation.shape.CircleShape))
                FichaServicioMapa(s, e.docs, pa, volver)
            }
        }
        }
    }
}

/** 1.5.39: ficha del servicio en «Ver en el mapa» (en vez de la del custodio): estado, ruta, tripulación con llamar, ubicación y último reporte. */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
internal fun FichaServicioMapa(s: Servicio, docs: JSONObject, pa: Triple<String, String, String>?, verServicio: () -> Unit) {
    val ctx = LocalContext.current; val (fondo, tinta) = com.custodiapp.campo.ui.colorEstado(s.estado)
    Column(Modifier.padding(horizontal = 20.dp).heightIn(max = 380.dp).verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) { FormaEstado(s.estado, 48); Spacer(Modifier.width(14.dp))
            Column(Modifier.weight(1f)) { Text(s.rutaCorta(docs), style = MaterialTheme.typography.headlineSmall, maxLines = 1, overflow = TextOverflow.Ellipsis)
                Text(listOf(s.numero, s.cliente, s.placa).filter { it.isNotBlank() }.joinToString(" · "), style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.onSurfaceVariant, maxLines = 1, overflow = TextOverflow.Ellipsis) }
            androidx.compose.material3.Surface(shape = androidx.compose.foundation.shape.CircleShape, color = fondo) { Text(nombreEstado(s.estado), Modifier.padding(horizontal = 10.dp, vertical = 4.dp), style = MaterialTheme.typography.labelMedium, color = tinta) } }
        val ub = s.ubicacion.ifBlank { pa?.first.orEmpty() }
        if (ub.isNotBlank()) Text("📍 " + ub + (pa?.third?.takeIf { it.isNotBlank() }?.let { "  ·  " + hace(it) } ?: ""), style = MaterialTheme.typography.bodyLarge, maxLines = 2, overflow = TextOverflow.Ellipsis)
        if (s.paradas.isNotEmpty()) com.custodiapp.campo.ui.LineaParadas(s.paradas, s.estado != "programado") {}
        // tripulación
        listOf("escolta" to R.string.custodio, "escolta2" to R.string.custodio, "conductor" to R.string.chofer, "conductor2" to R.string.chofer).forEach { (k, r) ->
            val n = s.persona(k); if (n.isNotBlank()) Card(shape = MaterialTheme.shapes.extraLarge, colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceContainerHigh), modifier = Modifier.fillMaxWidth()) {
                Row(Modifier.padding(horizontal = 12.dp, vertical = 8.dp), verticalAlignment = Alignment.CenterVertically) { com.custodiapp.campo.ui.Avatar(n, 40); Spacer(Modifier.width(12.dp))
                    Column(Modifier.weight(1f)) { Text(n, style = MaterialTheme.typography.titleSmallEmphasized, maxLines = 1, overflow = TextOverflow.Ellipsis); Text(stringResource(r), style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant) }
                    val tel = s.telefono(k); if (tel.isNotBlank()) androidx.compose.material3.FilledTonalIconButton({ com.custodiapp.campo.ui.abrirUrl(ctx, "tel:" + tel) }) { Icon(Icons.Rounded.Call, stringResource(R.string.llamar)) } } } }
        reportesDe(docs, s.id).firstOrNull()?.let { u -> Text(stringResource(R.string.ultimo_reporte) + ": " + nombreNovedad(u.optString("novedadTipo")) + " · " + fechaHora(u.optString("fecha").ifBlank { u.optString("creado") }, ctx), style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant, maxLines = 2, overflow = TextOverflow.Ellipsis) }
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            Button(verServicio, shapes = ButtonDefaults.shapes(), modifier = Modifier.weight(1f), colors = ButtonDefaults.buttonColors(containerColor = Tono.morado, contentColor = Color.White)) { Text(stringResource(R.string.ver_servicio), maxLines = 1) }
            pa?.first?.takeIf { parCoords(it) != null }?.let { c -> androidx.compose.material3.FilledTonalButton({ com.custodiapp.campo.ui.abrirUrl(ctx, "https://www.google.com/maps/dir/?api=1&destination=" + c.replace(" ", "")) }, shapes = ButtonDefaults.shapes(), modifier = Modifier.weight(1f)) {
                Icon(Icons.Rounded.Directions, null, Modifier.size(18.dp)); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.como_llegar), maxLines = 1) } }
        }
    }
}



/** 1.5.22: elegir a qué servicio (en ruta o programado) se le hace el reporte; con buscador. */
@Composable
internal fun DialogoElegirReporte(e: Estado, cerrar: () -> Unit, elegir: (String) -> Unit) {
    var q by remember { mutableStateOf("") }
    val todos = remember(e.docs) { serviciosSala(e.docs, "ruta") + com.custodiapp.campo.data.itinerario(e.docs) }
    val L = todos.filter { s -> q.isBlank() || (listOf(s.numero, s.placa, s.cliente, s.origen, s.destino, s.persona("escolta"), s.persona("conductor"), s.d.optString("tokenPublico")) + s.precintos).any { it.lowercase().contains(q.trim().lowercase()) } }
    com.custodiapp.campo.ui.DialogoAncho(onDismissRequest = cerrar, icon = { Icon(Icons.Rounded.Campaign, null) }, title = { Text(stringResource(R.string.reporte_elegir)) },
        dismissButton = { androidx.compose.material3.TextButton(cerrar) { Text(stringResource(R.string.cancelar)) } },
        text = { Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            com.custodiapp.campo.ui.CampoBusqueda(q, { q = it }, stringResource(R.string.buscar), Modifier.fillMaxWidth(), escanear = true)
            if (L.isEmpty()) Text(stringResource(R.string.sin_resultados), Modifier.padding(12.dp))
            androidx.compose.foundation.lazy.LazyColumn(Modifier.heightIn(max = 460.dp), verticalArrangement = Arrangement.spacedBy(3.dp)) {
                itemsIndexed(L, key = { _, s -> s.id }) { i, s -> FilaServicioCompacta(s, e.docs, i, L.size) { elegir(s.id) } }
            }
        } })
}

/** 1.5.22: tarjeta de entregado del visitante (guía, estado, ruta, cliente, placa, fecha y botón de cumplido), como «Entregados y cumplidos» de la web. */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
private fun TarjetaCumplido(s: Servicio, docs: JSONObject, abrir: () -> Unit) {
    val ctx = LocalContext.current; val (cf, ct) = com.custodiapp.campo.ui.colorFuerte("entrega")
    Card(onClick = abrir, shape = MaterialTheme.shapes.extraLarge, colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceContainerLow), modifier = Modifier.fillMaxWidth()) {
        Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(s.numero, style = MaterialTheme.typography.titleMediumEmphasized, modifier = Modifier.weight(1f), maxLines = 1)
                androidx.compose.material3.Surface(shape = androidx.compose.foundation.shape.CircleShape, color = Tono.verde.copy(alpha = .18f)) {
                    Text(stringResource(R.string.estado_entregado), Modifier.padding(horizontal = 10.dp, vertical = 3.dp), style = MaterialTheme.typography.labelMedium, color = Tono.verde) }
            }
            Text(s.origen.substringBefore(" (") + " → " + s.destino.substringBefore(" ("), style = MaterialTheme.typography.bodyLarge, maxLines = 2)
            Text(listOfNotNull(s.cliente.ifBlank { null }, s.placa.ifBlank { null }, s.d.optString("entregadoEn").ifBlank { s.actualizado }.takeIf { it.isNotBlank() }?.let { stringResource(R.string.entregado_el, fechaHora(it, ctx)) }).joinToString(" · "),
                style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            val alcT = rememberCoroutineScope()
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                androidx.compose.material3.Button({ com.custodiapp.campo.ui.abrirDocServicio(ctx, alcT, s, "cumplido") }, shapes = ButtonDefaults.shapes(), modifier = Modifier.weight(1f).height(48.dp),
                    colors = ButtonDefaults.buttonColors(containerColor = cf, contentColor = ct)) { Icon(Icons.Rounded.TaskAlt, null); Spacer(Modifier.width(8.dp)); Text(stringResource(R.string.cumplido_corto), maxLines = 1) }
                androidx.compose.material3.OutlinedButton({ com.custodiapp.campo.ui.abrirDocServicio(ctx, alcT, s, "reporte") }, shapes = ButtonDefaults.shapes(), modifier = Modifier.weight(1f).height(48.dp)) {
                    Icon(Icons.Rounded.Download, null); Spacer(Modifier.width(8.dp)); Text(stringResource(R.string.informe_corto), maxLines = 1) }
            }
        }
    }
}


/** 1.5.39 (pedido del dueño): «Rutas y puntos» en un solo menú con sus submenús, como el catálogo de la web. */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
internal fun MenuRutasPuntos(e: Estado, cerrar: () -> Unit, abrir: (String) -> Unit) {
    val cg = e.docs.optJSONObject("catalogo/general")
    fun n(k: String) = cg?.optJSONArray(k)?.length() ?: 0
    val usadas = remember(e.docs) { com.custodiapp.campo.data.rutasUsadas(e.docs).size }
    val op = listOf(Triple("rutas", R.string.rutas_habituales, n("rutas")), Triple("usadas", R.string.rutas_usadas, usadas), Triple("puntos", R.string.puntos_referencias, n("puntos")), Triple("ciudades", R.string.ciudades_puntos, n("ciudades")))
    androidx.compose.ui.window.Dialog(onDismissRequest = cerrar, properties = androidx.compose.ui.window.DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)) {
        Scaffold(topBar = { TopAppBar(title = { Text(stringResource(R.string.rutas_puntos)) }, navigationIcon = { com.custodiapp.campo.ui.BotonAtras(cerrar) }) }) { pad ->
            LazyColumn(Modifier.fillMaxSize().padding(pad), contentPadding = PaddingValues(16.dp, 8.dp, 16.dp, 40.dp), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                items(op.size) { i -> val (k, r, c) = op[i]
                    ListItem(onClick = { abrir(k) }, shapes = androidx.compose.material3.ListItemDefaults.segmentedShapes(i, op.size), colors = com.custodiapp.campo.ui.coloresSegmento(),
                        leadingContent = { Icon(when (k) { "puntos" -> Icons.Rounded.Place; "ciudades" -> Icons.Rounded.Business; else -> Icons.Rounded.Route }, null, tint = MaterialTheme.colorScheme.primary) },
                        trailingContent = { Text(c.toString(), style = MaterialTheme.typography.labelLarge) }) { Text(stringResource(r), style = MaterialTheme.typography.titleMedium) } }
            }
        }
    }
}
