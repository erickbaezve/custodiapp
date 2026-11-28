package com.custodiapp.campo

import android.content.Intent
import android.provider.MediaStore
import androidx.activity.ComponentActivity
import androidx.compose.ui.test.junit4.createAndroidComposeRule
import androidx.compose.ui.test.onAllNodesWithContentDescription
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performScrollTo
import androidx.test.core.app.ApplicationProvider
import androidx.test.ext.junit.runners.AndroidJUnit4
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.Estado
import com.custodiapp.campo.ui.pantallas.PantallaMisDatos
import com.custodiapp.campo.ui.theme.TemaCampo
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.Shadows.shadowOf
import org.robolectric.annotation.Config

/**
 * 1.3.2: «Mis datos» se cerraba al tomar o elegir una foto. Ahora hay un solo juego de lanzadores para toda la pantalla,
 * lo pendiente sobrevive a que Android cierre la pantalla mientras la cámara está abierta y nada se cae.
 */
@RunWith(AndroidJUnit4::class)
@Config(sdk = [36], qualifiers = "es-rES-w411dp-h2400dp-xxhdpi", application = android.app.Application::class)
class FotosMisDatosTest {
    @get:Rule val regla = createAndroidComposeRule<androidx.fragment.app.FragmentActivity>()

    private fun abrir() {
        com.custodiapp.campo.ui.Movimiento.continuo = false
        Campo.iniciar(ApplicationProvider.getApplicationContext()); Campo.almacen.uid = "u1"
        val f = JSONObject("""{"ok":true,"tipo":"custodio","nombre":"Billy Loaiza","cedula":"123","campos":{"tel":"","correo":"","telegram":"","empresa":"","vehiculo":"XTZ15E","tipoVeh":"moto","armado":true,"foto":"","licFrente":"","licReverso":""}}""")
        regla.setContent { TemaCampo { PantallaMisDatos(Estado(docs = JSONObject(), enLinea = true, sesion = true), f) {} } }
        regla.waitForIdle()
    }

    @Test fun galeriaAbreElSelectorSinCerrarse() {
        abrir()
        regla.onAllNodesWithContentDescription("Agregar foto")[0].performScrollTo().performClick(); regla.waitForIdle()
        val i = shadowOf(regla.activity).nextStartedActivityForResult
        assertNotNull("debe abrir la galería", i)
        assertTrue(i.intent.action == MediaStore.ACTION_PICK_IMAGES || i.intent.action == Intent.ACTION_OPEN_DOCUMENT || i.intent.action == Intent.ACTION_GET_CONTENT)
    }

    @Test fun camaraConPermisoYPantallaRecreada() {
        abrir()
        shadowOf(regla.activity.application).grantPermissions(android.Manifest.permission.CAMERA)
        regla.onAllNodesWithContentDescription("Tomar foto")[1].performScrollTo().performClick(); regla.waitForIdle()
        val i = shadowOf(regla.activity).nextStartedActivityForResult
        assertNotNull("debe abrir la cámara", i)
        assertEquals(MediaStore.ACTION_IMAGE_CAPTURE, i.intent.action)
        // Android cierra y vuelve a crear la pantalla mientras la cámara está abierta: no debe cerrarse la app
        regla.activityRule.scenario.recreate(); regla.waitForIdle()
        // la cámara vuelve sin foto: no se cae ni sube nada
        shadowOf(regla.activity).receiveResult(i.intent, android.app.Activity.RESULT_CANCELED, null); regla.waitForIdle()
    }
}
