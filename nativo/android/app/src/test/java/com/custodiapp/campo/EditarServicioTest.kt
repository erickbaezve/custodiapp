package com.custodiapp.campo

import androidx.compose.material3.SnackbarHostState
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithText
import androidx.test.core.app.ApplicationProvider
import androidx.test.ext.junit.runners.AndroidJUnit4
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.Estado
import com.custodiapp.campo.data.Servicio
import com.custodiapp.campo.ui.theme.TemaCampo
import org.json.JSONObject
import org.junit.Rule
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.annotation.Config
import org.robolectric.annotation.GraphicsMode

/** 1.5.24: «Editar servicio» cerraba la app. Abre el formulario con un servicio completo (como el de la web) y lo recorre. */
@RunWith(AndroidJUnit4::class)
@GraphicsMode(GraphicsMode.Mode.NATIVE)
@Config(sdk = [36], qualifiers = "es-rES-w411dp-h891dp-xxhdpi", application = android.app.Application::class)
class EditarServicioTest {
    @get:Rule val regla = createComposeRule()
    @Test fun abrirEditar() {
        Campo.iniciar(ApplicationProvider.getApplicationContext()); Campo.almacen.rol = "admin"
        val sv = JSONObject("""{"numero":"EJEMPLO-01","cliente":"Empresa Ejemplo C.A.","origen":"Caracas","destino":"Barcelona","estado":"ruta","salidaProg":"2026-11-28T08:00","ventHasta":"2026-11-29T18:00",
            "precintos":["EJ-0001","EJ-0002"],"frecuencia":"30","convoy":"","peso":1500,"bultos":"","hazmat":false,"frio":true,"tMin":2,"tMax":"8","origenCoords":"10.48,-66.90","destCoords":"10.13,-64.68","destExacto":true,
            "escolta":{"escId":"e1","nombre":"Ana"},"conductor":{"conId":"c1","nombre":"Luis"},"escolta2":[],"conductor2":{},"paradasP":[{"n":"Peaje","min":"","coords":""}],"manifiesto":[{"desc":"Cajas","cant":10,"unidad":"u","peso":null}],
            "fotosSoporte":[],"correos":[{"correo":"a@x.com","activo":true}],"camionId":"k1"}""")
        val docs = JSONObject().put("servicios/s1", sv).put("escoltas/e1", JSONObject("""{"nombre":"Ana","cedula":"1"}""")).put("conductores/c1", JSONObject("""{"nombre":"Luis","cedula":"2"}"""))
            .put("camiones/k1", JSONObject("""{"placa":"AB123CD"}""")).put("config/general", JSONObject("""{"frecuencia":30}"""))
        val e = Estado(docs = docs, enLinea = true, pendientes = 0, sesion = true)
        regla.setContent { TemaCampo { com.custodiapp.campo.ui.pantallas.DialogoNuevoServicio(e, SnackbarHostState(), Servicio("s1", sv)) {} } }
        regla.waitForIdle()
        regla.onNodeWithText("EJEMPLO-01").assertExists()
    }
}
