<?php
/* 1.9.61: portal del cliente (visitante): crea solicitudes suyas y de sus empresas, no las cambia ni ve las de otros; ve sus entregados
   de los últimos 120 días (para el cumplido) salvo que la empresa lo apague. Uso: php pruebas/v1961_portal.php <srv> */
chdir($argv[1]); require 'lib/auth.php'; require_once 'lib/docs.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$ctx = ['rol' => 'visitante', 'id' => 'vis1', 'uid' => 'vis1', 'perfil' => ['rol' => 'visitante', 'empresas' => ['Aceites del Valle']]];
$o = fn($a) => json_decode(json_encode($a));
$sol = ['uid' => 'vis1', 'cliente' => 'Aceites del Valle', 'origen' => 'Caracas', 'destino' => 'Valencia', 'estado' => 'pendiente'];
$cfg0 = doc_get('config/general') ?: [];
try {
  $T('el cliente crea una solicitud suya, pendiente y de su empresa', puede_escribir($ctx, 'solicitudes/a1', null, $o($sol)));
  $T('no puede crearla a nombre de otro usuario', !puede_escribir($ctx, 'solicitudes/a2', null, $o(array_merge($sol, ['uid' => 'otro']))));
  $T('no puede pedir para una empresa que no es suya', !puede_escribir($ctx, 'solicitudes/a3', null, $o(array_merge($sol, ['cliente' => 'Otra C.A.']))));
  $T('no puede crearla ya aceptada', !puede_escribir($ctx, 'solicitudes/a4', null, $o(array_merge($sol, ['estado' => 'aceptada']))));
  $T('no puede cambiar una solicitud después (la sala la acepta o rechaza)', !puede_escribir($ctx, 'solicitudes/a1', $o($sol), $o(array_merge($sol, ['estado' => 'aceptada']))));
  $T('lee sus solicitudes y no las de otros', puede_leer($ctx, 'solicitudes/a1', $sol) && !puede_leer($ctx, 'solicitudes/b1', array_merge($sol, ['uid' => 'otro'])));
  $ent = ['cliente' => 'Aceites del Valle', 'estado' => 'entregado', 'entregadoEn' => gmdate('c', time() - 10 * 86400)];
  $T('ve sus servicios entregados recientes (para descargar el cumplido)', puede_leer($ctx, 'servicios/e1', $ent));
  $T('no ve los entregados de hace más de 120 días', !puede_leer($ctx, 'servicios/e2', array_merge($ent, ['entregadoEn' => gmdate('c', time() - 200 * 86400)])));
  $T('no ve servicios de otras empresas', !puede_leer($ctx, 'servicios/e3', array_merge($ent, ['cliente' => 'Otra C.A.'])) && !puede_leer($ctx, 'servicios/e4', ['cliente' => 'Otra C.A.', 'estado' => 'ruta']));
  $ce = ['rol' => 'escolta', 'id' => 'x', 'perfil' => []]; $T('un custodio no puede crear solicitudes', !puede_escribir($ce, 'solicitudes/z', null, $o($sol)));
} catch (Throwable $e) { $T('error: ' . $e->getMessage() . ' ' . $e->getFile() . ':' . $e->getLine(), false); }
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
