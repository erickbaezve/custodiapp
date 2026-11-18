<?php
/* 1.9.26: reportes por Telegram. Con un Telegram simulado (RCC_TG_BASE) se recorre la conversación: /reporte → servicio → ubicación →
   evento → detalle → foto → Listo, y la entrega (quién recibe + foto del documento firmado). El reporte queda en «Reportes por aprobar».
   Uso: php pruebas/v1926_telegram_reporte.php <srv> */
$srv = $argv[1]; $dir = sys_get_temp_dir() . '/rcc_tgr_' . getmypid(); @mkdir($dir); $r = $dir . '/r.php';
// una imagen JPEG de 8x8 para las fotos
$im = imagecreatetruecolor(8, 8); ob_start(); imagejpeg($im); file_put_contents($dir . '/foto.jpg', ob_get_clean());
file_put_contents($r, '<?php $u = $_SERVER["REQUEST_URI"]; if (strpos($u, "/file/") === 0) { header("Content-Type: image/jpeg"); readfile(__DIR__ . "/foto.jpg"); exit; }
header("Content-Type: application/json"); preg_match("#/bot[^/]+/(\\w+)#", $u, $m); $f = $m[1] ?? "";
file_put_contents(__DIR__ . "/llamadas.txt", json_encode(["f" => $f, "p" => $_POST], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
if ($f === "getFile") { echo "{\"ok\":true,\"result\":{\"file_path\":\"photos/a.jpg\"}}"; exit; }
echo "{\"ok\":true,\"result\":{\"message_id\":1}}";');
$pr = proc_open(['php', '-S', '127.0.0.1:8069', $r], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp); usleep(500000);
putenv('RCC_TG_BASE=http://127.0.0.1:8069'); putenv('RCC_TELEGRAM_TOKEN=123456:' . str_repeat('C', 35));
chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/telegram.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$ll = function () use ($dir) { $o = []; foreach (@file($dir . '/llamadas.txt') ?: [] as $l) $o[] = json_decode($l, true); @unlink($dir . '/llamadas.txt'); return $o; };
$ult = function ($L) { $t = ''; foreach ($L as $x) if (in_array($x['f'], ['sendMessage', 'editMessageText'], true)) $t = html_entity_decode(strip_tags($x['p']['text'] ?? ''), ENT_QUOTES, 'UTF-8'); return $t; };
$X = 'q' . getmypid(); $chat = '9' . substr((string) getmypid(), -6);
tg_esquema();
db()->beginTransaction();
doc_put('escoltas/e' . $X, ['nombre' => 'Custodio Telegram', 'telegram' => '@custodio_' . $X, 'tel' => '3001112233', 'activo' => true], 'test');
doc_put('servicios/s' . $X, ['numero' => 'TG-' . $X, 'estado' => 'ruta', 'origen' => 'Caracas', 'destino' => 'Valencia', 'placa' => 'AA1', 'escolta' => ['escId' => 'e' . $X, 'nombre' => 'Custodio Telegram']], 'test');
db()->commit();
$msg = fn($extra) => ['message' => array_merge(['chat' => ['id' => $chat], 'from' => ['id' => 5, 'username' => 'custodio_' . $X]], $extra)];
$btn = fn($d) => ['callback_query' => ['id' => 'c', 'data' => $d, 'from' => ['id' => 5, 'username' => 'custodio_' . $X], 'message' => ['chat' => ['id' => $chat], 'message_id' => 3]]];
try {
  $ll(); tg_registrar_update($msg(['text' => '/reporte'])); $L = $ll(); $kb = json_decode($L[count($L) - 1]['p']['reply_markup'] ?? '{}', true);
  $T('/reporte reconoce al custodio por su Telegram y muestra sus servicios', strpos($ult($L), 'De cuál servicio') !== false && strpos(json_encode($kb), 'r:s:s' . $X) !== false);
  tg_registrar_update($btn('r:s:s' . $X)); $L = $ll();
  $T('al elegir el servicio pide la ubicación con el botón del GPS', strpos(json_encode($L), 'request_location') !== false);
  tg_registrar_update($msg(['location' => ['latitude' => 10.4806, 'longitude' => -66.9036]])); $L = $ll();
  $T('al compartir la ubicación pide el evento', strpos($ult($L), 'Qué evento') !== false);
  tg_registrar_update($btn('r:e:2')); $L = $ll(); $T('evento elegido: pide el detalle', strpos($ult($L), 'detalle') !== false);
  tg_registrar_update($msg(['text' => 'Revisión de documentos en la alcabala'])); $L = $ll(); $T('con el detalle pide fotos', strpos($ult($L), 'fotos') !== false);
  tg_registrar_update($msg(['photo' => [['file_id' => 'f1']]])); $L = $ll(); $T('la foto se guarda en el sistema', strpos($ult($L), 'Foto 1 recibida') !== false);
  tg_registrar_update($btn('r:fin')); $L = $ll(); $T('«Listo» envía el reporte a la sala', strpos($ult($L), 'Reporte enviado') !== false);
  $it = null; foreach (q("SELECT data FROM docs WHERE coll LIKE 'propuestas/%/items' AND data LIKE ?", ['%TG-' . $X . '%'])->fetchAll() as $rw) $it = json_decode($rw['data'], true);
  $T('queda en «Reportes por aprobar» con ubicación, evento, detalle y foto', $it && $it['rev'] === 'pendiente' && $it['coords'] === '10.4806, -66.9036' && $it['novedadTipo'] === 'Alcabala o control' && count($it['fotos']) === 1 && $it['fuente'] === 'telegram');
  // entrega
  tg_registrar_update($msg(['text' => 'reporte'])); tg_registrar_update($btn('r:s:s' . $X)); tg_registrar_update($msg(['location' => ['latitude' => 10.16, 'longitude' => -68.0]])); tg_registrar_update($btn('r:e:5')); tg_registrar_update($btn('r:sd')); $L = $ll();
  $T('entrega: pide el nombre de quien recibe', strpos($ult($L), 'de quien recibe') !== false);
  tg_registrar_update($msg(['text' => 'María Pérez'])); tg_registrar_update($msg(['text' => 'V-12345678'])); $L = $ll();
  $T('después el documento y la foto del documento firmado', strpos($ult($L), 'documento firmado') !== false);
  tg_registrar_update($msg(['photo' => [['file_id' => 'f2']]])); tg_registrar_update($btn('r:fin')); $ll();
  $it = null; foreach (q("SELECT data FROM docs WHERE coll LIKE 'propuestas/%/items' AND data LIKE ?", ['%María Pérez%'])->fetchAll() as $rw) $it = json_decode($rw['data'], true);
  $T('la entrega llega con quién recibe, su documento y la foto', $it && $it['estado'] === 'entregado' && $it['recibeDoc'] === 'V-12345678' && count($it['fotos']) === 1);
  tg_registrar_update(['message' => ['chat' => ['id' => '777'], 'from' => ['id' => 9, 'username' => 'desconocido'], 'text' => '/reporte']]); $L = $ll();
  $T('alguien sin ficha recibe la explicación (no puede reportar)', strpos($ult($L), 'No encuentro su ficha') !== false);
} finally {
  q("DELETE FROM docs WHERE path LIKE ? OR data LIKE ?", ['%' . $X . '%', '%' . $X . '%']); ajuste_guardar('tgr:' . $chat, '');
  proc_terminate($pr); @array_map('unlink', glob($dir . '/*')); @rmdir($dir);
}
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
