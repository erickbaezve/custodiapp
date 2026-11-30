package com.custodiapp.campo.ui.pantallas

import androidx.compose.material.icons.rounded.Check
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import android.content.Intent
import android.net.Uri
import android.provider.Settings
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.Help
import androidx.compose.material.icons.automirrored.rounded.Logout
import androidx.compose.material.icons.rounded.BatteryChargingFull
import androidx.compose.material.icons.rounded.Badge
import androidx.compose.material.icons.rounded.Chat
import androidx.compose.material.icons.rounded.Info
import androidx.compose.material.icons.rounded.MyLocation
import androidx.compose.material.icons.rounded.Lock
import androidx.compose.material.icons.rounded.Person
import androidx.compose.material.icons.rounded.Sync
import androidx.compose.material.icons.rounded.Tune
import androidx.compose.material.icons.rounded.ExpandLess
import androidx.compose.material.icons.rounded.ExpandMore
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Badge as Insignia
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ExperimentalMaterial3ExpressiveApi
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialShapes
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.ModalBottomSheet
import androidx.compose.material3.ModalDrawerSheet
import androidx.compose.material3.NavigationDrawerItem
import androidx.compose.material3.NavigationDrawerItemDefaults
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.toShape
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.custodiapp.campo.BuildConfig
import com.custodiapp.campo.R
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.Estado
import com.custodiapp.campo.data.Pref
import com.custodiapp.campo.data.chatId
import com.custodiapp.campo.data.noLeidos
import com.custodiapp.campo.gps.GpsServicio
import com.custodiapp.campo.ui.BotonesConectados
import com.custodiapp.campo.ui.ChipConexion
import kotlinx.coroutines.delay

/**
 * Menú lateral (el «menú hamburguesa» del panel web): quién es, Mis datos, chat con la sala, preferencias (hora, apariencia,
 * idioma), ayuda, acerca de, sincronizar y cerrar sesión.
 */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun MenuLateral(e: Estado, cerrar: () -> Unit, misDatos: () -> Unit, chat: () -> Unit, sincronizar: () -> Unit, salir: () -> Unit, cambiarIdioma: (String) -> Unit, sala: Boolean = false, extras: (@Composable () -> Unit)? = null) {
    val perfil = e.docs.optJSONObject("perfiles/" + Campo.almacen.uid) ?: org.json.JSONObject()
    val nombre = perfil.optString("nombre").ifEmpty { Campo.almacen.nombre }; val chofer = perfil.optBoolean("chofer")
    val nl = noLeidos(e.docs, chatId(perfil, Campo.almacen.uid)); var ayuda by remember { mutableStateOf(false) }; var acerca by remember { mutableStateOf(false) }
    val solicitud = e.docs.optJSONObject("fichacambios/" + Campo.almacen.uid)
    ModalDrawerSheet(drawerShape = MaterialTheme.shapes.extraLarge, drawerContainerColor = MaterialTheme.colorScheme.surfaceContainerLow) {
        Column(Modifier.verticalScroll(rememberScrollState()).padding(horizontal = 12.dp, vertical = 16.dp)) {
            Row(Modifier.padding(horizontal = 8.dp), verticalAlignment = Alignment.CenterVertically) {
                Box(Modifier.size(56.dp).background(MaterialTheme.colorScheme.primaryContainer, MaterialShapes.Cookie9Sided.toShape()), contentAlignment = Alignment.Center) {
                    Text(nombre.split(' ').filter { it.isNotBlank() }.take(2).joinToString("") { it.take(1).uppercase() }, style = MaterialTheme.typography.titleLargeEmphasized, color = MaterialTheme.colorScheme.onPrimaryContainer)
                }
                Spacer(Modifier.width(12.dp))
                Column(Modifier.weight(1f)) {
                    Text(nombre, style = MaterialTheme.typography.titleMediumEmphasized, maxLines = 2, overflow = TextOverflow.Ellipsis)
                    Text(stringResource(if (sala) (when (Campo.almacen.rol) { "admin" -> R.string.rol_admin; "operador" -> R.string.rol_operador; else -> R.string.rol_visitante }) else if (chofer) R.string.chofer else R.string.custodio), style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
            }
            Spacer(Modifier.height(12.dp))
            if (!sala) {
            Item(Icons.Rounded.Badge, stringResource(R.string.mis_datos), insignia = if (solicitud?.optString("estado") == "pendiente") "…" else null) { cerrar(); misDatos() }
            Item(Icons.Rounded.Chat, stringResource(R.string.chat_sala), insignia = if (nl > 0) "$nl" else null) { cerrar(); chat() }
            } else extras?.invoke()
            Item(Icons.Rounded.Sync, stringResource(R.string.sincronizar), detalle = { ChipConexion(e) }) { sincronizar() }
            HorizontalDivider(Modifier.padding(vertical = 10.dp))
            // 1.5.40: en la sala, las preferencias van plegadas (el menú queda corto y lo de trabajo se ve primero)
            var prefAbiertas by remember { mutableStateOf(!sala) }
            if (sala) Item(Icons.Rounded.Tune, stringResource(R.string.preferencias), detalle = null, final = { Icon(if (prefAbiertas) Icons.Rounded.ExpandLess else Icons.Rounded.ExpandMore, null) }) { prefAbiertas = !prefAbiertas }
            else Text(stringResource(R.string.preferencias), style = MaterialTheme.typography.titleSmallEmphasized, color = MaterialTheme.colorScheme.primary, modifier = Modifier.padding(start = 12.dp, bottom = 8.dp))
            androidx.compose.animation.AnimatedVisibility(prefAbiertas) { Column {
            Preferencia(stringResource(R.string.formato_hora)) { BotonesConectados(listOf("auto" to stringResource(R.string.automatico), "12" to stringResource(R.string.hora_12), "24" to stringResource(R.string.hora_24)), Pref.hora) { Pref.ponerHora(it) } }
            Preferencia(stringResource(R.string.apariencia)) { BotonesConectados(listOf("auto" to stringResource(R.string.automatico), "claro" to stringResource(R.string.tema_claro), "oscuro" to stringResource(R.string.tema_oscuro)), Pref.tema) { Pref.ponerTema(it) } }
            // 1.4.3: colores de la app (círculos para elegir)
            Preferencia(stringResource(R.string.colores)) {
                androidx.compose.foundation.layout.FlowRow(horizontalArrangement = androidx.compose.foundation.layout.Arrangement.spacedBy(10.dp), verticalArrangement = androidx.compose.foundation.layout.Arrangement.spacedBy(8.dp)) {
                    listOf("telefono" to R.string.colores_telefono, "empresa" to R.string.colores_empresa, "azul" to R.string.color_azul, "verde" to R.string.color_verde, "morado" to R.string.color_morado, "naranja" to R.string.color_naranja).forEach { (k, r) ->
                        val c = com.custodiapp.campo.ui.theme.colorSemilla(k); val sel = com.custodiapp.campo.data.Pref.colores == k
                        androidx.compose.foundation.layout.Column(horizontalAlignment = Alignment.CenterHorizontally, modifier = Modifier.clickable { com.custodiapp.campo.data.Pref.ponerColores(k) }.padding(2.dp)) {
                            androidx.compose.foundation.layout.Box(Modifier.size(40.dp).background(if (c != null) androidx.compose.ui.graphics.Brush.linearGradient(listOf(c, c)) else androidx.compose.ui.graphics.Brush.sweepGradient(listOf(androidx.compose.ui.graphics.Color(0xFF1565C0), androidx.compose.ui.graphics.Color(0xFF2E7D32), androidx.compose.ui.graphics.Color(0xFFE65100), androidx.compose.ui.graphics.Color(0xFF7B1FA2), androidx.compose.ui.graphics.Color(0xFF1565C0))), androidx.compose.foundation.shape.CircleShape)
                                .then(if (sel) Modifier.border(3.dp, MaterialTheme.colorScheme.onSurface, androidx.compose.foundation.shape.CircleShape) else Modifier), contentAlignment = Alignment.Center) {
                                if (sel) Icon(Icons.Rounded.Check, null, tint = androidx.compose.ui.graphics.Color.White)
                            }
                            Text(stringResource(r), style = MaterialTheme.typography.labelSmall)
                        }
                    }
                }
            }
            Preferencia(stringResource(R.string.idioma)) { BotonesConectados(listOf("es" to "Español", "en" to "English", "pt" to "Português"), Pref.idioma.ifEmpty { com.custodiapp.campo.ui.idioma() }) { cambiarIdioma(it) } }
            InterruptorHuella()
            } }
            HorizontalDivider(Modifier.padding(vertical = 10.dp))
            Item(Icons.AutoMirrored.Rounded.Help, stringResource(R.string.ayuda)) { ayuda = true }
            Item(Icons.Rounded.Info, stringResource(R.string.acerca)) { acerca = true }
            Item(Icons.AutoMirrored.Rounded.Logout, stringResource(R.string.salir), peligro = true) { cerrar(); salir() }
            // 1.3.2: el logo de Custodiapp al pie del menú, con la versión
            Row(Modifier.fillMaxWidth().padding(top = 20.dp, bottom = 8.dp), horizontalArrangement = Arrangement.Center, verticalAlignment = Alignment.CenterVertically) {
                Box(Modifier.size(40.dp).background(MaterialTheme.colorScheme.primary, MaterialShapes.Cookie9Sided.toShape()), contentAlignment = Alignment.Center) {
                    Icon(androidx.compose.ui.res.painterResource(R.drawable.ic_frente), null, Modifier.size(40.dp), tint = MaterialTheme.colorScheme.onPrimary)
                }
                Spacer(Modifier.width(10.dp))
                Column { Text(stringResource(R.string.app_nombre), style = MaterialTheme.typography.titleSmallEmphasized); Text("v" + BuildConfig.VERSION_NAME, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant) }
            }
        }
    }
    if (ayuda) com.custodiapp.campo.ui.DialogoAncho(onDismissRequest = { ayuda = false }, title = { Text(stringResource(R.string.ayuda)) }, text = { Text(stringResource(R.string.ayuda_texto)) }, confirmButton = { TextButton({ ayuda = false }, shapes = androidx.compose.material3.ButtonDefaults.shapes()) { Text(stringResource(R.string.aceptar)) } })
    if (acerca) com.custodiapp.campo.ui.DialogoAncho(onDismissRequest = { acerca = false }, title = { Text(stringResource(R.string.acerca)) }, text = { Text(stringResource(R.string.acerca_texto, BuildConfig.VERSION_NAME) + "\n" + Campo.almacen.servidor) }, confirmButton = { TextButton({ acerca = false }, shapes = androidx.compose.material3.ButtonDefaults.shapes()) { Text(stringResource(R.string.aceptar)) } },
        // 1.5.29: si la app se cerró por un error, se puede mandar el detalle a soporte
        dismissButton = { val c = androidx.compose.ui.platform.LocalContext.current; if (com.custodiapp.campo.data.Fallos.pendientes().isNotEmpty() || (java.io.File(c.filesDir, "fallos").listFiles()?.isNotEmpty() == true)) TextButton({
            try { c.startActivity(android.content.Intent.createChooser(android.content.Intent(android.content.Intent.ACTION_SEND).setType("text/plain").putExtra(android.content.Intent.EXTRA_SUBJECT, "Custodiapp Ruta " + BuildConfig.VERSION_NAME)
                .putExtra(android.content.Intent.EXTRA_TEXT, com.custodiapp.campo.data.Fallos.informe()), null)) } catch (x: Exception) {} }) { Text(stringResource(R.string.enviar_fallo)) } })
}

@Composable
internal fun Item(ic: ImageVector, txt: String, insignia: String? = null, peligro: Boolean = false, detalle: (@Composable () -> Unit)? = null, final: (@Composable () -> Unit)? = null, alTocar: () -> Unit) {
    val c = if (peligro) MaterialTheme.colorScheme.error else MaterialTheme.colorScheme.onSurface
    NavigationDrawerItem(label = { Column { Text(txt, color = c); detalle?.invoke() } }, selected = false, onClick = alTocar, icon = { Icon(ic, null, tint = if (peligro) c else MaterialTheme.colorScheme.primary) },
        badge = insignia?.let { { Insignia { Text(it) } } } ?: final, modifier = Modifier.padding(NavigationDrawerItemDefaults.ItemPadding))
}

/** 1.5.40: título de un grupo del menú de la sala (Operación, Registros, Administración). */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
internal fun TituloMenu(t: String) {
    Text(t, style = MaterialTheme.typography.labelLargeEmphasized, color = MaterialTheme.colorScheme.primary, modifier = Modifier.padding(start = 28.dp, top = 12.dp, bottom = 4.dp))
}

@Composable
private fun Preferencia(t: String, c: @Composable () -> Unit) {
    Column(Modifier.padding(horizontal = 12.dp, vertical = 4.dp)) { Text(t, style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.padding(bottom = 4.dp)); c() }
}

/**
 * Indicador discreto de la ubicación (no un aviso grande): un punto verde «Ubicación activa · hace 2 min».
 * Al tocarlo, consejos para que la sala no pierda la señal y un atajo para quitar el ahorro de batería.
 */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun IndicadorUbicacion(enServicio: Boolean, compacto: Boolean = false) {
    if (!enServicio) return
    val ctx = LocalContext.current; var hoja by remember { mutableStateOf(false) }; var reloj by remember { mutableStateOf(0) }
    LaunchedEffect(Unit) { while (com.custodiapp.campo.ui.Movimiento.continuo) { delay(30_000); reloj++ } } // las capturas apagan el reloj (si no, la prueba no termina)
    val (activo, ultimo, sms) = remember(reloj) { GpsServicio.estado(ctx) }
    val min = if (ultimo > 0) ((System.currentTimeMillis() - ultimo) / 60000).toInt() else -1
    val bien = activo && min in 0..15
    val color = if (bien) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.tertiary
    Surface(onClick = { hoja = true }, shape = MaterialTheme.shapes.extraLarge, color = if (compacto) androidx.compose.ui.graphics.Color.Transparent else MaterialTheme.colorScheme.surfaceContainerHigh) {
        Row(Modifier.padding(horizontal = if (compacto) 0.dp else 10.dp, vertical = if (compacto) 0.dp else 6.dp), verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.size(8.dp).background(color, androidx.compose.foundation.shape.CircleShape)); Spacer(Modifier.width(6.dp))
            Text(stringResource(if (activo) R.string.ubicacion_activa else R.string.ubicacion_inactiva) + (if (min >= 0) " · " + (if (min == 0) stringResource(R.string.ahora_mismo) else stringResource(R.string.hace_min, min)) else "") + (if (sms) " · SMS" else ""),
                style = if (compacto) MaterialTheme.typography.labelSmall else MaterialTheme.typography.labelMedium, color = if (compacto) MaterialTheme.colorScheme.onSurfaceVariant else androidx.compose.ui.graphics.Color.Unspecified)
        }
    }
    if (hoja) ModalBottomSheet(onDismissRequest = { hoja = false }) {
        Column(Modifier.padding(horizontal = 20.dp).padding(bottom = 28.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Box(Modifier.size(44.dp).background(MaterialTheme.colorScheme.primaryContainer, MaterialShapes.Sunny.toShape()), contentAlignment = Alignment.Center) { Icon(Icons.Rounded.MyLocation, null, tint = MaterialTheme.colorScheme.onPrimaryContainer) }
                Spacer(Modifier.width(12.dp)); Text(stringResource(R.string.ubicacion_consejos_t), style = MaterialTheme.typography.titleLargeEmphasized)
            }
            Text(stringResource(R.string.ubicacion_consejos), style = MaterialTheme.typography.bodyLarge)
            OutlinedButton({ try { ctx.startActivity(Intent(Settings.ACTION_IGNORE_BATTERY_OPTIMIZATION_SETTINGS)) } catch (x: Exception) { ctx.startActivity(Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.parse("package:" + ctx.packageName))) } }, modifier = Modifier.fillMaxWidth(), shapes = androidx.compose.material3.ButtonDefaults.shapes()) {
                Icon(Icons.Rounded.BatteryChargingFull, null); Spacer(Modifier.width(8.dp)); Text(stringResource(R.string.bateria_ajustes))
            }
        }
    }
}

/** 1.3.1: bloqueo con huella, rostro o PIN (la sesión queda abierta). 1.5.10: también en la sala; cada usuario activa la suya. */
@Composable
internal fun InterruptorHuella() {
    val act = LocalContext.current as? androidx.fragment.app.FragmentActivity; val sinMetodo = stringResource(R.string.bloqueo_sin)
    Row(Modifier.fillMaxWidth().padding(horizontal = 12.dp, vertical = 6.dp), verticalAlignment = Alignment.CenterVertically) {
        Column(Modifier.weight(1f)) { Text(stringResource(R.string.bloqueo), style = MaterialTheme.typography.titleSmall); Text(stringResource(R.string.bloqueo_ayuda), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant) }
        Spacer(Modifier.width(10.dp))
        androidx.compose.material3.Switch(Pref.bloqueo, thumbContent = { if (Pref.bloqueo) Icon(androidx.compose.material.icons.Icons.Rounded.Lock, null, Modifier.size(androidx.compose.material3.SwitchDefaults.IconSize)) }, onCheckedChange = { on ->
            if (!on || act == null) Pref.ponerBloqueo(false)
            else if (!com.custodiapp.campo.ui.Bloqueo.disponible(act)) android.widget.Toast.makeText(act, sinMetodo, android.widget.Toast.LENGTH_LONG).show()
            else com.custodiapp.campo.ui.Bloqueo.pedir(act, act.getString(R.string.bloqueo)) { Pref.ponerBloqueo(true) }
        })
    }
}
