<?php
/* 1.9.71 (misión final: AUTH-06, GPS-07, GPS-08). Peticiones HTTP SIMULTÁNEAS reales contra un servidor de 4 procesos; sirve igual con
   SQLite o con MySQL/MariaDB (según el config.local.php de <srv>; la suite la corre con los dos).
   AUTH-06: logout al mismo tiempo que la rotación → no queda ningún token vivo de la familia (ni huérfanos).
   GPS-08: aprobación de un odómetro al mismo tiempo que lecturas que tocan la misma anomalía → sin errores (sin interbloqueos sin
           resolver) y datos coherentes.
   GPS-07: una lectura de odómetro con hora de medición anterior a la validada no cambia nada; el kilometraje solo se actualiza si la
           telemetría fue aceptada. Uso: php pruebas/v1971_concurrencia.php <srv> */
ob_start(); $srv = realpath($argv[1]); chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/gps.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$motor = db()->getAttribute(PDO::ATTR_DRIVER_NAME); echo "      motor: $motor\n";
$X = 'c' . getmypid(); $sv = null; $uids = []; $imeis = []; $cams = []; $dia = 86400000; $H = fn($t) => hash('sha256', $t);
$P = 8077; $B = "http://127.0.0.1:$P/api/index.php";
$mkU = function ($rol) use (&$uids, $X) { $id = nuevo_id(); q('INSERT INTO usuarios (id, rol, usuario, clave_hash, nombre, creado, activo) VALUES (?,?,?,?,?,?,1)', [$id, $rol, $rol . $X . count($uids), '', 'Prueba', ahora_ms()]); $uids[] = $id; return q1('SELECT * FROM usuarios WHERE id=?', [$id]); };
$req = function ($url, $tok = null, $body = null, $hdr = []) { $c = curl_init($url); $h = ['tok' => null];
  curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json', 'Origin: http://127.0.0.1:' . 8077], $tok ? ['Authorization: Bearer ' . $tok, 'X-RCC-Rota: 1'] : [], $hdr),
    CURLOPT_HEADERFUNCTION => function ($c, $l) use (&$h) { if (preg_match('/^X-RCC-Token:\s*([0-9a-f]{64})/i', $l, $m)) $h['tok'] = $m[1]; return strlen($l); }] + ($body !== null ? [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body)] : []));
  return [$c, &$h]; };
$juntas = function (array $L) { $mh = curl_multi_init(); foreach ($L as $x) curl_multi_add_handle($mh, $x[0]); do { curl_multi_exec($mh, $a); curl_multi_select($mh, 0.05); } while ($a);
  $o = []; foreach ($L as $x) { $o[] = [curl_getinfo($x[0], CURLINFO_HTTP_CODE), (string) curl_multi_getcontent($x[0]), $x[1]['tok'], curl_errno($x[0]) ? curl_error($x[0]) : '']; curl_multi_remove_handle($mh, $x[0]); } curl_multi_close($mh); return $o; };
$yo = fn($tok) => (function () use ($tok, $req, $juntas) { return $juntas([$req($GLOBALS['B'] . '?r=yo', $tok)])[0][0]; })();
$GLOBALS['B'] = $B;
try {
  esquema_sesiones_rot(); esquema_gps_asig(); esquema_gps_odo();
  $sv = proc_open(['php', '-S', "127.0.0.1:$P", '-t', $srv], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pp, null, ['PHP_CLI_SERVER_WORKERS' => '4'] + getenv());
  for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $P); $i++) usleep(100000);
  /* ---------- AUTH-06: logout simultáneo con la rotación ---------- */
  $u = $mkU('operador'); $mal = []; $rondas = 15;
  for ($r = 0; $r < $rondas; $r++) {
    $t0 = crear_sesion($u); q('UPDATE sesiones SET rotado=?, creado=? WHERE token_hash=?', [ahora_ms() - 8 * $dia, ahora_ms() - 8 * $dia, $H($t0)]);
    $L = [$req("$B?r=yo", $t0), $req("$B?r=yo", $t0), $req("$B?r=logout", $t0, []), $req("$B?r=yo", $t0)]; if ($r % 2) $L = array_reverse($L);
    $R = $juntas($L); $nuevos = array_values(array_filter(array_column($R, 2)));
    $vivos = (int) q1('SELECT COUNT(*) n FROM sesiones WHERE usuario_id=?', [$u['id']])['n'];
    $sirve = 0; foreach (array_merge([$t0], $nuevos) as $tk) if ($yo($tk) === 200) $sirve++;
    if ($vivos !== 0 || $sirve !== 0) $mal[] = "ronda $r: $vivos filas vivas, $sirve tokens sirven, " . count($nuevos) . ' sucesores entregados';
    q('DELETE FROM sesiones WHERE usuario_id=?', [$u['id']]);
  }
  $T("AUTH-06 logout simultáneo con la rotación ($rondas rondas): no queda ningún token de la familia vivo ni huérfano" . ($mal ? ' — ' . implode('; ', array_slice($mal, 0, 3)) : ''), !$mal);
  /* ---------- GPS-08: aprobación + lecturas que tocan la misma anomalía ---------- */
  $ad = $mkU('admin'); $tokA = crear_sesion($ad); $err = []; $inco = [];
  for ($r = 0; $r < 10; $r++) {
    $im = 'cc' . $r . $X; $pl = 'CC' . strtoupper($r . $X); doc_put('camiones/cc' . $r . $X, ['placa' => $pl, 'kmActual' => 100000], 't'); $cams[] = 'camiones/cc' . $r . $X; $imeis[] = $im;
    q("INSERT INTO gps_dispositivos (id, imei, nombre, protocolo, placa, servicio_id, activo, creado, clave_hash, intervalo) VALUES (?,?,?,?,?,?,1,?,?,1)", [nuevo_id(), $im, 'P', 'webhook', $pl, '', ahora_ms(), hash('sha256', 'gps:k' . $X)]);
    $t0 = ahora_ms() - 3 * 3600000;
    gps_punto(q1('SELECT * FROM gps_dispositivos WHERE imei=?', [$im]), $im, 10, -66, ['t' => $t0, 'vel' => 1, 'evento' => 'p', 'fuente' => 'webhook', 'tel' => ['odo' => 250000]]);
    $id = (int) q1("SELECT id FROM gps_odo_anomalias WHERE imei=? AND estado='pendiente'", [$im])['id'];
    $L = [$req("$B?r=gps_odo_resolver", $tokA, ['id' => $id, 'accion' => 'aprobar'])];
    for ($k = 1; $k <= 5; $k++) $L[] = $req("$B?r=gps", null, ['imei' => $im, 'lat' => 10, 'lon' => -66, 't' => (int) (($t0 + $k * 60000) / 1000), 'evento' => 'p', 'telemetria' => ['odometer' => 250000 + $k]], ['X-RCC-Clave: k' . $X]);
    if ($r % 2) $L = array_reverse($L);
    $R = $juntas($L);
    foreach ($R as $x) if (!in_array($x[0], [200, 409], true)) $err[] = "ronda $r: HTTP {$x[0]} " . mb_substr($x[1], 0, 120) . ($x[3] ? " [curl {$x[3]}]" : '');
    $tl = json_decode((string) q1('SELECT telem FROM gps_dispositivos WHERE imei=?', [$im])['telem'], true) ?: []; $km = (int) (doc_get('camiones/cc' . $r . $X)['kmActual'] ?? 0);
    $pend = (int) q1("SELECT COUNT(*) n FROM gps_odo_anomalias WHERE imei=? AND estado='pendiente'", [$im])['n'];
    // coherencia: si hay odómetro validado, el camión tiene ese kilometraje (o uno mayor ya validado) y no queda nada a medias
    if (isset($tl['odo']) && $km !== (int) $tl['odo']) $inco[] = "ronda $r: telemetría {$tl['odo']} y camión $km";
    if (!isset($tl['odo']) && $km !== 100000) $inco[] = "ronda $r: camión $km sin odómetro validado";
    if ($pend > 1) $inco[] = "ronda $r: $pend anomalías pendientes a la vez";
  }
  $T('GPS-08 aprobación con lecturas simultáneas (10 rondas × 6 peticiones): ninguna termina en error ni interbloqueo sin resolver' . ($err ? ' — ' . implode('; ', array_slice($err, 0, 2)) : ''), !$err);
  $T('GPS-08 …y la telemetría, la anomalía y el kilometraje quedan coherentes' . ($inco ? ' — ' . implode('; ', array_slice($inco, 0, 2)) : ''), !$inco);
  /* ---------- límites de intentos con peticiones simultáneas ---------- */
  q("DELETE FROM ajustes WHERE clave LIKE 'lim:%'");
  $L = []; for ($i = 0; $i < 40; $i++) $L[] = $req("$B?r=login_paso", null, ['usuario' => 'nadie' . $i]);
  $R = $juntas($L); $c = array_count_values(array_map(fn($x) => $x[0], $R)); ksort($c);
  $T('límite de intentos con 40 peticiones de ingreso simultáneas (límite 30): exactamente 30 pasan y 10 reciben 429 (' . json_encode($c) . ')', ($c[200] ?? 0) === 30 && ($c[429] ?? 0) === 10);
  q("DELETE FROM ajustes WHERE clave LIKE 'lim:%'");
  /* ---------- GPS-07: lecturas fuera de orden ---------- */
  $im = 'co' . $X; $pl = 'CO' . strtoupper($X); doc_put('camiones/co' . $X, ['placa' => $pl, 'kmActual' => 100000], 't'); $cams[] = 'camiones/co' . $X; $imeis[] = $im;
  q("INSERT INTO gps_dispositivos (id, imei, nombre, protocolo, placa, servicio_id, activo, creado, clave_hash, intervalo) VALUES (?,?,?,?,?,?,1,?,?,1)", [nuevo_id(), $im, 'P', 'webhook', $pl, '', ahora_ms(), 'x']);
  $t0 = ahora_ms() - 3 * 3600000; $D = fn() => q1('SELECT * FROM gps_dispositivos WHERE imei=?', [$im]); $km = fn() => (int) (doc_get('camiones/co' . $X)['kmActual'] ?? 0);
  gps_telem_guardar($D(), $im, ['odo' => 100100], $t0 + 3600000); // validada a la hora +1
  $T('GPS-07 (base) una lectura coherente se valida y pasa al camión', $km() === 100100);
  gps_telem_guardar($D(), $im, ['odo' => 100050], $t0 + 1800000); // medida ANTES (+30 min) y llega después
  $tl = json_decode((string) $D()['telem'], true);
  $T('GPS-07 una lectura medida antes de la validada no cambia el kilometraje ni el odómetro, ni queda pendiente', $km() === 100100 && (int) $tl['odo'] === 100100 && !isset($tl['odoPend']) && !q1("SELECT 1 AS x FROM gps_odo_anomalias WHERE imei=? AND estado='pendiente'", [$im]));
  $T('GPS-07 …y queda registrada como lectura fuera de orden', (bool) q1("SELECT 1 AS x FROM auditoria WHERE accion='gps_odometro_fuera_de_orden' AND detalle LIKE ?", [$im . '%']));
  gps_telem_guardar($D(), $im, ['odo' => 100090], $t0 + 7200000); // retroceso con hora nueva
  $T('GPS-07 un retroceso con hora nueva queda pendiente y no baja el kilometraje', $km() === 100100 && (bool) q1("SELECT 1 AS x FROM gps_odo_anomalias WHERE imei=? AND estado='pendiente'", [$im]));
  q('UPDATE gps_dispositivos SET ultimo=? WHERE imei=?', [$t0 + 9000000, $im]); // otra petición ya dejó una posición más nueva
  gps_telem_guardar($D(), $im, ['odo' => 100200], $t0 + 8000000);
  $T('GPS-07 si la telemetría no se aceptó (ya hay una posición más nueva), el kilometraje no cambia', $km() === 100100);
  $T('GPS-07 …ni la telemetría (sin cambios a medias)', (int) (json_decode((string) $D()['telem'], true)['odo'] ?? 0) === 100100);
} finally {
  if ($sv) { proc_terminate($sv); proc_close($sv); }
  foreach ($imeis as $im) { q('DELETE FROM gps_dispositivos WHERE imei=?', [$im]); q('DELETE FROM gps_posiciones WHERE imei=?', [$im]); q('DELETE FROM gps_odo_anomalias WHERE imei=?', [$im]); }
  foreach ($cams as $c) doc_put($c, null, 't');
  foreach ($uids as $id) { q('DELETE FROM sesiones WHERE usuario_id=?', [$id]); try { q('DELETE FROM sesiones_revocadas WHERE usuario_id=?', [$id]); } catch (Throwable $e) {} q('DELETE FROM usuarios WHERE id=?', [$id]); }
}
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
