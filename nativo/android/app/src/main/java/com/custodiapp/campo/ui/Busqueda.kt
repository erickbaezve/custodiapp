package com.custodiapp.campo.ui

import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Close
import androidx.compose.material.icons.rounded.Search
import androidx.compose.material.icons.rounded.QrCodeScanner
import androidx.compose.material3.*
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.custodiapp.campo.R

/** 1.5.15: buscador único de la app: compacto, una sola línea, texto normal, lupa y «✕» para limpiar.
 *  1.5.26: en los buscadores de servicios, botón para escanear el código de barras o QR (guía, precinto, placa…) en vez de escribirlo. */
@Composable
fun CampoBusqueda(valor: String, cambiar: (String) -> Unit, pista: String, modifier: Modifier = Modifier.fillMaxWidth(), escanear: Boolean = false) {
    val ctx = androidx.compose.ui.platform.LocalContext.current
    OutlinedTextField(valor, cambiar, modifier = modifier.heightIn(min = 48.dp), singleLine = true, shape = MaterialTheme.shapes.extraLarge,
        textStyle = MaterialTheme.typography.bodyMedium,
        placeholder = { Text(pista, style = MaterialTheme.typography.bodyMedium, maxLines = 1, overflow = TextOverflow.Ellipsis) },
        leadingIcon = { Icon(Icons.Rounded.Search, null) },
        trailingIcon = if (valor.isNotEmpty() || escanear) ({ androidx.compose.foundation.layout.Row {
            if (valor.isNotEmpty()) IconButton({ cambiar("") }) { Icon(Icons.Rounded.Close, stringResource(R.string.quitar)) }
            else if (escanear) IconButton({ escanearCodigo(ctx) { cambiar(it) } }) { Icon(Icons.Rounded.QrCodeScanner, stringResource(R.string.escanear_codigo)) }
        } }) else null)
}

/** Abre el lector de códigos de Google (barras y QR, sin permiso de cámara). Si el QR es el enlace de seguimiento, se busca por la guía o el token. */
fun escanearCodigo(ctx: android.content.Context, listo: (String) -> Unit) {
    try { com.google.mlkit.vision.codescanner.GmsBarcodeScanning.getClient(ctx).startScan()
        .addOnSuccessListener { c -> c.rawValue?.trim()?.takeIf { it.isNotEmpty() }?.let { v -> listo(textoEscaneado(v)) } }
        .addOnFailureListener { android.widget.Toast.makeText(ctx, R.string.escaner_no_abre, android.widget.Toast.LENGTH_LONG).show() }
    } catch (e: Exception) { android.widget.Toast.makeText(ctx, R.string.escaner_no_abre, android.widget.Toast.LENGTH_LONG).show() }
}
/** Un QR con un enlace «…seguimiento.html?t=TOKEN» se convierte en el token; cualquier otro código se busca tal cual. */
fun textoEscaneado(v: String): String = Regex("[?&]t=([A-Za-z0-9]+)").find(v)?.groupValues?.get(1) ?: v
