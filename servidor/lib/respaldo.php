<?php
/* Copias de seguridad: un archivo .json.gz con todos los datos (servicios, reportes, usuarios, configuración).
   Se crea solo una vez al día (al usar el sistema o con la tarea programada cron.php) y se conservan 60 días (2 meses).
   Las fotos no se incluyen: están en la carpeta datos/fotos o en su almacenamiento en la nube. */
require_once __DIR__ . '/docs.php';

function respaldo_dir() {
    $d = __DIR__ . '/../datos/respaldos';
    if (!is_dir($d)) { @mkdir($d, 0770, true); @file_put_contents($d . '/.htaccess', "Require all denied\n"); @file_put_contents($d . '/index.html', ''); }
    return $d;
}
function respaldo_nombre_ok($n) { return (bool) preg_match('/^rcc-\d{8}-\d{6}(-[a-z]+)?\.json\.gz$/', (string) $n); }

function respaldo_datos() {
    $o = ['sistema' => 'rastreo-carga-critica', 'version' => 1, 'creado' => gmdate('c'), 'docs' => [], 'usuarios' => [], 'ajustes' => [], 'telegram' => []];
    foreach (q('SELECT path, data FROM docs WHERE eliminado=0')->fetchAll() as $r) $o['docs'][$r['path']] = json_decode($r['data'], true);
    $o['usuarios'] = q('SELECT id, rol, usuario, cedula, clave_hash, nombre, activo, creado FROM usuarios')->fetchAll();
    foreach (q('SELECT clave, valor FROM ajustes')->fetchAll() as $r) if (strpos($r['clave'], 'lim:') !== 0) $o['ajustes'][$r['clave']] = $r['valor'];
    try { $o['telegram'] = q('SELECT * FROM telegram_chats')->fetchAll(); } catch (Throwable $e) {}
    return $o;
}

function respaldo_crear($motivo = '') {
    $n = 'rcc-' . gmdate('Ymd-His') . ($motivo ? '-' . preg_replace('/[^a-z]/', '', strtolower($motivo)) : '') . '.json.gz';
    $gz = gzencode(json_encode(respaldo_datos(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 6);
    if (@file_put_contents(respaldo_dir() . '/' . $n, $gz, LOCK_EX) === false) throw new RuntimeException('No se pudo escribir el respaldo en la carpeta datos/respaldos.');
    ajuste_guardar('respaldo_ultimo', (string) time());
    respaldo_podar();
    return $n;
}

/* Conserva 60 días (2 meses); después se borran. El respaldo de la instalación se guarda siempre. Devuelve cuántos borró. */
function respaldo_podar($simular = false) {
    $lim = time() - 60 * 86400; $n = 0; $b = 0;
    foreach (glob(respaldo_dir() . '/rcc-*.json.gz') ?: [] as $f) {
        if (strpos($f, '-instalacion') !== false || @filemtime($f) >= $lim) continue;
        $b += (int) @filesize($f); $n++; if (!$simular) @unlink($f);
    }
    return [$n, $b];
}

function respaldo_auto($conCorreo = true) {
    $u = (int) ajuste('respaldo_ultimo', 0); if ($u && gmdate('Ymd', $u - 5 * 3600) === gmdate('Ymd', time() - 5 * 3600)) return null; // una por día (hora de Colombia)
    try { $n = respaldo_crear('auto'); if ($conCorreo) respaldo_enviar_semanal($n); return $n; } catch (Throwable $e) { error_log('[rcc] respaldo: ' . $e->getMessage()); return null; }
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
        $mm = $fr === 'mensual'; $txt = "Respaldo " . ($mm ? 'mensual' : 'semanal') . " de $emp (" . gmdate('Y-m-d H:i') . " UTC). Contiene los datos del sistema; las fotos no van incluidas. INFORMACIÓN CONFIDENCIAL: guárdelo en un lugar seguro y no lo comparta.\n\n" . ($mm ? 'Monthly' : 'Weekly') . " backup of $emp. It contains the system data; photos are not included. CONFIDENTIAL INFORMATION: keep it somewhere safe and do not share it.\n\n" . ($mm ? 'Backup mensal' : 'Backup semanal') . " de $emp. Contém os dados do sistema; as fotos não estão incluídas. INFORMAÇÃO CONFIDENCIAL: guarde-o em local seguro e não o compartilhe.";
        enviar_correo([$para], ($mm ? "Respaldo mensual · Monthly backup · $emp" : "Respaldo semanal · Weekly backup · $emp"), $txt, correo_plantilla(($mm ? 'Respaldo mensual · Monthly backup · Backup mensal' : 'Respaldo semanal · Weekly backup · Backup semanal'),
            '<p style="margin:0 0 10px">Adjuntamos la copia de seguridad del sistema. <b>Información confidencial:</b> guárdela en un lugar seguro y no la comparta.</p><p style="margin:0 0 10px;color:#5b6876">The system backup is attached. <b>Confidential information:</b> keep it somewhere safe and do not share it.</p><p style="margin:0;color:#5b6876">Segue em anexo o backup do sistema. <b>Informação confidencial:</b> guarde-o em local seguro e não o compartilhe.</p>',
            'info', [['Empresa / Company', $emp], ['Fecha / Date', gmdate('Y-m-d H:i') . ' UTC'], ['Archivo / File', $n], ['Tamaño / Size', number_format(filesize($f) / 1024, 0, ',', '.') . ' KB'], ['Incluye / Includes', 'Servicios, reportes, usuarios y configuración · Services, reports, users and settings'], ['No incluye / Excludes', 'Fotos / Photos']]), [['filename' => $n, 'mimeType' => 'application/gzip', 'content' => base64_encode(file_get_contents($f))]]);
        ajuste_guardar('respaldo_mail_ultimo', (string) time()); ajuste_guardar('respaldo_mail_error', '');
        return '';
    } catch (Throwable $e) { error_log('[rcc] respaldo correo: ' . $e->getMessage()); ajuste_guardar('respaldo_mail_error', mb_substr($e->getMessage(), 0, 200)); return $e->getMessage(); }
}

function respaldo_listar() {
    $o = [];
    foreach (glob(respaldo_dir() . '/rcc-*.json.gz') ?: [] as $f) $o[] = ['nombre' => basename($f), 'bytes' => filesize($f), 't' => gmdate('c', filemtime($f))];
    usort($o, fn($a, $b) => strcmp($b['nombre'], $a['nombre']));
    return $o;
}

function respaldo_leer_gz($bytes) {
    $raw = @gzdecode($bytes); if ($raw === false) $raw = $bytes; // acepta .json sin comprimir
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
        q('DELETE FROM sesiones WHERE usuario_id NOT IN (SELECT id FROM usuarios)');
    }
    db()->commit();
    return $n;
}
