package com.custodiapp.campo.ui.pantallas

import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import com.custodiapp.campo.R
import com.custodiapp.campo.data.*
import com.custodiapp.campo.ui.Tono
import kotlinx.coroutines.launch
import org.json.JSONObject

/** Campos de la minuta, iguales a los de la web (la clave guardada es el texto en español, como en la web). */
private val CAMPOS_INI = listOf(Triple("¿Cómo recibe el turno?", R.string.mt_recibe, true), Triple("Servicios en curso que recibe", R.string.mt_servicios, false), Triple("Pendientes recibidos", R.string.mt_pend_rec, false))
private val CAMPOS_FIN = listOf(Triple("Resumen de su turno", R.string.mt_resumen, true), Triple("Novedades ocurridas", R.string.mt_novedades, false), Triple("Pendientes que entrega", R.string.mt_pend_ent, false), Triple("Observaciones para el coordinador", R.string.mt_obs, false))

/** 1.5.17: el operador escribe su minuta al entrar o salir del turno; el coordinador la recibe. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun DialogoMinuta(e: Estado, aviso: SnackbarHostState, cerrar: () -> Unit) {
    val ctx = LocalContext.current; val alc = rememberCoroutineScope()
    val entrada = !enTurno(e.docs, Campo.almacen.uid); val C = if (entrada) CAMPOS_INI else CAMPOS_FIN
    val v = remember { mutableStateMapOf<String, String>() }; var err by remember { mutableStateOf("") }
    // 1.5.36: al recibir y al entregar el turno, la minuta ya trae los servicios en ruta, por salir, con novedad y (al salir) los entregados
    LaunchedEffect(Unit) { com.custodiapp.campo.data.textosMinuta(e.docs, entrada, e.docs.optJSONObject("turno/actual")?.optString("desde").orEmpty()).forEach { (k, t) -> if (t.isNotBlank() && v[k].isNullOrBlank()) v[k] = t } }
    val activos = remember(e.docs) { com.custodiapp.campo.data.serviciosSala(e.docs, "ruta").size }
    val color = if (entrada) Tono.verde else Tono.rojo
    Dialog(onDismissRequest = cerrar, properties = DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)) {
        Scaffold(topBar = { TopAppBar(title = { Column { Text(stringResource(R.string.minuta)); Text(stringResource(if (entrada) R.string.min_entrada else R.string.min_salida), style = MaterialTheme.typography.labelMedium, color = color) } },
            navigationIcon = { IconButton(cerrar) { Icon(Icons.Rounded.Close, stringResource(R.string.cancelar)) } }) }) { pad ->
            Column(Modifier.fillMaxSize().padding(pad).imePadding().verticalScroll(rememberScrollState()).padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                e.docs.optJSONObject("turno/actual")?.takeIf { !entrada && it.optString("desde").isNotBlank() }?.let { Text(stringResource(R.string.en_turno_desde, fechaHora(it.optString("desde"), ctx)), style = MaterialTheme.typography.labelLarge) }
                Text(stringResource(R.string.minuta_ayuda, activos), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                C.forEach { (k, r, req) -> OutlinedTextField(v[k].orEmpty(), { v[k] = it }, label = { Text(stringResource(r) + if (req) " *" else "") }, minLines = 3, shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth()) }
                if (err.isNotEmpty()) Text(err, color = MaterialTheme.colorScheme.error)
                Button(onClick = {
                    C.firstOrNull { it.third && v[it.first].isNullOrBlank() }?.let { err = ctx.getString(R.string.complete_campo, ctx.getString(it.second)); return@Button }
                    val campos = JSONObject(); C.forEach { (k, _, _) -> v[k]?.trim()?.takeIf { it.isNotEmpty() }?.let { campos.put(k, it) } }
                    Campo.minuta(entrada, campos); cerrar(); alc.launch { aviso.showSnackbar(ctx.getString(if (entrada) R.string.marcar_entrada else R.string.marcar_salida)) }
                }, modifier = Modifier.fillMaxWidth().height(56.dp), shapes = ButtonDefaults.shapes(), colors = ButtonDefaults.buttonColors(containerColor = color, contentColor = Color.White)) {
                    Text(stringResource(if (entrada) R.string.marcar_entrada else R.string.marcar_salida), style = MaterialTheme.typography.titleMedium) }
            }
        }
    }
}

/** 1.5.17: el coordinador lee las minutas de entrada y salida de los operadores; al abrir, las nuevas quedan leídas. */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun PantallaMinutas(e: Estado, cerrar: () -> Unit) {
    val ctx = LocalContext.current; val L = remember(e.docs) { minutas(e.docs).take(100) }
    LaunchedEffect(Unit) { L.filter { !it.second.optBoolean("leida") }.forEach { (id, _) -> Campo.encolarDoc("update", "minutas/$id", JSONObject().put("leida", true)) } }
    Dialog(onDismissRequest = cerrar, properties = DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)) {
        Scaffold(topBar = { TopAppBar(title = { Text(stringResource(R.string.minutas)) }, navigationIcon = { com.custodiapp.campo.ui.BotonAtras(cerrar) }) }) { pad ->
            LazyColumn(Modifier.fillMaxSize().padding(pad), contentPadding = PaddingValues(16.dp, 8.dp, 16.dp, 40.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                if (L.isEmpty()) item { Text(stringResource(R.string.sin_minutas), Modifier.padding(24.dp)) }
                items(L, key = { it.first }) { (_, m) ->
                    val ini = m.optString("tipo") == "inicio"; val c = if (ini) Tono.verde else Tono.rojo
                    Card(shape = MaterialTheme.shapes.extraLarge, colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceContainerLow)) {
                        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                com.custodiapp.campo.ui.Avatar(m.optString("nombre"), 40); Spacer(Modifier.width(10.dp))
                                Column(Modifier.weight(1f)) { Text(m.optString("nombre"), style = MaterialTheme.typography.titleMedium); Text(fechaHora(m.optString("t"), ctx), style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant) }
                                Surface(shape = MaterialTheme.shapes.small, color = c, contentColor = Color.White) { Text(stringResource(if (ini) R.string.min_entrada else R.string.min_salida), Modifier.padding(horizontal = 10.dp, vertical = 3.dp), style = MaterialTheme.typography.labelLarge) }
                            }
                            val campos = m.optJSONObject("campos") ?: JSONObject()
                            campos.keys().forEach { k -> Text(k, style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.primary); Text(campos.optString(k), style = MaterialTheme.typography.bodyMedium) }
                        }
                    }
                }
            }
        }
    }
}

/** 1.5.19: chat de administración (coordinador ↔ operador), con el mismo diseño del chat de la sala. */
@Composable
fun PantallaChatAdm(e: Estado, clave: String, nombre: String, cerrar: () -> Unit) {
    val coord = Campo.almacen.rol == "admin"
    val M = remember(e.docs) { mensajesAdm(e.docs, clave) }
    LaunchedEffect(M.size) { Campo.chatAdmLeido(clave) }
    val sinLeer = e.docs.optJSONObject("chatsadm/$clave")?.optInt(if (coord) "noLeidoOp" else "noLeidoAdm", 0) ?: 0
    Dialog(onDismissRequest = cerrar, properties = DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)) {
        com.custodiapp.campo.ui.FondoChat {
            Column(Modifier.fillMaxSize()) {
                com.custodiapp.campo.ui.CabeceraChat(nombre, stringResource(if (coord) R.string.rol_operador else R.string.rol_admin), cerrar)
                com.custodiapp.campo.ui.MensajesChat(M, { if (coord) it.deSala else !it.deSala }, sinLeer, { m -> if ((coord && !m.deSala) || (!coord && m.deSala)) m.nombre else "" }, stringResource(R.string.chat_vacio), Modifier.weight(1f))
                com.custodiapp.campo.ui.BarraChat({ Campo.enviarChatAdm(clave, it, nombreOtro = nombre) }) { Campo.enviarNotaAdm(clave, it) }
            }
        }
    }
}
