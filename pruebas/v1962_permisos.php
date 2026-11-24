<?php
/* 1.9.62: permisos por operador en el servidor: sin «crearSrv» no crea servicios; sin «eliminar» no borra; sin «registros» no cambia
   custodios/choferes/camiones; sin «flota» no registra mantenimiento; sin «aprobar» no cambia la revisión de un reporte (ni por Telegram).
   Lo que no está marcado se permite, y el coordinador puede todo. El operador no puede darse permisos. Uso: php pruebas/v1962_permisos.php <srv> */
chdir($argv[1]); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/tg_sala.php'; require_once 'lib/tg_reporte.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$o = fn($a) => json_decode(json_encode($a)); $X = 'p' . getmypid();
$sin = ['rol' => 'operador', 'id' => 'op' . $X, 'perfil' => ['rol' => 'operador', 'permisos' => ['crearSrv' => false, 'eliminar' => false, 'aprobar' => false, 'registros' => false, 'flota' => false]]];
$con = ['rol' => 'operador', 'id' => 'oq' . $X, 'perfil' => ['rol' => 'operador']]; $adm = ['rol' => 'admin', 'id' => 'ad', 'perfil' => ['rol' => 'admin', 'permisos' => ['eliminar' => false]]];
$S = $o(['numero' => 'G', 'estado' => 'ruta']);
try {
  $T('operador sin permisos marcados (por defecto) puede todo', puede_escribir($con, 'servicios/s1', null, $S) && puede_escribir($con, 'servicios/s1', $S, null) && puede_escribir($con, 'camiones/c1', null, $o(['placa' => 'A'])));
  $T('sin «crear y editar servicios» no crea servicios', !puede_escribir($sin, 'servicios/s1', null, $S));
  $T('…pero sí actualiza los que ya existen (reportes, ubicación)', puede_escribir($sin, 'servicios/s1', $S, $o(['numero' => 'G', 'estado' => 'detenido'])));
  $T('sin «eliminar» no borra servicios ni registros', !puede_escribir($sin, 'servicios/s1', $S, null) && !puede_escribir($sin, 'camiones/c1', $o(['placa' => 'A']), null));
  $T('sin «registros» no crea ni cambia custodios, choferes ni camiones', !puede_escribir($sin, 'escoltas/e1', null, $o(['nombre' => 'X'])) && !puede_escribir($sin, 'camiones/c1', $o(['placa' => 'A']), $o(['placa' => 'B'])));
  $T('sin «flota» no registra mantenimiento ni gastos', !puede_escribir($sin, 'camiones/c1/registros/r1', null, $o(['tipo' => 'gasto'])) && puede_escribir($con, 'camiones/c1/registros/r1', null, $o(['tipo' => 'gasto'])));
  $P = $o(['rev' => 'pendiente', 'ubicacion' => 'X']);
  $T('sin «aprobar» no cambia la revisión de un reporte del custodio', !puede_escribir($sin, 'propuestas/u1/items/i1', $P, $o(['rev' => 'aprobado', 'ubicacion' => 'X'])) && puede_escribir($con, 'propuestas/u1/items/i1', $P, $o(['rev' => 'aprobado', 'ubicacion' => 'X'])));
  $T('el coordinador puede todo aunque tenga permisos guardados', puede_escribir($adm, 'servicios/s1', $S, null));
  $pf = $o(['rol' => 'operador', 'nombre' => 'Op', 'permisos' => ['eliminar' => false]]); $nv = $o(['rol' => 'operador', 'nombre' => 'Op', 'permisos' => ['eliminar' => true]]);
  $r = proteger_perfil($sin, 'perfiles/op' . $X, $pf, $nv);
  $T('el operador no puede darse permisos desde su perfil', $r->permisos->eliminar === false);
  doc_put('perfiles/op' . $X, ['rol' => 'operador', 'nombre' => 'Op', 'permisos' => ['aprobar' => false]], 't');
  [$a, $m] = tgs_aprobar('propuestas/x/items/y', ['servicioId' => 'nada'], ['uid' => 'op' . $X, 'nombre' => 'Op']);
  $T('Telegram: sin «aprobar» no aprueba (' . $m . ')', $a === false && strpos($m, 'permiso') !== false);
} catch (Throwable $e) { $T('error: ' . $e->getMessage() . ' ' . $e->getFile() . ':' . $e->getLine(), false); }
finally { doc_put('perfiles/op' . $X, null, 't'); echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1); }
