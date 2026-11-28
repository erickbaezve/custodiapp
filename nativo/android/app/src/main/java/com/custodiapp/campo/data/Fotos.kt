package com.custodiapp.campo.data

import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.Matrix
import androidx.exifinterface.media.ExifInterface
import java.io.ByteArrayOutputStream
import java.io.File

/**
 * Foto de la cámara (3–5 MB) a JPEG del tamaño de «Calidad de las fotos nuevas» de Configuración
 * (alta 1600 px/80 %, media 1280 px/72 %, ahorro 1024 px/62 %), derecha según el EXIF. El servidor la sella después.
 */
object Fotos {
    fun calidad(marca: org.json.JSONObject): Pair<Int, Int> = when (marca.optString("fotoCalidad")) { "alta" -> 1600 to 80; "ahorro" -> 1024 to 62; else -> 1280 to 72 }

    fun comprimir(f: File, max: Int, q: Int): ByteArray {
        val op = BitmapFactory.Options().apply { inJustDecodeBounds = true }; BitmapFactory.decodeFile(f.path, op)
        var s = 1; while (maxOf(op.outWidth, op.outHeight) / (s * 2) >= max) s *= 2
        var b = BitmapFactory.decodeFile(f.path, BitmapFactory.Options().apply { inSampleSize = s }) ?: return f.readBytes()
        val k = max.toFloat() / maxOf(b.width, b.height)
        if (k < 1f) b = Bitmap.createScaledBitmap(b, (b.width * k).toInt(), (b.height * k).toInt(), true)
        val rot = when (ExifInterface(f.path).getAttributeInt(ExifInterface.TAG_ORIENTATION, 1)) { 6 -> 90f; 3 -> 180f; 8 -> 270f; else -> 0f }
        if (rot != 0f) b = Bitmap.createBitmap(b, 0, 0, b.width, b.height, Matrix().apply { postRotate(rot) }, true)
        return ByteArrayOutputStream().also { b.compress(Bitmap.CompressFormat.JPEG, q, it) }.toByteArray()
    }

    fun png(b: Bitmap): ByteArray = ByteArrayOutputStream().also { b.compress(Bitmap.CompressFormat.PNG, 100, it) }.toByteArray()
}

/** 1.4.0 (pedido del dueño): las fotos de la app se toman siempre con la cámara TRASERA. Android no tiene una opción oficial;
 *  se envían las indicaciones que respetan las apps de cámara más comunes (Samsung, Google, Xiaomi, Motorola y otras). */
class CamaraTrasera : androidx.activity.result.contract.ActivityResultContracts.TakePicture() {
    override fun createIntent(context: android.content.Context, input: android.net.Uri): android.content.Intent =
        super.createIntent(context, input).apply {
            putExtra("android.intent.extras.CAMERA_FACING", 0); putExtra("android.intent.extras.LENS_FACING_BACK", 1)
            putExtra("android.intent.extra.USE_FRONT_CAMERA", false); putExtra("com.google.assistant.extra.USE_FRONT_CAMERA", false)
            putExtra("android.intent.extras.CAMERA_FACING_BACK", 1); putExtra("camerafacing", "rear"); putExtra("default_camera", "1")
        }
}
