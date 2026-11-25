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
    $o['usuarios'] = q('SELECT id, rol, usuario, cedula, clave_hash, nombre, activo, creado, totp FROM usuarios')->fetchAll();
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
    $o = ['usuarios' => q('SELECT id, rol, usuario, cedula, clave_hash, nombre, activo, creado, totp FROM usuarios')->fetchAll(), 'ajustes' => [], 'telegram' => [], 'fotos' => q('SELECT id, almacen, clave, tipo, bytes, autor, creado, carpeta FROM fotos')->fetchAll(), 'clave_huella' => respaldo_huella()];
    foreach (q('SELECT clave, valor FROM ajustes')->fetchAll() as $r) if (strpos($r['clave'], 'lim:') !== 0) $o['ajustes'][$r['clave']] = $r['valor'];
    try { $o['telegram'] = q('SELECT * FROM telegram_chats')->fetchAll(); } catch (Throwable $e) {}
    gzwrite($z, '},' . substr(json_encode($o, $F), 1)); gzclose($z);
    $gz = file_get_contents($tmp); @unlink($tmp); return $gz;
}
function respaldo_crear($motivo = '') {
    $n = 'rcc-' . gmdate('Ymd-His') . ($motivo ? '-' . preg_replace('/[^a-z]/', '', strtolower($motivo)) : '') . '.rccenc';
    respaldo2_escribir(respaldo_dir() . '/' . $n); // 1.9.70 (BAK-04): por bloques, sin cargar la base en memoria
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
        // 1.9.80: textos editables («Correos del sistema» → Respaldo), activar/desactivar y copias; idioma del primer coordinador
        require_once __DIR__ . '/correos_editables.php'; require_once __DIR__ . '/avisos.php'; if (!ce_activo('respaldo')) return 'El correo de respaldo está desactivado en «Correos del sistema».';
        $Lr = 'es'; try { $ad = av_admins(); if ($ad) $Lr = av_idioma($ad[0]); } catch (Throwable $e) {} $CK = ce_catalogo()['respaldo']; $ix = ['es' => 0, 'en' => 1, 'pt' => 2][$Lr];
        $vR = ['periodo' => [$mm ? 'mensual' : 'semanal', $mm ? 'Monthly' : 'Weekly', $mm ? 'mensal' : 'semanal'][$ix], 'empresa' => $emp, 'fecha' => gmdate('Y-m-d H:i') . ' UTC', 'archivo' => $n];
        $etq = ce_txt('respaldo', 'etiqueta', $Lr, $CK['etiqueta'][$ix], $vR); $tR = ce_txt('respaldo', 'texto', $Lr, $CK['texto'][$ix], $vR);
        ce_enviar('respaldo', [$para], ce_txt('respaldo', 'asunto', $Lr, $CK['asunto'][$ix], $vR), $tR . "\n\n" . $txt, correo_plantilla(ce_txt('respaldo', 'titulo', $Lr, $CK['titulo'][$ix], $vR), ce_html($tR),
            'info', [['Empresa / Company', $emp], ['Fecha / Date', gmdate('Y-m-d H:i') . ' UTC'], ['Archivo / File', $n], ['Tamaño / Size', number_format(filesize($f) / 1024, 0, ',', '.') . ' KB'], ['Incluye / Includes', 'Servicios, reportes, usuarios y configuración · Services, reports, users and settings'], ['No incluye / Excludes', 'Fotos / Photos']], null, '', $etq), [['filename' => $n, 'mimeType' => 'application/octet-stream', 'content' => base64_encode(file_get_contents($f))]]);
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
    if (strncmp((string) $bytes, 'RCCENC2', 7) === 0) { // 1.9.70: formato por bloques → se arma el arreglo (solo para revisar o archivos chicos)
        $t = tempnam(sys_get_temp_dir(), 'rcc2'); file_put_contents($t, $bytes); try { return respaldo2_arreglo($t); } finally { @unlink($t); } }
    $bytes = respaldo_descifrar((string) $bytes); $raw = @gzdecode($bytes); if ($raw === false) $raw = $bytes; // acepta .json sin comprimir
    $j = json_decode($raw, true);
    if (!is_array($j) || ($j['sistema'] ?? '') !== 'rastreo-carga-critica' || !isset($j['docs'])) throw new RuntimeException('El archivo no es un respaldo válido de Custodiapp.');
    return $j;
}

/* 1.9.72 (BAK-05): la restauración también repone los AJUSTES (configuración guardada en el servidor: canales, bot, avisos, claves de
   API, vínculos de Telegram por usuario, app de códigos y passkeys…), los CHATS DE TELEGRAM vinculados y la app de códigos (TOTP) de cada
   usuario. Antes estaban en el respaldo pero no se restauraban, y la columna TOTP ni siquiera se respaldaba: después de restaurar, los
   coordinadores perdían su app de códigos y sus passkeys. Queda SIN tocar el estado propio de este servidor, que no debe volver atrás:
   anclas de la auditoría encadenada, migraciones aplicadas, licencia, desplazamiento del bot de Telegram (si volviera atrás, el bot
   repetiría mensajes ya procesados), estado de los respaldos y de las integraciones, contadores de intentos y códigos de un solo uso. */
const RESP_AJ_LOCAL = ['aud_ancla', 'aud_verif', 'aud_verif_dia', 'esquema_v', 'dif_esq', 'migr_sin_claves', 'licencia_cache', 'licencia_pub', 'act_estado',
    'telegram_offset', 'tg_wh_off', 'tg_wh_rech', 'tg_wh_v', 'tgu_webhook_ok', 'tg_perfil_hash', 'tg_cmd_v', 'tgu_sinc', 'tgu_nuevo_ult', 'cron_ultimo', 'limpieza_resumen',
    'limpieza_ultima', 'chats_purga_ultima', 'gps_purga_dia', 'panel_limpio_t', 'integ_av', 'integ_ult', 'mon_estado', 'mon_ult', 'gw_ultimo_estado',
    'owa_ultimo_estado', 'owa_sesion_id', 'gd_state', 'gd_tok', 'gd_ult_error', 'gd_ultimo', 'fcm_tok', 'sms_espera', 'sms_ult', 'gps_sms_ultimo', 'geo_ult',
    'pago_cola', 'respaldo_ultimo', 'respaldo_ext_estado', 'respaldo_externo', 'respaldo_restauracion', 'respaldo_prueba', 'respaldo_arc_ultimo',
    'respaldo_mail_ultimo', 'respaldo_mail_error', 'clave_rot_id'];
const RESP_AJ_LOCAL_PREF = ['lim:', 'totp_p:', 'paso:', 'conf:', 'wa_ch:', 'tgv:', 'tgr:', 'tg_kbq:', 'msg_malo:', 'gpsan:', 'telav:', 'gpsparav:'];
function respaldo_ajuste_local($k) {
    $k = (string) $k; if (in_array($k, RESP_AJ_LOCAL, true)) return true;
    foreach (RESP_AJ_LOCAL_PREF as $p) if (strncmp($k, $p, strlen($p)) === 0) return true;
    return (bool) preg_match('/^esq_|_esq$|^esquema/', $k);
}
/* Prepara la reposición: devuelve el TOTP actual por usuario (para respaldos anteriores a 1.9.72, que no lo traen) y vacía lo que se va a
   reponer. La tabla de Telegram se crea ANTES de la transacción (en MySQL un CREATE TABLE confirma la transacción abierta). */
function respaldo_reponer_antes() { try { require_once __DIR__ . '/telegram.php'; tg_esquema(); } catch (Throwable $e) {} }
function respaldo_reponer_ini($hayU, $hayA, $hayT) {
    $tot = []; if ($hayU) { foreach (q('SELECT id, totp FROM usuarios')->fetchAll() as $r) $tot[(string) $r['id']] = $r['totp']; q('DELETE FROM usuarios'); }
    if ($hayA) foreach (q('SELECT clave FROM ajustes')->fetchAll() as $r) if (!respaldo_ajuste_local($r['clave'])) q('DELETE FROM ajustes WHERE clave=?', [$r['clave']]);
    if ($hayT) q('DELETE FROM telegram_chats');
    return $tot;
}
function respaldo_reponer_usuario(array $u, array $tot) {
    $tp = array_key_exists('totp', $u) ? $u['totp'] : ($tot[(string) $u['id']] ?? null);
    q('INSERT INTO usuarios (id, rol, usuario, cedula, clave_hash, nombre, activo, creado, totp) VALUES (?,?,?,?,?,?,?,?,?)', [$u['id'], $u['rol'], $u['usuario'], $u['cedula'], $u['clave_hash'], $u['nombre'], (int) $u['activo'], (int) $u['creado'], $tp]);
}
function respaldo_reponer_ajuste($k, $v) { if (!respaldo_ajuste_local($k)) ajuste_guardar((string) $k, $v); }
function respaldo_reponer_telegram($t) { if (!is_array($t) || !preg_match('/^-?\d{1,20}$/', (string) ($t['chat_id'] ?? ''))) return;
    q('INSERT INTO telegram_chats (chat_id, usuario, telefono, nombre, actualizado) VALUES (?,?,?,?,?)', [(string) $t['chat_id'], $t['usuario'] ?? null, $t['telefono'] ?? null, $t['nombre'] ?? null, (int) ($t['actualizado'] ?? 0)]); }

/* Restaura todo: los documentos que no estén en el respaldo se eliminan (y se sincroniza el borrado a las apps). */
function respaldo_restaurar($j, $autor) {
    respaldo_crear('antesrestaurar'); // por si se arrepiente
    respaldo_reponer_antes();
    db()->beginTransaction();
    try { // 1.9.72: si algo falla, se deshace todo (antes la transacción quedaba abierta hasta el final del proceso)
    $n = 0;
    $tot = respaldo_reponer_ini(!empty($j['usuarios']), isset($j['ajustes']) && is_array($j['ajustes']), isset($j['telegram']) && is_array($j['telegram'])); // 1.9.72 (BAK-05)
    foreach (q('SELECT path FROM docs WHERE eliminado=0')->fetchAll() as $r) if (!array_key_exists($r['path'], $j['docs'])) { doc_put($r['path'], null, $autor); $n++; }
    foreach ($j['docs'] as $path => $data) { if (!path_valido($path) || $data === null) continue; doc_put($path, $data, $autor); $n++; }
    if (!empty($j['usuarios'])) foreach ($j['usuarios'] as $u) respaldo_reponer_usuario($u, $tot);
    if (isset($j['ajustes']) && is_array($j['ajustes'])) foreach ($j['ajustes'] as $k => $v) respaldo_reponer_ajuste($k, $v);
    if (isset($j['telegram']) && is_array($j['telegram'])) foreach ($j['telegram'] as $t) respaldo_reponer_telegram($t);
    /* 1.9.66 (auditoría BAK-01): después de restaurar ninguna sesión anterior sigue valiendo (antes solo se borraban las de usuarios que
       ya no existían; un usuario restaurado con el mismo id conservaba su sesión). Va dentro de la misma transacción. */
    try { q("INSERT INTO sesiones_revocadas (token_hash, familia, usuario_id, t, motivo) SELECT token_hash, familia, usuario_id, ?, 'restaurar' FROM sesiones", [ahora_ms()]); } catch (Throwable $e) {} // 1.9.69
    q('DELETE FROM sesiones');
    // 1.9.68 (BAK-02): los registros de fotos vuelven con el respaldo (los archivos se recuperan con el respaldo de archivos)
    if (isset($j['fotos']) && is_array($j['fotos'])) { q('DELETE FROM fotos');
        foreach ($j['fotos'] as $f) if (preg_match('/^[0-9a-f]{32}$/', (string) ($f['id'] ?? ''))) q('INSERT INTO fotos (id, almacen, clave, tipo, bytes, autor, creado, carpeta) VALUES (?,?,?,?,?,?,?,?)', [$f['id'], (string) $f['almacen'], (string) $f['clave'], (string) $f['tipo'], (int) $f['bytes'], $f['autor'] ?? null, (int) $f['creado'], $f['carpeta'] ?? null]); }
    db()->commit();
    } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); throw $e; }

    return $n;
}

/* ---------- 1.8.6: copia fuera del servidor y prueba de restauración (auditoría: «respaldos inteligentes») ----------
   Copia externa: si hay un almacenamiento compatible con S3 configurado (Amazon S3, Cloudflare R2, Wasabi, Google Cloud Storage…;
   Integraciones → Almacenamiento), cada respaldo automático se sube también a «respaldos/» de ese bucket, ya cifrado.
   Prueba de restauración: abre el último respaldo, lo descifra y comprueba que trae los datos sin tocar nada de la base. */
function respaldo_externo_disponible() { return cfg('s3_bucket') && cfg('s3_clave_acceso') && cfg('s3_clave_secreta'); }
/* 1.9.69 (auditoría BAK-03): copia externa por streaming (s3_put_archivo), con reintentos controlados (3, con espera creciente; la misma
   clave en el bucket, así que reintentar no duplica) y estado REAL por archivo en «respaldo_ext_estado»: pendiente → completado (y
   verificado si el ETag coincide con el MD5) o fallido (con el error). El último resultado sigue en «respaldo_externo». */
function respaldo_ext_estados() { $e = json_decode((string) ajuste('respaldo_ext_estado', ''), true); return is_array($e) ? $e : []; }
function respaldo_ext_marcar($n, array $x) { $e = respaldo_ext_estados(); $e[$n] = $x + ['t' => time()];
    uksort($e, fn($a, $b) => strcmp($b, $a)); $e = array_slice($e, 0, 80, true); ajuste_guardar('respaldo_ext_estado', json_encode($e)); }
function respaldo_externo($n, $intentos = 3) {
    if (!respaldo_externo_disponible() || !(respaldo_nombre_ok($n) || respaldo_arc_nombre_ok($n))) return null;
    require_once __DIR__ . '/almacen.php'; @set_time_limit(0);
    $f = respaldo_dir() . '/' . $n; $r = ['t' => time(), 'archivo' => $n, 'ok' => false, 'estado' => 'pendiente', 'intentos' => 0];
    if (!is_file($f)) { $r += ['estado' => 'fallido', 'error' => 'No se encontró el respaldo local.']; respaldo_ext_marcar($n, $r); ajuste_guardar('respaldo_externo', json_encode($r)); return $r; }
    respaldo_ext_marcar($n, $r); $espera = (int) (getenv('RCC_S3_ESPERA_MS') ?: 1500);
    for ($i = 1; $i <= max(1, $intentos); $i++) {
        $x = s3_put_archivo('respaldos/' . $n, $f, 'application/octet-stream'); $r['intentos'] = $i;
        if ($x['ok']) { $r = array_merge($r, ['ok' => true, 'estado' => 'completado', 'verificado' => $x['verificado'], 'bytes' => filesize($f), 'md5' => $x['md5'], 'error' => '']); break; }
        $r['error'] = $x['error']; $r['http'] = $x['http'];
        if (in_array($x['http'], [400, 401, 403, 404], true)) break; // credenciales o bucket mal: reintentar no sirve
        if ($i < $intentos) usleep($espera * 1000 * $i);
    }
    if (!$r['ok']) { $r['estado'] = 'fallido'; if (function_exists('auditar')) auditar('respaldo_externo_fallido', $n . ': ' . mb_substr((string) $r['error'], 0, 180) . ' (' . $r['intentos'] . ' intento(s))', null, 'aviso'); }
    respaldo_ext_marcar($n, $r); ajuste_guardar('respaldo_externo', json_encode($r));
    return $r;
}
/* Reintento desde el cron: los fallidos o pendientes de las últimas 48 h, como máximo 6 intentos en total por archivo. */
function respaldo_externo_reintentar() {
    if (!respaldo_externo_disponible()) return 0; $n = 0;
    foreach (respaldo_ext_estados() as $nom => $e) { if (($e['estado'] ?? '') === 'completado' || ($e['t'] ?? 0) < time() - 2 * 86400 || ($e['total'] ?? $e['intentos'] ?? 0) >= 6) continue;
        if (!is_file(respaldo_dir() . '/' . $nom)) continue; $tot = (int) ($e['total'] ?? $e['intentos'] ?? 0); $x = respaldo_externo($nom, 2); if ($x) { respaldo_ext_marcar($nom, $x + ['total' => $tot + (int) $x['intentos']]); $n++; } }
    return $n;
}
function respaldo_probar($n = null) {
    $L = respaldo_glob(); usort($L, fn($a, $b) => filemtime($b) <=> filemtime($a));
    $f = $n !== null ? respaldo_dir() . '/' . basename((string) $n) : ($L[0] ?? null);
    $r = ['t' => time(), 'ok' => false, 'archivo' => $f ? basename($f) : ''];
    try {
        if (!$f || !is_file($f)) throw new RuntimeException('No hay respaldos para probar.');
        if (respaldo2_es($f)) { $fin = respaldo2_recorrer($f, null); $C = $fin['colecciones'] ?? []; $j = ['docs' => array_fill(0, (int) ($fin['n']['docs'] ?? 0), 1), 'usuarios' => array_fill(0, (int) ($fin['n']['usuarios'] ?? 0), 1), 'creado' => $fin['creado'] ?? ''];  }
        else { $j = respaldo_leer_gz(file_get_contents($f)); $C = []; foreach (array_keys($j['docs']) as $p) { $c = explode('/', $p)[0]; $C[$c] = ($C[$c] ?? 0) + 1; } }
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
            /* 1.9.69 (BAK-03): el archivo se lee por partes de 1 MB (primero la huella, después el contenido); nunca entero en memoria */
            $tam = filesize($ruta); $sha = hash_file('sha256', $ruta); $fh = fopen($ruta, 'rb'); if ($tam === false || $sha === false || !$fh) { $res['faltan'][] = $f['id']; continue; }
            $rec(['id' => $f['id'], 'clave' => $f['clave'], 'tipo' => $f['tipo'], 'bytes' => $tam, 'sha256' => $sha, 'fila' => $f], '');
            $hs = hash_init('sha256'); $leido = 0; while (!feof($fh) && $leido < $tam) { $p = fread($fh, min(1048576, $tam - $leido)); if ($p === false || $p === '') break; hash_update($hs, $p); $leido += strlen($p); $buf .= $p; $flush(false); }
            fclose($fh);
            if ($leido !== $tam || hash_final($hs) !== $sha) throw new RuntimeException('El archivo ' . $f['clave'] . ' cambió mientras se respaldaba: vuelva a intentarlo.');
            hash_update($lista, $f['id'] . ':' . $sha . "\n");
            $res['n']++; $res['bytes'] += $tam;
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
/* 1.9.69 (BAK-03): recorre el .rccarc por partes. $parte($encabezado, $pedazo, $fin) recibe cada archivo en pedazos (nunca entero); el
   SHA-256 de cada archivo se calcula al pasar y se compara al final de ese archivo. Verifica también el registro final. */
function respaldo_archivos_recorrer($ruta, ?callable $parte) {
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
            $falta = (int) $h['bytes']; $hs = hash_init('sha256');
            while ($falta > 0) { if ($buf === '' && !$leer()) throw new RuntimeException('El respaldo de archivos está cortado.');
                $p = (string) substr($buf, 0, $falta); $buf = (string) substr($buf, strlen($p)); $falta -= strlen($p); hash_update($hs, $p); if ($parte) $parte($h, $p, false); }
            if (!hash_equals((string) $h['sha256'], hash_final($hs))) throw new RuntimeException('La huella del archivo ' . $h['id'] . ' no coincide: respaldo alterado.');
            if ($parte) $parte($h, '', true);
            hash_update($lista, $h['id'] . ':' . $h['sha256'] . "\n"); $n++;
        }
        if (!$fin) throw new RuntimeException('Al respaldo de archivos le falta el final: está incompleto.');
        if ($fin['n'] !== $n || !hash_equals((string) $fin['lista'], hash_final($lista))) throw new RuntimeException('La lista de archivos no coincide con el final del respaldo.');
        return $fin;
    } finally { fclose($in); }
}
/* Compatibilidad: entrega cada archivo entero a $cada($encabezado, $bytes) (para archivos chicos y pruebas). */
function respaldo_archivos_leer($ruta, callable $cada) { $acc = ''; return respaldo_archivos_recorrer($ruta, function ($h, $p, $fin) use (&$acc, $cada) { if (!$fin) { $acc .= $p; return; } $cada($h, $acc); $acc = ''; }); }
/* Restaura los archivos en esta instalación (nueva o la misma). Verifica cada huella antes de escribir y devuelve qué registros de fotos
   quedaron sin archivo y qué archivos no tienen registro (para el informe). Solo escribe rutas válidas dentro de la carpeta de datos. */
function respaldo_archivos_restaurar($nombre, $autor = '') {
    require_once __DIR__ . '/almacen.php'; @set_time_limit(0);
    if (!respaldo_arc_nombre_ok($nombre) || !is_file(respaldo_dir() . '/' . $nombre)) throw new RuntimeException('Respaldo de archivos no encontrado.');
    $ruta = respaldo_dir() . '/' . $nombre;
    try { respaldo_archivos_recorrer($ruta, null); } catch (Throwable $e) { respaldo_restauracion_marcar($nombre, false, $e->getMessage()); throw $e; } // 1) se comprueba completo, sin tocar nada
    $w = 0; $ids = []; $out = null; $tmp = null; $salta = false;
    try { $fin = respaldo_archivos_recorrer($ruta, function ($h, $p, $fin) use (&$w, &$ids, &$out, &$tmp, &$salta) {
        // 1.9.69 (BAK-03): cada archivo se escribe por partes a un temporal y se mueve a su lugar al terminar (ya verificado)
        if ($out === null && !$salta) { $salta = !respaldo_arc_clave_ok($h['clave']) || !preg_match('/^[0-9a-f]{32}$/', (string) $h['id']);
            $f = dir_datos() . '/' . $h['clave']; if (!$salta && is_file($f) && hash_file('sha256', $f) === $h['sha256']) $salta = 'igual';
            if (!$salta) { @mkdir(dirname($f), 0770, true); $tmp = $f . '.rest-' . getmypid(); $out = fopen($tmp, 'wb'); if (!$out) throw new RuntimeException('No se pudo escribir ' . $h['clave']); } }
        if (!$fin) { if ($out) fwrite($out, $p); return; }
        if ($out) { fclose($out); $out = null; if (!rename($tmp, dir_datos() . '/' . $h['clave'])) throw new RuntimeException('No se pudo escribir ' . $h['clave']); $w++; }
        $era = $salta; $salta = false; if ($era === true) return;
        $fl = $h['fila']; $ids[$h['id']] = 1;
        if (!q1('SELECT id FROM fotos WHERE id=?', [$h['id']])) q('INSERT INTO fotos (id, almacen, clave, tipo, bytes, autor, creado, carpeta) VALUES (?,?,?,?,?,?,?,?)', [$h['id'], 'local', $h['clave'], (string) $h['tipo'], (int) $h['bytes'], $fl['autor'] ?? null, (int) ($fl['creado'] ?? ahora_ms()), $fl['carpeta'] ?? null]);
        else q("UPDATE fotos SET almacen='local', clave=?, bytes=? WHERE id=?", [$h['clave'], (int) $h['bytes'], $h['id']]);
    }); } catch (Throwable $e) { if ($out) fclose($out); if ($tmp && is_file($tmp)) @unlink($tmp); respaldo_restauracion_marcar($nombre, false, $e->getMessage()); throw $e; }
    $sin = []; foreach (q("SELECT id, clave FROM fotos WHERE almacen='local'")->fetchAll() as $f) if (!is_file(dir_datos() . '/' . $f['clave'])) $sin[] = $f['id'];
    $r = ['archivos' => $fin['n'], 'escritos' => $w, 'bytes' => $fin['bytes'], 'sin_archivo' => count($sin), 'nube' => $fin['nube'] ?? 0];
    if (function_exists('auditar')) auditar('respaldo_archivos_restaurado', $nombre . ' · ' . json_encode($r), $autor ?: null, 'aviso');
    respaldo_restauracion_marcar($nombre, true, '', $r);
    return $r;
}
/* 1.9.69 (BAK-03): estado de la última restauración (completada o fallida, con el error), visible en Respaldos y en la auditoría. */
function respaldo_restauracion_marcar($n, $ok, $err = '', $extra = []) {
    ajuste_guardar('respaldo_restauracion', json_encode(['t' => time(), 'archivo' => $n, 'estado' => $ok ? 'completada' : 'fallida', 'error' => mb_substr((string) $err, 0, 200)] + $extra));
    if (!$ok && function_exists('auditar')) auditar('respaldo_restauracion_fallida', $n . ': ' . mb_substr((string) $err, 0, 180), null, 'critico');
}

/* ---------- 1.9.70 (auditoría BAK-04): respaldo de DATOS por bloques ----------
   «RCCENC2» + huella(16) + bloques [largo(4) + iv(12) + tag(16) + cifrado AES-256-GCM de un bloque comprimido (≤ 4 MB sin comprimir)].
   El flujo descifrado son líneas JSON, una por registro: {"meta":…} · {"d":ruta,"v":datos} por documento · {"u":usuario} · {"a":[clave,valor]}
   · {"t":chat de Telegram} · {"f":registro de foto} · y al final {"fin":true,"n":{…},"colecciones":{…},"lista":SHA-256 de todas las líneas}.
   Se escribe leyendo la base fila por fila y se restaura línea por línea: la memoria no depende del tamaño de la base. Los respaldos
   «RCCENC1» y .json.gz anteriores se siguen abriendo. */
const RESP2_BLOQUE = 4194304;
function respaldo2_es($f) { $h = @fopen($f, 'rb'); if (!$h) return false; $m = fread($h, 7); fclose($h); return $m === 'RCCENC2'; }
function respaldo2_escribir($dst) {
    $tmp = $dst . '.tmp-' . bin2hex(random_bytes(4)); $out = fopen($tmp, 'wb'); if (!$out) throw new RuntimeException('No se pudo escribir el respaldo en la carpeta datos/respaldos.');
    $k = respaldo_clave(); $buf = ''; $lista = hash_init('sha256'); $n = ['docs' => 0, 'usuarios' => 0, 'ajustes' => 0, 'telegram' => 0, 'fotos' => 0]; $C = [];
    $flush = function ($todo) use (&$buf, $out, $k) { while (strlen($buf) >= RESP2_BLOQUE || ($todo && $buf !== '')) { $pt = gzcompress(substr($buf, 0, RESP2_BLOQUE), 6); $buf = (string) substr($buf, RESP2_BLOQUE);
        $iv = random_bytes(12); $tag = ''; $c = openssl_encrypt($pt, 'aes-256-gcm', $k, OPENSSL_RAW_DATA, $iv, $tag, 'RCCENC2'); if ($c === false) throw new RuntimeException('No se pudo cifrar el respaldo.'); fwrite($out, pack('N', strlen($c)) . $iv . $tag . $c); } };
    $F = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    $lin = function ($x) use (&$buf, $flush, $lista, $F) { $l = json_encode($x, $F) . "\n"; hash_update($lista, $l); $buf .= $l; $flush(false); };
    try {
        fwrite($out, 'RCCENC2' . respaldo_huella());
        $lin(['meta' => ['sistema' => 'rastreo-carga-critica', 'version' => 2, 'creado' => gmdate('c'), 'clave_huella' => respaldo_huella(), 'rcc' => defined('RCC_VERSION') ? RCC_VERSION : '']]);
        $my = db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'; if ($my) db()->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        try { $st = db()->query('SELECT path, data FROM docs WHERE eliminado=0');
            while ($r = $st->fetch(PDO::FETCH_ASSOC)) { $v = json_decode((string) $r['data'], true); $lin(['d' => (string) $r['path'], 'v' => $v]); $n['docs']++; $c = explode('/', (string) $r['path'])[0]; $C[$c] = ($C[$c] ?? 0) + 1; }
            $st->closeCursor(); } finally { if ($my) db()->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true); }
        foreach (q('SELECT id, rol, usuario, cedula, clave_hash, nombre, activo, creado, totp FROM usuarios')->fetchAll() as $u) { $lin(['u' => $u]); $n['usuarios']++; }
        foreach (q('SELECT clave, valor FROM ajustes')->fetchAll() as $a) if (strpos($a['clave'], 'lim:') !== 0) { $lin(['a' => [$a['clave'], $a['valor']]]); $n['ajustes']++; }
        try { foreach (q('SELECT * FROM telegram_chats')->fetchAll() as $t) { $lin(['t' => $t]); $n['telegram']++; } } catch (Throwable $e) {}
        foreach (q('SELECT id, almacen, clave, tipo, bytes, autor, creado, carpeta FROM fotos')->fetchAll() as $f) { $lin(['f' => $f]); $n['fotos']++; }
        $fin = ['fin' => true, 'n' => $n, 'colecciones' => $C, 'creado' => gmdate('c'), 'lista' => hash_final($lista)];
        $buf .= json_encode($fin, $F) . "\n"; $flush(true); fclose($out); $out = null;
        if (!rename($tmp, $dst)) throw new RuntimeException('No se pudo guardar el respaldo.');
    } finally { if ($out) fclose($out); if (is_file($tmp)) @unlink($tmp); }
}
/* Recorre el respaldo línea por línea. $cada($registro) recibe cada línea ya decodificada (null = solo comprobar). Verifica que nada
   cambió (GCM por bloque y SHA-256 de todas las líneas contra el registro final) y devuelve el final. */
function respaldo2_recorrer($f, ?callable $cada, ?string $kr = null) { // 1.9.72: $kr = clave de respaldo explícita (rotación de la clave maestra)
    $in = fopen($f, 'rb'); if (!$in) throw new RuntimeException('No se pudo abrir el respaldo.');
    try {
        $k = $kr ?? respaldo_clave(); $hk = substr(hash('sha256', 'huella|' . $k), 0, 16);
        if (fread($in, 7) !== 'RCCENC2') throw new RuntimeException('El archivo no es un respaldo válido de Custodiapp.');
        $hu = fread($in, 16); if ($hu !== $hk) throw new RuntimeException('No se pudo descifrar el respaldo: fue creado con otra clave maestra (huella ' . $hu . '; la de este servidor es ' . $hk . ').');
        $buf = ''; $lista = hash_init('sha256'); $fin = null; $meta = false;
        while (true) {
            $l = fread($in, 4); if ($l === '' || $l === false) break; if (strlen($l) < 4) throw new RuntimeException('El respaldo está cortado.');
            $len = unpack('N', $l)[1]; $iv = fread($in, 12); $tag = fread($in, 16); $c = ''; while (strlen($c) < $len && !feof($in)) $c .= fread($in, $len - strlen($c));
            $p = openssl_decrypt($c, 'aes-256-gcm', $k, OPENSSL_RAW_DATA, $iv, $tag, 'RCCENC2'); if ($p === false) throw new RuntimeException('No se pudo descifrar el respaldo: fue creado con otra clave maestra o el archivo está dañado.');
            $p = @gzuncompress($p); if ($p === false) throw new RuntimeException('El respaldo está dañado.');
            $buf .= $p;
            while (($i = strpos($buf, "\n")) !== false) { $ln = substr($buf, 0, $i + 1); $buf = (string) substr($buf, $i + 1);
                $x = json_decode($ln, true); if (!is_array($x)) throw new RuntimeException('El respaldo está dañado.');
                if (!empty($x['fin'])) { $fin = $x; continue; }
                if ($fin) throw new RuntimeException('El respaldo está dañado (datos después del final).');
                hash_update($lista, $ln); if (isset($x['meta'])) { if (($x['meta']['sistema'] ?? '') !== 'rastreo-carga-critica') throw new RuntimeException('El archivo no es un respaldo válido de Custodiapp.'); $meta = true; }
                if ($cada) $cada($x); }
        }
        if (!$meta || !$fin || $buf !== '') throw new RuntimeException('Al respaldo le falta el final: está incompleto.');
        if (!hash_equals((string) $fin['lista'], hash_final($lista))) throw new RuntimeException('El respaldo fue alterado (la lista no coincide con el final).');
        return $fin;
    } finally { fclose($in); }
}
/* Arma el arreglo completo (mismo formato que los respaldos viejos). Solo para revisar o pruebas: carga todo en memoria. */
function respaldo2_arreglo($f) {
    $j = ['sistema' => 'rastreo-carga-critica', 'version' => 2, 'creado' => '', 'docs' => [], 'usuarios' => [], 'ajustes' => [], 'telegram' => [], 'fotos' => []];
    respaldo2_recorrer($f, function ($x) use (&$j) { if (isset($x['meta'])) { $j['creado'] = $x['meta']['creado']; $j['clave_huella'] = $x['meta']['clave_huella']; }
        elseif (isset($x['d'])) $j['docs'][$x['d']] = $x['v']; elseif (isset($x['u'])) $j['usuarios'][] = $x['u']; elseif (isset($x['a'])) $j['ajustes'][$x['a'][0]] = $x['a'][1];
        elseif (isset($x['t'])) $j['telegram'][] = $x['t']; elseif (isset($x['f'])) $j['fotos'][] = $x['f']; });
    return $j;
}
/* Restauración por partes: 1) se comprueba el archivo completo sin tocar nada; 2) se aplica línea por línea en UNA transacción
   (si algo falla, la base queda como estaba). Mismo resultado que respaldo_restaurar() con el arreglo. */
function respaldo2_restaurar($f, $autor) {
    $fin = respaldo2_recorrer($f, null);
    respaldo_crear('antesrestaurar'); respaldo_reponer_antes();
    $tx = tx_ini(); $n = 0; $vistos = [];
    try {
        $hayU = (int) ($fin['n']['usuarios'] ?? 0) > 0; $hayF = isset($fin['n']['fotos']);
        $tot = respaldo_reponer_ini($hayU, isset($fin['n']['ajustes']), isset($fin['n']['telegram'])); if ($hayF) q('DELETE FROM fotos'); // 1.9.72 (BAK-05)
        respaldo2_recorrer($f, function ($x) use (&$n, &$vistos, $autor, $tot) {
            if (isset($x['d'])) { $p = (string) $x['d']; if (!path_valido($p) || $x['v'] === null) return; $vistos[$p] = 1; doc_put($p, $x['v'], $autor); $n++; }
            elseif (isset($x['u'])) respaldo_reponer_usuario($x['u'], $tot);
            elseif (isset($x['a'])) respaldo_reponer_ajuste($x['a'][0], $x['a'][1]);
            elseif (isset($x['t'])) respaldo_reponer_telegram($x['t']);
            elseif (isset($x['f'])) { $fo = $x['f']; if (preg_match('/^[0-9a-f]{32}$/', (string) ($fo['id'] ?? ''))) q('INSERT INTO fotos (id, almacen, clave, tipo, bytes, autor, creado, carpeta) VALUES (?,?,?,?,?,?,?,?)', [$fo['id'], (string) $fo['almacen'], (string) $fo['clave'], (string) $fo['tipo'], (int) $fo['bytes'], $fo['autor'] ?? null, (int) $fo['creado'], $fo['carpeta'] ?? null]); }
        });
        foreach (q('SELECT path FROM docs WHERE eliminado=0')->fetchAll() as $r) if (!isset($vistos[$r['path']])) { doc_put($r['path'], null, $autor); $n++; }
        try { q("INSERT INTO sesiones_revocadas (token_hash, familia, usuario_id, t, motivo) SELECT token_hash, familia, usuario_id, ?, 'restaurar' FROM sesiones", [ahora_ms()]); } catch (Throwable $e) {}
        q('DELETE FROM sesiones');
        if ($tx) tx_ok();
    } catch (Throwable $e) { if ($tx) tx_mal(); throw $e; }
    return $n;
}

