<?php
/* 1.9.69 (auditoría GPS-05): aprobación de lecturas de odómetro con peticiones SIMULTÁNEAS reales (servidor de 4 procesos):
   dos coordinadores aprueban la misma lectura a la vez → solo una vale; aprobar mientras llegan lecturas GPS → no se pierde lo aprobado
   ni la telemetría nueva; no se aprueba una lectura más vieja que una validada; un rechazo no deja cambios a medias; el historial queda.
   Uso: php pruebas/v1969_odo_concurrencia.php <srv> */
ob_start(); $srv = realpath($argv[1]); chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/gps.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$X = 'o' . getmypid(); $sv = null; $uids = []; $imeis = []; $cams = [];
$admin = function () use (&$uids, $X) { $id = nuevo_id(); q('INSERT INTO usuarios (id, rol, usuario, clave_hash, nombre, creado, activo) VALUES (?,?,?,?,?,?,1)', [$id, 'admin', 'ad' . $X . count($uids), '', 'Coord', ahora_ms()]); $uids[] = $id; return crear_sesion(q1('SELECT * FROM usuarios WHERE id=?', [$id])); };
$equipo = function ($sfx, $km) use (&$imeis, &$cams, $X) { $im = 'oc' . $sfx . $X; $pl = 'OC' . strtoupper($sfx . $X); doc_put('camiones/oc' . $sfx . $X, ['placa' => $pl, 'kmActual' => $km], 't'); $cams[] = 'camiones/oc' . $sfx . $X;
  q("INSERT INTO gps_dispositivos (id, imei, nombre, protocolo, placa, servicio_id, activo, creado, clave_hash, intervalo) VALUES (?,?,?,?,?,?,1,?,?,1)", [nuevo_id(), $im, 'Prueba', 'webhook', $pl, '', ahora_ms(), hash('sha256', 'gps:k' . $X)]); $imeis[] = $im; return $im; };
$D = fn($im) => q1('SELECT * FROM gps_dispositivos WHERE imei=?', [$im]); $TL = fn($im) => json_decode((string) $D($im)['telem'], true) ?: [];
$km = fn($sfx) => (int) (doc_get('camiones/oc' . $sfx . $X)['kmActual'] ?? 0);
$H = function ($url, $body, $hdr) { $c = curl_init($url); curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => json_encode($body), CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json', 'Origin: http://127.0.0.1:8085'], $hdr)]); return $c; };
$aprobar = fn($tok, $id) => $H('http://127.0.0.1:8085/api/index.php?r=gps_odo_resolver', ['id' => $id, 'accion' => 'aprobar'], ['Authorization: Bearer ' . $tok]);
$gps = fn($im, $t, $tel) => $H('http://127.0.0.1:8085/api/index.php?r=gps', ['imei' => $im, 'lat' => 10.1, 'lon' => -66.1, 't' => (int) ($t / 1000), 'evento' => 'p', 'telemetria' => $tel], ['X-RCC-Clave: k' . $X]);
$juntas = function (array $cs) { $mh = curl_multi_init(); foreach ($cs as $c) curl_multi_add_handle($mh, $c); do { curl_multi_exec($mh, $a); curl_multi_select($mh, 0.05); } while ($a);
  $o = []; foreach ($cs as $c) { $o[] = [curl_getinfo($c, CURLINFO_HTTP_CODE), (string) curl_multi_getcontent($c) . (curl_errno($c) ? ' [curl ' . curl_errno($c) . ': ' . curl_error($c) . ']' : '')]; curl_multi_remove_handle($mh, $c); } curl_multi_close($mh); return $o; };
$t0 = ahora_ms() - 5 * 3600000;
try {
  esquema_gps_asig(); esquema_gps_odo();
  $sv = proc_open(['php', '-S', '127.0.0.1:8085', '-t', $srv], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pp, null, ['PHP_CLI_SERVER_WORKERS' => '4'] + getenv());
  for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', 8085); $i++) usleep(100000);
  $a1 = $admin(); $a2 = $admin();
  /* 1) dos coordinadores aprueban la misma lectura a la vez (10 rondas) */
  $bien = 0; $dobles = 0;
  for ($r = 0; $r < 10; $r++) { $im = $equipo('d' . $r, 100000);
    gps_punto($D($im), $im, 10.0, -66.0, ['t' => $t0, 'vel' => 1, 'evento' => 'p', 'fuente' => 'webhook', 'tel' => ['odo' => 250000 + $r]]);
    $id = (int) q1("SELECT id FROM gps_odo_anomalias WHERE imei=? AND estado='pendiente'", [$im])['id'];
    $R = $juntas([$aprobar($a1, $id), $aprobar($a2, $id)]); $cod = array_column($R, 0); sort($cod);
    $aud = (int) q1("SELECT COUNT(*) n FROM auditoria WHERE accion='gps_odometro_aprobado' AND detalle LIKE ?", [$im . ':%'])['n'];
    if ($cod === [200, 409] && $aud === 1 && $km('d' . $r) === 250000 + $r) $bien++; if ($aud > 1) $dobles++; }
  $T("GPS-05 dos aprobaciones simultáneas de la misma lectura: siempre una aprueba y la otra recibe «ya no está pendiente» ($bien/10)", $bien === 10);
  $T('GPS-05 ninguna lectura quedó aprobada dos veces', $dobles === 0);
  $an = q1("SELECT * FROM gps_odo_anomalias WHERE imei=?", ['ocd0' . $X]);
  $T('GPS-05 queda quién aprobó, cuándo y qué valor autorizó', $an['estado'] === 'aprobada' && in_array($an['resuelto_por'], $uids, true) && (int) $an['resuelto_ms'] > 0 && (int) $an['valor_aprobado'] === 250000);
  /* 2) aprobar mientras llegan lecturas GPS (con temperatura) al mismo equipo (10 rondas) */
  $bien = 0;
  for ($r = 0; $r < 10; $r++) { $im = $equipo('g' . $r, 100000);
    gps_punto($D($im), $im, 10.0, -66.0, ['t' => $t0, 'vel' => 1, 'evento' => 'p', 'fuente' => 'webhook', 'tel' => ['odo' => 250000]]);
    $id = (int) q1("SELECT id FROM gps_odo_anomalias WHERE imei=? AND estado='pendiente'", [$im])['id'];
    $cs = [$aprobar($a1, $id)]; for ($k = 1; $k <= 4; $k++) $cs[] = $gps($im, $t0 + $k * 60000, ['temperature' => 3 + $k]);
    if ($r % 2) $cs = array_reverse($cs);
    $R = $juntas($cs); $tl = $TL($im);
    foreach ($R as $x) if ($x[0] !== 200) echo 'FALLA respuesta ' . $x[0] . ': ' . mb_substr($x[1], 0, 200) . "\n";
    if (count(array_filter($R, fn($x) => $x[0] === 200)) === 5 && (int) ($tl['odo'] ?? 0) === 250000 && ($tl['temp'] ?? null) == 7 && $km('g' . $r) === 250000) $bien++; }
  $T("GPS-05 aprobación mientras llegan lecturas GPS: queda lo aprobado Y la telemetría más nueva, y el kilometraje coincide ($bien/10)", $bien === 10);
  /* 3) no se aprueba una lectura más vieja que una validada; el rechazo no deja cambios a medias */
  $im = $equipo('v', 100000);
  gps_punto($D($im), $im, 10.0, -66.0, ['t' => $t0, 'vel' => 1, 'evento' => 'p', 'fuente' => 'webhook', 'tel' => ['odo' => 250000]]);
  $id = (int) q1("SELECT id FROM gps_odo_anomalias WHERE imei=? AND estado='pendiente'", [$im])['id'];
  gps_punto($D($im), $im, 10.0, -66.0, ['t' => $t0 + 600000, 'vel' => 1, 'evento' => 'p', 'fuente' => 'webhook', 'tel' => ['odo' => 100020]]); // validada, más nueva
  [$c] = $juntas([$aprobar($a1, $id)]);
  $T('GPS-05 una lectura validada más nueva cierra la pendiente: aprobarla después se rechaza (409)', $c[0] === 409 && q1('SELECT estado FROM gps_odo_anomalias WHERE id=?', [$id])['estado'] === 'superada' && $km('v') === 100020);
  // caso extremo: la anomalía sigue «pendiente» pero hay una validada más nueva (p. ej. base restaurada): se rechaza sin tocar nada
  q("UPDATE gps_odo_anomalias SET estado='pendiente' WHERE id=?", [$id]); $antes = $D($im)['telem'];
  [$c] = $juntas([$aprobar($a1, $id)]);
  $T('GPS-05 aprobar un valor más viejo que la lectura validada se rechaza con el motivo', $c[0] === 409 && strpos($c[1], 'más reciente') !== false);
  $T('GPS-05 …sin cambios a medias: la anomalía sigue pendiente, la telemetría y el kilometraje igual', q1('SELECT estado FROM gps_odo_anomalias WHERE id=?', [$id])['estado'] === 'pendiente' && $D($im)['telem'] === $antes && $km('v') === 100020);
  /* 4) historial íntegro */
  $T('el recorrido conserva todas las lecturas GPS recibidas en las rondas', (int) q1("SELECT COUNT(*) n FROM gps_posiciones WHERE imei LIKE ?", ['ocg%' . $X])['n'] === 50);
  $T('los registros de anomalías no se borran (quedan con su estado final)', (int) q1("SELECT COUNT(*) n FROM gps_odo_anomalias WHERE imei LIKE ?", ['oc%' . $X])['n'] >= 21);
} finally {
  if ($sv) { proc_terminate($sv); proc_close($sv); }
  foreach ($imeis as $im) { q('DELETE FROM gps_dispositivos WHERE imei=?', [$im]); q('DELETE FROM gps_posiciones WHERE imei=?', [$im]); q('DELETE FROM gps_odo_anomalias WHERE imei=?', [$im]); }
  foreach ($cams as $c) doc_put($c, null, 't');
  foreach ($uids as $id) { q('DELETE FROM sesiones WHERE usuario_id=?', [$id]); q('DELETE FROM usuarios WHERE id=?', [$id]); }
}
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
