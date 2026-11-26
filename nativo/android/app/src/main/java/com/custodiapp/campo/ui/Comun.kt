package com.custodiapp.campo.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.CheckCircle
import androidx.compose.material.icons.rounded.CloudOff
import androidx.compose.material.icons.rounded.CloudUpload
import androidx.compose.material.icons.rounded.Inventory2
import androidx.compose.material.icons.rounded.LocalShipping
import androidx.compose.material.icons.rounded.Pause
import androidx.compose.material.icons.rounded.Schedule
import androidx.compose.material.icons.rounded.Warning
import androidx.compose.material3.AssistChip
import androidx.compose.material3.AssistChipDefaults
import androidx.compose.material3.ExperimentalMaterial3ExpressiveApi
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialShapes
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.toShape
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import com.custodiapp.campo.R
import com.custodiapp.campo.data.Estado
import com.custodiapp.campo.data.NOVEDADES
import java.util.Locale

fun idioma(): String = Locale.getDefault().language.let { if (it in listOf("en", "pt")) it else "es" }

/** Nombre de la novedad en el idioma del teléfono (al servidor siempre viaja en español). */
fun nombreNovedad(es: String): String {
    val n = NOVEDADES.flatMap { it.items }.firstOrNull { it.es == es } ?: return es
    return when (idioma()) { "en" -> n.en; "pt" -> n.pt; else -> n.es }
}

@Composable
fun nombreEstado(e: String): String = stringResource(
    when (e) { "cargue" -> R.string.estado_cargue; "ruta" -> R.string.estado_ruta; "detenido" -> R.string.estado_detenido; "novedad" -> R.string.estado_novedad; "entregado" -> R.string.estado_entregado; else -> R.string.estado_programado }
)

fun iconoEstado(e: String): ImageVector = when (e) {
    "ruta" -> Icons.Rounded.LocalShipping; "detenido" -> Icons.Rounded.Pause; "novedad" -> Icons.Rounded.Warning
    "entregado" -> Icons.Rounded.CheckCircle; "cargue" -> Icons.Rounded.Inventory2; else -> Icons.Rounded.Schedule
}

@Composable
fun colorEstado(e: String): Pair<Color, Color> = MaterialTheme.colorScheme.let { c ->
    when (e) {
        "ruta" -> c.primaryContainer to c.onPrimaryContainer
        "novedad" -> c.errorContainer to c.onErrorContainer
        "detenido", "cargue" -> c.tertiaryContainer to c.onTertiaryContainer
        "entregado" -> c.secondaryContainer to c.onSecondaryContainer
        else -> c.surfaceContainerHighest to c.onSurfaceVariant
    }
}

/** Ícono del estado dentro de una forma expresiva (galleta de 9 lados), como los avatares de Material 3 Expressive. */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun FormaEstado(e: String, tam: Int = 52) {
    val (fondo, tinta) = colorEstado(e)
    Box(Modifier.size(tam.dp).background(fondo, MaterialShapes.Cookie9Sided.toShape()), contentAlignment = Alignment.Center) {
        Icon(iconoEstado(e), null, tint = tinta, modifier = Modifier.size((tam * 0.5).dp))
    }
}

/** Chip de conexión: «Sin conexión», «3 por enviar» o «Al día». */
@Composable
fun ChipConexion(e: Estado) {
    val (ic, txt) = when {
        !e.enLinea -> Icons.Rounded.CloudOff to stringResource(R.string.sin_conexion)
        e.pendientes > 0 -> Icons.Rounded.CloudUpload to stringResource(R.string.por_enviar, e.pendientes)
        else -> Icons.Rounded.CheckCircle to stringResource(R.string.al_dia)
    }
    Row(Modifier.padding(horizontal = 16.dp)) {
        AssistChip(onClick = {}, label = { Text(txt, maxLines = 2) }, leadingIcon = { Icon(ic, null, Modifier.size(AssistChipDefaults.IconSize)) })
    }
}
