package com.custodiapp.campo

import com.custodiapp.campo.data.Servicio
import com.custodiapp.campo.data.personasGps
import com.custodiapp.campo.data.recorridoReportes
import com.custodiapp.campo.data.limpiarRecorrido
import com.custodiapp.campo.data.completarServicio
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Test

/** 1.5.24: mapa estilo «Personas»: quién tiene ubicación (GPS en vivo o último reporte) y su recorrido. */
class MapaPersonasTest {
    private val docs = JSONObject()
        .put("servicios/a", JSONObject("""{"numero":"A1","estado":"ruta","origen":"X","destino":"Y","actualizado":"2026-11-28T10:00:00Z","escolta":{"nombre":"Ana","tel":"311"},"conductor":{"nombre":"Luis","tel":"300"},
            "gpsVivo":{"coords":"7.8,-72.4","t":"2026-11-28T11:00:00Z","quien":"Luis"}}"""))
        .put("servicios/b", JSONObject("""{"numero":"B1","estado":"ruta","origen":"X","destino":"Y","actualizado":"2026-11-28T09:00:00Z","coords":"7.1,-72.1","ubicacion":"Peaje","escolta":{"nombre":"Juan"}}"""))
        .put("servicios/c", JSONObject("""{"numero":"C1","estado":"ruta","origen":"X","destino":"Y"}"""))
        .put("servicios/d", JSONObject("""{"numero":"D1","estado":"entregado","coords":"1,1"}"""))
        .put("servicios/b/reportes/r2", JSONObject("""{"t":"2026-11-28T09:00:00Z","coords":"7.1,-72.1"}"""))
        .put("servicios/b/reportes/r1", JSONObject("""{"t":"2026-11-28T08:00:00Z","coords":"7.0,-72.0"}"""))

    @Test fun quienesTienenUbicacion() {
        val P = personasGps(docs)
        assertEquals(listOf("a", "b"), P.map { it.servicio.id }) // el sin ubicación y el entregado no salen; el más reciente primero
        assertEquals("Luis", P[0].nombre); assertEquals("chofer", P[0].rol); assertEquals("300", P[0].tel)
        assertEquals("Juan", P[1].nombre); assertEquals("custodio", P[1].rol); assertEquals("Peaje", P[1].ubicacion)
    }
    @Test fun recorridoDeLosReportes() {
        assertEquals(listOf(7.0 to -72.0, 7.1 to -72.1), recorridoReportes(docs, Servicio("b", docs.getJSONObject("servicios/b"))))
    }

    @Test fun recorridoSinGarabatos() {
        // un salto suelto lejos (GPS malo) y puntos repetidos del GPS parado se quitan; el inicio y el final quedan
        val P = listOf(7.0 to -72.0, 7.00001 to -72.00001, 7.5 to -71.0, 7.001 to -72.001, 7.01 to -72.01)
        assertEquals(listOf(7.0 to -72.0, 7.001 to -72.001, 7.01 to -72.01), limpiarRecorrido(P))
    }
    @Test fun paradasMarcadasEnElMapa() {
        val o = completarServicio(JSONObject(), JSONObject().put("origen", "A").put("destino", "B"), listOf("Peaje", "", "Km 5"), emptyList(), emptyList(), false, listOf("7.1,-72.1", "", "  "))
        val a = o.getJSONArray("paradasP"); assertEquals(2, a.length())
        assertEquals("7.1,-72.1", a.getJSONObject(0).getString("coords")); assertEquals("Km 5", a.getJSONObject(1).getString("n")); assertEquals("", a.getJSONObject(1).getString("coords"))
    }
}
