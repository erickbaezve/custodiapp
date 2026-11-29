package com.custodiapp.campo

import com.custodiapp.campo.data.Servicio
import com.custodiapp.campo.data.personasGps
import com.custodiapp.campo.data.recorridoReportes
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
}
