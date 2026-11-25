<?php
/* 1.9.73: recorrido real de un servicio (mapa del correo, PDF y link público). Junta las posiciones de todos sus equipos GPS (el del
   camión por placa y el teléfono del custodio asignado), solo entre la salida y la entrega, en orden; no mezcla equipos ajenos; reduce
   a un máximo de puntos; y sin GPS usa los reportes con coordenadas. Sirve con SQLite o MySQL/MariaDB. Uso: php pruebas/v1973_recorrido.php <srv> */
$srv = realpath($argv[1]); chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/gps.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$X = 'rc' . getmypid(); $sid = 's' . $X; $ahora = ahora_ms(); $h = 3600000; $imeis = [$X . 'cam', $X . 'tel', $X . 'otro'];
try {
  esquema_gps_asig();
  $tx = tx_ini(); doc_put('servicios/' . $sid, ['numero' => 'G-' . $X, 'placa' => 'P' . $X, 'inicioRuta' => gmdate('c', (int) (($ahora - 10 * $h) / 1000)), 'escolta' => ['nombre' => 'Custodio', 'escId' => 'E' . $X]], 'prueba'); if ($tx) tx_ok();
  q('INSERT INTO gps_dispositivos (id, imei, nombre, protocolo, placa, activo, creado) VALUES (?,?,?,?,?,1,?)', [nuevo_id(), $imeis[0], 'Camión', 'webhook', 'P' . $X, $ahora]);
  q('INSERT INTO gps_dispositivos (id, imei, nombre, protocolo, activo, creado, asig_tipo, asig_id) VALUES (?,?,?,?,1,?,?,?)', [nuevo_id(), $imeis[1], 'Teléfono', 'app', $ahora, 'escolta', 'E' . $X]);
  q('INSERT INTO gps_dispositivos (id, imei, nombre, protocolo, placa, activo, creado) VALUES (?,?,?,?,?,1,?)', [nuevo_id(), $imeis[2], 'Otro', 'webhook', 'OTRA' . $X, $ahora]);
  $pos = function ($imei, $t, $la, $lo) { q('INSERT INTO gps_posiciones (imei, t, recibido, lat, lon) VALUES (?,?,?,?,?)', [$imei, $t, $t, $la, $lo]); };
  $pos($imeis[0], $ahora - 20 * $h, 1.0, 1.0);            // antes de la salida: no cuenta
  $pos($imeis[0], $ahora - 9 * $h, 3.1, -76.1); $pos($imeis[1], $ahora - 7 * $h, 3.5, -75.5); $pos($imeis[0], $ahora - 5 * $h, 4.0, -75.0); $pos($imeis[1], $ahora - 2 * $h, 4.4, -74.6);
  $pos($imeis[2], $ahora - 4 * $h, 9.9, 9.9);              // equipo ajeno
  $R = gps_recorrido_servicio($sid);
  $T('junta el GPS del camión (placa) y el teléfono del custodio asignado, en orden de tiempo', $R === [[3.1, -76.1], [3.5, -75.5], [4.0, -75.0], [4.4, -74.6]]);
  $T('no incluye posiciones de antes de la salida ni de equipos ajenos', !in_array([1.0, 1.0], $R, true) && !in_array([9.9, 9.9], $R, true));
  for ($i = 0; $i < 900; $i++) $pos($imeis[0], $ahora - 4 * $h + $i * 1000, 4.0 + $i / 10000, -75.0);
  $R2 = gps_recorrido_servicio($sid, 400);
  $T('con muchas posiciones se reduce a 400 puntos, manteniendo el primero y el último', count($R2) === 400 && $R2[0] === [3.1, -76.1] && end($R2) === [4.4, -74.6]);
  $sid2 = 's2' . $X; $tx = tx_ini(); doc_put('servicios/' . $sid2, ['numero' => 'G2', 'placa' => 'SINGPS' . $X, 'inicioRuta' => gmdate('c', (int) (($ahora - 5 * $h) / 1000))], 'prueba');
  doc_put('servicios/' . $sid2 . '/reportes/a', ['t' => gmdate('c', (int) (($ahora - 4 * $h) / 1000)), 'coords' => '5.1, -70.1'], 'prueba'); doc_put('servicios/' . $sid2 . '/reportes/b', ['t' => gmdate('c', (int) (($ahora - 3 * $h) / 1000)), 'coords' => ''], 'prueba');
  doc_put('servicios/' . $sid2 . '/reportes/c', ['t' => gmdate('c', (int) (($ahora - 1 * $h) / 1000)), 'coords' => '5.3,-70.3'], 'prueba'); if ($tx) tx_ok();
  $T('sin GPS usa los reportes con coordenadas (los que no tienen se saltan)', gps_recorrido_servicio($sid2) === [[5.1, -70.1], [5.3, -70.3]]);
  $T('un servicio que no existe devuelve vacío', gps_recorrido_servicio('noexiste' . $X) === []);
} catch (Throwable $e) { $T('error inesperado: ' . $e->getMessage(), false); }
finally {
  foreach ($imeis as $im) { q('DELETE FROM gps_posiciones WHERE imei=?', [$im]); q('DELETE FROM gps_dispositivos WHERE imei=?', [$im]); }
  $tx = tx_ini(); foreach (['a', 'b', 'c'] as $k) doc_put('servicios/s2' . $X . '/reportes/' . $k, null, 'prueba'); doc_put('servicios/' . $sid, null, 'prueba'); doc_put('servicios/s2' . $X, null, 'prueba'); if ($tx) tx_ok();
}
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
