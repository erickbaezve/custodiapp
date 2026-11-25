<?php
/* 1.9.2: la sesión de custodios y choferes no caduca tampoco en el navegador (web app en Android, iPhone, Windows y Mac);
   la de operadores y coordinadores en el navegador sigue durando 30 días.
   1.9.68 (auditoría AUTH-02): «no caduca» pasó a ser una sesión larga con TOPE de 180 días (antes 10 años). Uso: php pruebas/v192_sesion_escolta.php <srv> */
chdir($argv[1]); require 'lib/auth.php'; ob_start(); register_shutdown_function(function () { echo ob_get_clean(); }); ini_set('display_errors', '0');
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$_SERVER['HTTP_USER_AGENT'] = 'prueba'; $_SERVER['REMOTE_ADDR'] = '127.0.0.1'; unset($_SERVER['HTTP_X_RCC_APP']);
$mk = function ($rol) { $id = 'p192' . $rol . bin2hex(random_bytes(3)); q('INSERT INTO usuarios (id, rol, usuario, clave_hash, nombre, creado) VALUES (?,?,?,?,?,?)', [$id, $rol, $id, '', 'Prueba ' . $rol, ahora_ms()]); return q1('SELECT * FROM usuarios WHERE id=?', [$id]); };
$dias = function ($u) { $s = q1('SELECT expira FROM sesiones WHERE usuario_id=? ORDER BY creado DESC LIMIT 1', [$u['id']]); return $s ? ((int) $s['expira'] - ahora_ms()) / 86400000 : 0; };
$e = $mk('escolta'); crear_sesion($e); $d = $dias($e);
$T('custodio/chofer en el navegador: sesión larga con tope de 180 días (' . round($d) . ' días)', $d > 170 && $d <= 180.01);
$o = $mk('operador'); crear_sesion($o); $d2 = $dias($o);
$T('operador en el navegador: sigue en ' . round($d2) . ' días', $d2 > 25 && $d2 < 40);
$_SERVER['HTTP_X_RCC_APP'] = '1'; $o2 = $mk('operador'); crear_sesion($o2); $d3 = $dias($o2);
$T('operador en la app instalada: sesión larga con tope de 180 días (' . round($d3) . ' días)', $d3 > 170 && $d3 <= 180.01);
q("DELETE FROM sesiones WHERE usuario_id LIKE 'p192%'"); q("DELETE FROM usuarios WHERE id LIKE 'p192%'");
echo "\n$ok/$n\n";
