<?php
/* 1.8.6: respaldos fuera del servidor (S3) y prueba de restauración.
   Levanta un «S3 de mentira» local (acepta PUT firmado con AWS4 y guarda el archivo) y apunta el sistema a él con variables RCC_S3_*.
   Uso: php pruebas/v186_respaldo.php <carpeta del servidor de pruebas>/srv */
$srv = $argv[1]; $dir = sys_get_temp_dir() . '/rcc_s3_' . getmypid(); @mkdir($dir); $router = $dir . '/r.php';
file_put_contents($router, '<?php $h=$_SERVER["HTTP_AUTHORIZATION"]??""; if(strpos($h,"AWS4-HMAC-SHA256 Credential=CLAVEPRUEBA/")!==0||empty($_SERVER["HTTP_X_AMZ_CONTENT_SHA256"])){http_response_code(403);exit("firma");} $b=file_get_contents("php://input"); if(hash("sha256",$b)!==$_SERVER["HTTP_X_AMZ_CONTENT_SHA256"]){http_response_code(400);exit("hash");} if($_SERVER["REQUEST_METHOD"]==="PUT"){$p=__DIR__."/obj".str_replace("/","_",parse_url($_SERVER["REQUEST_URI"],PHP_URL_PATH));file_put_contents($p,$b);http_response_code(200);exit;} http_response_code(405);');
@exec('pkill -f "php -S 127.0.0.1:8097"'); usleep(300000); // 1.9.49: por si quedó otro simulador en el puerto (una batería detenida a mitad)
$pr = proc_open(['php', '-S', '127.0.0.1:8097', $router], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp);
for ($i = 0; $i < 30; $i++) { $fs = @fsockopen('127.0.0.1', 8097, $en, $es, 0.2); if ($fs) { fclose($fs); break; } usleep(200000); }
foreach (['S3_BUCKET' => 'respaldos-prueba', 'S3_CLAVE_ACCESO' => 'CLAVEPRUEBA', 'S3_CLAVE_SECRETA' => 'secreto', 'S3_ENDPOINT' => 'http://127.0.0.1:8097', 'S3_REGION' => 'auto'] as $k => $v) putenv("RCC_$k=$v");
chdir($srv); require 'lib/auth.php'; require_once 'lib/respaldo.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$b = respaldo_crear('prueba'); $T('se crea un respaldo cifrado', respaldo_nombre_ok($b) && is_file(respaldo_dir() . '/' . $b));
$x = respaldo_probar($b); $T('la prueba de restauración lo abre y cuenta los datos (' . ($x['docs'] ?? 0) . ' registros, ' . ($x['usuarios'] ?? 0) . ' usuarios)', $x['ok'] && $x['docs'] > 0 && $x['usuarios'] > 0);
$T('la prueba no cambió la base', (int) q1('SELECT COUNT(*) n FROM docs WHERE eliminado=0')['n'] === $x['actuales']);
$malo = 'rcc-' . gmdate('Ymd-His', time() + 5) . '-roto.rccenc'; file_put_contents(respaldo_dir() . '/' . $malo, random_bytes(500));
$y = respaldo_probar($malo); $T('un respaldo dañado se detecta («' . mb_substr($y['error'] ?? '', 0, 50) . '»)', !$y['ok'] && ($y['error'] ?? '') !== ''); unlink(respaldo_dir() . '/' . $malo);
$T('la prueba fallida queda como evento crítico', (bool) q1("SELECT id FROM auditoria WHERE accion='respaldo_prueba_fallida' ORDER BY id DESC LIMIT 1"));
$e = respaldo_externo($b); $obj = $dir . '/obj_respaldos-prueba_respaldos_' . $b;
$T('el respaldo se copia al almacenamiento externo con firma AWS4', $e && $e['ok'] && is_file($obj));
$T('la copia externa es idéntica y sigue cifrada', is_file($obj) && file_get_contents($obj) === file_get_contents(respaldo_dir() . '/' . $b) && @gzdecode(file_get_contents($obj)) === false);
putenv('RCC_S3_CLAVE_ACCESO=OTRACLAVE'); $f = respaldo_externo($b); $T('si el almacenamiento rechaza, queda registrado el error', $f && !$f['ok'] && strpos($f['error'] ?? '', '403') !== false);
putenv('RCC_S3_CLAVE_ACCESO=CLAVEPRUEBA'); ajuste_guardar('respaldo_ultimo', '0'); $na = respaldo_auto(false);
$T('el respaldo automático diario también se copia afuera (' . $na . ')', $na && is_file($dir . '/obj_respaldos-prueba_respaldos_' . $na)); if ($na) @unlink(respaldo_dir() . '/' . $na);
proc_terminate($pr); @exec("pkill -f \"127.0.0.1:8097\""); // 1.9.42: también los procesos hijos del servidor simulado
 array_map('unlink', glob($dir . '/*')); @rmdir($dir); @unlink(respaldo_dir() . '/' . $b);
echo "$ok/$n\n"; exit($ok === $n ? 0 : 1);
