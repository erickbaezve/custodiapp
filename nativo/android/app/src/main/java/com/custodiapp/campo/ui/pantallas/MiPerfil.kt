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
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.draw.clip
import androidx.compose.ui.input.nestedscroll.nestedScroll
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.foundation.shape.CircleShape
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
    // 1.5.34: foto de perfil (cámara o galería), como la web
    val fotoEd = remember { mutableStateMapOf<String, Any>().apply { pf.optString("foto").takeIf { it.isNotBlank() }?.let { put("foto", it) } } }
    val sel = rememberSelectorFotos(fotoEd); val fotoId = fotoEd["foto"]?.toString().orEmpty()
    var fotoBm by remember(fotoId) { mutableStateOf<android.graphics.Bitmap?>(null) }
    LaunchedEffect(fotoId) { if (fotoId.isNotEmpty()) fotoBm = try { val fi = Campo.archivo(fotoId, ctx.cacheDir); kotlinx.coroutines.withContext(kotlinx.coroutines.Dispatchers.Default) { android.graphics.BitmapFactory.decodeFile(fi.path, android.graphics.BitmapFactory.Options().apply { inSampleSize = 2 }) } } catch (x: Throwable) { null } }
    var menuFoto by remember { mutableStateOf(false) }
    val cambiaContacto = correo.trim() != pf.optString("correo") || tel.trim() != pf.optString("tel") || tg.trim() != pf.optString("telegram")
    fun guardar() { ocup = true; err = ""; alc.launch {
        try {
            if (nombre.isNotBlank() && nombre.trim() != pf.optString("nombre")) Campo.encolarDoc("update", "perfiles/" + Campo.almacen.uid, JSONObject().put("nombre", nombre.trim()))
            if (fotoId != pf.optString("foto")) Campo.encolarDoc("update", "perfiles/" + Campo.almacen.uid, JSONObject().put("foto", fotoId))
            if (cambiaContacto) {
                val b = JSONObject().put("correo", correo.trim()).put("tel", tel.trim()).put("telegram", tg.trim()); conf?.let { b.put("conf", it) }
                Campo.api.post("contacto_cambiar", b); Campo.pronto()
            }
            cerrar(); aviso.showSnackbar(ctx.getString(R.string.perfil_guardado))
        } catch (x: ErrorApi) {
            if (x.codigo == "confirmar" || x.status == 403 && conf == null) { conf = ""; msg = x.message.orEmpty() } else err = if (x.sinRed) ctx.getString(R.string.error_red) else x.message.orEmpty()
        }
        ocup = false } }
    // 1.5.32 (pedido del dueño): el perfil del coordinador y del operador se ve como «Mis datos» del custodio: cabecera con degradado,
    // avatar en forma de galleta, nombre, rol en una píldora y los bloques con su ícono.
    Dialog(onDismissRequest = cerrar, properties = DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)) {
        val desp = TopAppBarDefaults.exitUntilCollapsedScrollBehavior()
        Scaffold(modifier = Modifier.nestedScroll(desp.nestedScrollConnection),
            topBar = { MediumFlexibleTopAppBar(title = { Text(stringResource(R.string.mi_perfil), style = MaterialTheme.typography.headlineMediumEmphasized) },
                navigationIcon = { com.custodiapp.campo.ui.BotonAtras(cerrar) }, scrollBehavior = desp) },
            floatingActionButton = { MediumExtendedFloatingActionButton(text = { Text(stringResource(R.string.guardar)) }, icon = { if (ocup) CircularWavyProgressIndicator(Modifier.size(24.dp)) else Icon(Icons.Rounded.Check, null) }, onClick = { if (!ocup) guardar() }) }) { pad ->
            Column(Modifier.fillMaxSize().padding(top = pad.calculateTopPadding()).imePadding().verticalScroll(rememberScrollState()).padding(16.dp, 4.dp, 16.dp, 120.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                val rol = Campo.almacen.rol
                Card(shape = MaterialTheme.shapes.extraLarge, modifier = Modifier.fillMaxWidth(), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceContainerLow)) {
                    Box(Modifier.fillMaxWidth()) {
                        Box(Modifier.fillMaxWidth().height(96.dp).background(Brush.horizontalGradient(listOf(MaterialTheme.colorScheme.primaryContainer, MaterialTheme.colorScheme.tertiaryContainer))))
                        Column(Modifier.fillMaxWidth().padding(top = 36.dp, bottom = 18.dp), horizontalAlignment = Alignment.CenterHorizontally) {
                            val forma = MaterialShapes.Cookie9Sided.toShape()
                            Box {
                                Box(Modifier.size(124.dp).background(MaterialTheme.colorScheme.surface, forma).padding(5.dp).clip(forma).background(MaterialTheme.colorScheme.secondaryContainer).clickable { menuFoto = true }, contentAlignment = Alignment.Center) {
                                    when {
                                        sel.subiendo == "foto" -> LoadingIndicator()
                                        fotoBm != null -> androidx.compose.foundation.Image(fotoBm!!.asImageBitmap(), null, Modifier.fillMaxSize(), contentScale = androidx.compose.ui.layout.ContentScale.Crop)
                                        else -> Text(nombre.split(" ").filter { it.isNotBlank() }.take(2).joinToString("") { it.take(1).uppercase() }, style = MaterialTheme.typography.displaySmall, color = MaterialTheme.colorScheme.onSecondaryContainer)
                                    } }
                                SmallFloatingActionButton({ menuFoto = true }, Modifier.align(Alignment.BottomEnd), containerColor = MaterialTheme.colorScheme.primary, contentColor = MaterialTheme.colorScheme.onPrimary) { Icon(Icons.Rounded.PhotoCamera, stringResource(R.string.cambiar_foto)) }
                                DropdownMenu(menuFoto, { menuFoto = false }) {
                                    DropdownMenuItem(text = { Text(stringResource(R.string.tomar_foto)) }, leadingIcon = { Icon(Icons.Rounded.AddAPhoto, null) }, onClick = { menuFoto = false; sel.camara("foto", "general") })
                                    DropdownMenuItem(text = { Text(stringResource(R.string.agregar_foto)) }, leadingIcon = { Icon(Icons.Rounded.PhotoLibrary, null) }, onClick = { menuFoto = false; sel.galeria("foto", "general") })
                                }
                            }
                            Spacer(Modifier.height(12.dp))
                            Text(nombre.ifBlank { "—" }, style = MaterialTheme.typography.headlineSmallEmphasized, textAlign = TextAlign.Center, modifier = Modifier.padding(horizontal = 16.dp))
                            pf.optString("usuario").takeIf { it.isNotBlank() }?.let { Text("@$it", style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant) }
                            Spacer(Modifier.height(10.dp))
                            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                AssistChip({}, label = { Text(stringResource(when (rol) { "admin" -> R.string.rol_admin; "operador" -> R.string.rol_operador; else -> R.string.rol_visitante })) },
                                    leadingIcon = { Icon(when (rol) { "admin" -> Icons.Rounded.AdminPanelSettings; "operador" -> Icons.Rounded.SupportAgent; else -> Icons.Rounded.Visibility }, null, Modifier.size(18.dp)) })
                                if (correo.isNotBlank()) AssistChip({}, label = { Text(stringResource(R.string.chip_aprobado)) }, leadingIcon = { Box(Modifier.size(10.dp).background(Tono.verde, CircleShape)) })
                            }
                        }
                    }
                }
                Text(stringResource(R.string.perfil_contacto_ayuda), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.padding(horizontal = 4.dp))
                Bloque(stringResource(R.string.nombre), 1, Icons.Rounded.Person) {
                    OutlinedTextField(nombre, { nombre = it }, label = { Text(stringResource(R.string.nombre)) }, leadingIcon = { Icon(Icons.Rounded.Badge, null) }, singleLine = true, shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth()) }
                Bloque(stringResource(R.string.contacto), 2, Icons.Rounded.ContactPhone) {
                    OutlinedTextField(tel, { tel = it }, label = { Text(stringResource(R.string.telefono)) }, leadingIcon = { Icon(Icons.Rounded.Phone, null) }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone), shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth())
                    OutlinedTextField(correo, { correo = it }, label = { Text(stringResource(R.string.correo)) }, leadingIcon = { Icon(Icons.Rounded.Email, null) }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email), shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth())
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
