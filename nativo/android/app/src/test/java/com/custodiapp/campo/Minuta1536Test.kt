package com.custodiapp.campo

import com.custodiapp.campo.data.Servicio
import com.custodiapp.campo.data.enOrigen
import com.custodiapp.campo.data.modoReporte
import com.custodiapp.campo.data.textosMinuta
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Test

/** 1.5.36: minuta con los servicios ya escritos (como la web) y botón principal igual para el custodio y el chofer del servicio. */
class Minuta1536Test {
    private val docs = JSONObject()
        .put("servicios/a", JSONObject().put("numero", "G-1").put("origen", "Cúcuta (Norte)").put("destino", "Bogotá").put("placa", "AB1").put("estado", "ruta").put("inicioRuta", "x"))
        .put("servicios/b", JSONObject().put("numero", "G-2").put("origen", "Cali").put("destino", "Pasto").put("estado", "programado").put("salidaProg", "2026-11-30T08:15"))
        .put("servicios/c", JSONObject().put("numero", "G-3").put("origen", "Neiva").put("destino", "Ibagué").put("estado", "detenido").put("inicioRuta", "x").put("ultimaNovedad", "Vía cerrada"))
        .put("servicios/d", JSONObject().put("numero", "G-4").put("origen", "Tunja").put("destino", "Sogamoso").put("estado", "entregado").put("entregadoEn", java.time.Instant.now().toString()))

    @Test fun minutaDeEntrada() {
        val t = textosMinuta(docs, true)
        val srv = t["Servicios en curso que recibe"].orEmpty()
        assertTrue(srv.startsWith("En ruta (2):")); assertTrue(srv.contains("• G-1 · Cúcuta → Bogotá · AB1")); assertTrue(srv.contains("Por salir (1):")); assertTrue(srv.contains("sale 30/11 08:15"))
        assertTrue(t["Pendientes recibidos"].orEmpty().contains("G-3") && t["Pendientes recibidos"].orEmpty().contains("Vía cerrada"))
    }
    @Test fun minutaDeSalida() {
        val t = textosMinuta(docs, false, java.time.Instant.now().minusSeconds(3600).toString())
        assertTrue(t["Resumen de su turno"].orEmpty().startsWith("Entregados en el turno (1):"))
        assertEquals("Despachar las salidas programadas pendientes.", t["Pendientes que entrega"])
    }
    @Test fun elChoferVeIniciarRutaSiElCustodioYaAvisoQueEstaEnLaSalida() {
        val s = Servicio("b", JSONObject(docs.getJSONObject("servicios/b").toString()).put("enSalida", JSONObject().put("por", "Custodio")))
        assertTrue(enOrigen(s, emptyList())); assertEquals("INICIO", modoReporte(s, emptyList()))
        assertEquals("ESPERA", modoReporte(Servicio("b", docs.getJSONObject("servicios/b")), emptyList()))
    }
}
