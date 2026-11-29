package com.custodiapp.campo

import androidx.test.ext.junit.runners.AndroidJUnit4
import com.custodiapp.campo.data.Servicio
import com.custodiapp.campo.ui.Etiquetas
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.annotation.Config
import org.robolectric.annotation.GraphicsMode

/** 1.5.28: etiquetas adhesivas de 10 × 15 cm: datos del servicio, una por bulto y el dibujo (se guarda en build/capturas para revisarlo). */
@RunWith(AndroidJUnit4::class)
@GraphicsMode(GraphicsMode.Mode.NATIVE)
@Config(sdk = [36], application = android.app.Application::class)
class EtiquetasTest {
    private val s = Servicio("s1", JSONObject("""{"numero":"ADV-261128-002","cliente":"Aceites del Valle","origen":"Villa Del Rosario (Norte de Santander)","origenDir":"Galpón 3, zona industrial",
        "destino":"San Antonio del Táchira","destDir":"Almacén central, Av. Venezuela","precintos":["P-70013","P-70014"],"carga":"Aceite vegetal","peso":"1500","bultos":"3","placa":"AC102BG","salidaProg":"2026-11-28T08:00","tokenPublico":"abc123"}"""))
    private val docs = JSONObject().put("config/general", JSONObject("""{"marca":{"nombre":"Custodias del Llano"}}"""))

    @Test fun datosYBultos() {
        val d = Etiquetas.datos(docs, s, "https://empresa.com")
        assertEquals("Custodias del Llano", d.empresa); assertEquals("1500 kg", d.peso); assertEquals("2026-11-28 08:00", d.fecha)
        assertTrue(d.enlace.endsWith("seguimiento.html?t=abc123")); assertEquals(3, Etiquetas.bultos(s))
        assertEquals(1, Etiquetas.bultos(Servicio("x", JSONObject())))
    }
    @Test fun dibujo() {
        val k = 3f; val b = android.graphics.Bitmap.createBitmap((Etiquetas.ANCHO * k).toInt(), (Etiquetas.ALTO * k).toInt(), android.graphics.Bitmap.Config.ARGB_8888)
        val c = android.graphics.Canvas(b); c.scale(k, k)
        Etiquetas.dibujar(c, Etiquetas.datos(docs, s, "https://empresa.com"), 1, 3, mapOf("guia" to "GUÍA", "desde" to "DESDE", "para" to "PARA", "precintos" to "PRECINTOS", "carga" to "CARGA", "peso" to "PESO", "placa" to "PLACA", "fecha" to "SALIDA", "rastrear" to "Escanee para rastrear", "bulto" to "BULTO"))
        java.io.File("build/capturas").mkdirs(); java.io.FileOutputStream("build/capturas/30_etiqueta.png").use { b.compress(android.graphics.Bitmap.CompressFormat.PNG, 100, it) }
        assertEquals(android.graphics.Color.WHITE, b.getPixel(b.width / 2, b.height - 6)) // fondo blanco
    }
}
