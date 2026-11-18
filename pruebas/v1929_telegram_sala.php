<?php
/* 1.9.29: la sala de control por Telegram (coordinadores y operadores). Con un Telegram simulado (RCC_TG_BASE) se recorre:
   vincular con código de un solo uso → aviso al instante del reporte de un custodio → aprobar (se publica en el servicio y se encola el
   correo) → rechazar con motivo → menú, búsqueda por guía → reporte de la sala publicado directo → sin acceso deja de responder.
   Uso: php pruebas/v1929_telegram_sala.php <srv> */
$srv = $argv[1]; $dir = sys_get_temp_dir() . '/rcc_tgs_' . getmypid(); @mkdir($dir); $r = $dir . '/r.php';
file_put_contents($r, '<?php $u = $_SERVER["REQUEST_URI"]; header("Content-Type: application/json"); preg_match("#/bot[^/]+/(\\w+)#", $u, $m); $f = $m[1] ?? "";
file_put_contents(__DIR__ . "/llamadas.txt", json_encode(["f" => $f, "p" => $_POST], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
if ($f === "getUpdates") { echo "{\"ok\":true,\"result\":[]}"; exit; }
if ($f === "getMe") { echo "{\"ok\":true,\"result\":{\"username\":\"sala_bot\"}}"; exit; }
echo "{\"ok\":true,\"result\":{\"message_id\":1}}";');
$pr = proc_open(['php', '-S', '127.0.0.1:8067', $r], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp); usleep(500000);
putenv('RCC_TG_BASE=http://127.0.0.1:8067'); putenv('RCC_TELEGRAM_TOKEN=123456:' . str_repeat('E', 35));
chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/telegram.php'; require_once 'lib/tg_sala.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$ll = function () use ($dir) { $o = []; foreach (@file($dir . '/llamadas.txt') ?: [] as $l) $o[] = json_decode($l, true); @unlink($dir . '/llamadas.txt'); return $o; };
$a = function ($L, $chat) { return array_values(array_filter($L, fn($x) => in_array($x['f'], ['sendMessage', 'editMessageText'], true) && (string) ($x['p']['chat_id'] ?? '') === (string) $chat)); };
$txt = fn($L, $chat) => implode("\n---\n", array_map(fn($x) => html_entity_decode(strip_tags($x['p']['text'] ?? ''), ENT_QUOTES, 'UTF-8'), $a($L, $chat)));
$X = 's' . getmypid(); $cs = '7' . substr((string) getmypid(), -6); $cc = '6' . substr((string) getmypid(), -6); // chat de la sala y del custodio
tg_esquema();
$adm = q1("SELECT id FROM usuarios WHERE rol='admin' AND activo=1 ORDER BY creado LIMIT 1"); $uid = $adm['id'];
db()->beginTransaction();
doc_put('escoltas/e' . $X, ['nombre' => 'Custodio Sala', 'telegram' => '@cus_' . $X, 'tel' => '3001112255', 'activo' => true], 'test');
doc_put('servicios/s' . $X, ['numero' => 'TS-' . $X, 'estado' => 'ruta', 'origen' => 'Caracas', 'destino' => 'Valencia', 'placa' => 'TS' . substr($X, -4), 'cliente' => 'Cliente Sala', 'inicioRuta' => gmdate('c'),
    'escolta' => ['escId' => 'e' . $X, 'nombre' => 'Custodio Sala'], 'correos' => [['correo' => 'cliente@ejemplo.com', 'activo' => true, 'mail' => true]]], 'test');
db()->commit();
$msg = fn($chat, $usr, $extra) => ['message' => array_merge(['chat' => ['id' => $chat], 'from' => ['id' => 9, 'username' => $usr], 'date' => time()], $extra)];
$btn = fn($chat, $usr, $d) => ['callback_query' => ['id' => 'c', 'data' => $d, 'from' => ['id' => 9, 'username' => $usr], 'message' => ['chat' => ['id' => $chat], 'message_id' => 3]]];
$S = fn($m) => tg_registrar_update($m);
$pend = function () use ($X) { foreach (q("SELECT path, data FROM docs WHERE coll LIKE 'propuestas/%/items' AND eliminado=0 AND data LIKE ? ORDER BY path", ['%TS-' . $X . '%'])->fetchAll() as $rw) { $d = json_decode($rw['data'], true); if ($d['rev'] === 'pendiente') return [$rw['path'], $d]; } return null; };
$repCustodio = function ($detalle) use ($S, $msg, $btn, $cc, $X, $ll) {
  $S($msg($cc, 'cus_' . $X, ['text' => '/reporte'])); $S($btn($cc, 'cus_' . $X, 'r:s:s' . $X));
  $S($msg($cc, 'cus_' . $X, ['location' => ['latitude' => 10.2, 'longitude' => -67.6]])); $S($btn($cc, 'cus_' . $X, 'r:e:2'));
  $S($msg($cc, 'cus_' . $X, ['text' => $detalle])); $ll(); $S($btn($cc, 'cus_' . $X, 'r:fin'));
};
try {
  // vincular
  $S($msg($cs, 'jefe_' . $X, ['text' => '/start v000000'])); $L = $ll();
  $T('un código inventado no vincula', strpos($txt($L, $cs), 'Código no válido') !== false && ajuste('tgs:' . $cs, '') === '');
  $code = tgs_codigo($uid);
  $S($msg($cs, 'jefe_' . $X, ['text' => '/start v' . $code])); $L = $ll();
  $T('con el código de la app el Telegram queda vinculado y abre el menú de la sala', strpos($txt($L, $cs), 'Telegram vinculado') !== false && strpos($txt($L, $cs), 'Sala de control') !== false && ajuste('tgs:' . $cs) === $uid);
  $S($msg($cc, 'otro', ['text' => '/vincular ' . $code])); $L = $ll();
  $T('el código es de un solo uso', strpos($txt($L, $cc), 'Código no válido') !== false);
  // aviso al instante del reporte del custodio
  $repCustodio('Revisión en la alcabala'); $L = $ll();
  $av = $a($L, $cs); $kb = json_encode($av ? json_decode($av[0]['p']['reply_markup'] ?? '{}', true) : []);
  $T('la sala recibe al instante el reporte del custodio con «Aprobar» y «No enviar»', $av && strpos($av[0]['p']['text'], 'TS-' . $X) !== false && strpos($kb, 'g:a:') !== false && strpos($kb, 'g:x:') !== false);
  // aprobar
  [$pp, $pd] = $pend();
  $S($btn($cs, 'jefe_' . $X, 'g:a:' . tgs_h($pp))); $L = $ll();
  $d = doc_get($pp); $s = doc_get('servicios/s' . $X);
  $rep = null; foreach (q("SELECT data FROM docs WHERE coll=? AND eliminado=0", ['servicios/s' . $X . '/reportes'])->fetchAll() as $rw) $rep = json_decode($rw['data'], true);
  $T('al aprobar, el reporte queda aprobado y publicado en el servicio', $d['rev'] === 'aprobado' && $rep && strpos($rep['aprobadoNombre'], 'Telegram') !== false && $rep['novedadTipo'] === 'Alcabala o control');
  $T('el resumen del servicio se actualiza (ubicación y última novedad)', ($s['coords'] ?? '') === '10.2, -67.6' && strpos((string) ($s['ultimaNovedad'] ?? ''), 'Revisión en la alcabala') !== false);
  $T('el correo al cliente sale desde el servidor (en la cola, con la guía)', (bool) q1("SELECT id FROM correos WHERE asunto LIKE ? AND para LIKE '%cliente@ejemplo.com%'", ['%TS-' . $X . '%']));
  $T('el custodio recibe en Telegram que su reporte fue aprobado', strpos($txt($L, $cc), 'aprobado y enviado al cliente') !== false);
  $S($btn($cs, 'jefe_' . $X, 'g:a:' . tgs_h($pp))); $L = $ll();
  $T('tocar «Aprobar» otra vez no lo publica dos veces', strpos($txt($L, $cs), 'ya fue revisado') !== false && count(q("SELECT path FROM docs WHERE coll=? AND eliminado=0", ['servicios/s' . $X . '/reportes'])->fetchAll()) === 1);
  // rechazar con motivo
  $repCustodio('Foto borrosa'); $ll(); [$pp2] = $pend();
  $S($btn($cs, 'jefe_' . $X, 'g:x:' . tgs_h($pp2))); $L = $ll();
  $T('«No enviar» pide el motivo', stripos($txt($L, $cs), 'motivo') !== false);
  $S($msg($cs, 'jefe_' . $X, ['text' => 'La ubicación no coincide'])); $L = $ll(); $d2 = doc_get($pp2);
  $T('con el motivo queda rechazado y se le avisa al custodio', $d2['rev'] === 'rechazado' && $d2['motivo'] === 'La ubicación no coincide' && strpos($txt($L, $cc), 'Motivo: La ubicación no coincide') !== false);
  // menú y búsqueda
  $S($msg($cs, 'jefe_' . $X, ['text' => '/menu'])); $L = $ll();
  $T('/menu muestra la sala con sus botones', strpos($txt($L, $cs), 'Por aprobar') !== false && strpos(json_encode($a($L, $cs)), 'g:rep') !== false);
  $S($msg($cs, 'jefe_' . $X, ['text' => 'TS-' . $X])); $L = $ll();
  $T('escribir la guía muestra el servicio (chofer, custodio, estado y ubicación)', strpos($txt($L, $cs), 'Guía TS-' . $X) !== false && strpos($txt($L, $cs), 'Custodio: Custodio Sala') !== false);
  // reporte de la sala, directo
  $S($btn($cs, 'jefe_' . $X, 'g:rep')); $L = $ll();
  $T('«Enviar reporte» lista los servicios en curso', strpos(json_encode($a($L, $cs)), 'r:s:s' . $X) !== false);
  $S($btn($cs, 'jefe_' . $X, 'r:s:s' . $X)); $ll();
  $S($msg($cs, 'jefe_' . $X, ['text' => 'Peaje de Tapa Tapa'])); $L = $ll();
  $T('la sala puede escribir la ubicación y sigue con el evento', strpos($txt($L, $cs), 'Qué evento') !== false);
  $S($btn($cs, 'jefe_' . $X, 'r:e:0')); $S($btn($cs, 'jefe_' . $X, 'r:sd')); $ll(); $S($btn($cs, 'jefe_' . $X, 'r:fin')); $L = $ll();
  $s = doc_get('servicios/s' . $X); $n2 = count(q("SELECT path FROM docs WHERE coll=? AND eliminado=0", ['servicios/s' . $X . '/reportes'])->fetchAll());
  $T('el reporte de la sala se publica directo (sin aprobación)', strpos($txt($L, $cs), 'Reporte publicado') !== false && $n2 === 2 && ($s['ubicacion'] ?? '') === 'Peaje de Tapa Tapa');
  // formato: HTML de Telegram y lo escrito por la gente escapado
  $S($msg($cs, 'jefe_' . $X, ['text' => '<b>ZZ9</b>'])); $L = $ll(); $raw = implode("\n", array_map(fn($x) => $x['p']['text'] ?? '', $a($L, $cs)));
  $T('los mensajes van con formato (HTML de Telegram) y lo que escribe la gente se escapa', strpos($raw, '&lt;b&gt;ZZ9&lt;/b&gt;') !== false && strpos($raw, '<b>ZZ9</b>') === false && ($a($L, $cs)[0]['p']['parse_mode'] ?? '') === 'HTML');
  $S($msg($cs, 'jefe_' . $X, ['text' => '/menu'])); $L = $ll(); $raw = $a($L, $cs)[0]['p']['text'] ?? '';
  $T('el menú es una tarjeta con título, separador y filas', strpos($raw, '<b>🛰 Sala de control</b>') !== false && strpos($raw, '━━━') !== false && strpos($raw, '<b>Por aprobar:</b>') !== false);
  // sin acceso
  q('UPDATE usuarios SET activo=0 WHERE id=?', [$uid]);
  $S($btn($cs, 'jefe_' . $X, 'g:m')); $L = $ll();
  $T('si se le quita el acceso, Telegram deja de manejar la sala', strpos($txt($L, $cs), 'no está vinculado') !== false);
} finally {
  q('UPDATE usuarios SET activo=1 WHERE id=?', [$uid]); tgs_desvincular($uid);
  q("DELETE FROM docs WHERE path LIKE ? OR data LIKE ?", ['%' . $X . '%', '%TS-' . $X . '%']); q("DELETE FROM correos WHERE asunto LIKE ?", ['%TS-' . $X . '%']);
  q('DELETE FROM telegram_chats WHERE chat_id IN (?,?)', [$cs, $cc]); foreach ([$cs, $cc] as $c) { ajuste_guardar('tgr:' . $c, ''); ajuste_guardar('tgsx:' . $c, ''); ajuste_guardar('tgvf:' . $c, ''); }
  proc_terminate($pr); @array_map('unlink', glob($dir . '/*')); @rmdir($dir);
}
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
