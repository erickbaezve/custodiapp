<?php
/* 1.9.32: el bot de Telegram se maneja con botones y las pantallas se actualizan en el mismo mensaje. Recorre el reporte del custodio
   solo con botones (respuestas rápidas, «Atrás»), la cola de aprobación de la sala (1 de N, siguiente, aprobar → siguiente) y
   «No enviar» con motivos en botones. Uso: php pruebas/v1932_telegram_botones.php <srv> */
$srv = $argv[1]; $dir = sys_get_temp_dir() . '/rcc_tgb_' . getmypid(); @mkdir($dir); $r = $dir . '/r.php';
file_put_contents($r, '<?php $u = $_SERVER["REQUEST_URI"]; header("Content-Type: application/json"); preg_match("#/bot[^/]+/(\\w+)#", $u, $m); $f = $m[1] ?? "";
file_put_contents(__DIR__ . "/llamadas.txt", json_encode(["f" => $f, "p" => $_POST], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
if ($f === "getUpdates") { echo "{\"ok\":true,\"result\":[]}"; exit; } if ($f === "getMe") { echo "{\"ok\":true,\"result\":{\"username\":\"sala_bot\"}}"; exit; }
echo "{\"ok\":true,\"result\":{\"message_id\":1}}";');
$pr = proc_open(['php', '-S', '127.0.0.1:8063', $r], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp); usleep(500000);
putenv('RCC_TG_BASE=http://127.0.0.1:8063'); putenv('RCC_TELEGRAM_TOKEN=123456:' . str_repeat('J', 35));
chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/telegram.php'; require_once 'lib/tg_roles.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$ll = function () use ($dir) { $o = []; foreach (@file($dir . '/llamadas.txt') ?: [] as $l) $o[] = json_decode($l, true); @unlink($dir . '/llamadas.txt'); return $o; };
$de = fn($L, $chat, $fs) => array_values(array_filter($L, fn($x) => in_array($x['f'], $fs, true) && (string) ($x['p']['chat_id'] ?? '') === (string) $chat));
$txt = fn($L, $chat) => implode("\n---\n", array_map(fn($x) => html_entity_decode(strip_tags($x['p']['text'] ?? ''), ENT_QUOTES, 'UTF-8'), $de($L, $chat, ['sendMessage', 'editMessageText'])));
$kbs = fn($L, $chat) => implode(' ', array_map(fn($x) => $x['p']['reply_markup'] ?? '', $de($L, $chat, ['sendMessage', 'editMessageText'])));
$X = 'b' . getmypid(); $cs = '73' . substr((string) getmypid(), -5); $cc = '63' . substr((string) getmypid(), -5);
tg_esquema();
$uid = q1("SELECT id FROM usuarios WHERE rol='admin' AND activo=1 ORDER BY creado LIMIT 1")['id'];
db()->beginTransaction();
doc_put('escoltas/e' . $X, ['nombre' => 'Bruno Botones', 'telegram' => '@bot_' . $X, 'activo' => true], 'test');
doc_put('servicios/s' . $X, ['numero' => 'BT-' . $X, 'estado' => 'ruta', 'origen' => 'Caracas', 'destino' => 'Valencia', 'placa' => 'B1', 'inicioRuta' => gmdate('c'), 'escolta' => ['escId' => 'e' . $X, 'nombre' => 'Bruno Botones']], 'test');
db()->commit();
$msg = fn($chat, $usr, $extra) => ['message' => array_merge(['chat' => ['id' => $chat], 'from' => ['id' => 9, 'username' => $usr], 'date' => time()], $extra)];
$btn = fn($chat, $usr, $d) => ['callback_query' => ['id' => 'c', 'data' => $d, 'from' => ['id' => 9, 'username' => $usr], 'message' => ['chat' => ['id' => $chat], 'message_id' => 77]]];
$S = fn($m) => tg_registrar_update($m); $U = 'bot_' . $X;
$pend = function () use ($X) { $o = []; foreach (q("SELECT path, data FROM docs WHERE coll LIKE 'propuestas/%/items' AND eliminado=0 AND data LIKE ?", ['%BT-' . $X . '%'])->fetchAll() as $rw) { $d = json_decode($rw['data'], true); $o[$rw['path']] = $d; } return $o; };
try {
  $S($msg($cs, 'jefe', ['text' => '/start v' . tgs_codigo($uid)])); $S($msg($cc, $U, ['text' => '/start'])); $ll();
  // 1) una pantalla tocada se actualiza en el mismo mensaje
  $S($btn($cc, $U, 'r:new')); $L = $ll(); $ed = $de($L, $cc, ['editMessageText']);
  $T('al tocar un botón, la pantalla se actualiza en el mismo mensaje (no llena el chat)', count($ed) === 1 && (int) $ed[0]['p']['message_id'] === 77 && !$de($L, $cc, ['sendMessage']) && strpos($txt($L, $cc), 'Paso 1 de 5') !== false);
  // 2) paso de la ubicación: teclado con Enviar ubicación, Atrás y Cancelar
  $S($btn($cc, $U, 'r:s:s' . $X)); $L = $ll(); $k = $kbs($L, $cc);
  $T('ubicación: botones «Enviar mi ubicación», «Atrás» y «Cancelar»', strpos($k, 'request_location') !== false && strpos($k, 'Atr') !== false && strpos($k, 'Cancelar') !== false);
  $S($msg($cc, $U, ['text' => '⬅️ Atrás'])); $L = $ll();
  $T('«⬅️ Atrás» vuelve a elegir el servicio', strpos($txt($L, $cc), 'Paso 1 de 5') !== false && ((tgr_estado($cc) ?? [])['paso'] ?? '') === 'srv');
  $S($btn($cc, $U, 'r:s:s' . $X)); $S($msg($cc, $U, ['location' => ['latitude' => 10.3, 'longitude' => -67.7]])); $L = $ll();
  $T('evento: botones en dos columnas con «Atrás» y «Cancelar»', strpos($kbs($L, $cc), 'r:e:2') !== false && strpos($kbs($L, $cc), 'r:b') !== false && strpos($kbs($L, $cc), 'r:x') !== false);
  // 3) detalle con respuestas rápidas
  $S($btn($cc, $U, 'r:e:2')); $L = $ll();
  $T('detalle: respuestas rápidas para tocar (alcabala)', strpos($kbs($L, $cc), 'r:dq:0') !== false && strpos($txt($L, $cc), 'Paso 4 de 5') !== false && strpos(json_encode(json_decode($kbs($L, $cc)), JSON_UNESCAPED_UNICODE), 'Revisión de documentos, todo en orden') !== false);
  $S($btn($cc, $U, 'r:dq:0')); $L = $ll();
  $T('al tocar la respuesta rápida pasa a fotos con el resumen (detalle incluido)', strpos($txt($L, $cc), 'Detalle: Revisión de documentos, todo en orden') !== false && strpos($kbs($L, $cc), 'r:fin') !== false);
  $S($btn($cc, $U, 'r:b')); $L = $ll();
  $T('«Atrás» desde fotos vuelve al detalle', strpos($txt($L, $cc), 'Paso 4 de 5') !== false);
  $S($btn($cc, $U, 'r:dq:1')); $S($btn($cc, $U, 'r:fin')); $L = $ll();
  $P = $pend(); $d1 = $P ? end($P) : null;
  $T('el reporte hecho solo con botones queda por aprobar con el detalle elegido', $d1 && $d1['novedad'] === 'Revisión de la carga, todo en orden' && $d1['rev'] === 'pendiente');
  $T('al terminar: «Otro reporte» y «Menú»', strpos($kbs($L, $cc), 'r:new') !== false && strpos($kbs($L, $cc), 't:act') !== false);
  // segundo reporte (para la cola)
  $S($btn($cc, $U, 'r:new')); $S($btn($cc, $U, 'r:s:s' . $X)); $S($msg($cc, $U, ['location' => ['latitude' => 10.4, 'longitude' => -67.8]])); $S($btn($cc, $U, 'r:e:0')); $S($btn($cc, $U, 'r:dq:0')); $S($btn($cc, $U, 'r:fin')); $ll();
  // 4) cola de aprobación en una tarjeta
  $S($btn($cs, 'jefe', 'g:p')); $L = $ll();
  $T('«Por aprobar» muestra una tarjeta «1 de 2» con «Siguiente»', strpos($txt($L, $cs), 'Por aprobar · 1 de 2') !== false && strpos($kbs($L, $cs), 'g:pi:1') !== false && count($de($L, $cs, ['sendMessage'])) === 0);
  $S($btn($cs, 'jefe', 'g:pi:1')); $L = $ll();
  $T('«Siguiente» cambia la misma tarjeta a «2 de 2» con «Anterior»', strpos($txt($L, $cs), '2 de 2') !== false && strpos($kbs($L, $cs), 'g:pi:0') !== false);
  $P = $pend(); $h1 = tgs_h(array_keys(array_filter($P, fn($d) => $d['rev'] === 'pendiente'))[0]);
  $S($btn($cs, 'jefe', 'g:a:' . $h1)); $L = $ll();
  $T('al aprobar, la misma tarjeta confirma y muestra el siguiente (1 de 1)', strpos($txt($L, $cs), 'Aprobado y enviado') !== false && strpos($txt($L, $cs), 'Siguiente:') !== false && strpos($txt($L, $cs), '1 de 1') !== false);
  // 5) no enviar con motivos en botones
  $P = $pend(); $h2 = tgs_h(array_keys(array_filter($P, fn($d) => $d['rev'] === 'pendiente'))[0]);
  $S($btn($cs, 'jefe', 'g:x:' . $h2)); $L = $ll();
  $T('«No enviar» con formato de tarjeta (guía, evento, quién lo envió) y cada motivo con su ícono, sin cuadros vacíos (1.9.57)', strpos($txt($L, $cs), 'Guía: ') !== false && strpos($txt($L, $cs), 'Enviado por: ') !== false && (strpos($kbs($L, $cs), '📍 La ubicación no coincide') !== false || strpos($kbs($L, $cs), trim(json_encode('📍 La ubicación no coincide'), '"')) !== false) && strpos($kbs($L, $cs), '▫️') === false && strpos($kbs($L, $cs), trim(json_encode('▫️'), '"')) === false);
  $T('«No enviar» ofrece los motivos en botones y «Volver al reporte»', strpos($kbs($L, $cs), 'g:xm:' . $h2 . ':0') !== false && strpos($kbs($L, $cs), 'g:v:' . $h2) !== false);
  $S($btn($cs, 'jefe', 'g:v:' . $h2)); $L = $ll();
  $T('«Volver al reporte» regresa a la tarjeta', strpos($txt($L, $cs), 'Por aprobar · 1 de 1') !== false);
  $S($btn($cs, 'jefe', 'g:x:' . $h2)); $S($btn($cs, 'jefe', 'g:xm:' . $h2 . ':0')); $L = $ll(); $P = $pend();
  $rech = array_values(array_filter($P, fn($d) => $d['rev'] === 'rechazado'));
  $T('tocar un motivo lo rechaza con ese motivo y avisa al custodio', $rech && $rech[0]['motivo'] === 'La ubicación no coincide' && strpos($txt($L, $cc), 'Motivo: La ubicación no coincide') !== false);
  $T('y la tarjeta queda «Todo al día» con el menú', strpos($txt($L, $cs), 'Todo al día') !== false && strpos($kbs($L, $cs), 'g:m') !== false);
  // 6) menú y ficha con navegación
  $S($msg($cs, 'jefe', ['text' => '/menu'])); $L = $ll();
  $T('el menú de la sala tiene «Buscar guía o placa»', strpos($kbs($L, $cs), 'g:bus') !== false);
  $S($btn($cs, 'jefe', 'g:s:s' . $X)); $L = $ll();
  $T('la ficha del servicio tiene «⬅️ En curso» y «Menú»', strpos($kbs($L, $cs), '"g:r"') !== false && strpos($kbs($L, $cs), '"g:m"') !== false);
  // 7) cancelar
  $S($btn($cc, $U, 'r:new')); $S($btn($cc, $U, 'r:x')); $L = $ll();
  $T('«Cancelar» deja «Nuevo reporte» y «Menú»', strpos($txt($L, $cc), 'Reporte cancelado') !== false && strpos($kbs($L, $cc), 'r:new') !== false && strpos($kbs($L, $cc), 't:act') !== false);
} finally {
  tgs_desvincular($uid); q("DELETE FROM docs WHERE path LIKE ? OR data LIKE ?", ['%' . $X . '%', '%BT-' . $X . '%']); q("DELETE FROM correos WHERE asunto LIKE ?", ['%BT-' . $X . '%']);
  q('DELETE FROM telegram_chats WHERE chat_id IN (?,?)', [$cs, $cc]); foreach ([$cs, $cc] as $c) { ajuste_guardar('tgr:' . $c, ''); ajuste_guardar('tgmodo:' . $c, ''); ajuste_guardar('tgsx:' . $c, ''); }
  proc_terminate($pr); @array_map('unlink', glob($dir . '/*')); @rmdir($dir);
}
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
