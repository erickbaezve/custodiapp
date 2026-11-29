package com.custodiapp.campo.data

import android.content.Context
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.suspendCancellableCoroutine
import kotlinx.coroutines.withContext
import org.json.JSONArray
import org.json.JSONObject
import java.io.File
import kotlin.coroutines.resume

/**
 * 1.5.36 (pedido del dueño: «el mapa de la ruta se debe precargar antes de iniciar el servicio para que en la vía sin señal pueda navegar»).
 * Antes de salir, la app guarda en el teléfono:
 *  - la ruta por carretera de la salida a la entrega, con sus maniobras (r=nav_ruta), para la navegación;
 *  - los mosaicos del mapa a lo largo de esa ruta (zoom 11 a 15, solo el corredor, con tope), para que el mapa se vea sin datos.
 * La navegación usa la ruta guardada cuando no hay señal.
 */
object MapaSinSenal {
    private const val ZMIN = 11; private const val ZMAX = 15; private const val TOPE = 2500
    private fun dir(ctx: Context) = File(ctx.filesDir, "rutas").apply { mkdirs() }
    private fun archivo(ctx: Context, sid: String) = File(dir(ctx), sid.replace(Regex("[^A-Za-z0-9_-]"), "") + ".json")

    fun guardarRuta(ctx: Context, sid: String, j: JSONObject) { try { archivo(ctx, sid).writeText(JSONObject(j.toString()).put("_t", System.currentTimeMillis()).toString()) } catch (e: Exception) {} }
    fun rutaGuardada(ctx: Context, sid: String): JSONObject? = try { archivo(ctx, sid).takeIf { it.exists() }?.let { JSONObject(it.readText()) } } catch (e: Exception) { null }
    /** Estado para mostrar: null (no aplica), "guardando", "listo", "sin" (no se pudo). */
    val estado = mutableMapOf<String, String>()

    /** Puntos de salida y entrega del servicio (coordenadas exactas o, si no, las de la ciudad del catálogo). */
    fun extremos(docs: JSONObject, s: Servicio): Pair<Pair<Double, Double>, Pair<Double, Double>>? {
        val a = parCoords(s.origenCoords) ?: parCoords(coordCiudad(docs, s.origen)); val b = parCoords(s.destinoCoords) ?: parCoords(coordCiudad(docs, s.destino))
        return if (a != null && b != null) a to b else null
    }

    /**
     * Guarda ruta y mapa del servicio si aún no están (o si la ruta tiene más de 2 días). Se llama al abrir el servicio antes de salir
     * y al iniciar la ruta. No hace nada sin coordenadas de salida y entrega.
     */
    suspend fun precargar(ctx: Context, docs: JSONObject, s: Servicio) {
        if (s.estado == "entregado" || estado[s.id] == "guardando") return
        val (a, b) = extremos(docs, s) ?: return
        val previa = rutaGuardada(ctx, s.id)
        if (previa != null && System.currentTimeMillis() - previa.optLong("_t") < 48 * 3600_000L && estado[s.id] == "listo") return
        estado[s.id] = "guardando"
        try {
            val j = previa?.takeIf { System.currentTimeMillis() - it.optLong("_t") < 48 * 3600_000L }
                ?: Campo.api.post("nav_ruta", JSONObject().put("servicioId", s.id).put("desde", JSONArray().put(a.first).put(a.second)).put("hasta", JSONArray().put(b.first).put(b.second)), 30000).also { guardarRuta(ctx, s.id, it) }
            val pts = rutaDe(j).puntos.ifEmpty { listOf(a, b) }
            estado[s.id] = if (bajarMosaicos(ctx, pts)) "listo" else "sin"
        } catch (e: Exception) { estado[s.id] = if (previa != null) "listo" else "sin" }
    }

    /** Baja los mosaicos del corredor de la ruta (osmdroid los guarda en su caché y el mapa los usa sin datos). */
    private suspend fun bajarMosaicos(ctx: Context, pts: List<Pair<Double, Double>>): Boolean = withContext(Dispatchers.Main) {
        try {
            com.custodiapp.campo.ui.MapaBase.preparar(ctx)
            val paso = maxOf(1, pts.size / 600)
            val G = ArrayList(pts.filterIndexed { i, _ -> i % paso == 0 || i == pts.lastIndex }.map { org.osmdroid.util.GeoPoint(it.first, it.second) })
            val cm = org.osmdroid.tileprovider.cachemanager.CacheManager(com.custodiapp.campo.ui.MapaBase.osm, org.osmdroid.tileprovider.modules.SqlTileWriter(), ZMIN, ZMAX)
            var zmax = ZMAX; while (zmax > ZMIN && cm.possibleTilesCovered(G, ZMIN, zmax) > TOPE) zmax--
            suspendCancellableCoroutine { c ->
                cm.downloadAreaAsyncNoUI(ctx, G, ZMIN, zmax, object : org.osmdroid.tileprovider.cachemanager.CacheManager.CacheManagerCallback {
                    override fun onTaskComplete() { if (c.isActive) c.resume(true) }
                    override fun onTaskFailed(errors: Int) { if (c.isActive) c.resume(errors < 20) }
                    override fun updateProgress(progress: Int, currentZoomLevel: Int, zoomMin: Int, zoomMax: Int) {}
                    override fun downloadStarted() {}
                    override fun setPossibleTilesInArea(total: Int) {}
                })
            }
        } catch (e: Throwable) { false }
    }
}
