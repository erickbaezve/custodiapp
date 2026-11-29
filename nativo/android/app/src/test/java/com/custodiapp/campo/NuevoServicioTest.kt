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

    @Test fun guiaAutomaticaYCatalogos() {
        val d = JSONObject().put("catalogo/general", JSONObject("""{"clientes":[{"nombre":"Aceites del Valle C.A."},{"nombre":"Polar","abrev":"POL"}],
            "rutas":[{"origen":"Cúcuta (Norte de Santander)","destino":"Bogotá"}],"ciudades":[{"nombre":"Cúcuta","estado":"Norte de Santander","coords":"7.89,-72.5"}]}"""))
            .put("servicios/x", JSONObject("""{"numero":"ADV-261128-004","precintos":["P9"]}"""))
        val hoy = java.time.LocalDate.of(2026, 11, 28)
        assertEquals("ADV", com.custodiapp.campo.data.abrevCliente(d, "Aceites del Valle C.A."))
        assertEquals("POL-261128-005", com.custodiapp.campo.data.nuevaGuia(d, "Polar", hoy))
        assertEquals(listOf("Aceites del Valle C.A.", "Polar"), com.custodiapp.campo.data.clientesCat(d))
        assertTrue("Cúcuta (Norte de Santander)" in com.custodiapp.campo.data.ciudadesCat(d))
        assertEquals("guia:adv-261128-004", com.custodiapp.campo.data.validarServicio(d, "adv-261128-004", emptyList()))
        assertEquals("precinto:p9:ADV-261128-004", com.custodiapp.campo.data.validarServicio(d, "N1", listOf("p9")))
        val o = com.custodiapp.campo.data.completarServicio(d, armarServicio(d, "n1", "Polar", "Cúcuta (Norte de Santander)", "Bogotá", "", "A1", null, null, null, "", "", "t", "k"),
            listOf("Peaje", ""), listOf(com.custodiapp.campo.data.ItemManifiesto("Café", "10", "sacos", "500"), com.custodiapp.campo.data.ItemManifiesto("", "", "", "")), listOf("f1"), false)
        assertEquals("7.89,-72.5", o.optString("origenCoords")); assertEquals(1, o.optJSONArray("paradasP")!!.length()); assertEquals(1, o.optJSONArray("manifiesto")!!.length())
        assertEquals("N1", o.optString("numero")); assertEquals("f1", o.optJSONArray("fotosSoporte")!!.getString(0))
    }

    @Test fun sinReportarYMinutas() {
        val ahora = java.time.Instant.parse("2026-11-29T12:00:00Z")
        val d = JSONObject().put("servicios/a", JSONObject("""{"estado":"ruta","inicioRuta":"2026-11-29T09:00:00Z","ultimoRep":"2026-11-29T10:30:00Z"}"""))
            .put("servicios/b", JSONObject("""{"estado":"ruta","inicioRuta":"2026-11-29T11:30:00Z","ultimoRep":"2026-11-29T11:30:00Z"}"""))
            .put("servicios/c", JSONObject("""{"estado":"programado"}"""))
            .put("minutas/m1", JSONObject("""{"t":"2026-11-29T08:00:00Z","tipo":"inicio"}""")).put("minutas/m2", JSONObject("""{"t":"2026-11-29T18:00:00Z","tipo":"entrega"}"""))
            .put("turno/actual", JSONObject("""{"uid":"op1"}"""))
        val sr = com.custodiapp.campo.data.sinReportar(d, 60, ahora)
        assertEquals(listOf("a"), sr.map { it.first.id }); assertEquals(90L, sr[0].second)
        assertEquals(listOf("m2", "m1"), com.custodiapp.campo.data.minutas(d).map { it.first })
        assertTrue(com.custodiapp.campo.data.enTurno(d, "op1")); assertTrue(!com.custodiapp.campo.data.enTurno(d, "op2"))
    }

    @Test fun chatDeCoordinacion() {
        val d = JSONObject().put("perfiles/adm1", JSONObject("""{"rol":"admin"}""")).put("perfiles/op1", JSONObject("""{"rol":"operador","nombre":"Laura"}"""))
            .put("chatsadm/op1__adm1", JSONObject("""{"nombre":"Laura","adminNombre":"Erick","ultimo":"2026-11-29T10:00:00Z","noLeidoAdm":2,"noLeidoOp":0}"""))
            .put("chatsadm/op1__adm2", JSONObject("""{"nombre":"Laura","adminNombre":"Otro","ultimo":"2026-11-29T09:00:00Z"}"""))
            .put("chatsadm/op1__adm1/msgs/m1", JSONObject("""{"t":"2026-11-29T10:00:00Z","de":"op","texto":"Hola"}"""))
        assertEquals(listOf("op1__adm1"), com.custodiapp.campo.data.hilosAdm(d, "adm1", true).map { it.clave })
        assertEquals(2, com.custodiapp.campo.data.hilosAdm(d, "adm1", true)[0].noLeido)
        assertEquals(setOf("op1__adm1", "op1__adm2"), com.custodiapp.campo.data.hilosAdm(d, "op1", false).map { it.clave }.toSet())
        assertEquals(listOf("op1" to "Laura"), com.custodiapp.campo.data.operadores(d))
        assertTrue(!com.custodiapp.campo.data.mensajesAdm(d, "op1__adm1")[0].deSala)
    }
}
