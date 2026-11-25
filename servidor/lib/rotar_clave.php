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
/* Recorre un valor JSON y vuelve a cifrar cada texto «enc:v1:». Devuelve el valor nuevo y suma en $n los cambiados. Si un valor no abre
   con la clave actual: en la base ($estricto) se cancela todo; dentro de un respaldo (1.9.72) se deja como está y se cuenta en $malos
   (puede venir de una rotación anterior a 1.9.72, que no cambiaba los valores de adentro). */
function rk_json($v, $ko, $kn, &$n, $estricto = true, &$malos = null) {
    if (is_string($v) && strncmp($v, 'enc:v1:', 7) === 0) { $p = rk_dec($v, $ko);
        if ($p === null) { if ($estricto) throw new RuntimeException('un valor cifrado no abre con la clave actual'); $malos = (int) $malos + 1; return $v; }
        $n++; return rk_enc($p, $kn); }
    if (is_array($v)) { foreach ($v as $i => $x) $v[$i] = rk_json($x, $ko, $kn, $n, $estricto, $malos); }
    return $v;
}
/* Valor de texto de un ajuste: cifrado directo, o JSON con valores cifrados adentro. Si no cambia nada, devuelve el texto idéntico. */
function rk_texto($v, $ko, $kn, &$n, $estricto = true, &$malos = null) {
    $v = (string) $v; if (strncmp($v, 'enc:v1:', 7) === 0) return rk_json($v, $ko, $kn, $n, $estricto, $malos);
    if (strpos($v, '"enc:v1:') === false) return $v; $j = json_decode($v, true); if (!is_array($j)) return $v;
    $n0 = $n; $j2 = rk_json($j, $ko, $kn, $n, $estricto, $malos); return $n > $n0 ? json_encode($j2, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $v;
}
/* Un registro del respaldo (documento, usuario, ajuste o chat) con sus secretos vueltos a cifrar. */
function rk_registro($x, $ko, $kn, &$n, &$malos) {
    if (isset($x['a']) && is_array($x['a'])) { $x['a'][1] = rk_texto($x['a'][1], $ko, $kn, $n, false, $malos); return $x; }
    return rk_json($x, $ko, $kn, $n, false, $malos);
}
/* 1.9.72 (INF-05): respaldo de datos por bloques (RCCENC2) reescrito entero: además de la envoltura, los secretos de ADENTRO (ajustes,
   app de códigos, documentos) pasan a la clave nueva; si no, al restaurar un respaldo después de rotar, esos secretos no abrirían.
   Se lee con la verificación completa (bloques, orden, final) y se escribe con la lista de líneas recalculada. */
function rk_rccenc2($src, $dst, $ko, $kn, &$n, &$malos) {
    $rn = rk_resp($kn); $hn = rk_huella($kn); $F = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    $out = fopen($dst, 'wb'); if (!$out) throw new RuntimeException('no se pudo escribir ' . basename($dst)); $buf = ''; $lista = hash_init('sha256');
    $flush = function ($todo) use (&$buf, $out, $rn) { while (strlen($buf) >= RESP2_BLOQUE || ($todo && $buf !== '')) { $pt = gzcompress(substr($buf, 0, RESP2_BLOQUE), 6); $buf = (string) substr($buf, RESP2_BLOQUE);
        $iv = random_bytes(12); $tag = ''; $c = openssl_encrypt($pt, 'aes-256-gcm', $rn, OPENSSL_RAW_DATA, $iv, $tag, 'RCCENC2'); if ($c === false) throw new RuntimeException('no se pudo cifrar'); fwrite($out, pack('N', strlen($c)) . $iv . $tag . $c); } };
    try {
        fwrite($out, 'RCCENC2' . $hn);
        $fin = respaldo2_recorrer($src, function ($x) use (&$buf, $flush, $lista, $F, $ko, $kn, $hn, &$n, &$malos) {
            if (isset($x['meta'])) $x['meta']['clave_huella'] = $hn; else $x = rk_registro($x, $ko, $kn, $n, $malos);
            $l = json_encode($x, $F) . "\n"; hash_update($lista, $l); $buf .= $l; $flush(false); }, rk_resp($ko));
        $fin['lista'] = hash_final($lista); $buf .= json_encode($fin, $F) . "\n"; $flush(true);
        if (fflush($out) && function_exists('fsync')) @fsync($out);
    } finally { fclose($out); }
}
function rk_rccenc($b, $ko, $kn) {
    if (strncmp($b, 'RCCENC1', 7) !== 0) return null; // respaldo antiguo sin cifrar: no depende de la clave
    $p = openssl_decrypt(substr($b, 35), 'aes-256-gcm', rk_resp($ko), OPENSSL_RAW_DATA, substr($b, 7, 12), substr($b, 19, 16), 'RCCENC1');
    if ($p === false) throw new RuntimeException('un respaldo de datos no abre con la clave actual');
    // 1.9.72 (INF-05): también los secretos de adentro
    $g = @gzdecode($p); $j = $g !== false ? json_decode($g, true) : null; $n = 0; $malos = 0;
    if (is_array($j) && isset($j['docs'])) { foreach (['docs', 'usuarios', 'telegram'] as $c) if (isset($j[$c]) && is_array($j[$c])) $j[$c] = rk_json($j[$c], $ko, $kn, $n, false, $malos);
        if (isset($j['ajustes']) && is_array($j['ajustes'])) foreach ($j['ajustes'] as $k => $v) $j['ajustes'][$k] = rk_texto($v, $ko, $kn, $n, false, $malos);
        if ($n) $p = gzencode(json_encode($j, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 6); }
    $GLOBALS['rk_int'] = ($GLOBALS['rk_int'] ?? 0) + $n; $GLOBALS['rk_malos'] = ($GLOBALS['rk_malos'] ?? 0) + $malos;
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
/* ---------- 1.9.72 (INF-05): rotación segura ante fallos parciales ----------
   Antes, si el proceso se cortaba (corte de luz, memoria, Ctrl+C, disco lleno) DESPUÉS de guardar la base con la clave nueva y ANTES de
   reemplazar el archivo de la clave, config.local.php o los respaldos, quedaba una mezcla de claves sin forma de arreglarla: los secretos
   no abrían. Además la web y el cron seguían trabajando durante la rotación y podían guardar valores con la clave vieja o pisar un
   documento que se estaba volviendo a cifrar.
   Ahora:
   1. Se escribe un diario (datos/.rotacion.json). Mientras exista, la web y el cron responden «mantenimiento» (503) y no escriben.
   2. Todo lo nuevo se prepara aparte (*.rotando, clave en .nueva, con fsync) y se verifica con la clave nueva.
   3. PUNTO DE CONFIRMACIÓN ÚNICO: la transacción de la base, que guarda además la marca «clave_rot_id» = id del diario.
   4. Después solo quedan renombres atómicos (archivo por archivo), que se pueden repetir.
   Si se corta en cualquier punto, «php cli/clave_maestra.php recuperar» mira la marca: si la base NO se confirmó, deshace todo (queda la
   clave anterior); si se confirmó, termina los renombres (queda la nueva). Nunca queda una mezcla. */
function rk_escribir($f, $data) { $h = @fopen($f, 'wb'); if (!$h) return false; $ok = fwrite($h, $data) === strlen($data); $ok = fflush($h) && $ok; if (function_exists('fsync')) @fsync($h); fclose($h); return $ok; }
function rk_diario_guardar(array $J) { $f = rotacion_diario(); if (!rk_escribir($f . '.tmp', json_encode($J, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))) throw new RuntimeException('no se pudo escribir el diario de la rotación');
    @chmod($f . '.tmp', 0600); if (!rename($f . '.tmp', $f)) throw new RuntimeException('no se pudo escribir el diario de la rotación'); }
function rk_diario_leer() { $f = rotacion_diario(); if (!is_file($f)) return null; $J = json_decode((string) file_get_contents($f), true);
    if (!is_array($J) || empty($J['id'])) throw new RuntimeException('El diario de la rotación (datos/.rotacion.json) está dañado: revíselo a mano antes de seguir.'); return $J; }
/* Solo para las pruebas: simula un corte del proceso en el punto indicado (RCC_PRUEBA_FALLOS=1 y RCC_ROT_FALLO=<punto>). */
function rk_falla($punto) { if (getenv('RCC_PRUEBA_FALLOS') === '1' && getenv('RCC_ROT_FALLO') === $punto) { fwrite(STDERR, "[prueba] corte simulado en: $punto\n"); exit(9); } }
function rk_es_bloques($f) { return substr($f, -7) === '.rccarc' || respaldo2_es($f); }
function rk_huella_archivo($f) { $h = @fopen($f, 'rb'); if (!$h) return ''; $m = fread($h, 7); $hu = (string) fread($h, 16); fclose($h); return in_array($m, ['RCCENC2', 'RCCARC1'], true) ? $hu : ''; }
/* Prepara la versión con la clave nueva de un respaldo en $t y la verifica. Devuelve false si no depende de la clave (respaldo viejo sin cifrar). */
function rk_preparar_respaldo($f, $t, $ko, $kn, array &$cuenta) {
    $n = 0; $malos = 0;
    if (substr($f, -7) === '.rccarc') rk_rccarc($f, $t, $ko, $kn);
    elseif (respaldo2_es($f)) { rk_rccenc2($f, $t, $ko, $kn, $n, $malos); respaldo2_recorrer($t, null, rk_resp($kn)); } // verificación completa con la nueva
    else { $GLOBALS['rk_int'] = 0; $GLOBALS['rk_malos'] = 0; $nb = rk_rccenc((string) file_get_contents($f), $ko, $kn); if ($nb === null) return false;
        if (!rk_escribir($t, $nb)) throw new RuntimeException('no se pudo escribir ' . basename($t)); $n = $GLOBALS['rk_int']; $malos = $GLOBALS['rk_malos'];
        if (openssl_decrypt(substr($nb, 35), 'aes-256-gcm', rk_resp($kn), OPENSSL_RAW_DATA, substr($nb, 7, 12), substr($nb, 19, 16), 'RCCENC1') === false) throw new RuntimeException('verificación: ' . basename($f)); }
    if (substr($f, -7) === '.rccarc' && rk_huella_archivo($t) !== rk_huella($kn)) throw new RuntimeException('verificación: ' . basename($f));
    $cuenta['respaldos']++; $cuenta['internos'] += $n; $cuenta['sin_abrir'] += $malos; return true;
}
/* Deshace una rotación NO confirmada: borra lo preparado. La base, la clave, config.local.php y los respaldos siguen como estaban. */
function rk_deshacer(array $J) {
    foreach ((array) ($J['respaldos'] ?? []) as $f) @unlink($f . '.rotando');
    foreach (array_merge(glob(respaldo_dir() . '/*.rotando') ?: []) as $t) @unlink($t);
    if (!empty($J['config'])) @unlink($J['config'] . '.rotando');
    if (!empty($J['archivo_clave'])) @unlink($J['archivo_clave'] . '.nueva');
    @unlink(rotacion_diario());
}
/* Termina una rotación CONFIRMADA: renombres atómicos, repetibles. $ko/$kn solo en la corrida en vivo (para rotar respaldos que hayan
   aparecido durante la rotación). Devuelve 'completada' o 'esperando_variable'. */
function rk_completar(array $J, callable $log, $ko = null, $kn = null, array &$cuenta = []) {
    if (($J['modo'] ?? '') === 'archivo' && !empty($J['archivo_clave']) && is_file($J['archivo_clave'] . '.nueva')) {
        if (!rename($J['archivo_clave'] . '.nueva', $J['archivo_clave'])) throw new RuntimeException('no se pudo reemplazar la clave; repita: php cli/clave_maestra.php recuperar'); @chmod($J['archivo_clave'], 0600); }
    if (!empty($J['config']) && is_file($J['config'] . '.rotando')) { if (!rename($J['config'] . '.rotando', $J['config'])) throw new RuntimeException('no se pudo reemplazar config.local.php; repita: php cli/clave_maestra.php recuperar'); @chmod($J['config'], 0640); }
    $i = 0; foreach ((array) ($J['respaldos'] ?? []) as $f) if (is_file($f . '.rotando')) { if (!rename($f . '.rotando', $f)) throw new RuntimeException('no se pudo reemplazar ' . basename($f) . '; repita: php cli/clave_maestra.php recuperar'); if (++$i === 1) rk_falla('mitad_respaldos'); }
    // respaldos con la clave anterior que aparecieron durante la rotación (p. ej. un cron que ya estaba corriendo)
    $viejos = array_values(array_filter(array_merge(respaldo_glob(), respaldo_arc_glob()), fn($f) => rk_huella_archivo($f) === (string) $J['huella_vieja']));
    if ($viejos && $ko !== null) { foreach ($viejos as $f) { if (rk_preparar_respaldo($f, $f . '.rotando', $ko, $kn, $cuenta)) rename($f . '.rotando', $f); } $viejos = []; }
    if ($viejos) $log('ATENCIÓN: ' . count($viejos) . ' respaldo(s) quedaron con la clave anterior (se crearon durante la rotación): ' . implode(', ', array_map('basename', $viejos)) . '. Ábralos con la clave anterior o bórrelos.');
    if (($J['modo'] ?? '') === 'variable' && rk_huella(clave_maestra()) !== (string) $J['huella_nueva']) {
        if (($J['fase'] ?? '') !== 'esperando_variable') { $J['fase'] = 'esperando_variable'; rk_diario_guardar($J); }
        return 'esperando_variable'; }
    @unlink(rotacion_diario()); return 'completada';
}
/* Recuperación después de un corte. Se llama desde la consola (php cli/clave_maestra.php recuperar). */
function rotacion_recuperar(callable $log) {
    $J = rk_diario_leer(); if (!$J) return 'sin_pendiente';
    if ((string) ajuste('clave_rot_id', '') !== (string) $J['id']) {
        rk_deshacer($J); $log('La rotación ' . $J['id'] . ' no llegó a confirmarse en la base: se deshizo. Todo sigue con la clave anterior (huella ' . $J['huella_vieja'] . ').'); return 'deshecha'; }
    $r = rk_completar($J, $log);
    $log($r === 'completada' ? 'La rotación ' . $J['id'] . ' ya estaba confirmada en la base: se terminó. Clave nueva: huella ' . $J['huella_nueva'] . '.'
        : 'La rotación está confirmada. Falta poner la clave nueva (huella ' . $J['huella_nueva'] . ') en RCC_CLAVE_MAESTRA y reiniciar: hasta entonces el sistema responde «mantenimiento».');
    return $r;
}

/* $kn: clave nueva (32 bytes). $archivo: datos/.clave_maestra si la clave vive en ese archivo, o null si va por la variable RCC_CLAVE_MAESTRA
   (entonces el dueño pone la nueva en la variable al terminar). */
function rotar_clave_maestra($kn, ?string $archivo, callable $log) {
    if (strlen($kn) !== 32) throw new RuntimeException('La clave nueva debe tener 32 bytes.');
    if (is_file(rotacion_diario())) throw new RuntimeException('Hay una rotación sin terminar. Ejecute primero: php cli/clave_maestra.php recuperar');
    $ko = clave_maestra(); if (hash_equals($ko, $kn)) throw new RuntimeException('La clave nueva es igual a la actual.');
    $log('Clave actual: huella ' . rk_huella($ko) . ' · nueva: huella ' . rk_huella($kn));
    $cf = realpath(__DIR__ . '/..') . '/config.local.php';
    $J = ['id' => bin2hex(random_bytes(8)), 'fase' => 'preparando', 'creado' => gmdate('c'), 'huella_vieja' => rk_huella($ko), 'huella_nueva' => rk_huella($kn),
        'modo' => $archivo === null ? 'variable' : 'archivo', 'archivo_clave' => $archivo, 'config' => is_file($cf) ? $cf : null, 'respaldos' => []];
    rk_diario_guardar($J); // desde aquí la web y el cron responden «mantenimiento»
    $log('Sistema en mantenimiento mientras dura la rotación.');
    usleep(max(0, (int) (getenv('RCC_ROT_ESPERA_MS') !== false ? getenv('RCC_ROT_ESPERA_MS') : 3000)) * 1000); // terminan las peticiones que ya estaban en curso
    $cuenta = ['base' => 0, 'config' => 0, 'respaldos' => 0, 'internos' => 0, 'sin_abrir' => 0]; $tmp = []; $prevF = '';
    try {
        // 1) se descifra TODO lo de la base con la clave actual y se comprueba (si algo no abre, se cancela sin cambios)
        $filas = [];
        foreach (q("SELECT clave, valor FROM ajustes WHERE valor LIKE 'enc:v1:%' OR valor LIKE '%\"enc:v1:%'")->fetchAll() as $r) {
            $n = 0; $nv = rk_texto($r['valor'], $ko, $kn, $n); if ($n) { $filas[] = ['UPDATE ajustes SET valor=? WHERE clave=?', [$nv, $r['clave']]]; $cuenta['base'] += $n; } }
        foreach (q("SELECT id, totp FROM usuarios WHERE totp LIKE 'enc:v1:%'")->fetchAll() as $r) { $n = 0; $filas[] = ['UPDATE usuarios SET totp=? WHERE id=?', [rk_json($r['totp'], $ko, $kn, $n), $r['id']]]; $cuenta['base'] += $n; }
        foreach (q("SELECT path, data FROM docs WHERE data LIKE '%\"enc:v1:%'")->fetchAll() as $r) { $n = 0; $j = json_decode((string) $r['data'], true); if (!is_array($j)) continue;
            $nj = rk_json($j, $ko, $kn, $n); if ($n) { $filas[] = ['UPDATE docs SET data=? WHERE path=?', [json_encode($nj, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $r['path']]]; $cuenta['base'] += $n; } }
        $cfgNuevo = null;
        if ($J['config']) { $c = cfg_archivo(true); $n = 0; $c2 = rk_json($c, $ko, $kn, $n); if ($n) { $cfgNuevo = "<?php\n// Configuración del servidor. No la comparta. Los secretos van cifrados (AES-256-GCM).\nreturn " . var_export($c2, true) . ";\n"; $cuenta['config'] = $n; } }
        // 2) respaldo previo con la clave VIEJA, fuera de la lista de respaldos (red de seguridad si la clave nueva se pierde): bórrelo al comprobar
        $prev = respaldo_crear('antesrotar'); $prevF = respaldo_dir() . '/' . $prev . '.clave-anterior'; rename(respaldo_dir() . '/' . $prev, $prevF); @chmod($prevF, 0600);
        $log('Respaldo previo con la clave actual: ' . basename($prevF));
        // 3) todo lo nuevo, aparte y verificado con la clave nueva
        foreach (array_merge(respaldo_glob(), respaldo_arc_glob()) as $f) if (rk_preparar_respaldo($f, $f . '.rotando', $ko, $kn, $cuenta)) $tmp[] = $f;
        foreach ($filas as [, $p]) { $n = 0; rk_texto($p[0], $kn, $kn, $n); } // cada valor nuevo abre con la clave nueva (si no, lanza error)
        if ($cfgNuevo !== null && !rk_escribir($J['config'] . '.rotando', $cfgNuevo)) throw new RuntimeException('no se pudo escribir config.local.php');
        if ($archivo !== null && !rk_escribir($archivo . '.nueva', base64_encode($kn))) throw new RuntimeException('no se pudo escribir la clave nueva');
        if ($archivo !== null) @chmod($archivo . '.nueva', 0600);
        $J['fase'] = 'lista'; $J['respaldos'] = $tmp; if ($cfgNuevo === null) $J['config'] = null; rk_diario_guardar($J);
        rk_falla('antes_de_confirmar');
        // 4) PUNTO DE CONFIRMACIÓN: la base, en una sola transacción, con la marca de esta rotación
        $tx = tx_ini(); try { foreach ($filas as [$sql, $p]) q($sql, $p); ajuste_guardar('clave_rot_id', $J['id']); if ($tx) tx_ok(); } catch (Throwable $e) { if ($tx) tx_mal(); throw $e; }
    } catch (Throwable $e) {
        rk_deshacer($J);
        throw new RuntimeException('Rotación cancelada, no se cambió nada: ' . $e->getMessage());
    }
    $J['fase'] = 'confirmada'; try { rk_diario_guardar($J); } catch (Throwable $e) {} // si falla, la marca en la base manda
    rk_falla('tras_confirmar');
    $estado = rk_completar($J, $log, $ko, $kn, $cuenta);
    try { auditar('clave_maestra_rotada', 'huella ' . rk_huella($ko) . ' → ' . rk_huella($kn) . ' · ' . json_encode($cuenta), null, 'critico'); } catch (Throwable $e) {}
    return $cuenta + ['huella_vieja' => rk_huella($ko), 'huella_nueva' => rk_huella($kn), 'respaldo_previo' => basename($prevF), 'estado' => $estado];
}
