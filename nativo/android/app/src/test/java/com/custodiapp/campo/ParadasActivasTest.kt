package com.custodiapp.campo

import com.custodiapp.campo.data.Servicio
import com.custodiapp.campo.data.avance
import com.custodiapp.campo.data.estadosParadas
import com.custodiapp.campo.data.instante
import com.custodiapp.campo.data.modoReporte
import com.custodiapp.campo.data.paradaActiva
import com.custodiapp.campo.data.paradaProx
import org.json.JSONArray
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertTrue
import org.junit.Test

/**
 * 1.5.35 (captura del dueño): la sala marcó la parada 4 sin pasar por la 3: la app seguía ofreciendo «Llegué» a la 3, no «Reanudar»,
 * las horas salían en milisegundos y el camión se veía adelante de una parada pendiente.
 */
class ParadasActivasTest {
    private fun srv(est: String) = Servicio("s1", JSONObject().put("estado", "ruta").put("inicioRuta", "2026-11-29T10:00:00Z")
        .put("paradasP", JSONArray("""[{"n":"La Trocha"},{"n":"Redoma"},{"n":"Peaje"},{"n":"Estación"}]""")).put("paradasEst", JSONArray(est)))
    private val fueraDeOrden = """[{"llego":1795967211000,"salio":1795967326000},{"llego":1795967885000,"salio":1795967918000},{},{"llego":1795967566108}]"""

    @Test fun reanudarLaParadaActivaAunqueEsteFueraDeOrden() {
        val s = srv(fueraDeOrden)
        assertEquals(3 to "salio", paradaProx(s)); assertEquals(3, paradaActiva(s)?.i)
        assertEquals("PARADA", modoReporte(s, emptyList())) // el botón de reporte pasa a «Reanudar marcha»
    }
    @Test fun laParadaQueQuedoAtrasSeMarcaComoSaltada() { assertEquals(listOf(2, 2, 3, 1), estadosParadas(srv(fueraDeOrden))) }
    @Test fun trasReanudarNoSePideLaSaltada() {
        val s = srv("""[{"llego":1,"salio":2},{"llego":3,"salio":4},{},{"llego":5,"salio":6}]""")
        assertEquals(null, paradaProx(s)); assertEquals("REPORTE", modoReporte(s, emptyList()))
    }
    @Test fun elCamionNoSeAdelanta() {
        val s = srv("""[{"llego":1,"salio":2},{}, {}, {}]""")
        assertTrue(s.avance() < 2f / 5f) // entre la parada 1 y la 2
    }
    @Test fun horasEnMilisegundos() {
        assertNotNull(instante("1795967211000")); assertEquals(1795967211000L, instante("1795967211000")!!.toEpochMilli())
    }
}
