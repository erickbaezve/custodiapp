package com.custodiapp.campo.ui

import android.Manifest
import android.content.pm.PackageManager
import android.widget.Toast
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.platform.LocalContext
import androidx.core.content.ContextCompat
import androidx.core.content.FileProvider
import com.custodiapp.campo.R
import java.io.File

/**
 * 1.5.25: tomar una foto con la cámara trasera. La app declara el permiso de cámara, así que Android exige pedirlo antes de abrirla:
 * en los formularios de la sala no se pedía y el botón no hacía nada. El archivo pendiente se guarda para sobrevivir si Android
 * cierra la pantalla mientras la cámara está abierta.
 */
@Composable
fun rememberTomarFoto(prefijo: String, listo: (File) -> Unit): () -> Unit {
    val ctx = LocalContext.current
    var pend by rememberSaveable { mutableStateOf<String?>(null) }
    val camara = rememberLauncherForActivityResult(com.custodiapp.campo.data.CamaraTrasera()) { ok ->
        pend?.let { p -> val f = File(p); if (ok && f.length() > 0) listo(f) else f.delete() }; pend = null }
    fun abrir() {
        val f = File(File(ctx.cacheDir, "camara").apply { mkdirs() }, prefijo + System.currentTimeMillis() + ".jpg"); pend = f.path
        try { camara.launch(FileProvider.getUriForFile(ctx, ctx.packageName + ".fotos", f)) }
        catch (x: Exception) { pend = null; com.custodiapp.campo.data.Fallos.guardar(x, "camara"); Toast.makeText(ctx, R.string.foto_no_abre, Toast.LENGTH_LONG).show() }
    }
    val permiso = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { si ->
        if (si) abrir() else Toast.makeText(ctx, R.string.camara_permiso, Toast.LENGTH_LONG).show() }
    return { if (ContextCompat.checkSelfPermission(ctx, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED) abrir() else permiso.launch(Manifest.permission.CAMERA) }
}
