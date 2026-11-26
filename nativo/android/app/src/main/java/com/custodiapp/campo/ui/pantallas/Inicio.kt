package com.custodiapp.campo.ui.pantallas

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.Logout
import androidx.compose.material.icons.rounded.Inbox
import androidx.compose.material.icons.rounded.LocalShipping
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.ElevatedCard
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ExperimentalMaterial3ExpressiveApi
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.LargeFlexibleTopAppBar
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.NavigationBar
import androidx.compose.material3.NavigationBarItem
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBarDefaults
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.input.nestedscroll.nestedScroll
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.custodiapp.campo.R
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.Estado
import com.custodiapp.campo.data.Servicio
import com.custodiapp.campo.data.misServicios
import com.custodiapp.campo.data.propuestas
import com.custodiapp.campo.ui.ChipConexion
import com.custodiapp.campo.ui.FormaEstado
import com.custodiapp.campo.ui.nombreEstado
import com.custodiapp.campo.ui.nombreNovedad
import kotlinx.coroutines.launch
import org.json.JSONObject

@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun PantallaInicio(e: Estado, abrir: (String) -> Unit) {
    val perfil = e.docs.optJSONObject("perfiles/" + Campo.almacen.uid) ?: JSONObject()
    val nombre = perfil.optString("nombre").ifEmpty { Campo.almacen.nombre }.substringBefore(' ')
    val servicios = misServicios(e.docs, perfil)
    var pestana by remember { mutableIntStateOf(0) }; var salir by remember { mutableStateOf(false) }
    val desp = TopAppBarDefaults.exitUntilCollapsedScrollBehavior(); val alc = rememberCoroutineScope()
    Scaffold(
        modifier = Modifier.nestedScroll(desp.nestedScrollConnection),
        topBar = {
            LargeFlexibleTopAppBar(
                title = { Text(stringResource(R.string.hola, nombre), maxLines = 1, overflow = TextOverflow.Ellipsis) },
                subtitle = { Text(Campo.marca().optString("nombre").ifEmpty { stringResource(R.string.app_nombre) }) },
                actions = { IconButton({ salir = true }) { Icon(Icons.AutoMirrored.Rounded.Logout, stringResource(R.string.salir)) } },
                scrollBehavior = desp,
            )
        },
        bottomBar = {
            NavigationBar {
                NavigationBarItem(pestana == 0, { pestana = 0 }, { Icon(Icons.Rounded.LocalShipping, null) }, label = { Text(stringResource(R.string.mis_servicios)) })
                NavigationBarItem(pestana == 1, { pestana = 1 }, { Icon(Icons.Rounded.Inbox, null) }, label = { Text(stringResource(R.string.reportes_enviados)) })
            }
        },
    ) { pad ->
        LazyColumn(Modifier.fillMaxSize(), contentPadding = PaddingValues(top = pad.calculateTopPadding() + 4.dp, bottom = pad.calculateBottomPadding() + 16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            item { ChipConexion(e) }
            if (pestana == 0) {
                if (servicios.isEmpty()) item { Vacio(stringResource(R.string.sin_servicios)) }
                items(servicios, key = { it.id }) { s -> TarjetaServicio(s) { abrir(s.id) } }
            } else {
                val P = propuestas(e.docs, Campo.almacen.uid)
                if (P.isEmpty()) item { Vacio("—") }
                items(P, key = { it.first }) { (_, p) -> TarjetaReporte(p, enCola = e.pendientes > 0 && p.optString("rev") == "pendiente" && !e.enLinea) }
            }
        }
    }
    if (salir) AlertDialog(onDismissRequest = { salir = false },
        title = { Text(stringResource(R.string.salir)) },
        text = { if (e.pendientes > 0) Text(stringResource(R.string.salir_pend, e.pendientes)) },
        confirmButton = { TextButton({ salir = false; alc.launch { Campo.salir() } }) { Text(stringResource(R.string.salir)) } },
        dismissButton = { TextButton({ salir = false }) { Text(stringResource(R.string.cancelar)) } })
}

@Composable
private fun Vacio(t: String) { Text(t, Modifier.padding(24.dp), style = MaterialTheme.typography.bodyLarge, color = MaterialTheme.colorScheme.onSurfaceVariant) }

@Composable
fun TarjetaServicio(s: Servicio, alTocar: () -> Unit) {
    ElevatedCard(onClick = alTocar, modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp), shape = MaterialTheme.shapes.large) {
        Row(Modifier.padding(20.dp), verticalAlignment = Alignment.CenterVertically) {
            FormaEstado(s.estado)
            Spacer(Modifier.width(16.dp))
            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                Text("${s.origen} → ${s.destino}", style = MaterialTheme.typography.titleLarge, maxLines = 2, overflow = TextOverflow.Ellipsis)
                Text(listOf(stringResource(R.string.guia) + " " + s.numero, s.placa, s.cliente).filter { it.isNotBlank() }.joinToString(" · "), style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                Text(nombreEstado(s.estado) + if (s.ubicacion.isNotBlank()) " · ${s.ubicacion}" else "", style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.primary, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
        }
    }
}

@Composable
fun TarjetaReporte(p: JSONObject, enCola: Boolean) {
    val rev = p.optString("rev")
    ElevatedCard(Modifier.fillMaxWidth().padding(horizontal = 16.dp), shape = MaterialTheme.shapes.large) {
        Row(Modifier.padding(20.dp), verticalAlignment = Alignment.CenterVertically) {
            FormaEstado(p.optString("estado"), 44)
            Spacer(Modifier.width(16.dp))
            Column(Modifier.weight(1f)) {
                Text(nombreNovedad(p.optString("novedadTipo")), style = MaterialTheme.typography.titleMedium)
                Text(listOf(stringResource(R.string.guia) + " " + p.optString("numero"), p.optString("ubicacion"), p.optString("t").take(16).replace('T', ' ')).filter { it.isNotBlank() }.joinToString(" · "),
                    style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                Text(when { enCola -> stringResource(R.string.en_cola); rev == "aprobado" -> stringResource(R.string.rev_aprobado); rev == "rechazado" -> stringResource(R.string.rev_rechazado); else -> stringResource(R.string.rev_pendiente) },
                    style = MaterialTheme.typography.labelLarge, color = if (rev == "rechazado") MaterialTheme.colorScheme.error else MaterialTheme.colorScheme.primary)
                if (rev == "rechazado" && p.optString("motivo").isNotBlank()) Text(stringResource(R.string.motivo, p.optString("motivo")), style = MaterialTheme.typography.bodySmall)
            }
        }
    }
}
