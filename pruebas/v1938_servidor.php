<?php
/* 1.9.38: (1) «Cambio de precinto» en el reporte por Telegram: pide los precintos nuevos y al aprobar quedan en el servicio.
   (2) Los servicios de ejemplo aparecen en Telegram para probar. (3) «Vincular otro usuario» en el menú de la sala. (4) Fotos de la sala:
   el sello toma la ubicación más reciente del servicio y dice de quién es. (5) Un chofer con GPS queda como chofer. (6) La API rechaza
   una cédula de custodio (o de chofer) repetida. Uso: php pruebas/v1938_servidor.php <srv> */
$srv = $argv[1]; $dir = sys_get_temp_dir() . '/rcc_38_' . getmypid(); @mkdir($dir); $r = $dir . '/r.php';
file_put_contents($r, '<?php $u = $_SERVER["REQUEST_URI"]; header("Content-Type: application/json"); preg_match("#/bot[^/]+/(\\w+)#", $u, $m); $f = $m[1] ?? "";
file_put_contents(__DIR__ . "/llamadas.txt", json_encode(["f" => $f, "p" => $_POST], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
if ($f === "getUpdates") { echo "{\"ok\":true,\"result\":[]}"; exit; } if ($f === "getMe") { echo "{\"ok\":true,\"result\":{\"username\":\"sala_bot\"}}"; exit; }
echo "{\"ok\":true,\"result\":{\"message_id\":1}}";');
$pr = proc_open(['php', '-S', '127.0.0.1:8054', $r], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp); usleep(500000);
putenv('RCC_TG_BASE=http://127.0.0.1:8054'); putenv('RCC_TELEGRAM_TOKEN=123456:' . str_repeat('P', 35)); putenv('RCC_GEO_BASE=http://127.0.0.1:1'); putenv('RCC_TILE_BASE=http://127.0.0.1:1');
chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/telegram.php'; require_once 'lib/tg_roles.php'; require_once 'lib/tg_mas.php'; require_once 'lib/gps.php'; require_once 'lib/lugar.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$ll = function () use ($dir) { $o = []; foreach (@file($dir . '/llamadas.txt') ?: [] as $l) $o[] = json_decode($l, true); @unlink($dir . '/llamadas.txt'); return $o; };
$de = fn($L, $chat) => array_values(array_filter($L, fn($x) => in_array($x['f'], ['sendMessage', 'editMessageText'], true) && (string) ($x['p']['chat_id'] ?? '') === (string) $chat));
$txt = fn($L, $chat) => implode("\n---\n", array_map(fn($x) => html_entity_decode(strip_tags($x['p']['text'] ?? ''), ENT_QUOTES, 'UTF-8'), $de($L, $chat)));
$kbs = fn($L, $chat) => implode(' ', array_map(fn($x) => $x['p']['reply_markup'] ?? '', $de($L, $chat)));
$X = 'h' . getmypid(); $cc = '68' . substr((string) getmypid(), -5); $cs = '78' . substr((string) getmypid(), -5); $U = 'pre_' . $X;
tg_esquema(); esquema_gps_asig();
$adm = q1("SELECT id FROM usuarios WHERE usuario='admin1'")['id'];
db()->beginTransaction();
doc_put('escoltas/e' . $X, ['nombre' => 'Pedro Precinto', 'telegram' => '@' . $U, 'cedula' => '77' . substr($X, -5) . '1', 'activo' => true], 'test');
doc_put('conductores/c' . $X, ['nombre' => 'Chofer GPS', 'cedula' => '66' . substr($X, -5) . '2', 'activo' => true], 'test');
doc_put('servicios/s' . $X, ['numero' => 'PC-' . $X, 'estado' => 'ruta', 'origen' => 'A', 'destino' => 'B', 'placa' => 'PC1', 'inicioRuta' => gmdate('c'), 'precintos' => ['VIEJO-1'], 'escolta' => ['escId' => 'e' . $X, 'nombre' => 'Pedro Precinto'], 'conductor' => ['conId' => 'c' . $X, 'nombre' => 'Chofer GPS']], 'test');
doc_put('servicios/ej' . $X, ['numero' => 'EJEMPLO-' . $X, 'estado' => 'ruta', 'origen' => 'A', 'destino' => 'B', 'ejemplo' => true], 'test');
db()->commit();
$msg = fn($chat, $usr, $extra) => ['message' => array_merge(['chat' => ['id' => $chat], 'from' => ['id' => 9, 'username' => $usr], 'date' => time()], $extra)];
$btn = fn($chat, $usr, $d) => ['callback_query' => ['id' => 'c', 'data' => $d, 'from' => ['id' => 9, 'username' => $usr], 'message' => ['chat' => ['id' => $chat], 'message_id' => 6]]];
$S = fn($m) => tg_registrar_update($m);
try {
  // (1) cambio de precinto
  $S($msg($cc, $U, ['text' => '/start'])); $S($btn($cc, $U, 'r:new')); $S($btn($cc, $U, 'r:s:s' . $X)); $S($msg($cc, $U, ['location' => ['latitude' => 10.1, 'longitude' => -67.1]])); $L = $ll();
  $T('el evento «Cambio de precinto» aparece en el reporte por Telegram', strpos($kbs($L, $cc), 'Cambio de precinto') !== false || strpos(json_encode(json_decode($kbs($L, $cc)), JSON_UNESCAPED_UNICODE), 'Cambio de precinto') !== false);
  $S($btn($cc, $U, 'r:e:' . array_search('Cambio de precinto', TGR_EVENTOS, true))); $L = $ll();
  $T('pide los precintos nuevos y muestra los actuales', strpos($txt($L, $cc), 'Precintos nuevos') !== false && strpos($txt($L, $cc), 'VIEJO-1') !== false);
  $S($msg($cc, $U, ['text' => 'nuevo-11, NUEVO-22'])); $L = $ll();
  $T('acepta varios precintos y pasa al detalle', strpos($txt($L, $cc), 'NUEVO-11, NUEVO-22') !== false && strpos($txt($L, $cc), 'Detalle') !== false);
  $S($btn($cc, $U, 'r:dq:1')); $L = $ll();
  $T('el resumen muestra los precintos nuevos', strpos($txt($L, $cc), 'Precintos nuevos: NUEVO-11, NUEVO-22') !== false);
  $S($btn($cc, $U, 'r:fin')); $ll();
  $it = null; $ip = null; foreach (q("SELECT path, data FROM docs WHERE coll LIKE 'propuestas/%/items' AND eliminado=0 AND data LIKE ?", ['%PC-' . $X . '%'])->fetchAll() as $rw) { $it = json_decode($rw['data'], true); $ip = $rw['path']; }
  $T('el reporte por aprobar lleva los precintos nuevos', $it && $it['precintosNuevos'] === ['NUEVO-11', 'NUEVO-22'] && $it['novedadTipo'] === 'Cambio de precinto');
  $S($msg($cs, 'jefe', ['text' => '/start v' . tgs_codigo($adm)])); $ll();
  $S($btn($cs, 'jefe', 'g:a:' . tgs_h($ip))); $ll(); $s = doc_get('servicios/s' . $X);
  $T('al aprobarlo, el servicio queda con los precintos nuevos', ($s['precintos'] ?? []) === ['NUEVO-11', 'NUEVO-22'] && ($s['precintosN'] ?? []) === ['NUEVO-11', 'NUEVO-22']);
  // (2) servicios de ejemplo
  $S($btn($cs, 'jefe', 'g:rep')); $L = $ll();
  $T('los servicios de ejemplo aparecen en Telegram para probar', strpos($kbs($L, $cs), 'r:s:ej' . $X) !== false);
  // (3) vincular otro usuario
  $S($msg($cs, 'jefe', ['text' => '/menu'])); $L = $ll(); $T('el menú de la sala tiene «Vincular otro usuario»', strpos($kbs($L, $cs), 'g:vinc') !== false);
  $S($btn($cs, 'jefe', 'g:vinc')); $L = $ll(); $T('explica cómo vincular otro usuario y muestra los vinculados', strpos($txt($L, $cs), 'Vinculados') !== false && strpos($txt($L, $cs), 'Generar código') !== false);
  // (4) foto de la sala: ubicación más reciente y de quién
  q('DELETE FROM gps_dispositivos WHERE imei=?', ['tg-e' . $X]); q('DELETE FROM gps_posiciones WHERE imei=?', ['tg-e' . $X]);
  q("INSERT INTO gps_dispositivos (id, imei, nombre, protocolo, placa, servicio_id, activo, creado, clave_hash, asig_tipo, asig_id, asig_nombre, lat, lon, ultimo) VALUES (?,?,?,?,?,?,1,?,?,?,?,?,?,?,?)",
      [nuevo_id(), 'tg-e' . $X, 'Telegram · Pedro', 'telegram', '', '', ahora_ms(), 'x', 'custodio', 'e' . $X, 'Pedro Precinto', 10.25, -67.5, ahora_ms() - 120000]);
  $d = foto_datos_subida(['id' => $adm, 'rol' => 'admin', 'nombre' => 'Admin'], json_encode(['sid' => 's' . $X, 'canal' => 'la web']));
  $T('foto de la sala sin ubicación: toma la más reciente del servicio y dice de quién es (' . ($d['ubiDe'] ?? '') . ')', ($d['lat'] ?? 0) == 10.25 && strpos($d['ubiDe'] ?? '', 'Custodio Pedro Precinto · Telegram') === 0 && strpos($d['ubiDe'], 'hace 2 min') !== false);
  $d2 = foto_datos_subida(['id' => $adm, 'rol' => 'admin', 'nombre' => 'Admin'], json_encode(['sid' => 's' . $X, 'lat' => 9, 'lon' => -66, 'ubiDe' => 'Chofer X']));
  $T('si el reporte trae su ubicación, se respeta y se dice de quién', ($d2['lat'] ?? 0) == 9 && $d2['ubiDe'] === 'Chofer X');
  // (5) chofer con GPS
  $T('un chofer con GPS queda como chofer (por su ficha, aunque el perfil no lo diga)', gps_es_chofer('c' . $X, false) === true && gps_es_chofer('e' . $X, true) === false);
  // (6) cédula repetida por la API
  $tok = bin2hex(random_bytes(16)); q('INSERT INTO sesiones (token_hash, usuario_id, creado, expira) VALUES (?,?,?,?)', [hash('sha256', $tok), $adm, ahora_ms(), ahora_ms() + 3600000]);
  $sync = function ($ops) use ($tok) { $ch = curl_init('http://127.0.0.1:8095/api/index.php?r=sync'); curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_POSTFIELDS => json_encode(['cursor' => 0, 'ops' => $ops]), CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $tok, 'Origin: http://localhost:8095']]); return json_decode((string) curl_exec($ch), true); };
  $r1 = $sync([['id' => 'd1' . $X, 'k' => 'set', 'path' => 'escoltas/n' . $X, 'data' => ['nombre' => 'Copia', 'cedula' => 'V-77.' . substr($X, -5) . '1']]]);
  $T('la API rechaza un custodio con la cédula de otro custodio', ($r1['resultados'][0]['ok'] ?? true) === false && strpos((string) ($r1['resultados'][0]['error'] ?? json_encode($r1)), 'Ya existe un custodio con la cédula') !== false);
  $r2 = $sync([['id' => 'd2' . $X, 'k' => 'set', 'path' => 'conductores/n' . $X, 'data' => ['nombre' => 'Pedro Precinto', 'cedula' => '77' . substr($X, -5) . '1']]]);
  $T('pero sí acepta a la misma persona como chofer', ($r2['resultados'][0]['ok'] ?? false) === true);
  q('DELETE FROM sesiones WHERE token_hash=?', [hash('sha256', $tok)]);
} finally {
  tgs_desvincular($adm); q("DELETE FROM docs WHERE path LIKE ? OR data LIKE ?", ['%' . $X . '%', '%PC-' . $X . '%']); q('DELETE FROM gps_dispositivos WHERE imei=?', ['tg-e' . $X]); q("DELETE FROM correos WHERE asunto LIKE ?", ['%PC-' . $X . '%']);
  q('DELETE FROM telegram_chats WHERE chat_id IN (?,?)', [$cc, $cs]); foreach ([$cc, $cs] as $c) foreach (['tgr:', 'tgmodo:', 'tgof:', 'tgs:'] as $k) ajuste_guardar($k . $c, '');
  proc_terminate($pr); @array_map('unlink', glob($dir . '/*')); @rmdir($dir);
}
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
