package com.custodiapp.campo.ui

import androidx.compose.animation.animateColorAsState
import androidx.compose.animation.core.Spring
import androidx.compose.animation.core.animateDpAsState
import androidx.compose.animation.core.animateFloatAsState
import androidx.compose.animation.core.spring
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.interaction.collectIsPressedAsState
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.*
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.hapticfeedback.HapticFeedbackType
import androidx.compose.ui.platform.LocalHapticFeedback
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp

data class ItemBarra(val icono: ImageVector, val texto: String, val insignia: Int = 0)

/**
 * 1.5.14: barra inferior flotante como la de Telegram. 1.5.18: con movimiento: la píldora de la sección elegida se desliza
 * con resorte hasta la nueva, el ícono rebota y crece al elegirlo, se encoge al presionarlo y los colores cambian suave; vibra al tocar.
 */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun BarraTelegram(items: List<ItemBarra>, elegida: Int, elegir: (Int) -> Unit, modifier: Modifier = Modifier) {
    val haptic = LocalHapticFeedback.current
    Surface(modifier.height(56.dp), shape = RoundedCornerShape(28.dp), color = MaterialTheme.colorScheme.surfaceContainerHigh, shadowElevation = 6.dp, tonalElevation = 2.dp) {
        BoxWithConstraints(Modifier.fillMaxSize().padding(4.dp)) {
            val ancho = maxWidth / items.size.coerceAtLeast(1)
            // píldora que se desliza con resorte (rebota un poco al llegar)
            val x by animateDpAsState(ancho * elegida.coerceAtLeast(0), spring(dampingRatio = 0.62f, stiffness = Spring.StiffnessMediumLow), label = "pildora")
            Box(Modifier.offset(x = x).width(ancho).fillMaxHeight().background(MaterialTheme.colorScheme.secondaryContainer, RoundedCornerShape(24.dp)))
            Row(Modifier.fillMaxSize(), verticalAlignment = Alignment.CenterVertically) {
                items.forEachIndexed { i, it ->
                    val sel = i == elegida
                    val fuente = remember { MutableInteractionSource() }; val presionado by fuente.collectIsPressedAsState()
                    val escala by animateFloatAsState(when { presionado -> 0.86f; sel -> 1.12f; else -> 1f }, spring(dampingRatio = 0.45f, stiffness = Spring.StiffnessMedium), label = "icono")
                    val subir by animateDpAsState(if (sel) (-1).dp else 1.dp, spring(dampingRatio = 0.5f), label = "subir")
                    val tinta by animateColorAsState(if (sel) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.onSurfaceVariant, label = "tinta")
                    Column(Modifier.weight(1f).fillMaxHeight().clickable(interactionSource = fuente, indication = null) { if (!sel) haptic.performHapticFeedback(HapticFeedbackType.TextHandleMove); elegir(i) },
                        horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.Center) {
                        BadgedBox(badge = { if (it.insignia > 0) Badge(containerColor = Tono.rojo, contentColor = Color.White) { Text(if (it.insignia > 99) "99+" else it.insignia.toString()) } }) {
                            Icon(it.icono, it.texto, tint = tinta, modifier = Modifier.size(22.dp).offset(y = subir).graphicsLayer { scaleX = escala; scaleY = escala })
                        }
                        Text(it.texto, style = if (sel) MaterialTheme.typography.labelSmallEmphasized else MaterialTheme.typography.labelSmall, color = tinta, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    }
                }
            }
        }
    }
}
