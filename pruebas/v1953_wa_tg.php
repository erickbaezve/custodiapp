<?php
/* 1.9.53: asistente de WhatsApp por rol (custodio/chofer y sala, con cualquier proveedor), opciones nuevas en Telegram
   (navegar, verificar precinto, geocercas) y geocercas calculadas en el servidor con aviso a la sala. Telegram simulado en 127.0.0.1:8054.
   Uso: php pruebas/v1953_wa_tg.php <srv> */
$srv = $argv[1]; $dir = sys_get_temp_dir() . '/rcc_wat_' . getmypid(); @mkdir($dir); $r = $dir . '/r.php';
file_put_contents($r, '<?php $u = $_SERVER["REQUEST_URI"]; header("Content-Type: application/json"); preg_match("#/bot[^/]+/(\\w+)#", $u, $m); $f = $m[1] ?? "";
file_put_contents(__DIR__ . "/llamadas.txt", json_encode(["f" => $f, "p" => $_POST], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND); echo "{\"ok\":true,\"result\":{\"message_id\":1}}";');
@exec('pkill -f "php -S 127.0.0.1:8054"'); $pr = proc_open(['php', '-S', '127.0.0.1:8054', $r], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp);
for ($i = 0; $i < 30; $i++) { $fs = @fsockopen('127.0.0.1', 8054, $en, $es, 0.2); if ($fs) { fclose($fs); break; } usleep(200000); }
putenv('RCC_TG_BASE=http://127.0.0.1:8054'); putenv('RCC_TELEGRAM_TOKEN=123456:' . str_repeat('H', 35));
chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/telegram.php'; require_once 'lib/tg_roles.php'; require_once 'lib/wa_roles.php'; require_once 'lib/tg_sala.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$ll = function () use ($dir) { $o = []; foreach (@file($dir . '/llamadas.txt') ?: [] as $l) $o[] = json_decode($l, true); @unlink($dir . '/llamadas.txt'); return $o; };
tg_esquema(); $X = 'w' . getmypid(); $telE = '58414' . substr('0000000' . getmypid(), -7); $telS = '58424' . substr('1111111' . getmypid(), -7);
$adm = q1("SELECT id FROM usuarios WHERE rol='admin' AND activo=1 ORDER BY creado LIMIT 1")['id'];
$pf0 = doc_get('perfiles/' . $adm); $cat0 = doc_get('catalogo/general');
try {
  doc_put('escoltas/e' . $X, ['nombre' => 'Custodio WhatsApp', 'tel' => '0' . substr($telE, 2), 'telegram' => '@cw_' . $X, 'activo' => true], 'test');
  $pf = doc_get('perfiles/' . $adm) ?: []; doc_put('perfiles/' . $adm, array_merge($pf, ['rol' => 'admin', 'nombre' => 'Coordinadora Sala', 'tel' => '0' . substr($telS, 2)]), 'test');
  doc_put('servicios/s' . $X, ['numero' => 'WA-' . $X, 'cliente' => 'Acme', 'origen' => 'Caracas', 'destino' => 'Valencia', 'estado' => 'detenido', 'placa' => 'AB123', 'precintos' => ['P-100'], 'inicioRuta' => gmdate('c'),
    'escolta' => ['escId' => 'e' . $X, 'nombre' => 'Custodio WhatsApp'], 'destCoords' => '10.198500,-67.971200', 'destExacto' => true, 'destDir' => 'Almacén Polar Castillito', 'gpsVivo' => ['coords' => '10.2310,-67.8810', 't' => gmdate('c')]], 'test');
  $cat = doc_get('catalogo/general') ?: []; $cat['puntos'] = array_merge((array) ($cat['puntos'] ?? []), [['id' => 'z' . $X, 'nombre' => 'Hombro Guacara', 'tipo' => 'prohibida', 'coords' => '10.23,-67.88', 'radio' => 800]]); doc_put('catalogo/general', $cat, 'test');
  // WhatsApp · custodio
  $T('un número desconocido sigue con el bot de consultas', war_responder('584160000001', 'hola') === null);
  $m = war_responder($telE, 'menu'); $T('custodio: menú con sus 6 opciones', str_contains($m, 'Custodio WhatsApp') && str_contains($m, 'Navegar al destino') && str_contains($m, 'Verificar precinto') && str_contains($m, 'Pánico'));
  $T('texto libre del custodio (conversación con la sala): el asistente no contesta', war_responder($telE, 'Ya salí de Valencia') === '' && war_responder($telS, 'buenas tardes') === '');
  $T('custodio: «1» muestra su servicio', str_contains(war_responder($telE, '1'), 'WA-' . $X));
  $nv = war_responder($telE, '3'); $T('custodio: «3» da el destino exacto con Google Maps y Waze', str_contains($nv, 'Almacén Polar Castillito') && str_contains($nv, 'destination=10.1985,-67.9712') && str_contains($nv, 'waze.com/ul?ll=10.1985%2C-67.9712'));
  $T('custodio: «4» pide el precinto', str_contains(war_responder($telE, '4'), 'número del precinto'));
  $T('precinto correcto: lo confirma', str_contains(war_responder($telE, 'p 100'), 'coincide con el registrado') );
  war_responder($telE, '4'); $pm = war_responder($telE, 'P-999'); $pend = array_filter(tgs_pendientes(), fn($d) => ($d['numero'] ?? '') === 'WA-' . $X && ($d['novedadTipo'] ?? '') === 'Precinto no coincide');
  $T('precinto distinto: avisa y deja una novedad por aprobar en la sala', str_contains($pm, 'NO coincide') && count($pend) === 1);
  war_responder($telE, '2'); $u = war_responder($telE, '', '10.2,-67.9'); $f = war_responder($telE, 'sin novedad');
  $rep = array_filter(tgs_pendientes(), fn($d) => ($d['numero'] ?? '') === 'WA-' . $X && ($d['coords'] ?? '') === '10.2,-67.9');
  $T('custodio: reporte con ubicación compartida y «sin novedad» queda por aprobar', str_contains($u, 'novedad') && str_contains($f, 'Reporte enviado') && count($rep) === 1);
  war_responder($telE, '5'); $T('pánico: pide confirmación y con «no» se cancela', str_contains(war_responder($telE, 'no'), 'cancelado'));
  // WhatsApp · sala
  $ms = war_responder($telS, 'menu'); $T('coordinador: menú de sala', str_contains($ms, 'Reportes por aprobar') && str_contains($ms, 'geocercas'));
  $l = war_responder($telS, '1'); $T('sala: «1» lista los reportes por aprobar', str_contains($l, 'WA-' . $X) && str_contains($l, 'A 1'));
  $idx = 0; foreach (explode("\n", $l) as $ln) if (preg_match('/^(\d+)\) WA-/', $ln, $mm) && str_contains($l, 'Precinto')) { $idx = (int) $mm[1]; break; }
  $x = war_responder($telS, 'X ' . ($idx ?: 1) . ' revisado en sitio'); $T('sala: «X n motivo» rechaza', str_contains($x, 'rechazado'));
  war_responder($telS, '1'); $ap = war_responder($telS, 'A 1'); $T('sala: «A n» aprueba ('. trim($ap) . ')', str_contains($ap, 'aprobado') || str_contains($ap, '⚠️'));
  $al = war_responder($telS, '3'); $T('sala: «3» muestra la alerta de geocerca', str_contains($al, 'Detenido en zona prohibida') && str_contains($al, 'Hombro Guacara'));
  $bq = war_responder($telS, 'B p-100'); $T('sala: «B dato» busca por precinto (' . mb_substr($bq, 0, 60) . ')', str_contains($bq, 'WA-' . $X));
  // geocercas en el servidor y aviso a la sala por Telegram (una sola vez)
  $A = array_filter(campo_geo_alertas(), fn($a) => $a['sid'] === 's' . $X); $T('geocerca calculada en el servidor', count($A) === 1);
  $ll(); $cs = '7700' . getmypid(); ajuste_guardar('tgsu:' . $adm, $cs); ajuste_guardar('tgs:' . $cs, json_encode([$adm])); $g1 = campo_geo_avisar(); $L = $ll(); $g2 = campo_geo_avisar();
  $T('geocerca: aviso a la sala por Telegram, una sola vez (' . $g1 . '/' . $g2 . '/' . count($L) . ')', $g1 >= 1 && $g2 === 0 && (bool) array_filter($L, fn($c) => $c['f'] === 'sendMessage' && str_contains((string) ($c['p']['text'] ?? ''), 'Hombro Guacara')));
  // Telegram: navegar y verificar precinto del custodio
  $chat = '6600' . getmypid(); $ll();
  tgx_boton($chat, 't:nav', 'cw_' . $X, ''); $L = $ll();
  $T('Telegram: «Navegar» manda el punto de entrega y los botones Google Maps / Waze', (bool) array_filter($L, fn($c) => $c['f'] === 'sendLocation' && abs((float) $c['p']['latitude'] - 10.1985) < 1e-6) && (bool) array_filter($L, fn($c) => str_contains((string) ($c['p']['reply_markup'] ?? ''), 'waze.com')));
  tgx_boton($chat, 't:prec', 'cw_' . $X, ''); tgx_mensaje($chat, ['text' => 'P-100'], 'cw_' . $X, ''); $L = $ll();
  $T('Telegram: «Verificar precinto» compara lo que escribe', (bool) array_filter($L, fn($c) => str_contains((string) ($c['p']['text'] ?? ''), 'coincide con el registrado')));
  tgx_boton($chat, 't:geo', 'cw_' . $X, ''); $L = $ll(); $T('Telegram: «Geocercas» lista las alertas', (bool) array_filter($L, fn($c) => str_contains((string) ($c['p']['text'] ?? ''), 'Hombro Guacara')));
} catch (Throwable $e) { $T('error: ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine(), false); }
finally { doc_put('perfiles/' . $adm, $pf0, 'test'); doc_put('catalogo/general', $cat0, 'test'); doc_put('servicios/s' . $X, null, 'test'); doc_put('escoltas/e' . $X, null, 'test'); ajuste_guardar('tgsu:' . $adm, ''); ajuste_guardar('tgs:7700' . getmypid(), ''); ajuste_guardar('wars:' . $telE, ''); ajuste_guardar('wars:' . $telS, '');
  foreach (q("SELECT path FROM docs WHERE coll LIKE 'propuestas/%/items' AND data LIKE ?", ['%WA-' . $X . '%'])->fetchAll() as $rr) doc_put($rr['path'], null, 'test'); proc_terminate($pr); @exec('pkill -f "php -S 127.0.0.1:8054"'); @exec('rm -rf ' . escapeshellarg($dir)); echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1); }
