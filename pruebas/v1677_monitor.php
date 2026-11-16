<?php
// 1.6.77 (auditoría §6): monitoreo y limpieza del historial GPS. Uso: php pruebas/v1677_monitor.php <carpeta srv del servidor de pruebas>
$srv = $argv[1] ?? ''; if (!is_file($srv . '/datos/sin_captcha.txt')) exit("Solo en el servidor de pruebas.\n");
chdir($srv); require 'lib/auth.php'; require_once 'lib/monitor.php'; $ok = 0; $mal = 0;
$T = function ($n, $c, $x = '') use (&$ok, &$mal) { if ($c) { $ok++; echo "  ✓ $n\n"; } else { $mal++; echo "  ✗ $n " . json_encode($x, JSON_UNESCAPED_UNICODE) . "\n"; } };
migrar(); $ix = es_sqlite() ? q("SELECT name FROM sqlite_master WHERE type='index' AND name='gps_pos_t'")->fetch() : q("SHOW INDEX FROM gps_posiciones WHERE Key_name='gps_pos_t'")->fetch();
$T('índice por fecha del historial GPS', (bool) $ix);
$ms = ahora_ms(); q('DELETE FROM gps_posiciones'); for ($i = 0; $i < 12000; $i++) q('INSERT INTO gps_posiciones (imei, t, recibido, lat, lon) VALUES (?,?,?,?,?)', ['86', $ms - ($i % 2 ? 40 : 5) * 86400000 - $i, $ms, 10, -67]);
$n = gps_purgar_auto(true); $q = (int) q1('SELECT COUNT(*) n FROM gps_posiciones')['n'];
$T('borra las posiciones de más de 30 días (por tandas)', $n === 6000 && $q === 6000, [$n, $q]);
$T('no repite la limpieza el mismo día', gps_purgar_auto() === 0);
ajuste_guardar('respaldo_ultimo', (string) (time() - 3 * 86400)); ajuste_guardar('cron_ultimo', (string) (time() - 5 * 3600)); q("DELETE FROM ajustes WHERE clave LIKE 'mon_av:%'");
$P = monitor_revisar(true);
$T('detecta respaldo atrasado', isset($P['respaldo_atrasado']), $P); $T('detecta cron detenido', isset($P['cron_detenido']), $P);
$T('queda en la bitácora', (int) q1("SELECT COUNT(*) n FROM auditoria WHERE accion IN ('monitor_respaldo_atrasado','monitor_cron_detenido')")['n'] >= 2);
$antes = (int) q1("SELECT COUNT(*) n FROM auditoria WHERE accion LIKE 'monitor_%'")['n']; monitor_revisar(true);
$T('no repite el aviso antes de 12 h', (int) q1("SELECT COUNT(*) n FROM auditoria WHERE accion LIKE 'monitor_%'")['n'] === $antes);
ajuste_guardar('respaldo_ultimo', (string) time()); ajuste_guardar('cron_ultimo', (string) time()); $P = monitor_revisar(true);
$T('todo en orden al corregirse', !isset($P['respaldo_atrasado']) && !isset($P['cron_detenido']), $P);
echo "\n$ok correctas, $mal fallidas\n"; exit($mal ? 1 : 0);
