<?php
/* 1.9.69 (auditoría INF-03, pendiente de 1.9.68): ROTACIÓN DE LA CLAVE MAESTRA en el lugar, sin reinstalar.
   Vuelve a cifrar con la clave nueva todo lo que la clave maestra protege:
     · valores «enc:v1:» de la base (ajustes, usuarios.totp y cualquier documento que los tenga) y los secretos de config.local.php;
     · los respaldos de datos (.rccenc) y de archivos (.rccarc) de datos/respaldos (así los respaldos viejos siguen abriéndose).
   Orden seguro: 1) respaldo con la clave vieja; 2) se descifra TODO con la vieja y se comprueba (si algo no abre, no se cambia nada);
   3) se escribe lo nuevo en archivos temporales y en una transacción; 4) se verifica que todo abre con la nueva; 5) recién entonces se
   reemplazan los archivos y se guarda la clave nueva. Si falla en el medio, la base vuelve atrás y los archivos quedan como estaban.
   Se usa por consola: php cli/clave_maestra.php rotar (ver docs/RESPALDOS.md). */
require_once __DIR__ . '/respaldo.php';

function rk_enc($txt, $k) { $iv = random_bytes(12); $tag = ''; $c = openssl_encrypt((string) $txt, 'aes-256-gcm', $k, OPENSSL_RAW_DATA, $iv, $tag); return 'enc:v1:' . base64_encode($iv . $tag . $c); }
function rk_dec($v, $k) { $b = base64_decode(substr((string) $v, 7), true); if ($b === false || strlen($b) < 29) return null;
    $p = openssl_decrypt(substr($b, 28), 'aes-256-gcm', $k, OPENSSL_RAW_DATA, substr($b, 0, 12), substr($b, 12, 16)); return $p === false ? null : $p; }
function rk_resp($k) { return hash_hmac('sha256', 'custodiapp-respaldo-v1', $k, true); }
function rk_huella($k) { return substr(hash('sha256', 'huella|' . rk_resp($k)), 0, 16); }
/* Recorre un valor JSON y vuelve a cifrar cada texto «enc:v1:». Devuelve [valor nuevo, cuántos]. Lanza error si uno no abre. */
function rk_json($v, $ko, $kn, &$n) {
    if (is_string($v) && strncmp($v, 'enc:v1:', 7) === 0) { $p = rk_dec($v, $ko); if ($p === null) throw new RuntimeException('un valor cifrado no abre con la clave actual'); $n++; return rk_enc($p, $kn); }
    if (is_array($v)) { foreach ($v as $i => $x) $v[$i] = rk_json($x, $ko, $kn, $n); }
    return $v;
}
function rk_rccenc($b, $ko, $kn) {
    if (strncmp($b, 'RCCENC1', 7) !== 0) return null; // respaldo antiguo sin cifrar: no depende de la clave
    $p = openssl_decrypt(substr($b, 35), 'aes-256-gcm', rk_resp($ko), OPENSSL_RAW_DATA, substr($b, 7, 12), substr($b, 19, 16), 'RCCENC1');
    if ($p === false) throw new RuntimeException('un respaldo de datos no abre con la clave actual');
    $iv = random_bytes(12); $tag = ''; $c = openssl_encrypt($p, 'aes-256-gcm', rk_resp($kn), OPENSSL_RAW_DATA, $iv, $tag, 'RCCENC1');
    return 'RCCENC1' . $iv . $tag . $c;
}
/* .rccarc por bloques: se descifra cada bloque con la vieja y se cifra con la nueva (mismo flujo, nueva huella en la cabecera). */
function rk_rccarc($src, $dst, $ko, $kn, $mag = 'RCCARC1') { // 1.9.70: también el respaldo de datos por bloques (RCCENC2)
    $in = fopen($src, 'rb'); $out = fopen($dst, 'wb'); if (!$in || !$out) throw new RuntimeException('no se pudo abrir ' . basename($src));
    try {
        if (fread($in, 7) !== $mag) throw new RuntimeException(basename($src) . ' no es un respaldo por bloques');
        if (fread($in, 16) !== rk_huella($ko)) throw new RuntimeException(basename($src) . ' es de otra clave maestra (no se toca)');
        fwrite($out, $mag . rk_huella($kn)); $ro = rk_resp($ko); $rn = rk_resp($kn);
        while (($l = fread($in, 4)) !== '' && $l !== false) {
            if (strlen($l) < 4) throw new RuntimeException(basename($src) . ' está cortado');
            $len = unpack('N', $l)[1]; $iv = fread($in, 12); $tag = fread($in, 16); $c = ''; while (strlen($c) < $len && !feof($in)) $c .= fread($in, $len - strlen($c));
            $p = openssl_decrypt($c, 'aes-256-gcm', $ro, OPENSSL_RAW_DATA, $iv, $tag, $mag); if ($p === false) throw new RuntimeException(basename($src) . ' está dañado');
            $iv2 = random_bytes(12); $t2 = ''; $c2 = openssl_encrypt($p, 'aes-256-gcm', $rn, OPENSSL_RAW_DATA, $iv2, $t2, $mag); fwrite($out, pack('N', strlen($c2)) . $iv2 . $t2 . $c2);
        }
    } finally { fclose($in); fclose($out); }
}
/* $kn: clave nueva (32 bytes). $archivo: datos/.clave_maestra si la clave vive en ese archivo, o null si va por la variable RCC_CLAVE_MAESTRA
   (entonces el dueño pone la nueva en la variable al terminar). */
function rotar_clave_maestra($kn, ?string $archivo, callable $log) {
    if (strlen($kn) !== 32) throw new RuntimeException('La clave nueva debe tener 32 bytes.');
    $ko = clave_maestra(); if (hash_equals($ko, $kn)) throw new RuntimeException('La clave nueva es igual a la actual.');
    $log('Clave actual: huella ' . rk_huella($ko) . ' · nueva: huella ' . rk_huella($kn));

    // 1) se descifra TODO con la clave actual y se comprueba antes de tocar nada (si algo no abre, se cancela sin cambios)
    try {
    $dir = respaldo_dir(); $tmp = []; $cuenta = ['base' => 0, 'config' => 0, 'respaldos' => 0];
    $filas = [];
    foreach (q("SELECT clave, valor FROM ajustes WHERE valor LIKE 'enc:v1:%' OR valor LIKE '%\"enc:v1:%'")->fetchAll() as $r) {
        $n = 0; $v = (string) $r['valor'];
        if (strncmp($v, 'enc:v1:', 7) === 0) $nv = rk_json($v, $ko, $kn, $n); else { $j = json_decode($v, true); if (!is_array($j)) continue; $nv = json_encode(rk_json($j, $ko, $kn, $n), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }
        if ($n) { $filas[] = ['UPDATE ajustes SET valor=? WHERE clave=?', [$nv, $r['clave']]]; $cuenta['base'] += $n; } }
    foreach (q("SELECT id, totp FROM usuarios WHERE totp LIKE 'enc:v1:%'")->fetchAll() as $r) { $n = 0; $filas[] = ['UPDATE usuarios SET totp=? WHERE id=?', [rk_json($r['totp'], $ko, $kn, $n), $r['id']]]; $cuenta['base'] += $n; }
    foreach (q("SELECT path, data FROM docs WHERE data LIKE '%\"enc:v1:%'")->fetchAll() as $r) { $n = 0; $j = json_decode((string) $r['data'], true); if (!is_array($j)) continue;
        $nj = rk_json($j, $ko, $kn, $n); if ($n) { $filas[] = ['UPDATE docs SET data=? WHERE path=?', [json_encode($nj, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $r['path']]]; $cuenta['base'] += $n; } }
    $cf = __DIR__ . '/../config.local.php'; $cfgNuevo = null;
    if (is_file($cf)) { $c = cfg_archivo(true); $n = 0; $c2 = rk_json($c, $ko, $kn, $n); if ($n) { $cfgNuevo = "<?php\n// Configuración del servidor. No la comparta. Los secretos van cifrados (AES-256-GCM).\nreturn " . var_export($c2, true) . ";\n"; $cuenta['config'] = $n; } }
    } catch (Throwable $e) { throw new RuntimeException('Rotación cancelada, no se cambió nada: ' . $e->getMessage()); }
    // 2) respaldo previo con la clave vieja
    // queda con la clave VIEJA y fuera de la lista de respaldos (red de seguridad si la clave nueva se pierde): bórrelo al comprobar
    $prev = respaldo_crear('antesrotar'); $prevF = respaldo_dir() . '/' . $prev . '.clave-anterior'; rename(respaldo_dir() . '/' . $prev, $prevF); @chmod($prevF, 0600);
    $log('Respaldo previo con la clave actual: ' . basename($prevF));
    try {
        foreach (array_merge(respaldo_glob(), respaldo_arc_glob()) as $f) {
            $t = $f . '.rotando'; $tmp[$f] = $t;
            if (substr($f, -7) === '.rccarc') rk_rccarc($f, $t, $ko, $kn);
            elseif (respaldo2_es($f)) rk_rccarc($f, $t, $ko, $kn, 'RCCENC2');
            else { $b = file_get_contents($f); $nb = rk_rccenc($b, $ko, $kn); if ($nb === null) { unset($tmp[$f]); continue; } file_put_contents($t, $nb, LOCK_EX); }
            $cuenta['respaldos']++; }
        // 3) verificación con la clave nueva antes de tocar nada
        foreach ($tmp as $f => $t) {
            if (substr($f, -7) === '.rccarc' || respaldo2_es($t)) { $in = fopen($t, 'rb'); fread($in, 7); $h = fread($in, 16); fclose($in); if ($h !== rk_huella($kn)) throw new RuntimeException('verificación: ' . basename($f)); }
            else { $b = file_get_contents($t); if (openssl_decrypt(substr($b, 35), 'aes-256-gcm', rk_resp($kn), OPENSSL_RAW_DATA, substr($b, 7, 12), substr($b, 19, 16), 'RCCENC1') === false) throw new RuntimeException('verificación: ' . basename($f)); } }
        foreach ($filas as [, $p]) { $v = $p[0]; $n = 0; if (strncmp($v, 'enc:v1:', 7) === 0) { if (rk_dec($v, $kn) === null) throw new RuntimeException('verificación de la base'); }
            else rk_json(json_decode($v, true), $kn, $kn, $n); }
        // 4) base en una transacción; config y respaldos se reemplazan; la clave nueva se guarda al final
        db()->beginTransaction(); foreach ($filas as [$sql, $p]) q($sql, $p);
        if ($cfgNuevo !== null) { $bk = $cf . '.antesrotar'; if (!copy($cf, $bk)) throw new RuntimeException('no se pudo copiar config.local.php'); if (file_put_contents($cf . '.rotando', $cfgNuevo, LOCK_EX) === false) throw new RuntimeException('no se pudo escribir config.local.php'); }
        if ($archivo !== null && file_put_contents($archivo . '.nueva', base64_encode($kn), LOCK_EX) === false) throw new RuntimeException('no se pudo escribir la clave nueva');
        db()->commit();
        if ($archivo !== null) { rename($archivo . '.nueva', $archivo); @chmod($archivo, 0600); } // la vieja no se deja en el disco (si se filtró, la rotación no serviría)
        if ($cfgNuevo !== null) { rename($cf . '.rotando', $cf); @chmod($cf, 0640); @unlink($cf . '.antesrotar'); }
        foreach ($tmp as $f => $t) rename($t, $f); $tmp = [];
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        foreach ($tmp as $t) @unlink($t); @unlink($cf . '.rotando'); if ($archivo !== null) @unlink($archivo . '.nueva');
        if (is_file($cf . '.antesrotar')) { @rename($cf . '.antesrotar', $cf); }
        throw new RuntimeException('Rotación cancelada, no se cambió nada: ' . $e->getMessage());
    }
    try { auditar('clave_maestra_rotada', 'huella ' . rk_huella($ko) . ' → ' . rk_huella($kn) . ' · ' . json_encode($cuenta), null, 'critico'); } catch (Throwable $e) {}
    return $cuenta + ['huella_vieja' => rk_huella($ko), 'huella_nueva' => rk_huella($kn), 'respaldo_previo' => basename($prevF)];
}
