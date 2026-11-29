package com.custodiapp.campo.ui.pantallas

import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import com.custodiapp.campo.R
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.Estado
import com.custodiapp.campo.data.lista
import com.custodiapp.campo.ui.Tono
import org.json.JSONArray
import org.json.JSONObject

/**
 * 1.5.10: Clientes (catalogo/general.clientes, coordinador y operador) y Destinatarios (config/general.destinatarios, solo el coordinador cambia),
 * con buscador y formulario, como en la web. tipo = "clientes" | "destinatarios".
 */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun PantallaCatalogo(e: Estado, tipo: String, cerrar: () -> Unit) {
    val cli = tipo == "clientes"; val doc = if (cli) "catalogo/general" else "config/general"
    val puede = cli || Campo.almacen.rol == "admin"
    val L = remember(e.docs) { e.docs.optJSONObject(doc)?.optJSONArray(tipo)?.let { a -> (0 until a.length()).mapNotNull { a.optJSONObject(it) } } ?: emptyList() }
    var q by remember { mutableStateOf("") }; var editar by remember { mutableStateOf<Int?>(null) } // -1 nuevo
    fun guardar(N: List<JSONObject>) { Campo.encolarDoc("update", doc, JSONObject().put(tipo, JSONArray(N))); Campo.pronto() }
    Dialog(onDismissRequest = cerrar, properties = DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)) {
        Scaffold(topBar = { TopAppBar(title = { Text(stringResource(if (cli) R.string.reg_clientes else R.string.reg_destinatarios) + " · " + L.size) }, navigationIcon = { com.custodiapp.campo.ui.BotonAtras(cerrar) }) },
            floatingActionButton = { if (puede) FloatingActionButton({ editar = -1 }, containerColor = Tono.morado, contentColor = Color.White) { Icon(Icons.Rounded.Add, stringResource(if (cli) R.string.nuevo_cliente else R.string.nuevo_destinatario)) } }) { pad ->
            LazyColumn(Modifier.fillMaxSize().padding(pad), contentPadding = PaddingValues(16.dp, 8.dp, 16.dp, 120.dp), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                item { com.custodiapp.campo.ui.CampoBusqueda(q, { q = it }, stringResource(R.string.buscar), Modifier.fillMaxWidth().padding(bottom = 8.dp)) }
                if (!puede) item { Text(stringResource(R.string.solo_coordinador), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.padding(bottom = 8.dp)) }
                val t = q.trim().lowercase(); val F = L.withIndex().filter { (_, x) -> t.isEmpty() || x.toString().lowercase().contains(t) }
                itemsIndexed(F, key = { _, it -> it.index }) { i, (idx, x) ->
                    val n = x.optString("nombre").ifBlank { x.optString("correo") }
                    ListItem(onClick = { if (puede) editar = idx }, shapes = ListItemDefaults.segmentedShapes(i, F.size), colors = com.custodiapp.campo.ui.coloresSegmento(),
                        leadingContent = { com.custodiapp.campo.ui.Avatar(n, 40) },
                        supportingContent = { Text(if (cli) listOf(x.optString("abrev"), x.optString("ciudad"), x.optString("tel")).filter { it.isNotBlank() }.joinToString(" · ")
                            else listOf(x.optString("correo"), x.optString("telegram"), x.optString("tel")).filter { it.isNotBlank() }.joinToString(" · "), maxLines = 1) },
                        trailingContent = { if (!cli && x.optBoolean("auto")) Icon(Icons.Rounded.AutoMode, stringResource(R.string.dest_auto), tint = Tono.verde) }) { Text(n, style = MaterialTheme.typography.titleMedium, maxLines = 1) }
                }
            }
        }
    }
    editar?.let { idx ->
        val x0 = L.getOrNull(idx) ?: JSONObject()
        val campos = if (cli) listOf("nombre" to R.string.cliente, "abrev" to R.string.abrev, "rif" to R.string.rif, "contacto" to R.string.contacto, "tel" to R.string.telefono, "correo" to R.string.correo, "ciudad" to R.string.ciudad)
            else listOf("nombre" to R.string.nombre_opcional, "correo" to R.string.correo, "telegram" to R.string.tg_opcional, "tel" to R.string.wa_opcional)
        val v = remember(idx) { mutableStateMapOf<String, String>().apply { campos.forEach { (k, _) -> put(k, x0.optString(k)) }; put("clientes", lista(x0.opt("clientes")).joinToString(", ")) } }
        var auto by remember(idx) { mutableStateOf(x0.optBoolean("auto")) }
        AlertDialog(properties = androidx.compose.ui.window.DialogProperties(usePlatformDefaultWidth = false), modifier = androidx.compose.ui.Modifier.fillMaxWidth().padding(horizontal = 16.dp), onDismissRequest = { editar = null }, title = { Text(stringResource(if (idx < 0) (if (cli) R.string.nuevo_cliente else R.string.nuevo_destinatario) else R.string.guardar_cambios)) },
            text = { Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                campos.forEach { (k, r) -> OutlinedTextField(v[k].orEmpty(), { v[k] = it }, label = { Text(stringResource(r)) }, singleLine = true, shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth()) }
                if (!cli) {
                    OutlinedTextField(v["clientes"].orEmpty(), { v["clientes"] = it }, label = { Text(stringResource(R.string.clientes_coma)) }, shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth())
                    Row(verticalAlignment = Alignment.CenterVertically) { Switch(auto, { auto = it }); Spacer(Modifier.width(10.dp)); Text(stringResource(R.string.dest_auto), style = MaterialTheme.typography.bodyMedium) }
                }
            } },
            confirmButton = { TextButton({
                val ok = if (cli) v["nombre"].orEmpty().isNotBlank() else com.custodiapp.campo.data.correoValido(v["correo"].orEmpty())
                if (ok) { val x = JSONObject(x0.toString()); campos.forEach { (k, _) -> x.put(k, v[k].orEmpty().trim()) }
                    if (cli) x.put("abrev", v["abrev"].orEmpty().uppercase().filter { it.isLetterOrDigit() }.take(4)) else { x.put("correo", v["correo"].orEmpty().trim().lowercase()); x.put("auto", auto); x.put("clientes", JSONArray(lista(v["clientes"]))) }
                    guardar(if (idx < 0) L + x else L.mapIndexed { j, y -> if (j == idx) x else y }); editar = null } }) { Text(stringResource(R.string.guardar)) } },
            dismissButton = { Row {
                if (idx >= 0) TextButton({ guardar(L.filterIndexed { j, _ -> j != idx }); editar = null }) { Text(stringResource(R.string.eliminar), color = MaterialTheme.colorScheme.error) }
                TextButton({ editar = null }) { Text(stringResource(R.string.cancelar)) } } })
    }
}
