package com.custodiapp.campo.data

import android.content.Context
import androidx.work.CoroutineWorker
import androidx.work.ExistingPeriodicWorkPolicy
import androidx.work.PeriodicWorkRequestBuilder
import androidx.work.WorkManager
import androidx.work.WorkerParameters
import java.util.concurrent.TimeUnit

/**
 * 1.5.17: avisos de la sala con la app cerrada. Cada 15 minutos (lo mínimo que permite Android) sincroniza y avisa:
 * reportes por aprobar, mensajes, solicitudes, minutas (coordinador) y servicios sin reportar.
 */
class Vigilante(ctx: Context, p: WorkerParameters) : CoroutineWorker(ctx, p) {
    override suspend fun doWork(): Result {
        return try {
            Campo.iniciar(applicationContext)
            if (!Campo.esSala() || Campo.almacen.rol == "visitante") return Result.success()
            Campo.sincronizar()
            Vigia.avisarSinReportar(applicationContext)
            Result.success()
        } catch (x: Exception) { Result.retry() }
    }
    companion object {
        fun programar(ctx: Context) = WorkManager.getInstance(ctx).enqueueUniquePeriodicWork("vigilante_sala", ExistingPeriodicWorkPolicy.KEEP,
            PeriodicWorkRequestBuilder<Vigilante>(15, TimeUnit.MINUTES).build())
    }
}
