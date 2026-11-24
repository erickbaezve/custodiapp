<?php
/* 1.9.72 (GPS-09): eventos de paradas con posiciones antiguas. Comprueba que:
   - una posición más vieja que otra ya evaluada para el servicio (de cualquiera de sus equipos) no anota llegada ni salida;
   - una posición anterior al inicio de la ruta no anota nada;
   - la salida siempre es posterior a la llegada (nunca tiempo negativo);
   - las paradas se escriben sobre el servicio releído: no se pierde un cambio hecho mientras tanto (ni el estado ni otros campos);
   - con procesos SIMULTÁNEOS reales (posiciones de varios equipos a la vez y un cambio del coordinador) no se pierde nada.
   Sirve con SQLite o MySQL/MariaDB (según el config.local.php de <srv>). Uso: php pruebas/v1972_paradas.php <srv> */
ob_start(); $srv = realpath($argv[1]); chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/gps.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
echo '      motor: ' . db()->getAttribute(PDO::ATTR_DRIVER_NAME) . "\n";
$X = 'p' . getmypid() . bin2hex(random_bytes(2)); $min = 60000; $ahora = ahora_ms(); $creados = [];
$parada = '4.600000,-74.080000'; $cerca = [4.6005, -74.0802]; $lejos = [4.62, -74.10]; // ~60 m y ~3 km
$nuevo = function ($ini, $extra = []) use ($X, $parada, &$creados) { $sid = $X . count($creados); $creados[] = $sid;
  $tx = tx_ini(); doc_put('servicios/' . $sid, $extra + ['numero' => 'P-' . $sid, 'estado' => 'en ruta', 'inicioRuta' => gmdate('c', (int) ($ini / 1000)), 'paradasP' => [['nombre' => 'Bodega', 'coords' => $parada]]], 'prueba'); if ($tx) tx_ok(); return $sid; };
$pos = function ($sid, $ll, $t) { $s = doc_get('servicios/' . $sid); return gps_paradas($sid, $s, $ll[0], $ll[1], $t); };
$est = fn($sid) => (doc_get('servicios/' . $sid)['paradasEst'][0] ?? []);
try {
  // 1) orden: llega, una posición vieja lejos no anota salida, una nueva lejos sí
  $sid = $nuevo($ahora - 60 * $min);
  $pos($sid, $cerca, $ahora - 30 * $min);
  $T('una posición junto a la parada anota la llegada', ($est($sid)['llego'] ?? 0) === $ahora - 30 * $min);
  $pos($sid, $lejos, $ahora - 40 * $min);
  $T('una posición MÁS VIEJA que la llegada y lejos no anota la salida (antes quedaba «salió» antes de «llegó»)', empty($est($sid)['salio']));
  $pos($sid, $lejos, $ahora - 10 * $min);
  $e = $est($sid); $T('una posición nueva y lejos anota la salida, posterior a la llegada', ($e['salio'] ?? 0) === $ahora - 10 * $min && $e['salio'] > $e['llego']);
  // 2) dos equipos del mismo servicio: el punto atrasado del segundo no cuenta
  $sid = $nuevo($ahora - 60 * $min);
  $pos($sid, $lejos, $ahora - 5 * $min);          // camión, reciente, lejos
  $pos($sid, $cerca, $ahora - 20 * $min);         // teléfono del custodio: punto guardado sin señal, más viejo
  $T('el punto atrasado de otro equipo del servicio no anota una llegada vieja', empty($est($sid)['llego']));
  $T('la marca de la última posición evaluada es la más nueva', (int) ajuste('gpspar:' . $sid, 0) === $ahora - 5 * $min);
  // 3) posición anterior al inicio de la ruta (equipo que guardó puntos de antes del servicio)
  $sid = $nuevo($ahora - 30 * $min);
  $pos($sid, $cerca, $ahora - 3 * 60 * $min);
  $T('una posición anterior al inicio de la ruta no anota la llegada', empty($est($sid)['llego']));
  $pos($sid, $cerca, $ahora - 2 * $min);
  $T('después, una posición válida sí la anota', ($est($sid)['llego'] ?? 0) === $ahora - 2 * $min);
  // 4) escritura sobre el servicio releído: un cambio hecho después de leer no se pierde
  $sid = $nuevo($ahora - 60 * $min); $viejo = doc_get('servicios/' . $sid);
  $tx = tx_ini(); $s2 = $viejo; $s2['estado'] = 'entregado'; $s2['obs'] = 'cambio del coordinador'; doc_put('servicios/' . $sid, $s2, 'prueba'); if ($tx) tx_ok();
  gps_paradas($sid, $viejo, $cerca[0], $cerca[1], $ahora - 1 * $min); $f = doc_get('servicios/' . $sid);
  $T('con el servicio leído antes, el GPS no deshace el «entregado» ni otros cambios hechos mientras tanto', ($f['estado'] ?? '') === 'entregado' && ($f['obs'] ?? '') === 'cambio del coordinador');
  $T('y en un servicio ya entregado no se anotan paradas', empty($f['paradasEst'][0]['llego']));
  $sid = $nuevo($ahora - 60 * $min); $pos($sid, $cerca, $ahora - 3 * $min); $c = doc_get('servicios/' . $sid)['_c']['paradasEst'] ?? null;
  $T('las paradas quedan marcadas como escritas por el GPS (la app no las pisa al guardar con datos viejos)', is_array($c) && ($c[1] ?? '') === 'gps');
  $vivo = gps_servicio_tx($sid, function ($x) { $x['gpsVivo'] = ['ms' => 1]; return $x; });
  $T('gps_servicio_tx guarda sobre el servicio releído y conserva lo demás', ($vivo['paradasEst'][0]['llego'] ?? 0) === $ahora - 3 * $min && ($vivo['gpsVivo']['ms'] ?? 0) === 1);
  // 5) procesos SIMULTÁNEOS: 12 posiciones de 3 equipos (cerca y lejos, en desorden) + el coordinador cambia el servicio
  $sid = $nuevo($ahora - 120 * $min); $tmp = sys_get_temp_dir() . '/rcc_par_' . $X . '.php';
  file_put_contents($tmp, '<?php chdir(' . var_export($srv, true) . '); require "lib/auth.php"; require_once "lib/docs.php"; require_once "lib/gps.php";
    [$_, $sid, $la, $lo, $t, $obs] = $argv; usleep(random_int(0, 30000));
    if ($obs === "1") { db_reintentar(function () use ($sid) { $tx = tx_ini(); $s = doc_get("servicios/" . $sid); $s["obs"] = "simultaneo"; doc_put("servicios/" . $sid, $s, "coord"); if ($tx) tx_ok(); }); echo "ok"; exit; }
    try { gps_paradas($sid, doc_get("servicios/" . $sid), (float) $la, (float) $lo, (int) $t); echo "ok"; } catch (Throwable $e) { echo "ERR " . $e->getMessage(); }');
  $L = [];
  for ($i = 0; $i < 12; $i++) { $ll = $i % 3 === 0 ? $lejos : $cerca; $L[] = [$sid, $ll[0], $ll[1], $ahora - (60 - ($i * 7 % 60)) * $min, '0']; }
  $L[] = [$sid, 0, 0, 0, '1'];
  $P = []; foreach ($L as $a) { $pr = proc_open(array_merge(['php', $tmp], array_map('strval', $a)), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $q); $P[] = [$pr, $q]; }
  $sal = []; foreach ($P as [$pr, $q]) { $sal[] = trim(stream_get_contents($q[1]) . stream_get_contents($q[2])); proc_close($pr); }
  @unlink($tmp);
  $f = doc_get('servicios/' . $sid); $e = $f['paradasEst'][0] ?? [];
  $errs = array_filter($sal, fn($x) => $x !== 'ok');
  $T('13 procesos simultáneos sin errores (' . count($errs) . ' con error)', !$errs);
  $T('el cambio del coordinador hecho al mismo tiempo no se perdió', ($f['obs'] ?? '') === 'simultaneo');
  $T('con posiciones simultáneas en desorden: hay llegada y, si hay salida, es posterior', !empty($e['llego']) && (empty($e['salio']) || $e['salio'] > $e['llego']));
  $T('la marca quedó en la posición más nueva que se procesó (ninguna escritura vieja la bajó)', (int) ajuste('gpspar:' . $sid, 0) === max(array_map(fn($a) => (int) $a[3], array_slice($L, 0, 12))));
} catch (Throwable $e) { $T('error inesperado: ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine(), false); }
finally {
  foreach ($creados as $sid) { try { $tx = tx_ini(); doc_put('servicios/' . $sid, null, 'prueba'); if ($tx) tx_ok(); q('DELETE FROM ajustes WHERE clave=? OR clave=?', ['gpspar:' . $sid, 'gpsparav:' . $sid]); } catch (Throwable $e) {} }
}
ob_end_flush(); echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
