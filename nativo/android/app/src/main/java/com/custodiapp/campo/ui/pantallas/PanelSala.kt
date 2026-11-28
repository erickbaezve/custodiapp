package com.custodiapp.campo.ui.pantallas

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.Logout
import androidx.compose.material.icons.rounded.Check
import androidx.compose.material.icons.rounded.Close
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.BadgedBox
import androidx.compose.material3.Badge
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ExperimentalMaterial3ExpressiveApi
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.PrimaryTabRow
import androidx.compose.material3.Scaffold
import androidx.compose.material3.SnackbarHost
import androidx.compose.material3.SnackbarHostState
import androidx.compose.material3.Tab
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBar
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.custodiapp.campo.R
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.ErrorApi
import com.custodiapp.campo.data.Estado
import com.custodiapp.campo.data.Servicio
import com.custodiapp.campo.data.fechaHora
import com.custodiapp.campo.data.porAprobar
import com.custodiapp.campo.data.rutaCorta
import com.custodiapp.campo.data.serviciosSala
import com.custodiapp.campo.ui.FormaEstado
import com.custodiapp.campo.ui.Tono
import com.custodiapp.campo.ui.nombreEstado
import com.custodiapp.campo.ui.nombreNovedad
import kotlinx.coroutines.launch
import org.json.JSONObject

/**
 * 1.4.0: panel de la sala dentro de la app (coordinador, operador y visitante), con el mismo ingreso universal.
 * - «En ruta»: los servicios iniciados o en cargue; los que tienen reportes por aprobar, primero.
 * - «Por aprobar» (coordinador y operador): cada reporte del custodio o chofer con Aprobar (verde) y No enviar (rojo, con motivo).
 *   La aprobación la hace el servidor (`propuesta_resolver`), el mismo camino que Telegram: copia al servicio, correo y aviso.
 * - «Programados»: los que aún no salen.
 * El visitante solo mira (sin la pestaña «Por aprobar»). Tocar un servicio abre su historial.
 */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun PantallaSala(e: Estado, abrir: (String) -> Unit, salir: () -> Unit) {
    val rol = Campo.almacen.rol; val visitante = rol == "visitante"
    val pend = remember(e.docs) { porAprobar(e.docs) }
    val tabs = buildList { add("ruta"); if (!visitante) add("aprobar"); add("programados") }
    var tab by remember { mutableStateOf(0) }; val aviso = remember { SnackbarHostState() }
    Scaffold(
        topBar = { TopAppBar(title = { Column {
                Text(stringResource(R.string.sala_titulo), style = MaterialTheme.typography.titleLargeEmphasized)
                Text(Campo.almacen.nombre + " · " + stringResource(when (rol) { "admin" -> R.string.rol_admin; "operador" -> R.string.rol_operador; else -> R.string.rol_visitante }) +
                    (if (visitante) " · " + stringResource(R.string.solo_lectura) else ""), style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
            } },
            actions = { IconButton(salir) { Icon(Icons.AutoMirrored.Rounded.Logout, stringResource(R.string.salir)) } }) },
        snackbarHost = { SnackbarHost(aviso) },
    ) { pad ->
        Column(Modifier.fillMaxSize().padding(pad)) {
            PrimaryTabRow(selectedTabIndex = tab) {
                tabs.forEachIndexed { i, t ->
                    Tab(selected = tab == i, onClick = { tab = i }, text = {
                        if (t == "aprobar" && pend.isNotEmpty()) Row(verticalAlignment = Alignment.CenterVertically) { Text(stringResource(R.string.tab_por_aprobar)); Spacer(Modifier.width(6.dp)); Badge { Text(pend.size.toString()) } }
                        else Text(stringResource(when (t) { "ruta" -> R.string.tab_en_ruta; "aprobar" -> R.string.tab_por_aprobar; else -> R.string.tab_programados }))
                    })
                }
            }
            when (tabs.getOrElse(tab) { "ruta" }) {
                "aprobar" -> ListaPorAprobar(e, pend, aviso)
                else -> {
                    val L = remember(e.docs, tab) { serviciosSala(e.docs, tabs[tab]) }
                    val conPend = pend.map { it.second.optString("servicioId") }.toSet()
                    LazyColumn(Modifier.fillMaxSize(), contentPadding = PaddingValues(16.dp, 12.dp, 16.dp, 32.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        if (L.isEmpty()) item { Text(stringResource(R.string.sin_servicios), Modifier.padding(24.dp), style = MaterialTheme.typography.bodyLarge) }
                        items(L, key = { it.id }) { s ->
                            Box {
                                TarjetaServicio(s, s.rutaCorta(e.docs)) { abrir(s.id) }
                                if (s.id in conPend) Badge(Modifier.align(Alignment.BottomEnd).padding(18.dp), containerColor = Tono.naranja, contentColor = Color.White) { Text(stringResource(R.string.tab_por_aprobar)) }
                            }
                        }
                    }
                }
            }
        }
    }
}

@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
private fun ListaPorAprobar(e: Estado, pend: List<Pair<String, JSONObject>>, aviso: SnackbarHostState) {
    val ctx = LocalContext.current; val alc = rememberCoroutineScope()
    var ocupado by remember { mutableStateOf("") }; var rechazar by remember { mutableStateOf<String?>(null) }; var motivo by remember { mutableStateOf("") }
    val okA = stringResource(R.string.aprobado_ok); val okR = stringResource(R.string.rechazado_ok)
    fun resolver(path: String, si: Boolean, m: String = "") { ocupado = path; alc.launch {
        val msg = try { Campo.resolverPropuesta(path, si, m); if (si) okA else okR } catch (x: ErrorApi) { if (x.sinRed) ctx.getString(R.string.error_red) else x.message.orEmpty() }
        ocupado = ""; aviso.showSnackbar(msg) } }
    LazyColumn(Modifier.fillMaxSize(), contentPadding = PaddingValues(16.dp, 12.dp, 16.dp, 32.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
        if (pend.isEmpty()) item { Text(stringResource(R.string.sin_por_aprobar), Modifier.padding(24.dp), style = MaterialTheme.typography.bodyLarge) }
        items(pend, key = { it.first }) { (path, p) ->
            val s = e.docs.optJSONObject("servicios/" + p.optString("servicioId"))?.let { Servicio(p.optString("servicioId"), it) }
            Card(shape = MaterialTheme.shapes.extraLarge, colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceContainerLow), modifier = Modifier.fillMaxWidth()) {
                Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        FormaEstado(p.optString("estado"), 40); Spacer(Modifier.width(12.dp))
                        Column(Modifier.weight(1f)) {
                            Text(nombreNovedad(p.optString("novedadTipo")).ifBlank { nombreEstado(p.optString("estado")) }, style = MaterialTheme.typography.titleMediumEmphasized, maxLines = 2, overflow = TextOverflow.Ellipsis)
                            Text(listOfNotNull(s?.let { it.rutaCorta(e.docs) }, stringResource(R.string.guia) + " " + (s?.numero ?: p.optString("numero"))).joinToString(" · "), style = MaterialTheme.typography.bodySmall)
                        }
                    }
                    if (p.optString("ubicacion").isNotBlank()) Text("📍 " + p.optString("ubicacion"), style = MaterialTheme.typography.bodyMedium)
                    if (p.optString("novedad").isNotBlank()) Text(p.optString("novedad"), style = MaterialTheme.typography.bodyMedium)
                    Text(stringResource(R.string.enviado_por, p.optString("porNombre").ifBlank { p.optString("nombre") }) + " · " + fechaHora(p.optString("t"), ctx), style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    Spacer(Modifier.height(4.dp))
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        Button(onClick = { resolver(path, true) }, modifier = Modifier.weight(1f).height(48.dp), enabled = ocupado.isEmpty(), shapes = ButtonDefaults.shapes(),
                            colors = ButtonDefaults.buttonColors(containerColor = Tono.verde, contentColor = Color.White)) { Icon(Icons.Rounded.Check, null); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.aprobar)) }
                        Button(onClick = { rechazar = path; motivo = "" }, modifier = Modifier.weight(1f).height(48.dp), enabled = ocupado.isEmpty(), shapes = ButtonDefaults.shapes(),
                            colors = ButtonDefaults.buttonColors(containerColor = Tono.rojo, contentColor = Color.White)) { Icon(Icons.Rounded.Close, null); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.no_enviar)) }
                    }
                }
            }
        }
    }
    rechazar?.let { path -> AlertDialog(onDismissRequest = { rechazar = null },
        title = { Text(stringResource(R.string.no_enviar)) },
        text = { OutlinedTextField(motivo, { motivo = it }, label = { Text(stringResource(R.string.motivo_no_envio)) }, minLines = 2, modifier = Modifier.fillMaxWidth()) },
        confirmButton = { TextButton({ if (motivo.isNotBlank()) { rechazar = null; resolver(path, false, motivo.trim()) } }, enabled = motivo.isNotBlank()) { Text(stringResource(R.string.no_enviar)) } },
        dismissButton = { TextButton({ rechazar = null }) { Text(stringResource(R.string.atras)) } }) }
}
