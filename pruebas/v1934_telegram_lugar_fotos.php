<?php
/* 1.9.34: Telegram con el nombre del lugar y fotos selladas. Con Telegram y mapas simulados (RCC_TG_BASE, RCC_GEO_BASE): la ubicación
   compartida queda con el nombre del lugar (dirección + punto del catálogo cercano), un punto del catálogo se nombra exacto, la consulta
   se guarda; la foto se guarda con la franja de datos impresa; el reporte lleva «GPS de: Telegram de …» y la precisión; al aprobar un
   reporte viejo con «Ubicación GPS (Telegram)» se pone el nombre del lugar. Uso: php pruebas/v1934_telegram_lugar_fotos.php <srv> */
$srv = $argv[1]; $dir = sys_get_temp_dir() . '/rcc_tgl_' . getmypid(); @mkdir($dir); $r = $dir . '/r.php';
// foto de prueba: blanca, 1200 x 900
$im = imagecreatetruecolor(1200, 900); imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255)); ob_start(); imagejpeg($im, null, 90); file_put_contents($dir . '/foto.jpg', ob_get_clean());
file_put_contents($r, '<?php $u = $_SERVER["REQUEST_URI"];
if (strpos($u, "/reverse") === 0) { file_put_contents(__DIR__ . "/geo.txt", "1\n", FILE_APPEND); header("Content-Type: application/json"); echo json_encode(["address" => ["road" => "Autopista Regional del Centro", "town" => "Maracay", "state" => "Aragua"]]); exit; }
if (strpos($u, "/file/") === 0) { header("Content-Type: image/jpeg"); readfile(__DIR__ . "/foto.jpg"); exit; }
header("Content-Type: application/json"); preg_match("#/bot[^/]+/(\\w+)#", $u, $m); $f = $m[1] ?? "";
file_put_contents(__DIR__ . "/llamadas.txt", json_encode(["f" => $f, "p" => $_POST], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
if ($f === "getFile") { echo "{\"ok\":true,\"result\":{\"file_path\":\"photos/a.jpg\"}}"; exit; }
if ($f === "getUpdates") { echo "{\"ok\":true,\"result\":[]}"; exit; } if ($f === "getMe") { echo "{\"ok\":true,\"result\":{\"username\":\"sala_bot\"}}"; exit; }
echo "{\"ok\":true,\"result\":{\"message_id\":1}}";');
$pr = proc_open(['php', '-S', '127.0.0.1:8062', $r], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp); usleep(500000);
putenv('RCC_TG_BASE=http://127.0.0.1:8062'); putenv('RCC_GEO_BASE=http://127.0.0.1:8062'); putenv('RCC_TELEGRAM_TOKEN=123456:' . str_repeat('K', 35));
chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/telegram.php'; require_once 'lib/tg_roles.php'; require_once 'lib/lugar.php'; require_once 'lib/almacen.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$ll = function () use ($dir) { $o = []; foreach (@file($dir . '/llamadas.txt') ?: [] as $l) $o[] = json_decode($l, true); @unlink($dir . '/llamadas.txt'); return $o; };
$geo = fn() => count(@file($dir . '/geo.txt') ?: []);
$txt = fn($L, $chat) => implode("\n---\n", array_map(fn($x) => html_entity_decode(strip_tags($x['p']['text'] ?? ''), ENT_QUOTES, 'UTF-8'), array_filter($L, fn($x) => in_array($x['f'], ['sendMessage', 'editMessageText'], true) && (string) ($x['p']['chat_id'] ?? '') === (string) $chat)));
$X = 'l' . getmypid(); $cc = '62' . substr((string) getmypid(), -5); $cs = '72' . substr((string) getmypid(), -5);
tg_esquema();
$uid = q1("SELECT id FROM usuarios WHERE rol='admin' AND activo=1 ORDER BY creado LIMIT 1")['id'];
$cat0 = doc_get('catalogo/general');
db()->beginTransaction();
doc_put('catalogo/general', array_merge($cat0 ?: [], ['puntos' => array_merge((array) (($cat0 ?: [])['puntos'] ?? []), [['nombre' => 'Peaje Tazón ' . $X, 'coords' => '10.4000, -66.9000']])]), 'test');
doc_put('escoltas/e' . $X, ['nombre' => 'Lucía Lugar', 'telegram' => '@lug_' . $X, 'activo' => true], 'test');
doc_put('servicios/s' . $X, ['numero' => 'LG-' . $X, 'estado' => 'ruta', 'origen' => 'Caracas', 'destino' => 'Maracay', 'placa' => 'LG1', 'cliente' => 'Cliente Lugar', 'inicioRuta' => gmdate('c'), 'escolta' => ['escId' => 'e' . $X, 'nombre' => 'Lucía Lugar']], 'test');
db()->commit();
$msg = fn($chat, $usr, $extra) => ['message' => array_merge(['chat' => ['id' => $chat], 'from' => ['id' => 9, 'username' => $usr], 'date' => time()], $extra)];
$btn = fn($chat, $usr, $d) => ['callback_query' => ['id' => 'c', 'data' => $d, 'from' => ['id' => 9, 'username' => $usr], 'message' => ['chat' => ['id' => $chat], 'message_id' => 5]]];
$S = fn($m) => tg_registrar_update($m); $U = 'lug_' . $X;
try {
  $S($msg($cs, 'jefe', ['text' => '/start v' . tgs_codigo($uid)])); $ll();
  // ubicación a ~2 km del peaje del catálogo
  $S($msg($cc, $U, ['text' => '/reporte'])); $S($btn($cc, $U, 'r:s:s' . $X)); $ll(); $g0 = $geo();
  $S($msg($cc, $U, ['location' => ['latitude' => 10.418, 'longitude' => -66.9, 'horizontal_accuracy' => 12.4]])); $L = $ll(); $e = tgr_estado($cc) ?? [];
  $T('la ubicación queda con el nombre del lugar y el punto cercano (' . ($e['ubicacion'] ?? '') . ')', ($e['ubicacion'] ?? '') === 'Autopista Regional del Centro, Maracay (Aragua) · a 2,0 km de Peaje Tazón ' . $X);
  $T('el custodio lo ve en Telegram, con la precisión', strpos($txt($L, $cc), 'Autopista Regional del Centro') !== false && strpos($txt($L, $cc), '±12 m') !== false);
  $T('queda «GPS de: Telegram de Lucía Lugar» y la precisión', ($e['gpsQuien'] ?? '') === 'Telegram de Lucía Lugar' && ($e['precision'] ?? 0) === 12);
  $T('se consultó el mapa una vez', $geo() === $g0 + 1);
  // foto sellada
  $S($btn($cc, $U, 'r:e:2')); $S($btn($cc, $U, 'r:dq:0')); $ll();
  $S($msg($cc, $U, ['photo' => [['file_id' => 'f1']]])); $ll(); $e = tgr_estado($cc) ?? [];
  $f = q1('SELECT * FROM fotos WHERE id=?', [$e['fotos'][0] ?? '']); $b = $f ? almacen_leer($f['almacen'], $f['clave']) : null; $img = $b ? @imagecreatefromstring($b) : null;
  $px = function ($x, $y) use ($img) { $c = imagecolorat($img, $x, $y); return [($c >> 16) & 255, ($c >> 8) & 255, $c & 255]; };
  $abajo = $img ? $px(5, imagesy($img) - 5) : [255, 255, 255]; $arriba = $img ? $px(5, 5) : [0, 0, 0];
  $T('la foto se guarda con la franja de datos impresa abajo (la foto era blanca)', $img && $abajo[0] < 160 && $arriba[0] > 240 && $f['tipo'] === 'image/jpeg');
  $claro = 0; if ($img) { $y0 = imagesy($img) - 1; for ($x = 0; $x < imagesx($img); $x += 2) for ($y = $y0 - 140; $y < $y0; $y += 2) { [$rr] = $px($x, $y); if ($rr > 200) $claro++; } }
  $T('la franja tiene texto (letras claras sobre fondo oscuro)', $claro > 200);
  $T('la franja dice quién, guía, hora, ubicación, evento y «Enviado por Telegram»', ($sl = tgr_sello($e, tgr_persona($U, ''))) && strpos($sl[0], 'Lucía Lugar · Custodio') === 0 && strpos($sl[1], 'Guía LG-' . $X) === 0 && preg_match('#^\d\d/\d\d/\d{4} #', $sl[2]) && strpos($sl[3], 'Autopista Regional del Centro') !== false && strpos($sl[3], '±12 m') !== false && strpos($sl[4], 'Evento: Alcabala o control') === 0 && strpos($sl[5], 'Enviado por Telegram') !== false);
  $S($btn($cc, $U, 'r:fin')); $ll();
  $it = null; foreach (q("SELECT data FROM docs WHERE coll LIKE 'propuestas/%/items' AND eliminado=0 AND data LIKE ?", ['%LG-' . $X . '%'])->fetchAll() as $rw) $it = json_decode($rw['data'], true);
  $T('el reporte por aprobar trae el nombre del lugar, el GPS y la precisión', $it && strpos($it['ubicacion'], 'Autopista Regional') === 0 && $it['gpsQuien'] === 'Telegram de Lucía Lugar' && $it['precision'] === 12);
  // un punto del catálogo se nombra exacto, sin consultar el mapa
  $g1 = $geo(); $T('en un punto del catálogo se nombra exacto, sin consultar el mapa', lugar_nombre(10.4, -66.9) === 'Peaje Tazón ' . $X && $geo() === $g1);
  $T('la misma dirección no se vuelve a consultar (se guarda)', lugar_nombre(10.418, -66.9) !== '' && $geo() === $g1);
  // aprobar un reporte viejo con «Ubicación GPS (Telegram)»
  db()->beginTransaction(); doc_put('propuestas/tg-e' . $X . '/items/viejo' . $X, ['servicioId' => 's' . $X, 'numero' => 'LG-' . $X, 't' => gmdate('c'), 'ubicacion' => 'Ubicación GPS (Telegram)', 'coords' => '10.4, -66.9', 'estado' => 'ruta', 'novedadTipo' => 'Sin novedad', 'porNombre' => 'Lucía Lugar', 'rev' => 'pendiente'], 'test'); db()->commit();
  $S($btn($cs, 'jefe', 'g:a:' . tgs_h('propuestas/tg-e' . $X . '/items/viejo' . $X))); $ll();
  $rv = null; foreach (q("SELECT data FROM docs WHERE coll=? AND eliminado=0", ['servicios/s' . $X . '/reportes'])->fetchAll() as $rw) { $d = json_decode($rw['data'], true); if (($d['coords'] ?? '') === '10.4, -66.9') $rv = $d; }
  $T('al aprobar un reporte con «Ubicación GPS (Telegram)» se publica con el nombre del lugar', $rv && $rv['ubicacion'] === 'Peaje Tazón ' . $X);
} finally {
  tgs_desvincular($uid); db()->beginTransaction(); if ($cat0) doc_put('catalogo/general', $cat0, 'test'); else doc_put('catalogo/general', null, 'test'); db()->commit();
  q("DELETE FROM docs WHERE path LIKE ? OR data LIKE ?", ['%' . $X . '%', '%LG-' . $X . '%']); q("DELETE FROM correos WHERE asunto LIKE ?", ['%LG-' . $X . '%']); q("DELETE FROM ajustes WHERE clave LIKE 'geo:10.4%'");
  q('DELETE FROM telegram_chats WHERE chat_id IN (?,?)', [$cc, $cs]); foreach ([$cc, $cs] as $c) { ajuste_guardar('tgr:' . $c, ''); ajuste_guardar('tgmodo:' . $c, ''); }
  proc_terminate($pr); @array_map('unlink', glob($dir . '/*')); @rmdir($dir);
}
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
