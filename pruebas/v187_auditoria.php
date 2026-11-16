<?php
/* 1.8.7: auditoría interna (PHP): inyección de cabeceras en correos, integridad tras borrar el instalador y deshacer con rutas trampa. */
chdir($argv[1]); require 'lib/auth.php'; require_once 'lib/correo.php'; require_once 'lib/centro.php'; require_once 'lib/licencia.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
[$h] = armar_mensaje('sala@demo.test', "Sala\r\nBcc: espia@malo.com", ['ana@demo.test', "x@demo.test\r\nBcc: espia@malo.com"], "Hola {nombre}\r\nBcc: espia@malo.com", 'texto', '<p>x</p>', []);
$T('asunto y remitente con saltos de línea no crean cabeceras (Bcc)', !preg_grep('/^Bcc:/i', $h) && count(preg_grep('/^Subject:/', $h)) === 1);
$to = preg_grep('/^To:/', $h); $T('destinatario con salto de línea se descarta (queda solo el válido)', array_values($to) === ['To: ana@demo.test']);
$fr = array_values(preg_grep('/^From:/', $h))[0] ?? ''; $T('el nombre del remitente va entre comillas en una sola línea', preg_match('/^From: "[^"\r\n]*" <sala@demo\.test>$/', $fr) === 1);
$i = file_exists('instalar.php'); if ($i) rename('instalar.php', 'instalar.php.aud'); $e = file_exists('config.ejemplo.php'); if ($e) rename('config.ejemplo.php', 'config.ejemplo.php.aud');
$r = centro_integridad(false); $T('sin instalar.php ni config.ejemplo.php (borrados por seguridad) no hay falsa alarma', !in_array('instalar.php', $r['faltan'], true) && !in_array('config.ejemplo.php', $r['faltan'], true));
if ($i) rename('instalar.php.aud', 'instalar.php'); if ($e) rename('config.ejemplo.php.aud', 'config.ejemplo.php');
$f = 'lib/auth.php'; $o = file_get_contents($f); rename($f, $f . '.aud'); $r = centro_integridad(false); rename($f . '.aud', $f);
$T('pero si falta un archivo del sistema, sí se detecta', in_array('lib/auth.php', $r['faltan'], true));
// deshacer con un zip trampa (rutas ../ y absolutas) no escribe fuera del sistema
$d = act_dir(); $z = new ZipArchive(); $zf = $d . '/codigo-0.0.1-' . gmdate('YmdHis', time() + 60) . '.zip'; $z->open($zf, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$z->addFromString('f/../../aud_fuera.txt', 'x'); $z->addFromString('f//tmp/aud_abs.txt', 'x'); $z->addFromString('manifiesto.json', json_encode(['anterior' => RCC_VERSION, 'nueva' => '0.0.2', 'nuevos' => ['../../aud_borrar.txt']])); $z->close();
file_put_contents(dirname(getcwd(), 2) . '/aud_borrar.txt', 'no borrar');
try { act_deshacer($zf); } catch (Throwable $x) {}
$T('deshacer con rutas ../ o absolutas no escribe fuera del sistema', !file_exists(dirname(getcwd(), 2) . '/aud_fuera.txt') && !file_exists('/tmp/aud_abs.txt'));
$T('ni borra archivos fuera del sistema', file_exists(dirname(getcwd(), 2) . '/aud_borrar.txt')); @unlink(dirname(getcwd(), 2) . '/aud_borrar.txt'); @unlink($zf);
echo "$ok/$n\n"; exit($ok === $n ? 0 : 1);
