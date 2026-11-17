<?php
/* 1.9.25: paradas programadas cumplidas con el GPS: a menos de 300 m se anota la llegada y a más de 500 m la salida; las paradas sin
   coordenadas o los servicios entregados no se tocan. Uso: php pruebas/v1925_paradas.php <srv> */
chdir($argv[1]); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/gps.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$sid = 'p1925' . getmypid();
$s = ['numero' => 'G', 'estado' => 'ruta', 'paradasP' => [['n' => 'Peaje La Victoria', 'coords' => '10.2270,-67.3330', 'hora' => '13:30', 'min' => 20], ['n' => 'Sin coordenadas', 'coords' => '']]];
db()->beginTransaction(); doc_put('servicios/' . $sid, $s, 'test');
$t0 = 1700000000000;
$s = gps_paradas($sid, $s, 10.2400, -67.3330, $t0);                 // ~1,4 km antes
$T('lejos de la parada no se anota nada', empty($s['paradasEst'][0]['llego']));
$s = gps_paradas($sid, $s, 10.2280, -67.3335, $t0 + 600000);        // ~120 m
$T('a menos de 300 m se anota la llegada', ($s['paradasEst'][0]['llego'] ?? 0) === $t0 + 600000);
$s = gps_paradas($sid, $s, 10.2275, -67.3332, $t0 + 900000);
$T('estando ahí, la llegada no se repite', ($s['paradasEst'][0]['llego'] ?? 0) === $t0 + 600000 && empty($s['paradasEst'][0]['salio']));
$s = gps_paradas($sid, $s, 10.2150, -67.3330, $t0 + 2400000);       // ~1,3 km después
$T('al alejarse más de 500 m se anota la salida (estuvo 30 min)', ($s['paradasEst'][0]['salio'] ?? 0) === $t0 + 2400000);
$T('se guarda en el servicio', (doc_get('servicios/' . $sid)['paradasEst'][0]['salio'] ?? 0) === $t0 + 2400000);
$T('la parada sin coordenadas no se marca', empty($s['paradasEst'][1]['llego']));
$s['estado'] = 'entregado'; $s2 = gps_paradas($sid, $s + ['paradasEst' => []], 10.2270, -67.3330, $t0 + 3e6);
$T('un servicio entregado no se toca', $s2 === $s + ['paradasEst' => []] || empty($s2['paradasEst'][0]));
$T('distancia correcta (1 grado de latitud ≈ 111 km)', abs(gps_dist_m(10, -67, 11, -67) - 111195) < 200);
db()->rollBack();
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
