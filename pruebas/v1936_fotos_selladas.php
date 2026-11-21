<?php
/* 1.9.36: toda foto de reporte o de servicio que se sube por la app o la web queda sellada en el servidor (quién, rol, usuario, guía,
   lugar con nombre, hora de la toma, evento, empresa y canal) con un mini mapa abajo a la derecha. Con mapas y direcciones simulados
   (RCC_TILE_BASE, RCC_GEO_BASE) se sube por la API real «foto_subir». Las firmas no se sellan. Uso: php pruebas/v1936_fotos_selladas.php <srv> */
$srv = $argv[1]; $dir = sys_get_temp_dir() . '/rcc_fs_' . getmypid(); @mkdir($dir); $r = $dir . '/r.php';
file_put_contents($r, '<?php $u = $_SERVER["REQUEST_URI"];
if (strpos($u, "/reverse") === 0) { header("Content-Type: application/json"); echo json_encode(["address" => ["road" => "Avenida Bolívar", "city" => "Valencia", "state" => "Carabobo"]]); exit; }
$im = imagecreatetruecolor(256, 256); imagefill($im, 0, 0, imagecolorallocate($im, 242, 239, 233)); header("Content-Type: image/png"); imagepng($im);');
$pm = proc_open(['php', '-S', '127.0.0.1:8057', $r], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp);
$env = array_merge(getenv(), ['RCC_TILE_BASE' => 'http://127.0.0.1:8057', 'RCC_GEO_BASE' => 'http://127.0.0.1:8057']);
$ps = proc_open(['php', '-S', '127.0.0.1:8056', '-t', $srv, __DIR__ . '/../herramientas/servidor_local.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp2, null, $env);
usleep(700000);
chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/almacen.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$X = 'f' . getmypid();
$adm = q1("SELECT id, usuario FROM usuarios WHERE rol='admin' AND activo=1 ORDER BY creado LIMIT 1");
db()->beginTransaction(); doc_put('servicios/s' . $X, ['numero' => 'FS-' . $X, 'estado' => 'ruta', 'placa' => 'FS1', 'cliente' => 'Cliente Foto', 'origen' => 'Caracas', 'destino' => 'Valencia'], 'test'); db()->commit();
$tok = bin2hex(random_bytes(16)); q('INSERT INTO sesiones (token_hash, usuario_id, creado, expira) VALUES (?,?,?,?)', [hash('sha256', $tok), $adm['id'], ahora_ms(), ahora_ms() + 3600000]);
// foto blanca de 1200 x 900 (la franja y el mapa se notan en los píxeles)
$im = imagecreatetruecolor(1200, 900); imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255)); ob_start(); imagejpeg($im, null, 92); $jpg = ob_get_clean(); file_put_contents($dir . '/f.jpg', $jpg);
$im = imagecreatetruecolor(300, 120); imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255)); ob_start(); imagepng($im); file_put_contents($dir . '/firma.png', ob_get_clean());
$subir = function ($carpeta, $arch, $sello = null) use ($tok, $dir) {
    $id = bin2hex(random_bytes(16)); $f = ['id' => $id, 'carpeta' => $carpeta, 'archivo' => new CURLFile($dir . '/' . $arch)]; if ($sello) $f['sello'] = json_encode($sello);
    $ch = curl_init('http://127.0.0.1:8056/api/index.php?r=foto_subir'); curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_POSTFIELDS => $f, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $tok, 'Origin: http://localhost:8199']]);
    $j = json_decode((string) curl_exec($ch), true); $row = q1('SELECT * FROM fotos WHERE id=?', [$id]); return [$j, $row, $row ? almacen_leer($row['almacen'], $row['clave']) : null];
};
$px = function ($img, $x, $y) { $c = imagecolorat($img, $x, $y); return [($c >> 16) & 255, ($c >> 8) & 255, $c & 255]; };
try {
  $t0 = ahora_ms() - 120000;
  [$j, $row, $b] = $subir('reportes', 'f.jpg', ['sid' => 's' . $X, 't' => $t0, 'lat' => 10.18, 'lon' => -68.0, 'acc' => 9, 'evento' => 'Alcabala o control: Revisión de documentos', 'canal' => 'la app de Android']);
  $img = $b ? @imagecreatefromstring($b) : null; $W = $img ? imagesx($img) : 0; $H = $img ? imagesy($img) : 0;
  $T('la foto del reporte sube bien', ($j['ok'] ?? false) && $img);
  $T('queda sellada: velo oscuro abajo a la izquierda, la foto intacta arriba', $img && $px($img, 8, $H - 8)[0] < 170 && $px($img, 8, 8)[0] > 245);
  $T('con el mini mapa abajo a la derecha (claro, con su borde)', $img && $px($img, $W - (int) ($W * 0.08), $H - (int) ($H * 0.12))[0] > 200);
  $claro = 0; if ($img) for ($x = 10; $x < (int) ($W * 0.6); $x += 2) for ($y = $H - 120; $y < $H - 5; $y += 2) if ($px($img, $x, $y)[0] > 200) $claro++;
  $T('la franja tiene texto', $claro > 150);
  require_once 'lib/lugar.php';
  $d = foto_datos_subida(['id' => $adm['id'], 'rol' => 'admin', 'nombre' => 'Admin'], json_encode(['sid' => 's' . $X, 't' => $t0, 'lat' => 10.18, 'lon' => -68.0, 'acc' => 9, 'evento' => 'Sin novedad', 'canal' => 'la web']));
  $T('los datos del sello: quién (de su sesión), rol, usuario, guía y cliente del servicio', $d['rol'] === 'Coordinador' && $d['usuario'] === '@' . $adm['usuario'] && $d['guia'] === 'FS-' . $X && $d['cliente'] === 'Cliente Foto' && $d['quien'] !== '');
  $T('lugar con nombre, precisión, hora de la toma y canal', strpos($d['lugar'], 'Avenida Bolívar, Valencia (Carabobo)') === 0 && $d['prec'] === 9 && $d['fecha'] === hora_local($t0, 'd/m/Y h:i a') && $d['canal'] === 'la web');
  $d2 = foto_datos_subida(['id' => $adm['id'], 'rol' => 'admin'], json_encode(['t' => 1]));
  $T('una hora de toma imposible (más de 7 días) se reemplaza por la de subida', $d2['fecha'] === hora_local(null, 'd/m/Y h:i a'));
  [$j2, $row2, $b2] = $subir('reportes', 'f.jpg');
  $img2 = $b2 ? @imagecreatefromstring($b2) : null;
  $T('sin datos de ubicación igual se sella (quién y hora), sin mapa', $img2 && $px($img2, 8, imagesy($img2) - 8)[0] < 170 && $px($img2, imagesx($img2) - 30, imagesy($img2) - 30)[0] < 170);
  [$j3, $row3, $b3] = $subir('firmas', 'firma.png', ['lat' => 10, 'lon' => -68]);
  $T('las firmas no se sellan', $b3 === file_get_contents($dir . '/firma.png'));
} finally {
  q('DELETE FROM sesiones WHERE token_hash=?', [hash('sha256', $tok)]); q("DELETE FROM docs WHERE path LIKE ?", ['%' . $X . '%']); q("DELETE FROM ajustes WHERE clave LIKE 'geo:10.18%'");
  proc_terminate($pm); proc_terminate($ps); @array_map('unlink', glob($dir . '/*')); @rmdir($dir);
}
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
