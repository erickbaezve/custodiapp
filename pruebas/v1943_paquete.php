<?php
/* 1.9.43: candado contra instalar el paquete equivocado. El dueño publicó por error rastreo-licencias.zip como actualización del
   sistema y su sistema pasó a mostrar el ingreso del panel. Se prueba: el panel no deja publicar para los clientes un ZIP que no
   es del sistema (ni con otra versión); el sistema no instala un paquete del panel; los archivos del panel que quedaron en la
   carpeta del sistema se quitan sin tocar los del sistema. Uso: php pruebas/v1943_paquete.php <carpeta srv del servidor de pruebas> */
$SRV = $argv[1] ?? ''; $P = dirname(__DIR__); $ok = 0; $n = 0;
$T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK   ' : 'FALLA') . " $m\n"; };
chdir($SRV); require $SRV . '/lib/auth.php'; require_once $SRV . '/lib/licencia.php'; require_once $P . '/licencias/seguridad.php';
$tmp = sys_get_temp_dir() . '/rcc_paq_' . bin2hex(random_bytes(4)); mkdir($tmp);
$zip = function ($nombre, array $archivos) use ($tmp) { $f = "$tmp/$nombre"; $z = new ZipArchive(); $z->open($f, ZipArchive::CREATE | ZipArchive::OVERWRITE); foreach ($archivos as $k => $v) $z->addFromString($k, $v); $z->close(); return $f; };
$sis = $zip('rastreo-instalador.zip', ['.htaccess' => file_get_contents("$P/servidor/.htaccess"), 'index.html' => '<!doctype html>', 'api/index.php' => '<?php', 'lib/version.php' => "<?php\nconst RCC_VERSION = '1.9.43';\n", 'app.js' => '//']);
$pan = []; foreach (['.htaccess', 'index.php', 'api.php', 'lib.php', 'mp.php', 'pago.php', 'descargar.php', 'rcc-i18n.js', 'robots.txt'] as $f) $pan[$f] = file_get_contents("$P/licencias/$f");
$lic = $zip('rastreo-licencias.zip', $pan);
$otro = $zip('fotos.zip', ['a.jpg' => 'x']);
$tipo = function ($f) { $z = new ZipArchive(); $z->open($f); $t = act_zip_tipo($z); $z->close(); return $t; };
$T('el sistema reconoce su propio paquete', $tipo($sis) === 'sistema');
$T('y reconoce el del panel de licencias (no lo instala)', $tipo($lic) === 'licencias');
$T('un ZIP cualquiera tampoco es del sistema', $tipo($otro) === 'otro');
$e = lic_zip_tipo_sistema($lic, '1.9.43');
$T('el panel no deja publicar para los clientes el ZIP del panel, y dice cuál usar', str_contains($e, 'PANEL DE LICENCIAS') && str_contains($e, 'rastreo-instalador.zip'));
$T('ni un ZIP que no es del sistema', str_contains(lic_zip_tipo_sistema($otro, '1.9.43'), 'no es la actualización del sistema'));
$T('ni con una versión distinta a la del archivo', str_contains(lic_zip_tipo_sistema($sis, '1.9.44'), 'es la versión 1.9.43'));
$T('el paquete correcto sí se puede publicar', lic_zip_tipo_sistema($sis, '1.9.43') === '');
// el panel tampoco se actualiza con el paquete del sistema
$err = ''; try { lic_zip_leer($sis); } catch (Throwable $x) { $err = $x->getMessage(); }
$T('«Actualizar este panel» rechaza el paquete del sistema', str_contains($err, 'no es del panel'));
// limpieza: una carpeta del sistema con los archivos del panel encima
$d = "$tmp/sistema"; mkdir($d); file_put_contents("$d/index.html", '<!doctype html>'); file_put_contents("$d/manifest.webmanifest", '{}');
foreach (ACT_ARCHIVOS_PANEL as $f) if (is_file("$P/licencias/$f")) copy("$P/licencias/$f", "$d/$f");
$q = act_limpiar_panel($d);
$quedan = array_values(array_filter(ACT_ARCHIVOS_PANEL, fn($f) => is_file("$d/$f")));
$T('se quitan los archivos del panel que quedaron en la carpeta del sistema (' . count($q) . ')', count($q) >= 10 && !$quedan);
$T('los del sistema quedan intactos', is_file("$d/index.html") && is_file("$d/manifest.webmanifest"));
file_put_contents("$d/index.php", "<?php header('Location: index.html');");
$T('un index.php propio (que no es del panel) no se borra', act_limpiar_panel($d) === [] && is_file("$d/index.php"));
array_map('unlink', glob("$d/*")); rmdir($d);
// 1.9.45: al abrir el sistema (consulta «estado») se quitan solos, sin esperar al cron
copy("$P/licencias/index.php", "$SRV/index.php"); copy("$P/licencias/mp.php", "$SRV/mp.php"); ajuste_guardar('panel_limpio_t', '0');
$ctx = stream_context_create(['http' => ['timeout' => 15]]); @file_get_contents('http://localhost:8095/api/index.php?r=estado', false, $ctx);
$T('1.9.45: al abrir el sistema se quita el index.php del panel (y los demás archivos del panel)', !is_file("$SRV/index.php") && !is_file("$SRV/mp.php")); array_map('unlink', glob("$tmp/*")); rmdir($tmp);
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
