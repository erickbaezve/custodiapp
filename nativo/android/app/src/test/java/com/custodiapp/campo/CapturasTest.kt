package com.custodiapp.campo

import androidx.compose.runtime.Composable
import androidx.test.core.app.ApplicationProvider
import androidx.test.ext.junit.runners.AndroidJUnit4
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.Estado
import com.custodiapp.campo.ui.pantallas.Modo
import com.custodiapp.campo.ui.pantallas.PantallaInicio
import com.custodiapp.campo.ui.pantallas.PantallaReporte
import com.custodiapp.campo.ui.pantallas.PantallaServicio
import com.custodiapp.campo.ui.theme.TemaCampo
import com.github.takahirom.roborazzi.captureRoboImage
import org.json.JSONObject
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.annotation.Config
import org.robolectric.annotation.GraphicsMode

/** Capturas de las pantallas principales (teléfono de 411×891 dp) para revisar el diseño Material 3 Expressive sin emulador. */
@RunWith(AndroidJUnit4::class)
@GraphicsMode(GraphicsMode.Mode.NATIVE)
@Config(sdk = [36], qualifiers = "es-rES-w411dp-h891dp-xxhdpi", application = android.app.Application::class)
class CapturasTest {
    private fun estado(): Estado {
        com.custodiapp.campo.ui.Movimiento.continuo = false
        Campo.iniciar(ApplicationProvider.getApplicationContext())
        Campo.almacen.uid = "u1"; Campo.almacen.nombre = "Billy Loaiza"
        val d = JSONObject()
            .put("perfiles/u1", JSONObject("""{"nombre":"Billy Loaiza Ceballos","escoltaId":"e1","documento":"12345678"}"""))
            .put("catalogo/general", JSONObject("""{"ciudades":[{"nombre":"Villa Del Rosario","estado":"Norte de Santander","codigo":"VRS"}]}"""))
            .put("config/general", JSONObject("""{"marca":{"nombre":"Custodias del Llano","tel":"+584120000000","wa":"+584120000000"}}"""))
            .put("chats/e1", JSONObject("""{"noLeidoEsc":1}""")).put("chats/e1/msgs/m1", JSONObject("""{"t":"2026-11-28T10:00:00Z","de":"escolta","texto":"Ya salimos del patio"}""")).put("chats/e1/msgs/m2", JSONObject("""{"t":"2026-11-28T10:05:00Z","de":"sala","nombre":"María Gómez","texto":"Recibido. Avise al llegar al peaje."}"""))
            .put("servicios/s9", JSONObject("""{"numero":"261120-004","placa":"XYZ987","cliente":"Agroindustrial Llanos C.A.","origen":"Cúcuta","destino":"Mérida","estado":"entregado","entregadoEn":"2026-11-20T18:10:00Z","tokenPublico":"abc","escolta":{"escId":"e1"}}"""))
            .put("servicios/s1", JSONObject("""{"numero":"261126-001","placa":"SFZ01G","cliente":"Agroindustrial Llanos C.A.","origen":"Villa Del Rosario (Norte de Santander)","destino":"San Antonio del Tachira (Tachira)","estado":"ruta","ubicacion":"Peaje La Parada","inicioRuta":"2026-11-26T15:00:00Z",
                "escolta":{"escId":"e1","nombre":"Billy Loaiza Ceballos","tel":"+573000000000"},"conductor":{"nombre":"Erick Baez","tel":"+573111111111"},"marca":"Chevrolet NPR","origenDir":"Calle 1 N, Turbay Ayala, Villa del Rosario","destDir":"Carretera Regional San Antonio - Ureña","destExacto":true,"destCoords":"7.823,-72.440","manifiesto":[{"desc":"Cajas de café","cant":120,"unidad":"cajas","peso":2400},{"desc":"Sacos de azúcar","cant":40,"unidad":"sacos","peso":2000}],"operador":{"nombre":"María Gómez","tel":"+584121112233"},"avisos":[{"t":"${java.time.Instant.now()}","texto":"Vía cerrada a la altura de Ureña, tomen el desvío","lugar":"Ureña","por":"María Gómez"}],"precintos":["2047489520","1967699220"],"paradasP":[{"nombre":"La Parada"},{"nombre":"Bomba Ureña"}],"paradasEst":[{"llego":"2026-11-26T15:40:00Z"}]}"""))
            .put("servicios/s2", JSONObject("""{"numero":"261126-002","placa":"AB123CD","cliente":"Distribuidora El Sol","origen":"Cúcuta","destino":"Barinas","estado":"programado","escolta":{"escId":"e1"}}"""))
            .put("servicios/s1/reportes/r1", JSONObject("""{"t":"2026-11-26T15:40:00Z","ubicacion":"Peaje La Parada","novedadTipo":"Parada autorizada (programada)","estado":"detenido"}"""))
            .put("propuestas/u1/items/p1", JSONObject("""{"t":"2026-11-26T15:40:00Z","numero":"261126-001","ubicacion":"Peaje La Parada","novedadTipo":"Parada autorizada (programada)","estado":"detenido","rev":"aprobado"}"""))
        return Estado(docs = d, enLinea = true, pendientes = 1, sesion = true)
    }
    private fun foto(nombre: String, contenido: @Composable () -> Unit) = captureRoboImage("build/capturas/$nombre.png") { TemaCampo { contenido() } }

    @Test fun inicio() { val e = estado(); foto("1_inicio") { PantallaInicio(e) {} } }
    @Test fun servicio() { val e = estado(); foto("2_servicio") { PantallaServicio(e, "s1", {}) {} } }
    @Test fun parada() { val e = estado(); foto("3_parada") { PantallaReporte(e, "s1", Modo.PARADA) {} } }
    @Test fun entrega() { val e = estado(); foto("4_entrega") { PantallaReporte(e, "s1", Modo.ENTREGA) {} } }
    @Config(qualifiers = "es-rES-w891dp-h411dp-land-xxhdpi") @Test fun firmaPantallaCompleta() {
        val t = androidx.compose.runtime.mutableStateListOf(listOf(androidx.compose.ui.geometry.Offset(.1f, .6f), androidx.compose.ui.geometry.Offset(.3f, .3f), androidx.compose.ui.geometry.Offset(.5f, .7f), androidx.compose.ui.geometry.Offset(.8f, .35f)))
        captureRoboImage("build/capturas/6_firma_horizontal.png") { TemaCampo { com.custodiapp.campo.ui.pantallas.FirmaPantallaCompleta(t) {} } }
        val png = com.custodiapp.campo.ui.pantallas.firmaPng(t); val bm = android.graphics.BitmapFactory.decodeByteArray(png, 0, png.size)
        org.junit.Assert.assertEquals(1440, bm.width); org.junit.Assert.assertEquals(600, bm.height)
    }
    @Test fun chat() { val e = estado(); foto("10_chat") { com.custodiapp.campo.ui.pantallas.PantallaChat(e) {} } }
    @Config(qualifiers = "es-rES-w411dp-h1600dp-xxhdpi") @Test fun servicioLargo() { val e = estado(); foto("11_servicio_completo") { PantallaServicio(e, "s1", {}) {} } }
    @Config(qualifiers = "+night") @Test fun inicioOscuro() { val e = estado(); foto("7_inicio_oscuro") { androidx.compose.material3.Surface(color = androidx.compose.material3.MaterialTheme.colorScheme.background) { PantallaInicio(e) {} } } }
    @Config(qualifiers = "+night") @Test fun ingresoOscuro() { estado(); Campo.almacen.token = ""; foto("8_ingreso_oscuro") { androidx.compose.material3.Surface(color = androidx.compose.material3.MaterialTheme.colorScheme.background) { com.custodiapp.campo.ui.pantallas.PantallaIngreso {} } } }
    @Config(qualifiers = "+night") @Test fun entregaOscuro() { val e = estado(); foto("9_entrega_oscuro") { androidx.compose.material3.Surface(color = androidx.compose.material3.MaterialTheme.colorScheme.background) { PantallaReporte(e, "s1", Modo.ENTREGA) {} } } }
    @Config(qualifiers = "+night") @Test fun servicioOscuro() { val e = estado(); foto("5_servicio_oscuro") { PantallaServicio(e, "s1", {}) {} } }
}
