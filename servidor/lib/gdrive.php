<?php
/* 1.9.48: copia nocturna en Google Drive (pedido del dueño: «que cada noche se guarden las fotos y los correos en Google Drive
   automáticamente; lo mejor para no saturar el VPS; que el VPS no salga tan caro»).
   - Cada noche (de 1 a 5 a. m., hora de la empresa) el cron copia a Drive, por tandas de ~45 s, las fotos y los correos
     enviados que aún no estén copiados: Custodiapp/AAAA-MM/<Guía>/ (fotos de los reportes y correos .html del servicio);
     lo que no es de un servicio (fotos de perfiles, vehículos, documentos) va a Custodiapp/Otros/<carpeta>/.
   - Opcional «liberar el servidor»: las fotos ya copiadas (comprobada su huella MD5 con la de Drive) y con más de N días se
     borran del disco del VPS; la ficha de la foto queda apuntando a Drive y el sistema la trae de allí cuando alguien la abre.
   - Acceso: OAuth de Google con el permiso mínimo «drive.file» (solo ve y crea lo que el propio sistema subió, no el resto
     del Drive). El token de renovación y el secreto del cliente se guardan cifrados (gd_refresh, gd_secreto).
   RCC_GD_BASE solo se usa en las pruebas (un Google simulado en la misma máquina). */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/docs.php';
require_once __DIR__ . '/seguridad.php';
require_once __DIR__ . '/almacen.php';

const GD_SCOPE = 'https://www.googleapis.com/auth/drive.file';
function gd_base($que) { $b = rtrim((string) getenv('RCC_GD_BASE'), '/'); if ($b !== '') return $b . '/' . $que;
    return ['auth' => 'https://accounts.google.com/o/oauth2/v2/auth', 'token' => 'https://oauth2.googleapis.com/token', 'api' => 'https://www.googleapis.com/drive/v3', 'upload' => 'https://www.googleapis.com/upload/drive/v3'][$que]; }
function gd_cfg() { $c = (doc_get('config/general') ?: [])['gdrive'] ?? []; $c = is_array($c) ? $c : [];
    return array_merge(['activo' => false, 'cliente_id' => '', 'carpeta' => 'Custodiapp', 'liberar_dias' => 0, 'desde' => 1, 'hasta' => 5], $c); }
function gd_conectado() { return (bool) cfg('gd_refresh') && gd_cfg()['cliente_id'] !== '' && cfg('gd_secreto'); }
function gd_redirect() { return url_base() . 'api/index.php?r=gdrive_cb'; }
function gd_url_autorizar($uid) {
    $c = gd_cfg(); if ($c['cliente_id'] === '' || !cfg('gd_secreto')) throw new RuntimeException('Escriba primero el ID de cliente y el secreto de Google y guarde.');
    $st = bin2hex(random_bytes(16)); ajuste_guardar('gd_state', json_encode(['s' => $st, 'u' => $uid, 't' => time()]));
    return gd_base('auth') . '?' . http_build_query(['client_id' => $c['cliente_id'], 'redirect_uri' => gd_redirect(), 'response_type' => 'code', 'scope' => GD_SCOPE, 'access_type' => 'offline', 'prompt' => 'consent', 'include_granted_scopes' => 'true', 'state' => $st]);
}
function gd_http($metodo, $url, $cuerpo = null, array $hdr = []) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $metodo, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false, CURLOPT_HTTPHEADER => $hdr, CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS]);
    if ($cuerpo !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $cuerpo);
    $o = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); $e = curl_error($ch);
    if ($code === 0) throw new RuntimeException('Sin conexión con Google: ' . $e);
    return [$code, (string) $o];
}
// Cambia el código de autorización por el token de renovación (lo llama ?r=gdrive_cb)
function gd_canjear($code, $state) {
    $s = json_decode((string) ajuste('gd_state', ''), true); ajuste_guardar('gd_state', '');
    if (!is_array($s) || !hash_equals((string) ($s['s'] ?? ''), (string) $state) || time() - (int) ($s['t'] ?? 0) > 900) throw new RuntimeException('La autorización venció o no es válida. Vuelva a tocar «Conectar con Google».');
    $c = gd_cfg();
    [$h, $o] = gd_http('POST', gd_base('token'), http_build_query(['code' => (string) $code, 'client_id' => $c['cliente_id'], 'client_secret' => cfg('gd_secreto'), 'redirect_uri' => gd_redirect(), 'grant_type' => 'authorization_code']), ['Content-Type: application/x-www-form-urlencoded']);
    $j = json_decode($o, true) ?: [];
    if ($h !== 200 || empty($j['refresh_token'])) throw new RuntimeException('Google no entregó el permiso (' . $h . ($j['error'] ?? '' ? ': ' . $j['error'] : '') . ').');
    if (!cfg_guardar(['gd_refresh' => $j['refresh_token']])) throw new RuntimeException('No se pudo guardar config.local.php (permiso de escritura).');
    ajuste_guardar('gd_tok', json_encode(['a' => $j['access_token'] ?? '', 'e' => time() + (int) ($j['expires_in'] ?? 3000) - 120]));
    return (string) ($s['u'] ?? '');
}
function gd_token() {
    $t = json_decode((string) ajuste('gd_tok', ''), true); if (is_array($t) && ($t['a'] ?? '') !== '' && (int) ($t['e'] ?? 0) > time()) return $t['a'];
    if (!gd_conectado()) throw new RuntimeException('Conecte primero Google Drive en Integraciones.');
    $c = gd_cfg();
    [$h, $o] = gd_http('POST', gd_base('token'), http_build_query(['client_id' => $c['cliente_id'], 'client_secret' => cfg('gd_secreto'), 'refresh_token' => cfg('gd_refresh'), 'grant_type' => 'refresh_token']), ['Content-Type: application/x-www-form-urlencoded']);
    $j = json_decode($o, true) ?: [];
    if ($h !== 200 || empty($j['access_token'])) throw new RuntimeException(($j['error'] ?? '') === 'invalid_grant' ? 'Google retiró el permiso: vuelva a tocar «Conectar con Google».' : 'Google no renovó el permiso (' . $h . ').');
    ajuste_guardar('gd_tok', json_encode(['a' => $j['access_token'], 'e' => time() + (int) ($j['expires_in'] ?? 3000) - 120]));
    return $j['access_token'];
}
function gd_api($metodo, $ruta, $cuerpo = null, $tipo = 'application/json', $base = 'api') {
    $hdr = ['Authorization: Bearer ' . gd_token()]; if ($cuerpo !== null) $hdr[] = 'Content-Type: ' . $tipo;
    [$h, $o] = gd_http($metodo, gd_base($base) . $ruta, $cuerpo, $hdr);
    if ($h === 401) { ajuste_guardar('gd_tok', ''); $hdr[0] = 'Authorization: Bearer ' . gd_token(); [$h, $o] = gd_http($metodo, gd_base($base) . $ruta, $cuerpo, $hdr); }
    return [$h, $o];
}
function gd_quien() { [$h, $o] = gd_api('GET', '/about?fields=user(emailAddress,displayName),storageQuota(limit,usage)'); $j = json_decode($o, true) ?: [];
    if ($h !== 200) throw new RuntimeException('Google Drive respondió ' . $h . '.'); return ['correo' => (string) ($j['user']['emailAddress'] ?? ''), 'limite' => (int) ($j['storageQuota']['limit'] ?? 0), 'uso' => (int) ($j['storageQuota']['usage'] ?? 0)]; }

/* ---- carpetas y archivos ---- */
function gd_nombre_ok($s) { $s = preg_replace('/[\\\\\/:*?"<>|\x00-\x1f]+/u', '-', trim((string) $s)); return mb_substr($s !== '' ? $s : 'sin-nombre', 0, 120); }
function gd_carpeta(array $ruta) {
    $padre = 'root'; $clave = '';
    foreach ($ruta as $p) { $p = gd_nombre_ok($p); $clave .= '/' . $p; $k = 'gd_dir:' . substr(hash('sha256', $clave), 0, 40);
        $id = (string) ajuste($k, '');
        if ($id === '') { $meta = ['name' => $p, 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => [$padre]];
            [$h, $o] = gd_api('POST', '/files?fields=id', json_encode($meta, JSON_UNESCAPED_UNICODE)); $j = json_decode($o, true) ?: [];
            if ($h !== 200 || empty($j['id'])) throw new RuntimeException('No se pudo crear la carpeta «' . $p . '» en Drive (' . $h . ').');
            $id = $j['id']; ajuste_guardar($k, $id); }
        $padre = $id; }
    return $padre;
}
function gd_subir($bytes, $nombre, $mime, $padre) {
    $b = 'rcc' . bin2hex(random_bytes(8)); $meta = json_encode(['name' => gd_nombre_ok($nombre), 'parents' => [$padre]], JSON_UNESCAPED_UNICODE);
    $cuerpo = "--$b\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n$meta\r\n--$b\r\nContent-Type: $mime\r\n\r\n" . $bytes . "\r\n--$b--";
    [$h, $o] = gd_api('POST', '/files?uploadType=multipart&fields=id,md5Checksum', $cuerpo, 'multipart/related; boundary=' . $b, 'upload'); $j = json_decode($o, true) ?: [];
    if ($h === 403 || $h === 429) throw new RuntimeException('Google Drive pidió esperar (límite de uso). Se sigue la próxima noche.');
    if ($h !== 200 || empty($j['id'])) throw new RuntimeException('No se pudo subir «' . $nombre . '» a Drive (' . $h . ').');
    return ['id' => $j['id'], 'md5' => (string) ($j['md5Checksum'] ?? '')];
}
function gd_bajar($id) {
    if (!preg_match('/^[A-Za-z0-9_-]{1,200}$/', (string) $id)) return null;
    [$h, $o] = gd_api('GET', '/files/' . rawurlencode($id) . '?alt=media'); return $h === 200 ? $o : null;
}

/* ---- registro de lo copiado ---- */
function gd_esquema() {
    static $h = false; if ($h) return; $h = true; if (ajuste('gd_esq', '') === '2') return;
    // 1.9.50: con la misma intercalación que las demás tablas (MySQL 8 usa utf8mb4_0900_ai_ci por defecto y el cruce con «fotos» daba el error 1267)
    $t = es_sqlite() ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    db()->exec("CREATE TABLE IF NOT EXISTS gd_copias (tipo VARCHAR(10) NOT NULL, ref VARCHAR(64) NOT NULL, drive_id VARCHAR(200) NOT NULL, md5 VARCHAR(40) NULL, t BIGINT NOT NULL, PRIMARY KEY (tipo, ref))$t");
    if (!es_sqlite()) db()->exec('ALTER TABLE gd_copias CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); // repara la tabla creada por la 1.9.48 / 1.9.49
    ajuste_guardar('gd_esq', '2');
}
// Foto → servicio (guía y mes) según los reportes que la mencionan
function gd_mapa_fotos(array $ids) {
    $o = []; if (!$ids) return $o; $set = array_flip($ids); $srv = [];
    foreach (q("SELECT path, data FROM docs WHERE eliminado=0 AND coll LIKE 'servicios/%' AND actualizado >= ?", [ahora_ms() - 120 * 86400000])->fetchAll() as $r) {
        if (!preg_match_all('/[0-9a-f]{32}/', (string) $r['data'], $m)) continue;
        $hay = array_values(array_filter(array_unique($m[0]), fn($x) => isset($set[$x]))); if (!$hay) continue;
        $sid = explode('/', $r['path'])[1] ?? ''; if (!isset($srv[$sid])) { $s = doc_get('servicios/' . $sid) ?: []; $srv[$sid] = ['guia' => (string) ($s['numero'] ?? $sid), 'mes' => substr((string) ($s['inicioRuta'] ?? $s['creado'] ?? ''), 0, 7)]; }
        foreach ($hay as $x) $o[$x] = $srv[$sid];
    }
    return $o;
}
function gd_hora_ok() { $c = gd_cfg(); $h = (int) (function_exists('hora_local') ? hora_local(null, 'G') : date('G')); $d = (int) $c['desde']; $a = (int) $c['hasta']; return $d <= $a ? ($h >= $d && $h < $a) : ($h >= $d || $h < $a); }
// Una tanda de copia (cron de noche o «Copiar ahora»). Devuelve cuántas fotos y correos se copiaron y cuántas fotos se liberaron.
function gd_copiar($presupuesto = 45) {
    gd_esquema(); $c = gd_cfg(); $t0 = microtime(true); $raiz = $c['carpeta'] ?: 'Custodiapp'; $o = ['fotos' => 0, 'correos' => 0, 'liberadas' => 0, 'errores' => 0];
    $L = q("SELECT f.* FROM fotos f LEFT JOIN gd_copias g ON g.tipo='foto' AND g.ref=f.id WHERE g.ref IS NULL AND f.almacen<>'gdrive' ORDER BY f.creado LIMIT 300")->fetchAll();
    $mapa = gd_mapa_fotos(array_column($L, 'id'));
    foreach ($L as $f) {
        if (microtime(true) - $t0 > $presupuesto) break;
        $b = almacen_leer($f['almacen'], $f['clave']);
        if ($b === null) { q('INSERT INTO gd_copias (tipo, ref, drive_id, md5, t) VALUES (?,?,?,?,?)', ['foto', $f['id'], '-', null, ahora_ms()]); $o['faltantes'] = ($o['faltantes'] ?? 0) + 1; continue; } // el archivo ya no está en el disco: se anota una vez y no se reintenta cada noche
        $fecha = (int) $f['creado']; $mp = $mapa[$f['id']] ?? null; $ext = str_contains((string) $f['tipo'], 'png') ? 'png' : (str_contains((string) $f['tipo'], 'webp') ? 'webp' : 'jpg');
        $ruta = $mp ? [$raiz, ($mp['mes'] ?: date('Y-m', intdiv($fecha, 1000))), $mp['guia']] : [$raiz, 'Otros', $f['carpeta'] ?: 'varias'];
        $nombre = date('Ymd-His', intdiv($fecha, 1000)) . '_' . substr($f['id'], 0, 8) . '.' . $ext;
        try { $r = gd_subir($b, $nombre, $f['tipo'] ?: 'image/jpeg', gd_carpeta($ruta)); }
        catch (RuntimeException $e) { $o['errores']++; ajuste_guardar('gd_ult_error', $e->getMessage()); if (str_contains($e->getMessage(), 'límite')) break; continue; }
        if ($r['md5'] !== '' && $r['md5'] !== md5($b)) { $o['errores']++; ajuste_guardar('gd_ult_error', 'La copia de una foto no coincide con el original: se reintentará.'); continue; }
        q('INSERT INTO gd_copias (tipo, ref, drive_id, md5, t) VALUES (?,?,?,?,?)', ['foto', $f['id'], $r['id'], $r['md5'] ?: md5($b), ahora_ms()]); $o['fotos']++;
    }
    // correos enviados (el HTML tal como salió), en la carpeta de su guía
    $C = q("SELECT c.* FROM correos c LEFT JOIN gd_copias g ON g.tipo='correo' AND g.ref=CAST(c.id AS CHAR) WHERE g.ref IS NULL AND c.estado='enviado' ORDER BY c.id LIMIT 300")->fetchAll();
    foreach ($C as $m) {
        if (microtime(true) - $t0 > $presupuesto) break;
        $a = json_decode((string) $m['carga'], true) ?: []; $html = (string) ($a['html'] ?? $a['htmlBody'] ?? ''); if ($html === '') $html = '<pre>' . htmlspecialchars((string) ($a['body'] ?? $a['text'] ?? ''), ENT_QUOTES, 'UTF-8') . '</pre>';
        $hdr = '<p style="font:13px Arial;color:#555">Para: ' . htmlspecialchars((string) $m['para'], ENT_QUOTES, 'UTF-8') . '<br>Asunto: ' . htmlspecialchars((string) $m['asunto'], ENT_QUOTES, 'UTF-8') . '<br>Enviado: ' . (function_exists('hora_local') ? hora_local((int) ($m['enviado'] ?: $m['creado'])) : date('d/m/Y H:i', intdiv((int) $m['creado'], 1000))) . '</p><hr>';
        $guia = preg_match('/Gu[ií]a\s+([A-Za-z0-9._-]{2,40})/u', (string) $m['asunto'], $g) ? $g[1] : '';
        $ms = (int) ($m['enviado'] ?: $m['creado']);
        $ruta = $guia !== '' ? [$raiz, date('Y-m', intdiv($ms, 1000)), $guia, 'Correos'] : [$raiz, 'Correos', date('Y-m', intdiv($ms, 1000))];
        try { $r = gd_subir('<!doctype html><meta charset="utf-8">' . $hdr . $html, date('Ymd-His', intdiv($ms, 1000)) . '_' . mb_substr(gd_nombre_ok($m['asunto']), 0, 80) . '.html', 'text/html', gd_carpeta($ruta)); }
        catch (RuntimeException $e) { $o['errores']++; ajuste_guardar('gd_ult_error', $e->getMessage()); if (str_contains($e->getMessage(), 'límite')) break; continue; }
        q('INSERT INTO gd_copias (tipo, ref, drive_id, md5, t) VALUES (?,?,?,?,?)', ['correo', (string) $m['id'], $r['id'], $r['md5'], ahora_ms()]); $o['correos']++;
    }
    // liberar el disco del VPS: fotos ya copiadas (huella comprobada) con más de N días
    $dias = (int) $c['liberar_dias'];
    if ($dias > 0) foreach (q("SELECT f.id, f.clave, g.drive_id, g.md5 FROM fotos f JOIN gd_copias g ON g.tipo='foto' AND g.ref=f.id WHERE f.almacen='local' AND f.creado < ? LIMIT 500", [ahora_ms() - $dias * 86400000])->fetchAll() as $x) {
        if (microtime(true) - $t0 > $presupuesto + 10) break;
        $ruta = dir_datos() . '/' . $x['clave']; if (!is_file($ruta) || md5_file($ruta) !== $x['md5']) continue;
        q("UPDATE fotos SET almacen='gdrive', clave=? WHERE id=?", [$x['drive_id'], $x['id']]); @unlink($ruta); $o['liberadas']++;
    }
    ajuste_guardar('gd_ultimo', json_encode($o + ['t' => ahora_ms()]));
    if ($o['fotos'] || $o['correos'] || $o['liberadas']) { try { auditar('gdrive_copia', $o['fotos'] . ' fotos, ' . $o['correos'] . ' correos, ' . $o['liberadas'] . ' liberadas'); } catch (Throwable $e) {} }
    return $o;
}
function gd_estado() {
    gd_esquema(); $c = gd_cfg();
    $n = fn($sql) => (int) (q1($sql)['n'] ?? 0);
    return ['cfg' => ['activo' => (bool) $c['activo'], 'cliente_id' => $c['cliente_id'], 'carpeta' => $c['carpeta'], 'liberar_dias' => (int) $c['liberar_dias'], 'desde' => (int) $c['desde'], 'hasta' => (int) $c['hasta']],
        'secreto' => (bool) cfg('gd_secreto'), 'conectado' => gd_conectado(), 'redirect' => gd_redirect(),
        'fotos_copiadas' => $n("SELECT COUNT(*) n FROM gd_copias WHERE tipo='foto' AND drive_id<>'-'"), 'fotos_faltantes' => $n("SELECT COUNT(*) n FROM gd_copias WHERE tipo='foto' AND drive_id='-'"), 'fotos_pendientes' => $n("SELECT COUNT(*) n FROM fotos f LEFT JOIN gd_copias g ON g.tipo='foto' AND g.ref=f.id WHERE g.ref IS NULL AND f.almacen<>'gdrive'"),
        'fotos_liberadas' => $n("SELECT COUNT(*) n FROM fotos WHERE almacen='gdrive'"), 'correos_copiados' => $n("SELECT COUNT(*) n FROM gd_copias WHERE tipo='correo'"),
        'ultimo' => json_decode((string) ajuste('gd_ultimo', ''), true), 'error' => (string) ajuste('gd_ult_error', '')];
}
