<?php
// Prueba de carga (1.6.70): genera N servicios con R reportes cada uno en el servidor de PRUEBAS (nunca en producción).
// Uso: php pruebas/carga_generar.php <carpeta srv del servidor de pruebas> [N=3000] [R=10]
$srv = $argv[1] ?? ''; $N = (int) ($argv[2] ?? 3000); $R = (int) ($argv[3] ?? 10);
if (!is_file($srv . '/datos/sin_captcha.txt')) exit("Solo para el servidor de pruebas (falta datos/sin_captcha.txt).\n");
chdir($srv); require 'lib/auth.php';
$C = ['Caracas (Distrito Capital)', 'Valencia (Carabobo)', 'Maracay (Aragua)', 'Barquisimeto (Lara)', 'Maracaibo (Zulia)', 'Puerto La Cruz (Anzoátegui)'];
$t0 = microtime(true); db()->beginTransaction(); $rev = (int) q1('SELECT rev FROM contador WHERE id=1')['rev'];
$ins = db()->prepare('INSERT INTO docs (path, coll, data, rev, actualizado, eliminado, autor) VALUES (?,?,?,?,?,0,?)');
for ($i = 0; $i < $N; $i++) {
    $id = 'carga' . $i; $t = time() - random_int(0, 30 * 86400); $ini = gmdate('c', $t); $ent = $i % 10 ? gmdate('c', $t + 8 * 3600) : null;
    $s = ['numero' => 'C-' . str_pad((string) $i, 5, '0', STR_PAD_LEFT), 'cliente' => 'Cliente ' . ($i % 40), 'origen' => $C[$i % 6], 'destino' => $C[($i + 2) % 6], 'placa' => 'AB' . str_pad((string) ($i % 900), 3, '0', STR_PAD_LEFT) . 'CD',
        'carga' => 'Mercancía general', 'precintos' => ['P-' . $i], 'estado' => $ent ? 'entregado' : 'ruta', 'inicioRuta' => $ini, 'entregadoEn' => $ent, 'frecuencia' => 30, 'ubicacion' => 'Peaje de prueba', 'actualizado' => $ent ?: $ini,
        'conductor' => ['nombre' => 'Chofer ' . ($i % 60), 'cedula' => 'V-' . (10000000 + $i), 'tel' => '0414-' . (1000000 + $i)], 'escolta' => ['nombre' => 'Custodio ' . ($i % 50), 'cedula' => 'V-' . (20000000 + $i), 'tel' => '0424-' . (2000000 + $i), 'vehiculo' => 'MOT' . ($i % 99)],
        'correos' => [['correo' => 'logistica' . ($i % 40) . '@cliente.com', 'activo' => true]], 'creado' => $ini];
    $ins->execute(['servicios/' . $id, 'servicios', json_encode($s, JSON_UNESCAPED_UNICODE), ++$rev, $t * 1000, 'carga']);
    for ($j = 0; $j < $R; $j++) {
        $r = ['t' => gmdate('c', $t + $j * 1800), 'ubicacion' => 'Punto ' . $j . ' de la ruta', 'coords' => sprintf('%.5f,%.5f', 10 + $j / 100, -67 + $j / 100), 'estado' => 'ruta', 'novedadTipo' => $j ? 'Sin novedad' : 'Inicio de ruta', 'novedad' => '', 'porId' => 'x', 'porNombre' => 'Operador de prueba', 'fotos' => [], 'correo' => 'enviado'];
        $ins->execute(['servicios/' . $id . '/reportes/r' . $j, 'servicios/' . $id . '/reportes', json_encode($r, JSON_UNESCAPED_UNICODE), ++$rev, ($t + $j * 1800) * 1000, 'carga']);
    }
}
q('UPDATE contador SET rev=? WHERE id=1', [$rev]); db()->commit();
printf("Generados %d servicios y %d reportes en %.1f s\n", $N, $N * $R, microtime(true) - $t0);
