<?php
/* 1.9.4: el teléfono del custodio o chofer solo envía GPS y SMS con un servicio en curso. Al recibir un punto, el servidor
   responde «X-RCC-Detener: 1» si la persona ya no tiene servicios activos; la app de Android apaga entonces el GPS y los SMS.
   Uso: php pruebas/v194_gps_detener.php <srv> (servidor de pruebas en http://localhost:8095) */
chdir($argv[1]); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/gps.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$eid = 'esc_p194'; $clave = 'clave-prueba-194'; $imei = gps_app_equipo($eid, false, 'Custodio 194', hash('sha256', 'gps:' . $clave));
$punto = function () use ($imei, $clave) {
    $ch = curl_init('http://localhost:8095/api/index.php?r=gps&id=' . rawurlencode($imei)); $h = '';
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode(['imei' => $imei, 'clave' => $clave, 'lat' => 10.48 + mt_rand(0, 999) / 1e5, 'lon' => -66.9, 't' => time()]), CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADERFUNCTION => function ($c, $l) use (&$h) { $h .= $l; return strlen($l); }]);
    curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); return [$code, stripos($h, 'X-RCC-Detener: 1') !== false];
};
q("DELETE FROM docs WHERE path LIKE 'servicios/p194%'");
doc_put('servicios/p194a', ['numero' => 'P194', 'estado' => 'ruta', 'escolta' => ['escId' => $eid, 'nombre' => 'Custodio 194']], 'test');
[$c, $det] = $punto(); $T('con un servicio en ruta, el punto se acepta (' . $c . ') y no se pide detener', $c === 200 && !$det);
$T('gps_persona_activa: activo con servicio en ruta', gps_persona_activa($imei) === true);
doc_put('servicios/p194a', ['numero' => 'P194', 'estado' => 'entregado', 'escolta' => ['escId' => $eid]], 'test');
usleep(300000); [$c, $det] = $punto(); $T('servicio entregado → el servidor pide detener el GPS y los SMS', $c === 200 && $det);
doc_put('servicios/p194b', ['numero' => 'P194B', 'estado' => 'programado', 'escolta' => ['escId' => $eid]], 'test');
$T('un servicio solo programado (sin salir) no cuenta como activo', gps_persona_activa($imei) === false);
doc_put('servicios/p194c', ['numero' => 'P194C', 'estado' => 'ruta', 'escolta' => ['escId' => 'otro']], 'test');
$T('el servicio en ruta de otra persona no cuenta', gps_persona_activa($imei) === false);
$T('equipo sin dueño conocido (GPS de un camión): nunca se corta', gps_persona_activa('equipo-camion-x') === true);
q("DELETE FROM docs WHERE path LIKE 'servicios/p194%'"); q('DELETE FROM gps_dispositivos WHERE imei=?', [$imei]);
echo "\n$ok/$n\n";
