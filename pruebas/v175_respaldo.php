<?php
// 1.7.5 (auditoría externa §9): crear un respaldo cifrado, cambiar y borrar datos, restaurarlo y comprobar que todo vuelve. Solo en el servidor de PRUEBAS.
// Uso: php pruebas/v175_respaldo.php <carpeta srv del servidor de pruebas>
$srv = $argv[1] ?? ''; if (!is_file($srv . '/datos/sin_captcha.txt')) exit("Solo para el servidor de pruebas.\n");
chdir($srv); require 'lib/auth.php'; require 'lib/respaldo.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$cuenta = fn() => [(int) q1("SELECT COUNT(*) n FROM docs WHERE eliminado=0")['n'], (int) q1("SELECT COUNT(*) n FROM usuarios")['n'], (int) q1("SELECT COUNT(*) n FROM docs WHERE coll='servicios' AND eliminado=0")['n']];
$antes = $cuenta(); $guia = (doc_get('servicios/sM') ?: [])['numero'] ?? null;
$nombre = respaldo_crear('prueba'); $T('respaldo creado: ' . $nombre, respaldo_nombre_ok($nombre));
$bytes = file_get_contents(respaldo_dir() . '/' . $nombre);
$T('el archivo va cifrado (no se lee el contenido)', str_starts_with($bytes, 'RCCENC1') && !str_contains($bytes, 'servicios/'));
// daño: borrar servicios y cambiar uno
foreach (q("SELECT path FROM docs WHERE coll='servicios' LIMIT 50")->fetchAll() as $r) doc_put($r['path'], null, 'prueba');
if ($guia !== null) { $sv = doc_get('servicios/sM'); if ($sv) { $sv['numero'] = 'DAÑADO'; doc_put('servicios/sM', $sv, 'prueba'); } }
$dan = $cuenta(); $T('datos dañados antes de restaurar (servicios ' . $antes[2] . ' → ' . $dan[2] . ')', $dan[2] < $antes[2]);
$j = respaldo_leer_gz(respaldo_descifrar($bytes)); $T('el respaldo se descifra y se lee', is_array($j));
respaldo_restaurar($j, 'prueba');
$desp = $cuenta(); $T('restaurado: documentos ' . $antes[0] . '=' . $desp[0] . ', usuarios ' . $antes[1] . '=' . $desp[1] . ', servicios ' . $antes[2] . '=' . $desp[2], $desp === $antes);
if ($guia !== null) $T('el servicio cambiado volvió a su guía original', ((doc_get('servicios/sM') ?: [])['numero'] ?? '') === $guia);
$malo = $bytes; $malo[40] = chr(ord($malo[40]) ^ 1); $err = false; try { respaldo_descifrar($malo); } catch (Throwable $e) { $err = true; }
$T('un respaldo alterado se rechaza', $err || respaldo_descifrar($malo) === null || respaldo_descifrar($malo) === false);
@unlink(respaldo_dir() . '/' . $nombre);
echo "$ok/$n\n";
