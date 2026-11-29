package com.custodiapp.campo.ui

import android.content.Context
import org.osmdroid.config.Configuration
import org.osmdroid.tileprovider.tilesource.XYTileSource
import org.osmdroid.views.MapView
import java.io.File

/**
 * 1.5.24: el mapa salía en blanco (solo la cuadrícula): osmdroid guardaba los mosaicos en una carpeta que Android ya no deja usar
 * y los pedía a los servidores de OpenStreetMap, que rechazan a muchas apps. Ahora: carpeta propia de la app, nombre de la app en las
 * peticiones y mapas de CARTO (datos de OpenStreetMap), claro u oscuro según el tema.
 */
object MapaBase {
    // 1.5.25: CARTO pide clave («API KEY REQUIRED» sobre el mapa): se usan los mosaicos de OpenStreetMap, como la web.
    // En modo oscuro se invierten los colores del mapa (como el modo noche de Google Maps).
    internal val osm = XYTileSource("OSM", 0, 19, 256, ".png", arrayOf("https://tile.openstreetmap.org/"), "© OpenStreetMap")

    /** Mapa de noche: colores invertidos y algo más oscuros (el agua y las calles quedan legibles). */
    private fun noche() = android.graphics.ColorMatrixColorFilter(android.graphics.ColorMatrix(floatArrayOf(
        -0.85f, 0f, 0f, 0f, 235f,   0f, -0.85f, 0f, 0f, 240f,   0f, 0f, -0.85f, 0f, 250f,   0f, 0f, 0f, 1f, 0f)))

    fun preparar(c: Context) {
        val cf = Configuration.getInstance()
        cf.load(c, c.getSharedPreferences("osmdroid", Context.MODE_PRIVATE))
        val base = File(c.cacheDir, "mapa").apply { mkdirs() }
        cf.osmdroidBasePath = base; cf.osmdroidTileCache = File(base, "mosaicos").apply { mkdirs() }
        cf.userAgentValue = "Custodiapp/" + com.custodiapp.campo.BuildConfig.VERSION_NAME + " (Android; " + c.packageName + ")"
    }

    /** Un MapView listo: mosaicos que cargan, gestos con dos dedos y sin botones de zoom. */
    fun nuevo(c: Context, noche: Boolean): MapView { preparar(c)
        return MapView(c).apply { setTileSource(osm); setMultiTouchControls(true); isTilesScaledToDpi = true
            zoomController.setVisibility(org.osmdroid.views.CustomZoomButtonsController.Visibility.NEVER); minZoomLevel = 3.0
            if (noche) overlayManager.tilesOverlay.setColorFilter(noche()) } }
}
