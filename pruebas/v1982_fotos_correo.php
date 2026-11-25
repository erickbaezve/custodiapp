<?php
/* 1.9.82: fotos del reporte en el correo (todas las plantillas), firma y foto de la entrega en el cumplido aunque no sean públicas,
   nombre de quien reportó y «solo el logo» en la cabecera. Uso: php pruebas/v1982_fotos_correo.php <srv> */
$srv = realpath($argv[1]); chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/almacen.php'; require_once 'lib/correo_reporte.php'; require_once 'lib/correo.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$foto = function ($rgb) { $im = imagecreatetruecolor(120, 80); imagefill($im, 0, 0, imagecolorallocate($im, ...$rgb)); ob_start(); imagejpeg($im); $b = ob_get_clean(); $id = bin2hex(random_bytes(16)); $cl = 'fotos/reportes/p1982/' . $id; almacen_guardar($cl, $b, 'image/jpeg');
  q('INSERT INTO fotos (id, almacen, clave, tipo, bytes, autor, creado, carpeta) VALUES (?,?,?,?,?,?,?,?)', [$id, almacen_tipo(), $cl, 'image/jpeg', strlen($b), 'u1', ahora_ms(), 'reportes']); return $id; };
$g0 = doc_get('config/general') ?: [];
try {
  $f1 = $foto([40, 120, 80]); $f2 = $foto([200, 120, 40]); $fi = $foto([250, 250, 250]);
  $s = ['numero' => 'P-1982', 'cliente' => 'Cliente', 'origen' => 'Cali', 'destino' => 'Bogotá', 'placa' => 'AAA111', 'estado' => 'ruta'];
  $tx = tx_ini(); doc_put('servicios/p1982', $s, 'prueba'); if ($tx) tx_ok();
  $r = ['t' => gmdate('c'), 'ubicacion' => 'Peaje', 'novedadTipo' => 'Congestión vehicular', 'estado' => 'detenido', 'fotos' => [$f1, $f2], 'porNombre' => 'Ana Operadora'];
  $res = []; foreach (['clasico', 'A', 'B', 'C', 'D', 'E'] as $t) { $GLOBALS['CREP_TPL_FORZADO'] = $t; $a = crep_armar('p1982', $s, $r, ['att' => []]); $res[$t] = $a; }
  $T('la app manda la lista de adjuntos vacía: igual van las 2 fotos guardadas en el servidor (las 6 plantillas)', count(array_filter($res, fn($a) => count($a['attachments']) === 2)) === 6);
  $T('las fotos se ven dentro del correo (galería con enlace firmado) en las 6 plantillas', count(array_filter($res, fn($a) => substr_count($a['htmlBody'], 'r=pub_img&amp;id=') + substr_count($a['htmlBody'], 'r=pub_img&id=') >= 2 && strpos($a['htmlBody'], 'FOTOS DEL REPORTE') !== false)) === 6);
  $T('aparece quién reportó (operador) en las 6 plantillas', count(array_filter($res, fn($a) => strpos($a['htmlBody'], 'Ana Operadora') !== false)) === 6);
  $inl = []; correo_incrustar($res['A']['htmlBody'], $inl);
  $T('al enviar, las fotos van incrustadas en el mensaje (cid)', count(array_filter(array_keys($inl), fn($k) => strpos($k, 'foto') === 0)) === 2);
  $u = correo_foto_url($f1); parse_str(parse_url($u, PHP_URL_QUERY), $q);
  $T('el enlace de la foto lleva una firma del servidor que no se puede adivinar', isset($q['f']) && strlen($q['f']) === 24 && hash_equals(correo_foto_firma($f1), $q['f']) && !hash_equals(correo_foto_firma($f2), $q['f']));
  $api = file_get_contents('api/index.php');
  $T('pub_img sin firma válida responde 404 (no se pueden ver fotos sin el enlace del correo)', strpos($api, "if (!hash_equals(correo_foto_firma(\$id), strtolower((string) \$_GET['f']))) { http_response_code(404); exit; }") !== false);
  $co = file_get_contents('lib/correo.php');
  $T('con Resend las imágenes van como adjuntos en línea (content_id)', strpos($co, "'content_id' => \$cid") !== false);
  // cumplido: firma y foto de la entrega sin estar marcadas como públicas
  $rf = $r + []; $rf['estado'] = 'entregado'; $rf['novedadTipo'] = 'Llegada a destino'; $rf['firma'] = $fi; $rf['recibeNombre'] = 'Mariana'; $rf['fotos'] = [$f1, $f2, $fi];
  $GLOBALS['CREP_TPL_FORZADO'] = 'A'; $c = crep_armar('p1982', $s + ['estado' => 'entregado'], $rf, ['att' => []]);
  $T('cumplido: firma y foto de la entrega aunque no estén marcadas como públicas', strpos($c['htmlBody'], 'id=' . $fi) !== false && strpos($c['htmlBody'], 'id=' . $f1) !== false && strpos($c['htmlBody'], 'Firma') !== false);
  $T('cumplido: la foto de la entrega no se repite en la galería y la firma no se cuenta como foto', substr_count($c['htmlBody'], 'id=' . $f1) <= 2 && strpos($c['htmlBody'], 'FOTOS DEL REPORTE (1)') !== false);
  // «solo el logo»
  $g = $g0; $g['marca'] = ($g0['marca'] ?? []); $g['marca']['nombre'] = 'Empresa 1982'; $g['marca']['razon'] = 'Razón Social 1982 S.A.S.'; /* el pie muestra la razón social, no el nombre */ $g['marca']['logo'] = $fi; $g['marca']['cabecera'] = 'logo';
  $tx = tx_ini(); doc_put('config/general', $g, 'prueba'); if ($tx) tx_ok();
  $cab = function () use ($s, $r) { $o = []; foreach (['A', 'B', 'C', 'D'] as $t) { $GLOBALS['CREP_TPL_FORZADO'] = $t; $h = crep_armar('p1982', $s, $r, ['att' => []])['htmlBody']; $o[$t] = (bool) preg_match('#font-weight:bold[^"]*">Empresa 1982</div>#', $h); } return $o; };
  $c1 = shell_exec('php -r ' . escapeshellarg('chdir(' . var_export($srv, true) . ');require "lib/auth.php";require_once "lib/docs.php";require_once "lib/correo_reporte.php";$o=[];foreach(["A","B","C","D"] as $t){$GLOBALS["CREP_TPL_FORZADO"]=$t;$h=crep_armar("p1982",["numero"=>"P-1982","origen"=>"Cali","destino"=>"Bogotá","estado"=>"ruta"],["t"=>gmdate("c"),"ubicacion"=>"x","porNombre"=>"Ana"],["att"=>[]])["htmlBody"];$o[]=preg_match("#font-weight:bold[^\"]*\">Empresa 1982</div>#",$h);}echo array_sum($o);'));
  $g['marca']['cabecera'] = 'ambos'; $tx = tx_ini(); doc_put('config/general', $g, 'prueba'); if ($tx) tx_ok();
  $c2 = shell_exec('php -r ' . escapeshellarg('chdir(' . var_export($srv, true) . ');require "lib/auth.php";require_once "lib/docs.php";require_once "lib/correo_reporte.php";$o=[];foreach(["A","B","C","D"] as $t){$GLOBALS["CREP_TPL_FORZADO"]=$t;$h=crep_armar("p1982",["numero"=>"P-1982","origen"=>"Cali","destino"=>"Bogotá","estado"=>"ruta"],["t"=>gmdate("c"),"ubicacion"=>"x","porNombre"=>"Ana"],["att"=>[]])["htmlBody"];$o[]=preg_match("#font-weight:bold[^\"]*\">Empresa 1982</div>#",$h);}echo array_sum($o);'));
  $T('«Solo el logo»: el nombre no sale junto al logo en los correos; con «Logo y nombre» sí (' . trim((string) $c1) . ' / ' . trim((string) $c2) . ')', trim((string) $c1) === '0' && (int) $c2 >= 3);
  $sj = file_get_contents('seguimiento.js');
  $T('link público: con «solo el logo» no muestra el nombre junto al logo', substr_count($sj, 'd.cabecera==="logo"&&/^data:image') >= 2);
} catch (Throwable $x) { $T('error inesperado: ' . $x->getMessage() . ' ' . basename($x->getFile()) . ':' . $x->getLine(), false); }
finally { $tx = tx_ini(); doc_put('config/general', $g0, 'prueba'); doc_put('servicios/p1982', null, 'prueba'); if ($tx) tx_ok(); }
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
