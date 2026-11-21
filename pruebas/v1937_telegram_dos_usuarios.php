<?php
/* 1.9.37: una persona con usuario coordinador y usuario operador y el mismo Telegram. Vincula el coordinador, el bot le ofrece
   «Vincular como operador», vincula también el operador; el selector muestra los dos y cada uno actúa con su propio usuario
   (la aprobación queda a nombre de quien corresponde). /desvincular quita solo el del rol actual. Uso: php pruebas/v1937_telegram_dos_usuarios.php <srv> */
$srv = $argv[1]; $dir = sys_get_temp_dir() . '/rcc_tgd_' . getmypid(); @mkdir($dir); $r = $dir . '/r.php';
file_put_contents($r, '<?php $u = $_SERVER["REQUEST_URI"]; header("Content-Type: application/json"); preg_match("#/bot[^/]+/(\\w+)#", $u, $m); $f = $m[1] ?? "";
file_put_contents(__DIR__ . "/llamadas.txt", json_encode(["f" => $f, "p" => $_POST], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
if ($f === "getUpdates") { echo "{\"ok\":true,\"result\":[]}"; exit; } if ($f === "getMe") { echo "{\"ok\":true,\"result\":{\"username\":\"sala_bot\"}}"; exit; }
echo "{\"ok\":true,\"result\":{\"message_id\":1}}";');
$pr = proc_open(['php', '-S', '127.0.0.1:8055', $r], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp); usleep(500000);
putenv('RCC_TG_BASE=http://127.0.0.1:8055'); putenv('RCC_TELEGRAM_TOKEN=123456:' . str_repeat('N', 35));
chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/telegram.php'; require_once 'lib/tg_roles.php'; require_once 'lib/tg_mas.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$ll = function () use ($dir) { $o = []; foreach (@file($dir . '/llamadas.txt') ?: [] as $l) $o[] = json_decode($l, true); @unlink($dir . '/llamadas.txt'); return $o; };
$de = fn($L, $chat) => array_values(array_filter($L, fn($x) => in_array($x['f'], ['sendMessage', 'editMessageText'], true) && (string) ($x['p']['chat_id'] ?? '') === (string) $chat));
$txt = fn($L, $chat) => implode("\n---\n", array_map(fn($x) => html_entity_decode(strip_tags($x['p']['text'] ?? ''), ENT_QUOTES, 'UTF-8'), $de($L, $chat)));
$kbs = fn($L, $chat) => implode(' ', array_map(fn($x) => $x['p']['reply_markup'] ?? '', $de($L, $chat)));
$X = 'd' . getmypid(); $ch = '76' . substr((string) getmypid(), -5); $U = 'dos_' . $X;
tg_esquema();
$adm = q1("SELECT id FROM usuarios WHERE usuario='admin1'")['id']; $op = q1("SELECT id FROM usuarios WHERE usuario='oper1'")['id'];
$pA = doc_get('perfiles/' . $adm); $pO = doc_get('perfiles/' . $op);
db()->beginTransaction();
doc_put('perfiles/' . $adm, array_merge($pA, ['telegram' => '@' . $U]), 'test'); doc_put('perfiles/' . $op, array_merge($pO, ['telegram' => '@' . $U]), 'test'); // el mismo Telegram en los dos usuarios
doc_put('servicios/s' . $X, ['numero' => 'DU-' . $X, 'estado' => 'ruta', 'origen' => 'A', 'destino' => 'B', 'placa' => 'DU1'], 'test');
foreach (['p1', 'p2'] as $k) doc_put('propuestas/x' . $X . '/items/' . $k, ['servicioId' => 's' . $X, 'numero' => 'DU-' . $X, 't' => gmdate('c'), 'ubicacion' => 'Peaje ' . $k, 'estado' => 'ruta', 'novedadTipo' => 'Sin novedad', 'porNombre' => 'Custodio', 'rev' => 'pendiente'], 'test');
db()->commit();
$msg = fn($t) => ['message' => ['chat' => ['id' => $ch], 'from' => ['id' => 9, 'username' => $U], 'date' => time(), 'text' => $t]];
$btn = fn($d) => ['callback_query' => ['id' => 'c', 'data' => $d, 'from' => ['id' => 9, 'username' => $U], 'message' => ['chat' => ['id' => $ch], 'message_id' => 4]]];
$S = fn($m) => tg_registrar_update($m);
try {
  $S($msg('/start v' . tgs_codigo($adm))); $L = $ll();
  $T('vincula el usuario coordinador', in_array($adm, tgs_uids($ch), true) && strpos($txt($L, $ch), 'Telegram vinculado') !== false);
  ajuste_guardar('tgof:' . $ch, ''); $S($msg('/start')); $L = $ll();
  $T('el bot ofrece «Vincular como operador» para su otro usuario', strpos($kbs($L, $ch), 't:vinc:' . $op) !== false && strpos($txt($L, $ch), 'operador') !== false);
  $S($btn('t:rol')); $L = $ll();
  $T('el selector también ofrece vincular el operador', strpos($kbs($L, $ch), 't:vinc:' . $op) !== false);
  $S($btn('t:vinc:' . $op)); $L = $ll(); $t = $txt($L, $ch);
  $T('«Vincular como operador» envía el código al correo del operador', strpos($t, 'Código enviado') !== false || strpos($t, 'No se pudo enviar el correo') !== false);
  $code = null; foreach (q("SELECT clave, valor FROM ajustes WHERE clave LIKE 'tgv:%'")->fetchAll() as $a) { $v = json_decode((string) $a['valor'], true); if (($v['uid'] ?? '') === $op) $code = substr($a['clave'], 4); }
  $S($msg((string) $code)); $L = $ll();
  $T('con el código queda vinculado también el operador, sin perder el coordinador', $code && in_array($op, tgs_uids($ch), true) && in_array($adm, tgs_uids($ch), true) && ajuste('tgmodo:' . $ch) === 'operador');
  $S($btn('t:rol')); $L = $ll(); $k = $kbs($L, $ch);
  $T('el selector muestra 🛰 Coordinador y 🎧 Operador', strpos($k, 't:m:coordinador') !== false && strpos($k, 't:m:operador') !== false && strpos($k, 't:vinc:') === false);
  // cada rol actúa con su usuario
  $S($btn('t:m:operador')); $ll(); $S($btn('g:a:' . tgs_h('propuestas/x' . $X . '/items/p1'))); $ll();
  $S($btn('t:m:coordinador')); $ll(); $S($btn('g:a:' . tgs_h('propuestas/x' . $X . '/items/p2'))); $ll();
  $d1 = doc_get('propuestas/x' . $X . '/items/p1'); $d2 = doc_get('propuestas/x' . $X . '/items/p2');
  $T('como operador, la aprobación queda a nombre del operador', ($d1['rev'] ?? '') === 'aprobado' && ($d1['revisadoPor'] ?? '') === $op);
  $T('como coordinador, a nombre del coordinador', ($d2['rev'] ?? '') === 'aprobado' && ($d2['revisadoPor'] ?? '') === $adm);
  $T('los avisos de la sala llegan una sola vez a este Telegram', count(array_filter(tgs_chats(), fn($c) => $c === $ch)) === 1);
  // desvincular solo el del rol actual
  $S($btn('t:m:operador')); $ll(); $S($msg('/desvincular')); $L = $ll();
  $T('/desvincular como operador quita solo el operador', !in_array($op, tgs_uids($ch), true) && in_array($adm, tgs_uids($ch), true) && strpos($txt($L, $ch), 'operador') !== false);
  $S($msg('/menu')); $L = $ll();
  $T('el coordinador sigue funcionando', strpos($txt($L, $ch), 'Sala de control') !== false);
} finally {
  tgs_desvincular($adm); tgs_desvincular($op);
  db()->beginTransaction(); doc_put('perfiles/' . $adm, $pA, 'test'); doc_put('perfiles/' . $op, $pO, 'test'); db()->commit();
  q("DELETE FROM docs WHERE path LIKE ? OR data LIKE ?", ['%' . $X . '%', '%DU-' . $X . '%']); q("DELETE FROM correos WHERE asunto LIKE ?", ['%DU-' . $X . '%']);
  q('DELETE FROM telegram_chats WHERE chat_id=?', [$ch]); foreach (['tgr:', 'tgmodo:', 'tgof:', 'tgvm:', 'tgvp:', 'tgs:'] as $k) ajuste_guardar($k . $ch, '');
  proc_terminate($pr); @array_map('unlink', glob($dir . '/*')); @rmdir($dir);
}
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
