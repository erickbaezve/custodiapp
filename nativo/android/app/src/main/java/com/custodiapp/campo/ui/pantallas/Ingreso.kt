package com.custodiapp.campo.ui.pantallas

import androidx.compose.material.icons.rounded.Close
import androidx.compose.material.icons.rounded.CheckCircle
import androidx.compose.foundation.layout.width
import android.graphics.BitmapFactory
import android.util.Base64
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.animation.core.animateFloat
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.ui.focus.focusRequester
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.material.icons.rounded.Badge
import androidx.compose.material.icons.rounded.Person
import androidx.compose.material.icons.automirrored.rounded.ArrowBack
import androidx.compose.animation.togetherWith
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.requiredSize
import androidx.compose.ui.graphics.Color
import androidx.compose.material.icons.rounded.Language
import androidx.compose.material.icons.rounded.Fingerprint
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.systemBarsPadding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Refresh
import androidx.compose.material.icons.rounded.Shield
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.ExperimentalMaterial3ExpressiveApi
import androidx.compose.material3.FilledTonalButton
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.LoadingIndicator
import androidx.compose.material3.MaterialShapes
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.toShape
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import com.custodiapp.campo.R
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.ErrorApi
import kotlinx.coroutines.launch
import org.json.JSONObject

/** Botón principal con el indicador de carga expresivo (forma que cambia) mientras trabaja. */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun BotonGrande(texto: String, ocupado: Boolean, modifier: Modifier = Modifier, icono: androidx.compose.ui.graphics.vector.ImageVector? = null, color: androidx.compose.ui.graphics.Color? = null, alTocar: () -> Unit) {
    val (fuente, escala) = com.custodiapp.campo.ui.rememberRebote()
    Button(onClick = { if (!ocupado) alTocar() }, modifier = modifier.fillMaxWidth().height(ButtonDefaults.MediumContainerHeight).then(escala), shapes = ButtonDefaults.shapes(), interactionSource = fuente,
        contentPadding = ButtonDefaults.MediumContentPadding, colors = if (color != null) ButtonDefaults.buttonColors(containerColor = color, contentColor = androidx.compose.ui.graphics.Color.White) else ButtonDefaults.buttonColors()) {
        if (ocupado) LoadingIndicator(Modifier.size(36.dp), color = MaterialTheme.colorScheme.onPrimary) else { icono?.let { Icon(it, null, Modifier.size(22.dp)); androidx.compose.foundation.layout.Spacer(Modifier.width(10.dp)) }; Text(texto, style = MaterialTheme.typography.titleMedium) }
    }
}

/** 1.5.32: ingreso Material 3 Expressive: logo en forma que gira, pasos en píldoras y el contenido en una tarjeta que se desliza de un paso al otro. */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
private fun Marco(paso: Int = 0, contenido: @Composable () -> Unit) {
    Column(Modifier.fillMaxSize().systemBarsPadding().imePadding().verticalScroll(rememberScrollState()).padding(horizontal = 20.dp, vertical = 12.dp), verticalArrangement = Arrangement.spacedBy(16.dp)) {
        // cabecera: versión arriba a la derecha, logo grande en forma de galleta que gira despacio
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.End) {
            androidx.compose.material3.Surface(shape = androidx.compose.foundation.shape.CircleShape, color = MaterialTheme.colorScheme.surfaceContainerHigh) {
                Text("v" + com.custodiapp.campo.BuildConfig.VERSION_NAME, Modifier.padding(horizontal = 10.dp, vertical = 4.dp), style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant) } }
        val giro = androidx.compose.animation.core.rememberInfiniteTransition(label = "logo")
        val ang by giro.animateFloat(0f, 360f, androidx.compose.animation.core.infiniteRepeatable(androidx.compose.animation.core.tween(24000, easing = androidx.compose.animation.core.LinearEasing)), label = "ang")
        val lat by giro.animateFloat(1f, 1.06f, androidx.compose.animation.core.infiniteRepeatable(androidx.compose.animation.core.tween(1600), androidx.compose.animation.core.RepeatMode.Reverse), label = "lat")
        Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(6.dp)) {
            Box(Modifier.size(112.dp), contentAlignment = Alignment.Center) {
                Box(Modifier.size(104.dp).graphicsLayer { rotationZ = if (com.custodiapp.campo.ui.Movimiento.continuo) ang else 0f; scaleX = lat; scaleY = lat }
                    .background(Color(0xFF1D5FA8), MaterialShapes.Cookie12Sided.toShape()))
                Icon(androidx.compose.ui.res.painterResource(com.custodiapp.campo.R.drawable.ic_frente), null, Modifier.requiredSize(150.dp), tint = Color.Unspecified)
            }
            Text(stringResource(R.string.marca_mayus), style = MaterialTheme.typography.headlineMediumEmphasized)
            Text(stringResource(R.string.lema), style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
        // pasos: 1 usuario, 2 código (la píldora activa se alarga)
        if (paso > 0) Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp, Alignment.CenterHorizontally), verticalAlignment = Alignment.CenterVertically) {
            listOf(1 to R.string.paso_usuario, 2 to R.string.paso_codigo).forEach { (n, r) ->
                val activo = n == paso; val hecho = n < paso
                val ancho by androidx.compose.animation.core.animateDpAsState(if (activo) 120.dp else 40.dp, androidx.compose.animation.core.spring(dampingRatio = 0.6f, stiffness = androidx.compose.animation.core.Spring.StiffnessMediumLow), label = "paso")
                val fondo by androidx.compose.animation.animateColorAsState(if (activo) MaterialTheme.colorScheme.primary else if (hecho) MaterialTheme.colorScheme.primaryContainer else MaterialTheme.colorScheme.surfaceContainerHighest, label = "pfondo")
                Box(Modifier.width(ancho).height(32.dp).background(fondo, androidx.compose.foundation.shape.CircleShape), contentAlignment = Alignment.Center) {
                    if (activo) Text("$n · " + stringResource(r), style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.onPrimary, maxLines = 1)
                    else if (hecho) Icon(Icons.Rounded.CheckCircle, null, Modifier.size(18.dp), tint = MaterialTheme.colorScheme.onPrimaryContainer)
                    else Text(n.toString(), style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
            }
        }
        androidx.compose.material3.Surface(Modifier.fillMaxWidth(), shape = MaterialTheme.shapes.extraLarge, color = MaterialTheme.colorScheme.surfaceContainerLow) {
            Column(Modifier.padding(20.dp), verticalArrangement = Arrangement.spacedBy(14.dp)) { contenido() }
        }
        // idioma (como el pie de la web) y créditos
        val act = androidx.compose.ui.platform.LocalContext.current as? android.app.Activity
        val actual = com.custodiapp.campo.ui.idioma()
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp, Alignment.CenterHorizontally), verticalAlignment = Alignment.CenterVertically) {
            Icon(Icons.Rounded.Language, null, tint = MaterialTheme.colorScheme.onSurfaceVariant)
            listOf("es" to "Español", "en" to "English", "pt" to "Português").forEach { (k, n) ->
                androidx.compose.material3.FilterChip(actual == k, { act?.let { com.custodiapp.campo.aplicarIdioma(it, k) } }, label = { Text(n) }) }
        }
        Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally) {
            if (Campo.almacen.servidor.isNotBlank()) Text(stringResource(R.string.servidor_es, Campo.almacen.servidor.removePrefix("https://").removePrefix("http://").trimEnd('/')),
                style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            Text(stringResource(R.string.pie_ingreso, java.time.Year.now().value), style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant, textAlign = androidx.compose.ui.text.style.TextAlign.Center)
        }
    }
}

@Composable
private fun Titulo(t: String, ayuda: String? = null) {
    Text(t, style = MaterialTheme.typography.headlineSmallEmphasized)
    ayuda?.let { Text(it, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant) }
}

/**
 * 1.5.32: código de verificación en 6 casillas (una por número). La casilla que toca se resalta y crece; cada número entra con
 * una animación; al completar los 6 se envía solo. Si el código es incorrecto, las casillas tiemblan ([sacudir] cambia).
 */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
internal fun CampoCodigo(valor: String, cambiar: (String) -> Unit, sacudir: Int, alCompletar: (String) -> Unit) {
    val foco = remember { androidx.compose.ui.focus.FocusRequester() }
    LaunchedEffect(Unit) { try { foco.requestFocus() } catch (e: Exception) {} }
    val temblor = remember { androidx.compose.animation.core.Animatable(0f) }
    LaunchedEffect(sacudir) { if (sacudir > 0) { for (x in listOf(18f, -16f, 12f, -8f, 4f, 0f)) temblor.animateTo(x, androidx.compose.animation.core.tween(45)) } }
    androidx.compose.foundation.text.BasicTextField(valor, { v -> val d = v.filter(Char::isDigit).take(6); cambiar(d); if (d.length == 6 && valor.length < 6) alCompletar(d) },
        modifier = Modifier.fillMaxWidth().focusRequester(foco).graphicsLayer { translationX = temblor.value * density },
        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.NumberPassword, imeAction = ImeAction.Done), singleLine = true,
        decorationBox = { _ ->
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                for (i in 0 until 6) {
                    val ch = valor.getOrNull(i); val activo = i == valor.length.coerceAtMost(5) && valor.length < 6
                    val esc by androidx.compose.animation.core.animateFloatAsState(if (activo) 1.08f else 1f, androidx.compose.animation.core.spring(dampingRatio = 0.45f, stiffness = androidx.compose.animation.core.Spring.StiffnessMedium), label = "esc")
                    val borde by androidx.compose.animation.animateColorAsState(when { sacudir > 0 && valor.isEmpty() -> MaterialTheme.colorScheme.error; activo -> MaterialTheme.colorScheme.primary; ch != null -> MaterialTheme.colorScheme.primary.copy(alpha = .5f); else -> MaterialTheme.colorScheme.outlineVariant }, label = "borde")
                    val fondo by androidx.compose.animation.animateColorAsState(if (ch != null) MaterialTheme.colorScheme.primaryContainer else MaterialTheme.colorScheme.surfaceContainerHighest, label = "fondo")
                    Box(Modifier.weight(1f).aspectRatio(0.82f).graphicsLayer { scaleX = esc; scaleY = esc }
                        .background(fondo, MaterialTheme.shapes.large).border(if (activo) 2.5.dp else 1.dp, borde, MaterialTheme.shapes.large), contentAlignment = Alignment.Center) {
                        androidx.compose.animation.AnimatedContent(ch, transitionSpec = { (androidx.compose.animation.slideInVertically { it / 2 } + androidx.compose.animation.fadeIn()) togetherWith androidx.compose.animation.fadeOut() }, label = "dig") { c ->
                            if (c != null) Text(c.toString(), style = MaterialTheme.typography.headlineMediumEmphasized, color = MaterialTheme.colorScheme.onPrimaryContainer)
                            else if (activo) Box(Modifier.width(2.dp).height(26.dp).background(MaterialTheme.colorScheme.primary))
                        }
                    }
                }
            }
        })
}

@Composable
private fun Error(e: String?) { e?.let { Text(it, color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodyMedium) } }

@Composable
fun PantallaServidor(listo: () -> Unit) {
    var dir by remember { mutableStateOf("") }; var ocupado by remember { mutableStateOf(false) }; var err by remember { mutableStateOf<String?>(null) }
    val alc = rememberCoroutineScope(); val msgErr = stringResource(R.string.servidor_error)
    Marco {
        Titulo(stringResource(R.string.servidor_titulo), stringResource(R.string.servidor_ayuda))
        OutlinedTextField(dir, { dir = it.trim() }, label = { Text(stringResource(R.string.servidor_campo)) }, singleLine = true, modifier = Modifier.fillMaxWidth(),
            placeholder = { Text("rastreo.suempresa.com") }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Uri, imeAction = ImeAction.Go))
        Error(err)
        BotonGrande(stringResource(R.string.conectar), ocupado) { ocupado = true; err = null; alc.launch { if (Campo.probarServidor(dir)) listo() else err = msgErr; ocupado = false } }
    }
}

@OptIn(androidx.compose.foundation.layout.ExperimentalLayoutApi::class)
@Composable
fun PantallaIngreso(abrirWeb: () -> Unit) {
    var doc by remember { mutableStateOf("") }; var tipo by remember { mutableStateOf("V") }
    var cap by remember { mutableStateOf<JSONObject?>(null) }; var capTxt by remember { mutableStateOf("") }
    var paso by remember { mutableStateOf("") }; var pide by remember { mutableStateOf<JSONObject?>(null) }; var cod by remember { mutableStateOf("") }
    var ocupado by remember { mutableStateOf(false) }; var err by remember { mutableStateOf<String?>(null) }
    var gTok by remember { mutableStateOf("") }; var capVez by remember { mutableStateOf(0) }
    var esEsc by remember { mutableStateOf(true) } // 1.4.0: lo decide el servidor en el paso 1 (documento → custodio/chofer; usuario → sala)
    val msgPk = stringResource(R.string.passkey_no_app); val msgUsr = stringResource(R.string.pk_escriba_usuario); val msgSinPk = stringResource(R.string.pk_sin_soporte); val ctxI = androidx.compose.ui.platform.LocalContext.current
    val alc = rememberCoroutineScope(); val sinRed = stringResource(R.string.error_red); val errG = stringResource(R.string.recaptcha_error)
    suspend fun nuevaImagen() { try { cap = Campo.captcha(); capTxt = ""; gTok = ""; capVez++ } catch (e: ErrorApi) { err = if (e.sinRed) sinRed else e.message } }
    LaunchedEffect(Unit) { nuevaImagen() }
    fun fallo(e: ErrorApi) { err = if (e.sinRed) sinRed else e.message; if (e.codigo == "captcha") { paso = ""; alc.launch { nuevaImagen() } } }

    var sacudir by remember { mutableStateOf(0) }
    Marco(if (pide == null) 1 else 2) {
    // 1.5.32: los dos pasos se deslizan (usuario → código y de vuelta)
    androidx.compose.animation.AnimatedContent(pide == null, transitionSpec = {
        if (targetState) (androidx.compose.animation.slideInHorizontally { -it } + androidx.compose.animation.fadeIn()) togetherWith (androidx.compose.animation.slideOutHorizontally { it } + androidx.compose.animation.fadeOut())
        else (androidx.compose.animation.slideInHorizontally { it } + androidx.compose.animation.fadeIn()) togetherWith (androidx.compose.animation.slideOutHorizontally { -it } + androidx.compose.animation.fadeOut()) }, label = "pasos") { primero ->
    Column(verticalArrangement = Arrangement.spacedBy(14.dp)) {
    if (primero) {
        // 1.4.0: ingreso universal: un solo campo. El tipo de documento aparece solo cuando lo escrito parece un número de documento.
        val pareceDoc = doc.isNotBlank() && doc.trim().count(Char::isDigit) >= 5 && doc.trim().none(Char::isWhitespace) && doc.trim().count(Char::isLetter) <= 2
        Titulo(stringResource(R.string.ingreso_titulo), stringResource(R.string.ingreso_ayuda_univ))
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            androidx.compose.animation.AnimatedVisibility(pareceDoc, modifier = Modifier.weight(0.3f, fill = false)) {
                OutlinedTextField(tipo, { tipo = it.uppercase().take(3) }, label = { Text(stringResource(R.string.ingreso_tipo)) }, singleLine = true, modifier = Modifier.width(96.dp))
            }
            OutlinedTextField(doc, { doc = it }, label = { Text(stringResource(R.string.ingreso_doc)) }, singleLine = true, modifier = Modifier.weight(1f), shape = MaterialTheme.shapes.large,
                leadingIcon = { Icon(if (pareceDoc) Icons.Rounded.Badge else Icons.Rounded.Person, null) },
                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Text, autoCorrectEnabled = false, capitalization = androidx.compose.ui.text.input.KeyboardCapitalization.None))
        }
        val c = cap
        if (c?.has("recaptcha") == true) {
            val v3 = c.optString("v") == "v3"
            // 1.4.2 (captura del dueño: «el captcha sigue sin verse»): la casilla y el desafío de imágenes van en una ventana a pantalla
            // completa; dentro del formulario, Google dibujaba el desafío para el cuadro chico y no lo volvía a dibujar al crecer.
            if (v3) androidx.compose.runtime.key(capVez) {
                RecaptchaWeb(Campo.almacen.servidor, c.optString("recaptcha"), true, androidx.compose.foundation.isSystemInDarkTheme(), com.custodiapp.campo.ui.idioma(), { gTok = it }) { err = errG }
            } else {
                var abrirCap by remember { mutableStateOf(false) }
                val listo = gTok.isNotEmpty()
                androidx.compose.material3.OutlinedButton(onClick = { if (!listo) abrirCap = true }, modifier = Modifier.fillMaxWidth().height(56.dp), shapes = androidx.compose.material3.ButtonDefaults.shapes()) {
                    androidx.compose.material3.Icon(if (listo) Icons.Rounded.CheckCircle else Icons.Rounded.Shield, null, tint = if (listo) com.custodiapp.campo.ui.Tono.verde else MaterialTheme.colorScheme.primary)
                    androidx.compose.foundation.layout.Spacer(Modifier.width(10.dp)); Text(stringResource(if (listo) R.string.recaptcha_listo else R.string.recaptcha_boton), style = MaterialTheme.typography.titleMedium)
                }
                if (abrirCap) androidx.compose.ui.window.Dialog(onDismissRequest = { abrirCap = false }, properties = androidx.compose.ui.window.DialogProperties(usePlatformDefaultWidth = false)) {
                    // 1.5.31: ventana emergente centrada (antes pantalla completa); crece sola si Google pide el desafío de imágenes
                    androidx.compose.foundation.layout.Box(Modifier.fillMaxSize().systemBarsPadding().padding(horizontal = 12.dp, vertical = 16.dp), contentAlignment = Alignment.Center) {
                        androidx.compose.material3.Surface(Modifier.fillMaxWidth(), shape = MaterialTheme.shapes.extraLarge, color = MaterialTheme.colorScheme.surfaceContainerHigh, shadowElevation = 8.dp) {
                            Column(Modifier.fillMaxWidth().padding(vertical = 8.dp)) {
                                Row(Modifier.fillMaxWidth().padding(start = 16.dp, end = 4.dp), verticalAlignment = Alignment.CenterVertically) {
                                    androidx.compose.material3.Icon(Icons.Rounded.Shield, null, tint = MaterialTheme.colorScheme.primary); androidx.compose.foundation.layout.Spacer(Modifier.width(10.dp))
                                    Text(stringResource(R.string.recaptcha_web), style = MaterialTheme.typography.titleSmall, modifier = Modifier.weight(1f))
                                    IconButton({ abrirCap = false }) { androidx.compose.material3.Icon(Icons.Rounded.Close, stringResource(R.string.atras)) }
                                }
                                androidx.compose.runtime.key(capVez) {
                                    RecaptchaWeb(Campo.almacen.servidor, c.optString("recaptcha"), false, androidx.compose.foundation.isSystemInDarkTheme(), com.custodiapp.campo.ui.idioma(), { gTok = it; if (it.isNotEmpty()) abrirCap = false }) { err = errG; abrirCap = false }
                                }
                            }
                        }
                    }
                }
            }
            if (err == errG) TextButton({ err = null; alc.launch { nuevaImagen() } }, shapes = androidx.compose.material3.ButtonDefaults.shapes()) { Text(stringResource(R.string.reintentar)) }
        }
        else if (c != null && c.optString("id").isNotEmpty()) Card(shape = MaterialTheme.shapes.large) {
            Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    val img = c.optString("img").substringAfter("base64,", "")
                    if (img.isNotEmpty()) { val b = Base64.decode(img, Base64.DEFAULT); BitmapFactory.decodeByteArray(b, 0, b.size)?.let { Image(it.asImageBitmap(), null, Modifier.height(56.dp).weight(1f)) } }
                    else Text(c.optString("texto"), style = MaterialTheme.typography.headlineSmall, modifier = Modifier.weight(1f))
                    IconButton({ alc.launch { nuevaImagen() } }, shapes = androidx.compose.material3.IconButtonDefaults.shapes()) { Icon(Icons.Rounded.Refresh, stringResource(R.string.captcha_otro)) }
                }
                OutlinedTextField(capTxt, { capTxt = it.uppercase() }, label = { Text(stringResource(R.string.captcha_campo)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
            }
        }
        Error(err)
        BotonGrande(stringResource(R.string.continuar), ocupado) {
            ocupado = true; err = null
            alc.launch {
                try {
                    if (paso.isEmpty()) { val r = Campo.pasoIngreso(doc.trim(), if (cap?.has("recaptcha") == true) gTok else cap?.optString("id")?.takeIf { it.isNotEmpty() }?.let { "propio:$it:$capTxt" } ?: "")
                        paso = r.optString("paso"); esEsc = r.optBoolean("escolta"); r.optString("tipo").takeIf { it.isNotBlank() }?.let { tipo = it } }
                    var r = if (esEsc) Campo.ingresar(doc.trim(), tipo, paso) else Campo.ingresarUsuario(doc.trim(), paso)
                    // 1.5.23: la passkey se usa dentro de la app (huella, rostro o PIN). Si se cancela o el teléfono no tiene, se pide otro método.
                    if (r.optString("metodo") == "passkey") {
                        val firma = try { com.custodiapp.campo.data.Passkey.firmar(ctxI, r.optJSONObject("opciones") ?: JSONObject()) } catch (e: ErrorApi) { throw e } catch (e: Exception) { null }
                        if (firma != null) r = Campo.ingresarUsuario(doc.trim(), paso, metodo = "passkey", passkey = firma)
                        else {
                            val alt = r.optJSONArray("alternos")
                            if (alt != null && alt.length() > 0) r = Campo.ingresarUsuario(doc.trim(), paso, metodo = alt.getString(0))
                            if (r.optString("metodo") == "passkey") { err = msgPk; r = JSONObject() }
                        }
                    }
                    pide = r.takeIf { it.has("requiere_codigo") }
                } catch (e: ErrorApi) { fallo(e) }
                ocupado = false
            }
        }
        // 1.5.23: ingreso directo con passkey (sin captcha ni código): huella, rostro o PIN del teléfono
        // 1.5.34: también custodios y choferes (con su documento)
        androidx.compose.material3.OutlinedButton({
            if (doc.isBlank()) { err = msgUsr; return@OutlinedButton }
            ocupado = true; err = null
            alc.launch {
                try {
                    val r0 = if (pareceDoc) Campo.ingresar(doc.trim(), tipo, "", directo = true) else Campo.ingresarUsuario(doc.trim(), "", directo = true)
                    if (r0.optBoolean("requiere_passkey")) {
                        val firma = try { com.custodiapp.campo.data.Passkey.firmar(ctxI, r0.optJSONObject("opciones") ?: JSONObject()) } catch (e: com.custodiapp.campo.data.Passkey.Cancelada) { null } catch (e: Exception) { err = msgSinPk; null }
                        if (firma != null) { if (pareceDoc) Campo.ingresar(doc.trim(), tipo, "", passkey = firma, directo = true) else Campo.ingresarUsuario(doc.trim(), "", passkey = firma, directo = true) }
                    }
                } catch (e: ErrorApi) { err = if (e.sinRed) sinRed else e.message }
                ocupado = false
            }
        }, shapes = androidx.compose.material3.ButtonDefaults.shapes(), modifier = Modifier.fillMaxWidth().height(56.dp), enabled = !ocupado) {
            Icon(Icons.Rounded.Fingerprint, null); androidx.compose.foundation.layout.Spacer(Modifier.width(10.dp)); Text(stringResource(R.string.ingresar_passkey), style = MaterialTheme.typography.titleMedium) }
    } else {
        val metodo = pide?.optString("metodo").orEmpty()
        Titulo(stringResource(R.string.codigo_titulo), if (metodo == "app") stringResource(R.string.codigo_app) else stringResource(R.string.codigo_enviado, canal(metodo)))
        fun ingresar(c: String) { if (ocupado || c.length < 6) return; ocupado = true; err = null
            alc.launch { try { if (esEsc) Campo.ingresar(doc.trim(), tipo, paso, c, metodo) else Campo.ingresarUsuario(doc.trim(), paso, c, metodo) }
                catch (e: ErrorApi) { fallo(e); cod = ""; sacudir++ }; ocupado = false } }
        CampoCodigo(cod, { cod = it; if (err != null) err = null }, sacudir) { ingresar(it) }
        Error(err)
        BotonGrande(stringResource(R.string.ingresar), ocupado) { ingresar(cod) }
        val alt = pide?.optJSONArray("alternos")
        if (alt != null) androidx.compose.foundation.layout.FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            for (i in 0 until alt.length()) { val m = alt.getString(i)
                if (m != "passkey") androidx.compose.material3.AssistChip({ alc.launch { try { cod = ""; pide = if (esEsc) Campo.ingresar(doc.trim(), tipo, paso, metodo = m) else Campo.ingresarUsuario(doc.trim(), paso, metodo = m) } catch (e: ErrorApi) { fallo(e) } } },
                    label = { Text(stringResource(R.string.codigo_por, canal(m))) }, leadingIcon = { Icon(Icons.Rounded.Refresh, null, Modifier.size(18.dp)) }) } }
        TextButton({ pide = null; paso = ""; cod = ""; alc.launch { nuevaImagen() } }, shapes = androidx.compose.material3.ButtonDefaults.shapes()) { Icon(Icons.AutoMirrored.Rounded.ArrowBack, null, Modifier.size(18.dp)); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.atras)) }
    }
    } } }
}

@Composable
private fun canal(m: String) = stringResource(when (m) { "sms" -> R.string.canal_sms; "whatsapp" -> R.string.canal_whatsapp; "telegram" -> R.string.canal_telegram; "app" -> R.string.canal_app; else -> R.string.canal_correo })
