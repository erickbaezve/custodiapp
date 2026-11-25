<?php
/* 1.9.74: diseños iguales a la propuesta aprobada y pedidos del dueño.
   - Cumplido (A, B y C): chofer y custodios con documento y vehículo DESPUÉS de los datos del cliente y ANTES del mapa (con él cobran),
     aunque la empresa oculte las cédulas en los demás correos; la clásica no cambia.
   - Equipo del servicio en 2 columnas en PC (3 personas: 2 + 1) y la guía con código de barras arriba a la derecha (A).
   - Novedad A: llegada estimada, avance y tabla de reportes; cumplido: km planificados y recorridos, botón «Descargar cumplido (PDF)».
   - «Ver ejemplo» y «Enviar un correo de prueba» (solo coordinador) sin tocar la base de datos.
   - Link público: llegada estimada, avance, km, quién recibió y lugar; sin teléfonos ni cédulas del equipo; modo ejemplo y vista para imprimir.
   Uso: php pruebas/v1974_documentos.php <srv> */
$srv = realpath($argv[1]); chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$sid = 'doc74' . getmypid(); $tk = bin2hex(random_bytes(12)); $ahora = time(); $iso = fn($h) => gmdate('c', $ahora - (int) ($h * 3600)); $cfg0 = doc_get('config/general'); $sv = null;
$uno = sys_get_temp_dir() . '/rcc_d74_' . getmypid() . '.php';
file_put_contents($uno, '<?php chdir(' . var_export($srv, true) . '); require "lib/auth.php"; require_once "lib/docs.php"; require_once "lib/correo_reporte.php"; $r = json_decode($argv[2], true); $x = crep_armar($argv[1], doc_get("servicios/" . $argv[1]), $r, ["IM" => ["tk" => ' . var_export($tk, true) . ', "mapa" => "https://x.test/mapa.png", "qr" => "", "firma" => "", "foto" => ""], "att" => []]); echo $x["htmlBody"];');
$armar = fn($r) => (string) shell_exec('php ' . escapeshellarg($uno) . ' ' . escapeshellarg($sid) . ' ' . escapeshellarg(json_encode($r)));
$marca = function ($docs, $extra = []) use ($cfg0) { $c = $cfg0 ?: []; $c['marca'] = array_merge((array) ($c['marca'] ?? []), ['nombre' => 'Empresa 74', 'razon' => 'Empresa 74 S.A.S.', 'rif' => '900.744.744-4', 'tel' => '+57 3007474747', 'docs' => $docs, 'docsOpc' => []], $extra); $tx = tx_ini(); doc_put('config/general', $c, 'prueba'); if ($tx) tx_ok(); };
do { $P = random_int(20000, 40000); $s0 = @fsockopen('127.0.0.1', $P); if ($s0) fclose($s0); } while ($s0);
try {
  $tx = tx_ini();
  doc_put('servicios/' . $sid, ['numero' => 'GUIA-74', 'cliente' => 'Cliente Setenta', 'origen' => 'Cali', 'destino' => 'Bogotá', 'origenCoords' => '3.45,-76.53', 'destExacto' => true, 'destCoords' => '4.71,-74.07', 'placa' => 'TRK744', 'precintos' => ['P-74'], 'estado' => 'ruta', 'inicioRuta' => $iso(10), 'coords' => '4.4,-75.0', 'tokenPublico' => $tk,
    'conductor' => ['nombre' => 'Chofer Setenta', 'cedula' => 'CC-1111', 'tel' => '+57 3001110001'], 'escolta' => ['nombre' => 'Custodio Uno', 'cedula' => 'CC-2222', 'tel' => '+57 3001110002', 'armado' => true, 'tipoVeh' => 'moto', 'vehiculo' => 'MOT22A'],
    'escolta2' => ['nombre' => 'Custodio Dos', 'cedula' => 'CC-3333', 'armado' => false]], 'prueba');
  foreach ([[10, 'Bodega Setenta', 'Inicio de ruta', '3.5,-76.5', 'ruta'], [5, 'Alto Setenta', 'Congestión vehicular', '', 'detenido']] as $k => $h)
    doc_put('servicios/' . $sid . '/reportes/r' . $k, ['t' => $iso($h[0]), 'ubicacion' => $h[1], 'novedadTipo' => $h[2], 'coords' => $h[3], 'estado' => $h[4]], 'prueba');
  if ($tx) tx_ok();
  $fin = ['t' => $iso(0), 'ubicacion' => 'Bodega Destino Setenta', 'coords' => '4.7,-74.07', 'novedadTipo' => 'Llegada a destino', 'estado' => 'entregado', 'recibeNombre' => 'Recibe Setenta'];
  $nov = ['t' => $iso(0), 'ubicacion' => 'Punto Setenta', 'coords' => '4.4,-75.0', 'fuenteGps' => 'gps', 'novedadTipo' => 'Sin novedad', 'estado' => 'ruta'];
  foreach (['A', 'B', 'C'] as $t) {
    $marca(['nov' => $t, 'cum' => $t], ['ocultar' => true]); $h = $armar($fin);
    $pE = strpos($h, 'CHOFER Y CUSTODIOS DEL SERVICIO'); $pM = strpos($h, 'https://x.test/mapa.png'); $pC = strpos($h, 'Cliente Setenta');
    $T("$t cumplido: chofer y custodios con documento y vehículo, después del cliente y antes del mapa", $pE !== false && $pM !== false && $pC !== false && $pC < $pE && $pE < $pM && strpos($h, 'CC-1111') !== false && strpos($h, 'CC-2222') !== false && strpos($h, 'MOT22A') !== false && strpos($h, 'TRK744') !== false);
    $T("$t cumplido: botón «Descargar cumplido (PDF)» al enlace para imprimir", strpos($h, 'Descargar cumplido (PDF)') !== false && strpos($h, 'imprimir=cumplido') !== false);
  }
  $marca(['nov' => 'clasico', 'cum' => 'clasico'], ['ocultar' => true]); $h = $armar($fin);
  $T('«Clásico» con cédulas ocultas: el cumplido de siempre sin documentos', strpos($h, 'CC-1111') === false && strpos($h, 'CHOFER Y CUSTODIOS DEL SERVICIO') === false);
  $marca(['nov' => 'A', 'cum' => 'A'], ['ocultar' => true]); $h = $armar($nov);
  $T('novedad A: las cédulas siguen ocultas en los correos de novedad', strpos($h, 'CC-1111') === false);
  $T('novedad A: equipo en 2 columnas (3 personas: 2 + 1) que se apilan en el celular', substr_count($h, 'class="cs eq"') === 3 && strpos($h, '.eq{padding:0!important}') !== false);
  $pB = strpos($h, 'GUIA-74'); $pT = strpos($h, 'Punto Setenta');
  $T('novedad A: la guía con código de barras arriba, en la cabecera a la derecha', $pB !== false && $pT !== false && $pB < $pT && preg_match('#<td class="cs"[^>]*align="right"[^>]*>.{0,9000}?GUIA-74#s', $h) === 1);
  $T('novedad A: llegada estimada, avance en % y tabla «Reportes del servicio» (hora, ubicación, novedad)', strpos($h, 'Llegada estimada') !== false && preg_match('/En ruta<span[^>]*> · \d+ %/', $h) === 1 && strpos($h, 'REPORTES DEL SERVICIO') !== false && strpos($h, '>HORA<') !== false);
  $T('novedad A: pie con los datos de la empresa en pares (ID fiscal, sala 24 h)', strpos($h, 'ID FISCAL') !== false && strpos($h, '900.744.744-4') !== false && strpos($h, 'SALA DE CONTROL 24 H') !== false);
  // ejemplos del panel
  require_once 'lib/docs_ejemplo.php'; $antes = (int) q1("SELECT COUNT(*) c FROM docs")['c'];
  $x1 = docs_ejemplo_correo('nov', 'B'); $x2 = docs_ejemplo_correo('cum', 'C'); $x3 = docs_ejemplo_correo('cum', 'clasico');
  $T('«Ver ejemplo»: arma el correo con la plantilla pedida (B, C y clásico) y datos de demostración', strpos($x1['html'], 'QUIÉN LLEVA SU CARGA') !== false && strpos($x2['html'], 'COMENTARIO') === false && strpos($x2['html'], 'GUÍA EJ-261124-001') !== false && strpos($x3['html'], 'CHOFER Y CUSTODIOS DEL SERVICIO') === false && strpos($x1['asunto'], '[Ejemplo]') === 0);
  $env = []; $nEnv = docs_prueba_enviar('prueba74@ejemplo.test', function ($para, $as, $tx, $ht) use (&$env) { $env[] = [$para, $as, strlen($ht)]; });
  $T('1.9.75 «Enviar un correo de prueba»: dos correos con el destinatario en una lista (antes: TypeError de array_map)', $nEnv === 2 && count($env) === 2 && $env[0][0] === ['prueba74@ejemplo.test'] && $env[1][2] > 1000);
  $s5 = ['inicioRuta' => gmdate('c', time() - 30 * 3600), 'origenCoords' => '7.83,-72.47', 'destExacto' => true, 'destCoords' => '7.81,-72.44', 'origen' => 'Villa', 'destino' => 'San Antonio'];
  $T('1.9.75 llegada estimada: sin posición y con la hora planificada ya vencida no se muestra una hora pasada', crep_eta_ts($s5) === null);
  $s5['coords'] = '7.82,-72.46'; $e5 = crep_eta_ts($s5);
  $T('1.9.75 llegada estimada: con la posición actual = ahora + lo que falta (en el futuro) y avance por km', $e5 !== null && $e5 > time() && $e5 < time() + 3600 && is_int(crep_avance($s5)));
  $T('«Ver ejemplo» no guarda nada en la base de datos', (int) q1("SELECT COUNT(*) c FROM docs")['c'] === $antes && !doc_get('servicios/ejemplo'));
  // API pública y endpoints
  $tx = tx_ini(); $s = doc_get('servicios/' . $sid); $s['estado'] = 'ruta'; doc_put('servicios/' . $sid, $s, 'prueba'); if ($tx) tx_ok();
  $sv = proc_open(['php', '-S', "127.0.0.1:$P", '-t', $srv], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pp);
  for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $P); $i++) usleep(100000);
  $d = json_decode((string) @file_get_contents("http://127.0.0.1:$P/api/index.php?r=seguimiento&t=$tk"), true) ?: [];
  $T('link público: llegada estimada, avance y km planificados', !empty($d['eta']) && is_int($d['avance'] ?? null) && ($d['kmPlan'] ?? 0) > 300 && array_key_exists('kmReal', $d));
  $js = json_encode($d); $T('link público: sin cédulas ni teléfonos del equipo', strpos($js, 'CC-1111') === false && strpos($js, 'CC-2222') === false && strpos($js, '3001110001') === false);
  $tx = tx_ini(); $s['estado'] = 'entregado'; $s['entregadoEn'] = $iso(0); $s['recibe'] = 'Recibe Setenta'; doc_put('servicios/' . $sid, $s, 'prueba'); doc_put('servicios/' . $sid . '/reportes/r9', $fin, 'prueba'); if ($tx) tx_ok();
  $d = json_decode((string) @file_get_contents("http://127.0.0.1:$P/api/index.php?r=seguimiento&t=$tk"), true) ?: [];
  $T('link público entregado: quién recibió y lugar de entrega, avance 100 % y sin llegada estimada', ($d['pod']['recibe'] ?? '') === 'Recibe Setenta' && ($d['pod']['lugar'] ?? '') === 'Bodega Destino Setenta' && ($d['avance'] ?? 0) === 100 && empty($d['eta']));
  $g = fn($q) => json_decode((string) @file_get_contents("http://127.0.0.1:$P/api/index.php?r=$q", false, stream_context_create(['http' => ['ignore_errors' => true]])), true) ?: [];
  $T('«docs_ejemplo» y «docs_prueba» piden sesión de coordinador', !empty($g('docs_ejemplo&tipo=nov&tpl=A')['error']) && !empty($g('docs_prueba')['error']));
  $pag = (string) @file_get_contents("http://127.0.0.1:$P/seguimiento.js");
  $T('la página pública tiene modo ejemplo, vista para imprimir y selector ES/EN/PT', strpos($pag, 'pubEjemplo') !== false && strpos($pag, 'imprimirHtml') !== false && strpos($pag, 'data-lang') !== false);
} catch (Throwable $e) { $T('error inesperado: ' . $e->getMessage(), false); }
finally {
  if ($sv) { proc_terminate($sv); proc_close($sv); } @unlink($uno);
  $tx = tx_ini(); if ($cfg0 !== null) doc_put('config/general', $cfg0, 'prueba'); foreach (['r0', 'r1', 'r9'] as $k) doc_put('servicios/' . $sid . '/reportes/' . $k, null, 'prueba'); doc_put('servicios/' . $sid, null, 'prueba'); if ($tx) tx_ok();
}
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
