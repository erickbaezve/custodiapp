<?php
/* 1.9.89: paradas por el bot de Telegram del custodio. Al elegir «Parada» el bot pregunta a qué parada llegaron (las que faltan, más
   «otra parada»); con «Reanuda la marcha» pregunta de cuál salen. El reporte lleva la parada y, al aprobarlo por Telegram, el servicio
   queda con la llegada y la salida anotadas (hora y quién), aunque la parada no tenga coordenadas. Uso: php pruebas/v1989_telegram_paradas.php <srv> */
$srv = $argv[1]; $dir = sys_get_temp_dir() . '/rcc_tgp_' . getmypid(); @mkdir($dir); $r = $dir . '/r.php';
// una imagen JPEG de 8x8 para las fotos
$im = imagecreatetruecolor(8, 8); ob_start(); imagejpeg($im); file_put_contents($dir . '/foto.jpg', ob_get_clean());
file_put_contents($r, '<?php $u = $_SERVER["REQUEST_URI"]; if (strpos($u, "/file/") === 0) { header("Content-Type: image/jpeg"); readfile(__DIR__ . "/foto.jpg"); exit; }
header("Content-Type: application/json"); preg_match("#/bot[^/]+/(\\w+)#", $u, $m); $f = $m[1] ?? "";
file_put_contents(__DIR__ . "/llamadas.txt", json_encode(["f" => $f, "p" => $_POST], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
if ($f === "getFile") { echo "{\"ok\":true,\"result\":{\"file_path\":\"photos/a.jpg\"}}"; exit; }
echo "{\"ok\":true,\"result\":{\"message_id\":1}}";');
$pr = proc_open(['php', '-S', '127.0.0.1:8197', $r], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp); usleep(500000);
putenv('RCC_TG_BASE=http://127.0.0.1:8197'); putenv('RCC_TELEGRAM_TOKEN=123456:' . str_repeat('D', 35));
chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/telegram.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$ll = function () use ($dir) { $o = []; foreach (@file($dir . '/llamadas.txt') ?: [] as $l) $o[] = json_decode($l, true); @unlink($dir . '/llamadas.txt'); return $o; };
$ult = function ($L) { $t = ''; foreach ($L as $x) if (in_array($x['f'], ['sendMessage', 'editMessageText'], true)) $t = html_entity_decode(strip_tags($x['p']['text'] ?? ''), ENT_QUOTES, 'UTF-8'); return $t; };
$X = 'q' . getmypid(); $chat = '9' . substr((string) getmypid(), -6);
tg_esquema();
db()->beginTransaction();
doc_put('escoltas/e' . $X, ['nombre' => 'Custodio Telegram', 'telegram' => '@custodio_' . $X, 'tel' => '3001112233', 'activo' => true], 'test');
doc_put('servicios/s' . $X, ['numero' => 'TG-' . $X, 'estado' => 'ruta', 'origen' => 'Caracas', 'destino' => 'Valencia', 'placa' => 'AA1', 'escolta' => ['escId' => 'e' . $X, 'nombre' => 'Custodio Telegram'], 'inicioRuta' => gmdate('c'), 'paradasP' => [['n' => 'Templo Historico', 'min' => '2'], ['n' => 'La Parada', 'min' => '10']], 'paradasEst' => []], 'test');
db()->commit();
$msg = fn($extra) => ['message' => array_merge(['chat' => ['id' => $chat], 'from' => ['id' => 5, 'username' => 'custodio_' . $X]], $extra)];
$btn = fn($d) => ['callback_query' => ['id' => 'c', 'data' => $d, 'from' => ['id' => 5, 'username' => 'custodio_' . $X], 'message' => ['chat' => ['id' => $chat], 'message_id' => 3]]];
try {
  require_once 'lib/tg_sala.php'; $sala = ['uid' => 'u' . $X, 'nombre' => 'Coord Prueba'];
  $prop = function ($ev) use ($X) { $it = null; $p = null; foreach (q("SELECT path, data FROM docs WHERE coll LIKE 'propuestas/%/items' AND data LIKE ? AND data LIKE ?", ['%TG-' . $X . '%', '%' . $ev . '%'])->fetchAll() as $rw) { $it = json_decode($rw['data'], true); $p = $rw['path']; } return [$p, $it]; };
  $ll(); tg_registrar_update($msg(['text' => '/reporte'])); tg_registrar_update($btn('r:s:s' . $X)); tg_registrar_update($msg(['location' => ['latitude' => 7.83, 'longitude' => -72.47]])); $L = $ll();
  $kb = json_decode($L[count($L) - 1]['p']['reply_markup'] ?? '{}', true);
  $T('el menú de eventos tiene «Parada» y «Reanuda la marcha»', strpos(json_encode($kb, JSON_UNESCAPED_UNICODE), 'Parada autorizada') !== false && strpos(json_encode($kb, JSON_UNESCAPED_UNICODE), 'Reanuda la marcha') !== false);
  tg_registrar_update($btn('r:e:4')); $L = $ll(); $kb = json_encode(json_decode($L[count($L) - 1]['p']['reply_markup'] ?? '{}', true), JSON_UNESCAPED_UNICODE);
  $T('«Parada»: pregunta a qué parada llegaron con las programadas y «otra parada»', strpos($ult($L), 'A qué parada llegaron') !== false && strpos($kb, 'Llegada · Parada 1 · Templo Historico') !== false && strpos($kb, 'Parada 2 · La Parada') !== false && strpos($kb, 'otra parada') !== false);
  tg_registrar_update($btn('r:pa:0')); $L = $ll(); $T('al elegirla sigue con el detalle', strpos($ult($L), 'detalle') !== false);
  tg_registrar_update($btn('r:sd')); tg_registrar_update($btn('r:fin')); $ll();
  [$pp, $it] = $prop('Parada autorizada');
  $T('el reporte queda por aprobar con la parada (llegada a la 1) y estado «detenido»', $it && ($it['parada']['a'] ?? '') === 'llego' && (int) ($it['parada']['i'] ?? -9) === 0 && $it['estado'] === 'detenido');
  [$ok1] = tgs_aprobar($pp, $it, $sala); $s = doc_get('servicios/s' . $X); $e0 = $s['paradasEst'][0] ?? [];
  $T('al aprobarlo por Telegram el servicio anota la llegada (hora, quién, manual) y aprende la ubicación', $ok1 && !empty($e0['llego']) && ($e0['por'] ?? '') === 'Custodio Telegram' && !empty($e0['manual']) && ($s['paradasP'][0]['coords'] ?? '') === '7.83, -72.47');
  // reanudar
  tg_registrar_update($msg(['text' => 'reporte'])); tg_registrar_update($btn('r:s:s' . $X)); tg_registrar_update($msg(['location' => ['latitude' => 7.84, 'longitude' => -72.48]])); $ll();
  tg_registrar_update($btn('r:e:8')); $L = $ll(); $kb = json_encode(json_decode($L[count($L) - 1]['p']['reply_markup'] ?? '{}', true), JSON_UNESCAPED_UNICODE);
  $T('«Reanuda la marcha»: pregunta de qué parada salen y ofrece la 1 (la única con llegada)', strpos($ult($L), 'De qué parada salen') !== false && strpos($kb, 'Salida · Parada 1 · Templo Historico') !== false && strpos($kb, 'La Parada') === false);
  tg_registrar_update($btn('r:pa:0')); tg_registrar_update($btn('r:sd')); tg_registrar_update($btn('r:fin')); $ll();
  [$pp2, $it2] = $prop('Reanuda la marcha');
  [$ok2] = tgs_aprobar($pp2, $it2, $sala); $s = doc_get('servicios/s' . $X); $e0 = $s['paradasEst'][0] ?? [];
  $T('al aprobar la salida el servicio queda en ruta y la parada con llegada y salida', $ok2 && $s['estado'] === 'ruta' && !empty($e0['salio']) && $e0['salio'] >= $e0['llego'] && ($e0['porS'] ?? '') === 'Custodio Telegram');
  // otra parada no programada
  tg_registrar_update($msg(['text' => 'reporte'])); tg_registrar_update($btn('r:s:s' . $X)); tg_registrar_update($msg(['location' => ['latitude' => 7.9, 'longitude' => -72.5]])); $ll();
  tg_registrar_update($btn('r:e:4')); $L = $ll(); $kb = json_decode($L[count($L) - 1]['p']['reply_markup'] ?? '{}', true); $ix = null;
  foreach (($kb['inline_keyboard'] ?? []) as $fila) foreach ($fila as $b) if (strpos($b['text'], 'otra parada') !== false) $ix = $b['callback_data'];
  tg_registrar_update($btn((string) $ix)); tg_registrar_update($btn('r:sd')); tg_registrar_update($btn('r:fin')); $ll();
  $it3 = null; $pp3 = null; foreach (q("SELECT path, data FROM docs WHERE coll LIKE 'propuestas/%/items' AND data LIKE ? AND data LIKE ? AND data LIKE ?", ['%TG-' . $X . '%', '%Parada autorizada%', '%7.9, -72.5%'])->fetchAll() as $rw) { $it3 = json_decode($rw['data'], true); $pp3 = $rw['path']; }
  if ($it3) tgs_aprobar($pp3, $it3, $sala); $s = doc_get('servicios/s' . $X);
  $T('«otra parada»: se agrega a la ruta como parada extra (con el lugar de la ubicación compartida) y su llegada', $it3 && ($it3['parada']['i'] ?? 0) === -1 && count($s['paradasP']) === 3 && ($s['paradasP'][2]['n'] ?? '') !== '' && ($s['paradasP'][2]['n'] ?? '') === ($it3['parada']['n'] ?? '#') && !empty($s['paradasP'][2]['extra']) && !empty($s['paradasEst'][2]['llego']));
} finally {
  q("DELETE FROM docs WHERE path LIKE ? OR data LIKE ?", ['%' . $X . '%', '%' . $X . '%']); ajuste_guardar('tgr:' . $chat, '');
  proc_terminate($pr); @array_map('unlink', glob($dir . '/*')); @rmdir($dir);
}
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
