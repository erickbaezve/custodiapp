<?php
/* 1.8.6: «Deshacer actualización». Simula una actualización (archivo cambiado + archivo nuevo + versión nueva) con los mismos pasos
   de actualizar_sistema_0 y luego la deshace. Uso: php pruebas/v186_deshacer.php <carpeta del servidor de pruebas>/srv */
chdir($argv[1]); require 'lib/auth.php'; require_once 'lib/licencia.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$base = getcwd(); $orig = file_get_contents('robots.txt'); $verAnt = RCC_VERSION;
foreach (glob('datos/versiones/codigo-*.zip') ?: [] as $x) unlink($x);
// paquete de «actualización»
$tmp = tempnam(sys_get_temp_dir(), 'upd'); $z = new ZipArchive(); $z->open($tmp, ZipArchive::OVERWRITE);
$z->addFromString('robots.txt', "User-agent: *\nDisallow: /cambiado\n"); $z->addFromString('lib/archivo_nuevo_prueba.php', "<?php // nuevo\n"); $z->addFromString('datos/no_tocar.txt', 'x'); $z->close();
$z->open($tmp); $punto = act_punto_crear($z, $base, $verAnt, '9.9.9');
$T('se crea el punto de regreso', $punto && is_file($punto));
$zp = new ZipArchive(); $zp->open($punto); $hayDatos = false; for ($k = 0; $k < $zp->numFiles; $k++) if (strpos($zp->getNameIndex($k), 'f/datos/') === 0) $hayDatos = true; $zp->close();
$T('el punto no guarda nada de datos/ (configuración, fotos, base)', !$hayDatos);
for ($i = 0; $i < $z->numFiles; $i++) { $nm = $z->getNameIndex($i); if (strpos($nm, 'datos/') === 0) continue; @mkdir(dirname($base . '/' . $nm), 0755, true); file_put_contents($base . '/' . $nm, $z->getFromIndex($i)); }
$z->close(); unlink($tmp); file_put_contents('lib/version.php', "<?php\nconst RCC_VERSION = '9.9.9';\n");
$T('la «actualización» quedó aplicada', strpos(file_get_contents('robots.txt'), 'cambiado') !== false && is_file('lib/archivo_nuevo_prueba.php'));
$i = act_punto_info(); $T('se informa la versión a la que se puede volver (' . ($i['anterior'] ?? '') . ')', ($i['anterior'] ?? '') === $verAnt && ($i['nueva'] ?? '') === '9.9.9' && $i['nuevos'] === ['lib/archivo_nuevo_prueba.php']);
$r = act_deshacer();
$T('deshacer repone el archivo cambiado', file_get_contents('robots.txt') === $orig);
$T('deshacer borra el archivo nuevo', !is_file('lib/archivo_nuevo_prueba.php'));
$T('deshacer vuelve a la versión anterior (' . $r['version'] . ')', $r['version'] === $verAnt && strpos(file_get_contents('lib/version.php'), "'" . $verAnt . "'") !== false);
$T('el punto se consume (no se deshace dos veces)', act_punto_info() === null);
$e = ''; try { act_deshacer(); } catch (Throwable $x) { $e = $x->getMessage(); } $T('sin punto, avisa que no hay nada que deshacer', strpos($e, 'No hay una actualización') === 0);
echo "$ok/$n\n"; exit($ok === $n ? 0 : 1);
