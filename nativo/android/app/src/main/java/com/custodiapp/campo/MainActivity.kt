package com.custodiapp.campo

import kotlinx.coroutines.launch
import androidx.lifecycle.lifecycleScope
import android.Manifest
import android.app.Application
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.navigation.compose.NavHost
import androidx.compose.animation.core.spring
import androidx.compose.animation.core.tween
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.scaleIn
import androidx.compose.animation.scaleOut
import androidx.compose.animation.slideInHorizontally
import androidx.compose.animation.slideOutHorizontally
import androidx.navigation.compose.composable
import androidx.navigation.compose.rememberNavController
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.misServicios
import com.custodiapp.campo.gps.GpsServicio
import com.custodiapp.campo.ui.pantallas.Modo
import com.custodiapp.campo.ui.pantallas.PantallaIngreso
import com.custodiapp.campo.ui.pantallas.PantallaInicio
import com.custodiapp.campo.ui.pantallas.PantallaReporte
import com.custodiapp.campo.ui.pantallas.PantallaServicio
import com.custodiapp.campo.ui.pantallas.PantallaServidor
import com.custodiapp.campo.ui.theme.TemaCampo
import org.json.JSONObject

class CampoApp : Application() { override fun onCreate() { super.onCreate(); com.custodiapp.campo.data.Fallos.instalar(this); com.custodiapp.campo.data.AvisosFcm.iniciar(this); com.custodiapp.campo.data.Pref.iniciar(this); Campo.iniciar(this) } }

/** 1.3.0: idioma elegido en el menú. Android 13+ lo guarda el sistema (por app); antes, se aplica al crear la pantalla. */
fun aplicarIdioma(a: android.app.Activity, idioma: String) {
    com.custodiapp.campo.data.Pref.ponerIdioma(idioma)
    if (Build.VERSION.SDK_INT >= 33) a.getSystemService(android.app.LocaleManager::class.java).applicationLocales = android.os.LocaleList.forLanguageTags(idioma)
    else a.recreate()
}

/** 1.5.34: la empresa puede exigir el bloqueo con huella o PIN (Configuración → Seguridad en la web). */
fun bloqueoEmpresa(docs: JSONObject): Boolean = docs.optJSONObject("config/general")?.optJSONObject("seguridad")?.optBoolean("bloqueoApp") == true
/** 1.5.34: pedir passkey a custodios y choferes (por omisión, sí). */
fun pkCampoEmpresa(docs: JSONObject): Boolean = docs.optJSONObject("config/general")?.optJSONObject("seguridad")?.opt("pkCampo") != false

class MainActivity : androidx.fragment.app.FragmentActivity() {
    private val permisos = registerForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { r ->
        if (r[Manifest.permission.ACCESS_FINE_LOCATION] == true) GpsServicio.encender(this)
    }

    override fun attachBaseContext(base: android.content.Context) {
        com.custodiapp.campo.data.Pref.iniciar(base); val i = com.custodiapp.campo.data.Pref.idioma
        if (Build.VERSION.SDK_INT < 33 && i.isNotEmpty()) { val c = android.content.res.Configuration(base.resources.configuration); c.setLocale(java.util.Locale.forLanguageTag(i)); java.util.Locale.setDefault(java.util.Locale.forLanguageTag(i)); super.attachBaseContext(base.createConfigurationContext(c)) }
        else super.attachBaseContext(base)
    }

    override fun onCreate(b: Bundle?) {
        super.onCreate(b); enableEdgeToEdge(); Campo.iniciar(this)
        setContent {
            TemaCampo { androidx.compose.material3.Surface(color = androidx.compose.material3.MaterialTheme.colorScheme.background) {
                val e by Campo.estado.collectAsStateWithLifecycle()
                // barras del sistema con el color de la apariencia elegida (claro u oscuro aunque el teléfono esté en otro)
                val oscuro = when (com.custodiapp.campo.data.Pref.tema) { "claro" -> false; "oscuro" -> true; else -> androidx.compose.foundation.isSystemInDarkTheme() }
                LaunchedEffect(oscuro) { val st = if (oscuro) androidx.activity.SystemBarStyle.dark(android.graphics.Color.TRANSPARENT) else androidx.activity.SystemBarStyle.light(android.graphics.Color.TRANSPARENT, android.graphics.Color.TRANSPARENT); enableEdgeToEdge(st, st) }
                var servidor by remember { mutableStateOf(Campo.almacen.servidor) }
                val nav = rememberNavController()
                // con un servicio en curso, el GPS se enciende solo (y el servidor lo apaga cuando ya no hay servicio)
                val activos = misServicios(e.docs, e.docs.optJSONObject("perfiles/" + Campo.almacen.uid) ?: JSONObject()).any { it.enRuta }
                LaunchedEffect(e.sesion, activos) {
                    if (e.sesion && activos) {
                        val faltan = listOfNotNull(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.SEND_SMS, if (Build.VERSION.SDK_INT >= 33) Manifest.permission.POST_NOTIFICATIONS else null)
                        permisos.launch(faltan.toTypedArray())
                    }
                }
                when {
                    bloqueada && (com.custodiapp.campo.data.Pref.bloqueo || bloqueoEmpresa(e.docs)) && e.sesion -> com.custodiapp.campo.ui.PantallaBloqueo { desbloquear() }
                    servidor.isEmpty() -> PantallaServidor { servidor = Campo.almacen.servidor }
                    !e.sesion -> PantallaIngreso { startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(Campo.almacen.servidor))) }
                    else -> NavHost(nav, startDestination = "inicio",
                        // transiciones con resorte (Material 3 Expressive): la pantalla nueva entra deslizándose; al volver, sale hacia la derecha
                        enterTransition = { slideInHorizontally(spring(dampingRatio = 0.85f, stiffness = 380f)) { it / 3 } + fadeIn(tween(220)) },
                        exitTransition = { scaleOut(tween(220), targetScale = 0.96f) + fadeOut(tween(200)) },
                        popEnterTransition = { scaleIn(spring(stiffness = 380f), initialScale = 0.96f) + fadeIn(tween(220)) },
                        popExitTransition = { slideOutHorizontally(spring(dampingRatio = 0.9f, stiffness = 380f)) { it / 3 } + fadeOut(tween(200)) }) {
                        // 1.4.0: ingreso universal: coordinador, operador y visitante ven el panel de la sala; el custodio y el chofer, sus servicios
                        composable("inicio") { if (Campo.esSala()) com.custodiapp.campo.ui.pantallas.PantallaSala(e, abrir = { nav.navigate("sala/servicio/$it") }, abrirChat = { nav.navigate("sala/chat/$it") }, registros = { nav.navigate("sala/registros/$it") }) { lifecycleScope.launch { Campo.salir() } } else PantallaInicio(e, abrirChat = { nav.navigate("chat") }, reportar = { id ->
                            val sv = e.docs.optJSONObject("servicios/$id")?.let { com.custodiapp.campo.data.Servicio(id, it) }
                            nav.navigate("reporte/$id/" + (sv?.let { com.custodiapp.campo.data.modoReporte(it, com.custodiapp.campo.data.propuestas(e.docs, Campo.almacen.uid).map { p -> p.second }) } ?: "REPORTE")) }, misDatos = { nav.navigate("misdatos") }, cambiarIdioma = { aplicarIdioma(this@MainActivity, it) }) { nav.navigate("servicio/$it") } }
                        // 1.5.0: pantallas de la sala (servicio y chat con cada custodio o chofer)
                        composable("sala/servicio/{id}") { be -> val id = be.arguments?.getString("id").orEmpty()
                            com.custodiapp.campo.ui.pantallas.PantallaServicioSala(e, id, volver = { nav.popBackStack() }, historial = { nav.navigate("historial/$id") }, mapa = { nav.navigate("sala/mapa/$id") }) { cid -> nav.navigate("sala/chat/$cid") } }
                        composable("sala/mapa/{id}") { be -> com.custodiapp.campo.ui.pantallas.PantallaMapaServicio(e, be.arguments?.getString("id").orEmpty()) { nav.popBackStack() } }
                        composable("sala/registros/{tipo}") { be -> val t = be.arguments?.getString("tipo").orEmpty(); com.custodiapp.campo.ui.pantallas.PantallaRegistros(e, t, volver = { nav.popBackStack() }) { id -> nav.navigate("sala/registro/$t/$id") } }
                        composable("sala/registro/{tipo}/{id}") { be -> com.custodiapp.campo.ui.pantallas.PantallaRegistro(e, be.arguments?.getString("tipo").orEmpty(), be.arguments?.getString("id").orEmpty()) { nav.popBackStack() } }
                        composable("sala/chat/{cid}") { be -> com.custodiapp.campo.ui.pantallas.PantallaChatSala(e, be.arguments?.getString("cid").orEmpty(), { nav.popBackStack() }) { sid -> nav.navigate("sala/servicio/$sid") } }
                        composable("misdatos") { com.custodiapp.campo.ui.pantallas.PantallaMisDatos(e) { nav.popBackStack() } }
                        composable("chat") { com.custodiapp.campo.ui.pantallas.PantallaChat(e) { nav.popBackStack() } }
                        composable("historial/{id}") { be -> com.custodiapp.campo.ui.pantallas.PantallaHistorial(e, be.arguments?.getString("id").orEmpty()) { nav.popBackStack() } }
                        composable("servicio/{id}") { be ->
                            val id = be.arguments?.getString("id").orEmpty()
                            PantallaServicio(e, id, volver = { nav.popBackStack() }, historial = { nav.navigate("historial/$id") }, chat = { nav.navigate("chat") }, navegar = { a -> nav.navigate("navegar/$id/$a") }) { m -> nav.navigate("reporte/$id/${m.name}") }
                        }
                        // 1.3.2: navegación dentro de la app (sin Waze ni Google Maps): así la ubicación sigue llegando a la sala
                        composable("navegar/{id}/{a}") { be ->
                            val id = be.arguments?.getString("id").orEmpty(); val salida = be.arguments?.getString("a") == "salida"
                            val sv = com.custodiapp.campo.data.Servicio(id, e.docs.optJSONObject("servicios/$id") ?: JSONObject())
                            val c = if (salida) sv.d.optString("origenCoords") else (if (sv.d.optBoolean("destExacto") || sv.d.optString("destExacto") == "1") sv.d.optString("destCoords") else "").ifBlank { sv.d.optString("destCoords") }
                            val ll = c.split(',').mapNotNull { it.trim().toDoubleOrNull() }.takeIf { it.size == 2 }?.let { it[0] to it[1] }
                            com.custodiapp.campo.ui.pantallas.PantallaNavegar(id, ll, if (salida) sv.d.optString("origenDir").ifBlank { sv.origen } else sv.d.optString("destDir").ifBlank { sv.destino }) { nav.popBackStack() }
                        }
                        composable("reporte/{id}/{modo}") { be ->
                            PantallaReporte(e, be.arguments?.getString("id").orEmpty(), Modo.valueOf(be.arguments?.getString("modo") ?: "REPORTE")) { nav.popBackStack() }
                        }
                    }
                }
            } }
        }
    }

    override fun onResume() { super.onResume(); Campo.pronto() }

    /* 1.3.1: bloqueo con huella o PIN al abrir la app y al volver después de 1 minuto */
    private var bloqueada by mutableStateOf(true); private var salioEn = 0L
    override fun onStop() { super.onStop(); salioEn = System.currentTimeMillis() }
    override fun onStart() { super.onStart(); if (salioEn > 0 && System.currentTimeMillis() - salioEn > (if (com.custodiapp.campo.data.Pref.bloqueo) 60_000 else 300_000)) bloqueada = true } // la empresa: 5 minutos
    private fun desbloquear() { com.custodiapp.campo.ui.Bloqueo.pedir(this, getString(R.string.desbloquear)) { bloqueada = false } }
}
