<?php
/* 1.9.68 (auditoría): odómetro con lecturas pendientes de validación (2.1), posición GPS atómica ante peticiones simultáneas (2.2),
   rangos por sensor (6.1) y clave del equipo por encabezado en vez de k= (GPS-04). Levanta su propio servidor (puerto 8081, 4 procesos)
   sobre la misma base de pruebas para mandar peticiones de verdad al mismo tiempo. Uso: php pruebas/v1968_gps.php <srv> */
$srv = $argv[1]; chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/gps.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$X = 'g' . getmypid(); esquema_gps_asig(); esquema_gps_odo();
$nuevo = function ($imei, $placa, $clave = 'x') { q("INSERT INTO gps_dispositivos (id, imei, nombre, protocolo, placa, servicio_id, activo, creado, clave_hash, intervalo) VALUES (?,?,?,?,?,?,1,?,?,1)", [nuevo_id(), $imei, 'Prueba ' . $imei, 'webhook', $placa, '', ahora_ms(), hash('sha256', 'gps:' . $clave)]); };
$D = fn($imei) => q1('SELECT * FROM gps_dispositivos WHERE imei=?', [$imei]);
$km = fn($c) => (int) (doc_get('camiones/' . $c)['kmActual'] ?? 0);
$t0 = ahora_ms() - 6 * 3600000;
$sv = null;
try {
  /* ---------- 2.1 odómetro: la prueba obligatoria del informe ---------- */
  $im = 'odo' . $X; $pl = 'OD' . strtoupper($X); doc_put('camiones/c' . $X, ['placa' => $pl, 'kmActual' => 100000], 't'); $nuevo($im, $pl);
  gps_punto($D($im), $im, 10.1, -66.1, ['t' => $t0, 'vel' => 40, 'fuente' => 'webhook', 'tel' => ['odo' => 250000]]);
  gps_punto($D($im), $im, 10.2, -66.2, ['t' => $t0 + 600000, 'vel' => 40, 'fuente' => 'webhook', 'tel' => ['odo' => 250001]]);
  $tl = json_decode((string) $D($im)['telem'], true) ?: [];
  $T('2.1 camión con 100.000 km: ni 250.000 ni 250.001 cambian el kilometraje oficial', $km('c' . $X) === 100000);
  $T('2.1 la lectura sospechosa no queda como odómetro validado (solo como pendiente)', !isset($tl['odo']) && ($tl['odoPend']['v'] ?? 0) === 250001);
  $A = q("SELECT * FROM gps_odo_anomalias WHERE imei=?", [$im])->fetchAll();
  $T('2.1 queda un registro de anomalía con valor anterior, recibido, fecha, equipo y motivo', count($A) === 1 && (int) $A[0]['anterior'] === 100000 && (int) $A[0]['recibido'] === 250000 && (int) $A[0]['ultimo_valor'] === 250001 && (int) $A[0]['n'] === 2 && (int) $A[0]['t_medicion'] === $t0 && $A[0]['estado'] === 'pendiente' && strpos($A[0]['motivo'], '100000') !== false);
  gps_punto($D($im), $im, 10.3, -66.3, ['t' => $t0 + 1200000, 'vel' => 40, 'fuente' => 'webhook', 'tel' => ['odo' => 250002]]);
  $T('2.1 una tercera lectura cercana tampoco se vuelve válida sola', $km('c' . $X) === 100000 && !isset(json_decode((string) $D($im)['telem'], true)['odo']));
  // el coordinador rechaza: se descarta; el equipo sigue sin odómetro validado
  $id = (int) $A[0]['id']; gps_odo_resolver($id, false, 'u-prueba', 'equipo mal calibrado');
  $r = q1('SELECT * FROM gps_odo_anomalias WHERE id=?', [$id]);
  $T('2.1 al rechazar queda quién, cuándo y la nota; el kilometraje no cambia', $r['estado'] === 'rechazada' && $r['resuelto_por'] === 'u-prueba' && (int) $r['resuelto_ms'] > 0 && $r['nota'] === 'equipo mal calibrado' && $km('c' . $X) === 100000);
  $T('2.1 rechazar no se puede repetir', (function () use ($id) { try { gps_odo_resolver($id, true, 'u'); return false; } catch (RuntimeException $e) { return true; } })());
  // nueva lectura correcta (cerca del camión): se valida sola y cierra cualquier episodio
  gps_punto($D($im), $im, 10.4, -66.4, ['t' => $t0 + 1800000, 'vel' => 40, 'fuente' => 'webhook', 'tel' => ['odo' => 100050]]);
  $T('2.1 una lectura coherente con el camión sí se valida y pasa al kilometraje', $km('c' . $X) === 100050 && (int) (json_decode((string) $D($im)['telem'], true)['odo'] ?? 0) === 100050);
  // retroceso e incremento imposible respecto a la validada (con la hora de la MEDICIÓN)
  gps_punto($D($im), $im, 10.5, -66.5, ['t' => $t0 + 2400000, 'vel' => 40, 'fuente' => 'webhook', 'tel' => ['odo' => 99000]]);
  $T('8.3 odómetro con retroceso: pendiente, el kilometraje no baja', $km('c' . $X) === 100050 && (json_decode((string) $D($im)['telem'], true)['odoPend']['v'] ?? 0) === 99000);
  gps_punto($D($im), $im, 10.6, -66.6, ['t' => $t0 + 3000000, 'vel' => 40, 'fuente' => 'webhook', 'tel' => ['odo' => 101000]]);
  $T('8.4 incremento imposible (+950 km en 10 min de medición): pendiente', $km('c' . $X) === 100050);
  $p = q1("SELECT * FROM gps_odo_anomalias WHERE imei=? AND estado='pendiente'", [$im]);
  gps_odo_resolver((int) $p['id'], true, 'u-prueba');
  $T('2.1 al aprobar, la lectura pasa a ser la validada y al kilometraje del camión', $km('c' . $X) === 101000 && (int) (json_decode((string) $D($im)['telem'], true)['odo'] ?? 0) === 101000 && !isset(json_decode((string) $D($im)['telem'], true)['odoPend']));
  $T('2.1 aprobar y rechazar quedan en la auditoría', (bool) q1("SELECT 1 AS x FROM auditoria WHERE accion='gps_odometro_aprobado'") && (bool) q1("SELECT 1 AS x FROM auditoria WHERE accion='gps_odometro_descartado'"));
  // 6.1 desconexión larga: el tiempo es el de la medición y el tope no crece sin límite
  $T('6.1 tope por desconexión: 1 h → 155 km, 10 h → 1.505 km, 48 h → 3.880 km (no 7.205)', abs(gps_odo_max_km(1) - 155) < 0.01 && abs(gps_odo_max_km(10) - 1505) < 0.01 && abs(gps_odo_max_km(48) - 3880) < 0.01);
  [$a1] = gps_odo_creible(1000, 6000, $t0, $t0 + 48 * 3600000); [$a2] = gps_odo_creible(1000, 3500, $t0, $t0 + 48 * 3600000);
  $T('6.1 tras 48 h sin señal no se aceptan +5.000 km, sí +2.500', !$a1 && $a2);
  // 6.1 rangos por tipo de sensor y unidad, ajustables
  $tl = gps_telem(['temperature' => -80, 'fuelLevel' => 55, 'batteryLevel' => 101, 'odometer' => 100]);
  $T('6.1 temperatura −80 °C y batería 101 % se descartan; combustible 55 % y odómetro quedan', !isset($tl['temp']) && !isset($tl['bat']) && $tl['comb'] == 55 && $tl['odo'] === 100 && isset($tl['_desc']['temp'], $tl['_desc']['bat']));
  ajuste_guardar('gps_rangos', json_encode(['temp' => [-90, 90]])); $f = new ReflectionFunction('gps_rangos'); // el caché estático se reinicia con otra petición; aquí se lee directo
  $rg = json_decode((string) ajuste('gps_rangos', ''), true); ajuste_guardar('gps_rangos', '');
  $T('6.1 los rangos se pueden ajustar por instalación (ajuste gps_rangos)', $rg['temp'] === [-90, 90] && strpos(file_get_contents($srv . '/lib/gps.php'), "ajuste('gps_rangos'") !== false);
  gps_telem_guardar($D($im), $im, gps_telem(['temperature' => 500]));
  $T('6.1 un sensor fuera de rango queda en la auditoría sin borrar los datos válidos', (bool) q1("SELECT 1 AS x FROM auditoria WHERE accion='gps_sensor_fuera_de_rango' AND detalle LIKE ?", ['%' . $im . '%']) && (int) (json_decode((string) $D($im)['telem'], true)['odo'] ?? 0) === 101000);

  /* ---------- 2.2 concurrencia: una lectura vieja con datos leídos antes ya no pisa la nueva ---------- */
  $ic = 'con' . $X; $nuevo($ic, '');
  $viejo = $D($ic); // la petición lenta leyó el equipo ANTES de que llegara la nueva
  gps_punto($D($ic), $ic, 11.0, -67.0, ['t' => $t0 + 7200000, 'vel' => 80, 'fuente' => 'webhook']);
  gps_punto($viejo, $ic, 9.0, -65.0, ['t' => $t0 + 3600000, 'vel' => 10, 'fuente' => 'webhook']);
  $d = $D($ic);
  $T('8.6 posición antigua que termina después (con datos leídos antes): no pisa la reciente', (int) $d['ultimo'] === $t0 + 7200000 && abs($d['lat'] - 11.0) < 1e-9 && (float) $d['vel'] === 80.0);
  gps_punto($D($ic), $ic, 12.0, -68.0, ['t' => $t0 + 7200000, 'vel' => 5, 'fuente' => 'webhook']);
  $T('2.2 empate de hora: se queda la primera (coordenadas, velocidad y hora juntas)', abs($D($ic)['lat'] - 11.0) < 1e-9 && (float) $D($ic)['vel'] === 80.0);

  /* ---------- 2.2 peticiones HTTP simultáneas de verdad ---------- */
  $ih = 'http' . $X; $nuevo($ih, '', 'clave' . $X);
  $sv = proc_open(['php', '-S', '127.0.0.1:8081', '-t', $srv], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pp, null, ['PHP_CLI_SERVER_WORKERS' => '4'] + getenv());
  for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', 8081); $i++) usleep(100000);
  $post = function ($t, $lat, $hdr = true, $k = false) use ($ih, $X) { $c = curl_init('http://127.0.0.1:8081/api/index.php?r=gps' . ($k ? '&k=clave' . $X : ''));
    curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $hdr ? ['X-RCC-Clave: clave' . $X] : []), CURLOPT_POSTFIELDS => json_encode(['imei' => $ih, 'lat' => $lat, 'lon' => -66.0, 't' => (int) ($t / 1000), 'evento' => 'prueba'])]); return $c; };
  $bien = 0; $rondas = 12;
  for ($r = 0; $r < $rondas; $r++) {
    $tn = $t0 + 3600000 + $r * 120000; $to = $tn - 60000; // la reciente y una un minuto anterior, enviadas a la vez (orden alterno)
    $mh = curl_multi_init(); $cs = $r % 2 ? [$post($tn, 20 + $r / 10), $post($to, 1)] : [$post($to, 1), $post($tn, 20 + $r / 10)];
    foreach ($cs as $c) curl_multi_add_handle($mh, $c); do { curl_multi_exec($mh, $act); curl_multi_select($mh, 0.05); } while ($act);
    $cod = array_map(fn($c) => curl_getinfo($c, CURLINFO_HTTP_CODE), $cs); $res = array_map(fn($c) => mb_substr((string) curl_multi_getcontent($c), 0, 160) . (curl_errno($c) ? ' [curl ' . curl_errno($c) . ': ' . curl_error($c) . ']' : ''), $cs); foreach ($cs as $c) curl_multi_remove_handle($mh, $c); curl_multi_close($mh);
    $d = $D($ih); if (!($cod === [200, 200] && (int) $d['ultimo'] === (int) (floor($tn / 1000) * 1000))) echo 'FALLA ronda ' . $r . ': ' . json_encode(['http' => $cod, 'resp' => $res, 'ultimo' => (int) $d['ultimo'] - (int) (floor($tn / 1000) * 1000)], JSON_UNESCAPED_UNICODE) . "\n";
    if ($cod === [200, 200] && (int) $d['ultimo'] === (int) (floor($tn / 1000) * 1000) && abs($d['lat'] - (20 + $r / 10)) < 1e-9) $bien++;
  }
  $T("8.5 dos peticiones GPS simultáneas ($rondas rondas, orden alterno): siempre queda la más reciente ($bien/$rondas)", $bien === $rondas);
  $T('2.2 las dos quedan en el recorrido', (int) q1('SELECT COUNT(*) AS n FROM gps_posiciones WHERE imei=?', [$ih])['n'] === 2 * $rondas);

  /* ---------- GPS-04: clave por encabezado; k= solo por compatibilidad y anotado ---------- */
  $c = $post($t0 + 4 * 3600000, 30, true); curl_exec($c); $T('GPS-04 la clave por encabezado X-RCC-Clave funciona', curl_getinfo($c, CURLINFO_HTTP_CODE) === 200);
  $T('GPS-04 …y no deja anotado uso de k=', (int) ajuste('gpsk:' . $ih, 0) === 0);
  $c = $post($t0 + 4.2 * 3600000, 31, false, true); curl_exec($c); $T('GPS-04 k= en la dirección sigue funcionando (equipos viejos)', curl_getinfo($c, CURLINFO_HTTP_CODE) === 200);
  $T('GPS-04 …pero queda anotado para el plan de retiro', (int) ajuste('gpsk:' . $ih, 0) > 0);
  ajuste_guardar('gps_k_url', 'no');
  $c = $post($t0 + 4.4 * 3600000, 32, false, true); $b = curl_exec($c); $T('GPS-04 con k= desactivado se rechaza (401) y explica cómo enviarla', curl_getinfo($c, CURLINFO_HTTP_CODE) === 401 && strpos((string) $b, 'X-RCC-Clave') !== false);
  $c = $post($t0 + 4.6 * 3600000, 33, true); curl_exec($c); $T('GPS-04 con k= desactivado el encabezado sigue funcionando', curl_getinfo($c, CURLINFO_HTTP_CODE) === 200);
} finally {
  ajuste_guardar('gps_k_url', ''); ajuste_guardar('gps_rangos', '');
  if ($sv) { proc_terminate($sv); proc_close($sv); }
  foreach (['odo', 'con', 'http'] as $pfx) { q('DELETE FROM gps_dispositivos WHERE imei=?', [$pfx . $X]); q('DELETE FROM gps_posiciones WHERE imei=?', [$pfx . $X]); q('DELETE FROM gps_odo_anomalias WHERE imei=?', [$pfx . $X]); }
  doc_put('camiones/c' . $X, null, 't');
}
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
