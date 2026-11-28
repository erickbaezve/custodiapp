<?php
/* 1.9.94: el custodio o chofer pide cambios en su ficha y la sala los aprueba o rechaza.
   Uso: php pruebas/v1994_ficha_cambio.php <srv> */
chdir($argv[1]); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/ficha_cambio.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$X = 'f' . getmypid(); $E = 'e' . $X; $C = 'c' . $X; $U = 'u' . $X; $V = 'v' . $X;
$falla = function ($f) { try { $f(); return ''; } catch (DomainException $e) { return $e->getMessage(); } };
try {
  doc_put('escoltas/' . $E, ['nombre' => 'Ana Prueba', 'cedula' => '123456', 'tel' => '3001112233', 'vehiculo' => 'ABC12D', 'tipoVeh' => 'moto', 'armado' => false, 'verif' => ['correo'], 'licF' => 'foto1'], 't');
  doc_put('conductores/' . $C, ['nombre' => 'Beto Chofer', 'cedula' => '654321', 'tel' => '3009998877', 'licencia' => 'L-1'], 't');
  doc_put('servicios/s' . $X, ['numero' => 'FC-' . $X, 'estado' => 'ruta', 'escolta' => ['escId' => $E, 'nombre' => 'Ana Prueba', 'vehiculo' => 'ABC12D', 'tipoVeh' => 'moto', 'armado' => false]], 't');
  doc_put('invitaciones/i' . $X, ['rol' => 'escolta', 'escoltaId' => $E, 'tel' => '3001112233', 'correo' => ''], 't');
  $cE = ['id' => $U, 'rol' => 'escolta', 'perfil' => ['escoltaId' => $E], 'esc_srv' => null];
  $cC = ['id' => $V, 'rol' => 'escolta', 'perfil' => ['escoltaId' => $C, 'chofer' => true], 'esc_srv' => null];
  $cS = ['id' => 'adm' . $X, 'rol' => 'admin', 'perfil' => ['nombre' => 'Coordinadora'], 'esc_srv' => null];

  $m = ficha_mia($cE);
  $T('el custodio ve sus datos actuales (placa, tipo, armado)', $m['ok'] && $m['tipo'] === 'custodio' && $m['campos']['vehiculo'] === 'ABC12D' && $m['campos']['armado'] === false);
  $T('no ve campos internos (verificación de ingreso)', !isset($m['campos']['verif']) && !isset($m['campos']['nombre']));
  $mc = ficha_mia($cC);
  $T('el chofer ve los campos de chofer (licencia) y no los de vehículo', $mc['tipo'] === 'chofer' && $mc['campos']['licencia'] === 'L-1' && !isset($mc['campos']['vehiculo']));

  $T('sin cambios no se envía nada', $falla(fn() => ficha_solicitar($cE, ['campos' => ['vehiculo' => 'abc12d']])) === 'No hay cambios para enviar.');
  $T('una fecha mal escrita se rechaza', $falla(fn() => ficha_solicitar($cE, ['campos' => ['licVence' => '31/12/2027']])) !== '');
  $s = ficha_solicitar($cE, ['campos' => ['vehiculo' => 'xyz 98e', 'armado' => true, 'tipoVeh' => 'carro', 'nombre' => 'Otro', 'cedula' => '1', 'tel' => '3005556666', 'licVence' => '2027-12-31'], 'nota' => 'cambié de carro']);
  $T('la solicitud queda pendiente con solo los cambios reales', $s['estado'] === 'pendiente' && $s['cambios']['vehiculo']['despues'] === 'XYZ98E' && $s['cambios']['armado']['despues'] === true && count($s['cambios']) === 5);
  $T('nombre y documento no se pueden pedir', !isset($s['cambios']['nombre']) && !isset($s['cambios']['cedula']));
  $T('la ficha no cambia antes de aprobar', (doc_get('escoltas/' . $E)['vehiculo'] ?? '') === 'ABC12D');

  $T('el custodio lee su propia solicitud', puede_leer($cE, 'fichacambios/' . $U, doc_get('fichacambios/' . $U)));
  $T('el custodio no lee la de otro', !puede_leer($cE, 'fichacambios/' . $V, []));
  $T('el custodio no la escribe directo (no puede aprobarse solo)', !puede_escribir($cE, 'fichacambios/' . $U, null, ['estado' => 'aprobado']));
  $cO = ['id' => 'op' . $X, 'rol' => 'operador', 'perfil' => [], 'esc_srv' => null];
  $T('el operador tampoco la escribe directo (solo con r=ficha_resolver)', !puede_escribir($cO, 'fichacambios/' . $U, null, ['estado' => 'aprobado']));

  $T('rechazar sin motivo no se permite', $falla(fn() => ficha_resolver($cS, ['uid' => $U, 'aprobar' => false])) === 'Escriba el motivo del rechazo.');
  $r = ficha_resolver($cS, ['uid' => $U, 'aprobar' => true]);
  $f = doc_get('escoltas/' . $E);
  $T('al aprobar, la ficha toma los cambios', $r['estado'] === 'aprobado' && $f['vehiculo'] === 'XYZ98E' && $f['armado'] === true && $f['tipoVeh'] === 'carro' && $f['licVence'] === '2027-12-31');
  $T('nombre y documento siguen iguales', $f['nombre'] === 'Ana Prueba' && $f['cedula'] === '123456');
  $sv = doc_get('servicios/s' . $X);
  $T('el cambio llega a sus servicios (placa y armado)', ($sv['escolta']['vehiculo'] ?? '') === 'XYZ98E' && !empty($sv['escolta']['armado']));
  $T('el teléfono nuevo llega a su acceso', (doc_get('invitaciones/i' . $X)['tel'] ?? '') === '3005556666');
  $T('una solicitud resuelta no se vuelve a resolver', $falla(fn() => ficha_resolver($cS, ['uid' => $U, 'aprobar' => true])) === 'Esta solicitud ya fue resuelta.');

  ficha_solicitar($cC, ['campos' => ['licencia' => 'L-2', 'medVence' => '2026-12-01']]);
  $r2 = ficha_resolver($cS, ['uid' => $V, 'aprobar' => false, 'motivo' => 'foto borrosa']);
  $T('al rechazar, la ficha del chofer no cambia y queda el motivo', $r2['estado'] === 'rechazado' && $r2['motivo'] === 'foto borrosa' && doc_get('conductores/' . $C)['licencia'] === 'L-1');
  $T('sin ficha ligada no se puede pedir', $falla(fn() => ficha_solicitar(['id' => 'z', 'rol' => 'escolta', 'perfil' => []], ['campos' => ['tel' => '3001234567']])) !== '');
} catch (Throwable $e) { $T('error: ' . $e->getMessage() . ' @' . $e->getLine(), false); }
finally {
  foreach (['escoltas/' . $E, 'conductores/' . $C, 'servicios/s' . $X, 'invitaciones/i' . $X, 'fichacambios/' . $U, 'fichacambios/' . $V] as $p) try { doc_put($p, null, 't'); } catch (Throwable $e) {}
  echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
}
