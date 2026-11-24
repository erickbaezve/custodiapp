<?php
/* Copias de seguridad: un archivo .json.gz con todos los datos (servicios, reportes, usuarios, configuración).
   Se crea solo una vez al día (al usar el sistema o con la tarea programada cron.php) y se conservan 60 días (2 meses).
   1.9.68 (auditoría BAK-02): las fotos, audios y documentos van en un segundo archivo cifrado («respaldo de archivos», .rccarc), con la
   huella SHA-256 de cada uno y su registro de la tabla fotos; el respaldo de datos ahora también lleva esa tabla. Ver respaldo_archivos_*(). */
require_once __DIR__ . '/docs.php';

function respaldo_dir() {
    $d = __DIR__ . '/../datos/respaldos';
    if (!is_dir($d)) { @mkdir($d, 0770, true); @file_put_contents($d . '/.htaccess', "Require all denied\n"); @file_put_contents($d . '/index.html', ''); }
    return $d;
}
/* 1.6.50: los respaldos nuevos van cifrados con AES-256-GCM (extensión .rccenc). Los .json.gz antiguos se siguen listando y restaurando.
   Clave: derivada de la clave maestra (datos/.clave_maestra o la variable RCC_CLAVE_MAESTRA). Sin esa clave el respaldo NO se puede abrir:
   guarde una copia de la clave maestra fuera del servidor (ver docs/RESPALDOS.md). */
function respaldo_nombre_ok($n) { return (bool) preg_match('/^rcc-\d{8}-\d{6}(-[a-z]+)?\.(json\.gz|rccenc)$/', (string) $n); }
function respaldo_glob() { return array_merge(glob(respaldo_dir() . '/rcc-*.json.gz') ?: [], glob(respaldo_dir() . '/rcc-*.rccenc') ?: []); }
function respaldo_clave() { return hash_hmac('sha256', 'custodiapp-respaldo-v1', clave_maestra(), true); }
/* Formato: "RCCENC1" + iv(12) + tag(16) + datos gzip cifrados */
function respaldo_cifrar($gz) {
    $iv = random_bytes(12); $tag = '';
    $c = openssl_encrypt($gz, 'aes-256-gcm', respaldo_clave(), OPENSSL_RAW_DATA, $iv, $tag, 'RCCENC1');
    if ($c === false) throw new RuntimeException('No se pudo cifrar el respaldo.');
    return 'RCCENC1' . $iv . $tag . $c;
}
function respaldo_descifrar($b) {
    if (strncmp($b, 'RCCENC1', 7) !== 0) return $b; // respaldo antiguo sin cifrar
    $p = openssl_decrypt(substr($b, 35), 'aes-256-gcm', respaldo_clave(), OPENSSL_RAW_DATA, substr($b, 7, 12), substr($b, 19, 16), 'RCCENC1');
    if ($p === false) throw new RuntimeException('No se pudo descifrar el respaldo: fue creado con otra clave maestra o el archivo está dañado.');
    return $p;
}

function respaldo_datos() {
    $o = ['sistema' => 'rastreo-carga-critica', 'version' => 1, 'creado' => gmdate('c'), 'docs' => [], 'usuarios' => [], 'ajustes' => [], 'telegram' => [], 'fotos' => q('SELECT id, almacen, clave, tipo, bytes, autor, creado, carpeta FROM fotos')->fetchAll(), 'clave_huella' => respaldo_huella()];
    foreach (q('SELECT path, data FROM docs WHERE eliminado=0')->fetchAll() as $r) $o['docs'][$r['path']] = json_decode($r['data'], true);
    $o['usuarios'] = q('SELECT id, rol, usuario, cedula, clave_hash, nombre, activo, creado FROM usuarios')->fetchAll();
    foreach (q('SELECT clave, valor FROM ajustes')->fetchAll() as $r) if (strpos($r['clave'], 'lim:') !== 0) $o['ajustes'][$r['clave']] = $r['valor'];
    try { $o['telegram'] = q('SELECT * FROM telegram_chats')->fetchAll(); } catch (Throwable $e) {}
    return $o;
}

/* 1.6.70: el respaldo se escribe por partes a un archivo comprimido temporal (antes se armaba todo en memoria y con un año de datos
   —36.000 servicios y 360.000 reportes— se agotaban los 256 MB de PHP). Mismo formato que respaldo_datos(): se restaura igual. */
function respaldo_gz_por_partes() {
    $F = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES; $tmp = tempnam(respaldo_dir(), 'tmp'); $z = gzopen($tmp, 'wb6');
    if (!$z) throw new RuntimeException('No se pudo crear el archivo temporal del respaldo.');
    gzwrite($z, substr(json_encode(['sistema' => 'rastreo-carga-critica', 'version' => 1, 'creado' => gmdate('c')], $F), 0, -1) . ',"docs":{');
    $my = db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'; if ($my) db()->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false); // MySQL: fila por fila, sin cargar todo
    try { $st = db()->query('SELECT path, data FROM docs WHERE eliminado=0'); $n = 0;
        while ($r = $st->fetch(PDO::FETCH_ASSOC)) { $d = (string) $r['data']; if ($d === '') $d = 'null'; gzwrite($z, ($n++ ? ',' : '') . json_encode((string) $r['path'], $F) . ':' . $d); }
        $st->closeCursor();
    } finally { if ($my) db()->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true); }
    $o = ['usuarios' => q('SELECT id, rol, usuario, cedula, clave_hash, nombre, activo, creado FROM usuarios')->fetchAll(), 'ajustes' => [], 'telegram' => [], 'fotos' => q('SELECT id, almacen, clave, tipo, bytes, autor, creado, carpeta FROM fotos')->fetchAll(), 'clave_huella' => respaldo_huella()];
    foreach (q('SELECT clave, valor FROM ajustes')->fetchAll() as $r) if (strpos($r['clave'], 'lim:') !== 0) $o['ajustes'][$r['clave']] = $r['valor'];
    try { $o['telegram'] = q('SELECT * FROM telegram_chats')->fetchAll(); } catch (Throwable $e) {}
    gzwrite($z, '},' . substr(json_encode($o, $F), 1)); gzclose($z);
    $gz = file_get_contents($tmp); @unlink($tmp); return $gz;
}
function respaldo_crear($motivo = '') {
    $n = 'rcc-' . gmdate('Ymd-His') . ($motivo ? '-' . preg_replace('/[^a-z]/', '', strtolower($motivo)) : '') . '.rccenc';
    $gz = respaldo_cifrar(respaldo_gz_por_partes());
    if (@file_put_contents(respaldo_dir() . '/' . $n, $gz, LOCK_EX) === false) throw new RuntimeException('No se pudo escribir el respaldo en la carpeta datos/respaldos.');
    ajuste_guardar('respaldo_ultimo', (string) time());
    respaldo_podar();
    return $n;
}

/* Conserva 60 días (2 meses); después se borran. El respaldo de la instalación se guarda siempre. Devuelve cuántos borró. */
function respaldo_podar($simular = false) {
    $lim = time() - 60 * 86400; $n = 0; $b = 0;
    foreach (respaldo_glob() as $f) {
        if (strpos($f, '-instalacion') !== false || @filemtime($f) >= $lim) continue;
        $b += (int) @filesize($f); $n++; if (!$simular) @unlink($f);
    }
    return [$n, $b];
}

function respaldo_auto($conCorreo = true) {
    $u = (int) ajuste('respaldo_ultimo', 0); if ($u && gmdate('Ymd', $u - 5 * 3600) === gmdate('Ymd', time() - 5 * 3600)) return null; // una por día (hora de Colombia)
    try { $n = respaldo_crear('auto'); respaldo_externo($n); if ((int) (json_decode((string) ajuste('respaldo_prueba', ''), true)['t'] ?? 0) < time() - 6 * 86400) respaldo_probar($n); /* 1.8.6: copia externa diaria y prueba de restauración semanal */ if ($conCorreo) respaldo_enviar_semanal($n); return $n; } catch (Throwable $e) { error_log('[rcc] respaldo: ' . $e->getMessage()); return null; }
}

/* Cada 7 días envía el respaldo por correo a la empresa (responder-a, o el remitente). Se apaga con el ajuste respaldo_semanal=0. */
function respaldo_envio_modo() {
    $v = ajuste('respaldo_envio', ''); if (in_array($v, ['semanal', 'mensual', 'apagado'], true)) return $v;
    return ajuste('respaldo_semanal', '1') === '0' ? 'apagado' : 'semanal';
}
function respaldo_envio_para() { return trim((string) ajuste('respaldo_para', '')) ?: (cfg('responder_a') ?: (cfg('correo_remitente') ?: cfg('smtp_usuario'))); }
/* Devuelve vacío si se envió, un guion si no tocaba, o el motivo del fallo. */
function respaldo_enviar_semanal($n, $forzar = false) {
    try {
        $fr = respaldo_envio_modo();
        if ($fr === 'apagado') return '-';
        $dias = $fr === 'mensual' ? 30 : 7;
        // Recién instalado: el conteo de 7 días empieza hoy (no se envía correo en la primera sincronización)
        if (!$forzar && (int) ajuste('respaldo_mail_ultimo', 0) === 0) { ajuste_guardar('respaldo_mail_ultimo', (string) time()); return '-'; }
        if (!$forzar && (int) ajuste('respaldo_mail_ultimo', 0) > time() - $dias * 86400 + 3600) return '-';
        require_once __DIR__ . '/correo.php';
        $para = respaldo_envio_para();
        $f = respaldo_dir() . '/' . $n;
        if (!$para) return 'Falta el correo de destino.';
        if (!is_file($f)) return 'No se encontró la copia.';
        if (filesize($f) > 8 * 1024 * 1024) return 'La copia pesa más de 8 MB y no cabe como adjunto; descárguela desde la lista.';
        if (!cfg('smtp_host') && !cfg('api_clave') && cfg('correo_modo', 'mail') !== 'mail') return 'Falta configurar el correo de salida en Integraciones.';
        $emp = cfg('nombre_remitente', 'Custodiapp');
        $mm = $fr === 'mensual'; $txt = "Respaldo " . ($mm ? 'mensual' : 'semanal') . " de $emp (" . gmdate('Y-m-d H:i') . " UTC). Contiene los datos del sistema, cifrados (AES-256-GCM): solo se abre en un servidor con la misma clave maestra. Las fotos no van incluidas. INFORMACIÓN CONFIDENCIAL: guárdelo en un lugar seguro y no lo comparta.\n\n" . ($mm ? 'Monthly' : 'Weekly') . " backup of $emp. It contains the system data; photos are not included. CONFIDENTIAL INFORMATION: keep it somewhere safe and do not share it.\n\n" . ($mm ? 'Backup mensal' : 'Backup semanal') . " de $emp. Contém os dados do sistema; as fotos não estão incluídas. INFORMAÇÃO CONFIDENCIAL: guarde-o em local seguro e não o compartilhe.";
        enviar_correo([$para], ($mm ? "Respaldo mensual · Monthly backup · $emp" : "Respaldo semanal · Weekly backup · $emp"), $txt, correo_plantilla(($mm ? 'Respaldo mensual · Monthly backup · Backup mensal' : 'Respaldo semanal · Weekly backup · Backup semanal'),
            '<p style="margin:0 0 10px">Adjuntamos la copia de seguridad del sistema. <b>Información confidencial:</b> guárdela en un lugar seguro y no la comparta.</p><p style="margin:0 0 10px;color:#5b6876">The system backup is attached. <b>Confidential information:</b> keep it somewhere safe and do not share it.</p><p style="margin:0;color:#5b6876">Segue em anexo o backup do sistema. <b>Informação confidencial:</b> guarde-o em local seguro e não o compartilhe.</p>',
            'info', [['Empresa / Company', $emp], ['Fecha / Date', gmdate('Y-m-d H:i') . ' UTC'], ['Archivo / File', $n], ['Tamaño / Size', number_format(filesize($f) / 1024, 0, ',', '.') . ' KB'], ['Incluye / Includes', 'Servicios, reportes, usuarios y configuración · Services, reports, users and settings'], ['No incluye / Excludes', 'Fotos / Photos']]), [['filename' => $n, 'mimeType' => 'application/octet-stream', 'content' => base64_encode(file_get_contents($f))]]);
        ajuste_guardar('respaldo_mail_ultimo', (string) time()); ajuste_guardar('respaldo_mail_error', '');
        return '';
    } catch (Throwable $e) { error_log('[rcc] respaldo correo: ' . $e->getMessage()); ajuste_guardar('respaldo_mail_error', mb_substr($e->getMessage(), 0, 200)); return $e->getMessage(); }
}

function respaldo_listar() {
    $o = [];
    foreach (respaldo_glob() as $f) $o[] = ['nombre' => basename($f), 'bytes' => filesize($f), 't' => gmdate('c', filemtime($f))];
    usort($o, fn($a, $b) => strcmp($b['nombre'], $a['nombre']));
    return $o;
}

function respaldo_leer_gz($bytes) {
    $bytes = respaldo_descifrar((string) $bytes); $raw = @gzdecode($bytes); if ($raw === false) $raw = $bytes; // acepta .json sin comprimir
    $j = json_decode($raw, true);
    if (!is_array($j) || ($j['sistema'] ?? '') !== 'rastreo-carga-critica' || !isset($j['docs'])) throw new RuntimeException('El archivo no es un respaldo válido de Custodiapp.');
    return $j;
}

/* Restaura todo: los documentos que no estén en el respaldo se eliminan (y se sincroniza el borrado a las apps). */
function respaldo_restaurar($j, $autor) {
    respaldo_crear('antesrestaurar'); // por si se arrepiente
    db()->beginTransaction();
    $n = 0;
    foreach (q('SELECT path FROM docs WHERE eliminado=0')->fetchAll() as $r) if (!array_key_exists($r['path'], $j['docs'])) { doc_put($r['path'], null, $autor); $n++; }
    foreach ($j['docs'] as $path => $data) { if (!path_valido($path) || $data === null) continue; doc_put($path, $data, $autor); $n++; }
    if (!empty($j['usuarios'])) {
        q('DELETE FROM usuarios');
        foreach ($j['usuarios'] as $u) q('INSERT INTO usuarios (id, rol, usuario, cedula, clave_hash, nombre, activo, creado) VALUES (?,?,?,?,?,?,?,?)', [$u['id'], $u['rol'], $u['usuario'], $u['cedula'], $u['clave_hash'], $u['nombre'], (int) $u['activo'], (int) $u['creado']]);
    }
    /* 1.9.66 (auditoría BAK-01): después de restaurar ninguna sesión anterior sigue valiendo (antes solo se borraban las de usuarios que
       ya no existían; un usuario restaurado con el mismo id conservaba su sesión). Va dentro de la misma transacción. */
    q('DELETE FROM sesiones');
    // 1.9.68 (BAK-02): los registros de fotos vuelven con el respaldo (los archivos se recuperan con el respaldo de archivos)
    if (isset($j['fotos']) && is_array($j['fotos'])) { q('DELETE FROM fotos');
        foreach ($j['fotos'] as $f) if (preg_match('/^[0-9a-f]{32}$/', (string) ($f['id'] ?? ''))) q('INSERT INTO fotos (id, almacen, clave, tipo, bytes, autor, creado, carpeta) VALUES (?,?,?,?,?,?,?,?)', [$f['id'], (string) $f['almacen'], (string) $f['clave'], (string) $f['tipo'], (int) $f['bytes'], $f['autor'] ?? null, (int) $f['creado'], $f['carpeta'] ?? null]); }
    db()->commit();

    return $n;
}

/* ---------- 1.8.6: copia fuera del servidor y prueba de restauración (auditoría: «respaldos inteligentes») ----------
   Copia externa: si hay un almacenamiento compatible con S3 configurado (Amazon S3, Cloudflare R2, Wasabi, Google Cloud Storage…;
   Integraciones → Almacenamiento), cada respaldo automático se sube también a «respaldos/» de ese bucket, ya cifrado.
   Prueba de restauración: abre el último respaldo, lo descifra y comprueba que trae los datos sin tocar nada de la base. */
function respaldo_externo_disponible() { return cfg('s3_bucket') && cfg('s3_clave_acceso') && cfg('s3_clave_secreta'); }
function respaldo_externo($n) {
    if (!respaldo_externo_disponible() || !(respaldo_nombre_ok($n) || respaldo_arc_nombre_ok($n))) return null;
    require_once __DIR__ . '/almacen.php'; $r = ['t' => time(), 'archivo' => $n, 'ok' => false];
    try { $b = @file_get_contents(respaldo_dir() . '/' . $n); if ($b === false) throw new RuntimeException('No se pudo leer el respaldo.'); s3_req('PUT', 'respaldos/' . $n, $b, 'application/octet-stream'); $r['ok'] = true; $r['bytes'] = strlen($b); }
    catch (Throwable $e) { $r['error'] = mb_substr($e->getMessage(), 0, 200); if (function_exists('auditar')) auditar('respaldo_externo_fallido', $r['error'], null, 'aviso'); }
    ajuste_guardar('respaldo_externo', json_encode($r));
    return $r;
}
function respaldo_probar($n = null) {
    $L = respaldo_glob(); usort($L, fn($a, $b) => filemtime($b) <=> filemtime($a));
    $f = $n !== null ? respaldo_dir() . '/' . basename((string) $n) : ($L[0] ?? null);
    $r = ['t' => time(), 'ok' => false, 'archivo' => $f ? basename($f) : ''];
    try {
        if (!$f || !is_file($f)) throw new RuntimeException('No hay respaldos para probar.');
        $j = respaldo_leer_gz(file_get_contents($f));
        $C = []; foreach (array_keys($j['docs']) as $p) { $c = explode('/', $p)[0]; $C[$c] = ($C[$c] ?? 0) + 1; }
        $act = (int) q1('SELECT COUNT(*) n FROM docs WHERE eliminado=0')['n']; $n0 = count($j['docs']);
        $r += ['docs' => $n0, 'usuarios' => count($j['usuarios'] ?? []), 'servicios' => $C['servicios'] ?? 0, 'colecciones' => count($C), 'actuales' => $act, 'creado' => (string) ($j['creado'] ?? '')];
        if (!count($j['usuarios'] ?? [])) throw new RuntimeException('El respaldo no trae usuarios.');
        // un respaldo de hoy no puede tener muchísimo menos que la base actual (señal de respaldo incompleto)
        if ($act > 50 && $n0 < $act * 0.5 && filemtime($f) > time() - 2 * 86400) throw new RuntimeException("El respaldo trae $n0 registros y la base tiene $act: parece incompleto.");
        $r['ok'] = true;
    } catch (Throwable $e) { $r['error'] = $e->getMessage(); }
    ajuste_guardar('respaldo_prueba', json_encode($r));
    if (!$r['ok'] && function_exists('auditar')) auditar('respaldo_prueba_fallida', mb_substr($r['error'] ?? '', 0, 200), null, 'critico');
    return $r;
}

/* ---------- 1.9.68 (auditoría BAK-02 e INF-03): respaldo de archivos y huella de la clave maestra ----------
   Huella: los primeros 16 hex de SHA-256 de la clave derivada. Va en cada respaldo y en «Respaldos» para comprobar que la copia de la
   clave maestra que el dueño guarda fuera del servidor es la que abre los respaldos (sin mostrar la clave). */
function respaldo_huella() { return substr(hash('sha256', 'huella|' . respaldo_clave()), 0, 16); }
/* Formato .rccarc: "RCCARC1" + huella(16) + bloques [largo(4, BE) + iv(12) + tag(16) + cifrado AES-256-GCM]. Cada bloque descifrado son
   ≤ 8 MB del flujo; el flujo son registros [largo del encabezado (4, BE) + encabezado JSON + bytes del archivo]. El último encabezado es
   {"fin":true,"n":…,"bytes":…,"lista":SHA-256 de la lista "id:sha\n"} para detectar un archivo cortado. Se escribe y se lee por partes
   (no carga todo en memoria). Incluye los archivos guardados en este servidor; los que están en S3 o Google Drive ya viven fuera y
   quedan listados como «en la nube» (no se descargan). */
const RESP_ARC_BLOQUE = 8388608;
function respaldo_arc_nombre_ok($n) { return (bool) preg_match('/^rcc-\d{8}-\d{6}-archivos\.rccarc$/', (string) $n); }
function respaldo_arc_glob() { return glob(respaldo_dir() . '/rcc-*-archivos.rccarc') ?: []; }
function respaldo_arc_clave_ok($c) { return (bool) preg_match('#^(fotos|audios)(/[a-z_]{1,30})?/\d{4}/\d{2}/[0-9a-f]{32}$#', (string) $c); }
function respaldo_archivos_crear() {
    @set_time_limit(0); require_once __DIR__ . '/almacen.php';
    $n = 'rcc-' . gmdate('Ymd-His') . '-archivos.rccarc'; $tmp = respaldo_dir() . '/.tmp-' . bin2hex(random_bytes(6));
    $out = fopen($tmp, 'wb'); if (!$out) throw new RuntimeException('No se pudo crear el respaldo de archivos.');
    fwrite($out, 'RCCARC1' . respaldo_huella()); $buf = ''; $k = respaldo_clave();
    $flush = function ($todo) use (&$buf, $out, $k) { while (strlen($buf) >= RESP_ARC_BLOQUE || ($todo && $buf !== '')) { $pt = substr($buf, 0, RESP_ARC_BLOQUE); $buf = (string) substr($buf, strlen($pt));
        $iv = random_bytes(12); $tag = ''; $c = openssl_encrypt($pt, 'aes-256-gcm', $k, OPENSSL_RAW_DATA, $iv, $tag, 'RCCARC1'); if ($c === false) throw new RuntimeException('No se pudo cifrar.');
        fwrite($out, pack('N', strlen($c)) . $iv . $tag . $c); } };
    $rec = function ($h, $bytes) use (&$buf, $flush) { $j = json_encode($h, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); $buf .= pack('N', strlen($j)) . $j . $bytes; $flush(false); };
    $res = ['n' => 0, 'bytes' => 0, 'nube' => 0, 'faltan' => []]; $lista = hash_init('sha256');
    try {
        foreach (q('SELECT id, almacen, clave, tipo, bytes, autor, creado, carpeta FROM fotos ORDER BY creado')->fetchAll() as $f) {
            if ($f['almacen'] !== 'local') { $res['nube']++; continue; }
            if (!respaldo_arc_clave_ok($f['clave'])) { $res['faltan'][] = $f['id']; continue; }
            $ruta = dir_datos() . '/' . $f['clave']; if (!is_file($ruta)) { $res['faltan'][] = $f['id']; continue; }
            $b = file_get_contents($ruta); if ($b === false) { $res['faltan'][] = $f['id']; continue; }
            $sha = hash('sha256', $b); hash_update($lista, $f['id'] . ':' . $sha . "\n");
            $rec(['id' => $f['id'], 'clave' => $f['clave'], 'tipo' => $f['tipo'], 'bytes' => strlen($b), 'sha256' => $sha, 'fila' => $f], $b);
            $res['n']++; $res['bytes'] += strlen($b);
        }
        $res['lista'] = hash_final($lista);
        $rec(['fin' => true, 'n' => $res['n'], 'bytes' => $res['bytes'], 'lista' => $res['lista'], 'nube' => $res['nube'], 'faltan' => count($res['faltan']), 'creado' => gmdate('c'), 'version' => defined('RCC_VERSION') ? RCC_VERSION : ''], '');
        $flush(true); fclose($out); $out = null;
        if (!rename($tmp, respaldo_dir() . '/' . $n)) throw new RuntimeException('No se pudo guardar el respaldo de archivos.');
    } finally { if ($out) fclose($out); if (is_file($tmp)) @unlink($tmp); }
    $res['archivo'] = $n; $res['sha256'] = hash_file('sha256', respaldo_dir() . '/' . $n);
    ajuste_guardar('respaldo_arc_ultimo', json_encode(['t' => time()] + array_diff_key($res, ['faltan' => 1]) + ['faltan' => count($res['faltan'])]));
    // se conservan los 3 más nuevos (cada uno trae todos los archivos)
    $L = respaldo_arc_glob(); rsort($L); foreach (array_slice($L, 3) as $v) @unlink($v);
    return $res;
}
/* Lee el .rccarc por partes y llama $cada($encabezado, $bytes) por archivo. Verifica cada SHA-256 y el registro final. */
function respaldo_archivos_leer($ruta, callable $cada) {
    $in = fopen($ruta, 'rb'); if (!$in) throw new RuntimeException('No se pudo abrir el respaldo de archivos.');
    try {
        if (fread($in, 7) !== 'RCCARC1') throw new RuntimeException('El archivo no es un respaldo de archivos de Custodiapp.');
        $hu = fread($in, 16); if ($hu !== respaldo_huella()) throw new RuntimeException('Este respaldo se creó con otra clave maestra (huella ' . $hu . '; la de este servidor es ' . respaldo_huella() . ').');
        $buf = ''; $fin = null; $lista = hash_init('sha256'); $n = 0; $k = respaldo_clave();
        $leer = function () use ($in, &$buf, $k) { $l = fread($in, 4); if ($l === '' || $l === false) return false; if (strlen($l) < 4) throw new RuntimeException('El respaldo de archivos está cortado.');
            $len = unpack('N', $l)[1]; $iv = fread($in, 12); $tag = fread($in, 16); $c = ''; while (strlen($c) < $len && !feof($in)) $c .= fread($in, $len - strlen($c));
            $p = openssl_decrypt($c, 'aes-256-gcm', $k, OPENSSL_RAW_DATA, $iv, $tag, 'RCCARC1'); if ($p === false) throw new RuntimeException('El respaldo de archivos está dañado o fue alterado.');
            $buf .= $p; return true; };
        $nec = function ($cuanto) use (&$buf, $leer) { while (strlen($buf) < $cuanto) if (!$leer()) return false; return true; };
        while ($nec(4)) {
            $hl = unpack('N', substr($buf, 0, 4))[1]; if (!$nec(4 + $hl)) throw new RuntimeException('El respaldo de archivos está cortado.');
            $h = json_decode(substr($buf, 4, $hl), true); $buf = (string) substr($buf, 4 + $hl); if (!is_array($h)) throw new RuntimeException('Encabezado dañado.');
            if (!empty($h['fin'])) { $fin = $h; break; }
            $bl = (int) $h['bytes']; if (!$nec($bl)) throw new RuntimeException('El respaldo de archivos está cortado.');
            $b = substr($buf, 0, $bl); $buf = (string) substr($buf, $bl);
            if (hash('sha256', $b) !== $h['sha256']) throw new RuntimeException('La huella del archivo ' . $h['id'] . ' no coincide: respaldo alterado.');
            hash_update($lista, $h['id'] . ':' . $h['sha256'] . "\n"); $n++; $cada($h, $b);
        }
        if (!$fin) throw new RuntimeException('Al respaldo de archivos le falta el final: está incompleto.');
        if ($fin['n'] !== $n || !hash_equals((string) $fin['lista'], hash_final($lista))) throw new RuntimeException('La lista de archivos no coincide con el final del respaldo.');
        return $fin;
    } finally { fclose($in); }
}
/* Restaura los archivos en esta instalación (nueva o la misma). Verifica cada huella antes de escribir y devuelve qué registros de fotos
   quedaron sin archivo y qué archivos no tienen registro (para el informe). Solo escribe rutas válidas dentro de la carpeta de datos. */
function respaldo_archivos_restaurar($nombre, $autor = '') {
    require_once __DIR__ . '/almacen.php'; @set_time_limit(0);
    if (!respaldo_arc_nombre_ok($nombre) || !is_file(respaldo_dir() . '/' . $nombre)) throw new RuntimeException('Respaldo de archivos no encontrado.');
    $ruta = respaldo_dir() . '/' . $nombre;
    respaldo_archivos_leer($ruta, function () {}); // 1) primero se comprueba completo, sin tocar nada
    $w = 0; $ids = [];
    $fin = respaldo_archivos_leer($ruta, function ($h, $b) use (&$w, &$ids) {
        if (!respaldo_arc_clave_ok($h['clave']) || !preg_match('/^[0-9a-f]{32}$/', (string) $h['id'])) return;
        $f = dir_datos() . '/' . $h['clave']; @mkdir(dirname($f), 0770, true);
        if (!is_file($f) || hash_file('sha256', $f) !== $h['sha256']) { if (file_put_contents($f, $b, LOCK_EX) === false) throw new RuntimeException('No se pudo escribir ' . $h['clave']); $w++; }
        $fl = $h['fila']; $ids[$h['id']] = 1;
        if (!q1('SELECT id FROM fotos WHERE id=?', [$h['id']])) q('INSERT INTO fotos (id, almacen, clave, tipo, bytes, autor, creado, carpeta) VALUES (?,?,?,?,?,?,?,?)', [$h['id'], 'local', $h['clave'], (string) $h['tipo'], (int) $h['bytes'], $fl['autor'] ?? null, (int) ($fl['creado'] ?? ahora_ms()), $fl['carpeta'] ?? null]);
        else q("UPDATE fotos SET almacen='local', clave=?, bytes=? WHERE id=?", [$h['clave'], (int) $h['bytes'], $h['id']]);
    });
    $sin = []; foreach (q("SELECT id, clave FROM fotos WHERE almacen='local'")->fetchAll() as $f) if (!is_file(dir_datos() . '/' . $f['clave'])) $sin[] = $f['id'];
    $r = ['archivos' => $fin['n'], 'escritos' => $w, 'bytes' => $fin['bytes'], 'sin_archivo' => count($sin), 'nube' => $fin['nube'] ?? 0];
    if (function_exists('auditar')) auditar('respaldo_archivos_restaurado', $nombre . ' · ' . json_encode($r), $autor ?: null, 'aviso');
    return $r;
}

