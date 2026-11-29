package com.custodiapp.campo.auditoria
import androidx.compose.foundation.layout.padding

import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.SnackbarHostState
import androidx.compose.material3.Surface
import androidx.compose.runtime.Composable
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.test.core.app.ApplicationProvider
import androidx.test.ext.junit.runners.AndroidJUnit4
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.Estado
import com.custodiapp.campo.data.Servicio
import com.custodiapp.campo.ui.pantallas.*
import com.custodiapp.campo.ui.theme.TemaCampo
import com.github.takahirom.roborazzi.ExperimentalRoborazziApi
import com.github.takahirom.roborazzi.captureScreenRoboImage
import org.json.JSONObject
import org.junit.Rule
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.annotation.Config
import org.robolectric.annotation.GraphicsMode

/**
 * Auditoría visual: captura todas las pantallas de la app con datos realistas, en claro y oscuro (build/auditoria/<tema>/).
 * Ventanas emergentes incluidas (captureScreenRoboImage captura todas las ventanas).
 */
abstract class AuditoriaBase(private val tema: String) {
    @get:Rule val regla = createComposeRule()

    companion object {
        fun datos(): JSONObject {
            val d = JSONObject()
            fun p(k: String, j: String) { d.put(k, JSONObject(j)) }
            p("config/general", """{"marca":{"nombre":"Custodias del Llano","tel":"+584120000000"},"frecuencia":30,"destinatarios":[{"correo":"logistica@aceites.com","nombre":"Logística Aceites","auto":true,"clientes":["Aceites del Valle"]},{"correo":"ops@elsol.com","nombre":"Operaciones El Sol","auto":false}]}""")
            p("catalogo/general", """{"clientes":[{"nombre":"Aceites del Valle","abrev":"ADV","ciudad":"Valencia","tel":"0241-5550000"},{"nombre":"Distribuidora El Sol C.A.","abrev":"DES"}],
                "rutas":[{"origen":"Villa Del Rosario (Norte de Santander)","destino":"San Antonio del Táchira","km":"18","horas":"1"},{"origen":"Barcelona","destino":"La Asunción","km":"120","horas":"4"}],
                "ciudades":[{"nombre":"Villa Del Rosario","estado":"Norte de Santander","coords":"7.833,-72.474"},{"nombre":"San Antonio del Táchira","estado":"Táchira","coords":"7.814,-72.443"}],
                "puntos":[{"id":"p1","nombre":"Peaje La Parada","tipo":"peaje","coords":"7.83,-72.46","via":"Troncal 1","km":"12"},{"id":"p2","nombre":"Zona Puente","tipo":"riesgo","coords":"7.82,-72.45","radio":500}]}""")
            p("escoltas/e1", """{"nombre":"Billy Loaiza Ceballos","cedula":"V-12345678","tel":"+584140000001","vehiculo":"XTZ15E","tipoVeh":"moto","armado":true}""")
            p("escoltas/e2", """{"nombre":"Ana Pérez","cedula":"V-22333444","tel":"+584140000002","vehiculo":"AB12CD","tipoVeh":"carro"}""")
            p("conductores/c1", """{"nombre":"Jesús Morales","cedula":"V-15555666","tel":"+584140000003"}""")
            p("conductores/c2", """{"nombre":"Luis Rondón","cedula":"V-16666777","tel":"+584140000004"}""")
            p("camiones/k1", """{"placa":"AC102BG","marca":"Mack Granite"}""")
            val base = """"cliente":"Aceites del Valle","origen":"Villa Del Rosario (Norte de Santander)","destino":"San Antonio del Táchira","escolta":{"escId":"e1","nombre":"Billy Loaiza Ceballos","tel":"+584140000001","vehiculo":"XTZ15E","tipoVeh":"moto","armado":true},"conductor":{"conId":"c1","nombre":"Jesús Morales","tel":"+584140000003"},"placa":"AC102BG","marca":"Mack Granite","carga":"Aceite vegetal","tokenPublico":"tok""""
            p("servicios/s1", """{"numero":"ADV-261128-002",BASE1,"estado":"ruta","inicioRuta":"2026-11-28T08:10:00Z","salidaProg":"2026-11-28T08:00","precintos":["P-70013","P-70014"],"ubicacion":"Autopista Internacional, Villa Antigua","coords":"7.838,-72.476","actualizado":"2026-11-28T10:00:00Z",
                "gpsVivo":{"coords":"7.8381,-72.4759","t":"2026-11-28T10:20:00Z","quien":"Billy Loaiza Ceballos"},"paradasP":[{"n":"Peaje La Parada","coords":"7.83,-72.46"},{"n":"Puente Simón Bolívar","coords":"7.82,-72.45"}],"paradasEst":[{"llego":"2026-11-28T09:00:00Z","salio":"2026-11-28T09:20:00Z"}],
                "manifiesto":[{"desc":"Cajas de aceite 1 L","cant":240,"unidad":"cajas","peso":1500}],"origenCoords":"7.833,-72.474","destCoords":"7.814,-72.443","contactoVisitante":true,"correos":[{"correo":"logistica@aceites.com","nombre":"Logística Aceites","activo":true}]}""".replace("BASE1", base))
            p("servicios/s2", """{"numero":"DES-261129-001","cliente":"Distribuidora El Sol C.A.","origen":"Barcelona","destino":"La Asunción","estado":"programado","salidaProg":"2026-11-29T06:30","precintos":["P-80001"],"escolta":{"escId":"e2","nombre":"Ana Pérez"},"conductor":{"conId":"c2","nombre":"Luis Rondón"},"placa":"XY000ZT"}""")
            p("servicios/s3", """{"numero":"ADV-261127-004",BASE1,"estado":"detenido","inicioRuta":"2026-11-28T07:00:00Z","ubicacion":"Peaje La Parada","coords":"7.83,-72.46","actualizado":"2026-11-28T08:40:00Z","precintos":["P-70020"]}""".replace("BASE1", base))
            p("servicios/s4", """{"numero":"ADV-261127-005",BASE1,"estado":"novedad","inicioRuta":"2026-11-28T07:30:00Z","ubicacion":"Zona Puente","coords":"7.82,-72.45","actualizado":"2026-11-28T09:55:00Z","precintos":["P-70021"]}""".replace("BASE1", base))
            p("servicios/s5", """{"numero":"ADV-261126-001",BASE1,"estado":"entregado","entregadoEn":"2026-11-26T15:00:00Z","actualizado":"2026-11-26T15:00:00Z","precintos":["P-70001"]}""".replace("BASE1", base))
            p("servicios/s6", """{"numero":"DES-261128-003","cliente":"Distribuidora El Sol C.A.","origen":"Barcelona","destino":"La Asunción","estado":"cargue","inicioRuta":"","salidaProg":"2026-11-28T11:00","precintos":["P-80002"],"conductor":{"conId":"c2","nombre":"Luis Rondón"},"placa":"XY000ZT"}""")
            p("servicios/s1/reportes/r1", """{"t":"2026-11-28T08:10:00Z","ubicacion":"Villa Del Rosario","novedadTipo":"Inicio de ruta","estado":"ruta","coords":"7.833,-72.474","porNombre":"Billy Loaiza Ceballos"}""")
            p("servicios/s1/reportes/r2", """{"t":"2026-11-28T09:00:00Z","ubicacion":"Peaje La Parada","novedadTipo":"Llegada a parada","estado":"detenido","coords":"7.83,-72.46","porNombre":"Billy Loaiza Ceballos"}""")
            p("servicios/s1/reportes/r3", """{"t":"2026-11-28T10:00:00Z","ubicacion":"Autopista Internacional","novedadTipo":"Sin novedad","estado":"ruta","coords":"7.838,-72.476","porNombre":"Billy Loaiza Ceballos"}""")
            p("perfiles/u9", """{"nombre":"Billy Loaiza Ceballos","escoltaId":"e1"}""")
            p("propuestas/u9/items/p1", """{"servicioId":"s1","numero":"ADV-261128-002","t":"2026-11-28T10:15:00Z","rev":"pendiente","ubicacion":"Km 12 Autopista","estado":"ruta","novedadTipo":"Sin novedad","porNombre":"Billy Loaiza Ceballos","coords":"7.84,-72.47"}""")
            p("chats/e1", """{"nombre":"Billy Loaiza Ceballos","ultimo":"2026-11-28T10:05:00Z","ultimoTexto":"Vamos por el peaje, todo bien","noLeidoSala":2}""")
            p("chats/e1/msgs/m1", """{"t":"2026-11-28T09:58:00Z","de":"sala","nombre":"Laura","texto":"¿Cómo va el servicio?"}""")
            p("chats/e1/msgs/m2", """{"t":"2026-11-28T10:05:00Z","de":"escolta","nombre":"Billy","texto":"Vamos por el peaje, todo bien"}""")
            p("solicitudes/q1", """{"uid":"v1","nombre":"Visitante Ejemplo","cliente":"Aceites del Valle","origen":"Valencia","destino":"Maracay","fecha":"2026-12-01","carga":"Aceite","camiones":2,"estado":"pendiente","t":"2026-11-28T09:00:00Z"}""")
            p("minutas/m1", """{"uid":"op1","nombre":"Laura Operadora","tipo":"inicio","t":"2026-11-28T06:00:00Z","campos":{"novedades":"Sin novedad al recibir el turno"}}""")
            return d
        }
    }
    private fun estado() = Estado(docs = datos(), enLinea = true, pendientes = 0, sesion = true)
    private fun rol(r: String, n: String) { com.custodiapp.campo.ui.Movimiento.continuo = false; com.custodiapp.campo.data.Pref.zona = java.time.ZoneId.of("America/Caracas")
        Campo.iniciar(ApplicationProvider.getApplicationContext()); Campo.almacen.rol = r; Campo.almacen.nombre = n; Campo.almacen.uid = "op1"; Campo.almacen.servidor = "https://demo.custodiapp.com" }
    @OptIn(ExperimentalRoborazziApi::class)
    private fun foto(nombre: String, c: @Composable () -> Unit) {
        regla.setContent { TemaCampo { Surface(color = MaterialTheme.colorScheme.background) { c() } } }
        regla.waitForIdle(); captureScreenRoboImage("build/auditoria/$tema/$nombre.png")
    }
    private val e get() = estado()

    @Test fun a01_sala_tarjetas() { rol("admin", "Erick Baez"); com.custodiapp.campo.data.Pref.ponerVista("tarjetas"); val x = e; foto("01_sala_tarjetas") { PantallaSala(x, {}) {} } }
    @Test fun a02_sala_lista() { rol("admin", "Erick Baez"); com.custodiapp.campo.data.Pref.ponerVista("lista"); val x = e; foto("02_sala_lista") { PantallaSala(x, {}) {} } }
    @Test fun a03_sala_compacta() { rol("admin", "Erick Baez"); com.custodiapp.campo.data.Pref.ponerVista("compacta"); val x = e; foto("03_sala_compacta") { PantallaSala(x, {}) {} } }
    @Test fun a04_sala_aprobar() { rol("operador", "Laura Operadora"); val x = e; foto("04_sala_aprobar") { PantallaSala(x, {}, seccion0 = "aprobar") {} } }
    @Test fun a05_sala_chat() { rol("operador", "Laura Operadora"); val x = e; foto("05_sala_chat") { PantallaSala(x, {}, seccion0 = "chat") {} } }
    @Test fun a06_sala_menu() { rol("admin", "Erick Baez"); val x = e; foto("06_sala_menu") { PantallaSala(x, {}, cajonAbierto = true) {} } }
    @Config(qualifiers = "+h2000dp") @Test fun a07_servicio_sala() { rol("admin", "Erick Baez"); val x = e; foto("07_servicio_sala") { PantallaServicioSala(x, "s1", {}, {}) {} } }
    @Config(qualifiers = "+h1400dp") @Test fun a08_servicio_entregado() { rol("admin", "Erick Baez"); val x = e; foto("08_servicio_entregado") { PantallaServicioSala(x, "s5", {}, {}) {} } }
    @Config(qualifiers = "+h2200dp") @Test fun a09_nuevo_servicio() { rol("admin", "Erick Baez"); val x = e; foto("09_nuevo_servicio") { DialogoNuevoServicio(x, SnackbarHostState()) {} } }
    @Config(qualifiers = "+h2200dp") @Test fun a10_editar_servicio() { rol("admin", "Erick Baez"); val x = e; foto("10_editar_servicio") { DialogoNuevoServicio(x, SnackbarHostState(), Servicio("s1", x.docs.getJSONObject("servicios/s1"))) {} } }
    @Config(qualifiers = "+h1500dp") @Test fun a11_reporte_sala() { rol("operador", "Laura Operadora"); val x = e; foto("11_reporte_sala") { FormReporteSala(Servicio("s1", x.docs.getJSONObject("servicios/s1")), SnackbarHostState()) {} } }
    @Test fun a12_elegir_reporte() { rol("operador", "Laura Operadora"); val x = e; foto("12_elegir_reporte") { DialogoElegirReporte(x, {}) {} } }
    @Test fun a13_etiquetas() { rol("admin", "Erick Baez"); val x = e; foto("13_etiquetas") { DialogoEtiquetas(x, Servicio("s1", x.docs.getJSONObject("servicios/s1"))) {} } }
    @Test fun a14_rutas() { rol("operador", "Laura Operadora"); val x = e; foto("14_rutas") { PantallaCatalogo(x, "rutas") {} } }
    @Test fun a15_puntos() { rol("operador", "Laura Operadora"); val x = e; foto("15_puntos") { PantallaCatalogo(x, "puntos") {} } }
    @Test fun a16_clientes() { rol("admin", "Erick Baez"); val x = e; foto("16_clientes") { PantallaCatalogo(x, "clientes") {} } }
    @Test fun a17_registros() { rol("admin", "Erick Baez"); val x = e; foto("17_registros_custodios") { PantallaRegistros(x, "custodios", {}) {} } }
    @Test fun a18_solicitudes() { rol("admin", "Erick Baez"); val x = e; foto("18_solicitudes") { PantallaSolicitudes(x, SnackbarHostState()) {} } }
    @Test fun a19_minutas() { rol("admin", "Erick Baez"); val x = e; foto("19_minutas") { PantallaMinutas(x) {} } }
    @Test fun a20_minuta() { rol("operador", "Laura Operadora"); val x = e; foto("20_minuta_turno") { DialogoMinuta(x, SnackbarHostState()) {} } }
    @Test fun a21_perfil() { rol("admin", "Erick Baez"); val x = e; foto("21_mi_perfil") { DialogoMiPerfil(x, SnackbarHostState()) {} } }
    @Test fun a22_chat_sala() { rol("operador", "Laura Operadora"); val x = e; foto("22_chat_custodio") { PantallaChatSala(x, "e1", {}) } }
    @Test fun a23_historial() { rol("operador", "Laura Operadora"); val x = e; foto("23_historial") { PantallaHistorial(x, "s1") {} } }
    @Test fun a24_visitante() { rol("visitante", "Visitante Ejemplo"); com.custodiapp.campo.data.Pref.ponerVista("lista"); val x = e; foto("24_visitante") { PantallaSala(x, {}) {} } }
    @Config(qualifiers = "+h1500dp") @Test fun a25_visitante_servicio() { rol("visitante", "Visitante Ejemplo"); val x = e; foto("25_visitante_servicio") { PantallaServicioSala(x, "s1", {}, {}) {} } }
    @Test fun a26_solicitar() { rol("visitante", "Visitante Ejemplo"); val x = e; foto("26_solicitar") { DialogoSolicitar(x, SnackbarHostState()) {} } }
    // custodio y chofer (perfil u9 = custodio e1)
    private fun custodio() { rol("", "Billy Loaiza Ceballos"); Campo.almacen.uid = "u9" }
    @Test fun b01_custodio_inicio() { custodio(); com.custodiapp.campo.data.Pref.ponerVista("tarjetas"); val x = e; foto("31_custodio_inicio") { PantallaInicio(x) {} } }
    @Test fun b02_custodio_lista() { custodio(); com.custodiapp.campo.data.Pref.ponerVista("lista"); val x = e; foto("32_custodio_lista") { PantallaInicio(x) {} } }
    @Test fun b03_custodio_menu() { custodio(); val x = e; foto("33_custodio_menu") { PantallaInicio(x, menuAbierto = true) {} } }
    @Test fun b04_custodio_fab() { custodio(); val x = e; foto("34_custodio_menu_reporte") { PantallaInicio(x, fabAbierto = true) {} } }
    @Config(qualifiers = "+h2000dp") @Test fun b05_custodio_servicio() { custodio(); val x = e; foto("35_custodio_servicio") { PantallaServicio(x, "s1", {}) {} } }
    @Config(qualifiers = "+h1800dp") @Test fun b06_reporte() { custodio(); val x = e; foto("36_custodio_reporte") { PantallaReporte(x, "s1", Modo.REPORTE) {} } }
    @Config(qualifiers = "+h1800dp") @Test fun b07_parada() { custodio(); val x = e; foto("37_custodio_parada") { PantallaReporte(x, "s1", Modo.PARADA) {} } }
    @Config(qualifiers = "+h2000dp") @Test fun b08_entrega() { custodio(); val x = e; foto("38_custodio_entrega") { PantallaReporte(x, "s1", Modo.ENTREGA) {} } }
    @Test fun b09_chat() { custodio(); val x = e; foto("39_custodio_chat") { PantallaChat(x) {} } }
    @Test fun b10_historial() { custodio(); val x = e; foto("40_custodio_historial") { PantallaHistorial(x, "s1") {} } }
    // tableta (10")
    @Config(qualifiers = "+w800dp-h1280dp") @Test fun c01_tableta_sala() { rol("admin", "Erick Baez"); com.custodiapp.campo.data.Pref.ponerVista("tarjetas"); val x = e; foto("41_tableta_sala") { PantallaSala(x, {}) {} } }
    @Config(qualifiers = "+w800dp-h1280dp") @Test fun c02_tableta_servicio() { rol("admin", "Erick Baez"); val x = e; foto("42_tableta_servicio") { PantallaServicioSala(x, "s1", {}, {}) {} } }
    @Config(qualifiers = "+w800dp-h1280dp") @Test fun c03_tableta_custodio() { custodio(); val x = e; foto("43_tableta_custodio") { PantallaInicio(x) {} } }
    @Test fun a28_codigo() { rol("", ""); foto("28_ingreso_codigo") { androidx.compose.foundation.layout.Box(androidx.compose.ui.Modifier.padding(androidx.compose.ui.unit.Dp(20f))) { com.custodiapp.campo.ui.pantallas.CampoCodigo("123", {}, 0) {} } } }
    @Test fun b11_entregados_compacta() { custodio(); com.custodiapp.campo.data.Pref.ponerVista("compacta"); val x = e; foto("44_custodio_entregados_compacta") { PantallaInicio(x, pestana0 = 2) {} } }
    @Test fun b12_entregados_lista() { custodio(); com.custodiapp.campo.data.Pref.ponerVista("lista"); val x = e; foto("45_custodio_entregados_lista") { PantallaInicio(x, pestana0 = 2) {} } }
    @Test fun a27_ingreso() { rol("", ""); Campo.almacen.token = ""; foto("27_ingreso") { PantallaIngreso {} } }
}

@RunWith(AndroidJUnit4::class) @GraphicsMode(GraphicsMode.Mode.NATIVE)
@Config(sdk = [36], qualifiers = "es-rES-w411dp-h891dp-xxhdpi", application = android.app.Application::class)
class AuditoriaClaro : AuditoriaBase("claro")

@RunWith(AndroidJUnit4::class) @GraphicsMode(GraphicsMode.Mode.NATIVE)
@Config(sdk = [36], qualifiers = "es-rES-w411dp-h891dp-night-xxhdpi", application = android.app.Application::class)
class AuditoriaOscuro : AuditoriaBase("oscuro")
