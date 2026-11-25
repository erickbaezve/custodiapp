<?php
/* 1.9.30: alertas por Telegram. /panico del custodio (sin datos en la app) → confirma → alerta a la sala vinculada con su última
   ubicación; novedad crítica → alerta a la sala; correo del reporte aprobado por Telegram con el historial completo del servicio.
   Uso: php pruebas/v1930_telegram_alertas.php <srv> */
$srv = $argv[1]; $dir = sys_get_temp_dir() . '/rcc_tga_' . getmypid(); @mkdir($dir); $r = $dir . '/r.php';
file_put_contents($r, '<?php $u = $_SERVER["REQUEST_URI"]; header("Content-Type: application/json"); preg_match("#/bot[^/]+/(\\w+)#", $u, $m); $f = $m[1] ?? "";
file_put_contents(__DIR__ . "/llamadas.txt", json_encode(["f" => $f, "p" => $_POST], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
if ($f === "getUpdates") { echo "{\"ok\":true,\"result\":[]}"; exit; } if ($f === "getMe") { echo "{\"ok\":true,\"result\":{\"username\":\"sala_bot\"}}"; exit; }
echo "{\"ok\":true,\"result\":{\"message_id\":1}}";');
$pr = proc_open(['php', '-S', '127.0.0.1:8065', $r], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp); usleep(500000);
putenv('RCC_TG_BASE=http://127.0.0.1:8065'); putenv('RCC_TELEGRAM_TOKEN=123456:' . str_repeat('G', 35));
chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/telegram.php'; require_once 'lib/tg_sala.php'; require_once 'lib/gps.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
/* 1.9.73: esta prueba es del diseño CLÁSICO del correo; desde 1.9.73 se elige en Marca → Diseño de documentos (por defecto, A) */
$cfgT = doc_get('config/general'); $ccT = $cfgT ?: []; $ccT['marca'] = array_merge((array) ($ccT['marca'] ?? []), ['docs' => ['nov' => 'clasico', 'cum' => 'clasico']]); doc_put('config/general', $ccT, 't');
register_shutdown_function(function () use ($cfgT) { doc_put('config/general', $cfgT, 't'); });
$ll = function () use ($dir) { $o = []; foreach (@file($dir . '/llamadas.txt') ?: [] as $l) $o[] = json_decode($l, true); @unlink($dir . '/llamadas.txt'); return $o; };
$a = fn($L, $chat, $f = 'sendMessage') => array_values(array_filter($L, fn($x) => ($x['f'] === $f || ($f === 'sendMessage' && $x['f'] === 'editMessageText')) && (string) ($x['p']['chat_id'] ?? '') === (string) $chat));
$txt = fn($L, $chat) => implode("\n---\n", array_map(fn($x) => html_entity_decode(strip_tags($x['p']['text'] ?? ''), ENT_QUOTES, 'UTF-8'), $a($L, $chat)));
$X = 'a' . getmypid(); $cs = '75' . substr((string) getmypid(), -5); $cc = '65' . substr((string) getmypid(), -5);
tg_esquema(); esquema_gps_asig();
$uid = q1("SELECT id FROM usuarios WHERE rol='admin' AND activo=1 ORDER BY creado LIMIT 1")['id'];
db()->beginTransaction();
doc_put('escoltas/e' . $X, ['nombre' => 'Custodio Alerta', 'telegram' => '@ale_' . $X, 'tel' => '3001112277', 'activo' => true], 'test');
doc_put('servicios/s' . $X, ['numero' => 'TA-' . $X, 'estado' => 'ruta', 'origen' => 'Caracas', 'destino' => 'Maracay', 'placa' => 'TA' . substr($X, -4), 'cliente' => 'Cliente Alerta', 'inicioRuta' => gmdate('c'),
    'escolta' => ['escId' => 'e' . $X, 'nombre' => 'Custodio Alerta', 'tel' => '0424-1'], 'conductor' => ['nombre' => 'Chofer Alerta', 'tel' => '0414-2'], 'correos' => [['correo' => 'cliente@ejemplo.com', 'activo' => true, 'mail' => true]]], 'test');
doc_put('servicios/s' . $X . '/reportes/r1', ['t' => '2026-11-18T10:00:00.000Z', 'ubicacion' => 'Salida de Caracas', 'estado' => 'ruta', 'novedadTipo' => 'Inicio de ruta', 'porNombre' => 'Operador'], 'test');
db()->commit();
$msg = fn($chat, $usr, $extra) => ['message' => array_merge(['chat' => ['id' => $chat], 'from' => ['id' => 9, 'username' => $usr], 'date' => time()], $extra)];
$btn = fn($chat, $usr, $d) => ['callback_query' => ['id' => 'c', 'data' => $d, 'from' => ['id' => 9, 'username' => $usr], 'message' => ['chat' => ['id' => $chat], 'message_id' => 3]]];
$S = fn($m) => tg_registrar_update($m);
try {
  $S($msg($cs, 'jefe', ['text' => '/start v' . tgs_codigo($uid)])); $ll();
  // ubicación en tiempo real reciente del custodio
  $S($msg($cc, 'ale_' . $X, ['location' => ['latitude' => 10.25, 'longitude' => -67.59, 'live_period' => 3600]])); $ll();
  $S($msg($cc, 'ale_' . $X, ['text' => '/panico'])); $L = $ll();
  $T('/panico pide confirmar en el servicio en curso', strpos(json_encode($a($L, $cc)), 'r:p:s' . $X) !== false && stripos($txt($L, $cc), 'CONFIRMAR PÁNICO') !== false);
  $S($btn($cc, 'ale_' . $X, 'r:p:s' . $X)); $L = $ll();
  $T('al confirmar, la sala vinculada recibe la alerta de pánico con la guía y los teléfonos', strpos($txt($L, $cs), 'BOTÓN DE PÁNICO') !== false && strpos($txt($L, $cs), 'TA-' . $X) !== false && strpos($txt($L, $cs), '0414-2') !== false);
  $T('con la última ubicación de su Telegram (mapa)', strpos($txt($L, $cs), '10.25,-67.59') !== false && count($a($L, $cs, 'sendLocation')) === 1);
  $T('el custodio recibe la confirmación y el pedido de compartir su ubicación', strpos($txt($L, $cc), 'Alerta enviada a la sala de control') !== false && strpos(json_encode($a($L, $cc)), 'request_location') !== false);
  $T('queda en la bitácora de seguridad', (bool) q1("SELECT id FROM auditoria WHERE accion='panico' AND detalle LIKE ?", ['%TA-' . $X . '%']));
  $S($btn($cc, 'ale_' . $X, 'r:p:s' . $X)); $L = $ll();
  $T('tocar otra vez en menos de un minuto no repite la alerta', strpos($txt($L, $cc), 'Alerta ya enviada') !== false && $txt($L, $cs) === '');
  $S($msg('5' . $cc, 'nadie_' . $X, ['text' => '/panico'])); $L = $ll();
  $T('alguien sin ficha no puede activar el pánico', strpos($txt($L, '5' . $cc), 'No encuentro su ficha') !== false);
  // novedad crítica
  tgs_alerta_novedad('s' . $X, doc_get('servicios/s' . $X), ['t' => gmdate('c'), 'estado' => 'novedad', 'novedadTipo' => 'Robo o intento de robo', 'novedad' => 'Vehículo sospechoso', 'ubicacion' => 'Peaje', 'porNombre' => 'Operador']); $L = $ll();
  $T('la novedad crítica llega a la sala por Telegram con botones', strpos($txt($L, $cs), 'Novedad crítica') !== false && strpos($txt($L, $cs), 'Vehículo sospechoso') !== false && strpos(json_encode($a($L, $cs)), 'g:s:s' . $X) !== false);
  // correo con historial completo
  $args = tgs_correo_args('s' . $X, doc_get('servicios/s' . $X), ['t' => gmdate('Y-m-d\TH:i:s.v\Z'), 'estado' => 'ruta', 'novedadTipo' => 'Alcabala o control', 'ubicacion' => 'Alcabala de Tazón', 'coords' => '', 'porNombre' => 'X']);
  $T('el correo que envía el servidor trae el historial completo del servicio', is_array($args) && strpos($args['body'], 'HISTORIAL COMPLETO DEL SERVICIO (2 reportes') !== false && strpos($args['body'], 'Salida de Caracas') !== false && strpos($args['htmlBody'], 'Reportes anteriores (1)') !== false /* 1.9.58: mismo modelo que la app */);
  $T('el historial va debajo de los datos del reporte', is_array($args) && strpos($args['htmlBody'], 'Alcabala de Tazón') < strpos($args['htmlBody'], 'Reportes anteriores (1)'));
} finally {
  tgs_desvincular($uid); q("DELETE FROM docs WHERE path LIKE ? OR data LIKE ?", ['%' . $X . '%', '%TA-' . $X . '%']); q('DELETE FROM gps_posiciones WHERE imei=?', ['tg-e' . $X]); q('DELETE FROM gps_dispositivos WHERE imei=?', ['tg-e' . $X]);
  q('DELETE FROM telegram_chats WHERE chat_id IN (?,?,?)', [$cs, $cc, '5' . $cc]); foreach ([$cs, $cc] as $c) { ajuste_guardar('tgr:' . $c, ''); ajuste_guardar('tgpan:' . $c, ''); }
  proc_terminate($pr); @array_map('unlink', glob($dir . '/*')); @rmdir($dir);
}
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
