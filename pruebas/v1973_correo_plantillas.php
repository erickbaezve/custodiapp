<?php
/* 1.9.73: plantillas A, B y C del correo del reporte y del cumplido (Marca → Diseño de documentos), y la clásica intacta.
   Arma correos reales con crep_armar() sobre un servicio de prueba y comprueba en cada plantilla: logo o iniciales, guía con código de
   barras, colores por gravedad, mapa de rutas con leyenda, enlace al mapa solo con coordenadas, equipo, paradas, cumplido (recibió,
   resumen de novedades) y pie con los datos de la empresa; y que las opciones del panel ocultan lo que se apaga.
   Uso: php pruebas/v1973_correo_plantillas.php <srv> */
$srv = realpath($argv[1]); chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$sid = 'tplprueba' . getmypid(); $ahora = time(); $iso = fn($h) => gmdate('c', $ahora - $h * 3600); $cfg0 = doc_get('config/general');
$uno = sys_get_temp_dir() . '/rcc_tpl_' . getmypid() . '.php';
file_put_contents($uno, '<?php chdir(' . var_export($srv, true) . '); require "lib/auth.php"; require_once "lib/docs.php"; require_once "lib/correo_reporte.php"; $r = json_decode($argv[2], true); $x = crep_armar($argv[1], doc_get("servicios/" . $argv[1]), $r, ["IM" => ["tk" => "tk1", "mapa" => "https://x.test/mapa.png", "qr" => "", "firma" => "https://x.test/firma.png", "foto" => "https://x.test/foto.png"], "att" => []]); echo $x["htmlBody"];');
$armar = fn($r) => (string) shell_exec('php ' . escapeshellarg($uno) . ' ' . escapeshellarg($sid) . ' ' . escapeshellarg(json_encode($r)));
$marca = function ($docs, $opc = []) use ($cfg0) { $c = $cfg0 ?: []; $c['marca'] = array_merge((array) ($c['marca'] ?? []), ['nombre' => 'Empresa Prueba', 'razon' => 'Empresa Prueba S.A.S.', 'rif' => '900.111.222-3', 'tel' => '+57 3001112233', 'docs' => $docs, 'docsOpc' => $opc]); $tx = tx_ini(); doc_put('config/general', $c, 'prueba'); if ($tx) tx_ok(); };
try {
  $tx = tx_ini();
  doc_put('servicios/' . $sid, ['numero' => 'GUIA-73', 'cliente' => 'Cliente Prueba', 'origen' => 'Cali', 'destino' => 'Bogotá', 'placa' => 'ABC123', 'precintos' => ['P-1'], 'estado' => 'ruta', 'inicioRuta' => $iso(10), 'tokenPublico' => 'tk1',
    'conductor' => ['nombre' => 'Chofer Prueba', 'tel' => '+57 3000000001'], 'escolta' => ['nombre' => 'Custodio Prueba', 'tel' => '+57 3000000002', 'armado' => true],
    'paradasP' => [['n' => 'Parada Uno', 'min' => '10']], 'paradasEst' => [['llego' => ($ahora - 5 * 3600) * 1000, 'salio' => ($ahora - 5 * 3600 + 1800) * 1000]]], 'prueba');
  doc_put('servicios/' . $sid . '/reportes/a', ['t' => $iso(10), 'ubicacion' => 'Bodega Salida', 'novedadTipo' => 'Inicio de ruta', 'coords' => '3.5,-76.5', 'estado' => 'ruta'], 'prueba');
  doc_put('servicios/' . $sid . '/reportes/b', ['t' => $iso(6), 'ubicacion' => 'Alto Manual', 'novedadTipo' => 'Congestión vehicular', 'coords' => '', 'estado' => 'detenido'], 'prueba');
  if ($tx) tx_ok();
  $crit = ['t' => $iso(0), 'ubicacion' => 'Km 12 Crítico', 'coords' => '4.6,-74.4', 'fuenteGps' => 'gps', 'gpsQuien' => 'Camión', 'novedadTipo' => 'Desvío de ruta no autorizado', 'novedad' => 'Detalle de la sala', 'estado' => 'novedad'];
  $sinGps = ['t' => $iso(0), 'ubicacion' => 'Lugar Sin GPS', 'coords' => '', 'novedadTipo' => 'Sin novedad', 'estado' => 'ruta'];
  $fin = ['t' => $iso(0), 'ubicacion' => 'Bodega Destino', 'coords' => '4.6,-74.1', 'novedadTipo' => 'Llegada a destino', 'estado' => 'entregado', 'recibeNombre' => 'Quien Recibe'];
  foreach (['A', 'B', 'C'] as $t) {
    $marca(['nov' => $t, 'cum' => $t]);
    $h = $armar($crit);
    $T("$t: logo o iniciales, nombre de la empresa y guía con código de barras", strpos($h, 'Empresa Prueba') !== false && strpos($h, '>EP<') !== false && strpos($h, 'GUIA-73') !== false && (substr_count($h, 'width:1px') + substr_count($h, 'width:2px') > 20 || strpos($h, 'r=barras&amp;c=GUIA-73') !== false)); /* 1.9.83: el código va como imagen a todo el ancho */
    $T("$t: novedad crítica en rojo y el historial con su color (precaución ámbar, inicio azul)", strpos($h, '#b3261e') !== false && strpos($h, 'Desvío de ruta no autorizado') !== false && strpos($h, '#8a5a00') !== false && strpos($h, '#1d5fa8') !== false);
    $T("$t: mapa de rutas con leyenda (planificada y recorrido real) y botón de seguimiento", strpos($h, 'https://x.test/mapa.png') !== false && strpos($h, 'Ruta planificada') !== false && stripos($h, 'Recorrido real') !== false && strpos($h, 'seguimiento.html?t=tk1') !== false);
    $T("$t: equipo, paradas y pie con los datos de la empresa y la baja", strpos($h, 'Chofer Prueba') !== false && strpos($h, 'Parada Uno') !== false && strpos($h, 'Empresa Prueba S.A.S.') !== false && strpos($h, 'r=baja') !== false);
    $g = $armar($sinGps); $soloSin = substr($g, 0, strpos($g, 'Alto Manual') ?: strlen($g));
    $T("$t: reporte sin GPS: «Escrita por la sala» y sin enlace al mapa de esa ubicación", strpos($g, 'Lugar Sin GPS') !== false && strpos($g, 'Escrita por la sala') !== false && strpos($soloSin, 'query=') === false);
    $f = $armar($fin);
    $T("$t: cumplido: entregado, quién recibió, firma y foto, resumen de novedades", strpos($f, 'Quien Recibe') !== false && strpos($f, 'firma.png') !== false && strpos($f, 'foto.png') !== false && strpos($f, 'Precaución') !== false && strpos($f, 'Críticas') !== false);
  }
  $marca(['nov' => 'A', 'cum' => 'A'], ['rutas' => false, 'equipo' => false, 'paradas' => false]); $h = $armar($crit);
  $T('opciones del panel: sin mapa de rutas, sin equipo y sin paradas', strpos($h, 'mapa.png') === false && strpos($h, 'Chofer Prueba') === false && strpos($h, 'Parada Uno') === false);
  $marca(['nov' => 'A', 'cum' => 'A'], ['tel' => false]); $h = $armar($crit);
  $T('opciones del panel: sin botones de contacto del equipo (el equipo sí aparece)', strpos($h, 'Chofer Prueba') !== false && strpos($h, 'wa.me/573000000001') === false && strpos($h, 'tel:+573000000001') === false);
  $marca(['nov' => 'clasico', 'cum' => 'clasico']); $h = $armar($crit);
  $T('«Clásico»: el correo de siempre, sin cambios', strpos($h, 'Preparado para') !== false && strpos($h, 'Datos del servicio') !== false);
  $marca([]); $h = $armar($crit);
  $T('sin elegir nada se usa la plantilla A', strpos($h, 'REPORTES DEL SERVICIO') !== false && strpos($h, 'Preparado para') === false);
} catch (Throwable $e) { $T('error inesperado: ' . $e->getMessage(), false); }
finally { $tx = tx_ini(); if ($cfg0 !== null) doc_put('config/general', $cfg0, 'prueba'); foreach (['a', 'b'] as $k) doc_put('servicios/' . $sid . '/reportes/' . $k, null, 'prueba'); doc_put('servicios/' . $sid, null, 'prueba'); if ($tx) tx_ok(); @unlink($uno); }
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
