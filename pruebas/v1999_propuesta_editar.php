<?php
/* 1.9.99 (app 1.5.8): corregir un reporte pendiente. El custodio o chofer solo los suyos; la sala cualquiera, y también al aprobar.
   Uso: php pruebas/v1999_propuesta_editar.php <srv> */
chdir($argv[1]); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/propuesta.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$X = 'e' . getmypid(); $S = 's' . $X; $U = 'u' . $X;
$falla = function ($f) { try { $f(); return ''; } catch (DomainException $e) { return $e->getMessage(); } };
try {
  doc_put('servicios/' . $S, ['numero' => 'PE-' . $X, 'estado' => 'ruta', 'inicioRuta' => gmdate('c'), 'escolta' => ['escId' => 'e' . $X, 'nombre' => 'Ana']], 't');
  $P = 'propuestas/' . $U . '/items/a' . $X;
  doc_put($P, ['servicioId' => $S, 'numero' => 'PE-' . $X, 't' => gmdate('c'), 'ubicacion' => 'Peaje malo', 'estado' => 'ruta', 'novedadTipo' => 'Sin novedad', 'porId' => $U, 'porNombre' => 'Ana', 'rev' => 'pendiente'], 't');
  $cE = ['id' => $U, 'rol' => 'escolta', 'perfil' => ['nombre' => 'Ana']]; $cOtro = ['id' => 'otro' . $X, 'rol' => 'escolta', 'perfil' => []];
  $cA = ['id' => 'adm' . $X, 'rol' => 'admin', 'perfil' => ['nombre' => 'Coordinadora']]; $cV = ['id' => 'v' . $X, 'rol' => 'visitante', 'perfil' => []];
  $T('otro custodio no puede corregir el reporte ajeno', $falla(fn() => propuesta_editar($cOtro, ['path' => $P, 'cambios' => ['ubicacion' => 'x']])) === 'Sin permiso.');
  $T('el visitante no puede corregir', $falla(fn() => propuesta_editar($cV, ['path' => $P, 'cambios' => ['ubicacion' => 'x']])) === 'Sin permiso.');
  propuesta_editar($cE, ['path' => $P, 'cambios' => ['ubicacion' => 'Peaje La Parada', 'novedad' => 'Todo bien', 'porId' => 'hack']]);
  $d = doc_get($P);
  $T('el custodio corrige su reporte pendiente (solo campos permitidos)', $d['ubicacion'] === 'Peaje La Parada' && $d['novedad'] === 'Todo bien' && $d['porId'] === $U && !empty($d['editado']));
  propuesta_editar($cE, ['path' => $P, 'cambios' => ['fotos' => ['abcdef1234567890', 'mala!']]]);
  $T('al corregir se pueden agregar fotos (solo ids válidos)', (doc_get($P)['fotos'] ?? null) === ['abcdef1234567890']);
  $T('un estado inválido se rechaza', $falla(fn() => propuesta_editar($cE, ['path' => $P, 'cambios' => ['estado' => 'volando']])) === 'Estado no válido.');
  $T('coordenadas inválidas se rechazan', $falla(fn() => propuesta_editar($cE, ['path' => $P, 'cambios' => ['coords' => 'abc']])) === 'Coordenadas no válidas.');
  propuesta_resolver($cA, ['path' => $P, 'aprobar' => true, 'cambios' => ['novedadTipo' => 'Parada para comer', 'estado' => 'detenido']]);
  $d = doc_get($P); $s = doc_get('servicios/' . $S); $r = doc_get('servicios/' . $S . '/reportes/' . ($d['reporteId'] ?? 'x')) ?: [];
  $T('la sala corrige al aprobar y lo publicado lleva la corrección', $d['rev'] === 'aprobado' && ($r['novedadTipo'] ?? '') === 'Parada para comer' && ($s['estado'] ?? '') === 'detenido' && ($s['ubicacion'] ?? '') === 'Peaje La Parada');
  $T('ya aprobado, nadie lo puede corregir', $falla(fn() => propuesta_editar($cE, ['path' => $P, 'cambios' => ['ubicacion' => 'y']])) === 'Ese reporte ya fue revisado: no se puede cambiar.');
  $r2 = reporte_sala($cA, ['servicioId' => $S, 'ubicacion' => 'Km 5', 'estado' => 'ruta', 'novedadTipo' => 'Sin novedad', 'fotos' => ['abcdef1234567890', 'mala id!', 'x']]);
  $rp = doc_get('servicios/' . $S . '/reportes/' . ($r2['reporteId'] ?? '')) ?: [];
  $T('el reporte de la sala lleva solo las fotos con id válido', ($rp['fotos'] ?? null) === ['abcdef1234567890']);
  doc_put('servicios/' . $S, array_merge(doc_get('servicios/' . $S), ['estado' => 'ruta', 'paradasP' => [['n' => 'Peaje', 'nombre' => 'Peaje']], 'paradasEst' => []]), 't');
  reporte_sala($cA, ['servicioId' => $S, 'ubicacion' => 'Peaje', 'estado' => 'detenido', 'novedadTipo' => 'Parada autorizada (programada)', 'parada' => ['a' => 'llego', 'i' => 0, 'n' => 'Peaje']]);
  $e1 = (doc_get('servicios/' . $S)['paradasEst'][0] ?? []);
  reporte_sala($cA, ['servicioId' => $S, 'ubicacion' => 'Peaje', 'estado' => 'ruta', 'novedadTipo' => 'Reanuda la marcha tras parada', 'parada' => ['a' => 'salio', 'i' => 0, 'n' => 'Peaje']]);
  $e2 = (doc_get('servicios/' . $S)['paradasEst'][0] ?? []);
  $T('la sala marca la llegada y la salida de la parada', !empty($e1['llego']) && empty($e1['salio']) && !empty($e2['salio']));
  $S9 = 'c' . $X; doc_put('servicios/' . $S9, ['numero' => 'PC-' . $X, 'estado' => 'programado', 'origen' => 'Cúcuta'], 't');
  $T('cerrar exige motivo', $falla(fn() => servicio_cerrar($cA, ['servicioId' => $S9, 'tipo' => 'cancelado', 'motivo' => ''])) === 'Indique el motivo.');
  $T('el visitante no puede cerrar', $falla(fn() => servicio_cerrar($cV, ['servicioId' => $S9, 'tipo' => 'cancelado', 'motivo' => 'x'])) === 'Sin permiso.');
  $rc = servicio_cerrar($cA, ['servicioId' => $S9, 'tipo' => 'cancelado', 'motivo' => 'El cliente canceló la carga']);
  $s9 = doc_get('servicios/' . $S9); $r9 = doc_get('servicios/' . $S9 . '/reportes/' . ($rc['reporteId'] ?? '')) ?: [];
  $T('cancelar: último reporte con el motivo y el servicio pasa al historial como cancelado', ($s9['estado'] ?? '') === 'entregado' && ($s9['cierre'] ?? '') === 'cancelado' && ($r9['novedadTipo'] ?? '') === 'Servicio cancelado' && ($r9['novedad'] ?? '') === 'El cliente canceló la carga');
  $T('un servicio cerrado no se vuelve a cerrar', $falla(fn() => servicio_cerrar($cA, ['servicioId' => $S9, 'tipo' => 'suspendido', 'motivo' => 'x'])) === 'El servicio ya está cerrado.');
} catch (Throwable $e) { $T('excepción: ' . $e->getMessage(), false); }
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
