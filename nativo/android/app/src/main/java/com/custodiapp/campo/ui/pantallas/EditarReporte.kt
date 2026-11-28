package com.custodiapp.campo.ui.pantallas

import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Check
import androidx.compose.material.icons.rounded.Edit
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import com.custodiapp.campo.R
import com.custodiapp.campo.data.NOVEDADES
import com.custodiapp.campo.data.estadoDe
import com.custodiapp.campo.ui.FormaEstado
import com.custodiapp.campo.ui.Tono
import com.custodiapp.campo.ui.nombreEstado
import com.custodiapp.campo.ui.nombreNovedad
import kotlinx.coroutines.launch
import org.json.JSONObject

/**
 * 1.5.8: corregir un reporte que sigue pendiente. La sala lo revisa y aprueba con los cambios; el custodio o chofer corrige el suyo.
 * guardar(cambios) devuelve null si salió bien o el mensaje de error.
 */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun HojaEditarReporte(p: JSONObject, sala: Boolean, cerrar: () -> Unit, guardar: suspend (JSONObject) -> String?) {
    val alc = rememberCoroutineScope()
    var ubic by remember { mutableStateOf(p.optString("ubicacion")) }; var coords by remember { mutableStateOf(p.optString("coords")) }
    var nov by remember { mutableStateOf(p.optString("novedadTipo")) }; var estado by remember { mutableStateOf(p.optString("estado").ifBlank { "ruta" }) }
    var det by remember { mutableStateOf(p.optString("novedad")) }
    var recibe by remember { mutableStateOf(p.optString("recibeNombre")) }; var recibeDoc by remember { mutableStateOf(p.optString("recibeDoc")) }
    var verNov by remember { mutableStateOf(false) }; var ocupado by remember { mutableStateOf(false) }; var err by remember { mutableStateOf("") }
    ModalBottomSheet(onDismissRequest = cerrar) {
        Column(Modifier.fillMaxWidth().verticalScroll(rememberScrollState()).imePadding().padding(start = 20.dp, end = 20.dp, bottom = 28.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            Text(stringResource(if (sala) R.string.revisar_editar else R.string.editar_reporte), style = MaterialTheme.typography.titleLargeEmphasized)
            Text(stringResource(R.string.enviado_por, p.optString("porNombre").ifBlank { p.optString("nombre") }), style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
            OutlinedTextField(ubic, { ubic = it }, label = { Text(stringResource(R.string.ubicacion)) }, modifier = Modifier.fillMaxWidth(), shape = MaterialTheme.shapes.large)
            OutlinedTextField(coords, { coords = it }, label = { Text(stringResource(R.string.gps_campo)) }, singleLine = true, modifier = Modifier.fillMaxWidth(), shape = MaterialTheme.shapes.large)
            val (cN, tN) = if (nov.isEmpty()) MaterialTheme.colorScheme.surfaceContainerHighest to MaterialTheme.colorScheme.onSurface else com.custodiapp.campo.ui.colorFuerte(estadoDe(nov))
            Card(onClick = { verNov = true }, shape = MaterialTheme.shapes.extraLarge, colors = CardDefaults.cardColors(containerColor = cN, contentColor = tN), modifier = Modifier.fillMaxWidth()) {
                Row(Modifier.padding(16.dp)) { Text(if (nov.isEmpty()) stringResource(R.string.novedad) else nombreNovedad(nov), Modifier.weight(1f), style = MaterialTheme.typography.titleMediumEmphasized); Icon(Icons.Rounded.Edit, null) }
            }
            if (estado == "entregado") {
                OutlinedTextField(recibe, { recibe = it }, label = { Text(stringResource(R.string.recibe_nombre)) }, singleLine = true, modifier = Modifier.fillMaxWidth(), shape = MaterialTheme.shapes.large)
                OutlinedTextField(recibeDoc, { recibeDoc = it }, label = { Text(stringResource(R.string.num_documento)) }, singleLine = true, modifier = Modifier.fillMaxWidth(), shape = MaterialTheme.shapes.large)
            } else com.custodiapp.campo.ui.BotonesConectados(listOf("cargue", "ruta", "detenido", "novedad").map { it to nombreEstado(it) }, estado, colores = true) { estado = it }
            OutlinedTextField(det, { det = it }, label = { Text(stringResource(R.string.detalle)) }, minLines = 2, modifier = Modifier.fillMaxWidth(), shape = MaterialTheme.shapes.large)
            if (err.isNotEmpty()) Text(err, color = MaterialTheme.colorScheme.error)
            Button(onClick = {
                ocupado = true; err = ""
                val c = JSONObject().put("ubicacion", ubic.trim()).put("coords", coords.trim()).put("novedadTipo", nov).put("estado", estado).put("novedad", det.trim())
                if (estado == "entregado") c.put("recibeNombre", recibe.trim()).put("recibeDoc", recibeDoc.trim())
                alc.launch { val m = guardar(c); ocupado = false; if (m == null) cerrar() else err = m }
            }, enabled = !ocupado, modifier = Modifier.fillMaxWidth().height(56.dp), shapes = ButtonDefaults.shapes(),
                colors = ButtonDefaults.buttonColors(containerColor = if (sala) Tono.verde else Tono.morado, contentColor = Color.White)) {
                Icon(Icons.Rounded.Check, null); Spacer(Modifier.width(8.dp)); Text(stringResource(if (sala) R.string.aprobar_cambios else R.string.guardar_cambios), style = MaterialTheme.typography.titleMedium)
            }
        }
    }
    if (verNov) ModalBottomSheet(onDismissRequest = { verNov = false }) {
        LazyColumn(Modifier.fillMaxWidth().padding(bottom = 24.dp)) {
            NOVEDADES.forEach { g ->
                item { Text(when (com.custodiapp.campo.ui.idioma()) { "en" -> g.en; "pt" -> g.pt; else -> g.es }, Modifier.padding(start = 24.dp, top = 14.dp, bottom = 4.dp), style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.primary) }
                items(g.items) { n -> ListItem(onClick = { nov = n.es; estado = n.estado; verNov = false }, leadingContent = { FormaEstado(n.estado, 32) }) { Text(nombreNovedad(n.es)) } }
            }
        }
    }
}
