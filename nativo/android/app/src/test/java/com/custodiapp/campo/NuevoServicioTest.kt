package com.custodiapp.campo

import com.custodiapp.campo.data.Servicio
import com.custodiapp.campo.data.armarServicio
import com.custodiapp.campo.data.ubicacionPersona
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

/** 1.5.4: la sala crea servicios programados y toma la ubicación del custodio o del chofer desde sus reportes. */
class NuevoServicioTest {
    private val docs = JSONObject()
        .put("camiones/k1", JSONObject("""{"placa":"AC102BG","marca":"Freightliner"}"""))
        .put("escoltas/e1", JSONObject("""{"nombre":"Juan","cedula":"1","tel":"311","vehiculo":"XTZ","tipoVeh":"moto","armado":true}"""))
        .put("conductores/c1", JSONObject("""{"nombre":"Pedro","cedula":"2"}"""))
        .put("perfiles/u1", JSONObject("""{"escoltaId":"e1"}"""))
        .put("propuestas/u1/items/p1", JSONObject("""{"servicioId":"s1","coords":"7.1,-72.1","ubicacion":"Peaje","t":"2026-11-28T10:00:00Z"}"""))
        .put("propuestas/u1/items/p2", JSONObject("""{"servicioId":"s1","coords":"7.2,-72.2","ubicacion":"Pamplona","t":"2026-11-28T11:00:00Z"}"""))

    @Test fun armaServicioProgramado() {
        val o = armarServicio(docs, "G1", "Cliente", "Cúcuta", "Bogotá", "2026-11-29T08:00", "P1, P2", "k1", "e1", "c1", "Café", "", "t", "tok")
        assertEquals("programado", o.optString("estado")); assertEquals("AC102BG", o.optString("placa"))
        assertEquals("e1", o.optJSONObject("escolta")!!.optString("escId")); assertEquals("c1", o.optJSONObject("conductor")!!.optString("conId"))
        assertEquals(2, o.optJSONArray("precintos")!!.length()); assertEquals("tok", o.optString("tokenPublico"))
        assertTrue(armarServicio(docs, "", "C", "A", "B", "", "", null, null, null, "", "", "t", "x").optBoolean("sinEscolta"))
    }

    @Test fun ubicacionDelCustodio() {
        val s = Servicio("s1", JSONObject("""{"escolta":{"nombre":"Juan","escId":"e1"},"conductor":{"nombre":"Pedro","conId":"c1"}}"""))
        assertEquals("Pamplona", ubicacionPersona(docs, s, "escolta")!!.first)
        assertNull(ubicacionPersona(docs, s, "conductor"))
    }

    @Test fun entregadosDelMasReciente() {
        val d = JSONObject().put("servicios/a", JSONObject("""{"estado":"entregado","entregadoEn":"2026-11-27T10:00:00Z"}"""))
            .put("servicios/b", JSONObject("""{"estado":"entregado","entregadoEn":"2026-11-28T10:00:00Z"}""")).put("servicios/c", JSONObject("""{"estado":"ruta","inicioRuta":"x"}"""))
        assertEquals(listOf("b", "a"), com.custodiapp.campo.data.serviciosSala(d, "entregados").map { it.id })
    }
}
