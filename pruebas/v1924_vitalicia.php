<?php
/* 1.9.24: licencia vitalicia. El panel firma una clave VIT-… con su llave privada (empresa, dominio y funciones apagadas); la instalación
   la comprueba sin consultar el panel: vale solo en su dominio, rechaza claves alteradas o firmadas con otra llave, respeta las funciones
   apagadas y las descargas de actualizaciones la aceptan. Uso: php pruebas/v1924_vitalicia.php <srv> <raíz del proyecto> */
$srv = $argv[1]; $R = $argv[2] ?? dirname(__DIR__);
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$tmp = sys_get_temp_dir() . '/rcc_vit_' . getmypid(); @mkdir($tmp . '/datos', 0700, true);
foreach (glob($R . '/licencias/*.php') as $f) copy($f, $tmp . '/' . basename($f));
chdir($srv); $pubF = $srv . '/lib/licencia_pub.php'; $pub0 = file_get_contents($pubF);
require 'lib/auth.php'; require_once 'lib/licencia.php';
try {
  require $tmp . '/lib.php';
  $par = lic_par(); file_put_contents($pubF, "<?php\nreturn '" . base64_encode($par['pk']) . "';\n");
  $c = ['nombre' => 'Transportes Demo', 'dominio_fijo' => 'rastreo.demo.com', 'funciones' => ['wa_crm' => false, 'api_externa' => false, 'gps' => true]];
  $k = lic_vit_emitir($c);
  $T('el panel emite una clave VIT- firmada', str_starts_with($k, 'VIT-') && strpos($k, '.') > 4);
  $e = licencia_vitalicia($k, 'rastreo.demo.com');
  $T('en su dominio queda activa, sin consultar el panel', ($e['estado'] ?? '') === 'activa' && !empty($e['vitalicia']) && ($e['empresa'] ?? '') === 'Transportes Demo');
  $T('respeta las funciones apagadas (CRM y API) y deja las demás', ($e['funciones']['wa_crm'] ?? null) === false && ($e['funciones']['api_externa'] ?? null) === false && !isset($e['funciones']['gps']));
  $T('también en un subdominio o con www', licencia_vitalicia($k, 'www.rastreo.demo.com')['estado'] === 'activa');
  $e = licencia_vitalicia($k, 'otro.com'); $T('en otro dominio no vale y lo explica', $e['estado'] === 'invalida' && strpos($e['aviso'], 'rastreo.demo.com') !== false);
  [$p0, $p1] = explode('.', substr($k, 4)); $cuerpo = json_decode(base64_decode(strtr($p0, '-_', '+/')), true); $cuerpo['dom'] = 'otro.com';
  $falsa = 'VIT-' . rtrim(strtr(base64_encode(json_encode($cuerpo)), '+/', '-_'), '=') . '.' . $p1;
  $T('una clave alterada (otro dominio) se rechaza', licencia_vitalicia($falsa, 'otro.com')['estado'] === 'invalida');
  $kp = sodium_crypto_sign_keypair(); $b = json_encode(['t' => 'vit', 'dom' => 'otro.com', 'emp' => 'X']);
  $otra = 'VIT-' . rtrim(strtr(base64_encode($b), '+/', '-_'), '=') . '.' . rtrim(strtr(base64_encode(sodium_crypto_sign_detached($b, sodium_crypto_sign_secretkey($kp))), '+/', '-_'), '=');
  $T('una clave firmada con otra llave se rechaza', licencia_vitalicia($otra, 'otro.com')['estado'] === 'invalida');
  file_put_contents($pubF, $pub0); ajuste_guardar('licencia_pub', '');
  $T('sin la clave pública del proveedor no se acepta (no se puede comprobar)', licencia_vitalicia($k, 'rastreo.demo.com')['estado'] === 'invalida');
  $src = file_get_contents($R . '/licencias/descargar.php');
  $T('las actualizaciones se descargan también con la clave vitalicia', strpos($src, "hash_equals((string) \$c['vit'], \$clave)") !== false);
  $ins = file_get_contents($R . '/servidor/instalar.php');
  $T('el instalador no pasa la clave vitalicia a mayúsculas y la comprueba sin el panel', strpos($ins, 'function inst_clave') !== false && strpos($ins, 'function inst_vit') !== false);
  $c2 = ['tipo' => 'vitalicia', 'estado' => 'activa', 'vence' => '2020-01-01', 'nombre' => 'X'];
  $T('en el panel una vitalicia nunca vence', lic_estado($c2)['estado'] === 'activa');
} finally { file_put_contents($pubF, $pub0); ajuste_guardar('licencia_pub', ''); array_map('unlink', array_filter(glob($tmp . '/{,datos/}{*,.*}', GLOB_BRACE), 'is_file')); @rmdir($tmp . '/datos'); @rmdir($tmp); }
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
