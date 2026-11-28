package com.custodiapp.campo

import com.custodiapp.campo.data.Mensaje
import com.custodiapp.campo.data.Servicio
import com.custodiapp.campo.data.agregarDestinatario
import com.custodiapp.campo.data.conSeparadores
import com.custodiapp.campo.data.correoValido
import com.custodiapp.campo.data.destinatariosServicio
import com.custodiapp.campo.data.destinatariosSugeridos
import com.custodiapp.campo.data.enlacesDe
import com.custodiapp.campo.data.infoChat
import com.custodiapp.campo.data.pasoSala
import com.custodiapp.campo.data.serviciosParaAviso
import com.custodiapp.campo.data.sinLeerDelOtro
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test
import java.time.ZoneOffset

/** 1.5.3: la sala edita destinatarios, manda avisos de vía y el chat muestra el servicio, la ubicación, los días y las palomitas. */
class SalaServicioChatTest {
    private val docs = JSONObject()
        .put("config/general", JSONObject("""{"destinatarios":[{"correo":"a@x.com","nombre":"Ana","telegram":"@ana","auto":true},{"correo":"b@x.com","nombre":"Beto","tel":"300","auto":false}]}"""))
        .put("servicios/s1", JSONObject("""{"numero":"G1","origen":"Cúcuta","destino":"Bogotá","estado":"ruta","ubicacion":"Pamplona","coords":"7.37,-72.64","actualizado":"2026-11-28T10:00:00Z","escolta":{"nombre":"Juan","escId":"e1","tel":"311"},"conductor":{"nombre":"Pedro","conId":"c1"}}"""))
        .put("servicios/s2", JSONObject("""{"numero":"G2","origen":"Cúcuta","destino":"Bogotá","estado":"programado"}"""))
        .put("servicios/s3", JSONObject("""{"numero":"G3","origen":"Cúcuta","destino":"Cali","estado":"ruta"}"""))
        .put("servicios/s4", JSONObject("""{"numero":"G4","origen":"Cúcuta","destino":"Bogotá","estado":"entregado","escolta":{"nombre":"Juan","escId":"e1"}}"""))
        .put("chats/e1", JSONObject("""{"nombre":"Juan","noLeidoEsc":2,"noLeidoSala":0}"""))

    @Test fun destinatariosGeneralesYPropios() {
        val s = Servicio("s1", docs.optJSONObject("servicios/s1")!!)
        val (L, propia) = destinatariosServicio(docs, s)
        assertFalse(propia); assertEquals(listOf("a@x.com"), L.map { it.optString("correo") })
        assertTrue(L[0].optBoolean("tg")); assertFalse(L[0].optBoolean("wa"))
        assertEquals(listOf("b@x.com"), destinatariosSugeridos(docs, L).map { it.optString("correo") })
        // agregar uno registrado completa sus datos; repetido o inválido no se agrega
        val N = agregarDestinatario(docs, L, "B@x.com ", "", "", "")!!
        assertEquals("Beto", N[1].optString("nombre")); assertEquals("300", N[1].optString("tel")); assertTrue(N[1].optBoolean("wa"))
        assertNull(agregarDestinatario(docs, N, "a@x.com", "", "", ""))
        assertNull(agregarDestinatario(docs, N, "no-es-correo", "", "", ""))
        assertFalse(correoValido("a@b")); assertTrue(correoValido("a@b.co"))
        val s2 = Servicio("s1", JSONObject(s.d.toString()).put("correos", org.json.JSONArray().put(JSONObject("""{"correo":"z@x.com","activo":false}"""))))
        val (P, pr) = destinatariosServicio(docs, s2); assertTrue(pr); assertEquals("z@x.com", P.single().optString("correo"))
    }

    @Test fun avisoDeViaMismaRuta() {
        val s = Servicio("s1", docs.optJSONObject("servicios/s1")!!)
        assertEquals(listOf("s1"), serviciosParaAviso(docs, s, false).map { it.id })
        assertEquals(setOf("s1", "s2"), serviciosParaAviso(docs, s, true).map { it.id }.toSet()) // ni el de otra ruta ni el entregado
    }

    @Test fun chatConServicioYUbicacion() {
        val i = infoChat(docs, "e1")
        assertEquals("s1", i.servicio?.id) // el activo antes que el entregado
        assertEquals("custodio", i.rol); assertEquals("311", i.tel); assertEquals("Pamplona", i.ubicacion); assertEquals("7.37,-72.64", i.coords)
        assertEquals("chofer", infoChat(docs, "c1").rol)
        assertNull(infoChat(docs, "nadie").servicio)
        assertEquals(2, sinLeerDelOtro(docs, "e1", true)); assertEquals(0, sinLeerDelOtro(docs, "e1", false))
    }

    @Test fun separadoresDeDiaYEnlaces() {
        val M = listOf(Mensaje("1", "2026-11-27T10:00:00Z", true, "", "hola"), Mensaje("2", "2026-11-27T12:00:00Z", false, "", "ok"), Mensaje("3", "2026-11-28T09:00:00Z", true, "", "x"))
        val S = conSeparadores(M, ZoneOffset.UTC)
        assertNotNull(S[0].first); assertNull(S[1].first); assertNotNull(S[2].first)
        val E = enlacesDe("Última ubicación: 7.831023,-72.472210 y https://ejemplo.com/a.")
        assertEquals(2, E.size)
        assertTrue(E[0].third.endsWith("query=7.831023,-72.472210")); assertEquals("https://ejemplo.com/a", E[1].third)
    }

    @Test fun secuenciaDeLaSala() {
        val d = JSONObject(docs.toString())
        assertEquals("ESPERA", pasoSala(d, Servicio("s2", d.optJSONObject("servicios/s2")!!)))
        // un custodio (cualquiera del equipo) ya avisó que está en la salida → toca «Iniciar ruta»
        d.put("propuestas/u9/items/p1", JSONObject("""{"servicioId":"s2","novedadTipo":"En el punto de salida, esperando la carga","rev":"pendiente"}"""))
        assertEquals("INICIO", pasoSala(d, Servicio("s2", d.optJSONObject("servicios/s2")!!)))
        // la sala lo publicó como reporte del servicio: también cuenta
        val d2 = JSONObject(docs.toString()).put("servicios/s2/reportes/r1", JSONObject("""{"novedadTipo":"En el punto de salida, esperando la carga","t":"2026-11-28T08:00:00Z"}"""))
        assertEquals("INICIO", pasoSala(d2, Servicio("s2", d2.optJSONObject("servicios/s2")!!)))
        val s1 = JSONObject(docs.optJSONObject("servicios/s1")!!.toString()).put("inicioRuta", "2026-11-28T08:00:00Z")
        assertEquals("REPORTE", pasoSala(docs, Servicio("s1", s1)))
    }
}
