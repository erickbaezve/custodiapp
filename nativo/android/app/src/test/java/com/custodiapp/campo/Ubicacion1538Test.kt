package com.custodiapp.campo

import com.custodiapp.campo.data.Servicio
import com.custodiapp.campo.data.lugarCercano
import com.custodiapp.campo.data.pareceCoords
import org.json.JSONArray
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

/** 1.5.38: el reporte nunca sale solo con coordenadas si hay cómo nombrar el lugar (parada o punto del catálogo, sin internet). */
class Ubicacion1538Test {
    private val docs = JSONObject().put("catalogo/general", JSONObject().put("puntos", JSONArray().put(JSONObject().put("nombre", "Comprando JALEAS").put("coords", "7.661782,-72.596685"))))
    @Test fun coordenadas() { assertTrue(pareceCoords("7.661782,-72.596685")); assertTrue(pareceCoords(" 7.6, -72.5 ")); assertFalse(pareceCoords("Calle 9, Durania")) }
    @Test fun puntoDelCatalogo() {
        assertEquals("Comprando JALEAS", lugarCercano(docs, null, 7.6619, -72.5968))
        assertNull(lugarCercano(docs, null, 7.70, -72.60)) // a más de 300 m
    }
    @Test fun paradaDelServicio() {
        val s = Servicio("s1", JSONObject().put("paradasP", JSONArray().put(JSONObject().put("n", "Peaje Los Acacios").put("coords", "7.80,-72.50"))))
        assertEquals("Peaje Los Acacios", lugarCercano(JSONObject(), s, 7.8005, -72.5003))
    }
}
