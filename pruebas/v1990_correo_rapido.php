<?php
/* 1.9.90: el reporte por correo sale rápido. Con un SMTP simulado (127.0.0.1:2527) y un Telegram simulado (RCC_TG_BASE, :8198) se comprueba:
   el correo sale antes que Telegram; 20 destinatarios = un solo envío (copia oculta); las fotos por Telegram van en un álbum y se suben
   una sola vez (al segundo destinatario se reenvía su file_id); getUpdates no se repite en cada reporte; un correo viejo con error no
   frena al nuevo y espera antes de reintentar; en la sincronización Telegram sale después de responder; un Telegram en curso no se duplica.
   Uso: php pruebas/v1990_correo_rapido.php <srv> */
$srv = realpath($argv[1]); $dir = sys_get_temp_dir() . '/rcc_v1990_' . getmypid(); @mkdir($dir); $log = $dir . '/orden.txt';
file_put_contents($dir . '/smtp.php', '<?php $s = stream_socket_server("tcp://127.0.0.1:2527", $e, $es); $L = $argv[1];
while ($c = @stream_socket_accept($s, 90)) { fwrite($c, "220 hola\r\n"); $rcpt = []; $enData = false;
  while (($l = fgets($c)) !== false) {
    if ($enData) { if (rtrim($l, "\r\n") === ".") { $enData = false; $f = (bool) array_filter($rcpt, fn($x) => strpos($x, "falla") !== false);
        if ($f) fwrite($c, "451 falla simulada\r\n"); else { file_put_contents($L, json_encode(["t" => microtime(true), "f" => "smtp", "n" => count($rcpt)]) . "\n", FILE_APPEND); fwrite($c, "250 ok\r\n"); } } continue; }
    $u = strtoupper(substr(rtrim($l), 0, 4));
    if ($u === "EHLO" || $u === "HELO") fwrite($c, "250 hola\r\n"); elseif ($u === "RCPT") { preg_match("/<([^>]+)>/", $l, $m); $rcpt[] = $m[1]; fwrite($c, "250 ok\r\n"); }
    elseif ($u === "DATA") { $enData = true; fwrite($c, "354 adelante\r\n"); } elseif ($u === "QUIT") { fwrite($c, "221 chao\r\n"); break; } else fwrite($c, "250 ok\r\n");
  } fclose($c); }');
file_put_contents($dir . '/tg.php', '<?php header("Content-Type: application/json"); preg_match("#/bot[^/]+/(\\w+)#", $_SERVER["REQUEST_URI"], $m); $f = $m[1] ?? "";
file_put_contents(getenv("TGLOG") ?: __DIR__ . "/orden.txt", json_encode(["t" => microtime(true), "f" => $f, "p" => $_POST, "files" => array_keys($_FILES)]) . "\n", FILE_APPEND);
$ph = fn($i) => ["message_id" => $i, "photo" => [["file_id" => "chico$i"], ["file_id" => "FID$i"]]];
$r = $f === "getUpdates" ? [] : ($f === "sendMediaGroup" ? array_map($ph, range(1, count(json_decode($_POST["media"] ?? "[]", true)))) : ($f === "sendPhoto" ? $ph(1) : ["message_id" => 1]));
echo json_encode(["ok" => true, "result" => $r]);');
$p1 = proc_open(['php', $dir . '/smtp.php', $log], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $x1);
$p2 = proc_open(['php', '-S', '127.0.0.1:8198', $dir . '/tg.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $x2, null, ['TGLOG' => $log] + getenv()); usleep(600000);
$env = ['RCC_TG_BASE' => 'http://127.0.0.1:8198', 'RCC_TELEGRAM_TOKEN' => '123456:' . str_repeat('A', 35), 'RCC_SMTP_REAL' => '1', 'RCC_CORREO_MODO' => 'smtp', 'RCC_SMTP_HOST' => '127.0.0.1', 'RCC_SMTP_PUERTO' => '2527', 'RCC_SMTP_SEGURIDAD' => 'ninguna', 'RCC_CORREO_REMITENTE' => 'sala@empresa.test'];
foreach ($env as $k => $v) putenv("$k=$v");
chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/correo.php'; require_once 'lib/telegram.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$L = function () use ($log) { $o = []; foreach (@file($log) ?: [] as $l) $o[] = json_decode($l, true); @unlink($log); return $o; };
$sin = fn($E) => array_values(array_filter($E, fn($e) => !in_array($e['f'], ['getWebhookInfo', 'setWebhook'], true)));
$foto = fn($k) => ['filename' => "f$k.jpg", 'mimeType' => 'image/jpeg', 'content' => base64_encode("JPEG$k")];
try {
  tg_esquema(); q("DELETE FROM correos WHERE op_id LIKE 'v1990%'"); ajuste_guardar('tg_act_t', '0');
  foreach (['900100200' => 'tgcli1', '900100201' => 'tgcli2'] as $ch => $us) { q('DELETE FROM telegram_chats WHERE chat_id=?', [$ch]); q('INSERT INTO telegram_chats (chat_id, usuario, telefono, nombre, actualizado) VALUES (?,?,?,?,?)', [$ch, $us, null, 'C', ahora_ms()]); }
  $para = []; for ($i = 1; $i <= 20; $i++) $para[] = "dest$i@cliente.test";
  $carga = fn($s) => ['to' => $para, 'subject' => $s, 'body' => 'Sin novedad', 'htmlBody' => '<p>Sin novedad</p>', 'telegram' => ['@tgcli1', '@tgcli2'], 'telegramHtml' => '<b>Reporte</b>', 'tgAdjuntos' => [$foto(1), $foto(2), $foto(3)]];
  $L(); correo_encolar('v1990a', $carga('Reporte A'), 'test');
  $t0 = microtime(true); $r = correo_procesar_cola(3, false, ['v1990a']); $E = $sin($L());
  $iS = array_search('smtp', array_column($E, 'f')); $iT = array_search('sendMessage', array_column($E, 'f'));
  $T('el correo sale antes que Telegram (' . implode(' → ', array_unique(array_column($E, 'f'))) . ')', $iS !== false && $iT !== false && $iS < $iT);
  $sm = array_values(array_filter($E, fn($e) => $e['f'] === 'smtp'));
  $T('20 destinatarios = un solo envío de correo (copia oculta), no 20', count($sm) === 1 && $sm[0]['n'] === 20);
  $mg = array_values(array_filter($E, fn($e) => $e['f'] === 'sendMediaGroup'));
  $T('3 fotos por Telegram = un álbum por destinatario (2 llamadas, no 6 sendPhoto)', count($mg) === 2 && !array_filter($E, fn($e) => $e['f'] === 'sendPhoto'));
  $T('las fotos se suben una sola vez: al segundo destinatario van por file_id', count($mg[0]['files'] ?? []) === 3 && count($mg[1]['files'] ?? []) === 0 && strpos($mg[1]['p']['media'] ?? '', 'FID2') !== false);
  $T('resultado: correo (20) y Telegram (' . ($r['v1990a'] ?? '') . ')', str_starts_with((string) ($r['v1990a'] ?? ''), 'enviado (20) · 2 por Telegram') && q1("SELECT estado FROM correos WHERE op_id='v1990a'")['estado'] === 'enviado');
  $T('se lee getUpdates en el primer reporte', count(array_filter($E, fn($e) => $e['f'] === 'getUpdates')) === 1);
  correo_encolar('v1990b', $carga('Reporte B'), 'test'); correo_procesar_cola(3, false, ['v1990b']); $E = $sin($L());
  $T('el segundo reporte del mismo minuto no vuelve a leer getUpdates (una llamada menos por reporte)', !array_filter($E, fn($e) => $e['f'] === 'getUpdates') && array_filter($E, fn($e) => $e['f'] === 'smtp'));
  // correo viejo con error: no frena al nuevo y espera antes de reintentar
  correo_encolar('v1990v', ['to' => ['falla@cliente.test'], 'subject' => 'Viejo', 'body' => 'x'], 'test');
  $rv = correo_procesar_cola(3); $L();
  $T('un correo que falla queda con espera para reintentar (' . ($rv['v1990v'] ?? '') . ')', str_starts_with((string) ($rv['v1990v'] ?? ''), 'error') && (int) (json_decode(q1("SELECT carga FROM correos WHERE op_id='v1990v'")['carga'], true)['_prox'] ?? 0) > time());
  correo_encolar('v1990c', ['to' => ['nuevo@cliente.test'], 'subject' => 'Nuevo', 'body' => 'x'], 'test');
  $t1 = microtime(true); $rc = correo_procesar_cola(1, false, ['v1990c']); $E = $sin($L());
  $T('con un solo turno, sale el correo nuevo de esta sincronización, no el viejo con error', isset($rc['v1990c']) && !isset($rc['v1990v']) && count($E) === 1);
  $rv2 = correo_procesar_cola(3); $L();
  $T('el correo con error no se reintenta antes de su espera (no demora cada sincronización)', !isset($rv2['v1990v']) && (int) q1("SELECT intentos FROM correos WHERE op_id='v1990v'")['intentos'] === 1);
  q("DELETE FROM correos WHERE op_id='v1990v'");
  // Telegram en curso (turno de otro proceso): no se duplica
  correo_encolar('v1990d', ['to' => [], 'subject' => 'D', 'body' => 'x', 'telegram' => ['@tgcli1'], '_tgl' => time()], 'test');
  $rd = correo_procesar_cola(3); $E = $sin($L());
  $T('si otro proceso está enviando su Telegram, no se envía dos veces', !isset($rd['v1990d']) && !array_filter($E, fn($e) => $e['f'] === 'sendMessage'));
  q("DELETE FROM correos WHERE op_id='v1990d'");
  // En la sincronización: Telegram después de la respuesta (proceso hijo; su salida = la respuesta)
  correo_encolar('v1990e', $carga('Reporte E'), 'test'); ajuste_guardar('tg_act_t', (string) time());
  $hijo = $dir . '/hijo.php'; file_put_contents($hijo, '<?php chdir(' . var_export($srv, true) . '); require "lib/auth.php"; require_once "lib/correo.php"; $r = correo_procesar_cola(3, true, ["v1990e"]); echo json_encode($r), "\n"; fflush(STDOUT); file_put_contents(' . var_export($dir . '/resp_t', true) . ', microtime(true));');
  $out = []; exec('php ' . escapeshellarg($hijo), $out); $re = json_decode($out[0] ?? '{}', true); $E = $sin($L());
  $tr = (float) @file_get_contents($dir . '/resp_t'); $tTg = array_values(array_filter($E, fn($e) => $e['f'] === 'sendMessage'));
  $T('sincronización: la respuesta dice «enviado (20) · Telegram en camino» (' . ($re['v1990e'] ?? '') . ')', ($re['v1990e'] ?? '') === 'enviado (20) · Telegram en camino');
  $T('Telegram se envía después de la respuesta, no antes', $tTg && $tr > 0 && $tTg[0]['t'] > $tr && array_search('smtp', array_column($E, 'f')) < array_search('sendMessage', array_column($E, 'f')));
  $T('al terminar, el correo queda enviado y Telegram enviado', q1("SELECT estado FROM correos WHERE op_id='v1990e'")['estado'] === 'enviado' && count($tTg) === 2);
  $api = file_get_contents('api/index.php'); $app = file_get_contents(__DIR__ . '/../app/rastreo.html');
  $T('la sincronización manda primero los correos que trae y deja Telegram para después', strpos($api, 'correo_procesar_cola(min(10, max(3, count($opsCorreo))), true, $opsCorreo)') !== false && strpos($api, 'else $opsCorreo[] = $id;') !== false);
  $T('la app ya no sube las fotos por segunda vez dentro del correo', strpos($app, 'var getB=srvF?Promise.resolve([]):') !== false);
} catch (Throwable $e) { $T('error inesperado: ' . $e->getMessage() . ' @' . $e->getLine(), false); }
q("DELETE FROM correos WHERE op_id LIKE 'v1990%'"); q("DELETE FROM telegram_chats WHERE chat_id IN ('900100200','900100201')");
proc_terminate($p1); proc_terminate($p2); @array_map('unlink', glob($dir . '/*')); @rmdir($dir);
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
