<?php
/* 1.9.27: la descarga de la actualización desde el panel de licencias. En la 1.9.24 un comentario dejó sin ejecutar «$d = lic_leer()»
   y el panel respondía «No autorizado» a todos: ninguna instalación podía actualizarse. Esta prueba descarga de verdad (php -S):
   clave correcta → el ZIP; clave vitalicia → el ZIP; clave inexistente, licencia vencida o grupo piloto → 403 con el motivo.
   Uso: php pruebas/v1927_descarga.php <raíz del proyecto> */
$R = $argv[1] ?? dirname(__DIR__); $tmp = sys_get_temp_dir() . '/rcc_desc_' . getmypid(); @mkdir($tmp . '/datos', 0700, true);
foreach (glob($R . '/licencias/*.php') as $f) copy($f, $tmp . '/' . basename($f));
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
// el panel bloquea sus datos durante toda la petición: los datos de prueba se preparan en otro proceso
$prep = function ($codigo) use ($tmp) { $f = $tmp . '/prep_' . mt_rand() . '.php'; file_put_contents($f, "<?php require '" . $tmp . "/lib.php';\n" . $codigo); exec('php ' . escapeshellarg($f) . ' 2>&1', $o); @unlink($f); return implode("\n", $o); };
$vitClave = $prep(<<<'PHP'
$d = lic_leer();
$d['clientes']['a1'] = ['nombre' => 'Activa', 'clave' => 'AAAAA-BBBBB-CCCCC-DDDDD', 'estado' => 'activa', 'vence' => date('Y-m-d', time() + 86400 * 30), 'pagos' => []];
$d['clientes']['a2'] = ['nombre' => 'Vencida', 'clave' => 'EEEEE-FFFFF-GGGGG-HHHHH', 'estado' => 'activa', 'vence' => '2020-01-01', 'gracia' => 0, 'pagos' => []];
$vit = ['nombre' => 'Vitalicia', 'clave' => 'JJJJJ-KKKKK-LLLLL-MMMMM', 'tipo' => 'vitalicia', 'dominio_fijo' => 'demo.com', 'estado' => 'activa', 'pagos' => []]; $vit['vit'] = lic_vit_emitir($vit); $d['clientes']['a3'] = $vit;
$d['actualizacion'] = ['version' => '9.9.9', 'sha256' => 'x', 'piloto' => false]; lic_guardar($d); echo $vit['vit'];
PHP);
$vit = ['vit' => trim($vitClave)];
file_put_contents($tmp . '/datos/actualizacion.zip', 'PK-zip-de-prueba');
$pr = proc_open(['php', '-S', '127.0.0.1:8068', '-t', $tmp], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp); usleep(600000);
$bajar = function ($clave) { $ch = curl_init('http://127.0.0.1:8068/descargar.php'); curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['clave' => $clave]), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]); $b = (string) curl_exec($ch); return [curl_getinfo($ch, CURLINFO_HTTP_CODE), $b]; };
try {
  [$c, $b] = $bajar('AAAAA-BBBBB-CCCCC-DDDDD'); $T('con una licencia activa descarga el ZIP (' . $c . ')', $c === 200 && $b === 'PK-zip-de-prueba');
  [$c, $b] = $bajar('aaaaa-bbbbb-ccccc-ddddd'); $T('la clave en minúsculas también sirve', $c === 200);
  [$c, $b] = $bajar($vit['vit']); $T('con la clave vitalicia descarga el ZIP', $c === 200 && $b === 'PK-zip-de-prueba');
  [$c, $b] = $bajar('ZZZZZ-ZZZZZ-ZZZZZ-ZZZZZ'); $T('clave inexistente: 403 con el motivo («' . $b . '»)', $c === 403 && strpos($b, 'no existe') !== false);
  [$c, $b] = $bajar('EEEEE-FFFFF-GGGGG-HHHHH'); $T('licencia vencida: 403 y lo dice', $c === 403 && strpos($b, 'vencida') !== false);
  $prep("\$d = lic_leer(); \$d['actualizacion']['piloto'] = true; lic_guardar(\$d);");
  [$c, $b] = $bajar('AAAAA-BBBBB-CCCCC-DDDDD'); $T('versión solo para el grupo piloto: 403 y lo dice', $c === 403 && strpos($b, 'piloto') !== false);
  $src = file_get_contents($R . '/servidor/lib/licencia.php');
  $T('el sistema muestra el motivo que da el panel', strpos($src, "El servidor de licencias respondió") !== false);
} finally { proc_terminate($pr); exec('rm -rf ' . escapeshellarg($tmp)); }
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
