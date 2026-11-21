<?php
/* 1.9.19: clave de firma de licencias separada de la clave de licencia. Con la clave pública del panel incluida en el paquete
   (lib/licencia_pub.php), la instalación solo acepta respuestas firmadas con la clave privada del panel: una respuesta fabricada
   con la clave de licencia (HMAC) o firmada con otra llave se rechaza. El panel escribe su clave pública en el ZIP al publicar.
   Uso: php pruebas/v1919_licencia_pub.php <srv> <raíz del proyecto> */
$srv = $argv[1]; $R = $argv[2] ?? dirname(__DIR__);
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
// panel de licencias en una copia temporal (su llave privada se crea ahí)
$tmp = sys_get_temp_dir() . '/rcc_licpub_' . getmypid(); @mkdir($tmp . '/datos', 0700, true);
foreach (glob($R . '/licencias/*.php') as $f) copy($f, $tmp . '/' . basename($f));
chdir($srv); $pubF = $srv . '/lib/licencia_pub.php'; $pub0 = file_get_contents($pubF);
require 'lib/auth.php'; require_once 'lib/licencia.php';
try {
  define('LIC_PRUEBA', 1); require $tmp . '/lib.php';
  $par = lic_par(); $pk = base64_encode($par['pk']); $clave = 'AAAAA-BBBBB-CCCCC-DDDDD';
  // ZIP de actualización como el que arma empaquetar.py
  $zf = $tmp . '/act.zip'; $z = new ZipArchive(); $z->open($zf, ZipArchive::CREATE); $z->addFromString('lib/licencia.php', '<?php'); $z->addFromString('lib/licencia_pub.php', $pub0); $z->addFromString('otra/licencia_pub.php', 'x'); $z->close();
  $nuevo = lic_zip_fijar_pub(file_get_contents($zf)); file_put_contents($zf, $nuevo); $z->open($zf);
  $T('al publicar, el panel escribe su clave pública en lib/licencia_pub.php del ZIP', strpos((string) $z->getFromName('lib/licencia_pub.php'), $pk) !== false);
  $T('no toca otros archivos con el mismo nombre fuera de lib/', $z->getFromName('otra/licencia_pub.php') === 'x'); $z->close();
  // instalación con la clave incluida
  file_put_contents($pubF, "<?php\nreturn '" . $pk . "';\n"); ajuste_guardar('licencia_pub', '');
  $T('la instalación lee la clave pública incluida', licencia_pub_incluida() === $pk);
  $body = json_encode(['estado' => 'activa', 't' => time()]);
  $bueno = json_decode(lic_sobre($body, $clave), true);
  $T('acepta la respuesta firmada por el panel', licencia_firma_ok($bueno, $clave) === true);
  $falsa = ['datos' => json_encode(['estado' => 'activa', 'funciones' => 'todas']), 'firma' => hash_hmac('sha256', json_encode(['estado' => 'activa', 'funciones' => 'todas']), $clave)];
  $T('rechaza una respuesta fabricada con la clave de licencia (solo HMAC)', licencia_firma_ok($falsa, $clave) === false);
  $kp = sodium_crypto_sign_keypair(); $otra = $falsa + ['firma2' => base64_encode(sodium_crypto_sign_detached($falsa['datos'], sodium_crypto_sign_secretkey($kp))), 'pub' => base64_encode(sodium_crypto_sign_publickey($kp))];
  $T('rechaza una respuesta firmada con otra llave aunque traiga su propia clave pública', licencia_firma_ok($otra, $clave) === false);
  $T('la clave incluida manda sobre la que se fijó antes en la base', (ajuste_guardar('licencia_pub', base64_encode(sodium_crypto_sign_publickey($kp))) || true) && licencia_firma_ok($otra, $clave) === false && licencia_firma_ok($bueno, $clave) === true);
  file_put_contents($pubF, $pub0); ajuste_guardar('licencia_pub', '');
  $T('sin clave incluida sigue funcionando como antes (se fija con la primera respuesta válida)', licencia_pub_incluida() === '' && licencia_firma_ok($bueno, $clave) === true && ajuste('licencia_pub', '') === $pk);
  $T('el manifiesto de integridad no vigila licencia_pub.php (lo reescribe el panel)', strpos(file_get_contents($R . '/herramientas/integridad.py'), 'lib/licencia_pub.php') !== false);
} finally { file_put_contents($pubF, $pub0); ajuste_guardar('licencia_pub', ''); array_map('unlink', array_filter(glob($tmp . '/{,datos/}{*,.*}', GLOB_BRACE), 'is_file')); @rmdir($tmp . '/datos'); @rmdir($tmp); }
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
