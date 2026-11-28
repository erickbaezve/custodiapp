package com.custodiapp.campo

import com.custodiapp.campo.data.Pref
import com.custodiapp.campo.data.fechaHora
import com.custodiapp.campo.data.instante
import com.custodiapp.campo.data.mensajes
import com.custodiapp.campo.ui.pantallas.cambiosFicha
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertTrue
import org.junit.Test
import java.time.ZoneId
import java.util.Locale

/** 1.3.0: horas locales con 12/24 h, «Mis datos» (solo viaja lo que cambió) y notas de voz en el chat. */
class Version130Test {
    @Test fun horaLocalNoUtc() {
        Locale.setDefault(Locale.forLanguageTag("es-CO")); Pref.zona = ZoneId.of("America/Bogota")
        Pref.ponerHora("24")
        // 03:06 UTC del 28 = 22:06 del 27 en Colombia (antes se mostraba 03:06)
        assertTrue(fechaHora("2026-11-28T03:06:00Z").endsWith("22:06"))
        assertTrue(fechaHora("2026-11-28T03:06:00Z").startsWith("27 "))
        Pref.ponerHora("12")
        val h12 = fechaHora("2026-11-28T03:06:00+00:00")
        assertTrue(h12, h12.contains("10:06"))
        Pref.ponerHora("auto")
    }
    @Test fun isoDelServidorYDeLaWeb() {
        assertNotNull(instante("2026-11-28T03:06:00.123Z")); assertNotNull(instante("2026-11-28T03:06:00+00:00"))
        assertEquals(null, instante("")); assertEquals("texto raro", fechaHora("texto raro"))
    }
    @Test fun misDatosSoloLoQueCambia() {
        val a = JSONObject("""{"tel":"300","vehiculo":"ABC12D","armado":false,"tipoVeh":"moto","licVence":"2027-01-01"}""")
        val c = cambiosFicha(a, mapOf("tel" to "300", "vehiculo" to "xyz 98e", "armado" to true, "tipoVeh" to "moto", "licVence" to "2027-01-01", "nombre" to "Otro"))
        assertEquals(setOf("vehiculo", "armado"), c.keys().asSequence().toSet())
        assertEquals("XYZ98E", c.getString("vehiculo")); assertTrue(c.getBoolean("armado"))
        assertFalse(c.has("nombre")) // lo que no es de la ficha no viaja
    }
    @Test fun notaDeVozEnElChat() {
        val d = JSONObject().put("chats/e1/msgs/m1", JSONObject("""{"t":"2026-11-28T10:00:00Z","de":"escolta","texto":"","audio":"abc"}"""))
        val m = mensajes(d, "e1").single()
        assertEquals("abc", m.audio); assertEquals("", m.texto); assertFalse(m.deSala)
    }
    @Test fun convoyDelCustodio() {
        val per = JSONObject("""{"escoltaId":"e1"}""")
        val d = JSONObject()
            .put("servicios/a", JSONObject("""{"numero":"G-2","placa":"BBB","convoy":"Convoy Valencia","estado":"ruta","escolta":{"escId":"e1"}}"""))
            .put("servicios/b", JSONObject("""{"numero":"G-1","placa":"AAA","convoy":"convoy valencia","estado":"ruta","escolta":{"escId":"e1"}}"""))
            .put("servicios/c", JSONObject("""{"numero":"G-3","placa":"CCC","convoy":"Convoy Valencia","estado":"entregado","escolta":{"escId":"e1"}}"""))
            .put("servicios/d", JSONObject("""{"numero":"G-4","placa":"DDD","estado":"ruta","escolta":{"escId":"e1"}}"""))
        val s = com.custodiapp.campo.data.Servicio("a", d.getJSONObject("servicios/a"))
        val cv = com.custodiapp.campo.data.convoyDe(d, per, s)
        assertEquals(listOf("AAA", "BBB"), cv.map { it.placa }) // sin el entregado, sin el que va solo, ordenados por guía
        assertTrue(com.custodiapp.campo.data.convoyDe(d, per, com.custodiapp.campo.data.Servicio("d", d.getJSONObject("servicios/d"))).isEmpty())
    }
    @Test fun entregaParcialPideDetalle() {
        val b = com.custodiapp.campo.data.Borrador(ubicacion = "Bodega", recibeNombre = "Ana", recibeDoc = "123", firma = "f1", entregaTipo = "parcial")
        assertEquals("err_ent_det", com.custodiapp.campo.data.validar(b, true))
        b.entregaDet = "Faltaron 3 cajas"; assertEquals(null, com.custodiapp.campo.data.validar(b, true))
    }
}
