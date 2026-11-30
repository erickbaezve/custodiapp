<?php
/* 1.9.107 (pedidos del dueño): (1) los avisos de vía se corrigen o se quitan desde la web y la app; (2) en el correo, una foto sola va a todo
   el ancho (antes quedaba un hueco a la derecha). Uso: php pruebas/v19107_avisos_fotos.php <srv> */
chdir($argv[1]); $_SERVER['HTTP_HOST'] = '127.0.0.1:8095'; require 'lib/auth.php'; require_once 'lib/correo_reporte.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$g1 = crep_galeria(['https://x/a.jpg']);
$T('una foto sola: una celda a todo el ancho (sin celda vacía)', substr_count($g1, '<td') === 1 && strpos($g1, 'colspan="2"') !== false && strpos($g1, 'max-width:568px') !== false);
$g3 = crep_galeria(['https://x/a.jpg', 'https://x/b.jpg', 'https://x/c.jpg']);
$T('tres fotos: dos lado a lado y la tercera a todo el ancho', substr_count($g3, 'width="50%"') === 2 && substr_count($g3, 'colspan="2"') === 1);
$app = file_get_contents(__DIR__ . '/../servidor/app.js') ?: file_get_contents('app.js');
$T('web: botones Editar y Quitar en el aviso de vía', strpos($app, 'data-avedit') !== false && strpos($app, 'data-avdel') !== false);
$T('web: al corregir, el custodio recibe el aviso corregido por el chat', strpos($app, 'AVISO DE VÍA (corregido)') !== false);
$T('web: filtro de la trayectoria GPS por servicio de la persona', strpos($app, 'gp_srv') !== false && strpos($app, 'srvx') !== false);
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
