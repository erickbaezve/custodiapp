<?php
/* 1.9.72 (INF-05): rotación de la clave maestra segura ante fallos parciales. Se CORTA el proceso de verdad (exit en medio, como un
   corte de luz o un kill) en distintos puntos y se comprueba que:
   - mientras hay una rotación sin terminar, la web/API responde «mantenimiento» (503) y el código del servidor no abre la base;
   - no se puede empezar otra rotación encima;
   - «recuperar» deshace la rotación si la base no llegó a confirmarse (todo sigue con la clave anterior, byte por byte);
   - «recuperar» termina la rotación si la base ya se confirmó (todo queda con la clave nueva: clave, config, base y respaldos);
   - nunca queda una mezcla de claves, ni archivos .rotando o .nueva;
   - con la clave por variable, el sistema sigue en mantenimiento hasta que se pone la nueva y se termina solo;
   - los secretos DE ADENTRO de un respaldo viejo también pasan a la clave nueva (al restaurarlo después de rotar, abren).
   Trabaja sobre una COPIA de la instalación de pruebas. Uso: php pruebas/v1972_rotacion_fallos.php <srv> */
$srv = realpath($argv[1]);
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$tmp = sys_get_temp_dir() . '/rcc_rotf_' . getmypid(); $d = $tmp . '/srv'; $sv = null; do { $P = random_int(20000, 40000); $s0 = @fsockopen('127.0.0.1', $P); if ($s0) fclose($s0); } while ($s0); // puerto libre
$sh = function ($code, $env = '') use ($d) { $f = $d . '/_t' . bin2hex(random_bytes(3)) . '.php'; file_put_contents($f, "<?php\nchdir(__DIR__); require 'lib/auth.php'; require_once 'lib/almacen.php'; require_once 'lib/respaldo.php';\n" . $code);
  $o = (string) shell_exec($env . ' php ' . escapeshellarg($f) . ' 2>&1'); @unlink($f); return $o; };
$cli = function ($a, $env = '', &$code = null) use ($d) { $o = []; exec('cd ' . escapeshellarg($d) . ' && RCC_ROT_ESPERA_MS=0 ' . $env . ' php cli/clave_maestra.php ' . $a . ' 2>&1', $o, $code); return implode("\n", $o); };
$J = fn($o) => json_decode((string) substr($o, (int) strpos($o, '{')), true) ?: ['_salida' => $o];
$corte = fn($punto) => 'RCC_PRUEBA_FALLOS=1 RCC_ROT_FALLO=' . $punto;
$R = $d . '/datos/respaldos';
// lo que se lee con la clave en uso: secretos de la base y de config, y si cada respaldo abre (y el secreto de adentro del respaldo viejo)
$leer = function ($env = '') use ($sh, $J) { return $J($sh('$u = q1("SELECT totp FROM usuarios WHERE id=?", [ajuste("rot_uid")]); $o = ["totp" => descifrar($u["totp"]), "aj" => descifrar(ajuste("rot_aj", "")), "smtp" => cfg("smtp_clave"), "abren" => 0, "no" => []];
    foreach (array_merge(respaldo_glob(), respaldo_arc_glob()) as $f) { try { if (substr($f, -7) === ".rccarc") respaldo_archivos_leer($f, function () {}); else respaldo_leer_gz(file_get_contents($f)); $o["abren"]++; } catch (Throwable $e) { $o["no"][] = basename($f); } }
    $L = respaldo_leer_gz(file_get_contents(respaldo_dir() . "/" . ajuste("rot_nd"))); $o["interno"] = descifrar((string) ($L["ajustes"]["rot_aj"] ?? ""));
    echo json_encode($o);', $env)); };
$bloqueado = fn($env = '') => trim($sh('try { db(); echo "abre"; } catch (RccMantenimiento $e) { echo "mantenimiento"; }', $env));
$http = function () use ($P) { $c = curl_init("http://127.0.0.1:$P/api/index.php?r=yo"); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . str_repeat('a', 64)]]);
  $b = (string) curl_exec($c); $h = curl_getinfo($c, CURLINFO_HTTP_CODE); curl_close($c); return [$h, json_decode($b, true)['error'] ?? '']; };
$sobras = fn() => array_merge(glob($R . '/*.rotando') ?: [], glob($d . '/datos/.clave_maestra.*') ?: [], glob($d . '/config.local.php.*') ?: []);
$clave = fn() => trim((string) @file_get_contents($d . '/datos/.clave_maestra'));
$huellas = function () use ($R) { $h = []; foreach (glob($R . '/*') as $f) if (!str_ends_with($f, '.clave-anterior')) $h[basename($f)] = hash_file('sha256', $f); return $h; };
try {
  @mkdir($tmp, 0700, true); shell_exec('cp -R ' . escapeshellarg($srv) . ' ' . escapeshellarg($d)); shell_exec('rm -rf ' . escapeshellarg($R) . ' && mkdir -p ' . escapeshellarg($R));
  $cfg = file_get_contents($d . '/config.local.php'); if (!preg_match("#sqlite:([^']+)#", $cfg, $m)) { echo "      (solo con SQLite: la rotación se prueba sobre una copia del archivo de la base)\n"; $T('motor SQLite para la copia', true); throw new Exception('fin'); }
  $db0 = $m[1]; @copy($db0, $d . '/datos/rot.sqlite'); foreach (['-wal', '-shm'] as $x) if (is_file($db0 . $x)) @copy($db0 . $x, $d . '/datos/rot.sqlite' . $x);
  file_put_contents($d . '/config.local.php', str_replace($db0, $d . '/datos/rot.sqlite', $cfg));
  $o = $J($sh('$u = q1("SELECT id FROM usuarios LIMIT 1"); q("UPDATE usuarios SET totp=? WHERE id=?", [cifrar("JBSWY3DPEHPK3PXP"), $u["id"]]); ajuste_guardar("rot_uid", $u["id"]);
    ajuste_guardar("rot_aj", cifrar("secreto-ajuste")); cfg_guardar(["smtp_clave" => "clave-smtp-prueba"]);
    $id = bin2hex(random_bytes(16)); $cl = "fotos/reportes/" . gmdate("Y/m") . "/" . $id; $b = random_bytes(5000); almacen_guardar($cl, $b, "image/jpeg");
    q("INSERT INTO fotos (id, almacen, clave, tipo, bytes, autor, creado, carpeta) VALUES (?,?,?,?,?,?,?,?)", [$id, "local", $cl, "image/jpeg", strlen($b), "u", ahora_ms(), "reportes"]);
    $nd = respaldo_crear("rotuno"); ajuste_guardar("rot_nd", $nd); sleep(1); respaldo_crear("rotdos"); respaldo_archivos_crear(); echo json_encode(["nd" => $nd]);'));
  $base = $leer(); $k0 = $clave();
  $T('preparación: secretos en la base, en config y DENTRO de un respaldo; 3 respaldos', ($base['totp'] ?? '') === 'JBSWY3DPEHPK3PXP' && ($base['abren'] ?? 0) === 3 && ($base['interno'] ?? '') === 'secreto-ajuste');
  $sv = proc_open(['php', '-S', "127.0.0.1:$P", '-t', $d], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pp);
  for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $P); $i++) usleep(100000);

  /* A) corte ANTES de confirmar la base → recuperar deshace */
  $h0 = $huellas(); $cli('rotar --si', $corte('antes_de_confirmar'), $cA);
  $T('A: el proceso se cortó antes de confirmar (salida 9) y dejó el diario', $cA === 9 && is_file($d . '/datos/.rotacion.json'));
  $T('A: con la rotación sin terminar, el servidor no abre la base («mantenimiento»)', $bloqueado() === 'mantenimiento');
  [$hc, $he] = $http(); $T('A: la API responde 503 «mantenimiento» (no guarda nada con la clave equivocada)', $hc === 503 && $he === 'mantenimiento');
  $r2 = $cli('rotar --si'); $T('A: no se puede empezar otra rotación encima', strpos($r2, 'rotación sin terminar') !== false);
  $rr = $cli('recuperar', '', $cR); $l = $leer();
  $T('A: «recuperar» la deshace: misma clave, secretos y respaldos intactos byte por byte', $cR === 0 && strpos($rr, 'se deshizo') !== false && $clave() === $k0 && ($l['totp'] ?? '') === 'JBSWY3DPEHPK3PXP' && ($l['smtp'] ?? '') === 'clave-smtp-prueba' && $huellas() === $h0);
  $T('A: no quedan archivos a medias y el servidor vuelve a trabajar', !$sobras() && !is_file($d . '/datos/.rotacion.json') && $bloqueado() === 'abre' && $http()[0] !== 503);

  /* B) corte DESPUÉS de confirmar la base → recuperar termina */
  $cli('rotar --si', $corte('tras_confirmar'), $cB);
  $T('B: corte después de confirmar: la clave del archivo todavía es la vieja y el sistema está en mantenimiento', $cB === 9 && $clave() === $k0 && $bloqueado() === 'mantenimiento');
  $rr = $cli('recuperar', '', $cR); $k1 = $clave(); $l = $leer();
  $T('B: «recuperar» la termina: clave nueva en el archivo', $cR === 0 && strpos($rr, 'se terminó') !== false && $k1 !== $k0 && strlen(base64_decode($k1)) === 32);
  $T('B: con la clave nueva se leen la app de códigos, los ajustes y config.local.php', ($l['totp'] ?? '') === 'JBSWY3DPEHPK3PXP' && ($l['aj'] ?? '') === 'secreto-ajuste' && ($l['smtp'] ?? '') === 'clave-smtp-prueba');
  $T('B: todos los respaldos abren con la clave nueva (ninguno quedó con la vieja)', ($l['abren'] ?? 0) === 3 && !$l['no']);
  $T('B: el secreto de ADENTRO del respaldo viejo también pasó a la clave nueva', ($l['interno'] ?? '') === 'secreto-ajuste');
  $T('B: sin archivos a medias y sin la clave vieja en el disco', !$sobras() && !is_file($d . '/datos/.rotacion.json'));

  /* C) corte A MITAD del reemplazo de respaldos → recuperar termina los que faltan */
  $cli('rotar --si', $corte('mitad_respaldos'), $cC);
  $T('C: corte con un respaldo reemplazado y otros pendientes', $cC === 9 && count(glob($R . '/*.rotando')) >= 1);
  $cli('recuperar', '', $cR); $l = $leer();
  $T('C: «recuperar» termina: todos los respaldos y secretos abren con la misma clave nueva', $cR === 0 && $clave() !== $k1 && ($l['abren'] ?? 0) === 3 && !$l['no'] && ($l['aj'] ?? '') === 'secreto-ajuste' && ($l['interno'] ?? '') === 'secreto-ajuste' && !$sobras());
  $k2 = $clave();

  /* D) clave por variable, corte después de confirmar */
  $ev = 'RCC_CLAVE_MAESTRA=' . escapeshellarg('b64:' . $k2); $k3 = base64_encode(random_bytes(32)); $evn = 'RCC_CLAVE_MAESTRA=' . escapeshellarg('b64:' . $k3);
  $cli('rotar --si', $ev . ' RCC_CLAVE_MAESTRA_NUEVA=' . escapeshellarg('b64:' . $k3) . ' ' . $corte('tras_confirmar'), $cD);
  $rr = $cli('recuperar', $ev, $cR);
  $T('D: con la variable sin cambiar, «recuperar» termina los archivos y avisa que falta poner la clave nueva (salida 3)', $cD === 9 && $cR === 3 && strpos($rr, 'RCC_CLAVE_MAESTRA') !== false);
  $T('D: mientras la variable tenga la clave vieja, el sistema sigue en mantenimiento', $bloqueado($ev) === 'mantenimiento');
  $l = $leer($evn);
  $T('D: al arrancar con la clave nueva en la variable, la rotación se termina sola y todo abre', ($l['totp'] ?? '') === 'JBSWY3DPEHPK3PXP' && ($l['smtp'] ?? '') === 'clave-smtp-prueba' && ($l['abren'] ?? 0) === 3 && ($l['interno'] ?? '') === 'secreto-ajuste' && !is_file($d . '/datos/.rotacion.json'));
  $T('D: el archivo de la clave no se tocó (la clave va por la variable)', $clave() === $k2);
  $rr = $cli('recuperar', $evn); $T('«recuperar» sin nada pendiente lo dice y no toca nada', strpos($rr, 'No hay ninguna rotación pendiente') !== false);
} catch (Throwable $e) { if ($e->getMessage() !== 'fin') $T('error inesperado: ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine(), false); }
finally { if ($sv) { proc_terminate($sv); proc_close($sv); } shell_exec('rm -rf ' . escapeshellarg($tmp)); }
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
