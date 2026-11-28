package com.custodiapp.campo

import com.custodiapp.campo.data.Borrador
import com.custodiapp.campo.data.NOVEDADES
import com.custodiapp.campo.data.NOV_LLEGA
import com.custodiapp.campo.data.NOV_SALE
import com.custodiapp.campo.data.Servicio
import com.custodiapp.campo.data.armarPropuesta
import com.custodiapp.campo.data.estadoDe
import com.custodiapp.campo.data.misServicios
import com.custodiapp.campo.data.paradaOpciones
import com.custodiapp.campo.data.paradaProx
import com.custodiapp.campo.data.validar
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

/** Reglas del custodio y del chofer iguales a las de la app web (app/rastreo.html). */
class ModeloTest {
    private fun docs() = JSONObject()
        .put("servicios/s1", JSONObject("""{"numero":"G-1","placa":"ABC","estado":"ruta","inicioRuta":"2026-11-26T10:00:00Z","escolta":{"escId":"e1","nombre":"Ana"},"conductor":{"conId":"c9","nombre":"Luis"},
            "paradasP":[{"nombre":"Peaje"},{"nombre":"Bomba"}],"paradasEst":[{"llego":"2026-11-26T11:00:00Z"}]}"""))
        .put("servicios/s2", JSONObject("""{"numero":"G-2","estado":"entregado","escolta":{"escId":"e1"}}"""))
        .put("servicios/s3", JSONObject("""{"numero":"G-3","estado":"programado","escolta2":{"cedula":"V-12.345.678"}}"""))
        .put("servicios/s4", JSONObject("""{"numero":"G-4","estado":"ruta","conductor":{"conId":"e1"}}"""))
        .put("servicios/s1/reportes/r1", JSONObject("""{"t":"x"}"""))

    @Test fun misServiciosPorIdYCedulaSinEntregados() {
        val L = misServicios(docs(), JSONObject("""{"escoltaId":"e1","documento":"12345678"}"""))
        assertEquals(listOf("s1", "s3"), L.map { it.id }) // s2 entregado; s4 es de chofer y la persona no es chofer
        val ch = misServicios(docs(), JSONObject("""{"escoltaId":"e1","chofer":true}""")).map { it.id }
        assertTrue("el chofer ve los servicios donde maneja", "s4" in ch)
        assertEquals(3, misServicios(docs(), JSONObject("""{"escoltaId":"e1","documento":"12345678"}"""), todos = true).size)
    }

    @Test fun paradasComoLaWeb() {
        val s = Servicio("s1", docs().getJSONObject("servicios/s1"))
        assertEquals(0 to "salio", paradaProx(s)) // llegó al peaje y no salió: toca «Reanudar marcha»
        val o = paradaOpciones(s)
        assertEquals(listOf("salio|0", "llego|1", "llego|-1"), o.map { it.valor })
    }

    @Test fun novedadesYEstados() {
        assertEquals(51, NOVEDADES.sumOf { it.items.size }) // 1.4.0: +5 «Antes de salir»
        assertEquals("detenido", estadoDe(NOV_LLEGA)); assertEquals("ruta", estadoDe(NOV_SALE)); assertEquals("entregado", estadoDe("Llegada a destino"))
        NOVEDADES.flatMap { it.items }.forEach { assertTrue(it.en.isNotBlank() && it.pt.isNotBlank()) }
    }

    @Test fun validacionIgualALaWeb() {
        assertEquals("err_ubicacion", validar(Borrador(), false))
        assertEquals("err_novedad", validar(Borrador(ubicacion = "Peaje"), false))
        assertEquals("err_otra", validar(Borrador(ubicacion = "Peaje", novedadTipo = "Otra novedad"), false))
        assertNull(validar(Borrador(ubicacion = "Peaje", novedadTipo = "Sin novedad"), false))
        assertEquals("err_recibe", validar(Borrador(ubicacion = "Bodega"), true))
        assertEquals("err_firma", validar(Borrador(ubicacion = "Bodega", recibeNombre = "Mario", recibeDoc = "123"), true))
        assertNull(validar(Borrador(ubicacion = "Bodega", recibeNombre = "Mario", recibeDoc = "123", firma = "f".repeat(32)), true))
    }

    @Test fun propuestaConLosMismosCamposQueLaWeb() {
        val s = Servicio("s1", docs().getJSONObject("servicios/s1"))
        val b = Borrador(ubicacion = " Peaje ", coords = "7.1,-72.2", novedadTipo = NOV_SALE, fotos = mutableListOf("a".repeat(32)), vel = 54, precintosNuevos = "ab1, cd2")
        b.parada = paradaOpciones(s).first()
        val p = armarPropuesta(s, b, false, "u1", "Ana", "2026-11-26T12:00:00.000Z")
        assertEquals("pendiente", p.getString("rev")); assertEquals("ruta", p.getString("estado")); assertEquals("Peaje", p.getString("ubicacion"))
        assertEquals("app", p.getString("fuenteGps")); assertEquals(54, p.getInt("vel"))
        p.getJSONObject("parada").let { assertEquals(0, it.getInt("i")); assertEquals("salio", it.getString("a")); assertEquals("Peaje", it.getString("n")) }
        assertEquals(listOf("AB1", "CD2"), (0 until 2).map { p.getJSONArray("precintosNuevos").getString(it) })
        assertFalse(p.has("recibe"))
        val e = armarPropuesta(s, Borrador(ubicacion = "Bodega", recibeNombre = "Mario", recibeDocTipo = "CC", recibeDoc = "99", entregaTipo = "parcial", entregaDet = "faltó 1", firma = "f".repeat(32)), true, "u1", "Ana")
        assertEquals("entregado", e.getString("estado")); assertEquals("Llegada a destino", e.getString("novedadTipo"))
        assertEquals("Mario · CC 99", e.getString("recibe")); assertEquals("parcial", e.getString("entregaTipo")); assertEquals("faltó 1", e.getString("entregaDet"))
    }
}
