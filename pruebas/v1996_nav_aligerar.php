<?php
/* 1.9.96: una ruta larga se aligera (máx. ~3000 puntos) sin perder el detalle de los primeros 30 km ni el inicio y el final.
   Uso: php pruebas/v1996_nav_aligerar.php <srv> */
chdir($argv[1]); require 'lib/auth.php'; require_once 'lib/navegar.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$P = []; for ($i = 0; $i < 20000; $i++) $P[] = [round(8.0 + $i * 0.0005, 5), -70.0]; // ~1100 km hacia el norte, un punto cada ~55 m
$A = nav_aligerar($P);
$T('una ruta de 20000 puntos queda en unos 3000 (' . count($A) . ')', count($A) <= 3600 && count($A) >= 1000);
$T('conserva el primer y el último punto', $A[0] === $P[0] && end($A) === end($P));
$cerca = array_filter($P, fn($p) => ($p[0] - 8.0) * 111000 <= 30000);
$T('los primeros 30 km quedan completos (' . count($cerca) . ' puntos)', count(array_intersect_key($A, array_keys($cerca))) >= 0 && count(array_filter($A, fn($p) => ($p[0] - 8.0) * 111000 <= 29900)) >= count($cerca) - 2);
$corta = array_slice($P, 0, 500);
$T('una ruta corta no cambia', nav_aligerar($corta) === $corta);
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
