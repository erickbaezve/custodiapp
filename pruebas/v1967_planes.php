<?php
/* 1.9.67: las funciones nuevas (1.9.51–1.9.66) están en el panel de licencias, repartidas por plan con su justificación,
   y se cumplen en el servidor y en la app cuando el plan no las incluye. Lo que la licencia no nombra sigue activo.
   Uso: php pruebas/v1967_planes.php <srv> [raíz del proyecto] */
$srv = $argv[1]; $R = $argv[2] ?? dirname(__DIR__);
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
require $R . '/licencias/lib.php';
$NUEVAS = ['manifiesto', 'escaner', 'navegacion', 'convoy', 'portal_cliente', 'geocercas', 'recorrido', 'flota', 'permisos', 'telemetria'];
$P = []; foreach (PLANES as $k => $L) $P[$k] = $L[0] === '*' ? array_keys(FUNCIONES) : $L;
$G = array_merge(...array_values(FUNCIONES_GRUPOS));
$T('las 10 funciones nuevas están en el panel', !array_diff($NUEVAS, array_keys(FUNCIONES)));
$T('toda función está en un solo grupo', count($G) === count(array_unique($G)) && !array_diff(array_keys(FUNCIONES), $G) && !array_diff($G, array_keys(FUNCIONES)));
$T('Básico: manifiesto y escáner', in_array('manifiesto', $P['Básico'], true) && in_array('escaner', $P['Básico'], true));
$T('Profesional: navegación, convoy y portal del cliente', !array_diff(['navegacion', 'convoy', 'portal_cliente'], $P['Profesional']) && !array_intersect(['navegacion', 'convoy', 'portal_cliente'], $P['Básico']));
$T('Empresarial: geocercas, recorrido, flota y permisos', !array_diff(['geocercas', 'recorrido', 'flota', 'permisos'], $P['Empresarial']) && !array_intersect(['geocercas', 'recorrido', 'flota', 'permisos'], $P['Profesional']));
$T('Total: telemetría (solo en Total)', in_array('telemetria', $P['Total'], true) && !in_array('telemetria', $P['Empresarial'], true));
$T('cada plan incluye el anterior y suma funciones', !array_diff($P['Básico'], $P['Profesional']) && !array_diff($P['Profesional'], $P['Empresarial']) && !array_diff($P['Empresarial'], $P['Total']) && count($P['Básico']) < count($P['Profesional']) && count($P['Profesional']) < count($P['Empresarial']) && count($P['Empresarial']) < count($P['Total']));
$T('cada plan tiene para quién es y por qué vale su precio', count(PLANES_INFO) === count(PLANES) && array_reduce(array_keys(PLANES), fn($a, $k) => $a && isset(PLANES_INFO[$k]) && strlen(PLANES_INFO[$k][0]) > 20 && strlen(PLANES_INFO[$k][1]) > 60, true));
$ix = file_get_contents($R . '/licencias/index.php');
$T('la tarjeta de cada plan muestra la justificación', strpos($ix, 'PLANES_INFO[$pl]') !== false && strpos($ix, '.pinf{') !== false);

// Servidor: licencia en caché con las funciones nuevas apagadas
putenv('RCC_LICENCIA_URL=http://127.0.0.1:1/no'); putenv('RCC_LICENCIA_CLAVE=PRUEB-AAAAA-BBBBB-CCCCC');
chdir($srv); require 'lib/auth.php'; require_once 'lib/licencia.php'; require_once 'lib/docs.php'; require_once 'lib/gps.php'; require_once 'lib/tg_sala.php';
$c0 = ajuste('licencia_cache', '');
$lic = function ($f) { ajuste_guardar('licencia_cache', json_encode(['estado' => 'activa', 'aviso' => '', 'funciones' => $f, '_t' => time() + 3600])); };
try {
  $op = ['rol' => 'operador', 'perfil' => ['permisos' => ['eliminar' => false]]];
  $lic([]);
  $T('con la función de permisos, al operador se le respeta lo que se le quitó', permiso_op($op, 'eliminar') === false);
  $T('sin nombrarla en la licencia (clientes de antes) sigue activa', licencia_funcion('permisos') && licencia_funcion('telemetria') && licencia_funcion('convoy'));
  $lic(array_fill_keys($NUEVAS, false));
  $T('sin la función de permisos, el operador tiene todos (como antes de 1.9.62)', permiso_op($op, 'eliminar') === true);
  $T('sin telemetría no hay alertas de telemetría', gps_telem_alertas('s1', ['frio' => 1], ['temp' => 99]) === []);
  $T('sin convoy no hay reportes de convoy para aprobar en Telegram', tgs_convoy_pend('g1') === []);
  $ex = file_get_contents($srv . '/api/extra.php');
  $T('el servidor rechaza aprobar convoy y la navegación si el plan no las tiene (402)', strpos($ex, "'aprobar_convoy' => ['convoy'") !== false && strpos($ex, "'nav_ruta' => ['navegacion'") !== false && strpos($ex, 'err($RCC_FN_RUTA[$r][1], 402)') !== false);
  $dc = file_get_contents($srv . '/lib/docs.php');
  $T('sin portal del cliente, el visitante no puede crear solicitudes', strpos($dc, "if (!rcc_lic_fn('portal_cliente')) return false;") !== false);
} finally { ajuste_guardar('licencia_cache', $c0); }

// App: cada función nueva se apaga con lic()
$a = file_get_contents($R . '/app/rastreo.html');
foreach (['navegacion' => 'function navAbrir(', 'escaner' => 'function escanear(', 'recorrido' => 'function reproAbrir(', 'geocercas' => 'function geoAlertas(', 'convoy' => 'function convoyDe(',
  'manifiesto' => 'function manForm(', 'flota' => 'function mantAbrir(', 'permisos' => 'function perm(', 'telemetria' => 'function telemChips('] as $f => $fn) {
  $i = strpos($a, $fn); $T("app: $f se apaga si el plan no la incluye", $i !== false && strpos(substr($a, $i, 260), 'lic("' . $f . '")') !== false);
}
$T('app: el portal del cliente y sus solicitudes dependen del plan', strpos($a, 'solicitudes:"portal_cliente",portal:"portal_cliente"') !== false && strpos($a, 'isVis()&&lic("portal_cliente")?portalBar()') !== false);
$T('app: VISTA_LIC ya no tiene un ícono SVG por error', !preg_match('/var VISTA_LIC=\{[^}]*<path/', $a));
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
