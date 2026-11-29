package com.custodiapp.campo.ui

import androidx.compose.animation.core.animateFloatAsState
import androidx.compose.animation.core.spring
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.toShape
import androidx.compose.material.icons.rounded.Check
import androidx.compose.material.icons.rounded.CheckCircle
import androidx.compose.material.icons.rounded.Flag
import androidx.compose.material.icons.rounded.LocalShipping
import androidx.compose.material.icons.rounded.TripOrigin
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.ExperimentalMaterial3ExpressiveApi
import androidx.compose.material3.LinearWavyProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp

/** Code 128-B (el mismo de la web y del PDF): patrones de barras/espacios de cada símbolo. */
private val C128 = "212222 222122 222221 121223 121322 131222 122213 122312 132212 221213 221312 231212 112232 122132 122231 113222 123122 123221 223211 221132 221231 213212 223112 312131 311222 321122 321221 312212 322112 322211 212123 212321 232121 111323 131123 131321 112313 132113 132311 211313 231113 231311 112133 112331 132131 113123 113321 133121 313121 211331 231131 213113 213311 213131 311123 311321 331121 312113 312311 332111 314111 221411 431111 111224 111422 121124 121421 141122 141221 112214 112412 122114 122411 142112 142211 241211 221114 413111 241112 134111 111242 121142 121241 114212 124112 124211 411212 421112 421211 212141 214121 412121 111143 111341 131141 114113 114311 411113 411311 113141 114131 311141 411131 211412 211214 211232 2331112".split(" ")

/** Anchos alternados barra/espacio del código. Público para la prueba. */
fun code128(txt: String): List<Int> {
    val t = txt.filter { it.code in 32..126 }; if (t.isEmpty()) return emptyList()
    val cod = mutableListOf(104); var sum = 104
    t.forEachIndexed { i, ch -> val v = ch.code - 32; cod += v; sum += v * (i + 1) }
    cod += sum % 103; cod += 106
    return cod.flatMap { c -> C128[c].map { it.digitToInt() } }
}

/** Guía con su código de barras de borde a borde (escaneable: fondo blanco y barras negras siempre, también en modo oscuro). */
@Composable
fun GuiaBarras(numero: String, modifier: Modifier = Modifier) {
    if (numero.isBlank()) return
    val anchos = code128(numero)
    Column(modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(Color.White).padding(horizontal = 12.dp, vertical = 8.dp)) {
        Canvas(Modifier.fillMaxWidth().height(56.dp)) {
            val total = anchos.sum() + 20f; val m = size.width / total; var x = 10f * m
            anchos.forEachIndexed { i, w -> if (i % 2 == 0) drawRect(Color.Black, Offset(x, 0f), Size(w * m, size.height)); x += w * m }
        }
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
            Text(androidx.compose.ui.res.stringResource(com.custodiapp.campo.R.string.guia).uppercase(), color = Color(0xFF5B6876), fontSize = 11.sp, fontWeight = FontWeight.Bold, letterSpacing = 2.sp)
            Text(numero, color = Color(0xFF16202B), fontFamily = FontFamily.Monospace, fontWeight = FontWeight.Bold, fontSize = 15.sp, letterSpacing = 1.sp)
        }
    }
}

/** Precintos como sellos (igual que la web: «Precinto 1 · 2047489520»). */
@OptIn(ExperimentalLayoutApi::class)
@Composable
fun Sellos(precintos: List<String>, sinTxt: String, etiqueta: String) {
    // 1.3.0: los precintos (máx. 2 por camión) ocupan todo el ancho, repartido entre ellos: sin hueco a la derecha
    FlowRow(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp), maxItemsInEachRow = 2) {
        if (precintos.isEmpty()) Text(sinTxt, Modifier.border(1.dp, MaterialTheme.colorScheme.outline, RoundedCornerShape(10.dp)).padding(horizontal = 10.dp, vertical = 6.dp), style = MaterialTheme.typography.labelLarge)
        precintos.forEachIndexed { i, p ->
            Column(Modifier.weight(1f).clip(RoundedCornerShape(12.dp)).background(Color(0xFFF2C94C)).padding(horizontal = 12.dp, vertical = 6.dp)) {
                Text(if (precintos.size > 1) etiqueta + " " + (i + 1) else etiqueta, color = Color(0xFF5A4300), fontSize = 10.sp, fontWeight = FontWeight.Bold)
                Text(p, color = Color(0xFF1F1700), fontFamily = FontFamily.Monospace, fontWeight = FontWeight.Bold, fontSize = 15.sp)
            }
        }
    }
}

/**
 * Progreso del servicio (como la web): ícono de salida a la izquierda, bandera de entrega a la derecha y, sobre la barra ondulada
 * de Material 3 Expressive, el camión que avanza hacia el destino según el avance (inicio → paradas → entrega).
 */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun ProgresoServicio(fraccion: Float, inicio: String, fin: String, paradas: List<Int> = emptyList()) {
    val p by animateFloatAsState(fraccion.coerceIn(0f, 1f), spring(stiffness = 60f), label = "progreso")
    val c = MaterialTheme.colorScheme
    Column {
        Row(verticalAlignment = androidx.compose.ui.Alignment.CenterVertically) {
            androidx.compose.foundation.layout.Box(Modifier.size(30.dp).background(c.primary.copy(alpha = .16f), androidx.compose.foundation.shape.CircleShape), contentAlignment = androidx.compose.ui.Alignment.Center) {
                androidx.compose.material3.Icon(androidx.compose.material.icons.Icons.Rounded.TripOrigin, null, Modifier.size(18.dp), tint = c.primary)
            }
            androidx.compose.foundation.layout.BoxWithConstraints(Modifier.weight(1f).height(40.dp).padding(horizontal = 6.dp), contentAlignment = androidx.compose.ui.Alignment.CenterStart) {
                LinearWavyProgressIndicator(progress = { p }, modifier = Modifier.fillMaxWidth().height(14.dp))
                // paradas sobre la barra, en el punto del recorrido donde el camión las alcanza (mismo cálculo que avance()):
                // hecha = galleta llena con ✓, en parada = galleta del color terciario con «P», pendiente = galleta con borde
                val n = paradas.size; val marca = 22.dp
                paradas.forEachIndexed { i, e ->
                    val x = (maxWidth - marca) * ((i + 1f) / (n + 1f)) // 1.4.0: mismo reparto que avance()
                    val forma = androidx.compose.material3.MaterialShapes.Cookie4Sided.toShape()
                    val (fondo, tinta) = when (e) { 2 -> c.primary to c.onPrimary; 1 -> c.tertiary to c.onTertiary; 3 -> c.surfaceContainerHigh to c.outline; else -> c.surfaceContainerHighest to c.onSurfaceVariant }
                    androidx.compose.foundation.layout.Box(Modifier.offset(x = x).size(marca).background(fondo, forma).border(if (e == 0) 1.5.dp else 0.dp, if (e == 0) c.outline else Color.Transparent, forma), contentAlignment = androidx.compose.ui.Alignment.Center) {
                        if (e == 2) androidx.compose.material3.Icon(androidx.compose.material.icons.Icons.Rounded.Check, null, Modifier.size(14.dp), tint = tinta)
                        else Text(if (e == 1) "P" else if (e == 3) "–" else "${i + 1}", color = tinta, fontSize = 11.sp, fontWeight = FontWeight.Bold)
                    }
                }
                // el camión va encima de la barra, en el punto del avance
                val camion = 32.dp
                androidx.compose.material3.Surface(shape = androidx.compose.foundation.shape.CircleShape, color = c.primary, contentColor = c.onPrimary, shadowElevation = 3.dp,
                    modifier = Modifier.offset(x = (maxWidth - camion) * p).size(camion)) {
                    androidx.compose.foundation.layout.Box(contentAlignment = androidx.compose.ui.Alignment.Center) { androidx.compose.material3.Icon(androidx.compose.material.icons.Icons.Rounded.LocalShipping, null, Modifier.size(18.dp)) }
                }
            }
            androidx.compose.foundation.layout.Box(Modifier.size(30.dp).background((if (p >= 1f) c.primary else c.error).copy(alpha = .16f), androidx.compose.foundation.shape.CircleShape), contentAlignment = androidx.compose.ui.Alignment.Center) {
                androidx.compose.material3.Icon(if (p >= 1f) androidx.compose.material.icons.Icons.Rounded.CheckCircle else androidx.compose.material.icons.Icons.Rounded.Flag, null, Modifier.size(18.dp), tint = if (p >= 1f) c.primary else c.error)
            }
        }
        Row(Modifier.fillMaxWidth().padding(top = 2.dp), horizontalArrangement = Arrangement.SpaceBetween) {
            Text(inicio, style = MaterialTheme.typography.labelMedium)
            if (paradas.isNotEmpty()) Text("🅿 " + paradas.count { it == 2 } + "/" + paradas.size, style = MaterialTheme.typography.labelMedium, color = c.onSurfaceVariant)
            Text(fin, style = MaterialTheme.typography.labelMedium)
        }
    }
}
