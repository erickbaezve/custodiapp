package com.custodiapp.campo.ui.pantallas

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Add
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ExperimentalMaterial3ExpressiveApi
import androidx.compose.material3.FloatingActionButton
import androidx.compose.material3.Icon
import androidx.compose.material3.ListItem
import androidx.compose.material3.ListItemDefaults
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.SnackbarHost
import androidx.compose.material3.SnackbarHostState
import androidx.compose.material3.Switch
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBar
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateMapOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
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

/** Permisos del operador (los mismos que la web y el servidor: PERMISOS_OP). */
internal val PERMISOS_OP = listOf("crearSrv" to R.string.perm_crear, "eliminar" to R.string.perm_eliminar, "aprobar" to R.string.perm_aprobar, "registros" to R.string.perm_registros, "flota" to R.string.perm_flota)

/** Usuarios de la sala (perfiles con rol coordinador, operador o visitante). */
fun usuariosSala(docs: JSONObject): List<Pair<String, JSONObject>> = docs.keys().asSequence().filter { it.startsWith("perfiles/") }
    .mapNotNull { k -> docs.optJSONObject(k)?.takeIf { it.optString("rol") in listOf("admin", "operador", "visitante") }?.let { k.removePrefix("perfiles/") to it } }
    .sortedWith(compareBy({ it.second.has("desactivado") }, { listOf("admin", "operador", "visitante").indexOf(it.second.optString("rol")) }, { it.second.optString("nombre").lowercase() })).toList()

/** 1.5.39 (pedido del dueño): «Usuarios» en el panel del coordinador: ver, crear, permisos del operador, quitar acceso y restablecer la verificación. */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class, androidx.compose.foundation.layout.ExperimentalLayoutApi::class)
@Composable
fun PantallaUsuarios(e: Estado, cerrar: () -> Unit) {
    val ctx = LocalContext.current; val alc = rememberCoroutineScope(); val aviso = remember { SnackbarHostState() }
    val L = remember(e.docs) { usuariosSala(e.docs) }
    var abierto by remember { mutableStateOf<String?>(null) } // uid o "nuevo"
    var ocupado by remember { mutableStateOf(false) }
    fun llamar(r: String, b: JSONObject, ok: Int, despues: () -> Unit = {}) { ocupado = true; alc.launch {
        try { Campo.api.post(r, b); Campo.pronto(); aviso.showSnackbar(ctx.getString(ok)); despues() }
        catch (x: ErrorApi) { aviso.showSnackbar(if (x.sinRed) ctx.getString(R.string.error_red) else x.message.orEmpty()) } finally { ocupado = false } } }
    fun nombreRol(r: String) = ctx.getString(when (r) { "admin" -> R.string.rol_admin; "operador" -> R.string.rol_operador; else -> R.string.rol_visitante })
    Dialog(onDismissRequest = cerrar, properties = DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)) {
        Scaffold(topBar = { TopAppBar(title = { Text(stringResource(R.string.usuarios) + " · " + L.size) }, navigationIcon = { com.custodiapp.campo.ui.BotonAtras(cerrar) }) },
            snackbarHost = { SnackbarHost(aviso) },
            floatingActionButton = { FloatingActionButton({ abierto = "nuevo" }, containerColor = Tono.morado, contentColor = Color.White) { Icon(Icons.Rounded.Add, stringResource(R.string.nuevo_usuario)) } }) { pad ->
            LazyColumn(Modifier.fillMaxSize().padding(pad), contentPadding = PaddingValues(16.dp, 8.dp, 16.dp, 120.dp), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                itemsIndexed(L, key = { _, it -> it.first }) { i, (uid, p) ->
                    ListItem(onClick = { abierto = uid }, shapes = ListItemDefaults.segmentedShapes(i, L.size), colors = com.custodiapp.campo.ui.coloresSegmento(),
                        leadingContent = { com.custodiapp.campo.ui.Avatar(p.optString("nombre"), 44) },
                        overlineContent = { Text(nombreRol(p.optString("rol")) + (if (p.has("desactivado")) " · " + stringResource(R.string.sin_acceso) else "")) },
                        supportingContent = { Text(listOf(p.optString("usuario"), p.optString("correo"), p.optString("tel")).filter { it.isNotBlank() }.joinToString(" · "), maxLines = 1) }) {
                        Text(p.optString("nombre"), style = MaterialTheme.typography.titleMedium, maxLines = 1) }
                }
            }
        }
    }
    abierto?.let { id ->
        val nuevo = id == "nuevo"; val p = if (nuevo) JSONObject() else (e.docs.optJSONObject("perfiles/$id") ?: JSONObject())
        val v = remember(id) { mutableStateMapOf<String, String>().apply { listOf("nombre", "usuario", "correo", "tel", "cargo").forEach { put(it, p.optString(it)) }; put("rol", p.optString("rol").ifBlank { "operador" }) } }
        val perm = remember(id) { mutableStateMapOf<String, Boolean>().apply { PERMISOS_OP.forEach { (k, _) -> put(k, p.optJSONObject("permisos")?.optBoolean(k, true) != false) } } }
        com.custodiapp.campo.ui.DialogoAncho(onDismissRequest = { abierto = null }, title = { Text(if (nuevo) stringResource(R.string.nuevo_usuario) else p.optString("nombre")) },
            text = { Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                if (nuevo) androidx.compose.foundation.layout.FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    listOf("operador", "admin", "visitante").forEach { r -> androidx.compose.material3.FilterChip(v["rol"] == r, { v["rol"] = r }, label = { Text(nombreRol(r)) }) } }
                OutlinedTextField(v["nombre"].orEmpty(), { v["nombre"] = it }, label = { Text(stringResource(R.string.nombre)) }, singleLine = true, modifier = Modifier.fillMaxWidth(), shape = MaterialTheme.shapes.large)
                if (nuevo) OutlinedTextField(v["usuario"].orEmpty(), { v["usuario"] = it.lowercase().trim() }, label = { Text(stringResource(R.string.usuario_ingreso)) }, singleLine = true, modifier = Modifier.fillMaxWidth(), shape = MaterialTheme.shapes.large)
                OutlinedTextField(v["correo"].orEmpty(), { v["correo"] = it }, label = { Text(stringResource(R.string.correo)) }, singleLine = true, modifier = Modifier.fillMaxWidth(), shape = MaterialTheme.shapes.large)
                OutlinedTextField(v["tel"].orEmpty(), { v["tel"] = it }, label = { Text(stringResource(R.string.telefono)) }, singleLine = true, modifier = Modifier.fillMaxWidth(), shape = MaterialTheme.shapes.large)
                if (v["rol"] == "operador") {
                    // lo que el operador puede hacer (el servidor también lo hace cumplir)
                    Text(stringResource(R.string.permisos_operador), style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.primary)
                    PERMISOS_OP.forEach { (k, r) -> Row(verticalAlignment = Alignment.CenterVertically) { Text(stringResource(r), Modifier.weight(1f), style = MaterialTheme.typography.bodyMedium); Switch(perm[k] == true, { perm[k] = it }) } }
                }
                if (!nuevo && id != Campo.almacen.uid) {
                    TextButton({ llamar("usuario_dos_reset", JSONObject().put("uid", id), R.string.dos_pasos_restablecida) }, enabled = !ocupado) { Text(stringResource(R.string.restablecer_dos_pasos)) }
                    if (!p.has("desactivado")) TextButton({ llamar("usuario_desactivar", JSONObject().put("uid", id), R.string.acceso_quitado) { abierto = null } }, enabled = !ocupado) { Text(stringResource(R.string.quitar_acceso), color = MaterialTheme.colorScheme.error) }
                }
            } },
            confirmButton = { TextButton({
                val b = JSONObject(); listOf("nombre", "correo", "tel").forEach { b.put(it, v[it].orEmpty().trim()) }
                if (nuevo) { b.put("usuario", v["usuario"].orEmpty()).put("rol", v["rol"]); llamar("usuario_crear", b, R.string.guardado_ok) { abierto = null } }
                else { b.put("uid", id); listOf("documento", "docTipo", "telegram", "cargo", "empresa").forEach { k -> if (p.has(k)) b.put(k, p.optString(k)) } // no borrar lo que no se edita aquí
                    p.optJSONArray("empresas")?.let { b.put("empresas", it) }; p.optJSONObject("horario")?.let { b.put("horario", it) }; if (p.optString("rol") == "operador") b.put("permisos", JSONObject().apply { perm.forEach { (k, x) -> put(k, x) } }); llamar("usuario_editar", b, R.string.guardado_ok) { abierto = null } }
            }, enabled = !ocupado && v["nombre"].orEmpty().isNotBlank()) { Text(stringResource(R.string.guardar)) } },
            dismissButton = { TextButton({ abierto = null }) { Text(stringResource(R.string.cancelar)) } })
    }
}
