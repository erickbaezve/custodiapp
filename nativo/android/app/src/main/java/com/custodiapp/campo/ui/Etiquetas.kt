package com.custodiapp.campo.ui

import android.content.Context
import android.graphics.Bitmap
import android.graphics.Canvas
import android.graphics.Color
import android.graphics.Paint
import android.graphics.RectF
import android.graphics.Typeface
import android.graphics.pdf.PdfDocument
import android.os.Bundle
import android.os.CancellationSignal
import android.os.ParcelFileDescriptor
import android.print.PageRange
import android.print.PrintAttributes
import android.print.PrintDocumentAdapter
import android.print.PrintDocumentInfo
import android.print.PrintManager
import android.text.Layout
import android.text.StaticLayout
import android.text.TextPaint
import com.custodiapp.campo.R
import com.custodiapp.campo.data.Servicio
import org.json.JSONObject
import java.io.File

/**
 * 1.5.28: etiquetas adhesivas del servicio (como las de las transportadoras): una por bulto («1 de N»), 10 × 15 cm (4×6"),
 * el tamaño estándar de las impresoras térmicas (Zebra, Xprinter, TSC…). Lleva la empresa, la guía con código de barras,
 * de dónde sale y a dónde va (con la dirección exacta), cliente, precintos, carga, peso, fecha y el QR del seguimiento.
 * Se imprime con el sistema de impresión de Android (la app de la impresora) o se comparte el PDF.
 */
object Etiquetas {
    const val ANCHO = 283.46f // 100 mm en puntos
    const val ALTO = 425.2f   // 150 mm

    data class Datos(val empresa: String, val numero: String, val cliente: String, val origen: String, val origenDir: String, val destino: String, val destinoDir: String,
                     val precintos: List<String>, val carga: String, val peso: String, val placa: String, val fecha: String, val enlace: String)

    fun datos(docs: JSONObject, s: Servicio, servidor: String): Datos {
        val d = s.d
        return Datos(docs.optJSONObject("config/general")?.optJSONObject("marca")?.optString("nombre").orEmpty().ifBlank { "Custodiapp" },
            s.numero, s.cliente, s.origen, d.optString("origenDir"), s.destino, d.optString("destDir"), s.precintos, d.optString("carga"),
            d.optString("peso").takeIf { it.isNotBlank() && it != "0" }?.let { "$it kg" }.orEmpty(), s.placa, d.optString("salidaProg").replace("T", " ").take(16),
            com.custodiapp.campo.data.enlaceSeguimiento(servidor, s))
    }

    /** Número de etiquetas sugerido: los bultos del servicio (1 si no tiene). */
    fun bultos(s: Servicio): Int = s.d.optString("bultos").filter { it.isDigit() }.toIntOrNull()?.coerceIn(1, 200) ?: 1

    private fun qr(txt: String, px: Int): Bitmap? = try {
        val m = com.google.zxing.qrcode.QRCodeWriter().encode(txt, com.google.zxing.BarcodeFormat.QR_CODE, px, px, mapOf(com.google.zxing.EncodeHintType.MARGIN to 0))
        Bitmap.createBitmap(px, px, Bitmap.Config.ARGB_8888).also { b -> for (x in 0 until px) for (y in 0 until px) b.setPixel(x, y, if (m[x, y]) Color.BLACK else Color.WHITE) }
    } catch (e: Exception) { null }

    private fun texto(c: Canvas, t: String, x: Float, y: Float, ancho: Float, tam: Float, negrita: Boolean = false, max: Int = 2, centrado: Boolean = false): Float {
        if (t.isBlank()) return y
        val p = TextPaint(Paint.ANTI_ALIAS_FLAG).apply { color = Color.BLACK; textSize = tam; typeface = if (negrita) Typeface.DEFAULT_BOLD else Typeface.DEFAULT }
        val l = StaticLayout.Builder.obtain(t, 0, t.length, p, ancho.toInt()).setMaxLines(max).setEllipsize(android.text.TextUtils.TruncateAt.END)
            .setAlignment(if (centrado) Layout.Alignment.ALIGN_CENTER else Layout.Alignment.ALIGN_NORMAL).build()
        c.save(); c.translate(x, y); l.draw(c); c.restore(); return y + l.height
    }

    /** Dibuja una etiqueta en el lienzo (puntos PDF). Público para la prueba. */
    fun dibujar(c: Canvas, d: Datos, n: Int, total: Int, textos: Map<String, String>) {
        val m = 12f; val w = ANCHO - 2 * m
        val negro = Paint(Paint.ANTI_ALIAS_FLAG).apply { color = Color.BLACK }
        val linea = Paint(Paint.ANTI_ALIAS_FLAG).apply { color = Color.BLACK; style = Paint.Style.STROKE; strokeWidth = 1.2f }
        c.drawColor(Color.WHITE)
        // cabecera: empresa y bulto
        c.drawRect(0f, 0f, ANCHO, 34f, negro)
        val bl = Paint(Paint.ANTI_ALIAS_FLAG).apply { color = Color.WHITE; textSize = 13f; typeface = Typeface.DEFAULT_BOLD }
        c.drawText(d.empresa.take(28), m, 22f, bl)
        val bulto = "$n / $total"; val bw = bl.measureText(bulto); c.drawText(bulto, ANCHO - m - bw, 22f, bl)
        // guía y código de barras
        var y = 42f
        y = texto(c, (textos["guia"] ?: "GUÍA") + "  " + d.numero, m, y, w, 15f, true, 1)
        val anchos = code128(d.numero)
        if (anchos.isNotEmpty()) { val tot = anchos.sum().toFloat(); val u = w / tot; var x = m
            anchos.forEachIndexed { i, a -> if (i % 2 == 0) c.drawRect(x, y + 3f, x + a * u, y + 52f, negro); x += a * u } }
        y += 58f
        c.drawLine(m, y, ANCHO - m, y, linea); y += 6f
        // de / para
        y = texto(c, textos["desde"] ?: "DESDE", m, y, w, 8f, true, 1)
        y = texto(c, d.origen, m, y, w, 12f, true, 1)
        y = texto(c, d.origenDir, m, y, w, 9f, false, 2) + 4f
        c.drawRect(m - 2f, y, ANCHO - m + 2f, y + 2f, negro); y += 6f
        y = texto(c, textos["para"] ?: "PARA", m, y, w, 9f, true, 1)
        y = texto(c, d.destino, m, y, w, 17f, true, 2)
        y = texto(c, d.destinoDir, m, y, w, 10f, false, 2)
        y = texto(c, d.cliente, m, y + 2f, w, 11f, true, 1) + 4f
        c.drawLine(m, y, ANCHO - m, y, linea); y += 6f
        // detalle a la izquierda, QR a la derecha
        val q = 104f; val ancIzq = w - q - 8f
        val ini = y
        fun fila(k: String, v: String) { if (v.isNotBlank()) { y = texto(c, (textos[k] ?: k.uppercase()) + ": " + v, m, y, ancIzq, 9f, false, 2) + 2f } }
        fila("precintos", d.precintos.joinToString(", ")); fila("carga", d.carga); fila("peso", d.peso); fila("placa", d.placa); fila("fecha", d.fecha)
        if (d.enlace.isNotBlank()) qr(d.enlace, 300)?.let { b -> c.drawBitmap(b, null, RectF(ANCHO - m - q, ini, ANCHO - m, ini + q), null)
            texto(c, textos["rastrear"] ?: "", ANCHO - m - q, ini + q + 2f, q, 7f, false, 2, true) }
        // pie
        texto(c, (textos["bulto"] ?: "") + " $n / $total", m, ALTO - 22f, w, 10f, true, 1, true)
        c.drawRect(1f, 1f, ANCHO - 1f, ALTO - 1f, linea)
    }

    /** PDF con [total] etiquetas (una por página de 10 × 15 cm). */
    fun pdf(ctx: Context, d: Datos, total: Int): File {
        val textos = mapOf("guia" to ctx.getString(R.string.et_guia), "desde" to ctx.getString(R.string.et_desde), "para" to ctx.getString(R.string.et_para),
            "precintos" to ctx.getString(R.string.precintos), "carga" to ctx.getString(R.string.carga), "peso" to ctx.getString(R.string.et_peso),
            "placa" to ctx.getString(R.string.et_placa), "fecha" to ctx.getString(R.string.et_fecha), "rastrear" to ctx.getString(R.string.et_rastrear), "bulto" to ctx.getString(R.string.et_bulto))
        val doc = PdfDocument()
        for (i in 1..total) { val p = doc.startPage(PdfDocument.PageInfo.Builder(ANCHO.toInt() + 1, ALTO.toInt() + 1, i).create()); dibujar(p.canvas, d, i, total, textos); doc.finishPage(p) }
        val f = File(File(ctx.cacheDir, "etiquetas").apply { mkdirs() }, "Etiquetas_" + d.numero.filter { it.isLetterOrDigit() || it == '-' } + ".pdf")
        f.outputStream().use { doc.writeTo(it) }; doc.close(); return f
    }

    /** Manda el PDF al sistema de impresión de Android con papel de 10 × 15 cm. */
    fun imprimir(ctx: Context, f: File, nombre: String) {
        val pm = ctx.getSystemService(Context.PRINT_SERVICE) as PrintManager
        val atr = PrintAttributes.Builder().setMediaSize(PrintAttributes.MediaSize("etiqueta_100x150", "10 × 15 cm", 3937, 5906))
            .setMinMargins(PrintAttributes.Margins.NO_MARGINS).setColorMode(PrintAttributes.COLOR_MODE_MONOCHROME).build()
        pm.print(nombre, object : PrintDocumentAdapter() {
            override fun onLayout(o: PrintAttributes?, n: PrintAttributes?, cs: CancellationSignal?, cb: LayoutResultCallback, extras: Bundle?) {
                if (cs?.isCanceled == true) { cb.onLayoutCancelled(); return }
                cb.onLayoutFinished(PrintDocumentInfo.Builder(f.name).setContentType(PrintDocumentInfo.CONTENT_TYPE_DOCUMENT).build(), true) }
            override fun onWrite(p: Array<out PageRange>?, dest: ParcelFileDescriptor, cs: CancellationSignal?, cb: WriteResultCallback) {
                try { f.inputStream().use { i -> java.io.FileOutputStream(dest.fileDescriptor).use { o -> i.copyTo(o) } }; cb.onWriteFinished(arrayOf(PageRange.ALL_PAGES)) }
                catch (e: Exception) { cb.onWriteFailed(e.message) } }
        }, atr)
    }

    /** Comparte el PDF (WhatsApp, correo, la app de la impresora, guardar…). */
    fun compartir(ctx: Context, f: File) {
        val u = androidx.core.content.FileProvider.getUriForFile(ctx, ctx.packageName + ".fotos", f)
        ctx.startActivity(android.content.Intent.createChooser(android.content.Intent(android.content.Intent.ACTION_SEND).setType("application/pdf")
            .putExtra(android.content.Intent.EXTRA_STREAM, u).addFlags(android.content.Intent.FLAG_GRANT_READ_URI_PERMISSION), f.name))
    }
}
