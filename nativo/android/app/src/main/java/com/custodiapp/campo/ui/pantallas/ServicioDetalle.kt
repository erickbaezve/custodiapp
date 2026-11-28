package com.custodiapp.campo.ui.pantallas

import android.content.Intent
import android.net.Uri
import androidx.compose.animation.core.Animatable
import androidx.compose.animation.core.tween
import androidx.compose.foundation.gestures.detectTapGestures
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
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.ArrowBack
import androidx.compose.material.icons.rounded.AddComment
import androidx.compose.material.icons.rounded.Call
import androidx.compose.material.icons.rounded.Draw
import androidx.compose.material.icons.rounded.LocalParking
import androidx.compose.material.icons.rounded.PlayArrow
import androidx.compose.material.icons.rounded.Sos
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularWavyProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ExperimentalMaterial3ExpressiveApi
import androidx.compose.material3.FilledIconButton
import androidx.compose.material3.FloatingToolbarDefaults
import androidx.compose.material3.HorizontalFloatingToolbar
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.MediumFlexibleTopAppBar
import androidx.compose.material3.Scaffold
import androidx.compose.material3.SnackbarHost
import androidx.compose.material3.SnackbarHostState
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TooltipBox
import androidx.compose.runtime.Composable
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalHapticFeedback
import androidx.compose.ui.hapticfeedback.HapticFeedbackType
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import com.custodiapp.campo.R
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.ErrorApi
import com.custodiapp.campo.data.Estado
import com.custodiapp.campo.data.Servicio
import com.custodiapp.campo.data.paradaProx
import com.custodiapp.campo.data.reportesDe
import com.custodiapp.campo.ui.FormaEstado
import com.custodiapp.campo.ui.nombreEstado
import com.custodiapp.campo.ui.nombreNovedad
import kotlinx.coroutines.launch

/** Modo del formulario de reporte que abre cada botón. */
enum class Modo { REPORTE, PARADA, ENTREGA }

@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun PantallaServicio(e: Estado, sid: String, volver: () -> Unit, reportar: (Modo) -> Unit) {
    val d = e.docs.optJSONObject("servicios/$sid") ?: run { volver(); return }
    val s = Servicio(sid, d); val ctx = LocalContext.current
    val aviso = remember { SnackbarHostState() }; val alc = rememberCoroutineScope()
    val msgOk = stringResource(R.string.panico_enviado); val msgMal = stringResource(R.string.panico_error)
    Scaffold(
        topBar = {
            MediumFlexibleTopAppBar(title = { Text("${s.origen} → ${s.destino}", style = MaterialTheme.typography.headlineSmallEmphasized, maxLines = 2) }, subtitle = { Text(stringResource(R.string.guia) + " " + s.numero + " · " + s.placa) },
                navigationIcon = { IconButton(volver) { Icon(Icons.AutoMirrored.Rounded.ArrowBack, stringResource(R.string.atras)) } })
        },
        snackbarHost = { SnackbarHost(aviso) },
    ) { pad ->
        Box(Modifier.fillMaxSize().padding(top = pad.calculateTopPadding())) {
            LazyColumn(Modifier.fillMaxSize(), contentPadding = PaddingValues(16.dp, 4.dp, 16.dp, 120.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                item {
                    Card(shape = MaterialTheme.shapes.extraLarge, colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.primaryContainer)) {
                        Row(Modifier.padding(horizontal = 16.dp, vertical = 12.dp).fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                            FormaEstado(s.estado, 48); Spacer(Modifier.width(12.dp))
                            Column(Modifier.weight(1f)) {
                                Text(nombreEstado(s.estado), style = MaterialTheme.typography.titleLargeEmphasized)
                                if (s.ubicacion.isNotBlank()) Text(s.ubicacion, style = MaterialTheme.typography.bodyLarge)
                            }
                        }
                    }
                }
                item { BotonPanico { alc.launch { val m = try { Campo.panico(sid); msgOk } catch (x: ErrorApi) { msgMal }; aviso.showSnackbar(m) } } }
                item {
                    Seccion {
                        Dato(stringResource(R.string.cliente), s.cliente)
                        Dato(stringResource(R.string.chofer), s.persona("conductor"))
                        Dato(stringResource(R.string.custodio), listOf(s.persona("escolta"), s.persona("escolta2")).filter { it.isNotBlank() }.joinToString(", "))
                        Dato(stringResource(R.string.precintos), s.precintos.joinToString(", "))
                    }
                }
                if (s.paradas.isNotEmpty()) item {
                    Seccion(stringResource(R.string.paradas)) {
                        s.paradas.forEach { p -> Dato(stringResource(R.string.parada_n, p.i + 1, p.nombre), listOfNotNull(p.llego?.let { "🅿 " + it.drop(11).take(5) }, p.salio?.let { "▶ " + it.drop(11).take(5) }).joinToString("  ")) }
                    }
                }
                val R0 = reportesDe(e.docs, sid).firstOrNull()
                if (R0 != null) item {
                    Seccion(stringResource(R.string.ultimo_reporte)) {
                        Text(nombreNovedad(R0.optString("novedadTipo")), style = MaterialTheme.typography.titleMedium)
                        Text(listOf(R0.optString("ubicacion"), R0.optString("t").take(16).replace('T', ' ')).filter { it.isNotBlank() }.joinToString(" · "), style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    }
                }
                Campo.marca().optString("tel").takeIf { it.isNotBlank() }?.let { tel ->
                    item { androidx.compose.material3.OutlinedButton({ ctx.startActivity(Intent(Intent.ACTION_DIAL, Uri.parse("tel:$tel"))) }, Modifier.fillMaxWidth().height(56.dp)) {
                        Icon(Icons.Rounded.Call, null); Spacer(Modifier.width(8.dp)); Text(stringResource(R.string.llamar_sala)) } }
                }
            }
            // Barra flotante (Material 3 Expressive): las acciones del servicio siempre a mano, sobre el contenido
            if (s.estado != "entregado") HorizontalFloatingToolbar(
                expanded = true, modifier = Modifier.align(Alignment.BottomCenter).padding(bottom = pad.calculateBottomPadding() + 24.dp),
                floatingActionButton = {
                    FloatingToolbarDefaults.VibrantFloatingActionButton(onClick = { reportar(Modo.REPORTE) }) { Icon(Icons.Rounded.AddComment, stringResource(R.string.nuevo_reporte)) }
                },
                colors = FloatingToolbarDefaults.vibrantFloatingToolbarColors(),
            ) {
                if (s.enRuta) {
                    val sale = paradaProx(s)?.second == "salio"
                    AccionBarra(if (sale) Icons.Rounded.PlayArrow else Icons.Rounded.LocalParking, stringResource(if (sale) R.string.accion_reanudar else R.string.accion_parada)) { reportar(Modo.PARADA) }
                }
                AccionBarra(Icons.Rounded.Draw, stringResource(R.string.accion_entrega)) { reportar(Modo.ENTREGA) }
            }
        }
    }
}

@Composable
private fun AccionBarra(ic: androidx.compose.ui.graphics.vector.ImageVector, txt: String, alTocar: () -> Unit) {
    androidx.compose.material3.TextButton(alTocar, colors = androidx.compose.material3.ButtonDefaults.textButtonColors(contentColor = androidx.compose.material3.LocalContentColor.current)) {
        Icon(ic, null, Modifier.size(20.dp)); Spacer(Modifier.width(6.dp)); Text(txt, maxLines = 1)
    }
}

@Composable
private fun Seccion(titulo: String? = null, contenido: @Composable () -> Unit) {
    Card(shape = MaterialTheme.shapes.large, colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceContainerLow)) {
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

/** Pánico: hay que mantenerlo presionado ~1,5 s (el anillo ondulado se llena); así no se envía por un toque sin querer. */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
private fun BotonPanico(enviar: () -> Unit) {
    val prog = remember { Animatable(0f) }; val alc = rememberCoroutineScope(); val vib = LocalHapticFeedback.current
    Surface(color = MaterialTheme.colorScheme.errorContainer, shape = MaterialTheme.shapes.extraLarge, modifier = Modifier.fillMaxWidth().pointerInput(Unit) {
        detectTapGestures(onPress = {
            val j = alc.launch { prog.animateTo(1f, tween(1500)); vib.performHapticFeedback(HapticFeedbackType.LongPress); enviar(); prog.snapTo(0f) }
            tryAwaitRelease(); if (prog.value < 1f) { j.cancel(); alc.launch { prog.animateTo(0f) } }
        })
    }) {
        Row(Modifier.padding(horizontal = 14.dp, vertical = 10.dp), verticalAlignment = Alignment.CenterVertically) {
            Box(contentAlignment = Alignment.Center) {
                CircularWavyProgressIndicator(progress = { prog.value }, modifier = Modifier.size(54.dp), color = MaterialTheme.colorScheme.error)
                FilledIconButton(onClick = {}, modifier = Modifier.size(38.dp), colors = androidx.compose.material3.IconButtonDefaults.filledIconButtonColors(containerColor = MaterialTheme.colorScheme.error)) { Icon(Icons.Rounded.Sos, null) }
            }
            Spacer(Modifier.width(16.dp))
            Column { Text(stringResource(R.string.panico), style = MaterialTheme.typography.titleLargeEmphasized, color = MaterialTheme.colorScheme.onErrorContainer)
                Text(stringResource(R.string.panico_mantener), style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onErrorContainer) }
        }
    }
}
