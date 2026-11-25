<?php
/* 1.9.83: el primer reporte del servicio solo es «Su carga salió» si de verdad salió. «En el punto de salida, esperando la carga»,
   cargando o programado llegan como reporte normal (sin «Vamos en camino», sin «Inicio de ruta»). También: quién reportó y la sala de control a cargo. Uso: php pruebas/v1983_correo_salida.php <srv> */
$srv = realpath($argv[1]); chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/almacen.php'; require_once 'lib/correo_reporte.php'; require_once 'lib/correo.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
try {
  $s = ['numero' => 'P-1983', 'cliente' => 'Cliente', 'origen' => 'Villa Del Rosario', 'destino' => 'San Antonio del Tachira', 'placa' => 'AA126BA', 'estado' => 'cargue'];
  $tx = tx_ini(); doc_put('servicios/p1983', $s, 'prueba'); if ($tx) tx_ok();
  $esp = ['t' => gmdate('c'), 'ubicacion' => 'A 1,8 km de Villa Del Rosario', 'novedadTipo' => 'En el punto de salida, esperando la carga', 'estado' => 'cargue', 'porNombre' => 'Custodio'];
  $mal = 0; foreach (['clasico', 'A', 'B', 'C', 'D', 'E'] as $t) { $GLOBALS['CREP_TPL_FORZADO'] = $t; $a = crep_armar('p1983', $s, $esp, ['att' => []]); $h = $a['htmlBody'] . ' ' . ($a['subject'] ?? '');
    if (stripos($h, 'salió de') !== false || strpos($h, 'Vamos en camino') !== false || strpos($h, 'INICIO DEL SERVICIO') !== false || strpos($h, 'Inicio del servicio') !== false) $mal++; }
  $T('«En el punto de salida, esperando la carga» como primer reporte: ninguna plantilla dice que la carga salió', $mal === 0);
  $T('cargando, recogiendo mercancía o programado tampoco son «salió»', crep_antes_salida(['estado' => 'detenido', 'novedadTipo' => 'Cargando en origen']) && crep_antes_salida(['estado' => 'programado']) && !crep_antes_salida(['estado' => 'ruta', 'novedadTipo' => 'Sin novedad']));
  $GLOBALS['CREP_TPL_FORZADO'] = 'A'; $ini = ['t' => gmdate('c'), 'ubicacion' => 'Villa Del Rosario', 'novedadTipo' => 'Inicio de ruta', 'estado' => 'ruta', 'porNombre' => 'Custodio'];
  $a = crep_armar('p1983', $s + ['estado' => 'ruta'], $ini, ['att' => []]);
  $T('«Inicio de ruta» sí avisa que la carga salió', strpos($a['htmlBody'], 'Su carga salió de') !== false);
  // quién reportó (nombre real del custodio, quién aprobó) y la sala de control a cargo, en los 6 diseños
  $tx = tx_ini(); doc_put('servicios/p1983/reportes/r1', ['t' => gmdate('c', time() - 3600), 'ubicacion' => 'A', 'novedadTipo' => 'Inicio de ruta', 'estado' => 'ruta', 'porNombre' => 'Luisa Operadora'], 'prueba'); if ($tx) tx_ok();
  $rc = ['t' => gmdate('c'), 'ubicacion' => 'Peaje', 'novedadTipo' => 'Sin novedad', 'estado' => 'ruta', 'porNombre' => 'Custodio', 'escoltaNombre' => 'Pedro Pérez', 'fuente' => 'escolta', 'aprobadoNombre' => 'Marta Ruiz (Coordinador)'];
  $mal = []; foreach (['clasico', 'A', 'B', 'C', 'D', 'E'] as $t) { $GLOBALS['CREP_TPL_FORZADO'] = $t; $h = crep_armar('p1983', $s + ['estado' => 'ruta'], $rc, ['att' => []])['htmlBody'];
    if (strpos($h, 'Pedro Pérez') === false || strpos($h, 'Marta Ruiz') === false || strpos($h, 'Luisa Operadora') === false || strpos($h, 'SALA DE CONTROL A CARGO') === false) $mal[] = $t; }
  $T('correo: nombre real del custodio, quién aprobó y «Sala de control a cargo» en los 6 diseños' . ($mal ? ' (falla: ' . implode(',', $mal) . ')' : ''), !$mal);
  $T('la sala a cargo no repite nombres ni pone «Custodio» o «Sala de control»', crep_sala_nombres([['porNombre' => 'Luisa'], ['porNombre' => 'Custodio', 'fuente' => 'escolta', 'aprobadoNombre' => 'Luisa (Operador)'], ['porNombre' => 'Sala de control']]) === ['Luisa (Operador)']);
  // equipo del servicio: sin el número (para eso están los botones) y los iconos con la versión en la dirección (los programas de correo guardan el icono viejo)
  $P = [['rol' => 'Chofer', 'p' => ['nombre' => 'Erick Baez', 'tel' => '+58 4141772006'], 'id' => '', 'col' => 'conductores'], ['rol' => 'Custodio 1', 'p' => ['nombre' => 'Billy Loaiza', 'tel' => '+57 3187928875', 'armado' => false, 'vehiculo' => 'SFZ01G'], 'id' => '', 'col' => 'escoltas']];
  $L = crep_personas_contacto($P);
  $T('equipo: el número de teléfono ya no se muestra como texto (quedan los botones)', strpos($L[0]['extra'], '4141772006') === false && strpos($L[1]['extra'], '3187928875') === false && $L[1]['extra'] === 'No armado · Moto SFZ01G' && $L[0]['tel'] === '584141772006');
  $M = ['personas' => $L, 'guia' => 'P-1983', 'placa' => 'AA126BA'];
  $h = ct_equipo($M, 'cuad');
  $T('equipo: botones de WhatsApp (wa.me) y llamar con su icono, sin el número escrito', strpos($h, 'https://wa.me/584141772006') !== false && strpos($h, 'icons/correo/wa-w.png') !== false && strpos($h, '>+58 4141772006<') === false && strpos($h, '4141772006</') === false);
  $co = file_get_contents('lib/correo.php');
  $T('al enviar, los iconos llevan ?v=<versión> (el de WhatsApp antes era una burbuja y los correos lo tenían guardado)', strpos($co, "icons/correo/[a-z]+-[wk]\\.png)\"#', '\$1?v=' . RCC_VERSION") !== false);
  $wa = imagecreatefrompng('icons/correo/wa-k.png'); $T('el icono de WhatsApp es el logo (círculo con el teléfono), no la burbuja cuadrada', $wa && (imagecolorat($wa, 24, 24) >> 24) > 60 && (imagecolorat($wa, 4, 4) >> 24) > 100);
  $T('link público: «quien» corto con el nombre real del custodio y quién aprobó; la API lo manda con la sala a cargo', crep_quien_corto(['fuente' => 'escolta', 'porNombre' => 'Custodio', 'escoltaNombre' => 'Pedro', 'aprobadoNombre' => 'Marta (Coordinador)']) === 'Reportó: Pedro · Aprobó: Marta (Coordinador)' && crep_quien_corto(['porNombre' => 'Luisa']) === 'Reportó: Luisa' && strpos(file_get_contents('api/index.php'), "'quien' => crep_quien_corto(\$d)") !== false && strpos(file_get_contents('api/index.php'), "'salaCargo' => crep_sala_nombres(") !== false);
  // código de barras a todo el ancho: imagen PNG nítida que se escala pareja (las celdas de tabla se deforman al estirarse)
  $png = crep_barras_png('ADV-261125-001'); $im = $png ? imagecreatefromstring($png) : null;
  $okZ = $im && imagesx($im) === 836 && imagesy($im) === 120; if ($okZ) for ($x = 0; $x < 40; $x++) { if ((imagecolorat($im, $x, 60) & 0xFF) < 200 || (imagecolorat($im, imagesx($im) - 1 - $x, 60) & 0xFF) < 200) $okZ = false; }
  $T('código de barras: PNG de 4 px por módulo con 10 módulos blancos a cada lado (zona de silencio)', $okZ && (imagecolorat($im, 40, 60) & 0xFF) < 50);
  $zb = trim((string) @shell_exec('command -v zbarimg')); if ($zb !== '') { $tmp = tempnam(sys_get_temp_dir(), 'bc'); $i2 = imagescale($im, 334 * 3); $c2 = imagecreatetruecolor(imagesx($i2) + 60, imagesy($i2) + 60); imagefill($c2, 0, 0, imagecolorallocate($c2, 255, 255, 255)); imagecopy($c2, $i2, 30, 30, 0, 0, imagesx($i2), imagesy($i2)); imagepng($c2, $tmp);
    $T('código de barras: escalado al ancho de un celular se lee con un lector (zbar)', trim((string) shell_exec('zbarimg -q --raw ' . escapeshellarg($tmp) . ' 2>/dev/null')) === 'ADV-261125-001'); @unlink($tmp); }
  $GLOBALS['CREP_TPL_FORZADO'] = 'A'; $h = crep_armar('p1983', $s + ['estado' => 'ruta'], $ini, ['att' => []])['htmlBody'];
  $T('correo: el código va como imagen a todo el ancho (width 100%, máx. 460 px) con dirección firmada', preg_match('#<img src="[^"]*api/index\.php\?r=barras&amp;c=P-1983&amp;f=[a-f0-9]{24}"[^>]*width:100%;max-width:460px#', $h) === 1);
  $api = file_get_contents('api/index.php'); $inl = []; $h2 = correo_incrustar($h, $inl);
  $T('la imagen del código va incrustada al enviar (cid) y el servidor solo la entrega con la firma', count(array_filter(array_keys($inl), fn($k) => strpos($k, 'barras') === 0)) === 1 && strpos($h2, 'cid:barras') !== false && strpos($api, "hash_equals(correo_foto_firma('barras:' . \$c)") !== false);
} catch (Throwable $x) { $T('error inesperado: ' . $x->getMessage(), false); }
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
