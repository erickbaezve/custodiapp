<?php
/* 1.9.31: un Telegram con varios roles. Con un solo rol el bot va directo a su menú; con varios pregunta «¿Cómo quiere usar el bot?»;
   cada rol tiene su menú y sus comandos (setMyCommands por chat) y el reporte se hace con el rol elegido.
   Uso: php pruebas/v1931_telegram_roles.php <srv> */
$srv = $argv[1]; $dir = sys_get_temp_dir() . '/rcc_tgx_' . getmypid(); @mkdir($dir); $r = $dir . '/r.php';
file_put_contents($r, '<?php $u = $_SERVER["REQUEST_URI"]; header("Content-Type: application/json"); preg_match("#/bot[^/]+/(\\w+)#", $u, $m); $f = $m[1] ?? "";
file_put_contents(__DIR__ . "/llamadas.txt", json_encode(["f" => $f, "p" => $_POST], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
if ($f === "getUpdates") { echo "{\"ok\":true,\"result\":[]}"; exit; } if ($f === "getMe") { echo "{\"ok\":true,\"result\":{\"username\":\"sala_bot\"}}"; exit; }
echo "{\"ok\":true,\"result\":{\"message_id\":1}}";');
$pr = proc_open(['php', '-S', '127.0.0.1:8064', $r], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp); usleep(500000);
putenv('RCC_TG_BASE=http://127.0.0.1:8064'); putenv('RCC_TELEGRAM_TOKEN=123456:' . str_repeat('H', 35));
chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/telegram.php'; require_once 'lib/tg_roles.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$ll = function () use ($dir) { $o = []; foreach (@file($dir . '/llamadas.txt') ?: [] as $l) $o[] = json_decode($l, true); @unlink($dir . '/llamadas.txt'); return $o; };
$a = fn($L, $chat, $f = 'sendMessage') => array_values(array_filter($L, fn($x) => ($x['f'] === $f || ($f === 'sendMessage' && $x['f'] === 'editMessageText')) && (string) ($x['p']['chat_id'] ?? '') === (string) $chat));
$txt = fn($L, $chat) => implode("\n---\n", array_map(fn($x) => html_entity_decode(strip_tags($x['p']['text'] ?? ''), ENT_QUOTES, 'UTF-8'), $a($L, $chat)));
$kbs = fn($L, $chat) => implode(' ', array_map(fn($x) => $x['p']['reply_markup'] ?? '', $a($L, $chat)));
$cmds = function ($L, $chat) { foreach ($L as $x) if ($x['f'] === 'setMyCommands' && strpos((string) ($x['p']['scope'] ?? ''), (string) $chat) !== false) return array_column(json_decode($x['p']['commands'], true), 'command'); return null; };
$X = 'x' . getmypid(); $cm = '74' . substr((string) getmypid(), -5); $c1 = '64' . substr((string) getmypid(), -5); // chat con varios roles y chat de un solo rol
tg_esquema();
$uid = q1("SELECT id FROM usuarios WHERE rol='admin' AND activo=1 ORDER BY creado LIMIT 1")['id'];
db()->beginTransaction();
doc_put('escoltas/e' . $X, ['nombre' => 'Mario Varios', 'telegram' => '@multi_' . $X, 'activo' => true], 'test');
doc_put('conductores/c' . $X, ['nombre' => 'Mario Varios', 'telegram' => '@multi_' . $X, 'activo' => true], 'test');
doc_put('escoltas/u' . $X, ['nombre' => 'Uno Solo', 'telegram' => '@solo_' . $X, 'activo' => true], 'test');
doc_put('perfiles/v' . $X, ['rol' => 'visitante', 'nombre' => 'Mario Varios', 'telegram' => '@multi_' . $X, 'empresas' => ['Cliente M']], 'test');
doc_put('servicios/s1' . $X, ['numero' => 'RC-' . $X, 'estado' => 'ruta', 'origen' => 'Caracas', 'destino' => 'Mérida', 'placa' => 'R1', 'escolta' => ['escId' => 'e' . $X, 'nombre' => 'Mario Varios']], 'test');
doc_put('servicios/s2' . $X, ['numero' => 'RH-' . $X, 'estado' => 'ruta', 'origen' => 'Maracay', 'destino' => 'Coro', 'placa' => 'R2', 'conductor' => ['conId' => 'c' . $X, 'nombre' => 'Mario Varios']], 'test');
doc_put('servicios/s3' . $X, ['numero' => 'RU-' . $X, 'estado' => 'ruta', 'origen' => 'Puerto', 'destino' => 'Barinas', 'placa' => 'R3', 'escolta' => ['escId' => 'u' . $X, 'nombre' => 'Uno Solo']], 'test');
db()->commit();
$msg = fn($chat, $usr, $t) => ['message' => ['chat' => ['id' => $chat], 'from' => ['id' => 9, 'username' => $usr, 'first_name' => 'Mario'], 'date' => time(), 'text' => $t]];
$btn = fn($chat, $usr, $d) => ['callback_query' => ['id' => 'c', 'data' => $d, 'from' => ['id' => 9, 'username' => $usr], 'message' => ['chat' => ['id' => $chat], 'message_id' => 3]]];
$S = fn($m) => tg_registrar_update($m); $M = 'multi_' . $X;
try {
  // un solo rol: directo a su menú
  $S($msg($c1, 'solo_' . $X, '/start')); $L = $ll();
  $T('con un solo rol (custodio) va directo a su menú, sin preguntar', strpos($txt($L, $c1), 'Custodio · Uno Solo') !== false && strpos($txt($L, $c1), 'RU-' . $X) !== false && strpos($kbs($L, $c1), 't:m:') === false && strpos($kbs($L, $c1), 'r:new') !== false);
  $c = $cmds($L, $c1); $T('y el botón «Menú» de Telegram muestra solo los comandos del custodio (' . implode(', ', (array) $c) . ')', $c && in_array('panico', $c, true) && in_array('reporte', $c, true) && !in_array('aprobar', $c, true) && !in_array('rol', $c, true));
  // varios roles: pregunta
  $S($msg($cm, $M, '/start')); $L = $ll(); $k = $kbs($L, $cm);
  $T('con varios roles pregunta «¿Cómo quiere usar el bot?» (custodio, chofer y visitante)', strpos($txt($L, $cm), 'Cómo quiere usar el bot') !== false && strpos($k, 't:m:custodio') !== false && strpos($k, 't:m:chofer') !== false && strpos($k, 't:m:visitante') !== false && strpos($k, 't:m:coordinador') === false);
  // vincula la sala: pasa a coordinador
  $S($msg($cm, $M, '/start v' . tgs_codigo($uid))); $L = $ll();
  $T('al vincular la sala queda como coordinador, con «Cambiar de rol»', strpos($txt($L, $cm), 'Sala de control') !== false && strpos($kbs($L, $cm), 't:rol') !== false && ajuste('tgmodo:' . $cm) === 'coordinador');
  $S($msg($cm, $M, '/start')); $L = $ll();
  $T('/start después recuerda el rol elegido (no vuelve a preguntar)', strpos($txt($L, $cm), 'Sala de control') !== false && strpos($txt($L, $cm), 'Cómo quiere usar') === false);
  $S($btn($cm, $M, 't:rol')); $L = $ll(); $k = $kbs($L, $cm);
  $T('«Cambiar de rol» ofrece los cuatro roles', substr_count($k, 't:m:') === 4 && strpos($k, 't:m:coordinador') !== false);
  // chofer
  $S($btn($cm, $M, 't:m:chofer')); $L = $ll(); $c = $cmds($L, $cm);
  $T('como chofer ve su menú con sus servicios', strpos($txt($L, $cm), 'Chofer · Mario Varios') !== false && strpos($txt($L, $cm), 'RH-' . $X) !== false && strpos($txt($L, $cm), 'RC-' . $X) === false);
  $T('y los comandos del chofer, con /rol por tener varios roles', $c && in_array('panico', $c, true) && in_array('rol', $c, true) && !in_array('aprobar', $c, true));
  $S($msg($cm, $M, '/reporte')); $L = $ll(); $k = $kbs($L, $cm);
  $T('/reporte como chofer lista solo sus servicios de chofer', strpos($k, 'r:s:s2' . $X) !== false && strpos($k, 'r:s:s1' . $X) === false && strpos($k, 'r:s:s3' . $X) === false);
  $S($btn($cm, $M, 'r:x')); $ll();
  $S($msg($cm, $M, 'RU-' . $X)); $L = $ll();
  $T('como chofer, escribir una guía no abre la búsqueda de la sala', strpos($txt($L, $cm), 'Guía RU-') === false && strpos($txt($L, $cm), 'Encontré') === false);
  // custodio
  $S($btn($cm, $M, 't:m:custodio')); $ll(); $S($btn($cm, $M, 'r:new')); $L = $ll(); $k = $kbs($L, $cm);
  $T('como custodio, «Enviar reporte» lista sus servicios de custodio', strpos($k, 'r:s:s1' . $X) !== false && strpos($k, 'r:s:s2' . $X) === false);
  $S($btn($cm, $M, 'r:x')); $ll();
  // coordinador
  $S($btn($cm, $M, 't:m:coordinador')); $L = $ll(); $c = $cmds($L, $cm);
  $T('como coordinador, comandos de la sala', $c && in_array('aprobar', $c, true) && in_array('ruta', $c, true) && !in_array('panico', $c, true));
  $S($msg($cm, $M, '/ayuda')); $L = $ll();
  $T('/ayuda muestra los comandos del rol actual', strpos($txt($L, $cm), 'Comandos · 🛰 Coordinador') !== false && strpos($txt($L, $cm), '/aprobar') !== false);
  $S($msg($cm, $M, '/reporte')); $L = $ll();
  $T('/reporte como coordinador lista todos los servicios', strpos($kbs($L, $cm), 'r:s:s3' . $X) !== false && strpos($kbs($L, $cm), 'r:s:s2' . $X) !== false);
  $S($btn($cm, $M, 'r:x')); $ll();
  // visitante
  $S($btn($cm, $M, 't:m:visitante')); $L = $ll(); $c = $cmds($L, $cm);
  $T('como visitante, su menú y sus comandos (sin reportes de la sala)', (strpos($txt($L, $cm), 'Visitante') !== false || strpos($txt($L, $cm), 'consultar') !== false) && $c && !in_array('aprobar', $c, true) && !in_array('panico', $c, true));
  // un rol que ya no tiene
  tgs_desvincular($uid); $S($btn($cm, $M, 't:m:coordinador')); $L = $ll();
  $T('si pierde un rol (desvinculado), ese botón ya no lo deja entrar', strpos($txt($L, $cm), 'Rol no disponible') !== false);
} finally {
  tgs_desvincular($uid); q("DELETE FROM docs WHERE path LIKE ?", ['%' . $X . '%']);
  q('DELETE FROM telegram_chats WHERE chat_id IN (?,?)', [$cm, $c1]); foreach ([$cm, $c1] as $c) { ajuste_guardar('tgr:' . $c, ''); ajuste_guardar('tgmodo:' . $c, ''); }
  proc_terminate($pr); @array_map('unlink', glob($dir . '/*')); @rmdir($dir);
}
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
