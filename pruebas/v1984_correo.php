<?php
/* 1.9.84: correo del reporte y del cumplido. El reenvío va dentro del bloque de la novedad (mismo color, sin tarjeta blanca detrás);
   la firma y la foto de la entrega al mismo ancho que el botón; «Reportó» siempre (antes se ocultaba si el nombre ya salía en «GPS de …»);
   «Nombre (Telegram)» es la misma persona en «Sala de control a cargo»; fotos y firma con CORP cross-origin para el correo web.
   Uso: php pruebas/v1984_correo.php <srv> */
$srv = realpath($argv[1]); chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/correo_reporte.php'; require_once 'lib/correo.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
try {
  $s = ['numero' => 'P-1984', 'cliente' => 'C', 'origen' => 'A', 'destino' => 'B', 'placa' => 'X', 'estado' => 'ruta']; $tx = tx_ini(); doc_put('servicios/p1984', $s, 'prueba'); if ($tx) tx_ok();
  $GLOBALS['CREP_TPL_FORZADO'] = 'A';
  $h = crep_armar('p1984', $s, ['t' => gmdate('c'), 'ubicacion' => 'Peaje', 'novedadTipo' => 'Congestión vehicular', 'estado' => 'detenido', 'porNombre' => 'Erick Baez'], ['att' => [], 'reenvio' => 'Erick Baez'])['htmlBody'];
  $T('reenvío dentro del bloque de la novedad, con su color (precaución) y sin tarjeta propia', preg_match('#background(-color)?:\#fdf0d6"><tr><td[^>]*><div[^>]*color:\#8a5a00[^>]*>REENVÍO · Erick Baez</div><div[^>]*>NOVEDAD PRECAUCIÓN#u', $h) === 1 && substr_count($h, 'REENVÍO') === 1);
  $T('el bloque de la novedad ya no va dentro de una tarjeta blanca', preg_match('#background:\#ffffff;border-radius:14px;"><tr><td class="pd" style="padding:0">#', $h) === 0);
  $h2 = crep_armar('p1984', $s, ['t' => gmdate('c'), 'ubicacion' => 'Vía', 'novedadTipo' => 'Sin novedad', 'estado' => 'ruta', 'porNombre' => 'Ana'], ['att' => [], 'reenvio' => 'Ana'])['htmlBody'];
  $T('«Sin novedad»: el reenvío va dentro del bloque verde, una sola vez', preg_match('#background(-color)?:\#e3f3ea"><tr><td[^>]*><div[^>]*color:\#1f7a4d[^>]*>REENVÍO · Ana</div>#u', $h2) === 1 && substr_count($h2, 'REENVÍO') === 1);
  $T('sin bloque de novedad (inicio de ruta reenviado), el reenvío va solo en un bloque azul', strpos(ct_novedad(['tipo' => 'ini', 'nivel' => 'ok', 'novTxt' => '', 'reenvio' => 'Ana'], true), 'border-left:6px solid #1d5fa8') !== false);
  $T('«Reportó» siempre, aunque el nombre ya salga en «GPS de …»', crep_fuente(['fuenteGps' => 1, 'gpsQuien' => 'Custodio Erick Baez', 'porNombre' => 'Erick Baez']) === 'GPS de Custodio Erick Baez · Reportó: Erick Baez');
  $T('sala a cargo: «Nombre (Telegram)» es la misma persona; se muestra con su rol si se conoce', crep_sala_nombres([['porNombre' => 'Erick Baez'], ['fuente' => 'escolta', 'aprobadoNombre' => 'Erick Baez (Telegram)'], ['fuente' => 'escolta', 'aprobadoNombre' => 'Erick Baez (Coordinador)']]) === ['Erick Baez (Coordinador)'] && crep_sala_nombres([['fuente' => 'escolta', 'aprobadoNombre' => 'Ana (Telegram)']]) === ['Ana']);
  $pl = file_get_contents('lib/correo_plantillas.php');
  $T('cumplido: firma y foto al ancho completo (como el botón «Descargar cumplido»)', strpos($pl, 'width="520" alt="Firma de quien recibe" style="display:block;width:100%;box-sizing:border-box;max-width:100%') !== false && strpos($pl, 'alt="Foto de la entrega" style="display:block;width:100%;max-width:100%') !== false);
  $T('cumplido sin precintos dice «sin precinto» (antes «precintos sin precintos»)', strpos($pl, "stripos(\$prec, 'sin') === 0") !== false);
  $api = file_get_contents('api/index.php');
  $T('fotos y firma del correo se pueden ver desde el correo web (Cross-Origin-Resource-Policy: cross-origin)', substr_count($api, "header('Cross-Origin-Resource-Policy: cross-origin')") >= 4);
} catch (Throwable $x) { $T('error inesperado: ' . $x->getMessage(), false); }
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
