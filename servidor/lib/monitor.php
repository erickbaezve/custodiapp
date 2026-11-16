<?php
/* 1.6.77 (auditoría §6): monitoreo del servidor y limpieza del historial GPS.
   monitor_revisar(): cada 30 min (cron o al usar el sistema) revisa disco, respaldos, correos atascados, errores repetidos,
   la tarea programada y la memoria de PHP; si algo falla avisa a los coordinadores por Telegram y correo (máx. 1 aviso cada 12 h por tipo).
   gps_purgar_auto(): una vez al día borra las posiciones GPS más viejas que «gps_dias» (Limpieza; por defecto 30), por tandas,
   aunque la limpieza general esté en «manual» (antes el historial GPS crecía sin límite). */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/avisos.php';

function monitor_memoria_mb() { $v = trim((string) ini_get('memory_limit')); if ($v === '' || $v === '-1') return 99999; $n = (float) $v; $u = strtoupper(substr($v, -1)); return $u === 'G' ? $n * 1024 : ($u === 'K' ? $n / 1024 : ($u === 'M' ? $n : $n / 1048576)); }
function monitor_revisar($forzar = false) {
    if (!$forzar && (int) ajuste('mon_ult', 0) > time() - 1800) return json_decode((string) ajuste('mon_estado', ''), true)['p'] ?? [];
    ajuste_guardar('mon_ult', (string) time()); $P = [];
    $base = realpath(__DIR__ . '/..'); $lib = @disk_free_space($base); $tot = @disk_total_space($base);
    if ($lib !== false && $tot) { if ($lib < 2 * 1073741824 || $lib / $tot < 0.08) $P['disco_lleno'] = str_replace(['%1', '%2'], [round($lib / 1073741824, 1), round($lib * 100 / $tot)], 'Quedan %1 GB libres (%2 %).'); }
    $r = (int) ajuste('respaldo_ultimo', 0); if ($r && $r < time() - 48 * 3600) $P['respaldo_atrasado'] = str_replace('%', round((time() - $r) / 3600), 'El último respaldo es de hace % horas.');
    try { $n = (int) q1("SELECT COUNT(*) n FROM correos WHERE estado<>'enviado' AND creado < ?", [ahora_ms() - 3600000])['n']; if ($n >= 5) $P['correos_atascados'] = str_replace('%', $n, '% correos sin enviar desde hace más de 1 hora.'); } catch (Throwable $e) {}
    try { $n = (int) q1("SELECT COUNT(*) n FROM auditoria WHERE accion='error_sistema' AND t > ?", [ahora_ms() - 3600000])['n']; if ($n >= 10) $P['errores_frecuentes'] = str_replace('%', $n, '% errores del sistema en la última hora.'); } catch (Throwable $e) {}
    $c = (int) ajuste('cron_ultimo', 0); if ($c && $c < time() - 3 * 3600) $P['cron_detenido'] = str_replace('%', round((time() - $c) / 3600), 'La tarea programada (cron.php) no corre desde hace % horas.');
    if (monitor_memoria_mb() < 256) $P['memoria_php'] = str_replace('%', ini_get('memory_limit'), 'memory_limit de PHP es % (recomendado 256M o más).');
    $N = ['disco_lleno' => 'El disco del servidor está casi lleno', 'respaldo_atrasado' => 'Los respaldos automáticos están atrasados', 'correos_atascados' => 'Hay correos sin enviar', 'errores_frecuentes' => 'Se repiten errores del sistema', 'cron_detenido' => 'La tarea programada no está corriendo', 'memoria_php' => 'La memoria de PHP es baja'];
    foreach ($P as $k => $det) { $kk = 'mon_av:' . $k; if ((int) ajuste($kk, 0) > time() - 12 * 3600) continue; ajuste_guardar($kk, (string) time()); auditar('monitor_' . $k, $det, null, 'aviso'); if ($k !== 'memoria_php') aviso_critico('monitor_' . $k, $N[$k] . ': ' . $det); }
    ajuste_guardar('mon_estado', json_encode(['t' => time(), 'p' => $P], JSON_UNESCAPED_UNICODE));
    return $P;
}
function gps_purgar_auto($forzar = false) {
    if (!$forzar && (int) ajuste('gps_purga_dia', 0) > time() - 86000) return 0;
    ajuste_guardar('gps_purga_dia', (string) time());
    require_once __DIR__ . '/limpieza.php'; $dias = max(7, (int) (limpieza_cfg()['gps_dias'] ?? 30)); $lim = ahora_ms() - $dias * 86400000; $tot = 0; $t0 = microtime(true);
    try { do { $n = es_sqlite() ? q('DELETE FROM gps_posiciones WHERE id IN (SELECT id FROM gps_posiciones WHERE t < ? LIMIT 5000)', [$lim])->rowCount() : q('DELETE FROM gps_posiciones WHERE t < ? LIMIT 5000', [$lim])->rowCount(); $tot += $n; } while ($n === 5000 && microtime(true) - $t0 < 20); } catch (Throwable $e) { error_log('[rcc] gps purga: ' . $e->getMessage()); }
    if ($tot) auditar('gps_purgado', str_replace(['%1', '%2'], [$tot, $dias], '%1 posiciones de más de %2 días'));
    return $tot;
}
