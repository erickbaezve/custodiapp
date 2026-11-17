<?php
/* 1.9.18: «Wrong response from the webhook: 403 Forbidden». Telegram simulado (RCC_TG_BASE) que responde getWebhookInfo según un
   archivo de estado y guarda cada llamada. Comprueba: el sistema anota sus rechazos por clave; si el 403 lo dio el sistema, el webhook
   se vuelve a registrar con la clave vigente (también solo, en la lectura periódica); si no, el diagnóstico culpa al cortafuegos;
   «Usar sin webhook» no se reactiva solo. Uso: php pruebas/v1918_telegram_webhook.php <srv> */
$srv = $argv[1]; $dir = sys_get_temp_dir() . '/rcc_tgw_' . getmypid(); @mkdir($dir); $r = $dir . '/r.php';
file_put_contents($r, '<?php header("Content-Type: application/json"); preg_match("#/bot[^/]+/(\\w+)#", $_SERVER["REQUEST_URI"], $m); $f = $m[1] ?? "";
file_put_contents(__DIR__ . "/llamadas.txt", json_encode(["f" => $f, "p" => $_POST]) . "\n", FILE_APPEND);
if ($f === "getWebhookInfo") { echo @file_get_contents(__DIR__ . "/wh.json") ?: "{\"ok\":true,\"result\":{\"url\":\"\"}}"; exit; }
if ($f === "getMe") { echo "{\"ok\":true,\"result\":{\"username\":\"prueba_bot\"}}"; exit; }
if ($f === "getUpdates") { echo "{\"ok\":false,\"error_code\":409,\"description\":\"Conflict: webhook is active\"}"; exit; }
echo "{\"ok\":true,\"result\":true}";');
$pr = proc_open(['php', '-S', '127.0.0.1:8087', $r], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp); usleep(500000);
putenv('RCC_TG_BASE=http://127.0.0.1:8087'); putenv('RCC_TELEGRAM_TOKEN=123456:' . str_repeat('B', 35));
chdir($srv); $cfgF = $srv . '/config.local.php'; $cfg0 = file_get_contents($cfgF);
require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/telegram.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$ll = function () use ($dir) { $o = []; foreach (@file($dir . '/llamadas.txt') ?: [] as $l) { $j = json_decode($l, true); $o[$j['f']] = $j['p']; } @unlink($dir . '/llamadas.txt'); return $o; };
$wh = function ($err, $hace = 60) use ($dir) { file_put_contents($dir . '/wh.json', json_encode(['ok' => true, 'result' => ['url' => url_base() . 'api/index.php?r=telegram', 'pending_update_count' => 3, 'last_error_message' => $err, 'last_error_date' => $err ? time() - $hace : 0]])); };
$paso = function ($o, $re) { foreach ($o['pasos'] as $p) if (preg_match($re, $p[1])) return $p; return null; };
try {
  ajuste_guardar('tg_wh_rech', ''); ajuste_guardar('tg_wh_off', ''); ajuste_guardar('tg_wh_v', '3');
  // 1) el webhook del sistema rechaza un mensaje con otra clave y lo anota
  $c = curl_init('http://localhost:8095/api/index.php?r=telegram'); curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => '{"update_id":1}', CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Telegram-Bot-Api-Secret-Token: clave-vieja']]);
  curl_exec($c); $code = curl_getinfo($c, CURLINFO_HTTP_CODE);
  $T('un mensaje con otra clave se rechaza (' . $code . ') y queda anotado', $code === 403 && tg_wh_rechazo_reciente() !== null);
  // 2) diagnóstico: el 403 lo dio el sistema → se repara con la clave vigente
  $wh('Wrong response from the webhook: 403 Forbidden'); $ll();
  $o = tg_diagnostico(); $L = $ll(); $p = $paso($o, '/Webhook reparado/');
  $T('el diagnóstico repara el webhook: «' . mb_substr($p[1] ?? '', 0, 70) . '…»', $p && $p[0] === 'ok' && isset($L['setWebhook']));
  $T('se registra con la clave guardada en la configuración', ($L['setWebhook']['secret_token'] ?? '') !== '' && ($L['setWebhook']['secret_token'] ?? '') === (string) cfg('telegram_secreto', ''));
  $T('avisa los mensajes en espera', $p && strpos($p[1], '3 mensajes en espera') !== false);
  $T('después de reparar se borra la anotación', tg_wh_rechazo_reciente() === null);
  // 3) 403 sin rechazos del sistema → cortafuegos, sin tocar el webhook
  $wh('Wrong response from the webhook: 403 Forbidden'); $ll();
  $o = tg_diagnostico(); $L = $ll(); $p = $paso($o, '/cortafuegos/');
  $T('si el sistema no rechazó nada, culpa al cortafuegos y da las IP de Telegram', $p && $p[0] === 'bad' && strpos($p[1], '149.154.160.0/20') !== false && strpos($p[1], 'Usar sin webhook') !== false);
  $T('en ese caso no vuelve a registrar el webhook', !isset($L['setWebhook']));
  // 4) un error viejo (más de 1 h) no se presenta como problema actual
  $wh('Wrong response from the webhook: 403 Forbidden', 7200); $o = tg_diagnostico(); $ll();
  $T('un error de hace más de una hora no se marca como falla actual', ($paso($o, '/Webhook de este sistema activo/')[0] ?? '') === 'ok');
  // 5) sin clave en la configuración (reinstalación): se crea una y se registra
  file_put_contents($cfgF, preg_replace("/\\s*'telegram_secreto'\\s*=>\\s*'[^']*',?/", '', file_get_contents($cfgF)));
  tg_wh_rechazo_anotar('sin_clave'); $wh('Wrong response from the webhook: 403 Forbidden'); $ll();
  $o = tg_diagnostico(); $L = $ll();
  $T('sin clave guardada (como tras reinstalar) crea una nueva y la registra', ($paso($o, '/Webhook reparado/')[0] ?? '') === 'ok' && strlen($L['setWebhook']['secret_token'] ?? '') === 32);
  // 6) reparación automática en la lectura periódica (sin abrir el diagnóstico)
  tg_wh_rechazo_anotar('clave'); ajuste_guardar('tg_rep_t', '0'); $wh('Wrong response from the webhook: 403 Forbidden'); $ll();
  tg_actualizar(); $L = $ll(); $T('se repara sola en la lectura periódica de mensajes', isset($L['setWebhook']));
  $ll(); tg_actualizar(); $L = $ll(); $T('la reparación automática se intenta como máximo cada 10 minutos', !isset($L['setWebhook']));
  // 7) «Usar sin webhook» no se reactiva solo
  $api = file_get_contents($srv . '/api/index.php');
  $T('«Usar sin webhook» deja apagada la reactivación automática', (bool) preg_match("/quitar_webhook'\\]\\)\\) \\{ tg_api\\('deleteWebhook'\\); ajuste_guardar\\('tg_wh_off', '1'\\)/", $api));
} finally { file_put_contents($cfgF, $cfg0); ajuste_guardar('tg_wh_rech', ''); ajuste_guardar('tg_rep_t', ''); proc_terminate($pr); @array_map('unlink', glob($dir . '/*')); @rmdir($dir); }
echo "$ok/$n\n"; exit($ok === $n ? 0 : 1);
