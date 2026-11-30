<?php
/* 1.9.96 (app 1.4.0): la sala aprueba o no envía desde la app un reporte por aprobar del custodio (mismo camino que Telegram).
   Uso: php pruebas/v1996_propuesta_app.php <srv> */
chdir($argv[1]); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/propuesta.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$X = 'p' . getmypid(); $S = 's' . $X; $U = 'u' . $X;
$falla = function ($f) { try { $f(); return ''; } catch (DomainException $e) { return $e->getMessage(); } };
try {
  doc_put('servicios/' . $S, ['numero' => 'PA-' . $X, 'estado' => 'cargue', 'escolta' => ['escId' => 'e' . $X, 'nombre' => 'Ana Prueba']], 't');
  $P1 = 'propuestas/' . $U . '/items/a' . $X; $P2 = 'propuestas/' . $U . '/items/b' . $X;
  doc_put($P1, ['servicioId' => $S, 'numero' => 'PA-' . $X, 't' => gmdate('c'), 'ubicacion' => 'Patio de carga', 'estado' => 'ruta', 'novedadTipo' => 'Inicio de ruta', 'porId' => $U, 'porNombre' => 'Ana Prueba', 'rev' => 'pendiente'], 't');
  doc_put($P2, ['servicioId' => $S, 'numero' => 'PA-' . $X, 't' => gmdate('c'), 'ubicacion' => 'Peaje', 'estado' => 'detenido', 'novedadTipo' => 'Parada para comer', 'porId' => $U, 'porNombre' => 'Ana Prueba', 'rev' => 'pendiente'], 't');
  $cA = ['id' => 'adm' . $X, 'rol' => 'admin', 'perfil' => ['nombre' => 'Coordinadora']];
  $cV = ['id' => 'vis' . $X, 'rol' => 'visitante', 'perfil' => []];
  $cO = ['id' => 'op' . $X, 'rol' => 'operador', 'perfil' => ['nombre' => 'Op', 'permisos' => ['aprobar' => false]]];
  doc_put('perfiles/op' . $X, ['rol' => 'operador', 'nombre' => 'Op', 'permisos' => ['aprobar' => false]], 't');

  $T('el visitante no puede aprobar', $falla(fn() => propuesta_resolver($cV, ['path' => $P1, 'aprobar' => true])) === 'Sin permiso.');
  $T('el operador sin permiso «aprobar» no puede', $falla(fn() => propuesta_resolver($cO, ['path' => $P1, 'aprobar' => true])) === 'No tiene permiso para aprobar reportes.');
  $T('una ruta que no es de un reporte se rechaza', $falla(fn() => propuesta_resolver($cA, ['path' => 'servicios/' . $S, 'aprobar' => true])) === 'Reporte no válido.');
  $T('un reporte que no existe se avisa', $falla(fn() => propuesta_resolver($cA, ['path' => 'propuestas/' . $U . '/items/nada', 'aprobar' => true])) === 'El reporte ya no existe.');

  $r = propuesta_resolver($cA, ['path' => $P1, 'aprobar' => true]);
  $d = doc_get($P1); $s = doc_get('servicios/' . $S);
  $T('al aprobar, el reporte queda aprobado y dice que fue desde la app', $r['rev'] === 'aprobado' && $d['rev'] === 'aprobado' && str_contains($d['revisadoNombre'] ?? '', '(app)'));
  $T('el reporte se copia al servicio (inicio de ruta, estado y ubicación)', !empty($d['reporteId']) && !empty(doc_get('servicios/' . $S . '/reportes/' . $d['reporteId'])) && ($s['estado'] ?? '') === 'ruta' && !empty($s['inicioRuta']) && ($s['ubicacion'] ?? '') === 'Patio de carga');
  $T('un reporte ya revisado no se vuelve a resolver', $falla(fn() => propuesta_resolver($cA, ['path' => $P1, 'aprobar' => true])) === 'Ese reporte ya fue revisado.');

  // doble toque en Telegram: mientras el primero se aprueba, el segundo no vuelve a publicar
  $P3 = 'propuestas/' . $U . '/items/c' . $X;
  doc_put($P3, ['servicioId' => $S, 'numero' => 'PA-' . $X, 't' => gmdate('c'), 'ubicacion' => 'Km 40', 'estado' => 'ruta', 'novedadTipo' => 'Sin novedad', 'porId' => $U, 'porNombre' => 'Ana Prueba', 'rev' => 'pendiente'], 't');
  $uT = ['uid' => 'adm' . $X, 'nombre' => 'Coordinadora'];
  tgs_reclamar($P3);
  [$okB, $mB] = tgs_aprobar($P3, doc_get($P3), $uT);
  $T('con el reporte ya reclamado, un segundo «Aprobar» no lo publica otra vez', !$okB && $mB === 'Ese reporte lo está revisando otra persona.' && (doc_get($P3)['rev'] ?? '') === 'pendiente');
  tgs_soltar($P3);
  [$ok1] = tgs_aprobar($P3, doc_get($P3), $uT); [$ok2, $m2] = tgs_aprobar($P3, doc_get($P3) ?: [], $uT);
  $T('aprobar dos veces seguidas publica una sola vez', $ok1 && !$ok2 && $m2 === 'Ese reporte ya fue revisado.');
  // reporte «para todo el convoy»: un solo aviso a la sala por Telegram, con la línea del convoy
  $C1 = 'propuestas/' . $U . '/items/k1' . $X; $C2 = 'propuestas/' . $U . '/items/k2' . $X;
  foreach ([[$C1, 'AB123CD'], [$C2, 'XY987ZW']] as [$pc, $pl]) doc_put($pc, ['servicioId' => $S, 'numero' => 'PA-' . $X, 'placa' => $pl, 't' => gmdate('c'), 'ubicacion' => 'Peaje', 'estado' => 'ruta', 'novedadTipo' => 'Sin novedad', 'porId' => $U, 'porNombre' => 'Ana', 'rev' => 'pendiente', 'convoyGrupo' => 'cv' . $X, 'convoy' => 'C1'], 't');
  if (function_exists('licencia_funcion') && !licencia_funcion('convoy')) { $T('convoy no incluido en la licencia de pruebas: se omite', true); }
  else {
    $T('convoy: solo el primero del grupo avisa a la sala', tgs_aviso_toca($C1, doc_get($C1)) && !tgs_aviso_toca($C2, doc_get($C2)));
    $T('convoy: el aviso dice cuántos camiones y sus placas', tgs_convoy_txt(doc_get($C1)) === '2 camiones · AB123CD, XY987ZW');
  }
  $T('un reporte sin convoy siempre avisa', tgs_aviso_toca($P3, ['rev' => 'pendiente']));
  // 1.9.98: novedad antes de iniciar aprobada: el servicio sigue en el itinerario
  $S2 = 's2' . $X; doc_put('servicios/' . $S2, ['numero' => 'PB-' . $X, 'estado' => 'programado'], 't');
  $P4 = 'propuestas/' . $U . '/items/d' . $X;
  doc_put($P4, ['servicioId' => $S2, 'numero' => 'PB-' . $X, 't' => gmdate('c'), 'ubicacion' => 'Patio', 'estado' => 'novedad', 'novedadTipo' => 'Vehículo varado antes de salir', 'porId' => $U, 'porNombre' => 'Ana', 'rev' => 'pendiente'], 't');
  propuesta_resolver($cA, ['path' => $P4, 'aprobar' => true]); $s2 = doc_get('servicios/' . $S2);
  $T('novedad antes de iniciar: el servicio sigue programado y sin inicio de ruta', ($s2['estado'] ?? '') === 'programado' && empty($s2['inicioRuta']) && ($s2['ultimaNovedad'] ?? '') !== '');
  $T('no enviar sin motivo no se permite', $falla(fn() => propuesta_resolver($cA, ['path' => $P2, 'aprobar' => false])) === 'Indique el motivo por el que no se envía.');
  $r2 = propuesta_resolver($cA, ['path' => $P2, 'aprobar' => false, 'motivo' => 'Foto borrosa']);
  $d2 = doc_get($P2);
  $T('no enviar deja el motivo para el custodio y no toca el servicio', $r2['rev'] === 'rechazado' && $d2['rev'] === 'rechazado' && $d2['motivo'] === 'Foto borrosa' && str_contains($d2['revisadoNombre'] ?? '', '(app)') && (doc_get('servicios/' . $S)['estado'] ?? '') === 'ruta');
  // 1.9.98: reporte de la sala desde la app (directo al cliente)
  $T('el visitante no reporta', $falla(fn() => reporte_sala($cV, ['servicioId' => $S, 'ubicacion' => 'X', 'novedadTipo' => 'Sin novedad'])) === 'Sin permiso.');
  $T('sin novedad no se publica', $falla(fn() => reporte_sala($cA, ['servicioId' => $S, 'ubicacion' => 'Km 80'])) === 'Seleccione la novedad.');
  $rs = reporte_sala($cA, ['servicioId' => $S, 'ubicacion' => 'Km 80', 'coords' => '7.8, -72.4', 'estado' => 'detenido', 'novedadTipo' => 'Congestión vehicular', 'novedad' => 'Cola de 2 km']);
  $sv = doc_get('servicios/' . $S); $rp = doc_get('servicios/' . $S . '/reportes/' . $rs['reporteId']);
  $T('el reporte de la sala queda publicado y actualiza el servicio', $rs['ok'] && ($rp['fuente'] ?? '') === 'app' && ($rp['coords'] ?? '') === '7.8,-72.4' && ($sv['estado'] ?? '') === 'detenido' && ($sv['ubicacion'] ?? '') === 'Km 80');
} catch (Throwable $e) { $T('error: ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine(), false); }
finally {
  foreach (['servicios/' . $S, 'servicios/s2' . $X, 'propuestas/' . $U . '/items/d' . $X, 'propuestas/' . $U . '/items/k1' . $X, 'propuestas/' . $U . '/items/k2' . $X, 'propuestas/' . $U . '/items/c' . $X, 'propuestas/' . $U . '/items/a' . $X, 'propuestas/' . $U . '/items/b' . $X, 'perfiles/op' . $X] as $k) try { doc_put($k, null, 't'); } catch (Throwable $e) {}
  echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
}
