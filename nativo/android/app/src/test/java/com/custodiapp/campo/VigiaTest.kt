package com.custodiapp.campo

import com.custodiapp.campo.data.Servicio
import com.custodiapp.campo.data.Vigia
import com.custodiapp.campo.data.modoReporte
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Test
import java.time.Instant
import java.time.LocalDate

/** 1.4.0: panel del custodio: documentos por vencer, avisos, inactividad y la secuencia del botón de abajo. */
class VigiaTest {
    @Test fun documentosPorVencer() {
        val c = JSONObject("""{"licVence":"2026-12-05","medVence":"2026-11-20","soatVence":"2027-06-01","tecnoVence":""}""")
        val L = Vigia.porVencer(c, LocalDate.parse("2026-11-28"))
        assertEquals(listOf("medVence" to -8L, "licVence" to 7L), L) // vencido primero; el SOAT lejano y el vacío no avisan
    }
    @Test fun avisosAlSincronizar() {
        val antes = JSONObject().put("propuestas/u1/items/a", JSONObject("""{"rev":"pendiente","novedadTipo":"Inicio de ruta"}"""))
            .put("propuestas/u1/items/b", JSONObject("""{"rev":"pendiente"}"""))
        val despues = JSONObject().put("propuestas/u1/items/a", JSONObject("""{"rev":"aprobado","novedadTipo":"Inicio de ruta"}"""))
            .put("propuestas/u1/items/b", JSONObject("""{"rev":"rechazado","motivo":"Foto borrosa"}"""))
            .put("chats/e1/msgs/m9", JSONObject("""{"de":"sala","texto":"¿Dónde va?"}"""))
            .put("chats/e1/msgs/m8", JSONObject("""{"de":"escolta","texto":"Salimos"}"""))
        val A = Vigia.avisos(antes, despues, "u1").map { it.tipo to it.texto }.toSet()
        assertEquals(setOf("aprobado" to "Inicio de ruta", "rechazado" to "Foto borrosa", "mensaje" to "¿Dónde va?"), A)
    }
    @Test fun minutosSinReportar() {
        val s = Servicio("s1", JSONObject("""{"estado":"ruta","inicioRuta":"2026-11-28T08:00:00Z","ultimoRep":"2026-11-28T09:00:00Z"}"""))
        val d = JSONObject().put("propuestas/u1/items/p", JSONObject("""{"servicioId":"s1","t":"2026-11-28T09:30:00Z"}"""))
        assertEquals(45L, Vigia.minutosSinReportar(d, "u1", s, Instant.parse("2026-11-28T10:15:00Z")))
    }
    @Test fun secuenciaDelBotonDeAbajo() {
        val E = "En el punto de salida, esperando la carga"
        val prog = Servicio("s1", JSONObject("""{"estado":"programado"}"""))
        assertEquals("ESPERA", modoReporte(prog, emptyList()))
        assertEquals("INICIO", modoReporte(prog, listOf(JSONObject().put("servicioId", "s1").put("novedadTipo", E).put("rev", "pendiente"))))
        // en cargue aunque tenga una fecha de inicio guardada: todavía falta «Iniciar ruta» (la captura del dueño)
        assertEquals("INICIO", modoReporte(Servicio("s1", JSONObject("""{"estado":"cargue","inicioRuta":"x"}""")), emptyList()))
        assertEquals("REPORTE", modoReporte(Servicio("s1", JSONObject("""{"estado":"ruta","inicioRuta":"x"}""")), emptyList()))
        assertTrue(!Servicio("s1", JSONObject("""{"estado":"cargue","inicioRuta":"x"}""")).enRuta)
    }
}
