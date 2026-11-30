package com.custodiapp.campo

import androidx.test.core.app.ApplicationProvider
import androidx.test.ext.junit.runners.AndroidJUnit4
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.rutasUsadas
import com.custodiapp.campo.ui.pantallas.usuariosSala
import org.json.JSONArray
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.annotation.Config

/** 1.5.39 (pedido del dueño): Usuarios del coordinador, panel del operador según permisos y «Rutas usadas en servicios». */
@RunWith(AndroidJUnit4::class)
@Config(sdk = [36], application = android.app.Application::class)
class Sala1539Test {
    @Test fun usuariosDeLaSala() {
        val d = JSONObject().put("perfiles/a", JSONObject().put("rol", "admin").put("nombre", "Erick"))
            .put("perfiles/o", JSONObject().put("rol", "operador").put("nombre", "Ana")).put("perfiles/x", JSONObject().put("rol", "operador").put("nombre", "Beto").put("desactivado", "2026"))
            .put("perfiles/e", JSONObject().put("rol", "escolta").put("nombre", "Custodio"))
        val L = usuariosSala(d).map { it.first }
        assertEquals(listOf("a", "o", "x"), L) // sin custodios; los que no tienen acceso al final
    }
    @Test fun rutasUsadasConConteoYHabitual() {
        val d = JSONObject().put("catalogo/general", JSONObject().put("rutas", JSONArray().put(JSONObject().put("origen", "VRS").put("destino", "SAT"))))
            .put("servicios/1", JSONObject().put("origen", "CHN").put("destino", "VRS")).put("servicios/2", JSONObject().put("origen", "CHN").put("destino", "VRS"))
            .put("servicios/3", JSONObject().put("origen", "VRS").put("destino", "SAT")).put("servicios/4", JSONObject().put("origen", "A").put("destino", "B").put("ejemplo", true))
            .put("servicios/1/reportes/r", JSONObject().put("origen", "no").put("destino", "cuenta"))
        val R = rutasUsadas(d)
        assertEquals(2, R.size); assertEquals("CHN", R[0].optString("origen")); assertEquals(2, R[0].optInt("n"))
        assertFalse(R[0].optBoolean("habitual")); assertTrue(R[1].optBoolean("habitual"))
    }
    @Test fun permisosDelOperador() {
        Campo.iniciar(ApplicationProvider.getApplicationContext()); val a = Campo.almacen
        a.uid = "op1"; a.rol = "operador"
        a.guardarDocs(JSONObject().put("perfiles/op1", JSONObject().put("rol", "operador").put("permisos", JSONObject().put("aprobar", false).put("crearSrv", true))))
        assertFalse(Campo.puede("aprobar")); assertTrue(Campo.puede("crearSrv")); assertTrue(Campo.puede("flota")) // sin marcar = permitido (como la web)
        a.rol = "admin"; assertTrue(Campo.puede("aprobar")); a.rol = "visitante"; assertFalse(Campo.puede("crearSrv"))
    }
}
