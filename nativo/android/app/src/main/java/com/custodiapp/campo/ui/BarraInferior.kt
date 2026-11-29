package com.custodiapp.campo.ui

import androidx.compose.animation.animateColorAsState
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.*
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp

data class ItemBarra(val icono: ImageVector, val texto: String, val insignia: Int = 0)

/**
 * 1.5.14: barra inferior flotante como la de Telegram: píldora con sombra; cada sección con su ícono y su nombre debajo,
 * la elegida dentro de una píldora con el color del tema y contadores en rojo. El «+» va aparte, a la derecha.
 */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun BarraTelegram(items: List<ItemBarra>, elegida: Int, elegir: (Int) -> Unit, modifier: Modifier = Modifier) {
    Surface(modifier.height(56.dp), shape = RoundedCornerShape(28.dp), color = MaterialTheme.colorScheme.surfaceContainerHigh, shadowElevation = 6.dp, tonalElevation = 2.dp) {
        Row(Modifier.fillMaxHeight().padding(horizontal = 4.dp, vertical = 4.dp), verticalAlignment = Alignment.CenterVertically) {
            items.forEachIndexed { i, it ->
                val sel = i == elegida
                val fondo by animateColorAsState(if (sel) MaterialTheme.colorScheme.secondaryContainer else Color.Transparent, label = "barra")
                val tinta = if (sel) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.onSurfaceVariant
                Surface(onClick = { elegir(i) }, shape = RoundedCornerShape(24.dp), color = fondo, modifier = Modifier.weight(1f).fillMaxHeight()) {
                    Column(Modifier.padding(horizontal = 2.dp), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.Center) {
                        BadgedBox(badge = { if (it.insignia > 0) Badge(containerColor = Tono.rojo, contentColor = Color.White) { Text(if (it.insignia > 99) "99+" else it.insignia.toString()) } }) {
                            Icon(it.icono, it.texto, tint = tinta, modifier = Modifier.size(22.dp))
                        }
                        Text(it.texto, style = if (sel) MaterialTheme.typography.labelSmallEmphasized else MaterialTheme.typography.labelSmall, color = tinta, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    }
                }
            }
        }
    }
}
