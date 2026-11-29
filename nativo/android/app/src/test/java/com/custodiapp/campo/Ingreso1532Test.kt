package com.custodiapp.campo

import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performTextInput
import androidx.compose.ui.test.hasSetTextAction
import androidx.test.ext.junit.runners.AndroidJUnit4
import com.custodiapp.campo.ui.pantallas.CampoCodigo
import com.custodiapp.campo.ui.theme.TemaCampo
import org.junit.Assert.assertEquals
import org.junit.Rule
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.annotation.Config
import org.robolectric.annotation.GraphicsMode

/** 1.5.32: el código de ingreso va en 6 casillas (una por número), descarta lo que no es número y se envía solo al completar. */
@RunWith(AndroidJUnit4::class)
@GraphicsMode(GraphicsMode.Mode.NATIVE)
@Config(sdk = [36], qualifiers = "es-rES-w411dp-h891dp-xxhdpi", application = android.app.Application::class)
class Ingreso1532Test {
    @get:Rule val regla = createComposeRule()
    @Test fun seisCasillasYEnvioAutomatico() {
        var enviado = ""; var veces = 0
        regla.setContent { TemaCampo { var v by remember { mutableStateOf("") }; CampoCodigo(v, { v = it }, 0) { enviado = it; veces++ } } }
        val campo = regla.onNode(hasSetTextAction())
        campo.performTextInput("12a3")
        regla.onNodeWithText("1").assertExists(); regla.onNodeWithText("3").assertExists()
        assertEquals(0, veces)
        campo.performTextInput("4567")
        regla.waitForIdle()
        assertEquals("123456", enviado); assertEquals(1, veces)
    }
}
