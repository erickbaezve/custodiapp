package com.custodiapp.campo.ui

import android.content.Intent
import android.net.Uri
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.size
import androidx.compose.material3.ExperimentalMaterial3ExpressiveApi
import androidx.compose.material3.FilledIconButton
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButtonDefaults
import androidx.compose.material3.MaterialTheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.graphics.vector.PathParser
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import com.custodiapp.campo.R

/* Íconos de Llamar, WhatsApp y Telegram: los mismos trazos que usa la web (contactBtns). */
private fun icono(nombre: String, d: String) = ImageVector.Builder(nombre, 24.dp, 24.dp, 24f, 24f)
    .addPath(PathParser().parsePathString(d).toNodes(), fill = SolidColor(Color.White)).build()

val IcoLlamar = icono("llamar", "M6.6 10.8a15.1 15.1 0 0 0 6.6 6.6l2.2-2.2a1 1 0 0 1 1-.25 11.4 11.4 0 0 0 3.6.57 1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.25.2 2.45.57 3.57a1 1 0 0 1-.25 1z")
val IcoWhatsApp = icono("whatsapp", "M12.04 2a9.9 9.9 0 0 0-8.5 15l-1.5 5 5.2-1.4A9.9 9.9 0 1 0 12.04 2zm0 18.1a8.2 8.2 0 0 1-4.2-1.15l-.3-.18-3.1.82.83-3-.2-.31a8.2 8.2 0 1 1 6.97 3.82zm4.5-6.14c-.25-.12-1.46-.72-1.69-.8-.23-.08-.39-.12-.55.12-.16.25-.63.8-.78.97-.14.16-.29.18-.53.06a6.7 6.7 0 0 1-3.34-2.92c-.25-.43.25-.4.72-1.34.08-.16.04-.3-.02-.42-.06-.12-.55-1.33-.76-1.82-.2-.48-.4-.41-.55-.42h-.47a.9.9 0 0 0-.65.3 2.740 2.740 0 0 0-.85 2.04 4.76 4.76 0 0 0 1 2.53c.12.16 1.75 2.67 4.24 3.74 1.58.68 2.2.74 2.98.62.48-.07 1.46-.6 1.67-1.18.2-.58.2-1.07.14-1.18-.06-.1-.22-.16-.47-.28z")
val IcoTelegram = icono("telegram", "M21.94 4.3 18.7 19.58c-.24 1.08-.88 1.35-1.79.84l-4.94-3.64-2.38 2.3c-.27.26-.49.48-1 .48l.36-5.04 9.18-8.3c.4-.35-.09-.55-.62-.2L6.16 13.17l-4.88-1.53c-1.06-.33-1.08-1.06.22-1.57L20.6 2.7c.88-.33 1.65.2 1.34 1.6z")

private val VERDE_WA = Color(0xFF25D366); private val AZUL_TG = Color(0xFF229ED9)

/** Botones redondos solo con ícono (Llamar, WhatsApp, Telegram), con el color de cada marca y rebote al tocarlos. */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun BotonesContacto(tel: String, wa: String = tel, telegram: String = "", msg: String = "", tam: Dp = 44.dp) {
    val ctx = LocalContext.current
    val t = tel.filter { it.isDigit() || it == '+' }; val w = wa.ifBlank { tel }.filter { it.isDigit() }
    if (t.isEmpty() && w.isEmpty() && telegram.isBlank()) return
    @Composable fun B(ic: ImageVector, desc: String, fondo: Color, accion: () -> Unit) {
        val (fuente, escala) = rememberRebote()
        FilledIconButton(onClick = accion, modifier = Modifier.size(tam).then(escala), interactionSource = fuente, shapes = IconButtonDefaults.shapes(),
            colors = IconButtonDefaults.filledIconButtonColors(containerColor = fondo, contentColor = Color.White)) { Icon(ic, desc, Modifier.size(tam * 0.5f)) }
    }
    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        if (t.isNotEmpty()) B(IcoLlamar, stringResource(R.string.llamar), MaterialTheme.colorScheme.primary) { ctx.startActivity(Intent(Intent.ACTION_DIAL, Uri.parse("tel:$t"))) }
        if (w.isNotEmpty()) B(IcoWhatsApp, stringResource(R.string.whatsapp), VERDE_WA) { ctx.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse("https://wa.me/$w" + if (msg.isNotEmpty()) "?text=" + Uri.encode(msg) else ""))) }
        // Telegram: el @usuario si lo hay; si no, por número (como la web)
        val tg = telegram.trim().removePrefix("@").takeIf { it.isNotEmpty() && !it.all { c -> c.isDigit() || c == '+' } }
        if (tg != null || w.isNotEmpty()) B(IcoTelegram, stringResource(R.string.canal_telegram), AZUL_TG) { ctx.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(if (tg != null) "https://t.me/$tg" else "https://t.me/+$w"))) }
    }
}
