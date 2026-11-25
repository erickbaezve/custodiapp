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
} catch (Throwable $x) { $T('error inesperado: ' . $x->getMessage(), false); }
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
