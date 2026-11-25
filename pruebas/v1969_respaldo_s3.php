<?php
/* 1.9.69 (auditoría BAK-03): respaldos grandes con memoria controlada y estado REAL de la copia externa.
   · Respaldo de archivos de 120 MB creado, subido al S3 simulado y restaurado con PHP limitado a 64 MB (antes se cargaba todo en memoria).
   · Copia externa: completada y verificada; sin conexión → fallida (3 intentos); credenciales malas (403) → fallida sin reintentar;
     error 500 temporal → reintenta y completa sin duplicar; ETag distinto → completada pero no verificada.
   · El endpoint no informa éxito externo si falló; el cron reintenta los fallidos; la restauración deja su estado (completada/fallida).
   Uso: php pruebas/v1969_respaldo_s3.php <srv> */
ob_start(); $srv = realpath($argv[1]); $P = dirname(__DIR__);
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$S3 = sys_get_temp_dir() . '/rcc_s3_' . getmypid(); @mkdir($S3, 0700, true); copy($P . '/pruebas/s3_simulado.php', $S3 . '/s3.php');
$modo = function ($m) use ($S3) { file_put_contents($S3 . '/modo.txt', $m); @unlink($S3 . '/cnt'); };
$env = ['RCC_S3_BUCKET' => 'prueba', 'RCC_S3_CLAVE_ACCESO' => 'AKIAPRUEBA', 'RCC_S3_CLAVE_SECRETA' => 'secreto', 'RCC_S3_ENDPOINT' => 'http://127.0.0.1:8086', 'RCC_S3_REGION' => 'us-east-1', 'RCC_S3_ESPERA_MS' => '50'];
foreach ($env as $k => $v) putenv("$k=$v");
chdir($srv); require 'lib/auth.php'; require_once 'lib/almacen.php'; require_once 'lib/respaldo.php';
$s3 = proc_open(['php', '-d', 'memory_limit=512M', '-S', '127.0.0.1:8086', $S3 . '/s3.php'], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pp);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', 8086); $i++) usleep(100000);
$obj = fn() => array_values(array_filter(glob($S3 . '/obj/*') ?: [], fn($f) => !str_ends_with($f, '.uri')));
$sub = function ($code, $mem = '64M') use ($srv, $env) { $f = $srv . '/_s3t.php'; file_put_contents($f, "<?php\nchdir(__DIR__); require 'lib/auth.php'; require_once 'lib/almacen.php'; require_once 'lib/respaldo.php';\n" . $code);
  $e = ''; foreach ($env as $k => $v) $e .= $k . '=' . escapeshellarg($v) . ' '; $o = (string) shell_exec($e . 'php -d memory_limit=' . $mem . ' ' . escapeshellarg($f) . ' 2>&1'); @unlink($f); return $o; };
$J = fn($o) => json_decode((string) substr($o, (int) strpos($o, '{')), true);
$ids = []; $W = []; $sv = null; $uid = null;
try {
  /* 1) respaldo chico: copia externa completada y verificada, idéntica */
  $modo('ok'); $nd = respaldo_crear('s3prueba'); $W[] = $nd; $x = respaldo_externo($nd);
  $O = $obj(); $T('BAK-03 respaldo chico: copia externa completada y verificada (Content-MD5 y ETag)', $x['ok'] && $x['estado'] === 'completado' && $x['verificado'] === true && count($O) === 1);
  $T('…y el objeto guardado es idéntico al respaldo local', count($O) === 1 && hash_file('sha256', $O[0]) === hash_file('sha256', respaldo_dir() . '/' . $nd));
  /* 2) sin conexión con S3 */
  putenv('RCC_S3_ENDPOINT=http://127.0.0.1:1'); $x = respaldo_externo($nd); putenv('RCC_S3_ENDPOINT=http://127.0.0.1:8086');
  $T('BAK-03 sin conexión con S3: estado «fallido» tras 3 intentos y no se reporta éxito', $x['ok'] === false && $x['estado'] === 'fallido' && $x['intentos'] === 3 && strpos($x['error'], 'sin conexión') !== false);
  $T('…el fallo queda en la auditoría y el respaldo local sigue intacto', (bool) q1("SELECT 1 AS x FROM auditoria WHERE accion='respaldo_externo_fallido' AND detalle LIKE ?", [$nd . '%']) && is_file(respaldo_dir() . '/' . $nd));
  /* 3) credenciales rechazadas: no se reintenta en vano */
  $modo('403'); $x = respaldo_externo($nd);
  $T('BAK-03 credenciales rechazadas (403): «fallido» con el motivo y sin reintentar', $x['estado'] === 'fallido' && $x['intentos'] === 1 && strpos($x['error'], 'credenciales') !== false);
  /* 4) error temporal: reintenta y completa, sin duplicar */
  $modo('500x2'); $x = respaldo_externo($nd); $ped = substr_count((string) file_get_contents($S3 . '/pedidos.txt'), 'PUT /prueba/respaldos/' . $nd);
  $T('BAK-03 error temporal (500, 500, bien): completa en el 3.er intento', $x['ok'] && $x['intentos'] === 3);
  $T('…y en el bucket queda un solo objeto (reintentar no duplica)', count(array_filter($obj(), fn($f) => strpos((string) @file_get_contents($f . '.uri'), $nd) !== false)) === 1 && $ped >= 3);
  /* 5) ETag distinto: subida aceptada pero sin verificar */
  $modo('etagmal'); $x = respaldo_externo($nd); $T('BAK-03 ETag que no coincide: «completado» pero NO «verificado»', $x['ok'] && $x['verificado'] === false);
  /* 6) estados por archivo y reintento desde el cron */
  $modo('ok'); $nd2 = respaldo_crear('s3prueba'); $W[] = $nd2; putenv('RCC_S3_ENDPOINT=http://127.0.0.1:1'); respaldo_externo($nd2); putenv('RCC_S3_ENDPOINT=http://127.0.0.1:8086');
  $e = respaldo_ext_estados(); $T('BAK-03 cada respaldo tiene su estado externo (este quedó «fallido»)', ($e[$nd2]['estado'] ?? '') === 'fallido');
  respaldo_externo_reintentar(); $e = respaldo_ext_estados(); $T('BAK-03 el cron reintenta los fallidos y el estado pasa a «completado»', ($e[$nd2]['estado'] ?? '') === 'completado');
  /* 7) el endpoint informa el estado externo real (servidor con S3 caído) */
  $id = nuevo_id(); q('INSERT INTO usuarios (id, rol, usuario, clave_hash, nombre, creado, activo) VALUES (?,?,?,?,?,?,1)', [$id, 'admin', 's3' . getmypid(), '', 'Coord', ahora_ms()]); $uid = $id; $tok = crear_sesion(q1('SELECT * FROM usuarios WHERE id=?', [$id]));
  $sv = proc_open(['php', '-S', '127.0.0.1:8087', '-t', $srv], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $p2, null, array_merge(getenv(), $env, ['RCC_S3_ENDPOINT' => 'http://127.0.0.1:1']));
  for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', 8087); $i++) usleep(100000);
  $c = curl_init('http://127.0.0.1:8087/api/index.php?r=respaldo_crear'); curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => '{}', CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Origin: http://127.0.0.1:8087', 'Authorization: Bearer ' . $tok]]);
  $R = json_decode((string) curl_exec($c), true); if (!empty($R['nombre'])) $W[] = $R['nombre'];
  $T('BAK-03 el endpoint separa «local completado» de «externo fallido» (no informa éxito externo)', ($R['local'] ?? '') === 'completado' && ($R['externo']['estado'] ?? '') === 'fallido' && ($R['externo']['ok'] ?? true) === false);
  /* 8) respaldo GRANDE (120 MB de archivos) con PHP limitado a 64 MB */
  foreach ([1, 2, 3] as $k) { $id = bin2hex(random_bytes(16)); $cl = 'fotos/documentos/' . gmdate('Y/m') . '/' . $id; $f = dir_datos() . '/' . $cl; @mkdir(dirname($f), 0770, true);
    $h = fopen($f, 'wb'); for ($m = 0; $m < 40; $m++) fwrite($h, random_bytes(1048576)); fclose($h);
    q('INSERT INTO fotos (id, almacen, clave, tipo, bytes, autor, creado, carpeta) VALUES (?,?,?,?,?,?,?,?)', [$id, 'local', $cl, 'application/pdf', filesize($f), 'u', ahora_ms(), 'documentos']); $ids[$id] = [$cl, hash_file('sha256', $f)]; }
  $modo('ok'); foreach ($obj() as $f) { @unlink($f); @unlink($f . '.uri'); }
  $o = $J($sub('$a = respaldo_archivos_crear(); $p1 = memory_get_peak_usage(true); $x = respaldo_externo($a["archivo"]); echo json_encode(["a" => $a["archivo"], "bytes" => filesize(respaldo_dir() . "/" . $a["archivo"]), "pico_crear" => $p1, "pico_subir" => memory_get_peak_usage(true), "ext" => $x]);'));
  if (!empty($o['a'])) $W[] = $o['a'];
  $mb = fn($b) => round($b / 1048576, 1);
  $T('BAK-03 respaldo de 120 MB creado con PHP limitado a 64 MB (pico ' . $mb($o['pico_crear'] ?? 0) . ' MB, archivo ' . $mb($o['bytes'] ?? 0) . ' MB)', is_array($o) && ($o['bytes'] ?? 0) > 120 * 1048576 && ($o['pico_crear'] ?? 1e12) < 48 * 1048576);
  $T('BAK-03 …subido a S3 por streaming con la misma memoria (pico ' . $mb($o['pico_subir'] ?? 0) . ' MB), completado y verificado', ($o['ext']['estado'] ?? '') === 'completado' && ($o['ext']['verificado'] ?? false) === true && ($o['pico_subir'] ?? 1e12) < 48 * 1048576);
  $big = array_values(array_filter($obj(), fn($f) => strpos((string) @file_get_contents($f . '.uri'), (string) ($o['a'] ?? '?')) !== false));
  $T('…el objeto en S3 es idéntico al respaldo local', count($big) === 1 && hash_file('sha256', $big[0]) === hash_file('sha256', respaldo_dir() . '/' . $o['a']));
  foreach ($ids as [$cl]) @unlink(dir_datos() . '/' . $cl); // se pierden los archivos del servidor
  $r = $J($sub('$r = respaldo_archivos_restaurar("' . ($o['a'] ?? '') . '", "prueba"); echo json_encode($r + ["pico" => memory_get_peak_usage(true)]);'));
  $iguales = true; foreach ($ids as [$cl, $sha]) $iguales = $iguales && is_file(dir_datos() . '/' . $cl) && hash_file('sha256', dir_datos() . '/' . $cl) === $sha;
  $T('BAK-03 restaurado con PHP limitado a 64 MB (pico ' . $mb($r['pico'] ?? 0) . ' MB): los 3 documentos de 40 MB vuelven idénticos', is_array($r) && ($r['pico'] ?? 1e12) < 48 * 1048576 && $iguales);
  $rs = json_decode((string) ajuste('respaldo_restauracion', ''), true); $T('BAK-03 la restauración deja su estado «completada»', ($rs['estado'] ?? '') === 'completada' && ($rs['archivo'] ?? '') === $o['a']);
  // restauración fallida (archivo alterado): estado «fallida» y en la auditoría
  $alt = respaldo_dir() . '/rcc-20000101-000001-archivos.rccarc'; $W[] = basename($alt); $h = fopen(respaldo_dir() . '/' . $o['a'], 'rb'); $b = fread($h, 3000000); fclose($h); $b[2000000] = chr(ord($b[2000000]) ^ 1); file_put_contents($alt, $b);
  try { respaldo_archivos_restaurar(basename($alt)); } catch (Throwable $e) {}
  $rs = json_decode((string) ajuste('respaldo_restauracion', ''), true); $T('BAK-03 una restauración que falla deja estado «fallida» con el error y queda en la auditoría', ($rs['estado'] ?? '') === 'fallida' && ($rs['error'] ?? '') !== '' && (bool) q1("SELECT 1 AS x FROM auditoria WHERE accion='respaldo_restauracion_fallida'"));
  // compatibilidad: un respaldo de archivos hecho con el formato de 1.9.68 se sigue leyendo (mismo formato)
  $T('compatibilidad: respaldo_archivos_leer() (formato 1.9.68) sigue funcionando', (function () use ($o, $ids) { $k = 0; respaldo_archivos_leer(respaldo_dir() . '/' . $o['a'], function ($h, $b) use (&$k, $ids) { if (isset($ids[$h['id']]) && hash('sha256', $b) === $ids[$h['id']][1]) $k++; }); return $k === 3; })());
} finally {
  if ($sv) { proc_terminate($sv); proc_close($sv); } if ($s3) { proc_terminate($s3); proc_close($s3); }
  foreach ($W as $f) @unlink(respaldo_dir() . '/' . $f);
  foreach ($ids as $id => [$cl]) { q('DELETE FROM fotos WHERE id=?', [$id]); @unlink(dir_datos() . '/' . $cl); }
  if ($uid) { q('DELETE FROM sesiones WHERE usuario_id=?', [$uid]); q('DELETE FROM usuarios WHERE id=?', [$uid]); }
  ajuste_guardar('respaldo_ext_estado', ''); ajuste_guardar('respaldo_externo', ''); ajuste_guardar('respaldo_restauracion', ''); ajuste_guardar('respaldo_arc_ultimo', '');
  shell_exec('rm -rf ' . escapeshellarg($S3));
}
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
