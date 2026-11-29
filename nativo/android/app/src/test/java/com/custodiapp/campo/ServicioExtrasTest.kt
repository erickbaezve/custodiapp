package com.custodiapp.campo

import com.custodiapp.campo.data.ExtrasServicio
import com.custodiapp.campo.data.aplicarExtras
import com.custodiapp.campo.data.extrasDe
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

/** 1.5.22: el formulario de nuevo servicio guarda lo mismo que la web (convoy, punto exacto, entrega pactada, frecuencia, 2.º chofer y custodio, mercancía). */
class ServicioExtrasTest {
    private val docs = JSONObject()
        .put("config/general", JSONObject("""{"frecuencia":60}"""))
        .put("escoltas/e1", JSONObject("""{"nombre":"Juan","cedula":"1"}""")).put("escoltas/e2", JSONObject("""{"nombre":"Ana","cedula":"2","tipoVeh":"carro","armado":true}"""))
        .put("conductores/c1", JSONObject("""{"nombre":"Pedro"}""")).put("conductores/c2", JSONObject("""{"nombre":"Luis","tel":"300"}"""))

    @Test fun guardaComoLaWeb() {
        val o = JSONObject("""{"origen":"Cúcuta","destino":"Bogotá","origenCoords":"7.89,-72.5","destCoords":"4.6,-74.08","escolta":{"escId":"e1"},"conductor":{"conId":"c1"}}""")
        aplicarExtras(docs, o, ExtrasServicio(convoy = "  Convoy   A ", origenDir = "Galpón 3", origenPt = "https://maps.google.com/?q=7.9,-72.51", destinoDir = "Almacén", destinoPt = "",
            frecuencia = 15, ventHasta = "2026-12-01T18:00", esc2 = "e2", con2 = "c2", peso = "1,5", hazmat = true, hazmatInfo = "UN1203", frio = false, tMin = "2"))
        assertEquals("Convoy A", o.optString("convoy")); assertEquals("7.9,-72.51", o.optString("origenCoords")); assertEquals("Galpón 3", o.optString("origenDir"))
        assertEquals("4.6,-74.08", o.optString("destCoords")); assertFalse(o.optBoolean("destExacto")); assertEquals("Almacén", o.optString("destDir"))
        assertEquals(15, o.optInt("frecuencia")); assertEquals("2026-12-01T18:00", o.optString("ventHasta")); assertEquals("1.5", o.optString("peso"))
        assertTrue(o.optBoolean("hazmat")); assertEquals("UN1203", o.optString("hazmatInfo")); assertEquals("", o.optString("tMin"))
        assertEquals("Ana", o.optJSONObject("escolta2")!!.optString("nombre")); assertTrue(o.optJSONObject("escolta2")!!.optBoolean("armado"))
        assertEquals("300", o.optJSONObject("conductor2")!!.optString("tel"))
    }
    @Test fun sinCustodioYRepetidos() {
        val o = JSONObject("""{"origen":"A","destino":"B","escolta":{"escId":"e1"},"conductor":{"conId":"c1"}}""")
        aplicarExtras(docs, o, ExtrasServicio(sinEscolta = true, esc2 = "e2", con2 = "c1", frecuencia = 7, destinoPt = "4.7,-74.1"))
        assertTrue(o.optBoolean("sinEscolta")); assertEquals(0, o.optJSONObject("escolta")!!.length()); assertEquals(0, o.optJSONObject("escolta2")!!.length())
        assertEquals(0, o.optJSONObject("conductor2")!!.length()) // el mismo chofer no va dos veces
        assertEquals(60, o.optInt("frecuencia")) // frecuencia no válida → la de la empresa
        assertTrue(o.optBoolean("destExacto")); assertEquals("4.7,-74.1", o.optString("destCoords"))
    }
    @Test fun leerParaEditar() {
        assertEquals(60, extrasDe(null, docs).frecuencia)
        val x = extrasDe(JSONObject("""{"origen":"Zzz","origenCoords":"1.5,2.5","destExacto":true,"destCoords":"3.5,4.5","escolta2":{"escId":"e2"},"conductor2":{},"frecuencia":30,"frio":true,"tMin":"2"}"""), docs)
        assertEquals("1.5,2.5", x.origenPt); assertEquals("3.5,4.5", x.destinoPt); assertEquals("e2", x.esc2); assertEquals(null, x.con2); assertEquals(30, x.frecuencia); assertTrue(x.frio)
    }
}
