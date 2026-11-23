<?php
/* 1.9.35: lo de la app, también en Telegram. (1) Cuando la sala aprueba o no un reporte DESDE LA APP (sincronización), quien lo hizo
   recibe la confirmación por Telegram (con quién lo revisó y el motivo). (2) Sala: programados, entregados hoy, historial, vencimientos,
   GPS y resumen del día. (3) Custodio: mi servicio (paradas y precintos), mis reportes y contacto de la sala. (4) Un coordinador sin
   vincular ve «Vincular» y entra con el código de 6 dígitos. Uso: php pruebas/v1935_telegram_mas.php <srv> */
$srv = $argv[1]; $dir = sys_get_temp_dir() . '/rcc_tgm_' . getmypid(); @mkdir($dir); $r = $dir . '/r.php';
file_put_contents($r, '<?php $u = $_SERVER["REQUEST_URI"]; header("Content-Type: application/json"); preg_match("#/bot[^/]+/(\\w+)#", $u, $m); $f = $m[1] ?? "";
file_put_contents(__DIR__ . "/llamadas.txt", json_encode(["f" => $f, "p" => $_POST], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
if ($f === "getUpdates") { echo "{\"ok\":true,\"result\":[]}"; exit; } if ($f === "getMe") { echo "{\"ok\":true,\"result\":{\"username\":\"sala_bot\"}}"; exit; }
echo "{\"ok\":true,\"result\":{\"message_id\":1}}";');
$tok = '123456:' . str_repeat('M', 35);
$pr = proc_open(['php', '-S', '127.0.0.1:8060', $r], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp);
// el servidor del sistema, con el mismo Telegram simulado (para la aprobación hecha desde la app)
$env = array_merge(getenv(), ['RCC_TG_BASE' => 'http://127.0.0.1:8060', 'RCC_TELEGRAM_TOKEN' => $tok]);
$ps = proc_open(['php', '-S', '127.0.0.1:8059', '-t', $srv, __DIR__ . '/../herramientas/servidor_local.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp2, null, $env);
usleep(700000);
putenv('RCC_TG_BASE=http://127.0.0.1:8060'); putenv('RCC_TELEGRAM_TOKEN=' . $tok);
chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/telegram.php'; require_once 'lib/tg_roles.php'; require_once 'lib/tg_mas.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$ll = function () use ($dir) { $o = []; foreach (@file($dir . '/llamadas.txt') ?: [] as $l) $o[] = json_decode($l, true); @unlink($dir . '/llamadas.txt'); return $o; };
$de = fn($L, $chat) => array_values(array_filter($L, fn($x) => in_array($x['f'], ['sendMessage', 'editMessageText'], true) && (string) ($x['p']['chat_id'] ?? '') === (string) $chat));
$txt = fn($L, $chat) => implode("\n---\n", array_map(fn($x) => html_entity_decode(strip_tags($x['p']['text'] ?? ''), ENT_QUOTES, 'UTF-8'), $de($L, $chat)));
$kbs = fn($L, $chat) => implode(' ', array_map(fn($x) => $x['p']['reply_markup'] ?? '', $de($L, $chat)));
$X = 'm' . getmypid(); $cs = '71' . substr((string) getmypid(), -5); $cc = '61' . substr((string) getmypid(), -5); $ca = '51' . substr((string) getmypid(), -5);
tg_esquema();
$adm = q1("SELECT id FROM usuarios WHERE rol='admin' AND activo=1 ORDER BY creado LIMIT 1")['id'];
$cfg0 = doc_get('config/general') ?: []; $hoy = gmdate('Y-m-d'); $b0 = strtotime(tgm_hoy() . ' 12:00:00'); $en5 = date('Y-m-d', $b0 + 5 * 86400); $ayer = date('Y-m-d', $b0 - 2 * 86400); // fechas en el día de la empresa (no en UTC): antes fallaba entre la medianoche UTC y la local
db()->beginTransaction();
doc_put('config/general', array_merge($cfg0, ['marca' => array_merge((array) ($cfg0['marca'] ?? []), ['nombre' => 'Sala ' . $X, 'tel' => '0212-5550000', 'wa' => '04145550000', 'cc' => '58'])]), 'test');
doc_put('escoltas/e' . $X, ['nombre' => 'Mara Más', 'telegram' => '@mas_' . $X, 'activo' => true, 'licVence' => $ayer], 'test');
doc_put('conductores/c' . $X, ['nombre' => 'Chofer Más', 'activo' => true, 'medVence' => $en5], 'test');
doc_put('perfiles/p' . $X, ['rol' => 'escolta', 'nombre' => 'Mara Más', 'escoltaId' => 'e' . $X], 'test');
doc_put('servicios/s' . $X, ['numero' => 'MS-' . $X, 'estado' => 'ruta', 'origen' => 'Caracas', 'destino' => 'Barinas', 'placa' => 'MS1', 'cliente' => 'Cliente Más', 'inicioRuta' => gmdate('c'), 'actualizado' => gmdate('c'), 'precintos' => ['P-111', 'P-222'],
    'paradasP' => [['nombre' => 'Peaje Más', 'hora' => '13:30', 'min' => 20]], 'escolta' => ['escId' => 'e' . $X, 'nombre' => 'Mara Más'], 'conductor' => ['nombre' => 'Chofer Más']], 'test');
doc_put('servicios/s' . $X . '/reportes/r1', ['t' => gmdate('Y-m-d\TH:i:s.v\Z'), 'ubicacion' => 'Salida de Caracas', 'estado' => 'ruta', 'novedadTipo' => 'Inicio de ruta', 'porNombre' => 'Operador'], 'test');
doc_put('servicios/q' . $X, ['numero' => 'PR-' . $X, 'estado' => 'programado', 'origen' => 'Valencia', 'destino' => 'Coro', 'salidaProg' => gmdate('c', time() + 3600)], 'test');
doc_put('servicios/z' . $X, ['numero' => 'EN-' . $X, 'estado' => 'entregado', 'origen' => 'Maracay', 'destino' => 'Mérida', 'entregadoEn' => gmdate('c'), 'recibe' => 'Juan Recibe'], 'test');
doc_put('propuestas/p' . $X . '/items/i1', ['servicioId' => 's' . $X, 'numero' => 'MS-' . $X, 't' => gmdate('c'), 'ubicacion' => 'Peaje Más', 'estado' => 'ruta', 'novedadTipo' => 'Alcabala o control', 'porId' => 'p' . $X, 'porNombre' => 'Mara Más', 'rev' => 'pendiente'], 'test');
doc_put('propuestas/p' . $X . '/items/i2', ['servicioId' => 's' . $X, 'numero' => 'MS-' . $X, 't' => gmdate('c'), 'ubicacion' => 'Peaje Más', 'estado' => 'ruta', 'novedadTipo' => 'Sin novedad', 'porId' => 'p' . $X, 'porNombre' => 'Mara Más', 'rev' => 'pendiente'], 'test');
db()->commit();
$msg = fn($chat, $usr, $t) => ['message' => ['chat' => ['id' => $chat], 'from' => ['id' => 9, 'username' => $usr], 'date' => time(), 'text' => $t]];
$btn = fn($chat, $usr, $d) => ['callback_query' => ['id' => 'c', 'data' => $d, 'from' => ['id' => 9, 'username' => $usr], 'message' => ['chat' => ['id' => $chat], 'message_id' => 4]]];
$S = fn($m) => tg_registrar_update($m); $U = 'mas_' . $X;
$sync = function ($ops) use ($adm) {
    $t = bin2hex(random_bytes(16)); q('INSERT INTO sesiones (token_hash, usuario_id, creado, expira) VALUES (?,?,?,?)', [hash('sha256', $t), $adm, ahora_ms(), ahora_ms() + 3600000]);
    $ch = curl_init('http://127.0.0.1:8059/api/index.php?r=sync'); curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_POSTFIELDS => json_encode(['cursor' => 0, 'ops' => $ops]),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $t, 'Origin: http://localhost:8199']]);
    $r = json_decode((string) curl_exec($ch), true); q('DELETE FROM sesiones WHERE token_hash=?', [hash('sha256', $t)]); return $r;
};
try {
  $S($msg($cc, $U, '/start')); $S($msg($cs, 'jefe', '/start v' . tgs_codigo($adm))); $ll();
  // (1) aprobación y rechazo desde la app → confirmación al custodio por Telegram
  $r1 = $sync([['id' => 'a' . $X, 'k' => 'update', 'path' => 'propuestas/p' . $X . '/items/i1', 'data' => ['rev' => 'aprobado', 'revisadoPor' => $adm, 'revisadoNombre' => 'Laura Sala', 'revisadoEn' => gmdate('c')]]]); $L = $ll();
  $T('al aprobar desde la app, el custodio recibe por Telegram «aprobado y enviado» con quién aprobó', ($r1['resultados'][0]['ok'] ?? false) && strpos($txt($L, $cc), 'aprobado y enviado al cliente') !== false && strpos($txt($L, $cc), 'Aprobó: Laura Sala') !== false);
  $sync([['id' => 'b' . $X, 'k' => 'update', 'path' => 'propuestas/p' . $X . '/items/i2', 'data' => ['rev' => 'rechazado', 'motivo' => 'Foto borrosa', 'revisadoNombre' => 'Laura Sala', 'revisadoEn' => gmdate('c')]]]); $L = $ll();
  $T('al no enviarlo desde la app, recibe «no enviado» con el motivo', strpos($txt($L, $cc), 'Reporte no enviado') !== false && strpos($txt($L, $cc), 'Motivo: Foto borrosa') !== false && strpos($kbs($L, $cc), 'r:new') !== false);
  // (2) sala
  $S($msg($cs, 'jefe', '/menu')); $L = $ll(); $k = $kbs($L, $cs);
  $T('el menú de la sala trae programados, entregados, vencimientos, GPS y resumen', strpos($k, 'g:prog') !== false && strpos($k, 'g:ent') !== false && strpos($k, 'g:ven') !== false && strpos($k, 'g:gps') !== false && strpos($k, 'g:res') !== false);
  $S($btn($cs, 'jefe', 'g:prog')); $L = $ll(); $T('🗓 Programados lista el servicio programado con su salida', strpos($txt($L, $cs), 'PR-' . $X) !== false && strpos($txt($L, $cs), 'Salida') !== false);
  $S($btn($cs, 'jefe', 'g:ent')); $L = $ll(); $T('✅ Entregados hoy lista el entregado y quién recibió', strpos($txt($L, $cs), 'EN-' . $X) !== false && strpos($txt($L, $cs), 'Juan Recibe') !== false);
  $S($btn($cs, 'jefe', 'g:h:s' . $X)); $L = $ll(); $T('📜 Historial del servicio con sus reportes', strpos($txt($L, $cs), 'Historial · Guía MS-' . $X) !== false && strpos($txt($L, $cs), 'Salida de Caracas') !== false);
  $S($btn($cs, 'jefe', 'g:ven')); $L = $ll(); $t = $txt($L, $cs);
  $T('⚠️ Vencimientos: la licencia vencida y el certificado que vence en 5 días', strpos($t, 'Mara Más') !== false && strpos($t, 'vencido hace') !== false && strpos($t, 'Chofer Más') !== false && strpos($t, 'vence en 5 d') !== false);
  $S($btn($cs, 'jefe', 'g:res')); $L = $ll(); $t = $txt($L, $cs);
  $T('📊 Resumen del día con en curso, programados, entregados y documentos', strpos($t, 'Resumen de hoy') !== false && preg_match('/En curso: [1-9]/', $t) && preg_match('/Entregados hoy: [1-9]/', $t) && strpos($t, 'Documentos por vencer') !== false);
  $S($btn($cs, 'jefe', 'g:gps')); $L = $ll(); $T('📡 GPS responde (con o sin equipos)', strpos($txt($L, $cs), 'GPS') !== false);
  $S($msg($cs, 'jefe', '/resumen')); $L = $ll(); $T('los comandos de texto también funcionan (/resumen)', strpos($txt($L, $cs), 'Resumen de hoy') !== false);
  // (3) custodio
  $S($msg($cc, $U, '/menu')); $L = $ll(); $k = $kbs($L, $cc);
  $T('el menú del custodio trae «Mi servicio», «Mis reportes» y «Sala de control»', strpos($k, 't:srv') !== false && strpos($k, 't:mis') !== false && strpos($k, 't:sala') !== false);
  $S($btn($cc, $U, 't:srv')); $L = $ll(); $t = $txt($L, $cc);
  $T('🚚 Mi servicio: ruta, precintos y paradas programadas', strpos($t, 'Guía MS-' . $X) !== false && strpos($t, 'P-111, P-222') !== false && strpos($t, 'Peaje Más · 13:30 · 20 min') !== false);
  $S($btn($cc, $U, 't:mis')); $L = $ll(); $t = $txt($L, $cc);
  $T('📜 Mis reportes: aprobado y no enviado con su motivo', strpos($t, 'Aprobado') !== false && strpos($t, 'No enviado') !== false && strpos($t, 'Foto borrosa') !== false);
  $S($btn($cc, $U, 't:sala')); $L = $ll();
  $T('☎ Sala de control: teléfono y botón de WhatsApp', strpos($txt($L, $cc), '0212-5550000') !== false && strpos($kbs($L, $cc), 'wa.me\/584145550000') !== false);
  // (4) coordinador sin vincular (oper1 tiene @operuno en su perfil)
  $S($msg($ca, 'operuno', '/start')); $L = $ll();
  $T('un operador que escribe /start sin vincular ve «Vincular (código a mi correo)»', strpos($kbs($L, $ca), 't:vinc') !== false && strpos($txt($L, $ca), 'operador') !== false);
  $S($btn($ca, 'operuno', 't:vinc')); $L = $ll(); $t = $txt($L, $ca);
  $T('«Vincular» genera el código y lo envía a su correo', strpos($t, 'Código enviado') !== false || strpos($t, 'No se pudo enviar el correo') !== false);
  $oid = q1("SELECT id FROM usuarios WHERE usuario='oper1'")['id']; $code = null;
  foreach (q("SELECT clave, valor FROM ajustes WHERE clave LIKE 'tgv:%'")->fetchAll() as $a) { $v = json_decode((string) $a['valor'], true); if (($v['uid'] ?? '') === $oid) $code = substr($a['clave'], 4); }
  $S($msg($ca, 'operuno', (string) $code)); $L = $ll();
  $T('escribir el código de 6 dígitos vincula y abre la sala', $code && strpos($txt($L, $ca), 'Telegram vinculado') !== false && in_array($oid, tgs_uids($ca), true));
} finally {
  tgs_desvincular($adm); if (!empty($oid)) tgs_desvincular($oid);
  db()->beginTransaction(); doc_put('config/general', $cfg0, 'test'); db()->commit();
  q("DELETE FROM docs WHERE path LIKE ?", ['%' . $X . '%']);
  q('DELETE FROM telegram_chats WHERE chat_id IN (?,?,?)', [$cc, $cs, $ca]); foreach ([$cc, $cs, $ca] as $c) { ajuste_guardar('tgr:' . $c, ''); ajuste_guardar('tgmodo:' . $c, ''); ajuste_guardar('tgvm:' . $c, ''); ajuste_guardar('tgvp:' . $c, ''); }
  proc_terminate($pr); proc_terminate($ps); @array_map('unlink', glob($dir . '/*')); @rmdir($dir);
}
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
