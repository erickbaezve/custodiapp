<?php
/* 1.9.68 (auditoría BAK-02 e INF-03): respaldo completo con fotos, audios y documentos, y restauración en una instalación LIMPIA.
   1) En el servidor de pruebas se suben 3 archivos (foto, audio y PDF) ligados a un servicio y se crean el respaldo de datos y el de archivos.
   2) Se arma una instalación nueva (otra carpeta y otra base vacía), se le pone la copia de la clave maestra que el dueño guardó fuera
      del servidor, se restauran los dos respaldos y se comprueba que el servicio, los registros de fotos y los archivos (byte por byte,
      SHA-256) están y se leen por su id. 3) Un respaldo alterado se rechaza y otra clave maestra no lo abre.
   Uso: php pruebas/v1968_respaldo.php <srv> */
$srv = realpath($argv[1]); chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/almacen.php'; require_once 'lib/respaldo.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$X = 'r' . getmypid(); $tmp = sys_get_temp_dir() . '/rcc_bak_' . getmypid(); $W = []; $ids = [];
$sh = function ($dir, $code) { $f = $dir . '/_t.php'; file_put_contents($f, "<?php\nchdir(__DIR__); require 'lib/auth.php'; require_once 'lib/almacen.php'; require_once 'lib/respaldo.php';\n" . $code);
  $o = shell_exec('php ' . escapeshellarg($f) . ' 2>&1'); @unlink($f); return $o; };
$limpia = function ($dir, $clave) use ($srv) { // instalación nueva: el código sin datos, base vacía y la clave maestra indicada
  @mkdir($dir, 0700, true); shell_exec('cp -R ' . escapeshellarg($srv) . '/. ' . escapeshellarg($dir) . '/ && rm -rf ' . escapeshellarg($dir . '/datos')); @mkdir($dir . '/datos/respaldos', 0770, true);
  file_put_contents($dir . '/config.local.php', "<?php return ['db_dsn' => 'sqlite:" . $dir . "/datos/n.sqlite', 'telegram_token' => '', 'url_publica' => 'http://localhost/'];\n");
  file_put_contents($dir . '/datos/.clave_maestra', $clave); };
try {
  /* ---------- 1) origen ---------- */
  $arch = ['foto' => ['image/jpeg', 'fotos/reportes/', random_bytes(30000)], 'audio' => ['audio/webm', 'audios/', random_bytes(8000)], 'doc' => ['application/pdf', 'fotos/documentos/', "%PDF-1.4\n" . random_bytes(5000)]];
  foreach ($arch as $k => [$tipo, $pre, $b]) { $id = bin2hex(random_bytes(16)); $cl = $pre . gmdate('Y/m') . '/' . $id; almacen_guardar($cl, $b, $tipo);
    q('INSERT INTO fotos (id, almacen, clave, tipo, bytes, autor, creado, carpeta) VALUES (?,?,?,?,?,?,?,?)', [$id, 'local', $cl, $tipo, strlen($b), 'u1', ahora_ms(), $k === 'audio' ? 'chat' : ($k === 'doc' ? 'documentos' : 'reportes')]); $ids[$k] = [$id, hash('sha256', $b), $cl]; }
  doc_put('servicios/s' . $X, ['numero' => 'BAK-' . $X, 'estado' => 'entregado', 'fotos' => [$ids['foto'][0]], 'audio' => $ids['audio'][0], 'cumplidoPdf' => $ids['doc'][0]], 't');
  $nd = respaldo_crear('prueba'); $ra = respaldo_archivos_crear();
  $T('se crea el respaldo de datos y el de archivos', is_file(respaldo_dir() . '/' . $nd) && respaldo_arc_nombre_ok($ra['archivo']) && $ra['n'] >= 3);
  $j = respaldo_leer_gz(file_get_contents(respaldo_dir() . '/' . $nd));
  $T('el respaldo de datos ahora trae la tabla de fotos y la huella de la clave', count(array_filter($j['fotos'] ?? [], fn($f) => $f['id'] === $ids['foto'][0])) === 1 && ($j['clave_huella'] ?? '') === respaldo_huella());
  $vist = []; respaldo_archivos_leer(respaldo_dir() . '/' . $ra['archivo'], function ($h, $b) use (&$vist) { $vist[$h['id']] = $h['sha256']; });
  $T('el respaldo de archivos trae los 3 archivos con su SHA-256', array_reduce(array_keys($ids), fn($a, $k) => $a && ($vist[$ids[$k][0]] ?? '') === $ids[$k][1], true));
  $T('el archivo de respaldo no deja ver el contenido (va cifrado)', strpos(file_get_contents(respaldo_dir() . '/' . $ra['archivo']), '%PDF-1.4') === false);
  // alterado: un byte cambiado en medio
  $alt = respaldo_dir() . '/rcc-20000101-000000-archivos.rccarc'; $b = file_get_contents(respaldo_dir() . '/' . $ra['archivo']); $b[(int) (strlen($b) / 2)] = chr(ord($b[(int) (strlen($b) / 2)]) ^ 1); file_put_contents($alt, $b);
  $T('un respaldo de archivos alterado se rechaza sin restaurar nada', (function () use ($alt) { try { respaldo_archivos_restaurar(basename($alt)); return false; } catch (RuntimeException $e) { return stripos($e->getMessage(), 'alterado') !== false || stripos($e->getMessage(), 'dañado') !== false; } })());
  $W[] = $alt; file_put_contents($alt, substr(file_get_contents(respaldo_dir() . '/' . $ra['archivo']), 0, -40));
  $T('un respaldo de archivos cortado se rechaza', (function () use ($alt) { try { respaldo_archivos_restaurar(basename($alt)); return false; } catch (RuntimeException $e) { return true; } })());

  /* ---------- 2) instalación limpia con la copia de la clave maestra ---------- */
  $dir = $tmp . '/nueva'; $limpia($dir, file_get_contents($srv . '/datos/.clave_maestra'));
  copy(respaldo_dir() . '/' . $nd, $dir . '/datos/respaldos/' . $nd); copy(respaldo_dir() . '/' . $ra['archivo'], $dir . '/datos/respaldos/' . $ra['archivo']);
  $o = $sh($dir, 'crear_esquema(); $v = (int) q1("SELECT COUNT(*) AS n FROM fotos")["n"] + (int) q1("SELECT COUNT(*) AS n FROM docs")["n"];
    respaldo_restaurar(respaldo_leer_gz(file_get_contents(respaldo_dir() . "/' . $nd . '")), "prueba");
    $r = respaldo_archivos_restaurar("' . $ra['archivo'] . '", "prueba");
    $o = ["vacia" => $v, "r" => $r, "srv" => doc_get("servicios/s' . $X . '"), "f" => []];
    foreach (' . var_export(array_map(fn($x) => $x[0], $ids), true) . ' as $k => $id) { $fl = q1("SELECT * FROM fotos WHERE id=?", [$id]); $b = $fl ? almacen_leer($fl["almacen"], $fl["clave"]) : null; $o["f"][$k] = [$fl ? $fl["clave"] : null, $b === null ? null : hash("sha256", $b)]; }
    echo json_encode($o);');
  $R = json_decode((string) substr((string) $o, (int) strpos((string) $o, '{')), true);
  $T('la instalación nueva empezó vacía', is_array($R) && $R['vacia'] === 0);
  $T('restaurado en la instalación limpia: el servicio está con sus referencias', ($R['srv']['numero'] ?? '') === 'BAK-' . $X && ($R['srv']['fotos'][0] ?? '') === $ids['foto'][0] && ($R['srv']['cumplidoPdf'] ?? '') === $ids['doc'][0]);
  $T('restaurado: foto, audio y PDF se leen por su id y son idénticos (SHA-256)', is_array($R['f'] ?? null) && array_reduce(array_keys($ids), fn($a, $k) => $a && ($R['f'][$k][1] ?? '') === $ids[$k][1] && ($R['f'][$k][0] ?? '') === $ids[$k][2], true));
  $T('el informe de la restauración solo marca sin archivo los que ya faltaban en el origen (' . count($ra['faltan']) . ')', ($R['r']['sin_archivo'] ?? -1) === count($ra['faltan']) && ($R['r']['archivos'] ?? 0) >= 3 && !array_intersect(array_column($ids, 0), $ra['faltan']));
  $o2 = $sh($dir, 'echo json_encode(respaldo_archivos_restaurar("' . $ra['archivo'] . '", "prueba"));');
  $T('restaurar dos veces no duplica ni reescribe (archivos iguales)', (json_decode((string) substr((string) $o2, (int) strpos((string) $o2, '{')), true)['escritos'] ?? -1) === 0);

  /* ---------- 3) otra clave maestra no abre el respaldo (INF-03) ---------- */
  $dir2 = $tmp . '/otra'; $limpia($dir2, base64_encode(random_bytes(32))); copy(respaldo_dir() . '/' . $ra['archivo'], $dir2 . '/datos/respaldos/' . $ra['archivo']);
  $o3 = $sh($dir2, 'crear_esquema(); try { respaldo_archivos_restaurar("' . $ra['archivo'] . '"); echo "ABRIO"; } catch (Throwable $e) { echo $e->getMessage(); }');
  $T('con otra clave maestra no se abre y dice qué huella necesita', strpos((string) $o3, 'ABRIO') === false && strpos((string) $o3, respaldo_huella()) !== false);
  $W[] = respaldo_dir() . '/' . $nd; $W[] = respaldo_dir() . '/' . $ra['archivo'];
} finally {
  foreach ($W as $f) @unlink($f);
  foreach ($ids as [$id, , $cl]) { q('DELETE FROM fotos WHERE id=?', [$id]); @unlink(dir_datos() . '/' . $cl); }
  doc_put('servicios/s' . $X, null, 't'); ajuste_guardar('respaldo_arc_ultimo', '');
  if (is_dir($tmp)) shell_exec('rm -rf ' . escapeshellarg($tmp));
}
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
