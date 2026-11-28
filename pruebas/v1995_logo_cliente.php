<?php
/* 1.9.95: el logo del cliente llega a la app del custodio en sus servicios (solo el id de la foto) y puede verlo; el de otros clientes no.
   Uso: php pruebas/v1995_logo_cliente.php <srv> */
chdir($argv[1]); require 'lib/auth.php'; require_once 'lib/docs.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$X = 'l' . getmypid();
try {
  doc_put('clientes/a' . $X, ['nombre' => 'Aceites del Valle ' . $X, 'foto' => 'logoa' . $X, 'correo' => 'privado@x.com'], 't');
  doc_put('clientes/b' . $X, ['nombre' => 'Otro Cliente ' . $X, 'foto' => 'logob' . $X], 't');
  doc_put('servicios/s' . $X, ['numero' => 'L-1', 'estado' => 'ruta', 'cliente' => 'aceites del valle ' . $X, 'escolta' => ['escId' => 'e' . $X]], 't');
  $L = clientes_logos();
  $T('mapa de logos por nombre normalizado', ($L[emp_norm('Aceites del Valle ' . $X)] ?? '') === 'logoa' . $X);
  $ctx = ['id' => 'u' . $X, 'rol' => 'escolta', 'perfil' => ['escoltaId' => 'e' . $X], 'esc_srv' => null];
  $suyos = array_keys(servicios_de_escolta($ctx)); $cli = array_map(fn($s) => emp_norm(doc_get('servicios/' . $s)['cliente'] ?? ''), $suyos);
  $T('el cliente de su servicio tiene logo', in_array(array_search('logoa' . $X, $L, true), $cli, true));
  $T('el logo de otro cliente no es de sus servicios', !in_array(array_search('logob' . $X, $L, true), $cli, true));
  $T('la ficha del cliente (correo) no es legible para el custodio', !puede_leer($ctx, 'clientes/a' . $X, doc_get('clientes/a' . $X)));
  $src = file_get_contents('api/index.php');
  $T('la sincronización del custodio agrega clienteLogo a sus servicios', strpos($src, "->clienteLogo = \$logosCli[\$cl]") !== false);
} catch (Throwable $e) { $T('error: ' . $e->getMessage(), false); }
finally { foreach (['clientes/a' . $X, 'clientes/b' . $X, 'servicios/s' . $X] as $p) doc_put($p, null, 't'); echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1); }
