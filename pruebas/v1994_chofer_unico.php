<?php
/* 1.9.94: un chofer no maneja dos camiones a la vez; el custodio sí puede llevar dos. Uso: php pruebas/v1994_chofer_unico.php <srv> */
chdir($argv[1]); require 'lib/auth.php'; require_once 'lib/docs.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$X = 'u' . getmypid();
try {
  doc_put('servicios/a' . $X, ['numero' => 'CH-1', 'estado' => 'ruta', 'conductor' => ['conId' => 'c' . $X, 'nombre' => 'Luis', 'cedula' => '9876543'], 'escolta' => ['escId' => 'e' . $X, 'nombre' => 'Ana']], 't');
  $nuevo = ['numero' => 'CH-2', 'estado' => 'programado', 'conductor' => ['conId' => 'c' . $X, 'nombre' => 'Luis'], 'escolta' => ['escId' => 'e' . $X, 'nombre' => 'Ana']];
  $m = chofer_ocupado('servicios/b' . $X, null, $nuevo);
  $T('no se asigna al chofer que ya tiene un servicio sin entregar', strpos($m, 'CH-1') !== false && strpos($m, 'Luis') !== false);
  $T('por cédula también (chofer escrito a mano)', chofer_ocupado('servicios/b' . $X, null, ['estado' => 'programado', 'conductor' => ['nombre' => 'Luis', 'cedula' => '9.876.543']]) !== '');
  $T('como segundo chofer tampoco', chofer_ocupado('servicios/b' . $X, null, ['estado' => 'programado', 'conductor2' => ['conId' => 'c' . $X, 'nombre' => 'Luis']]) !== '');
  $T('el custodio sí puede llevar dos camiones', chofer_ocupado('servicios/b' . $X, null, ['estado' => 'programado', 'conductor' => ['conId' => 'otro' . $X, 'nombre' => 'Pedro'], 'escolta' => ['escId' => 'e' . $X]]) === '');
  $T('editar el mismo servicio (mismo chofer) no se bloquea', chofer_ocupado('servicios/a' . $X, doc_get('servicios/a' . $X), array_merge(doc_get('servicios/a' . $X), ['ubicacion' => 'Peaje'])) === '');
  $T('un servicio viejo que ya tenía al chofer no queda bloqueado al editarlo', chofer_ocupado('servicios/b' . $X, $nuevo, array_merge($nuevo, ['carga' => 'Café'])) === '');
  doc_put('servicios/a' . $X, array_merge(doc_get('servicios/a' . $X), ['estado' => 'entregado']), 't');
  $T('con el servicio anterior entregado, ya se puede asignar', chofer_ocupado('servicios/b' . $X, null, $nuevo) === '');
} catch (Throwable $e) { $T('error: ' . $e->getMessage(), false); }
finally { doc_put('servicios/a' . $X, null, 't'); echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1); }
