package com.custodiapp.campo

import com.custodiapp.campo.data.ordenParadas
import org.junit.Assert.assertEquals
import org.junit.Test

/** 1.5.34: «Ordenar por recorrido» (como la web): sobre la línea de la ruta, o por distancia al origen; sin coordenadas, al final. */
class ParadasOrdenTest {
    private val a = 10.0 to -67.0
    @Test fun porDistanciaAlOrigen() {
        val pts = listOf(10.0 to -66.0, 10.0 to -66.8, null, 10.0 to -66.5)
        assertEquals(listOf(1, 3, 0, 2), ordenParadas(a, null, pts))
    }
    @Test fun sobreLaLineaDeLaRuta() {
        // la ruta da una vuelta: primero sube al norte y luego baja; el punto del norte va antes aunque esté más lejos del origen
        val linea = listOf(10.0 to -67.0, 10.5 to -67.0, 11.0 to -67.0, 11.0 to -66.5, 10.2 to -66.5, 10.0 to -66.0)
        val pts = listOf(10.2 to -66.5, 11.0 to -67.0)
        assertEquals(listOf(1, 0), ordenParadas(a, linea, pts))
    }
    @Test fun sinOrigenNiRutaQuedaIgual() { assertEquals(listOf(0, 2, 1), ordenParadas(null, null, listOf(1.0 to 1.0, null, 2.0 to 2.0))) }
}
