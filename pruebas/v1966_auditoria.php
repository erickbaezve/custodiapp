<?php
/* 1.9.66: correcciones de la auditoría de seguridad (servidor).
   GPS-02 un punto atrasado va al recorrido pero no hace retroceder la posición actual · GPS-03 telemetría imposible y odómetro con
   retroceso o salto imposible se descartan (y no cambian el kilometraje del camión) · BAK-01 restaurar un respaldo cierra todas las
   sesiones · AUTH-04 / AUTH-03 se prueban en v1966_auditoria_api.js. Uso: php pruebas/v1966_auditoria.php <srv> */
chdir($argv[1]); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/gps.php'; require_once 'lib/respaldo.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$X = 'a' . getmypid(); $imei = 'aud' . $X;
try {
  esquema_gps_asig(); $t0 = ahora_ms();
  doc_put('camiones/c' . $X, ['placa' => 'AU' . $X, 'kmActual' => 100000], 't');
  q("INSERT INTO gps_dispositivos (id, imei, nombre, protocolo, placa, servicio_id, activo, creado, clave_hash, intervalo) VALUES (?,?,?,?,?,?,1,?,?,1)", [nuevo_id(), $imei, 'Aud', 'traccar', 'AU' . $X, '', $t0, 'x']);
  $D = fn() => q1('SELECT * FROM gps_dispositivos WHERE imei=?', [$imei]);
  gps_punto($D(), $imei, 10.5, -66.9, ['t' => $t0, 'vel' => 40, 'fuente' => 'traccar']);
  gps_punto($D(), $imei, 9.0, -70.0, ['t' => $t0 - 3600000, 'vel' => 30, 'fuente' => 'traccar']); // llega tarde (de hace 1 h)
  $d = $D();
  $T('GPS-02: un punto atrasado no hace retroceder la posición actual del equipo', abs((float) $d['lat'] - 10.5) < 1e-6 && (int) $d['ultimo'] === $t0);
  $T('GPS-02: …pero sí queda guardado en el recorrido', (bool) q1('SELECT 1 AS x FROM gps_posiciones WHERE imei=? AND t=?', [$imei, $t0 - 3600000]));
  gps_punto($D(), $imei, 10.6, -66.8, ['t' => $t0 + 120000, 'vel' => 50, 'fuente' => 'traccar']);
  $T('GPS-02: un punto nuevo sí actualiza la posición actual', abs((float) $D()['lat'] - 10.6) < 1e-6);
  $tl = gps_telem(['fuel' => 150, 'temp1' => 300, 'batteryLevel' => 140, 'odometer' => -5, 'ignition' => true]);
  $T('GPS-03: combustible > 100 %, temperatura 300 °C, batería 140 % y odómetro negativo se descartan', !isset($tl['comb']) && !isset($tl['temp']) && !isset($tl['bat']) && !isset($tl['odo']) && $tl['ign'] === true);
  [$a1] = gps_odo_creible(1000, 900, $t0, $t0 + 60000); [$a2] = gps_odo_creible(1000, 1500, $t0, $t0 + 3600000); [$a3] = gps_odo_creible(1000, 1100, $t0, $t0 + 3600000);
  $T('GPS-03: el odómetro no puede retroceder ni subir 500 km en 1 h; 100 km en 1 h sí', !$a1 && !$a2 && $a3);
  // 1.9.71: la hora de medición va después de la última posición del equipo (t0 + 2 min); antes la prueba pasaba por el error GPS-07
  gps_telem_guardar($D(), $imei, ['odo' => 100500], $t0 + 180000);
  $T('GPS-03: primera lectura creíble del equipo actualiza el kilometraje del camión', (int) doc_get('camiones/c' . $X)['kmActual'] === 100500);
  gps_telem_guardar($D(), $imei, ['odo' => 180000], $t0 + 240000);
  $T('GPS-03: un salto imposible no cambia el kilometraje del camión y queda en la auditoría', (int) doc_get('camiones/c' . $X)['kmActual'] === 100500 && (bool) q1("SELECT 1 AS x FROM auditoria WHERE accion='gps_odometro_rechazado' AND detalle LIKE ?", ['%' . $imei . '%']));
  q('UPDATE gps_dispositivos SET telem=NULL WHERE imei=?', [$imei]); doc_put('camiones/c' . $X, ['placa' => 'AU' . $X, 'kmActual' => 100000], 't');
  gps_telem_guardar($D(), $imei, ['odo' => 250000], $t0 + 300000);
  $T('GPS-03: un equipo nuevo que marca muy distinto al kilometraje cargado no lo cambia (queda para revisar)', (int) doc_get('camiones/c' . $X)['kmActual'] === 100000);
  // BAK-01
  $u = q1("SELECT id FROM usuarios LIMIT 1"); $tk = hash('sha256', 'x' . $X);
  q('INSERT INTO sesiones (token_hash, usuario_id, creado, expira, agente, visto, ip) VALUES (?,?,?,?,?,?,?)', [$tk, $u['id'], ahora_ms(), ahora_ms() + 86400000, 'prueba', ahora_ms(), '127.0.0.1']);
  $j = respaldo_leer_gz(respaldo_cifrar(gzencode(json_encode(respaldo_datos()))));
  respaldo_restaurar($j, 'prueba');
  $T('BAK-01: después de restaurar un respaldo ninguna sesión anterior sigue valiendo (también la de usuarios que siguen existiendo)', !q1('SELECT 1 AS x FROM sesiones WHERE token_hash=?', [$tk]) && (int) q1('SELECT COUNT(*) n FROM sesiones')['n'] === 0);
  $T('BAK-01: los usuarios siguen ahí (solo se cierran las sesiones)', (bool) q1('SELECT 1 AS x FROM usuarios WHERE id=?', [$u['id']]));
} catch (Throwable $e) { $T('error: ' . $e->getMessage() . ' ' . $e->getFile() . ':' . $e->getLine(), false); }
finally { q('DELETE FROM gps_dispositivos WHERE imei=?', [$imei]); q('DELETE FROM gps_posiciones WHERE imei=?', [$imei]); doc_put('camiones/c' . $X, null, 't'); echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1); }
