<?php
/* 1.7.8: Centro de Seguridad y Estado del Sistema (solo coordinador).
   Reúne en una pantalla lo que ya existía disperso: salud del servidor (monitor.php, recursos_servidor), bitácora con sello,
   y agrega: actividad sospechosa de los últimos 7 días, sesiones abiertas con cierre individual, verificación de integridad
   de archivos (huellas SHA-256 de lib/integridad.json, generado al empaquetar) y errores con número de incidente.
   No cambia la arquitectura: solo lee tablas existentes (auditoria, sesiones, ajustes) y archivos del propio servidor. */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/monitor.php';

// Acciones de la bitácora que cuentan como intento sospechoso
const CENTRO_SOSPECHOSAS = ['ingreso_fallido', 'dos_pasos_fallido', 'captcha_rechazado', 'escolta_rechazado', 'sesion_rechazada', 'gps_rechazado', 'gps_sms_rechazado', 'alerta_seguridad', 'acceso_denegado'];

function centro_salud() {
    $base = realpath(__DIR__ . '/..'); $ahora = time();
    $bd = ['ok' => true, 'version' => ''];
    try { q1('SELECT 1 x'); $bd['version'] = (string) db()->getAttribute(PDO::ATTR_SERVER_VERSION); $bd['motor'] = es_sqlite() ? 'SQLite' : 'MySQL'; } catch (Throwable $e) { $bd['ok'] = false; }
    $rec = recursos_servidor();
    $lic = []; try { require_once __DIR__ . '/licencia.php'; $l = licencia_estado(); $lic = ['estado' => $l['estado'] ?? '', 'vence' => $l['vence'] ?? null, 'dias' => $l['dias'] ?? null, 'verificado' => isset($l['_ok']) ? (int) $l['_ok'] : null]; } catch (Throwable $e) { $lic = ['estado' => 'error']; }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    $correos = null; try { $correos = (int) q1("SELECT COUNT(*) n FROM correos WHERE estado<>'enviado' AND creado < ?", [ahora_ms() - 3600000])['n']; } catch (Throwable $e) {}
    require_once __DIR__ . '/monitor.php'; $mon = []; try { $mon = monitor_revisar(); } catch (Throwable $e) {}
    $aud = json_decode((string) ajuste('aud_verif', ''), true) ?: null;
    $int = json_decode((string) ajuste('integ_ult', ''), true) ?: null;
    return [
        'version' => RCC_VERSION, 'php' => PHP_VERSION, 'memoria' => ini_get('memory_limit'), 'bd' => $bd, 'https' => $https,
        'disco_libre' => @disk_free_space($base) ?: null, 'disco_total' => @disk_total_space($base) ?: null,
        'carga' => $rec['carga'], 'nucleos' => $rec['cpu_nucleos'], 'ram_total' => $rec['ram_total'], 'ram_libre' => $rec['ram_libre'], 'uptime' => $rec['uptime'],
        'cron' => (int) ajuste('cron_ultimo', 0) ?: null, 'respaldo' => (int) ajuste('respaldo_ultimo', 0) ?: null, 'correos_atascados' => $correos,
        'licencia' => $lic, 'monitor' => $mon, 'auditoria' => $aud, 'integridad' => $int, 'ahora' => $ahora,
        // 1.8.6: copia de respaldos fuera del servidor, prueba de restauración y compatibilidad del entorno
        'resp_externo' => json_decode((string) ajuste('respaldo_externo', ''), true) ?: null, 'resp_externo_disp' => (bool) (cfg('s3_bucket') && cfg('s3_clave_acceso') && cfg('s3_clave_secreta')), 'resp_prueba' => json_decode((string) ajuste('respaldo_prueba', ''), true) ?: null, 'compat' => centro_compat($bd),
    ];
}

function centro_sospechosos($dias = 7) {
    $desde = ahora_ms() - $dias * 86400000; $in = implode(',', array_fill(0, count(CENTRO_SOSPECHOSAS), '?'));
    $porIp = []; $porAccion = [];
    try {
        foreach (q("SELECT ip, accion, COUNT(*) n, MAX(t) ult FROM auditoria WHERE t > ? AND accion IN ($in) GROUP BY ip, accion", array_merge([$desde], CENTRO_SOSPECHOSAS))->fetchAll() as $r) {
            $ip = (string) ($r['ip'] ?? ''); $n = (int) $r['n'];
            $porAccion[$r['accion']] = ($porAccion[$r['accion']] ?? 0) + $n;
            if (!isset($porIp[$ip])) $porIp[$ip] = ['ip' => $ip, 'n' => 0, 'ult' => 0, 'acciones' => []];
            $porIp[$ip]['n'] += $n; $porIp[$ip]['ult'] = max($porIp[$ip]['ult'], (int) $r['ult']); $porIp[$ip]['acciones'][$r['accion']] = $n;
        }
    } catch (Throwable $e) {}
    $ips = array_values(array_filter($porIp, fn($x) => $x['n'] >= 3)); usort($ips, fn($a, $b) => $b['n'] <=> $a['n']); $ips = array_slice($ips, 0, 25);
    // Usuarios que entraron desde 3 o más direcciones distintas en el periodo (posible cuenta compartida o robada)
    $multi = [];
    try { foreach (q("SELECT a.usuario_id, COUNT(DISTINCT a.ip) n, u.nombre, u.usuario, u.rol FROM auditoria a LEFT JOIN usuarios u ON u.id=a.usuario_id WHERE a.t > ? AND a.accion='ingreso' AND a.usuario_id IS NOT NULL GROUP BY a.usuario_id, u.nombre, u.usuario, u.rol HAVING COUNT(DISTINCT a.ip) >= 3 ORDER BY n DESC LIMIT 20", [$desde])->fetchAll() as $r) $multi[] = ['uid' => $r['usuario_id'], 'nombre' => $r['nombre'] ?: $r['usuario'], 'rol' => $r['rol'], 'ips' => (int) $r['n']]; } catch (Throwable $e) {}
    $crit = [];
    try { foreach (q("SELECT a.t, a.accion, a.detalle, a.ip, u.nombre FROM auditoria a LEFT JOIN usuarios u ON u.id=a.usuario_id WHERE a.t > ? AND a.nivel='critico' ORDER BY a.id DESC LIMIT 30", [$desde])->fetchAll() as $r) $crit[] = ['t' => (int) $r['t'], 'accion' => $r['accion'], 'detalle' => $r['detalle'], 'ip' => $r['ip'], 'nombre' => $r['nombre']]; } catch (Throwable $e) {}
    return ['dias' => $dias, 'por_accion' => $porAccion, 'ips' => $ips, 'multi_ip' => $multi, 'criticos' => $crit];
}

function centro_errores($lim = 30) {
    $o = [];
    try { foreach (q("SELECT t, detalle, ip FROM auditoria WHERE accion='error_sistema' ORDER BY id DESC LIMIT " . (int) $lim)->fetchAll() as $r) { $d = (string) $r['detalle']; $id = preg_match('/^\[(E-\d{6}-[A-F0-9]{4,})\]\s*/', $d, $m) ? $m[1] : ''; $o[] = ['t' => (int) $r['t'], 'incidente' => $id, 'detalle' => $id ? substr($d, strlen($m[0])) : $d, 'ip' => $r['ip']]; } } catch (Throwable $e) {}
    return $o;
}

// Identificador corto y no reversible de una sesión (primeros 12 caracteres de la huella del token)
function centro_sesiones($tokActual = '') {
    $act = $tokActual ? substr(hash('sha256', $tokActual), 0, 12) : ''; $o = []; $ahora = ahora_ms();
    foreach (q('SELECT s.token_hash, s.usuario_id, s.creado, s.expira, s.agente, s.visto, s.ip, u.nombre, u.usuario, u.rol FROM sesiones s LEFT JOIN usuarios u ON u.id=s.usuario_id WHERE s.expira > ? AND s.sucesor IS NULL ORDER BY COALESCE(s.visto, s.creado) DESC LIMIT 500', [$ahora])->fetchAll() as $s) {
        $id = substr((string) $s['token_hash'], 0, 12);
        $o[] = ['id' => $id, 'uid' => $s['usuario_id'], 'nombre' => $s['nombre'] ?: $s['usuario'], 'rol' => $s['rol'], 'creado' => (int) $s['creado'], 'visto' => (int) ($s['visto'] ?: $s['creado']), 'ip' => (string) $s['ip'], 'agente' => mb_substr((string) $s['agente'], 0, 160), 'app' => ((int) $s['expira'] - $ahora) > 400 * 86400000, 'actual' => $id === $act];
    }
    return $o;
}
// 1.9.0: el coordinador cierra de una vez todas las sesiones abiertas menos la suya (fuga de información, teléfono perdido, cambio de personal)
function centro_sesiones_cerrar_otras($tokActual) {
    $h = hash('sha256', (string) $tokActual); if (!$tokActual) return 0;
    $fam = array_flip(sesion_familia($h)); $n = 0; // 1.9.69: toda familia ajena, con marca de revocado; la del coordinador queda
    foreach (q('SELECT token_hash FROM sesiones')->fetchAll() as $r) if (!isset($fam[$r['token_hash']]) && q1('SELECT 1 AS x FROM sesiones WHERE token_hash=?', [$r['token_hash']])) $n += sesion_revocar_familia($r['token_hash'], 'centro_todas');
    return $n;
}
function centro_sesion_cerrar($id) {
    // Todas las de un usuario: ya existe «sesiones_cerrar» (Usuarios); aquí se cierra una sola sesión
    if (!preg_match('/^[a-f0-9]{12}$/', $id)) return 0;
    $n = 0; foreach (q('SELECT token_hash FROM sesiones WHERE token_hash LIKE ?', [$id . '%'])->fetchAll() as $r) $n += sesion_revocar_familia($r['token_hash'], 'centro'); return $n; // 1.9.69: la familia completa
}

/* Integridad: compara cada archivo del sistema con la huella SHA-256 guardada al empaquetar (lib/integridad.json).
   La huella del propio manifiesto se fija en la base de datos la primera vez que se ve cada versión: si alguien cambia
   un archivo Y el manifiesto sin cambiar de versión, también se detecta. */
function centro_integridad($avisar = false) {
    $base = realpath(__DIR__ . '/..'); $f = __DIR__ . '/integridad.json'; $r = ['t' => time(), 'ok' => false, 'revisados' => 0, 'cambiados' => [], 'faltan' => [], 'manifiesto' => 'ok'];
    $raw = @file_get_contents($f); $man = $raw !== false ? json_decode($raw, true) : null;
    if (!is_array($man) || !is_array($man['archivos'] ?? null)) { $r['manifiesto'] = 'falta'; ajuste_guardar('integ_ult', json_encode($r)); return $r; }
    $h = hash('sha256', $raw); $k = 'integ_man:' . ($man['version'] ?? '');
    $prev = ajuste($k, ''); if ($prev === '' || $prev === null) ajuste_guardar($k, $h); elseif (!hash_equals((string) $prev, $h)) $r['manifiesto'] = 'alterado';
    if (($man['version'] ?? '') !== RCC_VERSION) $r['manifiesto'] = $r['manifiesto'] === 'ok' ? 'otra_version' : $r['manifiesto'];
    foreach ($man['archivos'] as $rel => $sha) {
        if (!is_string($rel) || strpos($rel, '..') !== false) continue;
        $p = $base . '/' . $rel; $r['revisados']++;
        // 1.8.7: el instalador se borra solo al terminar y config.ejemplo.php se puede borrar por seguridad: si faltan no es alarma (si están, se revisan)
        if (!is_file($p)) { if (!in_array($rel, ['instalar.php', 'config.ejemplo.php'], true)) $r['faltan'][] = $rel; $r['revisados']--; continue; }
        if (!hash_equals((string) $sha, (string) hash_file('sha256', $p))) $r['cambiados'][] = $rel;
    }
    $r['ok'] = !$r['cambiados'] && !$r['faltan'] && $r['manifiesto'] === 'ok';
    $r['cambiados'] = array_slice($r['cambiados'], 0, 100); $r['faltan'] = array_slice($r['faltan'], 0, 100);
    ajuste_guardar('integ_ult', json_encode($r));
    if (!$r['ok'] && $avisar) {
        $det = 'Cambiados: ' . count($r['cambiados']) . ' · faltan: ' . count($r['faltan']) . ' · manifiesto: ' . $r['manifiesto'];
        if ((int) ajuste('integ_av', 0) < time() - 12 * 3600) { ajuste_guardar('integ_av', (string) time()); auditar('integridad_alterada', 'Archivos del sistema modificados: ' . $det, null, 'critico'); } // auditar() en nivel crítico ya avisa por Telegram y correo
    }
    return $r;
}
function centro_integridad_auto() { if ((int) (json_decode((string) ajuste('integ_ult', ''), true)['t'] ?? 0) > time() - 86000) return null; return centro_integridad(true); }

/* 1.8.6: matriz de compatibilidad (docs/COMPATIBILIDAD.md) comparada con el servidor actual.
   PHP 8.1 es el mínimo real (el código usa array_is_list, str_starts_with…); MySQL 5.7+/MariaDB 10.3+ o SQLite 3.31+. */
function centro_compat($bd = null) {
    $o = []; $add = function ($n, $v, $e, $nota) use (&$o) { $o[] = ['nombre' => $n, 'valor' => $v, 'estado' => $e, 'nota' => $nota]; };
    $pv = PHP_VERSION; $add('PHP', $pv, version_compare($pv, '8.1', '<') ? 'bad' : (version_compare($pv, '8.6', '>=') ? 'warn' : 'ok'), version_compare($pv, '8.1', '<') ? 'Mínimo PHP 8.1. Cambie la versión en el panel del hosting.' : 'Soportado: 8.1 a 8.5.');
    foreach (['pdo' => 'obligatoria', 'openssl' => 'obligatoria', 'curl' => 'obligatoria', 'mbstring' => 'obligatoria', 'json' => 'obligatoria', 'zip' => 'para actualizar con un botón', 'gd' => 'para fotos, firmas e iconos', 'intl' => 'recomendada (fechas y monedas)'] as $x => $para)
        $add('Extensión ' . $x, extension_loaded($x) ? 'sí' : 'no', extension_loaded($x) ? 'ok' : ($para === 'obligatoria' ? 'bad' : 'warn'), $para);
    $mot = es_sqlite() ? 'SQLite' : 'MySQL'; $ver = is_array($bd) ? (string) ($bd['version'] ?? '') : ''; if ($ver === '') { try { $ver = (string) db()->getAttribute(PDO::ATTR_SERVER_VERSION); } catch (Throwable $e) {} }
    if (es_sqlite()) $add('Base de datos', 'SQLite ' . $ver, version_compare($ver, '3.31', '<') ? 'bad' : 'ok', 'SQLite 3.31+. Para más de 10 usuarios a la vez se recomienda MySQL/MariaDB.');
    else { $maria = stripos($ver, 'maria') !== false; $num = preg_match('/(\d+\.\d+(\.\d+)?)/', $ver, $m) ? $m[1] : '0'; $min = $maria ? '10.3' : '5.7'; $add('Base de datos', ($maria ? 'MariaDB ' : 'MySQL ') . $num, version_compare($num, $min, '<') ? 'bad' : 'ok', $maria ? 'MariaDB 10.3+.' : 'MySQL 5.7+ (recomendado 8.0).'); }
    $sw = (string) ($_SERVER['SERVER_SOFTWARE'] ?? ''); $ng = stripos($sw, 'nginx') !== false;
    $add('Servidor web', $sw !== '' ? mb_substr($sw, 0, 40) : '—', $ng ? 'warn' : 'ok', $ng ? 'Nginx no lee .htaccess: aplique las reglas de docs/HARDENING.md para proteger datos/.' : 'Apache, LiteSpeed y OpenLiteSpeed usan el .htaccess incluido.');
    $ml = monitor_memoria_mb(); $add('Memoria de PHP', ini_get('memory_limit'), $ml < 128 ? 'bad' : ($ml < 256 ? 'warn' : 'ok'), 'Recomendado 256M o más.');
    $add('Tiempo máximo de PHP', (string) ini_get('max_execution_time') . ' s', ((int) ini_get('max_execution_time') > 0 && (int) ini_get('max_execution_time') < 60) ? 'warn' : 'ok', 'Recomendado 120 s o más (actualizaciones y respaldos grandes).');
    return $o;
}
