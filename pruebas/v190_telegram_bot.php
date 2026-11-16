<?php
/* 1.9.0: el bot de Telegram de cada empresa toma su nombre, descripción y contactos, sin menú de comandos, y se actualiza solo
   cuando cambian los datos. Usa un Telegram simulado (RCC_TG_BASE) que guarda cada llamada. Uso: php pruebas/v190_telegram_bot.php <srv> */
$dir = sys_get_temp_dir() . '/rcc_tg_' . getmypid(); @mkdir($dir); $r = $dir . '/r.php';
file_put_contents($r, '<?php header("Content-Type: application/json"); preg_match("#/bot[^/]+/(\\w+)#", $_SERVER["REQUEST_URI"], $m); file_put_contents(__DIR__ . "/llamadas.txt", json_encode(["f" => $m[1] ?? "", "p" => $_POST]) . "\n", FILE_APPEND); echo json_encode(($m[1] ?? "") === "getMe" ? ["ok" => true, "result" => ["username" => "transdemo_bot"]] : ["ok" => true, "result" => true]);');
$pr = proc_open(['php', '-S', '127.0.0.1:8093', $r], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp); usleep(500000);
putenv('RCC_TG_BASE=http://127.0.0.1:8093'); putenv('RCC_TELEGRAM_TOKEN=123456:' . str_repeat('A', 35));
chdir($argv[1]); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/telegram.php'; require_once 'lib/bot.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$ll = function () use ($dir) { $o = []; foreach (@file($dir . '/llamadas.txt') ?: [] as $l) { $j = json_decode($l, true); $o[$j['f']] = $j['p']; } @unlink($dir . '/llamadas.txt'); return $o; };
$g = doc_get('config/general') ?: []; $g0 = $g; $g['marca'] = ($g['marca'] ?? []) + []; $g['marca']['nombre'] = 'Transportes Demo SAS'; $g['marca']['eslogan'] = 'Su carga segura'; $g['marca']['tel'] = '+57 300 1234567'; $g['marca']['wa'] = '+57 300 7654321'; doc_put('config/general', $g, 't');
ajuste_guardar('tg_perfil_hash', '');
$x = tg_personalizar(); $L = $ll();
$T('el bot toma el nombre de la empresa', ($L['setMyName']['name'] ?? '') === 'Transportes Demo SAS');
$T('la descripción corta lleva el eslogan', strpos($L['setMyShortDescription']['short_description'] ?? '', 'Su carga segura') !== false);
$T('la descripción lleva los contactos de la empresa', strpos($L['setMyDescription']['description'] ?? '', '+57 300 1234567') !== false && strpos($L['setMyDescription']['description'] ?? '', 'WhatsApp +57 300 7654321') !== false);
$T('se quita el menú de comandos (solo botones en los mensajes)', isset($L['deleteMyCommands']) && strpos($L['setChatMenuButton']['menu_button'] ?? '', 'default') !== false);
$T('respeta los límites de Telegram (64 / 120 / 512)', mb_strlen($L['setMyName']['name']) <= 64 && mb_strlen($L['setMyShortDescription']['short_description']) <= 120 && mb_strlen($L['setMyDescription']['description']) <= 512);
$T('informa el resultado («' . ($x['mensaje'] ?? '') . '»)', $x['ok'] && strpos($x['mensaje'], '@transdemo_bot') !== false);
$y = tg_personalizar(); $L = $ll(); $T('sin cambios no vuelve a llamar a Telegram', !empty($y['sin_cambios']) && !isset($L['setMyName']));
$g['marca']['nombre'] = 'Escoltas del Norte'; doc_put('config/general', $g, 't'); tg_personalizar(); $L = $ll();
$T('si cambia el nombre de la empresa, el bot se actualiza solo', ($L['setMyName']['name'] ?? '') === 'Escoltas del Norte');
$T('el saludo del bot usa el nombre de la empresa', strpos(bot_menu(bot_cfg(), 'Ana'), 'asistente de Escoltas del Norte') !== false);
$g['marca']['nombre'] = str_repeat('Nombre Muy Largo ', 10); doc_put('config/general', $g, 't'); tg_personalizar(); $L = $ll();
$T('un nombre muy largo se recorta a 64', mb_strlen($L['setMyName']['name'] ?? '') === 64);
doc_put('config/general', $g0, 't'); proc_terminate($pr); @array_map('unlink', glob($dir . '/*')); @rmdir($dir);
echo "$ok/$n\n"; exit($ok === $n ? 0 : 1);
