<?php
/* 1.9.63: telemetría de los rastreadores: se leen encendido, combustible, temperatura, puerta, batería, odómetro y alarma (nombres de
   Traccar, OsmAnd y webhook genérico); queda en el equipo y en el servicio; el odómetro pasa al kilometraje del camión; temperatura fuera
   de rango (cadena de frío) y alarmas avisan a la sala una vez por hora. Uso: php pruebas/v1963_telemetria.php <srv> */
chdir($argv[1]); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/gps.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$X = 't' . getmypid(); $imei = 'tel' . $X;
try {
  $t1 = gps_telem(['ignition' => true, 'fuel' => 62.4, 'temp1' => 4.5, 'door' => false, 'batteryLevel' => 85, 'totalDistance' => 123456789, 'alarm' => 'powerCut']);
  $T('Traccar: lee encendido, combustible, temperatura, puerta, batería, odómetro (m→km) y alarma (' . json_encode($t1) . ')', $t1['ign'] === true && $t1['comb'] == 62.4 && $t1['temp'] == 4.5 && $t1['puerta'] === false && $t1['bat'] == 85 && $t1['odo'] === 123457 && $t1['alarma'] === 'powerCut');
  $t2 = gps_telem(['batt' => '0.73', 'ignition' => 'false', 'temp' => '-1.2', 'odometer' => '150200']);
  $T('OsmAnd / Traccar Client: batería 0-1 en %, textos «false» y números en texto', $t2['bat'] == 73 && $t2['ign'] === false && $t2['temp'] == -1.2 && $t2['odo'] === 150200);
  $T('sin telemetría no inventa datos', gps_telem(['lat' => 1, 'lon' => 2, 'id' => 'x']) === null);
  doc_put('servicios/s' . $X, ['numero' => 'TL-' . $X, 'estado' => 'ruta', 'inicioRuta' => gmdate('c'), 'placa' => 'TL' . $X, 'frio' => '1'], 't');
  doc_put('camiones/c' . $X, ['placa' => 'TL' . $X, 'kmActual' => 100000], 't');
  esquema_gps_asig();
  q("INSERT INTO gps_dispositivos (id, imei, nombre, protocolo, placa, servicio_id, activo, creado, clave_hash) VALUES (?,?,?,?,?,?,1,?,?)", [nuevo_id(), $imei, 'Camión TL', 'traccar', 'TL' . $X, 's' . $X, ahora_ms(), 'x']);
  $d = q1('SELECT * FROM gps_dispositivos WHERE imei=?', [$imei]);
  gps_punto($d, $imei, 10.2, -67.6, ['t' => ahora_ms(), 'vel' => 50, 'fuente' => 'traccar', 'tel' => ['ign' => true, 'temp' => 11.5, 'odo' => 101500, 'comb' => 40]]);
  $d2 = q1('SELECT telem FROM gps_dispositivos WHERE imei=?', [$imei]); $tl = json_decode((string) $d2['telem'], true);
  $T('el equipo guarda su última telemetría', ($tl['temp'] ?? null) == 11.5 && ($tl['comb'] ?? null) == 40);
  $s = doc_get('servicios/s' . $X);
  $T('el servicio muestra la telemetría en la posición en vivo', ($s['gpsVivo']['tel']['temp'] ?? null) == 11.5 && ($s['gpsVivo']['tel']['ign'] ?? null) === true);
  $T('el odómetro pasa al kilometraje del camión (flota)', (int) (doc_get('camiones/c' . $X)['kmActual'] ?? 0) === 101500);
  $kk = 'telav:' . substr(hash('sha256', 's' . $X . '|temp'), 0, 24);
  $T('temperatura fuera del rango de la cadena de frío: aviso a la sala (registrado una vez)', (int) ajuste($kk, 0) > 0);
  $env = gps_telem_alertas('s' . $X, $s, ['temp' => 12]);
  $T('el mismo aviso no se repite dentro de la hora', $env === []);
  $env2 = gps_telem_alertas('s' . $X, array_merge($s, ['frio' => '']), ['temp' => 25]);
  $T('sin cadena de frío la temperatura no avisa', $env2 === []);
  $T('una alarma del equipo avisa a la sala', count(gps_telem_alertas('s' . $X, $s, ['alarma' => 'sos'])) === 1);
} catch (Throwable $e) { $T('error: ' . $e->getMessage() . ' ' . $e->getFile() . ':' . $e->getLine(), false); }
finally { q('DELETE FROM gps_dispositivos WHERE imei=?', [$imei]); q('DELETE FROM gps_posiciones WHERE imei=?', [$imei]); doc_put('servicios/s' . $X, null, 't'); doc_put('camiones/c' . $X, null, 't'); echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1); }
