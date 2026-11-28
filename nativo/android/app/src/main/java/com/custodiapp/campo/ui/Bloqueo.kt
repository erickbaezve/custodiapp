package com.custodiapp.campo.ui

import android.os.Build
import androidx.biometric.BiometricManager
import androidx.biometric.BiometricManager.Authenticators.BIOMETRIC_WEAK
import androidx.biometric.BiometricManager.Authenticators.DEVICE_CREDENTIAL
import androidx.biometric.BiometricPrompt
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Fingerprint
import androidx.compose.material.icons.rounded.Lock
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.ExperimentalMaterial3ExpressiveApi
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialShapes
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.toShape
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.core.content.ContextCompat
import androidx.fragment.app.FragmentActivity
import com.custodiapp.campo.R

/**
 * 1.3.1: bloqueo de la app con la huella, el rostro o el PIN/patrón del teléfono (la sesión queda abierta meses:
 * así nadie más la usa si toma el teléfono). No hay clave propia que olvidar: es la misma del teléfono.
 */
object Bloqueo {
    /** Autenticadores: biometría o, si no, el PIN del teléfono (antes de Android 11 se pide con la opción equivalente). */
    private fun autenticadores() = BIOMETRIC_WEAK or DEVICE_CREDENTIAL

    /** ¿El teléfono tiene huella, rostro o PIN configurado? */
    fun disponible(a: FragmentActivity): Boolean = if (Build.VERSION.SDK_INT >= 30) BiometricManager.from(a).canAuthenticate(autenticadores()) == BiometricManager.BIOMETRIC_SUCCESS
        else (a.getSystemService(android.app.KeyguardManager::class.java)?.isDeviceSecure == true)

    fun pedir(a: FragmentActivity, titulo: String, ok: () -> Unit) {
        val p = BiometricPrompt(a, ContextCompat.getMainExecutor(a), object : BiometricPrompt.AuthenticationCallback() {
            override fun onAuthenticationSucceeded(r: BiometricPrompt.AuthenticationResult) { ok() }
        })
        val info = BiometricPrompt.PromptInfo.Builder().setTitle(titulo).apply {
            if (Build.VERSION.SDK_INT >= 30) setAllowedAuthenticators(autenticadores()) else @Suppress("DEPRECATION") setDeviceCredentialAllowed(true)
        }.build()
        try { p.authenticate(info) } catch (e: Exception) { ok() } // sin método de bloqueo en el teléfono no se deja a la persona por fuera
    }
}

/** Pantalla de bloqueo: pide la huella al aparecer y deja el botón por si la persona cancela. */
@OptIn(ExperimentalMaterial3ExpressiveApi::class)
@Composable
fun PantallaBloqueo(desbloquear: () -> Unit) {
    LaunchedEffect(Unit) { desbloquear() }
    Surface(color = MaterialTheme.colorScheme.background, modifier = Modifier.fillMaxSize()) {
        Column(Modifier.fillMaxSize().padding(32.dp), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.Center) {
            Box(Modifier.size(96.dp).background(MaterialTheme.colorScheme.primaryContainer, MaterialShapes.Cookie9Sided.toShape()), contentAlignment = Alignment.Center) {
                Icon(Icons.Rounded.Lock, null, Modifier.size(44.dp), tint = MaterialTheme.colorScheme.onPrimaryContainer)
            }
            Spacer(Modifier.height(20.dp))
            Text(stringResource(R.string.bloqueada), style = MaterialTheme.typography.headlineSmallEmphasized, textAlign = TextAlign.Center)
            Spacer(Modifier.height(8.dp))
            Text(stringResource(R.string.desbloquear_ayuda), style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant, textAlign = TextAlign.Center)
            Spacer(Modifier.height(28.dp))
            Button(desbloquear, shapes = ButtonDefaults.shapes(), modifier = Modifier.fillMaxWidth().height(56.dp)) {
                Icon(Icons.Rounded.Fingerprint, null); Spacer(Modifier.width(10.dp)); Text(stringResource(R.string.desbloquear), style = MaterialTheme.typography.titleMedium)
            }
        }
    }
}
