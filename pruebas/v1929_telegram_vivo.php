<?php
/* 1.9.29: ubicación en tiempo real de Telegram como un GPS más del custodio o chofer (aparte del de la app).
   Con un Telegram simulado (RCC_TG_BASE): la ubicación en vivo crea el equipo «tg-<id>», guarda el recorrido y la posición en vivo
   del servicio; cada movimiento (mensaje editado) agrega un punto; apagado en el Mapa de GPS ya no registra.
   Uso: php pruebas/v1929_telegram_vivo.php <srv> */
$srv = $argv[1]; $dir = sys_get_temp_dir() . '/rcc_tgv_' . getmypid(); @mkdir($dir); $r = $dir . '/r.php';
file_put_contents($r, '<?php $u = $_SERVER["REQUEST_URI"]; header("Content-Type: application/json"); preg_match("#/bot[^/]+/(\\w+)#", $u, $m); $f = $m[1] ?? "";
file_put_contents(__DIR__ . "/llamadas.txt", json_encode(["f" => $f, "p" => $_POST], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
if ($f === "getUpdates") { echo "{\"ok\":true,\"result\":[]}"; exit; }
if ($f === "getWebhookInfo") { echo "{\"ok\":true,\"result\":{\"url\":\"\"}}"; exit; }
echo "{\"ok\":true,\"result\":{\"message_id\":1}}";');
$pr = proc_open(['php', '-S', '127.0.0.1:8068', $r], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp); usleep(500000);
putenv('RCC_TG_BASE=http://127.0.0.1:8068'); putenv('RCC_TELEGRAM_TOKEN=123456:' . str_repeat('D', 35));
chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/telegram.php'; require_once 'lib/gps.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$ll = function () use ($dir) { $o = []; foreach (@file($dir . '/llamadas.txt') ?: [] as $l) $o[] = json_decode($l, true); @unlink($dir . '/llamadas.txt'); return $o; };
$ult = function ($L) { $t = ''; foreach ($L as $x) if (in_array($x['f'], ['sendMessage', 'editMessageText'], true)) $t = html_entity_decode(strip_tags($x['p']['text'] ?? ''), ENT_QUOTES, 'UTF-8'); return $t; };
$X = 'v' . getmypid(); $chat = '8' . substr((string) getmypid(), -6); $imei = 'tg-e' . $X;
tg_esquema(); esquema_gps_asig();
db()->beginTransaction();
doc_put('escoltas/e' . $X, ['nombre' => 'Custodio Vivo', 'telegram' => '@vivo_' . $X, 'tel' => '3001112244', 'activo' => true], 'test');
doc_put('servicios/s' . $X, ['numero' => 'TV-' . $X, 'estado' => 'ruta', 'origen' => 'Caracas', 'destino' => 'Valencia', 'escolta' => ['escId' => 'e' . $X, 'nombre' => 'Custodio Vivo']], 'test');
db()->commit();
$t0 = time() - 600;
$loc = fn($lat, $lon, $extra = []) => ['chat' => ['id' => $chat], 'from' => ['id' => 6, 'username' => 'vivo_' . $X], 'date' => $t0, 'location' => array_merge(['latitude' => $lat, 'longitude' => $lon], $extra)];
$pts = fn() => (int) q1('SELECT COUNT(*) AS n FROM gps_posiciones WHERE imei=?', [$imei])['n'];
try {
  $ll(); tg_registrar_update(['update_id' => 1, 'message' => $loc(10.4806, -66.9036, ['live_period' => 28800])]); $L = $ll();
  $d = q1('SELECT * FROM gps_dispositivos WHERE imei=?', [$imei]);
  $T('compartir la ubicación en tiempo real crea su GPS de Telegram (aparte del de la app)', $d && $d['protocolo'] === 'telegram' && $d['asig_tipo'] === 'custodio' && $d['asig_id'] === 'e' . $X && (int) $d['activo'] === 1);
  $T('el bot confirma que la sala ve su posición', strpos($ult($L), 'tiempo real activada') !== false);
  $p = q1('SELECT * FROM gps_posiciones WHERE imei=? ORDER BY t DESC', [$imei]);
  $T('el punto queda en el recorrido con fuente «telegram»', $p && $p['fuente'] === 'telegram' && abs($p['lat'] - 10.4806) < 1e-6);
  $s = doc_get('servicios/s' . $X);
  $T('y en la posición en vivo de su servicio', ($s['gpsVivo']['fuente'] ?? '') === 'telegram' && ($s['gpsVivo']['coords'] ?? '') === '10.4806,-66.9036');
  // Telegram envía cada movimiento como mensaje editado
  $e = $loc(10.4901, -66.8800, ['live_period' => 28800]); $e['edit_date'] = $t0 + 180;
  tg_registrar_update(['update_id' => 2, 'edited_message' => $e]); $L = $ll();
  $T('cada movimiento (mensaje editado) agrega un punto, sin mensajes al custodio', $pts() === 2 && $ult($L) === '');
  $s = doc_get('servicios/s' . $X);
  $T('la posición en vivo del servicio se actualiza', ($s['gpsVivo']['coords'] ?? '') === '10.4901,-66.88');
  $T('el equipo muestra la última posición', abs((float) q1('SELECT lat FROM gps_dispositivos WHERE imei=?', [$imei])['lat'] - 10.4901) < 1e-6);
  // apagado por el coordinador en el Mapa de GPS: ya no registra
  q('UPDATE gps_dispositivos SET activo=0 WHERE imei=?', [$imei]);
  $e = $loc(10.5, -66.87, ['live_period' => 28800]); $e['edit_date'] = $t0 + 360; tg_registrar_update(['update_id' => 3, 'edited_message' => $e]); $ll();
  $T('si el coordinador lo apaga, deja de registrar', $pts() === 2);
  // alguien sin ficha
  $o = $loc(10.1, -66.1, ['live_period' => 900]); $o['from']['username'] = 'nadie_' . $X; $o['chat']['id'] = $chat . '1';
  tg_registrar_update(['update_id' => 4, 'message' => $o]); $L = $ll();
  $T('un Telegram sin ficha recibe la explicación y no crea GPS', strpos($ult($L), 'No encuentro su ficha') !== false && !q1('SELECT id FROM gps_dispositivos WHERE imei LIKE ?', ['tg-%nadie%']));
  // Telegram debe enviar los mensajes editados: se piden en la lectura de mensajes
  ajuste_guardar('tg_rep_t', (string) time()); @tg_actualizar(); $L = $ll(); $gu = null; foreach ($L as $x) if ($x['f'] === 'getUpdates') $gu = $x;
  $T('el sistema pide a Telegram los mensajes editados (ubicación en vivo)', $gu && strpos((string) ($gu['p']['allowed_updates'] ?? ''), 'edited_message') !== false);
} finally {
  q("DELETE FROM docs WHERE path LIKE ?", ['%' . $X . '%']); q('DELETE FROM gps_posiciones WHERE imei=?', [$imei]); q('DELETE FROM gps_dispositivos WHERE imei=?', [$imei]);
  q('DELETE FROM telegram_chats WHERE chat_id IN (?,?)', [$chat, $chat . '1']);
  proc_terminate($pr); @array_map('unlink', glob($dir . '/*')); @rmdir($dir);
}
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
