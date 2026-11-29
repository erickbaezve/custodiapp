package com.custodiapp.campo.ui.pantallas

import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.*
import androidx.compose.material.icons.automirrored.rounded.Send
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import com.custodiapp.campo.R
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.ErrorApi
import com.custodiapp.campo.data.Estado
import com.custodiapp.campo.ui.Tono
import kotlinx.coroutines.launch
import org.json.JSONObject

/** 1.5.18: perfil del coordinador u operador: el nombre se guarda directo; correo, teléfono y Telegram con código (r=contacto_cambiar, como la web). */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun DialogoMiPerfil(e: Estado, aviso: SnackbarHostState, cerrar: () -> Unit) {
    val ctx = LocalContext.current; val alc = rememberCoroutineScope()
    val pf = e.docs.optJSONObject("perfiles/" + Campo.almacen.uid) ?: JSONObject()
    var nombre by remember { mutableStateOf(pf.optString("nombre").ifBlank { Campo.almacen.nombre }) }
    var correo by remember { mutableStateOf(pf.optString("correo")) }; var tel by remember { mutableStateOf(pf.optString("tel")) }; var tg by remember { mutableStateOf(pf.optString("telegram")) }
    var conf by remember { mutableStateOf<String?>(null) }; var msg by remember { mutableStateOf("") }; var err by remember { mutableStateOf("") }; var ocup by remember { mutableStateOf(false) }
    val cambiaContacto = correo.trim() != pf.optString("correo") || tel.trim() != pf.optString("tel") || tg.trim() != pf.optString("telegram")
    fun guardar() { ocup = true; err = ""; alc.launch {
        try {
            if (nombre.isNotBlank() && nombre.trim() != pf.optString("nombre")) Campo.encolarDoc("update", "perfiles/" + Campo.almacen.uid, JSONObject().put("nombre", nombre.trim()))
            if (cambiaContacto) {
                val b = JSONObject().put("correo", correo.trim()).put("tel", tel.trim()).put("telegram", tg.trim()); conf?.let { b.put("conf", it) }
                Campo.api.post("contacto_cambiar", b); Campo.pronto()
            }
            cerrar(); aviso.showSnackbar(ctx.getString(R.string.perfil_guardado))
        } catch (x: ErrorApi) {
            if (x.codigo == "confirmar" || x.status == 403 && conf == null) { conf = ""; msg = x.message.orEmpty() } else err = if (x.sinRed) ctx.getString(R.string.error_red) else x.message.orEmpty()
        }
        ocup = false } }
    Dialog(onDismissRequest = cerrar, properties = DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)) {
        Scaffold(topBar = { TopAppBar(title = { Text(stringResource(R.string.mi_perfil)) }, navigationIcon = { IconButton(cerrar) { Icon(Icons.Rounded.Close, stringResource(R.string.cancelar)) } }) },
            floatingActionButton = { ExtendedFloatingActionButton(text = { Text(stringResource(R.string.guardar)) }, icon = { Icon(Icons.Rounded.Check, null) }, onClick = { if (!ocup) guardar() }, containerColor = Tono.morado, contentColor = Color.White) }) { pad ->
            Column(Modifier.fillMaxSize().padding(pad).imePadding().verticalScroll(rememberScrollState()).padding(16.dp, 8.dp, 16.dp, 120.dp), verticalArrangement = Arrangement.spacedBy(12.dp), horizontalAlignment = Alignment.CenterHorizontally) {
                com.custodiapp.campo.ui.Avatar(nombre, 88)
                Text(stringResource(when (Campo.almacen.rol) { "admin" -> R.string.rol_admin; "operador" -> R.string.rol_operador; else -> R.string.rol_visitante }), style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.primary)
                BloqueForm(Icons.Rounded.Person, stringResource(R.string.nombre), Tono.morado) {
                    OutlinedTextField(nombre, { nombre = it }, label = { Text(stringResource(R.string.nombre)) }, singleLine = true, shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth()) }
                BloqueForm(Icons.Rounded.Lock, stringResource(R.string.contacto), Tono.azul) {
                    Text(stringResource(R.string.perfil_contacto_ayuda), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    OutlinedTextField(correo, { correo = it }, label = { Text(stringResource(R.string.correo)) }, leadingIcon = { Icon(Icons.Rounded.Email, null) }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email), shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth())
                    OutlinedTextField(tel, { tel = it }, label = { Text(stringResource(R.string.telefono)) }, leadingIcon = { Icon(Icons.Rounded.Phone, null) }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone), shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth())
                    OutlinedTextField(tg, { tg = it }, label = { Text(stringResource(R.string.telegram)) }, leadingIcon = { Icon(Icons.AutoMirrored.Rounded.Send, null) }, singleLine = true, shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth())
                    conf?.let { c -> if (msg.isNotBlank()) Text(msg, style = MaterialTheme.typography.bodySmall, color = Tono.naranja)
                        OutlinedTextField(c, { conf = it.filter { ch -> ch.isDigit() }.take(8) }, label = { Text(stringResource(R.string.codigo_conf)) }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.NumberPassword), shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth()) }
                }
                SeccionSeguridad() // 1.5.23: passkeys de la cuenta
                if (err.isNotEmpty()) Text(err, color = MaterialTheme.colorScheme.error)
            }
        }
    }
}
