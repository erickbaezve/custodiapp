<?php
/* 1.9.85: por Telegram llegan las fotos del reporte y, en la entrega, también la firma de quien recibe (antes solo iba en el correo).
   Telegram simulado (RCC_TG_BASE). Uso: php pruebas/v1985_telegram_fotos.php <srv> */
$dir = sys_get_temp_dir() . '/rcc_tgx_' . getmypid(); @mkdir($dir); $r = $dir . '/r.php';
file_put_contents($r, '<?php header("Content-Type: application/json"); preg_match("#/bot[^/]+/(\\w+)#", $_SERVER["REQUEST_URI"], $m); file_put_contents(__DIR__ . "/ll.txt", json_encode(["f" => $m[1] ?? "", "p" => $_POST, "files" => array_keys($_FILES)]) . "\n", FILE_APPEND); echo json_encode(["ok" => true, "result" => (($m[1] ?? "") === "getUpdates" ? [] : ["message_id" => 1])]);');
$pr = proc_open(['php', '-S', '127.0.0.1:8197', $r], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp); usleep(500000);
putenv('RCC_TG_BASE=http://127.0.0.1:8197'); putenv('RCC_TELEGRAM_TOKEN=123456:' . str_repeat('A', 35));
chdir($argv[1]); require 'lib/auth.php'; require_once 'lib/correo_reporte.php'; require_once 'lib/docs.php'; require_once 'lib/almacen.php'; require_once 'lib/telegram.php'; require_once 'lib/tg_sala.php';
tg_esquema(); q('DELETE FROM telegram_chats WHERE chat_id=?', ['777000111']); q('INSERT INTO telegram_chats (chat_id, usuario, telefono, nombre, actualizado) VALUES (?,?,?,?,?)', ['777000111', 'clientetg', null, 'Cliente', ahora_ms()]);
$foto = function ($tipo) { $im = imagecreatetruecolor(200, 120); imagefill($im, 0, 0, imagecolorallocate($im, 30, 140, 60)); ob_start(); $tipo === 'png' ? imagepng($im) : imagejpeg($im); $b = ob_get_clean(); $id = bin2hex(random_bytes(16)); $cl = 'fotos/reportes/tgx/' . $id; almacen_guardar($cl, $b, 'image/' . ($tipo === 'png' ? 'png' : 'jpeg'));
  q('INSERT INTO fotos (id, almacen, clave, tipo, bytes, autor, creado, carpeta) VALUES (?,?,?,?,?,?,?,?)', [$id, almacen_tipo(), $cl, 'image/' . ($tipo === 'png' ? 'png' : 'jpeg'), strlen($b), 'u1', ahora_ms(), 'reportes']); return $id; };
$f1 = $foto('jpg'); $fi = $foto('png');
$s = ['numero' => 'TG-1', 'cliente' => 'C', 'origen' => 'A', 'destino' => 'B', 'placa' => 'X', 'estado' => 'ruta', 'correos' => [['activo' => true, 'mail' => false, 'tg' => true, 'telegram' => '@clientetg']]];
$tx = tx_ini(); doc_put('servicios/tgx', $s, 'prueba'); if ($tx) tx_ok();
$rep = ['t' => gmdate('c'), 'ubicacion' => 'Peaje', 'novedadTipo' => 'Congestión vehicular', 'estado' => 'detenido', 'porNombre' => 'Ana', 'fotos' => [$f1]];
$ent = ['t' => gmdate('c'), 'ubicacion' => 'Bodega', 'novedadTipo' => 'Llegada a destino', 'estado' => 'entregado', 'porNombre' => 'Ana', 'fotos' => [$f1], 'firma' => $fi, 'recibeNombre' => 'Mario'];
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "
"; };
$ll = function () use ($dir) { $o = []; foreach (@file($dir . '/ll.txt') ?: [] as $l) { $j = json_decode($l, true); if (!in_array($j['f'], ['getUpdates', 'getWebhookInfo', 'setWebhook'], true)) $o[] = $j; } @unlink($dir . '/ll.txt'); return $o; };
try {
  $x = tgs_correo('tgx', $s, $rep, 'u1'); $L = $ll(); $F = array_values(array_filter($L, fn($j) => $j['f'] === 'sendPhoto'));
  $T('reporte con foto: el mensaje y la foto llegan por Telegram (' . $x . ')', count(array_filter($L, fn($j) => $j['f'] === 'sendMessage')) === 1 && count($F) === 1);
  // 1.9.90: varias fotos van en un álbum (sendMediaGroup): se cuentan las fotos de cada llamada
  $x = tgs_correo('tgx', $s + ['estado' => 'entregado'], $ent, 'u1'); $L = $ll(); $F = []; foreach ($L as $j) { if ($j['f'] === 'sendPhoto') $F[] = 1; if ($j['f'] === 'sendMediaGroup') foreach (json_decode($j['p']['media'] ?? '[]', true) as $m) $F[] = 1; }
  $T('entrega: llegan la foto de la entrega y la firma de quien recibe (' . count($F) . ' fotos)', count($F) === 2);
  $a = crep_armar('tgx', $s + ['estado' => 'entregado'], $ent, ['att' => []]);
  $T('la firma va solo por Telegram: el correo la lleva dentro del mensaje, no repetida como adjunto', count($a['attachments']) === 1 && count($a['tgAdjuntos']) === 2 && $a['tgAdjuntos'][1]['filename'] === 'firma.png');
  $api = file_get_contents('api/index.php'); $co = file_get_contents('lib/correo.php');
  $T('reportes de la app y reenvío por Telegram también llevan la firma', strpos($api, "'tgAdjuntos' => \$arm['tgAdjuntos']") !== false && strpos($api, "\$fot[] = \$in['firma']") !== false && strpos($co, "\$a['tgAdjuntos'] ?? (\$a['attachments'] ?? [])") !== false);
  $a2 = crep_armar('tgx', $s, $rep, ['att' => [['content' => base64_encode('LOCAL-SIN-SELLO'), 'filename' => 'x.jpg', 'mimeType' => 'image/jpeg']]]);
  $T('el correo adjunta la foto guardada en el servidor (con su sello), no la copia sin sello que manda la app', count($a2['attachments']) === 1 && base64_decode($a2['attachments'][0]['content']) !== 'LOCAL-SIN-SELLO');
} catch (Throwable $e) { $T('error inesperado: ' . $e->getMessage(), false); }
proc_terminate($pr); @array_map('unlink', glob($dir . '/*')); @rmdir($dir);
echo "
$ok/$n
"; exit($ok === $n ? 0 : 1);
