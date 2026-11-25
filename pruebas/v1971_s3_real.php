<?php
/* 1.9.71 (misión final): copia externa contra un servidor S3 REAL (protocolo S3 completo, con firma AWS4 verificada por IAM: p. ej. moto o
   MinIO de pruebas; nunca el bucket de producción). RCC_S3_PRUEBA="endpoint|bucket|clave_acceso|clave_secreta".
   Sube un respaldo de datos y uno de archivos por streaming, los vuelve a bajar del bucket y compara byte por byte; comprueba que una
   clave secreta incorrecta y un bucket inexistente se informan como «fallido» con el motivo real. Uso: php pruebas/v1971_s3_real.php <srv> */
ob_start(); $srv = realpath($argv[1]);
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$cfg = explode('|', (string) getenv('RCC_S3_PRUEBA'));
if (count($cfg) !== 4) { echo "FALLA falta RCC_S3_PRUEBA=endpoint|bucket|clave|secreto (servidor S3 de pruebas)\n\n0/1\n"; exit(1); }
[$ep, $bk, $ak, $sk] = $cfg;
$env = ['RCC_S3_ENDPOINT' => $ep, 'RCC_S3_BUCKET' => $bk, 'RCC_S3_CLAVE_ACCESO' => $ak, 'RCC_S3_CLAVE_SECRETA' => $sk, 'RCC_S3_REGION' => 'us-east-1', 'RCC_S3_ESPERA_MS' => '50'];
foreach ($env as $k => $v) putenv("$k=$v");
chdir($srv); require 'lib/auth.php'; require_once 'lib/almacen.php'; require_once 'lib/respaldo.php';
$W = []; $ids = [];
try {
  // archivos para el respaldo de archivos (2 de 6 MB)
  foreach ([1, 2] as $k) { $id = bin2hex(random_bytes(16)); $cl = 'fotos/documentos/' . gmdate('Y/m') . '/' . $id; almacen_guardar($cl, random_bytes(6 * 1048576), 'application/pdf');
    q('INSERT INTO fotos (id, almacen, clave, tipo, bytes, autor, creado, carpeta) VALUES (?,?,?,?,?,?,?,?)', [$id, 'local', $cl, 'application/pdf', 6 * 1048576, 'u', ahora_ms(), 'documentos']); $ids[$id] = $cl; }
  $nd = respaldo_crear('s3real'); $W[] = $nd; $na = respaldo_archivos_crear()['archivo']; $W[] = $na;
  foreach ([$nd, $na] as $nom) {
    $x = respaldo_externo($nom); $loc = hash_file('sha256', respaldo_dir() . '/' . $nom);
    $T("S3 real: «{$nom}» subido, completado y verificado (ETag = MD5)", $x && $x['estado'] === 'completado' && $x['verificado'] === true);
    $b = s3_req('GET', 'respaldos/' . $nom);
    $T('S3 real: bajado del bucket es idéntico al local (SHA-256, ' . round(strlen((string) $b) / 1048576, 1) . ' MB)', is_string($b) && hash('sha256', $b) === $loc);
  }
  putenv('RCC_S3_CLAVE_SECRETA=secreto-incorrecto'); $x = respaldo_externo($nd); putenv('RCC_S3_CLAVE_SECRETA=' . $sk);
  $T('S3 real: con la clave secreta incorrecta el servidor rechaza la firma y queda «fallido» (' . ($x['http'] ?? '?') . ': ' . mb_substr((string) ($x['error'] ?? ''), 0, 60) . ')', $x && $x['estado'] === 'fallido' && in_array($x['http'] ?? 0, [401, 403], true) && $x['intentos'] === 1);
  putenv('RCC_S3_BUCKET=no-existe-' . getmypid()); $x = respaldo_externo($nd); putenv('RCC_S3_BUCKET=' . $bk);
  $T('S3 real: un bucket inexistente queda «fallido» con el motivo del servidor (' . ($x['http'] ?? '?') . ')', $x && $x['estado'] === 'fallido' && ($x['http'] ?? 0) === 404 && strpos((string) $x['error'], 'NoSuchBucket') !== false);
  // fotos guardadas directamente en S3 (almacen=s3): antes fallaba con endpoints con puerto (Host firmado sin el puerto)
  $fb = random_bytes(200000); $fk = 'fotos/reportes/' . gmdate('Y/m') . '/' . bin2hex(random_bytes(16)); s3_req('PUT', $fk, $fb, 'image/jpeg'); $lb = almacen_leer('s3', $fk); s3_req('DELETE', $fk);
  $T('S3 real: una foto guardada en el bucket (modo almacenamiento S3) se lee idéntica', is_string($lb) && hash('sha256', $lb) === hash('sha256', $fb));
  // restaurar desde lo bajado del bucket (pérdida del servidor): se borran los locales y se traen del S3
  $bin = s3_req('GET', 'respaldos/' . $na); foreach ($ids as $cl) @unlink(dir_datos() . '/' . $cl); @unlink(respaldo_dir() . '/' . $na); file_put_contents(respaldo_dir() . '/' . $na, $bin);
  $r = respaldo_archivos_restaurar($na, 'prueba'); $iguales = true; foreach ($ids as $cl) $iguales = $iguales && is_file(dir_datos() . '/' . $cl) && filesize(dir_datos() . '/' . $cl) === 6 * 1048576;
  $T('S3 real: los archivos se recuperan desde la copia del bucket', $iguales && ($r['escritos'] ?? 0) >= 2);
} finally {
  foreach ($W as $f) @unlink(respaldo_dir() . '/' . $f);
  foreach ($ids as $id => $cl) { q('DELETE FROM fotos WHERE id=?', [$id]); @unlink(dir_datos() . '/' . $cl); }
  ajuste_guardar('respaldo_ext_estado', ''); ajuste_guardar('respaldo_externo', ''); ajuste_guardar('respaldo_restauracion', '');
}
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
