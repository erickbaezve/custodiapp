package com.custodiapp.campo.ui.pantallas

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.Send
import androidx.compose.material.icons.rounded.Add
import androidx.compose.material.icons.rounded.Badge
import androidx.compose.material.icons.rounded.Business
import androidx.compose.material.icons.rounded.Check
import androidx.compose.material.icons.rounded.Email
import androidx.compose.material.icons.rounded.LocalShipping
import androidx.compose.material.icons.rounded.Phone
import androidx.compose.material.icons.rounded.PhotoCamera
import androidx.compose.material.icons.rounded.Description
import androidx.compose.material.icons.rounded.Search
import androidx.compose.material.icons.rounded.Shield
import androidx.compose.material.icons.rounded.TwoWheeler
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ExperimentalMaterial3ExpressiveApi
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
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import com.custodiapp.campo.R
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.ErrorApi
import com.custodiapp.campo.data.Estado
import com.custodiapp.campo.data.conAcceso
import com.custodiapp.campo.data.duplicado
import com.custodiapp.campo.data.registros
import com.custodiapp.campo.ui.BotonesConectados
import com.custodiapp.campo.ui.Tono
import kotlinx.coroutines.launch
import org.json.JSONObject

/*
 * 1.5.1: registros de la sala en la app (coordinador, y operador con permiso «registros»): custodios, choferes y camiones.
 * Misma información y reglas que la web: documento único (custodios entre sí, choferes entre sí), teléfono obligatorio,
 * placa única; «Acceso a la app» habilita al custodio o chofer a entrar con su documento (r=escolta_habilitar).
 * Al guardar, el servidor lleva los cambios a los servicios activos de esa persona o camión (fichas_propagar).
 */
fun colDe(tipo: String) = when (tipo) { "choferes" -> "conductores"; "camiones" -> "camiones"; else -> "escoltas" }

@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun PantallaRegistros(e: Estado, tipo: String, volver: () -> Unit, editar: (String) -> Unit) {
    val col = colDe(tipo); var busca by remember { mutableStateOf("") }
    val acceso = remember(e.docs) { conAcceso(e.docs) }
    val L = remember(e.docs, busca) { val q = busca.trim().lowercase(); registros(e.docs, col).filter { (_, x) -> q.isEmpty() || listOf("nombre", "cedula", "placa", "empresa", "vehiculo", "marca").any { x.optString(it).lowercase().contains(q) } } }
    val titulo = stringResource(when (tipo) { "choferes" -> R.string.reg_choferes; "camiones" -> R.string.reg_camiones; else -> R.string.reg_custodios })
    Scaffold(topBar = { TopAppBar(title = { Text(titulo + " · " + L.size, style = MaterialTheme.typography.titleLargeEmphasized) }, navigationIcon = { com.custodiapp.campo.ui.BotonAtras(volver) }) },
        floatingActionButton = { if (Campo.puedeRegistros()) androidx.compose.material3.MediumExtendedFloatingActionButton(text = { Text(stringResource(R.string.agregar)) }, icon = { Icon(Icons.Rounded.Add, null) }, onClick = { editar("nuevo") }, containerColor = Tono.morado, contentColor = Color.White) }) { pad ->
        LazyColumn(Modifier.fillMaxSize().padding(top = pad.calculateTopPadding()), contentPadding = PaddingValues(16.dp, 8.dp, 16.dp, 120.dp), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            item { com.custodiapp.campo.ui.CampoBusqueda(busca, { busca = it }, stringResource(R.string.buscar_registro), Modifier.fillMaxWidth().padding(bottom = 8.dp)) }
            if (L.isEmpty()) item { Text(stringResource(R.string.sin_registros), Modifier.padding(24.dp), style = MaterialTheme.typography.bodyLarge) }
            itemsIndexed(L, key = { _, it -> it.first }) { i, (id, x) ->
                val camion = tipo == "camiones"
                ListItem(onClick = { editar(id) }, shapes = ListItemDefaults.segmentedShapes(i, L.size), colors = com.custodiapp.campo.ui.coloresSegmento(),
                    leadingContent = { Icon(when (tipo) { "camiones" -> Icons.Rounded.LocalShipping; "choferes" -> Icons.Rounded.Badge; else -> Icons.Rounded.Shield }, null, tint = MaterialTheme.colorScheme.primary) },
                    overlineContent = run { val ex = listOfNotNull(x.optString("empresa").takeIf { it.isNotBlank() }, if (x.optBoolean("activo", true)) null else stringResource(R.string.no_disponible), if (!camion && id in acceso) stringResource(R.string.con_acceso) else null); if (ex.isEmpty()) null else ({ Text(ex.joinToString(" · ")) }) },
                    supportingContent = { Text(if (camion) listOf(x.optString("marca"), x.optString("modelo"), x.optString("tipo")).filter { it.isNotBlank() }.joinToString(" · ") else listOf(x.optString("docTipo") + " " + x.optString("cedula"), x.optString("tel")).filter { it.isNotBlank() }.joinToString(" · ")) },
                    trailingContent = { if (camion) com.custodiapp.campo.ui.Placa(x.optString("placa")) else if (x.optString("vehiculo").isNotBlank()) com.custodiapp.campo.ui.Placa(x.optString("vehiculo")) }) {
                    Text(if (camion) x.optString("placa") else x.optString("nombre"), style = MaterialTheme.typography.titleMedium)
                }
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class, ExperimentalMaterial3ExpressiveApi::class, androidx.compose.foundation.layout.ExperimentalLayoutApi::class)
@Composable
fun PantallaRegistro(e: Estado, tipo: String, id: String, volver: () -> Unit) {
    val col = colDe(tipo); val nuevo = id == "nuevo"; val ctx = LocalContext.current; val alc = rememberCoroutineScope(); val aviso = remember { SnackbarHostState() }
    val ed = remember { mutableStateMapOf<String, Any>().apply { (e.docs.optJSONObject("$col/$id") ?: JSONObject()).let { o -> o.keys().forEach { k -> put(k, o.get(k)) } } } }
    var acceso by remember { mutableStateOf(!nuevo && id in conAcceso(e.docs)) }; val teniaAcceso = !nuevo && id in conAcceso(e.docs)
    var err by remember { mutableStateOf("") }; var ocupado by remember { mutableStateOf(false) }
    val puede = Campo.puedeRegistros()
    // 1.5.39: fotos (perfil, documentos, vehículo/camión) y «Acceso y configuración», como en la web
    val sel = rememberSelectorFotos(ed); val carpeta = when (tipo) { "camiones" -> "camiones"; "choferes" -> "choferes"; else -> "custodios" }
    val verif = remember { androidx.compose.runtime.mutableStateListOf<String>().apply { val v = (e.docs.optJSONObject("$col/$id")?.optJSONArray("verif")); if (v != null && v.length() > 0) for (i in 0 until v.length()) add(v.optString(i)) else addAll(listOf("correo", "telegram", "whatsapp")) } }
    val titulo = stringResource(when { !nuevo -> R.string.editar; tipo == "choferes" -> R.string.nuevo_chofer; tipo == "camiones" -> R.string.nuevo_camion; else -> R.string.nuevo_custodio })
    val M = mapOf("nom" to stringResource(R.string.err_nombre), "doc" to stringResource(R.string.err_documento), "tel" to stringResource(R.string.err_telefono), "placa" to stringResource(R.string.err_placa),
        "dupd" to stringResource(R.string.dup_documento, "%s"), "dupp" to stringResource(R.string.dup_placa), "ok" to stringResource(R.string.guardado_ok), "acc" to stringResource(R.string.acceso_ok))
    fun T(k: String) = ed[k]?.toString().orEmpty().trim()
    fun guardar() {
        err = ""
        val b = JSONObject()
        if (tipo == "camiones") {
            val placa = T("placa").uppercase().filter { it.isLetterOrDigit() || it == '-' }
            if (placa.isEmpty()) { err = M["placa"]!!; return }
            if (duplicado(e.docs, col, "placa", placa, if (nuevo) null else id) != null) { err = M["dupp"]!!; return }
            b.put("placa", placa); listOf("marca", "modelo", "tipo", "color", "empresa", "soatVence", "tecnoVence").forEach { b.put(it, T(it)) }
        } else {
            if (T("nombre").isEmpty()) { err = M["nom"]!!; return }
            if (com.custodiapp.campo.data.docNorm(T("cedula")).length < 5) { err = M["doc"]!!; return }
            if (T("tel").filter { it.isDigit() }.length < 7) { err = M["tel"]!!; return }
            duplicado(e.docs, col, "cedula", T("cedula"), if (nuevo) null else id)?.let { err = M["dupd"]!!.replace("%s", it); return }
            listOf("nombre", "cedula", "tel", "correo", "telegram", "empresa", "licVence").forEach { b.put(it, T(it)) }
            b.put("docTipo", T("docTipo").ifEmpty { if (Campo.marca().optString("cc") == "57") "CC" else "V" })
            if (tipo == "custodios") { b.put("vehiculo", T("vehiculo").uppercase().filter { it.isLetterOrDigit() || it == '-' }); listOf("vehModelo", "permVence", "soatVence", "tecnoVence").forEach { b.put(it, T(it)) }; b.put("tipoVeh", T("tipoVeh").ifEmpty { "moto" }); b.put("armado", ed["armado"] == true) }
            else { b.put("licencia", T("licencia")); b.put("medVence", T("medVence")) }
        }
        b.put("activo", ed["activo"] != false)
        (listOf("foto") + FOTOS_LIC.map { it.first } + FOTOS_DOCS.map { it.first } + FOTOS_VEH.map { it.first }).forEach { k -> if (ed.containsKey(k)) b.put(k, T(k)) }
        if (tipo != "camiones") b.put("verif", org.json.JSONArray(verif.toList()))
        ocupado = true
        val nid = Campo.guardarRegistro(col, if (nuevo) null else id, b)
        alc.launch {
            var msg = M["ok"]!!
            if (tipo != "camiones" && acceso) try { Campo.habilitarAcceso(nid, b, tipo == "choferes"); if (!teniaAcceso) msg = M["acc"]!! } catch (x: ErrorApi) { msg = if (x.sinRed) ctx.getString(R.string.error_red) else x.message.orEmpty() }
            ocupado = false; aviso.showSnackbar(msg); if (msg == M["ok"] || msg == M["acc"]) volver()
        }
    }
    Scaffold(topBar = { TopAppBar(title = { Text(titulo, style = MaterialTheme.typography.titleLargeEmphasized) }, navigationIcon = { com.custodiapp.campo.ui.BotonAtras(volver) }) },
        snackbarHost = { SnackbarHost(aviso) },
        floatingActionButton = { if (puede) androidx.compose.material3.MediumExtendedFloatingActionButton(text = { Text(stringResource(R.string.guardar)) }, icon = { if (ocupado) androidx.compose.material3.CircularWavyProgressIndicator(Modifier.width(24.dp)) else Icon(Icons.Rounded.Check, null) }, onClick = { if (!ocupado) guardar() }, containerColor = Tono.morado, contentColor = Color.White) }) { pad ->
        LazyColumn(Modifier.fillMaxSize().padding(top = pad.calculateTopPadding()).imePadding(), contentPadding = PaddingValues(16.dp, 8.dp, 16.dp, 140.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            item { Seccion(stringResource(R.string.foto_perfil), Icons.Rounded.PhotoCamera) { FilaFotos(listOf("foto" to if (tipo == "camiones") R.string.foto_camion else R.string.foto_perfil), ed, carpeta, sel) } }
            if (tipo == "camiones") {
                item { Seccion(stringResource(R.string.reg_camiones), Icons.Rounded.LocalShipping) {
                    Row(verticalAlignment = Alignment.CenterVertically) { CampoTexto(ed, "placa", R.string.placa, mayus = true, modifier = Modifier.weight(1f)); Spacer(Modifier.width(10.dp)); com.custodiapp.campo.ui.Placa(T("placa").uppercase()) }
                    CampoTexto(ed, "marca", R.string.marca_camion); CampoTexto(ed, "modelo", R.string.modelo_anio); CampoTexto(ed, "tipo", R.string.tipo_camion); CampoTexto(ed, "color", R.string.color); CampoTexto(ed, "empresa", R.string.empresa_propietaria, icono = Icons.Rounded.Business)
                } }
                item { Seccion(stringResource(R.string.licencia_docs), Icons.Rounded.Badge) { Fecha(ed, "soatVence", R.string.vence_soat); Fecha(ed, "tecnoVence", R.string.vence_tecno) } }
            } else {
                item { Seccion(stringResource(R.string.nombre_completo), Icons.Rounded.Badge) {
                    CampoTexto(ed, "nombre", R.string.nombre_completo)
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) { com.custodiapp.campo.ui.CampoTipoDoc(T("docTipo"), { ed["docTipo"] = it }, Modifier.width(118.dp)); CampoTexto(ed, "cedula", R.string.num_documento, KeyboardType.Number, modifier = Modifier.weight(1f)) }
                } }
                item { Seccion(stringResource(R.string.contacto), Icons.Rounded.Phone) {
                    com.custodiapp.campo.ui.CampoTelefono(ed["tel"]?.toString().orEmpty(), { ed["tel"] = it }, stringResource(R.string.telefono), Modifier.fillMaxWidth()); CampoTexto(ed, "correo", R.string.correo, KeyboardType.Email, icono = Icons.Rounded.Email)
                    com.custodiapp.campo.ui.CampoTelegram(ed["telegram"]?.toString().orEmpty(), { ed["telegram"] = it }, stringResource(R.string.telegram), Modifier.fillMaxWidth()); CampoTexto(ed, "empresa", R.string.empresa, icono = Icons.Rounded.Business)
                } }
                if (tipo == "custodios") item { Seccion(stringResource(R.string.vehiculo_armamento), Icons.Rounded.TwoWheeler) {
                    Row(verticalAlignment = Alignment.CenterVertically) { CampoTexto(ed, "vehiculo", R.string.placa_vehiculo, mayus = true, modifier = Modifier.weight(1f)); Spacer(Modifier.width(10.dp)); com.custodiapp.campo.ui.Placa(T("vehiculo").uppercase()) }
                    CampoTexto(ed, "vehModelo", R.string.modelo_vehiculo)
                    Text(stringResource(R.string.tipo_vehiculo), style = MaterialTheme.typography.labelLarge); BotonesConectados(listOf("moto" to stringResource(R.string.moto), "carro" to stringResource(R.string.carro)), T("tipoVeh").ifEmpty { "moto" }) { ed["tipoVeh"] = it }
                    Text(stringResource(R.string.custodio_armado), style = MaterialTheme.typography.labelLarge); BotonesConectados(listOf("1" to stringResource(R.string.si), "0" to stringResource(R.string.no)), if (ed["armado"] == true) "1" else "0") { ed["armado"] = it == "1" }
                    Fecha(ed, "permVence", R.string.vence_permiso)
                } }
                item { Seccion(stringResource(R.string.licencia_docs), Icons.Rounded.Badge) {
                    if (tipo == "choferes") CampoTexto(ed, "licencia", R.string.licencia_num)
                    Fecha(ed, "licVence", R.string.vence_licencia)
                    if (tipo == "custodios") { Fecha(ed, "soatVence", R.string.vence_soat); Fecha(ed, "tecnoVence", R.string.vence_tecno) } else Fecha(ed, "medVence", R.string.vence_medico)
                } }
            }
            // fotos de documentos y del vehículo o camión (las mismas casillas que la web)
            if (tipo == "camiones") {
                item { Seccion(stringResource(R.string.fotos_docs_camion), Icons.Rounded.Description) { FilaFotos(FOTOS_DOCS, ed, carpeta, sel) } }
                item { Seccion(stringResource(R.string.fotos_camion), Icons.Rounded.PhotoCamera) { FilaFotos(FOTOS_VEH, ed, carpeta, sel) } }
            } else {
                item { Seccion(stringResource(R.string.fotos_licencia), Icons.Rounded.Badge) { FilaFotos(FOTOS_LIC, ed, carpeta, sel) } }
                if (tipo == "custodios") {
                    item { Seccion(stringResource(R.string.fotos_docs_vehiculo), Icons.Rounded.Description) { FilaFotos(FOTOS_DOCS, ed, carpeta, sel) } }
                    item { Seccion(stringResource(R.string.fotos_vehiculo), Icons.Rounded.PhotoCamera) { FilaFotos(FOTOS_VEH, ed, carpeta, sel) } }
                }
            }
            item { Seccion(stringResource(R.string.acceso_config), Icons.Rounded.Shield) {
                Row(verticalAlignment = Alignment.CenterVertically) { Text(stringResource(R.string.disponible), Modifier.weight(1f), style = MaterialTheme.typography.bodyLarge); Switch(ed["activo"] != false, { ed["activo"] = it }) }
                if (tipo != "camiones") {
                    Row(verticalAlignment = Alignment.CenterVertically) { Text(stringResource(R.string.acceso_app), Modifier.weight(1f), style = MaterialTheme.typography.bodyLarge); Switch(acceso, { acceso = it }, enabled = !teniaAcceso) }
                    Text(stringResource(R.string.verif_ingreso), style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.primary)
                    Text(stringResource(R.string.verif_ayuda), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    if (!T("correo").contains("@") && T("telegram").isBlank()) Text(stringResource(R.string.verif_sin_correo), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.error)
                    androidx.compose.foundation.layout.FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        listOf("correo" to R.string.canal_correo, "telegram" to R.string.canal_telegram, "whatsapp" to R.string.canal_whatsapp).forEach { (k, r) ->
                            androidx.compose.material3.FilterChip(k in verif, { if (k in verif) { if (verif.size > 1) verif.remove(k) } else verif.add(k) },
                                label = { Text((verif.indexOf(k).takeIf { it >= 0 }?.let { "${it + 1}. " } ?: "") + stringResource(r).replaceFirstChar { it.uppercase() }) },
                                leadingIcon = if (k in verif) ({ Icon(Icons.Rounded.Check, null) }) else null)
                        }
                    }
                }
            } }
            if (err.isNotEmpty()) item { Text(err, color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodyLarge) }
            if (!puede) item { Text(stringResource(R.string.sin_permiso_registros), color = MaterialTheme.colorScheme.error) }
        }
    }
}

@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
private fun Seccion(t: String, icono: androidx.compose.ui.graphics.vector.ImageVector, c: @Composable () -> Unit) {
    Card(shape = MaterialTheme.shapes.extraLarge, colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceContainerLow), modifier = Modifier.fillMaxWidth()) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) { Icon(icono, null, tint = MaterialTheme.colorScheme.primary); Spacer(Modifier.width(10.dp)); Text(t, style = MaterialTheme.typography.titleMediumEmphasized, color = MaterialTheme.colorScheme.primary) }
            c()
        }
    }
}
