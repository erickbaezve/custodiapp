<?php
/* 1.9.91: fotos más livianas. El sello (quién, lugar, hora) guardaba la foto al 85 % y pesaba ~35 % más que la que mandó el teléfono;
   ahora usa la calidad de Configuración («Calidad de las fotos nuevas»). Las fotos de la cola suben de a 3 a la vez.
   Uso: php pruebas/v1991_fotos_livianas.php <srv> */
chdir($argv[1]); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/lugar.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$foto = function ($w, $h, $q) { mt_srand(7); $im = imagecreatetruecolor($w, $h);
  for ($y = 0; $y < $h; $y += 3) for ($x = 0; $x < $w; $x += 3) { $v = (int) (120 + 60 * sin($x / 90) + 40 * cos($y / 60) + mt_rand(-30, 30)); imagefilledrectangle($im, $x, $y, $x + 2, $y + 2, imagecolorallocate($im, max(0, min(255, $v + 20)), max(0, min(255, $v)), max(0, min(255, $v - 30)))); }
  ob_start(); imagejpeg($im, null, $q); return ob_get_clean(); };
$d = ['quien' => 'Ana Pérez', 'rol' => 'Custodio', 'guia' => 'G-1', 'placa' => 'ABC123', 'lugar' => 'Peaje Norte', 'fecha' => gmdate('c'), 'evento' => 'Sin novedad', 'empresa' => 'Empresa'];
try {
  $T('calidad «media» por defecto: 1280 px al 72 %', foto_calidad() === [1280, 72]);
  $in = $foto(1280, 960, 72); $out = foto_sello($in, $d);
  $T('la foto sellada no pesa más que la del teléfono + 15 % (' . round(strlen($in) / 1024) . ' KB → ' . round(strlen($out) / 1024) . ' KB)', $out !== $in && strlen($out) <= strlen($in) * 1.15);
  $big = $foto(2400, 1800, 80); $o2 = foto_sello($big, $d); $im = imagecreatefromstring($o2);
  $T('una foto grande (de Telegram o de la web) queda en 1280 px como máximo (' . imagesx($im) . ' px)', max(imagesx($im), imagesy($im)) <= 1280);
  $src = file_get_contents('lib/lugar.php'); $api = file_get_contents('api/index.php');
  $T('el sello y la subida usan la misma tabla de calidad (alta 1600/80, media 1280/72, ahorro 1024/65)', strpos($src, "'ahorro' => [1024, 65]") !== false && strpos($src, 'imagejpeg($im, null, foto_calidad()[1])') !== false && strpos($api, '$Q = foto_calidad();') !== false && strpos($src, 'imagejpeg($im, null, 85)') === false);
  $off = file_get_contents('rcc-offline.js');
  $T('las fotos de la cola suben de a 3 a la vez', strpos($off, 'Promise.all([hilo(), hilo(), hilo()])') !== false && strpos($off, 'fotos.reduce(') === false);
} catch (Throwable $e) { $T('error inesperado: ' . $e->getMessage(), false); }
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
