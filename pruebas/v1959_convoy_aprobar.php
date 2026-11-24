<?php
/* 1.9.59: la sala aprueba de una vez los reportes de un convoy (mismo convoyGrupo): en Telegram aparece «Aprobar todo el convoy (N)» y
   se aprueban y publican todos; los de otro convoy no se tocan. Uso: php pruebas/v1959_convoy_aprobar.php <srv> */
chdir($argv[1]); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/tg_sala.php'; require_once 'lib/tg_reporte.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$X = 'v' . getmypid(); $P = [];
try {
  foreach (['a', 'b', 'c'] as $k) doc_put('servicios/' . $k . $X, ['numero' => 'CV-' . $k . $X, 'estado' => 'ruta', 'inicioRuta' => gmdate('c'), 'cliente' => 'Cli', 'origen' => 'Caracas', 'destino' => 'Valencia', 'placa' => strtoupper($k) . 'A1', 'convoy' => 'Convoy ' . $X], 't');
  $it = fn($k, $g) => ['servicioId' => $k . $X, 'numero' => 'CV-' . $k . $X, 'placa' => strtoupper($k) . 'A1', 't' => gmdate('Y-m-d\TH:i:s.000\Z'), 'ubicacion' => 'Peaje Tazón', 'estado' => 'ruta', 'novedadTipo' => 'Sin novedad', 'porId' => 'u' . $X, 'porNombre' => 'Cust', 'rev' => 'pendiente', 'convoyGrupo' => $g];
  foreach ([['a', 'g1' . $X], ['b', 'g1' . $X], ['c', 'g2' . $X]] as $i => [$k, $g]) { $P[$k] = 'propuestas/u' . $X . '/items/i' . $i . $X; doc_put($P[$k], $it($k, $g), 't'); }
  $kb = json_encode(tgs_item_kb($P['a'], doc_get($P['a'])), JSON_UNESCAPED_UNICODE);
  $T('Telegram: el reporte de un convoy ofrece «Aprobar todo el convoy (2)»', strpos($kb, 'Aprobar todo el convoy (2)') !== false && strpos($kb, 'g:ac:') !== false);
  $T('un reporte solo (sin otros de su convoy) no lo ofrece', strpos(json_encode(tgs_item_kb($P['c'], doc_get($P['c'])), JSON_UNESCAPED_UNICODE), 'Aprobar todo el convoy') === false);
  [$k2, $e2] = tgs_aprobar_convoy('g1' . $X, ['uid' => 'op' . $X, 'nombre' => 'Operador'], '');
  $T('aprueba los 2 del convoy de una vez (' . $k2 . ')', $k2 === 2 && !$e2 && doc_get($P['a'])['rev'] === 'aprobado' && doc_get($P['b'])['rev'] === 'aprobado');
  $T('desde la app queda «Aprobado por Operador» (sin «(Telegram)»)', doc_get($P['a'])['revisadoNombre'] === 'Operador');
  $T('cada camión recibe su reporte publicado', (int) q1("SELECT COUNT(*) n FROM docs WHERE coll=? AND eliminado=0", ['servicios/a' . $X . '/reportes'])['n'] === 1 && (int) q1("SELECT COUNT(*) n FROM docs WHERE coll=? AND eliminado=0", ['servicios/b' . $X . '/reportes'])['n'] === 1);
  $T('el reporte de otro convoy sigue pendiente', doc_get($P['c'])['rev'] === 'pendiente');
} catch (Throwable $e) { $T('error: ' . $e->getMessage() . ' ' . $e->getFile() . ':' . $e->getLine(), false); }
finally { foreach ($P as $p) doc_put($p, null, 't'); foreach (['a', 'b', 'c'] as $k) { foreach (q("SELECT path FROM docs WHERE coll=?", ['servicios/' . $k . $X . '/reportes'])->fetchAll() as $r) doc_put($r['path'], null, 't'); doc_put('servicios/' . $k . $X, null, 't'); } echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1); }
