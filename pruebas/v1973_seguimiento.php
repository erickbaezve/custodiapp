<?php
/* 1.9.73: link público nuevo (Marca → Diseño de documentos · Link público «Nuevo»).
   La API entrega la plantilla, el nivel y el origen de cada reporte, la ruta planificada, el recorrido real, el estado de cada parada y
   los datos de la empresa; sin teléfonos ni cédulas del equipo. La página (navegador real, móvil y PC) muestra el diseño nuevo en ruta
   y entregado, y la clásica sigue igual si se elige «Clásico». Uso: php pruebas/v1973_seguimiento.php <srv> */
$srv = realpath($argv[1]); chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$sid = 'pub' . getmypid(); $tk = bin2hex(random_bytes(12)); $ahora = time(); $iso = fn($h) => gmdate('c', $ahora - (int) ($h * 3600)); $cfg0 = doc_get('config/general'); $sv = null;
do { $P = random_int(20000, 40000); $s0 = @fsockopen('127.0.0.1', $P); if ($s0) fclose($s0); } while ($s0);
$marca = function ($pub) use ($cfg0) { $c = $cfg0 ?: []; $c['marca'] = array_merge((array) ($c['marca'] ?? []), ['nombre' => 'Empresa Pública', 'razon' => 'Empresa Pública S.A.S.', 'rif' => '900.555.666-7', 'direccion' => 'Calle 1', 'ciudad' => 'Bogotá', 'tel' => '+57 3001112233', 'web' => 'empresa.test', 'docs' => ['pub' => $pub]]); $tx = tx_ini(); doc_put('config/general', $c, 'prueba'); if ($tx) tx_ok(); };
$servicio = function ($fin) use ($sid, $tk, $iso, $ahora) { $tx = tx_ini();
  doc_put('servicios/' . $sid, ['numero' => 'PUB-73', 'cliente' => 'Cliente Público', 'origen' => 'Cali', 'destino' => 'Bogotá', 'origenCoords' => '3.45,-76.53', 'destExacto' => true, 'destCoords' => '4.63,-74.11', 'placa' => 'PUB123', 'precintos' => ['PP-1'], 'estado' => $fin ? 'entregado' : 'ruta', 'inicioRuta' => $iso(20), 'tokenPublico' => $tk,
    'conductor' => ['nombre' => 'Chofer Público', 'tel' => '+57 3009998877', 'cedula' => 'C-123'], 'escolta' => ['nombre' => 'Custodio Público', 'tel' => '+57 3005554433'], 'ubicacion' => 'Ubicación Actual Pública', 'coords' => '4.4,-74.8', 'actualizado' => $iso(0.2),
    'paradasP' => [['n' => 'Parada Pública', 'min' => '10', 'coords' => '4.0,-75.5']], 'paradasEst' => [['llego' => ($ahora - 10 * 3600) * 1000, 'salio' => ($ahora - 10 * 3600 + 1800) * 1000]]] + ($fin ? ['entregadoEn' => $iso(0.1), 'recibe' => 'Quien Recibe Público'] : []), 'prueba');
  foreach ([[20, 'Salida Pública', 'Inicio de ruta', '3.5,-76.5', 'ruta'], [12, 'Punto Precaución', 'Congestión vehicular', '', 'detenido'], [6, 'Punto Crítico', 'Desvío de ruta no autorizado', '4.2,-75.0', 'novedad'], [0.2, 'Ubicación Actual Pública', 'Sin novedad', '4.4,-74.8', 'ruta']] as $k => $h)
    doc_put('servicios/' . $sid . '/reportes/r' . $k, ['t' => $iso($h[0]), 'ubicacion' => $h[1], 'novedadTipo' => $h[2], 'coords' => $h[3], 'estado' => $h[4], 'fuenteGps' => $h[3] ? 'gps' : '', 'gpsQuien' => $h[3] ? 'Custodio' : ''], 'prueba');
  if ($tx) tx_ok(); };
$api = function () use (&$P, $tk) { return json_decode((string) @file_get_contents("http://127.0.0.1:$P/api/index.php?r=seguimiento&t=$tk"), true) ?: []; };
$nav = sys_get_temp_dir() . '/rcc_pub_' . getmypid() . '.js';
file_put_contents($nav, 'const {chromium}=require("playwright");(async()=>{const b=await chromium.launch();const o={};const errs=[];for(const w of [390,1280]){const p=await b.newPage({viewport:{width:w,height:900}});p.on("pageerror",e=>errs.push(e.message));await p.route(/openstreetmap/,r=>r.abort());await p.goto(process.argv[2]);await p.waitForTimeout(1200);
o[w]=await p.evaluate(()=>({nuevo:!!document.querySelector(".n-grid"),clasico:!!document.querySelector(".trk2"),mapa:!!document.querySelector("#pmN.leaflet-container"),etapas:document.querySelectorAll(".n-etapas li").length,reps:[...document.querySelectorAll(".n-rep")].map(x=>getComputedStyle(x).borderLeftColor),barras:!!document.querySelector(".n-barras svg"),pie:(document.querySelector(".n-pie")||{}).textContent||"",fin:!!document.querySelector(".n-fin"),estrellas:document.querySelectorAll(".star").length,cols:getComputedStyle(document.querySelector(".n-grid")||document.body).gridTemplateColumns.split(" ").length,texto:document.body.innerText}));await p.close()}o.errs=errs;console.log(JSON.stringify(o));await b.close()})();');
$ver = fn() => json_decode((string) shell_exec('node ' . escapeshellarg($nav) . ' ' . escapeshellarg("http://127.0.0.1:$P/seguimiento.html?t=$tk") . ' 2>&1'), true) ?: [];
try {
  $marca('A'); $servicio(false);
  $sv = proc_open(['php', '-S', "127.0.0.1:$P", '-t', $srv], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pp);
  for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $P); $i++) usleep(100000);
  $d = $api(); $niv = array_column($d['reportes'] ?? [], 'nivel', 'ubicacion');
  $T('API: plantilla «A», datos de la empresa y nivel de cada reporte (inicio, precaución, crítica)', ($d['tpl'] ?? '') === 'A' && ($d['emp']['razon'] ?? '') === 'Empresa Pública S.A.S.' && ($niv['Salida Pública'] ?? '') === 'ini' && ($niv['Punto Precaución'] ?? '') === 'prec' && ($niv['Punto Crítico'] ?? '') === 'crit');
  $T('API: ruta planificada (salida, parada, destino) y recorrido real de los reportes con coordenadas', count($d['plan'] ?? []) === 3 && count($d['recorrido'] ?? []) >= 3);
  $T('API: estado de la parada (llegó, salió, 30 min de 10 permitidos)', ($d['paradasEst'][0]['n'] ?? '') === 'Parada Pública' && ($d['paradasEst'][0]['min'] ?? 0) === 30 && ($d['paradasEst'][0]['max'] ?? 0) === 10);
  $js = json_encode($d); $T('API: sin teléfonos ni cédulas del chofer o los custodios', strpos($js, '3009998877') === false && strpos($js, '3005554433') === false && strpos($js, 'C-123') === false);
  $v = $ver();
  $T('móvil: diseño nuevo en una columna con mapa de rutas (Leaflet), código de barras y pie de la empresa', ($v[390]['nuevo'] ?? false) && ($v[390]['cols'] ?? 0) === 1 && ($v[390]['mapa'] ?? false) && ($v[390]['barras'] ?? false) && strpos($v[390]['pie'] ?? '', 'Empresa Pública S.A.S.') !== false);
  $T('etapas: salida, parada, en camino y entrega', ($v[390]['etapas'] ?? 0) === 4);
  $T('reportes con su color: crítica roja, precaución ámbar, inicio azul', in_array('rgb(179, 38, 30)', $v[390]['reps'] ?? [], true) && in_array('rgb(138, 90, 0)', $v[390]['reps'] ?? [], true) && in_array('rgb(29, 95, 168)', $v[390]['reps'] ?? [], true));
  $T('PC: dos columnas (1.9.82: etapas, reportes y «¿Dudas?» en una sola tarjeta)', ($v[1280]['cols'] ?? 0) === 2);
  $T('sin errores de JavaScript', empty($v['errs']));
  $servicio(true); $v = $ver();
  $T('entregado: tarjeta «Carga entregada», quién recibió y la encuesta de estrellas', ($v[390]['fin'] ?? false) && strpos($v[390]['texto'] ?? '', 'Quien Recibe Público') !== false && ($v[390]['estrellas'] ?? 0) === 5);
  $marca('clasico'); $v = $ver();
  $T('«Clásico»: la página de siempre', ($v[390]['clasico'] ?? false) && !($v[390]['nuevo'] ?? true));
} catch (Throwable $e) { $T('error inesperado: ' . $e->getMessage(), false); }
finally {
  if ($sv) { proc_terminate($sv); proc_close($sv); } @unlink($nav);
  $tx = tx_ini(); if ($cfg0 !== null) doc_put('config/general', $cfg0, 'prueba'); foreach ([0, 1, 2, 3] as $k) doc_put('servicios/' . $sid . '/reportes/r' . $k, null, 'prueba'); doc_put('servicios/' . $sid, null, 'prueba'); if ($tx) tx_ok();
}
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
