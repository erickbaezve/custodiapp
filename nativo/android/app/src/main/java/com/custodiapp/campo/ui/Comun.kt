package com.custodiapp.campo.ui

import kotlinx.coroutines.launch
import androidx.compose.ui.unit.sp
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.ArrowBack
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
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.PlainTooltip
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialShapes
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.toShape
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.ui.semantics.role
import androidx.compose.ui.semantics.semantics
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
    Row {
        AssistChip(onClick = {}, label = { Text(txt, maxLines = 2) }, leadingIcon = { Icon(ic, null, Modifier.size(AssistChipDefaults.IconSize)) })
    }
}

/** Grupo de botones conectados (Material 3 Expressive): uno elegido a la vez; el elegido se redondea por completo. */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun BotonesConectados(opciones: List<Pair<String, String>>, elegido: String, colores: Boolean = false, alElegir: (String) -> Unit) {
    androidx.compose.foundation.layout.Row(Modifier.fillMaxWidth(), horizontalArrangement = androidx.compose.foundation.layout.Arrangement.spacedBy(androidx.compose.material3.ButtonGroupDefaults.ConnectedSpaceBetween)) {
        opciones.forEachIndexed { i, (k, txt) ->
            androidx.compose.material3.ToggleButton(
                checked = elegido == k, onCheckedChange = { alElegir(k) }, modifier = Modifier.weight(1f).semantics { role = androidx.compose.ui.semantics.Role.RadioButton },
                contentPadding = androidx.compose.foundation.layout.PaddingValues(horizontal = 6.dp), // 1.5.29: «Con novedad» completo
                shapes = when (i) { 0 -> androidx.compose.material3.ButtonGroupDefaults.connectedLeadingButtonShapes(); opciones.lastIndex -> androidx.compose.material3.ButtonGroupDefaults.connectedTrailingButtonShapes(); else -> androidx.compose.material3.ButtonGroupDefaults.connectedMiddleButtonShapes() },
                colors = if (colores) colorFuerte(k).let { (c, t) -> androidx.compose.material3.ToggleButtonDefaults.colors().copy(
                    containerColor = c.copy(alpha = 0.14f), contentColor = MaterialTheme.colorScheme.onSurface, checkedContainerColor = c, checkedContentColor = t) }
                    else androidx.compose.material3.ToggleButtonDefaults.colors(),
            ) { Text(txt, maxLines = 1, softWrap = false, style = MaterialTheme.typography.labelLarge, autoSize = androidx.compose.foundation.text.TextAutoSize.StepBased(minFontSize = 10.sp, maxFontSize = MaterialTheme.typography.labelLarge.fontSize)) }
        }
    }
}

/**
 * 1.3.2 (pedido del dueño): cada botón con un color característico según su importancia y significado.
 * Verde = entregar / completa; naranja = navegar al destino, ya en la salida, detenido; azul = navegar a la salida, en ruta;
 * ámbar = en cargue, parcial; rojo = novedad, con daños, pánico. Devuelve (fondo, texto).
 */
object Tono {
    val verde = Color(0xFF2E7D32); val naranja = Color(0xFFE65100); val azul = Color(0xFF1565C0); val ambar = Color(0xFFF9A825); val rojo = Color(0xFFC62828)
    /** 1.4.3: «Enviar reporte» en morado intenso (pedido del dueño: el azul pasaba desapercibido) */
    val morado = Color(0xFF7B1FA2)
}
fun colorFuerte(k: String): Pair<Color, Color> = when (k) {
    "entregado", "completa", "entrega" -> Tono.verde to Color.White
    "detenido", "destino", "salida_ya" -> Tono.naranja to Color.White
    "ruta", "salida" -> Tono.azul to Color.White
    "cargue", "parcial" -> Tono.ambar to Color(0xFF231A00)
    "novedad", "danos" -> Tono.rojo to Color.White
    else -> Tono.azul to Color.White
}

/** Fondo de las listas segmentadas: un tono de superficie que se distinga del fondo de la pantalla. */
@Composable
fun coloresSegmento() = androidx.compose.material3.ListItemDefaults.segmentedColors(containerColor = MaterialTheme.colorScheme.surfaceContainerHigh)

/** 1.3.2 (pedido del dueño): en la lista, cada servicio con un tinte SUTIL del color de su estado (en ruta azul, en cargue o detenido
 *  del color terciario, con novedad rojizo, entregado secundario; programado queda neutro). Mezcla 40 % del color del estado. */
@Composable
fun coloresSegmentoEstado(e: String) = androidx.compose.material3.ListItemDefaults.segmentedColors(
    containerColor = androidx.compose.ui.graphics.lerp(MaterialTheme.colorScheme.surfaceContainerHigh, colorEstado(e).first, 0.4f))

/** Atrás (Material 3 Expressive): botón tonal redondo que cambia de forma al tocarlo y rebota. */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun BotonAtras(volver: () -> Unit) {
    val (f, e) = rememberRebote()
    androidx.compose.material3.FilledTonalIconButton(volver, modifier = Modifier.padding(start = 4.dp).then(e), shapes = androidx.compose.material3.IconButtonDefaults.shapes(), interactionSource = f) {
        Icon(androidx.compose.material.icons.Icons.AutoMirrored.Rounded.ArrowBack, androidx.compose.ui.res.stringResource(R.string.atras))
    }
}

/** Ayuda flotante (Tooltip de Material 3) al mantener presionado un botón de ícono. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ConAyuda(txt: String, contenido: @Composable () -> Unit) {
    androidx.compose.material3.TooltipBox(positionProvider = androidx.compose.material3.TooltipDefaults.rememberPlainTooltipPositionProvider(),
        tooltip = { PlainTooltip { Text(txt) } }, state = androidx.compose.material3.rememberTooltipState()) { contenido() }
}

/** 1.5.22: ventana emergente a lo ancho con poco margen interno (el AlertDialog estándar deja 24 dp a cada lado). Mismos espacios que AlertDialog. */
@OptIn(androidx.compose.material3.ExperimentalMaterial3Api::class)
@Composable
fun DialogoAncho(
    onDismissRequest: () -> Unit,
    confirmButton: @Composable () -> Unit = {},
    modifier: Modifier = Modifier,
    dismissButton: (@Composable () -> Unit)? = null,
    icon: (@Composable () -> Unit)? = null,
    title: (@Composable () -> Unit)? = null,
    text: (@Composable () -> Unit)? = null,
) {
    androidx.compose.material3.BasicAlertDialog(onDismissRequest, modifier.fillMaxWidth().padding(horizontal = 10.dp),
        properties = androidx.compose.ui.window.DialogProperties(usePlatformDefaultWidth = false)) {
        androidx.compose.material3.Surface(shape = MaterialTheme.shapes.extraLarge, color = MaterialTheme.colorScheme.surfaceContainerHigh) {
            androidx.compose.foundation.layout.Column(Modifier.padding(top = 18.dp, bottom = 10.dp)) {
                if (icon != null) androidx.compose.foundation.layout.Box(Modifier.fillMaxWidth().padding(bottom = 10.dp), contentAlignment = androidx.compose.ui.Alignment.Center) {
                    androidx.compose.runtime.CompositionLocalProvider(androidx.compose.material3.LocalContentColor provides MaterialTheme.colorScheme.secondary) { icon() } }
                if (title != null) androidx.compose.foundation.layout.Box(Modifier.fillMaxWidth().padding(start = 14.dp, end = 14.dp, bottom = 10.dp), contentAlignment = if (icon != null) androidx.compose.ui.Alignment.Center else androidx.compose.ui.Alignment.CenterStart) {
                    androidx.compose.material3.ProvideTextStyle(MaterialTheme.typography.headlineSmall) { title() } }
                if (text != null) androidx.compose.foundation.layout.Box(Modifier.weight(1f, fill = false).padding(horizontal = 10.dp)) {
                    androidx.compose.material3.ProvideTextStyle(MaterialTheme.typography.bodyMedium) { text() } }
                androidx.compose.foundation.layout.Row(Modifier.fillMaxWidth().padding(start = 10.dp, end = 10.dp, top = 8.dp),
                    horizontalArrangement = androidx.compose.foundation.layout.Arrangement.spacedBy(8.dp, androidx.compose.ui.Alignment.End),
                    verticalAlignment = androidx.compose.ui.Alignment.CenterVertically) { dismissButton?.invoke(); confirmButton() }
            }
        }
    }
}

/**
 * 1.5.35: abre el informe («reporte»), el cumplido («cumplido») o el seguimiento («») del servicio. Si el servicio aún no tiene
 * enlace público, lo pide al servidor (antes el botón no aparecía hasta que la sala enviaba el reporte de entrega).
 */
fun abrirDocServicio(ctx: android.content.Context, alc: kotlinx.coroutines.CoroutineScope, s: com.custodiapp.campo.data.Servicio, tipo: String) {
    alc.launch {
        val tk = s.d.optString("tokenPublico").ifEmpty { try { com.custodiapp.campo.data.Campo.enlaceServicio(s.id) } catch (e: com.custodiapp.campo.data.ErrorApi) {
            android.widget.Toast.makeText(ctx, if (e.sinRed) ctx.getString(com.custodiapp.campo.R.string.error_red) else e.message.orEmpty(), android.widget.Toast.LENGTH_LONG).show(); "" } }
        if (tk.isNotEmpty()) abrirUrl(ctx, com.custodiapp.campo.data.Campo.almacen.servidor.trimEnd('/') + "/seguimiento.html?t=" + tk + (if (tipo.isNotEmpty()) "&imprimir=$tipo" else ""))
    }
}
