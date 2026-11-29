package com.custodiapp.campo.ui.pantallas

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.width
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Add
import androidx.compose.material.icons.rounded.Fingerprint
import androidx.compose.material.icons.rounded.Key
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import com.custodiapp.campo.R
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.ErrorApi
import com.custodiapp.campo.data.Passkey
import com.custodiapp.campo.ui.Tono
import kotlinx.coroutines.launch
import org.json.JSONObject

/** 1.5.23: «Más tarde» vale solo para esta vez que se abre la app (la web también lo vuelve a pedir en cada ingreso). */
private var pedidoDescartado = false

/** Registra una passkey nueva en este teléfono. Devuelve "" si salió bien, o el mensaje de error. */
internal suspend fun registrarPasskey(ctx: android.content.Context): String = try {
    val r = Passkey.crear(ctx, Campo.passkeyOpciones())
    Campo.passkeyRegistrar(r, ctx.getString(R.string.pk_nombre_dispositivo, android.os.Build.MODEL)); ""
} catch (e: Passkey.Cancelada) { ctx.getString(R.string.pk_cancelada) }
  catch (e: ErrorApi) { if (e.sinRed) ctx.getString(R.string.error_red) else e.message ?: "" }
  catch (e: Exception) { ctx.getString(R.string.pk_sin_soporte) }

/** Al entrar a la sala: si el usuario no tiene passkey, se le pide registrarla (como la web). */
@Composable
internal fun PedirPasskey(activo: Boolean = true) {
    val ctx = LocalContext.current; val alc = rememberCoroutineScope()
    var ver by remember { mutableStateOf(false) }; var ocupado by remember { mutableStateOf(false) }; var err by remember { mutableStateOf("") }; var listo by remember { mutableStateOf(false) }
    LaunchedEffect(activo) { if (activo && !pedidoDescartado) try { ver = (Campo.seguridad().optJSONArray("passkeys")?.length() ?: 0) == 0 } catch (e: Exception) {} }
    if (!ver) return
    com.custodiapp.campo.ui.DialogoAncho(onDismissRequest = { pedidoDescartado = true; ver = false },
        icon = { Icon(Icons.Rounded.Fingerprint, null, tint = Tono.morado) },
        title = { Text(stringResource(if (listo) R.string.pk_registrada_titulo else R.string.pk_pedir_titulo)) },
        text = { Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Text(stringResource(if (listo) R.string.pk_registrada else R.string.pk_pedir_texto))
            if (!listo) Text(stringResource(R.string.pk_pedir_nota), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            if (err.isNotEmpty()) Text(err, color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodyMedium)
        } },
        dismissButton = { if (!listo) TextButton({ pedidoDescartado = true; ver = false }) { Text(stringResource(R.string.pk_mas_tarde)) } },
        confirmButton = { if (listo) TextButton({ ver = false }) { Text(stringResource(R.string.aceptar)) }
            else Button({ ocupado = true; err = ""; alc.launch { err = registrarPasskey(ctx); listo = err.isEmpty(); ocupado = false } }, enabled = !ocupado, shapes = ButtonDefaults.shapes(),
                colors = ButtonDefaults.buttonColors(containerColor = Tono.morado, contentColor = androidx.compose.ui.graphics.Color.White)) {
                Icon(Icons.Rounded.Fingerprint, null); Spacer(Modifier.width(8.dp)); Text(stringResource(R.string.pk_registrar_ahora)) } })
}

/** «Mi perfil» → Seguridad de la cuenta: passkeys registradas y agregar una en este teléfono. */
@Composable
internal fun SeccionSeguridad() {
    val ctx = LocalContext.current; val alc = rememberCoroutineScope()
    var info by remember { mutableStateOf<JSONObject?>(null) }; var err by remember { mutableStateOf("") }; var ocupado by remember { mutableStateOf(false) }; var vez by remember { mutableStateOf(0) }
    LaunchedEffect(vez) { try { info = Campo.seguridad(); err = "" } catch (e: ErrorApi) { err = if (e.sinRed) ctx.getString(R.string.error_red) else e.message ?: "" } }
    BloqueForm(Icons.Rounded.Key, stringResource(R.string.seguridad_cuenta), Tono.verde) {
        val L = info?.optJSONArray("passkeys")
        if (info != null && (L == null || L.length() == 0)) Text(stringResource(R.string.pk_ninguna), color = Tono.naranja, style = MaterialTheme.typography.bodyMedium)
        if (L != null) for (i in 0 until L.length()) { val c = L.getJSONObject(i)
            Row(verticalAlignment = Alignment.CenterVertically) { Icon(Icons.Rounded.Fingerprint, null, tint = Tono.verde); Spacer(Modifier.width(10.dp))
                Column { Text(c.optString("nombre"), style = MaterialTheme.typography.titleSmall)
                    c.optLong("uso").takeIf { it > 0 }?.let { Text(stringResource(R.string.pk_ultimo_uso, com.custodiapp.campo.data.fechaHora(java.time.Instant.ofEpochSecond(it).toString(), ctx)), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant) } } } }
        Text(stringResource(R.string.pk_ayuda), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        if (err.isNotEmpty()) Text(err, color = MaterialTheme.colorScheme.error)
        Button({ ocupado = true; err = ""; alc.launch { err = registrarPasskey(ctx); ocupado = false; vez++ } }, enabled = !ocupado, shapes = ButtonDefaults.shapes(), modifier = Modifier.fillMaxWidth(),
            colors = ButtonDefaults.buttonColors(containerColor = Tono.verde, contentColor = androidx.compose.ui.graphics.Color.White)) { Icon(Icons.Rounded.Add, null); Spacer(Modifier.width(8.dp)); Text(stringResource(R.string.pk_agregar)) }
    }
}
