<?php
/* 1.9.70 (auditoría BAK-04): respaldo de DATOS por bloques (RCCENC2). Una base de 40.000 documentos (~60 MB) se respalda y se restaura en
   una instalación vacía con PHP limitado a 64 MB; el archivo alterado, cortado o de otra clave se rechaza; si la restauración falla a la
   mitad, la base queda como estaba; los respaldos del formato anterior (RCCENC1) se siguen restaurando. Usa COPIAS de la instalación de
   pruebas (no toca su base). Uso: php pruebas/v1970_respaldo_datos.php <srv> */
$srv = realpath($argv[1]);
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$tmp = sys_get_temp_dir() . '/rcc_b4_' . getmypid();
$copia = function ($nom, $base = true) use ($srv, $tmp) { $d = $tmp . '/' . $nom; @mkdir($tmp, 0700, true); shell_exec('cp -R ' . escapeshellarg($srv) . ' ' . escapeshellarg($d));
  $cfg = file_get_contents($d . '/config.local.php'); preg_match("#sqlite:([^']+)#", $cfg, $m); $db0 = $m[1]; $nb = $d . '/datos/' . $nom . '.sqlite';
  if ($base) { @copy($db0, $nb); foreach (['-wal', '-shm'] as $x) if (is_file($db0 . $x)) @copy($db0 . $x, $nb . $x); }
  file_put_contents($d . '/config.local.php', str_replace($db0, $nb, $cfg)); foreach (glob($d . '/datos/respaldos/rcc-*') ?: [] as $f) @unlink($f); return $d; };
$sh = function ($d, $code, $mem = '256M', $env = '') { $f = $d . '/_b4.php'; file_put_contents($f, "<?php\nchdir(__DIR__); require 'lib/auth.php'; require_once 'lib/almacen.php'; require_once 'lib/respaldo.php';\n" . $code);
  $o = (string) shell_exec($env . 'php -d memory_limit=' . $mem . ' ' . escapeshellarg($f) . ' 2>&1'); @unlink($f); return $o; };
$J = fn($o) => json_decode((string) substr($o, (int) strpos($o, '{')), true);
try {
  /* 1) formato y compatibilidad (copia chica) */
  $a = $copia('a');
  $o = $J($sh($a, '$nd = respaldo_crear("b4"); $f = respaldo_dir() . "/" . $nd; $j = respaldo_leer_gz(file_get_contents($f));
    echo json_encode(["nd" => $nd, "mag" => file_get_contents($f, false, null, 0, 7), "docs" => count($j["docs"]), "base" => (int) q1("SELECT COUNT(*) n FROM docs WHERE eliminado=0")["n"], "u" => count($j["usuarios"]), "hu" => ($j["clave_huella"] ?? "") === respaldo_huella(), "fotos" => isset($j["fotos"]), "probar" => respaldo_probar($nd)["ok"]]);'));
  $T('BAK-04 el respaldo de datos nuevo usa el formato por bloques (RCCENC2)', ($o['mag'] ?? '') === 'RCCENC2');
  $T('…trae todos los documentos, usuarios, fotos y la huella de la clave', ($o['docs'] ?? -1) === ($o['base'] ?? -2) && ($o['u'] ?? 0) > 0 && !empty($o['hu']) && !empty($o['fotos']));
  $T('…y la prueba de restauración automática lo reconoce', !empty($o['probar']));
  $e = $J($sh($a, '$f = respaldo_dir() . "/' . $o['nd'] . '"; $b = file_get_contents($f); $r = [];
    $x = $b; $x[(int) (strlen($x) / 2)] = chr(ord($x[(int) (strlen($x) / 2)]) ^ 1); $t = $f . ".alt"; file_put_contents($t, $x); try { respaldo2_recorrer($t, null); $r["alt"] = "abrio"; } catch (Throwable $e) { $r["alt"] = $e->getMessage(); }
    file_put_contents($t, substr($b, 0, -50)); try { respaldo2_recorrer($t, null); $r["corto"] = "abrio"; } catch (Throwable $e) { $r["corto"] = $e->getMessage(); } @unlink($t);
    echo json_encode($r);'));
  $T('BAK-04 un respaldo alterado se rechaza', isset($e['alt']) && $e['alt'] !== 'abrio');
  $T('BAK-04 un respaldo cortado se rechaza', isset($e['corto']) && $e['corto'] !== 'abrio');
  $x = $J($sh($a, 'try { respaldo2_recorrer(respaldo_dir() . "/' . $o['nd'] . '", null); echo json_encode(["r" => "abrio"]); } catch (Throwable $e) { echo json_encode(["r" => $e->getMessage()]); }', '256M', 'RCC_CLAVE_MAESTRA=' . escapeshellarg('b64:' . base64_encode(random_bytes(32))) . ' '));
  $T('BAK-04 con otra clave maestra no se abre y dice la huella que necesita', isset($x['r']) && strpos($x['r'], 'otra clave maestra') !== false);
  // formato anterior (RCCENC1): se sigue restaurando
  $v1 = $J($sh($a, '$b = respaldo_cifrar(respaldo_gz_por_partes()); $j = respaldo_leer_gz($b); doc_put("servicios/b4viejo", ["numero" => "X"], "t"); $nr = respaldo_restaurar($j, "prueba");
    echo json_encode(["mag" => substr($b, 0, 7), "borrado" => doc_get("servicios/b4viejo") === null, "nr" => $nr]);'));
  $T('compatibilidad: un respaldo RCCENC1 (1.9.69 y anteriores) se sigue abriendo y restaurando', ($v1['mag'] ?? '') === 'RCCENC1' && !empty($v1['borrado']));
  /* 2) si la restauración falla a la mitad, no queda nada a medias */
  $r = $J($sh($a, '$antes = (int) q1("SELECT COUNT(*) n FROM docs WHERE eliminado=0")["n"]; $u0 = (int) q1("SELECT COUNT(*) n FROM usuarios")["n"];
    // respaldo armado a mano con el mismo usuario dos veces al final (choca la clave primaria a mitad de la restauración)
    $f = respaldo_dir() . "/rcc-20000101-000000-mal.rccenc"; $k = respaldo_clave(); $L = [["meta" => ["sistema" => "rastreo-carga-critica", "version" => 2, "creado" => gmdate("c"), "clave_huella" => respaldo_huella()]], ["d" => "servicios/b4mitad", "v" => ["numero" => "M"]], ["u" => ["id" => "b4u", "rol" => "operador", "usuario" => "b4u", "cedula" => null, "clave_hash" => "", "nombre" => "x", "activo" => 1, "creado" => 1]], ["u" => ["id" => "b4u", "rol" => "operador", "usuario" => "b4u", "cedula" => null, "clave_hash" => "", "nombre" => "x", "activo" => 1, "creado" => 1]]];
    $s = ""; $h = hash_init("sha256"); foreach ($L as $x) { $l = json_encode($x) . "\n"; hash_update($h, $l); $s .= $l; } $s .= json_encode(["fin" => true, "n" => ["docs" => 1, "usuarios" => 2, "fotos" => 0], "lista" => hash_final($h)]) . "\n";
    $iv = random_bytes(12); $tag = ""; $c = openssl_encrypt(gzcompress($s), "aes-256-gcm", $k, OPENSSL_RAW_DATA, $iv, $tag, "RCCENC2"); file_put_contents($f, "RCCENC2" . respaldo_huella() . pack("N", strlen($c)) . $iv . $tag . $c);
    $err = ""; try { respaldo2_restaurar($f, "prueba"); } catch (Throwable $e) { $err = $e->getMessage(); } @unlink($f);
    echo json_encode(["err" => $err, "igual" => (int) q1("SELECT COUNT(*) n FROM docs WHERE eliminado=0")["n"] === $antes + 1 /* +1: el respaldo previo no es un doc */ || (int) q1("SELECT COUNT(*) n FROM docs WHERE eliminado=0")["n"] === $antes, "mitad" => doc_get("servicios/b4mitad") === null, "u" => (int) q1("SELECT COUNT(*) n FROM usuarios")["n"] === $u0]);'));
  $T('BAK-04 una restauración que falla a la mitad no deja nada: ni el documento, ni el usuario, ni borra los actuales', ($r['err'] ?? '') !== '' && !empty($r['mitad']) && !empty($r['u']) && !empty($r['igual']));
  /* 3) base grande (40.000 documentos ≈ 60 MB) con PHP limitado a 64 MB */
  $g = $copia('g');
  $sh($g, '$t = ahora_ms(); db()->beginTransaction(); $txt = str_repeat("Lorem ipsum dolor sit amet, reporte de ruta con datos de prueba. ", 22);
    for ($i = 0; $i < 40000; $i++) q("INSERT INTO docs (path, coll, data, rev, actualizado, eliminado) VALUES (?,?,?,?,?,0)", ["servicios/b4g" . $i . "/reportes/r", "servicios/b4g" . $i . "/reportes", json_encode(["n" => $i, "texto" => bin2hex(random_bytes(700))]), $i + 1, $t]);
    db()->commit(); echo "ok";');
  $c = $J($sh($g, '$nd = respaldo_crear("grande"); echo json_encode(["nd" => $nd, "mb" => round(filesize(respaldo_dir() . "/" . $nd) / 1048576, 1), "docs" => (int) q1("SELECT COUNT(*) n FROM docs WHERE eliminado=0")["n"], "pico" => memory_get_peak_usage(true)]);', '64M'));
  $mb = fn($b) => round($b / 1048576, 1);
  $T('BAK-04 base de 40.000 documentos respaldada con PHP limitado a 64 MB (pico ' . $mb($c['pico'] ?? 0) . ' MB)', is_array($c) && !empty($c['nd']) && ($c['pico'] ?? 1e12) < 40 * 1048576 && ($c['docs'] ?? 0) > 40000);
  // instalación VACÍA (base nueva) y restauración por partes con 64 MB
  $v = $copia('v', false); @mkdir($v . '/datos/respaldos', 0770, true); $sh($v, 'crear_esquema(); echo "ok";'); copy($g . '/datos/respaldos/' . $c['nd'], $v . '/datos/respaldos/' . $c['nd']); copy($g . '/datos/.clave_maestra', $v . '/datos/.clave_maestra');
  $rr = $J($sh($v, '$antes = (int) q1("SELECT COUNT(*) n FROM docs WHERE eliminado=0")["n"]; $nr = respaldo2_restaurar(respaldo_dir() . "/' . $c['nd'] . '", "prueba");
    $d = doc_get("servicios/b4g39999/reportes/r"); echo json_encode(["antes" => $antes, "docs" => (int) q1("SELECT COUNT(*) n FROM docs WHERE eliminado=0")["n"], "ult" => $d["n"] ?? null, "u" => (int) q1("SELECT COUNT(*) n FROM usuarios")["n"], "pico" => memory_get_peak_usage(true)]);', '64M'));
  $T('BAK-04 restaurado en una instalación vacía con 64 MB (pico ' . $mb($rr['pico'] ?? 0) . ' MB): los ' . ($c['docs'] ?? '?') . ' documentos y los usuarios', is_array($rr) && ($rr['antes'] ?? -1) === 0 && ($rr['docs'] ?? 0) === ($c['docs'] ?? -1) && ($rr['ult'] ?? null) === 39999 && ($rr['u'] ?? 0) > 0 && ($rr['pico'] ?? 1e12) < 48 * 1048576);
  echo "      (archivo de " . ($c['mb'] ?? '?') . " MB comprimido)\n";
} finally { if (is_dir($tmp)) shell_exec('rm -rf ' . escapeshellarg($tmp)); }
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
