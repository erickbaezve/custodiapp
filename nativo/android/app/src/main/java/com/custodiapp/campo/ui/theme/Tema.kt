package com.custodiapp.campo.ui.theme

import android.os.Build
import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.ExperimentalMaterial3ExpressiveApi
import androidx.compose.material3.MaterialExpressiveTheme
import androidx.compose.material3.MotionScheme
import androidx.compose.material3.Shapes
import androidx.compose.material3.darkColorScheme
import androidx.compose.material3.dynamicDarkColorScheme
import androidx.compose.material3.dynamicLightColorScheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp

/* Colores de la marca Custodiapp (azul #1D5FA8 sobre azul noche #16202B). En Android 12+ se usan los colores del fondo
   de pantalla del teléfono (Material You), como piden las guías de Material 3 Expressive. */
private val Claro = lightColorScheme(
    primary = Color(0xFF1D5FA8), onPrimary = Color.White, primaryContainer = Color(0xFFD4E3FF), onPrimaryContainer = Color(0xFF001C3A),
    secondary = Color(0xFF545F71), secondaryContainer = Color(0xFFD8E3F8), tertiary = Color(0xFF6E5676), tertiaryContainer = Color(0xFFF7D8FF),
    error = Color(0xFFBA1A1A), errorContainer = Color(0xFFFFDAD6), background = Color(0xFFF8F9FF), surface = Color(0xFFF8F9FF),
)
private val Oscuro = darkColorScheme(
    primary = Color(0xFFA5C8FF), onPrimary = Color(0xFF00315F), primaryContainer = Color(0xFF004786), onPrimaryContainer = Color(0xFFD4E3FF),
    secondary = Color(0xFFBCC7DB), secondaryContainer = Color(0xFF3C4758), tertiary = Color(0xFFDABDE2), tertiaryContainer = Color(0xFF553F5D),
    error = Color(0xFFFFB4AB), errorContainer = Color(0xFF93000A), background = Color(0xFF111318), surface = Color(0xFF111318),
)

/** Formas redondeadas grandes (Expressive): tarjetas de 28 dp, campos de 16 dp. */
private val Formas = Shapes(
    extraSmall = RoundedCornerShape(8.dp), small = RoundedCornerShape(12.dp), medium = RoundedCornerShape(16.dp),
    large = RoundedCornerShape(28.dp), extraLarge = RoundedCornerShape(36.dp),
)

@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun TemaCampo(content: @Composable () -> Unit) {
    // 1.3.0: «Apariencia» del menú: automático (el del teléfono), claro u oscuro
    val oscuro = when (com.custodiapp.campo.data.Pref.tema) { "claro" -> false; "oscuro" -> true; else -> isSystemInDarkTheme() }; val ctx = LocalContext.current
    val esquema = when {
        Build.VERSION.SDK_INT >= 31 -> if (oscuro) dynamicDarkColorScheme(ctx) else dynamicLightColorScheme(ctx)
        oscuro -> Oscuro
        else -> Claro
    }
    MaterialExpressiveTheme(colorScheme = esquema, motionScheme = MotionScheme.expressive(), shapes = Formas, content = content)
}
