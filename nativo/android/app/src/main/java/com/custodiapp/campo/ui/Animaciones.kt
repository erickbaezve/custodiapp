package com.custodiapp.campo.ui

import androidx.compose.animation.core.Animatable
import androidx.compose.animation.core.Spring
import androidx.compose.animation.core.animateFloatAsState
import androidx.compose.animation.core.spring
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.interaction.collectIsPressedAsState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.ui.Modifier
import androidx.compose.ui.composed
import androidx.compose.ui.graphics.graphicsLayer

/*
 * Animaciones de la app (Material 3 Expressive usa resortes, no curvas fijas):
 * - rebote(): el botón se encoge un poco al presionarlo y vuelve con un resorte.
 * - aparecer(i): cada tarjeta entra subiendo y apareciendo, una tras otra (escalonado).
 */
/** Las pruebas de capturas las apagan (una animación sin fin no deja «quieta» la pantalla para fotografiarla). */
object Movimiento { @JvmStatic var continuo = true }

@Composable
fun rememberRebote(): Pair<MutableInteractionSource, Modifier> {
    val fuente = remember { MutableInteractionSource() }
    val presionado by fuente.collectIsPressedAsState()
    val escala by animateFloatAsState(if (presionado) 0.94f else 1f, spring(dampingRatio = Spring.DampingRatioMediumBouncy, stiffness = Spring.StiffnessMediumLow), label = "rebote")
    return fuente to Modifier.graphicsLayer { scaleX = escala; scaleY = escala }
}

fun Modifier.aparecer(indice: Int = 0): Modifier = composed {
    val a = remember { Animatable(if (Movimiento.continuo) 0f else 1f) } // en las capturas, quieta y visible
    LaunchedEffect(Unit) { kotlinx.coroutines.delay(40L * indice.coerceAtMost(8)); a.animateTo(1f, spring(dampingRatio = Spring.DampingRatioLowBouncy, stiffness = Spring.StiffnessLow)) }
    graphicsLayer { alpha = a.value.coerceIn(0f, 1f); translationY = (1f - a.value) * 60f; scaleX = 0.96f + 0.04f * a.value; scaleY = 0.96f + 0.04f * a.value }
}
