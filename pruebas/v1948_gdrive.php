<?php
/* 1.9.48: copia nocturna en Google Drive. Google simulado (OAuth y Drive v3) en 127.0.0.1:8072: conectar (state y canje del
   código), carpetas por guía (Custodiapp/AAAA-MM/<Guía>/ y Correos), subida con huella MD5 comprobada, correos .html, no repetir,
   liberar el disco del VPS (la foto se abre desde Drive), permiso de Google retirado y solo el coordinador.
   Uso: php pruebas/v1948_gdrive.php <carpeta srv del servidor de pruebas> */
$SRV = $argv[1] ?? ''; $ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK   ' : 'FALLA') . " $m\n"; };
$W = sys_get_temp_dir() . '/rcc_gd_' . bin2hex(random_bytes(3)); mkdir($W);
file_put_contents("$W/r.php", <<<'PHP'
<?php
$W = __DIR__; $u = parse_url($_SERVER['REQUEST_URI']); $p = $u['path']; $q = []; parse_str($u['query'] ?? '', $q); header('Content-Type: application/json');
$st = is_file("$W/st.json") ? json_decode(file_get_contents("$W/st.json"), true) : ['n' => 0, 'f' => [], 'revocado' => false]; $g = function () use (&$st, $W) { file_put_contents("$W/st.json", json_encode($st)); };
if ($p === '/token') { parse_str(file_get_contents('php://input'), $b);
  if (($b['grant_type'] ?? '') === 'authorization_code') { if (($b['code'] ?? '') !== 'COD-OK' || ($b['client_secret'] ?? '') !== 'GOCSPX-secreto-prueba') { http_response_code(400); exit('{"error":"invalid_grant"}'); } exit('{"access_token":"AT1","expires_in":3600,"refresh_token":"RT-1"}'); }
  if (($b['refresh_token'] ?? '') !== 'RT-1' || $st['revocado']) { http_response_code(400); exit('{"error":"invalid_grant"}'); } exit('{"access_token":"AT2","expires_in":3600}'); }
$h = $_SERVER['HTTP_AUTHORIZATION'] ?? ''; if (!in_array($h, ['Bearer AT1', 'Bearer AT2'], true)) { http_response_code(401); exit('{}'); }
if ($p === '/api/about') exit('{"user":{"emailAddress":"sala@empresa.com"},"storageQuota":{"limit":"2199023255552","usage":"1000"}}');
if ($p === '/api/files' && $_SERVER['REQUEST_METHOD'] === 'POST') { $m = json_decode(file_get_contents('php://input'), true); $id = 'dir' . (++$st['n']); $st['f'][$id] = ['name' => $m['name'], 'parents' => $m['parents'], 'dir' => 1]; $g(); exit(json_encode(['id' => $id])); }
if ($p === '/upload/files') { $raw = file_get_contents('php://input'); preg_match('/boundary=(.+)$/', $_SERVER['CONTENT_TYPE'], $bb); $parts = explode('--' . $bb[1], $raw);
  $meta = json_decode(trim(explode("\r\n\r\n", $parts[1], 2)[1]), true); $bin = substr(explode("\r\n\r\n", $parts[2], 2)[1], 0, -2);
  $id = 'fil' . (++$st['n']); file_put_contents("$W/$id", $bin); $st['f'][$id] = ['name' => $meta['name'], 'parents' => $meta['parents']]; $g(); exit(json_encode(['id' => $id, 'md5Checksum' => md5($bin)])); }
if (preg_match('#^/api/files/(fil\d+)$#', $p, $mm) && ($q['alt'] ?? '') === 'media' && is_file("$W/{$mm[1]}")) { header('Content-Type: application/octet-stream'); readfile("$W/{$mm[1]}"); exit; }
http_response_code(404); echo '{}';
PHP);
$pr = proc_open(['php', '-S', '127.0.0.1:8072', "$W/r.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp); usleep(600000);
putenv('RCC_GD_BASE=http://127.0.0.1:8072');
chdir($SRV); require $SRV . '/lib/auth.php'; require_once $SRV . '/lib/gdrive.php'; require_once $SRV . '/lib/almacen.php';
$cfgF = $SRV . '/config.local.php'; $cfgOrig = file_get_contents($cfgF);
try {
  q("DELETE FROM ajustes WHERE clave LIKE 'gd_%'"); try { q('DELETE FROM gd_copias'); } catch (Throwable $e) {}
  $g = doc_get('config/general') ?: []; $g['gdrive'] = ['activo' => true, 'cliente_id' => '123-abc.apps.googleusercontent.com', 'carpeta' => 'Custodiapp', 'liberar_dias' => 0, 'desde' => 1, 'hasta' => 5]; doc_put('config/general', $g, 'test');
  cfg_guardar(['gd_secreto' => 'GOCSPX-secreto-prueba']);
  $T('el secreto del cliente queda cifrado', str_contains(file_get_contents($cfgF), "'gd_secreto' => 'enc:v1:") && !str_contains(file_get_contents($cfgF), 'GOCSPX-secreto-prueba'));
  $url = gd_url_autorizar('u1'); parse_str(parse_url($url, PHP_URL_QUERY), $qa);
  $T('el permiso pedido es solo «drive.file» (no todo el Drive), sin vencer y con vuelta a gdrive_cb', $qa['scope'] === 'https://www.googleapis.com/auth/drive.file' && $qa['access_type'] === 'offline' && str_ends_with($qa['redirect_uri'], 'r=gdrive_cb') && strlen($qa['state']) === 32);
  $e = ''; try { gd_canjear('COD-OK', 'otro-state'); } catch (Throwable $x) { $e = $x->getMessage(); }
  $T('un «state» distinto se rechaza (y ya no sirve)', str_contains($e, 'no es válida'));
  $url = gd_url_autorizar('u1'); parse_str(parse_url($url, PHP_URL_QUERY), $qa);
  $T('con el state correcto se conecta y el token de renovación queda cifrado', gd_canjear('COD-OK', $qa['state']) === 'u1' && gd_conectado() && str_contains(file_get_contents($cfgF), "'gd_refresh' => 'enc:v1:") && !str_contains(file_get_contents($cfgF), 'RT-1'));
  $T('muestra la cuenta de Drive', (gd_quien()['correo'] ?? '') === 'sala@empresa.com');
  // un servicio con un reporte que tiene 2 fotos, una foto de perfil y un correo enviado
  $mk = function ($carpeta, $t) { $im = imagecreatetruecolor(30, 20); imagefill($im, 0, 0, imagecolorallocate($im, random_int(0, 255), 90, 40)); ob_start(); imagejpeg($im); $b = ob_get_clean(); $id = bin2hex(random_bytes(16));
    almacen_guardar("fotos/$carpeta/$id", $b, 'image/jpeg'); q('INSERT INTO fotos (id, almacen, clave, tipo, bytes, autor, creado, carpeta) VALUES (?,?,?,?,?,?,?,?)', [$id, 'local', "fotos/$carpeta/$id", 'image/jpeg', strlen($b), 't', $t, $carpeta]); return [$id, $b]; };
  $t0 = ahora_ms() - 200 * 86400000; [$f1, $b1] = $mk('reportes', $t0); [$f2] = $mk('reportes', $t0 + 1000); [$f3] = $mk('perfiles', $t0 + 2000);
  doc_put('servicios/sgd1', ['numero' => 'GD-777', 'inicioRuta' => '2026-05-10T08:00:00Z', 'estado' => 'entregado'], 'test');
  doc_put('servicios/sgd1/reportes/r1', ['t' => '2026-05-10T09:00:00Z', 'fotos' => [$f1, $f2], 'ubicacion' => 'Peaje'], 'test');
  q("DELETE FROM correos WHERE asunto LIKE '%GD-777%'");
  q('INSERT INTO correos (op_id, para, asunto, carga, estado, autor, creado, enviado) VALUES (?,?,?,?,?,?,?,?)', ['opgd', 'a@x.com,b@x.com', '[Guía GD-777] [En ruta] Peaje', json_encode(['htmlBody' => '<h1>Reporte GD-777</h1>', 'subject' => '[Guía GD-777] [En ruta] Peaje']), 'enviado', 't', ahora_ms(), ahora_ms()]);
  $r = gd_copiar(40); $st = json_decode(file_get_contents("$W/st.json"), true); $F = $st['f'];
  $nombre = fn($id) => $F[$id]['name'] ?? ''; $padre = fn($id) => $F[$id]['parents'][0] ?? '';
  $c1 = q1("SELECT drive_id FROM gd_copias WHERE tipo='foto' AND ref=?", [$f1])['drive_id'] ?? ''; $c3 = q1("SELECT drive_id FROM gd_copias WHERE tipo='foto' AND ref=?", [$f3])['drive_id'] ?? '';
  $ruta = function ($id) use ($nombre, $padre) { $o = []; $x = $padre($id); while ($x && $x !== 'root') { array_unshift($o, $nombre($x)); $x = $padre($x); } return implode('/', $o); };
  $hechas = (int) q1("SELECT COUNT(*) n FROM gd_copias WHERE tipo='foto' AND drive_id<>'-' AND ref IN (?,?,?)", [$f1, $f2, $f3])['n'];
  $T('copia las 3 fotos y el correo (otras fotos de la base sin archivo se anotan como faltantes, sin error)', $hechas === 3 && $r['correos'] >= 1 && $r['errores'] === 0);
  $T('las fotos del reporte quedan en Custodiapp/2026-05/GD-777 (' . $ruta($c1) . ')', $ruta($c1) === 'Custodiapp/2026-05/GD-777');
  $T('la foto de perfil va a Custodiapp/Otros/perfiles', $ruta($c3) === 'Custodiapp/Otros/perfiles');
  $cc = ''; foreach ($F as $id => $x) if (str_ends_with($x['name'], '.html') && str_contains($x['name'], 'GD-777')) $cc = $id;
  $T('el correo queda como .html en la carpeta «Correos» de su guía', $cc !== '' && str_ends_with($ruta($cc), '/GD-777/Correos') && str_contains(file_get_contents("$W/$cc"), 'Reporte GD-777') && str_contains(file_get_contents("$W/$cc"), 'a@x.com'));
  $T('la copia en Drive es idéntica (huella MD5)', is_file("$W/$c1") && md5_file("$W/$c1") === md5($b1));
  $r2 = gd_copiar(40); $T('la noche siguiente no se repite nada (ni las faltantes)', $r2['fotos'] === 0 && $r2['correos'] === 0 && empty($r2['faltantes']));
  // liberar el disco del VPS
  $g['gdrive']['liberar_dias'] = 90; doc_put('config/general', $g, 'test'); $loc = dir_datos() . "/fotos/reportes/$f1";
  $r3 = gd_copiar(40); $fr = q1('SELECT almacen, clave FROM fotos WHERE id=?', [$f1]);
  $T('libera del VPS las fotos copiadas con más de 90 días', $r3['liberadas'] >= 3 && !is_file($loc) && $fr['almacen'] === 'gdrive' && $fr['clave'] === $c1);
  $T('la foto liberada se sigue abriendo (el sistema la trae de Drive)', almacen_leer('gdrive', $c1) === $b1);
  $e = gd_estado(); $T('el estado muestra copiadas, pendientes, liberadas y correos', $e['fotos_copiadas'] >= 3 && $e['fotos_pendientes'] === 0 && $e['fotos_liberadas'] >= 3 && $e['correos_copiados'] >= 1);
  // permiso retirado en Google
  $st = json_decode(file_get_contents("$W/st.json"), true); $st['revocado'] = true; file_put_contents("$W/st.json", json_encode($st)); ajuste_guardar('gd_tok', '');
  $e = ''; try { gd_token(); } catch (Throwable $x) { $e = $x->getMessage(); } $T('si Google retira el permiso: mensaje claro para volver a conectar', str_contains($e, 'vuelva a tocar «Conectar con Google»'));
  // por la API: solo el coordinador; validaciones
  $api = function ($r, $b, $tok) { $ctx = stream_context_create(['http' => ['method' => $b === null ? 'GET' : 'POST', 'header' => "Content-Type: application/json\r\nOrigin: http://localhost:8095\r\nAuthorization: Bearer $tok\r\n", 'content' => $b === null ? '' : json_encode($b), 'ignore_errors' => true, 'timeout' => 20]]);
    $o = @file_get_contents('http://localhost:8095/api/index.php?r=' . $r, false, $ctx); $code = (int) (preg_match('#HTTP/\S+ (\d+)#', $http_response_header[0] ?? '', $m) ? $m[1] : 0); $j = json_decode((string) $o, true) ?: []; $j['_s'] = $code; return $j; };
  $tok = function ($u) use ($SRV) { return trim((string) shell_exec('cd ' . escapeshellarg(dirname(__DIR__)) . ' && S=' . escapeshellarg(dirname($SRV)) . ' node -e ' . escapeshellarg("require('./pruebas/_entrar.js').entrarCon('$u').then(t=>console.log(t))"))); };
  $op = $tok('oper1'); $ad = $tok('admin1');
  $T('un operador no ve ni cambia la copia en Drive (403)', $api('gdrive_estado', null, $op)['_s'] === 403 && $api('gdrive_cfg', ['activo' => 1], $op)['_s'] === 403);
  $x = $api('gdrive_cfg', ['cliente_id' => 'cualquier-cosa', 'activo' => 1], $ad); $T('un ID de cliente que no es de Google se rechaza', $x['_s'] === 400);
  $cb = @file_get_contents('http://localhost:8095/api/index.php?r=gdrive_cb&code=x&state=falso'); $T('la vuelta de Google con un state falso no conecta nada', str_contains((string) $cb, 'no es válida'));
} finally {
  file_put_contents($cfgF, $cfgOrig); $g = doc_get('config/general') ?: []; unset($g['gdrive']); doc_put('config/general', $g, 'test'); q("DELETE FROM ajustes WHERE clave LIKE 'gd_%'");
  proc_terminate($pr); @exec('pkill -f "127.0.0.1:8072"'); array_map('unlink', glob("$W/*")); @rmdir($W);
}
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
