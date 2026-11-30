package com.custodiapp.campo

import androidx.compose.ui.geometry.Offset
import androidx.test.core.app.ApplicationProvider
import androidx.test.ext.junit.runners.AndroidJUnit4
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.Servicio
import com.custodiapp.campo.ui.pantallas.firmaPng
import com.custodiapp.campo.ui.pantallas.piFirma
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.annotation.Config
import org.robolectric.annotation.GraphicsMode

/** 1.5.39 (pedido del dueño): la firma de la entrega en la app lleva su pie como en la web: quién la tomó y su rol, fecha y hora, ubicación. */
@RunWith(AndroidJUnit4::class)
@GraphicsMode(GraphicsMode.Mode.NATIVE)
@Config(sdk = [36], qualifiers = "es-rES", application = android.app.Application::class)
class Firma1539Test {
    private fun alto(b: ByteArray) = android.graphics.BitmapFactory.decodeByteArray(b, 0, b.size).height
    @Test fun pieConQuienFechaYUbicacion() {
        val ctx = ApplicationProvider.getApplicationContext<android.content.Context>(); Campo.iniciar(ctx)
        Campo.almacen.nombre = "Alberto López"; Campo.almacen.rol = "escolta"
        val s = Servicio("s1", JSONObject().put("conductor", JSONObject().put("nombre", "Alberto López")))
        val p = piFirma(ctx, s, "7.83097,-72.47163")
        assertEquals(3, p.size)
        assertEquals("Firma tomada por: Alberto López · Chofer", p[0])
        assertTrue(p[1], Regex("""\d{2}/\d{2}/\d{4}, \d{2}:\d{2}:\d{2}""").containsMatchIn(p[1]))
        assertEquals("Ubicación: 7.83097, -72.47163", p[2])
        Campo.almacen.rol = "admin"; assertTrue(piFirma(ctx, s, "").let { it[0].endsWith("· Coordinador") && it[2].contains("GPS apagado") })
        val t = listOf(listOf(Offset(.1f, .5f), Offset(.9f, .5f)))
        assertTrue("la imagen con pie es más alta", alto(firmaPng(t, p)) > alto(firmaPng(t)))
    }
}
