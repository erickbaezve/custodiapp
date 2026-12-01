package com.custodiapp.campo

import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Surface
import androidx.compose.runtime.Composable
import androidx.test.core.app.ApplicationProvider
import androidx.test.ext.junit.runners.AndroidJUnit4
import com.custodiapp.campo.auditoria.AuditoriaBase
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.Estado
import com.custodiapp.campo.ui.pantallas.EditorCatalogo
import com.custodiapp.campo.ui.pantallas.PantallaCatalogo
import com.custodiapp.campo.ui.pantallas.catalogoError
import com.custodiapp.campo.ui.pantallas.destinatariosDe
import com.custodiapp.campo.ui.theme.TemaCampo
import com.github.takahirom.roborazzi.captureScreenRoboImage
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test
import androidx.compose.ui.test.onNodeWithContentDescription
import androidx.compose.ui.test.performClick
import org.junit.runner.RunWith
import org.robolectric.annotation.Config
import org.robolectric.annotation.GraphicsMode

/**
 * 1.5.40 (pedido del dueño: «ajusta el panel del operador y coordinador; al editar destinatarios y clientes no hay mucho Material Expressive»):
 * reglas para guardar (qué campo se marca), cuántos destinatarios tiene un cliente y capturas del editor en pantalla completa y del menú en grupos.
 */
@RunWith(AndroidJUnit4::class)
@GraphicsMode(GraphicsMode.Mode.NATIVE)
@Config(sdk = [36], qualifiers = "es-rES-w411dp-h1100dp-xxhdpi", application = android.app.Application::class)
class Catalogo1540Test {
    @Test fun reglasParaGuardar() {
        assertEquals("correo", catalogoError("destinatarios", mapOf("correo" to "sin-arroba")))
        assertNull(catalogoError("destinatarios", mapOf("correo" to "ops@elsol.com")))
        assertEquals("nombre", catalogoError("clientes", mapOf("nombre" to "  ")))
        assertNull(catalogoError("clientes", mapOf("nombre" to "Aceites del Valle")))
        assertEquals("origen", catalogoError("rutas", mapOf("origen" to "", "destino" to "Mérida")))
        assertEquals("destino", catalogoError("rutas", mapOf("origen" to "Cúcuta", "destino" to "cúcuta"))) // salida y destino iguales
        assertNull(catalogoError("rutas", mapOf("origen" to "Cúcuta", "destino" to "Mérida")))
        assertEquals("coords", catalogoError("puntos", mapOf("nombre" to "Peaje", "coords" to "no")))
        assertNull(catalogoError("puntos", mapOf("nombre" to "Peaje", "coords" to "7.83,-72.46")))
        assertEquals("nombre", catalogoError("ciudades", mapOf("nombre" to "")))
    }

    @Test fun telefonosConIndicativo() {
        // lo mismo que telArmar / telCC de la web
        assertEquals("+58 4141234567", com.custodiapp.campo.data.telArmar("58", "0414-123.45.67"))
        assertEquals("+57 3001234567", com.custodiapp.campo.data.telArmar("57", "+58 3001234567")) // cambiar de país reemplaza el código
        assertEquals("", com.custodiapp.campo.data.telArmar("58", "  "))
        assertEquals("593", com.custodiapp.campo.data.telCC("+593 991234567")) // el código más largo que coincide
        assertEquals("1", com.custodiapp.campo.data.telCC("+1 3055550000")); assertNull(com.custodiapp.campo.data.telCC("04141234567"))
        assertEquals("4141234567", com.custodiapp.campo.data.telNumero("+58 4141234567")); assertEquals("0414", com.custodiapp.campo.data.telNumero("0414"))
    }
    @Test fun telefonoViejoSeCompletaAlAbrir() {
        val e = estado("admin"); var v = "0414 1234567"
        regla.setContent { TemaCampo { com.custodiapp.campo.ui.CampoTelefono(v, { v = it }, "Teléfono") } }; regla.waitForIdle()
        assertEquals("+58 4141234567", v)
    }

    @Test fun telegramConArroba() {
        assertEquals("@billy_l", com.custodiapp.campo.data.tgArmar("billy_l")); assertEquals("@billyl", com.custodiapp.campo.data.tgArmar(" @@billy l ")) // sin espacios ni @ repetidas
        assertEquals("123456789", com.custodiapp.campo.data.tgArmar("123456789")) // id de chat o número: sin @
        assertEquals("", com.custodiapp.campo.data.tgArmar("@"))
    }
    @Test fun kmYHorasDeLaRuta() {
        assertEquals("18", com.custodiapp.campo.data.kmTxt(17.6)); assertEquals("3.2", com.custodiapp.campo.data.kmTxt(3.24))
        assertEquals("4.3", com.custodiapp.campo.data.horasTxt(4.26)); assertEquals("0.1", com.custodiapp.campo.data.horasTxt(0.01))
    }
    @Test fun tipoDocumentoYTelegramSeCompletanAlAbrir() {
        estado("admin"); var tipo = ""; var tg = "billy"
        regla.setContent { TemaCampo { androidx.compose.foundation.layout.Column { com.custodiapp.campo.ui.CampoTipoDoc(tipo, { tipo = it }); com.custodiapp.campo.ui.CampoTelegram(tg, { tg = it }, "Telegram") } } }; regla.waitForIdle()
        assertEquals("V", tipo); assertEquals("@billy", tg)
    }

    @Test fun destinatariosDeUnCliente() {
        val d = listOf(JSONObject("""{"correo":"a@x.com","clientes":["Aceites del Valle"]}"""), JSONObject("""{"correo":"b@x.com","clientes":["aceites del valle ","Otro"]}"""), JSONObject("""{"correo":"c@x.com"}"""))
        assertEquals(2, destinatariosDe(d, "Aceites del Valle")); assertEquals(1, destinatariosDe(d, "Otro")); assertEquals(0, destinatariosDe(d, ""))
    }

    private fun estado(rol: String): Estado {
        com.custodiapp.campo.ui.Movimiento.continuo = false
        Campo.iniciar(ApplicationProvider.getApplicationContext()); Campo.almacen.uid = "a1"; Campo.almacen.rol = rol; Campo.almacen.nombre = "Erick Coordinador"
        val d = AuditoriaBase.datos().put("perfiles/a1", JSONObject("""{"rol":"$rol","nombre":"Erick Coordinador"}"""))
        return Estado(docs = d, enLinea = true, pendientes = 0, sesion = true)
    }
    @get:org.junit.Rule val regla = androidx.compose.ui.test.junit4.createComposeRule()
    private fun foto(n: String, c: @Composable () -> Unit) { regla.setContent { TemaCampo { Surface(color = MaterialTheme.colorScheme.background) { c() } } }; regla.waitForIdle(); captureScreenRoboImage("build/capturas/$n.png") }
    private fun lista(e: Estado, t: String) = e.docs.optJSONObject(if (t == "clientes") "catalogo/general" else "config/general")!!.optJSONArray(t)!!.let { a -> (0 until a.length()).map { a.getJSONObject(it) } }

    @Test fun capturaListaClientes() { val e = estado("admin"); foto("40_clientes") { PantallaCatalogo(e, "clientes") {} } }
    @Test fun capturaListaDestinatarios() { val e = estado("admin"); foto("41_destinatarios") { PantallaCatalogo(e, "destinatarios") {} } }
    @Test fun capturaEditarCliente() { val e = estado("admin"); val D = lista(e, "destinatarios")
        foto("42_editar_cliente") { EditorCatalogo(e, "clientes", lista(e, "clientes"), 0, D, {}, {}) {} } }
    @Config(qualifiers = "es-rES-w411dp-h1500dp-xxhdpi") @Test fun capturaEditarDestinatario() { val e = estado("admin"); val D = lista(e, "destinatarios")
        foto("43_editar_destinatario") { EditorCatalogo(e, "destinatarios", D, 0, D, {}, {}) {} } }
    @Config(qualifiers = "+night") @Test fun capturaEditarDestinatarioOscuro() { val e = estado("admin"); val D = lista(e, "destinatarios")
        foto("44_editar_destinatario_oscuro") { EditorCatalogo(e, "destinatarios", D, -1, D, {}, {}) {} } }
    @Test fun capturaMenuCoordinador() { val e = estado("admin"); foto("45_menu_coordinador") { com.custodiapp.campo.ui.pantallas.PantallaSala(e, {}, cajonAbierto = true) {} } }
    @Test fun capturaMenuMas() { val e = estado("admin")
        regla.setContent { TemaCampo { Surface(color = MaterialTheme.colorScheme.background) { com.custodiapp.campo.ui.pantallas.PantallaSala(e, {}) {} } } }; regla.waitForIdle()
        regla.onNodeWithContentDescription("Nuevo servicio").performClick(); regla.mainClock.advanceTimeBy(1500); regla.waitForIdle()
        captureScreenRoboImage("build/capturas/47_menu_mas.png") }
    @Config(qualifiers = "es-rES-w411dp-h1700dp-xxhdpi") @Test fun capturaRegistroCustodio() { val e = estado("admin")
        e.docs.put("escoltas/e9", JSONObject("""{"nombre":"Andrés González","cedula":"21949241","tel":"04242057099","telegram":"andresg","empresa":"Custodia Nacional","vehiculo":"CAR31X","tipoVeh":"moto"}"""))
        foto("48_registro_custodio") { com.custodiapp.campo.ui.pantallas.PantallaRegistro(e, "custodios", "e9") {} } }
    @Test fun capturaEditarCiudad() { val e = estado("admin"); val C = e.docs.optJSONObject("catalogo/general")!!.optJSONArray("ciudades")!!.let { a -> (0 until a.length()).map { a.getJSONObject(it) } }
        foto("49_editar_ciudad") { EditorCatalogo(e, "ciudades", C, 0, emptyList(), {}, {}) {} } }
    @Test fun capturaMenuOperador() { val e = estado("operador"); foto("46_menu_operador") { com.custodiapp.campo.ui.pantallas.PantallaSala(e, {}, cajonAbierto = true) {} } }
}
