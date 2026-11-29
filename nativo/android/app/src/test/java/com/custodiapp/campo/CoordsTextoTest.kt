package com.custodiapp.campo

import com.custodiapp.campo.data.coordsDeTexto
import com.custodiapp.campo.data.enlaceCumplido
import com.custodiapp.campo.data.enlaceInforme
import com.custodiapp.campo.data.Servicio
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

/** 1.5.22: la sala pega coordenadas o un enlace de Google Maps en el GPS del reporte; informe y cumplido son documentos distintos. */
class CoordsTextoTest {
    @Test fun coordenadasSueltas() {
        assertEquals("7.8310,-72.4722", coordsDeTexto(" 7.8310, -72.4722 "))
        assertEquals("10.5,-66.9", coordsDeTexto("10.5 -66.9"))
    }
    @Test fun enlacesDeMaps() {
        assertEquals("10.4806,-66.9036", coordsDeTexto("https://www.google.com/maps/place/Caracas/@10.4806,-66.9036,12z"))
        // el lugar exacto (!3d!4d) gana sobre el centro del mapa (@)
        assertEquals("10.49,-66.88", coordsDeTexto("https://www.google.com/maps/place/X/@10.4806,-66.9036,12z/data=!3m1!4b1!4m6!3m5!3d10.49!4d-66.88"))
        assertEquals("7.83,-72.47", coordsDeTexto("https://maps.google.com/?q=7.83,-72.47"))
        assertEquals("7.83,-72.47", coordsDeTexto("https://www.google.com/maps/search/?api=1&query=7.83%2C-72.47"))
        assertEquals("4.6,-74.08", coordsDeTexto("geo:4.6,-74.08?z=10"))
    }
    @Test fun noReconocidas() {
        assertNull(coordsDeTexto("https://maps.app.goo.gl/AbCdEf123"))
        assertNull(coordsDeTexto("Templo Histórico"))
        assertNull(coordsDeTexto("95.0,10.0"))
        assertNull(coordsDeTexto("0,0"))
    }
    @Test fun informeYCumplidoSonDistintos() {
        val s = Servicio("s1", JSONObject("""{"tokenPublico":"abc","estado":"entregado"}"""))
        assertTrue(enlaceInforme("https://x.com/", s).endsWith("seguimiento.html?t=abc&imprimir=reporte"))
        assertTrue(enlaceCumplido("https://x.com", s).endsWith("seguimiento.html?t=abc&imprimir=cumplido"))
    }
}

/** 1.5.26: lo que se escanea en el buscador: el QR del enlace de seguimiento busca por su token; un código de barras va tal cual. */
class EscanerTest {
    @Test fun textoEscaneado() {
        assertEquals("abc123", com.custodiapp.campo.ui.textoEscaneado("https://empresa.com/seguimiento.html?t=abc123&imprimir=cumplido"))
        assertEquals("EJ-2601", com.custodiapp.campo.ui.textoEscaneado("EJ-2601"))
    }
}
