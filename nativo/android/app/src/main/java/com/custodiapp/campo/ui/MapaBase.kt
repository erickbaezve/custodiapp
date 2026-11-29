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
    private val claro = XYTileSource("CartoVoyager", 0, 20, 256, ".png", arrayOf(
        "https://a.basemaps.cartocdn.com/rastertiles/voyager/", "https://b.basemaps.cartocdn.com/rastertiles/voyager/", "https://c.basemaps.cartocdn.com/rastertiles/voyager/"), "© OpenStreetMap © CARTO")
    private val oscuro = XYTileSource("CartoOscuro", 0, 20, 256, ".png", arrayOf(
        "https://a.basemaps.cartocdn.com/dark_all/", "https://b.basemaps.cartocdn.com/dark_all/", "https://c.basemaps.cartocdn.com/dark_all/"), "© OpenStreetMap © CARTO")

    fun preparar(c: Context) {
        val cf = Configuration.getInstance()
        cf.load(c, c.getSharedPreferences("osmdroid", Context.MODE_PRIVATE))
        val base = File(c.cacheDir, "mapa").apply { mkdirs() }
        cf.osmdroidBasePath = base; cf.osmdroidTileCache = File(base, "mosaicos").apply { mkdirs() }
        cf.userAgentValue = "Custodiapp/" + com.custodiapp.campo.BuildConfig.VERSION_NAME + " (Android; " + c.packageName + ")"
    }

    /** Un MapView listo: mosaicos que cargan, gestos con dos dedos y sin botones de zoom. */
    fun nuevo(c: Context, noche: Boolean): MapView { preparar(c)
        return MapView(c).apply { setTileSource(if (noche) oscuro else claro); setMultiTouchControls(true); isTilesScaledToDpi = true
            zoomController.setVisibility(org.osmdroid.views.CustomZoomButtonsController.Visibility.NEVER); minZoomLevel = 3.0 } }
}
