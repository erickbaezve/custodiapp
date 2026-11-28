package com.custodiapp.campo

import com.custodiapp.campo.data.porAprobar
import com.custodiapp.campo.data.serviciosSala
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Test

/** 1.4.0: panel de la sala en la app: reportes por aprobar (el que más espera primero) y servicios por pestaña. */
class SalaTest {
    private val d = JSONObject()
        .put("servicios/a", JSONObject("""{"numero":"A","estado":"ruta","inicioRuta":"2026-11-28T08:00:00Z"}"""))
        .put("servicios/b", JSONObject("""{"numero":"B","estado":"cargue"}"""))
        .put("servicios/c", JSONObject("""{"numero":"C","estado":"programado"}"""))
        .put("servicios/d", JSONObject("""{"numero":"D","estado":"entregado","inicioRuta":"x"}"""))
        .put("servicios/a/reportes/r1", JSONObject("""{"t":"x"}"""))
        .put("propuestas/u1/items/p1", JSONObject("""{"servicioId":"b","t":"2026-11-28T10:00:00Z","rev":"pendiente"}"""))
        .put("propuestas/u2/items/p2", JSONObject("""{"servicioId":"a","t":"2026-11-28T09:00:00Z","rev":"pendiente"}"""))
        .put("propuestas/u2/items/p3", JSONObject("""{"servicioId":"a","t":"2026-11-28T07:00:00Z","rev":"aprobado"}"""))

    @Test fun porAprobarSoloPendientesElMasViejoPrimero() {
        assertEquals(listOf("propuestas/u2/items/p2", "propuestas/u1/items/p1"), porAprobar(d).map { it.first })
    }
    @Test fun pestanasDeServicios() {
        // en ruta: iniciados o en cargue, sin entregados ni programados; ambos tienen pendientes y se ordenan por número
        assertEquals(listOf("a", "b"), serviciosSala(d, "ruta").map { it.id })
        assertEquals(listOf("c"), serviciosSala(d, "programados").map { it.id })
    }
}
