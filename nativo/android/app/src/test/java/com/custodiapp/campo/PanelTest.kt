package com.custodiapp.campo

import com.custodiapp.campo.data.Servicio
import com.custodiapp.campo.data.avisos
import com.custodiapp.campo.data.avance
import com.custodiapp.campo.data.rutaCorta
import com.custodiapp.campo.data.rutaLarga
import com.custodiapp.campo.data.chatId
import com.custodiapp.campo.data.enOrigen
import com.custodiapp.campo.data.enlaceCumplido
import com.custodiapp.campo.data.enlaceNavegar
import com.custodiapp.campo.data.entregaPendiente
import com.custodiapp.campo.data.entregados
import com.custodiapp.campo.data.mensajes
import com.custodiapp.campo.data.noLeidos
import com.custodiapp.campo.data.operador
import com.custodiapp.campo.data.precintoCoincide
import com.custodiapp.campo.gps.GpsServicio
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

/** 1.2.0: lo que se trajo del panel web del custodio (sala, chat, entregados, cumplido, precinto, origen, SMS). */
class PanelTest {
    @Test fun smsIgualAlServidor() {
        // firma calculada en PHP con hash_hmac('sha256', "e1|10.12345|-67.54321|tp685c", "clave-prueba") (lib/gps.php)
        assertEquals("Custodiapp ubicación CU1 e1 10.12345 -67.54321 tp685c 6d4029b41c", GpsServicio.mensajeSms("e1", "clave-prueba", 10.12345, -67.54321, 1795800000L))
    }
    @Test fun origenEntregaYPrecinto() {
        val s = Servicio("s1", JSONObject("""{"estado":"programado","precintos":["AB-12 3"],"operador":{"nombre":"María","tel":"+58412"}}"""))
        val p = listOf(JSONObject("""{"servicioId":"s1","novedadTipo":"En el punto de salida, esperando la carga","rev":"pendiente"}"""))
        assertTrue(enOrigen(s, p)); assertFalse(enOrigen(s, emptyList()))
        assertTrue(precintoCoincide(s, "ab123")); assertFalse(precintoCoincide(s, "AB124"))
        assertEquals("María" to "+58412", s.operador)
        assertTrue(entregaPendiente(s, listOf(JSONObject("""{"servicioId":"s1","estado":"entregado","rev":"pendiente"}"""))))
    }
    @Test fun entregadosCumplidoYNavegar() {
        val d = JSONObject().put("servicios/a", JSONObject("""{"numero":"G-9","estado":"entregado","entregadoEn":"2026-11-20T10:00:00Z","escolta":{"escId":"e1"},"tokenPublico":"abc123"}"""))
            .put("servicios/b", JSONObject("""{"numero":"G-8","estado":"entregado","entregadoEn":"2026-11-25T10:00:00Z","escolta":{"escId":"e1"}}"""))
        val L = entregados(d, JSONObject("""{"escoltaId":"e1"}""")); assertEquals(listOf("b", "a"), L.map { it.id })
        assertEquals(listOf("a"), entregados(d, JSONObject("""{"escoltaId":"e1"}"""), "g-9").map { it.id })
        assertEquals("https://srv.test/seguimiento.html?t=abc123&imprimir=cumplido", enlaceCumplido("https://srv.test/", L[1])); assertEquals("", enlaceCumplido("https://srv.test", L[0]))
        assertTrue(enlaceNavegar("7.81, -72.45", "x").endsWith("destination=7.81,-72.45&travelmode=driving"))
    }
    @Test fun codigoDeBarrasIgualALaWeb() {
        // Code 128-B: inicio 104, datos, control (suma ponderada mod 103) y fin 106; cada símbolo = 11 módulos, el fin 13
        val a = com.custodiapp.campo.ui.code128("261126-001")
        assertEquals(11 * (1 + 10 + 1) + 13, a.sum())
        assertEquals(listOf(2, 1, 1, 2, 1, 4), a.take(6)) // símbolo 104 (Start B) = "211214"
    }
    @Test fun rutaAbreviadaComoLaWeb() {
        val d = JSONObject().put("catalogo/general", JSONObject("""{"ciudades":[{"nombre":"Villa Del Rosario","estado":"Norte de Santander","codigo":"vrs"}]}"""))
        assertEquals("VRS", com.custodiapp.campo.data.abrevCiudad("Villa Del Rosario (Norte de Santander)", d)) // catálogo de la empresa
        assertEquals("BOG", com.custodiapp.campo.data.abrevCiudad("Bogotá (Cundinamarca)", d))                 // tabla del país
        assertEquals("SAT", com.custodiapp.campo.data.abrAuto("San Antonio del Tachira (Tachira)"))           // automática (sin «del»)
        assertEquals("MRD", com.custodiapp.campo.data.abrAuto("Mérida"))
        val s = Servicio("a", JSONObject("""{"origen":"Villa Del Rosario (Norte de Santander)","destino":"San Antonio del Tachira (Tachira)"}"""))
        assertEquals("VRS → SAT", s.rutaCorta(d))
        assertEquals("Villa Del Rosario → San Antonio del Tachira", s.rutaLarga())
    }
    @Test fun avanceDelServicio() {
        assertEquals(0f, Servicio("a", JSONObject("""{"estado":"programado"}""")).avance(), 0.001f)
        // con inicio de ruta guardado pero devuelto a «en cargue»: no ha iniciado
        assertEquals(0f, Servicio("a", JSONObject("""{"estado":"cargue","inicioRuta":"x"}""")).avance(), 0.001f)
        // en cargue el camión va al principio aunque tenga GPS (pedido del dueño)
        assertEquals(0f, Servicio("a", JSONObject("""{"estado":"cargue","origenCoords":"7.8,-72.5","destCoords":"7.9,-72.4"}""")).avance("7.85,-72.45"), 0.001f)
        // en ruta, sin paradas: según la distancia real, no en la mitad fija
        val g = Servicio("a", JSONObject("""{"estado":"ruta","inicioRuta":"x","origenCoords":"7.80,-72.50","destCoords":"7.80,-72.40"}"""))
        assertEquals(0.25f, g.avance("7.80,-72.475"), 0.01f)
        assertEquals(0.03f, g.avance(""), 0.001f)
        assertEquals(1f, Servicio("a", JSONObject("""{"estado":"entregado"}""")).avance(), 0.001f)
        val s = Servicio("a", JSONObject("""{"estado":"ruta","inicioRuta":"x","paradasP":[{"nombre":"P1"},{"nombre":"P2"}],"paradasEst":[{"llego":"1","salio":"2"}]}"""))
        // 1.4.0: 2 paradas, la 1.ª hecha: a un tercio del tramo hacia la 2.ª (1.33 / 3)
        assertEquals(1.33f / 3f, s.avance(), 0.001f)
        // recién iniciado, sin paradas hechas: antes de la 1.ª parada, nunca sobre la 3.ª
        val ini = Servicio("a", JSONObject("""{"estado":"ruta","inicioRuta":"x","paradasP":[{"nombre":"P1"},{"nombre":"P2"},{"nombre":"P3"}]}"""))
        assertEquals(0.33f / 4f, ini.avance("1,1"), 0.001f)
        // en la parada 1 (llegó y no salió): sobre su marca
        val enP = Servicio("a", JSONObject("""{"estado":"detenido","inicioRuta":"x","paradasP":[{"nombre":"P1"},{"nombre":"P2"}],"paradasEst":[{"llego":"1"}]}"""))
        assertEquals(1f / 3f, enP.avance(), 0.001f)
    }
    @Test fun chatYAvisos() {
        val d = JSONObject().put("chats/e1", JSONObject("""{"noLeidoEsc":2}"""))
            .put("chats/e1/msgs/m2", JSONObject("""{"t":"2026-11-28T10:05:00Z","de":"sala","nombre":"Ana","texto":"¿Dónde va?"}"""))
            .put("chats/e1/msgs/m1", JSONObject("""{"t":"2026-11-28T10:00:00Z","de":"escolta","texto":"Salimos"}"""))
        val cid = chatId(JSONObject("""{"escoltaId":"e1"}"""), "u1"); assertEquals("e1", cid); assertEquals("u1", chatId(JSONObject(), "u1"))
        val M = mensajes(d, cid); assertEquals(listOf("Salimos", "¿Dónde va?"), M.map { it.texto }); assertTrue(M[1].deSala); assertEquals(2, noLeidos(d, cid))
        val s = Servicio("s", JSONObject().put("avisos", org.json.JSONArray().put(JSONObject().put("t", java.time.Instant.now().toString()).put("texto", "Derrumbe")).put(JSONObject().put("t", "2020-01-01T00:00:00Z").put("texto", "viejo"))))
        assertEquals(listOf("Derrumbe"), s.avisos().map { it.optString("texto") })
    }
}
