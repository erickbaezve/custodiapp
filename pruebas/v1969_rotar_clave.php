<?php
/* 1.9.69 (auditoría INF-03): rotación de la clave maestra en el lugar. Se hace sobre una COPIA de la instalación de pruebas (código, base y
   datos), para no cambiar la clave de la suite. Comprueba que después de rotar: la huella cambió; la app de códigos (TOTP), los secretos
   de config.local.php y los ajustes cifrados se leen igual; los respaldos de datos y de archivos viejos se abren con la clave nueva y ya
   no con la vieja; queda un respaldo de seguridad con la clave vieja; y que si algo no abre, la rotación se cancela sin cambiar nada.
   Uso: php pruebas/v1969_rotar_clave.php <srv> */
$srv = realpath($argv[1]);
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$tmp = sys_get_temp_dir() . '/rcc_rot_' . getmypid(); $d = $tmp . '/srv';
$sh = function ($code, $env = '') use ($d) { $f = $d . '/_t.php'; file_put_contents($f, "<?php\nchdir(__DIR__); require 'lib/auth.php'; require_once 'lib/almacen.php'; require_once 'lib/respaldo.php';\n" . $code);
  $o = (string) shell_exec($env . ' php ' . escapeshellarg($f) . ' 2>&1'); @unlink($f); return $o; };
$cli = fn($a, $env = '') => (string) shell_exec('cd ' . escapeshellarg($d) . ' && ' . $env . ' php cli/clave_maestra.php ' . $a . ' 2>&1');
$J = fn($o) => json_decode((string) substr($o, (int) strpos($o, '{')), true);
try {
  @mkdir($tmp, 0700, true); shell_exec('cp -R ' . escapeshellarg($srv) . ' ' . escapeshellarg($d));
  // la copia apunta a su propia base (copia del archivo SQLite)
  $cfg = file_get_contents($d . '/config.local.php'); preg_match("#sqlite:([^']+)#", $cfg, $m); $db0 = $m[1];
  @copy($db0, $d . '/datos/rot.sqlite'); foreach (['-wal', '-shm'] as $x) if (is_file($db0 . $x)) @copy($db0 . $x, $d . '/datos/rot.sqlite' . $x);
  file_put_contents($d . '/config.local.php', str_replace($db0, $d . '/datos/rot.sqlite', $cfg));
  // preparar: TOTP de un usuario, ajuste cifrado, secreto en config.local.php, respaldo de datos y de archivos con la clave actual
  $o = $J($sh('$u = q1("SELECT id FROM usuarios LIMIT 1"); q("UPDATE usuarios SET totp=? WHERE id=?", [cifrar("JBSWY3DPEHPK3PXP"), $u["id"]]);
    ajuste_guardar("rot_prueba", cifrar("secreto-ajuste")); ajuste_guardar("rot_json", json_encode(["t" => cifrar("dentro-de-json"), "x" => 1]));
    cfg_guardar(["smtp_clave" => "clave-smtp-prueba"]);
    $id = bin2hex(random_bytes(16)); $cl = "fotos/reportes/" . gmdate("Y/m") . "/" . $id; $b = random_bytes(9000); almacen_guardar($cl, $b, "image/jpeg");
    q("INSERT INTO fotos (id, almacen, clave, tipo, bytes, autor, creado, carpeta) VALUES (?,?,?,?,?,?,?,?)", [$id, "local", $cl, "image/jpeg", strlen($b), "u", ahora_ms(), "reportes"]);
    $nd = respaldo_crear("rot"); $na = respaldo_archivos_crear()["archivo"];
    echo json_encode(["u" => $u["id"], "nd" => $nd, "na" => $na, "foto" => $id, "sha" => hash("sha256", $b), "huella" => respaldo_huella()]);'));
  $T('preparación: TOTP, ajustes, config y respaldos cifrados con la clave actual', is_array($o) && $o['nd'] && $o['na']);
  $vieja = trim(file_get_contents($d . '/datos/.clave_maestra'));
  // sin --si no hace nada
  $r0 = $cli('rotar'); $T('sin «--si» no rota (pide guardar antes la clave actual)', strpos($r0, '--si') !== false && trim(file_get_contents($d . '/datos/.clave_maestra')) === $vieja);
  // rotar
  $r = $cli('rotar --si');
  $nueva = trim(file_get_contents($d . '/datos/.clave_maestra'));
  $T('rota: la clave del archivo cambió y se muestra la nueva para guardarla', $nueva !== $vieja && strpos($r, 'b64:' . $nueva) !== false && strpos($r, 'Listo.') !== false);
  $T('la clave vieja no queda en el disco', !glob($d . '/datos/.clave_maestra.*'));
  $h = $cli('huella'); $T('la huella cambió', preg_match('/Huella: ([0-9a-f]{16})/', $h, $mh) && $mh[1] !== $o['huella'] && strpos($r, $o['huella'] . ' → nueva ' . $mh[1]) !== false);
  $c = $J($sh('$u = q1("SELECT totp FROM usuarios WHERE id=?", ["' . $o['u'] . '"]); $j = json_decode(ajuste("rot_json", ""), true);
    $L = respaldo_leer_gz(file_get_contents(respaldo_dir() . "/' . $o['nd'] . '")); $sha = ""; respaldo_archivos_leer(respaldo_dir() . "/' . $o['na'] . '", function ($h) use (&$sha) { if ($h["id"] === "' . $o['foto'] . '") $sha = $h["sha256"]; });
    echo json_encode(["totp" => descifrar($u["totp"]), "aj" => descifrar(ajuste("rot_prueba", "")), "json" => descifrar($j["t"]), "smtp" => cfg("smtp_clave"), "docs" => count($L["docs"]), "sha" => $sha, "lista" => array_map("basename", glob(respaldo_dir() . "/*"))]);'));
  $T('después de rotar, la app de códigos (TOTP) se lee igual', ($c['totp'] ?? '') === 'JBSWY3DPEHPK3PXP');
  $T('los ajustes cifrados (también dentro de JSON) se leen igual', ($c['aj'] ?? '') === 'secreto-ajuste' && ($c['json'] ?? '') === 'dentro-de-json');
  $T('el secreto de config.local.php se lee igual', ($c['smtp'] ?? '') === 'clave-smtp-prueba');
  $T('el respaldo de datos viejo se abre con la clave nueva', ($c['docs'] ?? 0) > 0);
  $T('el respaldo de archivos viejo se abre con la clave nueva y la foto conserva su huella', ($c['sha'] ?? '') === $o['sha']);
  $T('queda un respaldo de seguridad con la clave VIEJA, fuera de la lista de respaldos', (bool) array_filter($c['lista'] ?? [], fn($f) => str_ends_with($f, '.clave-anterior')));
  $v = $J($sh('try { respaldo_leer_gz(file_get_contents(respaldo_dir() . "/' . $o['nd'] . '")); echo json_encode(["abre" => true]); } catch (Throwable $e) { echo json_encode(["abre" => false]); }', 'RCC_CLAVE_MAESTRA=' . escapeshellarg('b64:' . $vieja)));
  $T('con la clave vieja ya no se abren los respaldos rotados', ($v['abre'] ?? true) === false);
  // un valor que no abre con la clave actual: la rotación se cancela sin cambiar nada
  $sh('ajuste_guardar("rot_malo", "enc:v1:" . base64_encode(random_bytes(40)));'); $antes = trim(file_get_contents($d . '/datos/.clave_maestra')); $sha0 = hash_file('sha256', $d . '/datos/respaldos/' . $o['nd']); $na0 = count(glob($d . '/datos/respaldos/*'));
  $r2 = $cli('rotar --si');
  $T('si algo no abre con la clave actual, la rotación se cancela y no cambia nada', strpos($r2, 'Rotación cancelada') !== false && trim(file_get_contents($d . '/datos/.clave_maestra')) === $antes && hash_file('sha256', $d . '/datos/respaldos/' . $o['nd']) === $sha0 && !glob($d . '/datos/respaldos/*.rotando') && count(glob($d . '/datos/respaldos/*')) === $na0);
  // clave por variable: exige la nueva en RCC_CLAVE_MAESTRA_NUEVA
  $sh('ajuste_guardar("rot_malo", "");');
  $rv = $cli('rotar --si', 'RCC_CLAVE_MAESTRA=' . escapeshellarg('b64:' . $antes));
  $T('con la clave en la variable, pide la nueva en RCC_CLAVE_MAESTRA_NUEVA y no inventa una', strpos($rv, 'RCC_CLAVE_MAESTRA_NUEVA') !== false && trim(file_get_contents($d . '/datos/.clave_maestra')) === $antes);
  $kn = base64_encode(random_bytes(32));
  $rv2 = $cli('rotar --si', 'RCC_CLAVE_MAESTRA=' . escapeshellarg('b64:' . $antes) . ' RCC_CLAVE_MAESTRA_NUEVA=' . escapeshellarg('b64:' . $kn));
  $c2 = $J($sh('echo json_encode(["aj" => descifrar(ajuste("rot_prueba", "")), "smtp" => cfg("smtp_clave")]);', 'RCC_CLAVE_MAESTRA=' . escapeshellarg('b64:' . $kn)));
  $T('con la variable: rota y todo se lee con la clave nueva puesta en RCC_CLAVE_MAESTRA', strpos($rv2, 'RCC_CLAVE_MAESTRA (docker/.env)') !== false && ($c2['aj'] ?? '') === 'secreto-ajuste' && ($c2['smtp'] ?? '') === 'clave-smtp-prueba');
  $T('la rotación queda en la auditoría', strpos($sh('echo q1("SELECT COUNT(*) n FROM auditoria WHERE accion=\'clave_maestra_rotada\'")["n"];', 'RCC_CLAVE_MAESTRA=' . escapeshellarg('b64:' . $kn)), '2') !== false);
} finally { shell_exec('rm -rf ' . escapeshellarg($tmp)); }
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
