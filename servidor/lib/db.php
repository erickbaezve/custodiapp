<?php
require_once __DIR__ . '/config.php';

function db() {
    static $pdo = null;
    if ($pdo) return $pdo;
    rotacion_revisar(); // 1.9.72 (INF-05)
    $dsn = cfg('db_dsn');
    if (!$dsn) {
        $h = cfg('db_host', 'localhost'); $n = cfg('db_nombre'); $p = cfg('db_puerto', '3306');
        $dsn = "mysql:host=$h;port=$p;dbname=$n;charset=utf8mb4";
        $sock = cfg('db_socket'); // Cloud SQL: /cloudsql/PROYECTO:REGION:INSTANCIA
        if ($sock) $dsn = "mysql:unix_socket=$sock;dbname=$n;charset=utf8mb4";
    }
    $pdo = new PDO($dsn, cfg('db_usuario'), cfg('db_clave'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    if (es_sqlite()) { $pdo->exec('PRAGMA journal_mode=WAL'); $pdo->exec('PRAGMA busy_timeout=5000'); }
    return $pdo;
}
function es_sqlite() { return db_driver() === 'sqlite'; }
function db_driver() { static $d = null; if ($d === null) { $dsn = cfg('db_dsn', 'mysql:'); $d = strtolower(strtok($dsn, ':')); } return $d; }

// 1.9.15: error pasajero de la base (bloqueo de SQLite, deadlock o espera de bloqueo de MySQL, conexión perdida): se puede reintentar
function sync_error_temporal($e) { if (!($e instanceof PDOException)) return false; $m = $e->getMessage(); $c = (string) ($e->errorInfo[1] ?? '');
  return in_array($c, ['5', '6', '1205', '1213', '2006', '2013'], true) || (bool) preg_match('/database (table )?is locked|database is busy|Deadlock found|Lock wait timeout|server has gone away|Lost connection/i', $m); }
/* 1.9.69: transacción con bloqueo de escritura desde el inicio (SQLite: BEGIN IMMEDIATE; MySQL: transacción normal + FOR UPDATE donde haga
   falta). PDO no ve un BEGIN hecho con exec(), así que se lleva la cuenta aquí. tx_ini() devuelve false si ya había una abierta. */
/* 1.9.71 (GPS-08): reintento limitado de una transacción ante interbloqueo o bloqueo vencido (MySQL 1213 / 1205, SQLite «database is
   locked»). Máximo $n intentos con espera creciente; si sigue fallando, se registra y se lanza el error (nunca reintenta para siempre). */
function db_es_bloqueo(Throwable $e) { $m = $e->getMessage(); $c = $e instanceof PDOException ? (string) ($e->errorInfo[1] ?? '') : '';
    return in_array($c, ['1213', '1205'], true) || stripos($m, 'Deadlock found') !== false || stripos($m, 'Lock wait timeout') !== false || stripos($m, 'database is locked') !== false || stripos($m, 'database table is locked') !== false; }
function db_reintentar(callable $fn, $n = 4) {
    for ($i = 1; ; $i++) { try { return $fn(); } catch (Throwable $e) {
        if (!db_es_bloqueo($e) || $i >= $n || tx_abierta()) { if (db_es_bloqueo($e)) error_log('[rcc] bloqueo sin resolver tras ' . $i . ' intento(s): ' . $e->getMessage()); throw $e; }
        usleep(random_int(20000, 60000) * $i); } }
}
function tx_abierta() { return !empty($GLOBALS['rcc_tx']) || db()->inTransaction(); }
function tx_ini() { if (tx_abierta()) return false; if (es_sqlite()) { db()->exec('BEGIN IMMEDIATE'); $GLOBALS['rcc_tx'] = 1; } else db()->beginTransaction(); return true; }
function tx_ok() { if (es_sqlite()) { if (!empty($GLOBALS['rcc_tx'])) { db()->exec('COMMIT'); $GLOBALS['rcc_tx'] = 0; } } elseif (db()->inTransaction()) db()->commit(); }
function tx_mal() { try { if (es_sqlite()) { if (!empty($GLOBALS['rcc_tx'])) db()->exec('ROLLBACK'); } elseif (db()->inTransaction()) db()->rollBack(); } catch (Throwable $e) {} $GLOBALS['rcc_tx'] = 0; }
function q($sql, $p = []) { $s = db()->prepare($sql); $s->execute($p); return $s; }
function q1($sql, $p = []) { $r = q($sql, $p)->fetch(); return $r ?: null; }
// 1.9.38: imagedestroy() no hace nada desde PHP 8 y es obsoleta en PHP 8.5 (aviso que rompía la lectura de resultados): solo se llama en PHP 7
function img_libera($im) { if (PHP_VERSION_ID < 80000 && $im) imagedestroy($im); }
function ahora_ms() { return (int) round(microtime(true) * 1000); }
function nuevo_id($n = 20) {
    $a = 'abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789'; $o = '';
    for ($i = 0; $i < $n; $i++) $o .= $a[random_int(0, strlen($a) - 1)];
    return $o;
}

// Esquema. Mismo diseño para MySQL/MariaDB (cPanel, Cloud SQL, RDS) y SQLite (pruebas).
function esquema_sql() {
    $my = !es_sqlite();
    $t = $my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $txt = $my ? 'LONGTEXT' : 'TEXT';
    $ai = $my ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    return [
        // Usuarios con acceso (coordinador, operador, escolta)
        "CREATE TABLE IF NOT EXISTS usuarios (
          id VARCHAR(40) PRIMARY KEY,
          rol VARCHAR(20) NOT NULL,
          usuario VARCHAR(40) NULL UNIQUE,
          cedula VARCHAR(20) NULL,
          clave_hash VARCHAR(255) NULL,
          nombre VARCHAR(120) NOT NULL,
          activo INT NOT NULL DEFAULT 1,
          intentos INT NOT NULL DEFAULT 0,
          bloqueado_hasta BIGINT NOT NULL DEFAULT 0,
          creado BIGINT NOT NULL,
          ultimo_ingreso BIGINT NULL
        )$t",
        "CREATE TABLE IF NOT EXISTS sesiones (
          token_hash CHAR(64) PRIMARY KEY,
          usuario_id VARCHAR(40) NOT NULL,
          creado BIGINT NOT NULL,
          expira BIGINT NOT NULL, origen BIGINT NULL, rotado BIGINT NULL, sucesor VARCHAR(64) NULL, larga INT NULL, familia VARCHAR(64) NULL,
          agente VARCHAR(200) NULL,
          visto BIGINT NULL,
          ip VARCHAR(64) NULL
        )$t",
        // Documentos sincronizables: servicios, reportes, clientes, escoltas, conductores, rutas, configuración…
        "CREATE TABLE IF NOT EXISTS docs (
          path VARCHAR(191) PRIMARY KEY,
          coll VARCHAR(191) NOT NULL,
          data $txt NULL,
          rev BIGINT NOT NULL,
          actualizado BIGINT NOT NULL,
          eliminado INT NOT NULL DEFAULT 0,
          autor VARCHAR(40) NULL
        )$t",
        "CREATE INDEX " . ($my ? '' : 'IF NOT EXISTS ') . "docs_rev ON docs (rev)",
        "CREATE INDEX " . ($my ? '' : 'IF NOT EXISTS ') . "docs_coll ON docs (coll)",
        "CREATE TABLE IF NOT EXISTS contador (id INT PRIMARY KEY, rev BIGINT NOT NULL)$t",
        // Operaciones ya aplicadas (evita duplicados al reintentar sin conexión)
        "CREATE TABLE IF NOT EXISTS ops (op_id VARCHAR(64) PRIMARY KEY, usuario_id VARCHAR(40) NOT NULL, t BIGINT NOT NULL, resultado VARCHAR(20) NOT NULL)$t",
        "CREATE TABLE IF NOT EXISTS fotos (id CHAR(32) PRIMARY KEY, almacen VARCHAR(10) NOT NULL, clave VARCHAR(255) NOT NULL, tipo VARCHAR(60) NOT NULL, bytes INT NOT NULL, autor VARCHAR(40) NULL, creado BIGINT NOT NULL, carpeta VARCHAR(30) NULL)$t",
        "CREATE TABLE IF NOT EXISTS correos (id $ai, op_id VARCHAR(64) NULL, para $txt NOT NULL, asunto VARCHAR(255) NOT NULL, carga $txt NOT NULL, estado VARCHAR(20) NOT NULL, intentos INT NOT NULL DEFAULT 0, error VARCHAR(255) NULL, autor VARCHAR(40) NULL, creado BIGINT NOT NULL, enviado BIGINT NULL)$t",
        "CREATE TABLE IF NOT EXISTS ajustes (clave VARCHAR(64) PRIMARY KEY, valor $txt NULL)$t",
        "CREATE TABLE IF NOT EXISTS auditoria (id $ai, t BIGINT NOT NULL, usuario_id VARCHAR(40) NULL, accion VARCHAR(40) NOT NULL, detalle VARCHAR(255) NULL, ip VARCHAR(64) NULL)$t",
    ];
}
// Tablas agregadas en 1.4.0: GPS de marca blanca (Teltonika, Concox, etc. vía pasarela o webhook)
function esquema_extra() {
    $my = !es_sqlite();
    $t = $my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $txt = $my ? 'TEXT' : 'TEXT';
    $ai = $my ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $ix = $my ? '' : 'IF NOT EXISTS ';
    return [
        "CREATE TABLE IF NOT EXISTS gps_dispositivos (id VARCHAR(40) PRIMARY KEY, imei VARCHAR(32) NOT NULL UNIQUE, nombre VARCHAR(120) NULL, protocolo VARCHAR(30) NOT NULL DEFAULT 'webhook', placa VARCHAR(20) NULL, servicio_id VARCHAR(40) NULL, activo INT NOT NULL DEFAULT 1, creado BIGINT NOT NULL, ultimo BIGINT NULL, lat DOUBLE NULL, lon DOUBLE NULL, vel DOUBLE NULL, clave_hash VARCHAR(100) NULL)$t",
        "CREATE TABLE IF NOT EXISTS gps_posiciones (id $ai, imei VARCHAR(32) NOT NULL, t BIGINT NOT NULL, recibido BIGINT NOT NULL, lat DOUBLE NOT NULL, lon DOUBLE NOT NULL, vel DOUBLE NULL, rumbo DOUBLE NULL, alt DOUBLE NULL, sat INT NULL, evento VARCHAR(40) NULL, fuente VARCHAR(20) NOT NULL DEFAULT 'gps', crudo $txt NULL)$t",
        "CREATE INDEX {$ix}gps_pos_imei_t ON gps_posiciones (imei, t)",
        "CREATE TABLE IF NOT EXISTS mensajes_cola (id $ai, canal VARCHAR(12) NOT NULL, para VARCHAR(24) NOT NULL, texto $txt NULL, carga $txt NULL, clave VARCHAR(80) NOT NULL DEFAULT '', estado VARCHAR(12) NOT NULL, intentos INT NOT NULL DEFAULT 0, creado BIGINT NOT NULL, enviado BIGINT NULL, error VARCHAR(255) NULL)$t",
        "CREATE INDEX {$ix}mensajes_estado ON mensajes_cola (estado, canal)",
        "CREATE INDEX {$ix}auditoria_t ON auditoria (t)",
    ];
}
function esquema_columnas() {
    foreach (['ALTER TABLE gps_dispositivos ADD COLUMN asig_tipo VARCHAR(12) NULL', 'ALTER TABLE gps_dispositivos ADD COLUMN asig_id VARCHAR(80) NULL', 'ALTER TABLE gps_dispositivos ADD COLUMN asig_nombre VARCHAR(120) NULL'] as $sq) { try { db()->exec($sq); } catch (Throwable $e) {} }
    foreach (['ALTER TABLE sesiones ADD COLUMN visto BIGINT NULL', 'ALTER TABLE sesiones ADD COLUMN ip VARCHAR(64) NULL', 'ALTER TABLE auditoria ADD COLUMN nivel VARCHAR(10) NULL', 'ALTER TABLE usuarios ADD COLUMN totp VARCHAR(200) NULL', 'ALTER TABLE gps_dispositivos ADD COLUMN clave_hash VARCHAR(100) NULL', 'ALTER TABLE fotos ADD COLUMN carpeta VARCHAR(30) NULL', 'ALTER TABLE auditoria ADD COLUMN rol VARCHAR(12) NULL', 'ALTER TABLE auditoria ADD COLUMN antes TEXT NULL', 'ALTER TABLE auditoria ADD COLUMN despues TEXT NULL', 'ALTER TABLE auditoria ADD COLUMN hash VARCHAR(64) NULL'] as $s) { try { db()->exec($s); } catch (Throwable $e) {} }
    foreach (esquema_extra() as $s) { try { db()->exec($s); } catch (Throwable $e) {} }
    // Índices de apoyo (1.5): consultas por usuario, colección, cola de correo y limpieza. Si ya existen, el error se ignora.
    foreach (['gps_pos_t ON gps_posiciones (t)', 'sesiones_usuario ON sesiones (usuario_id)', 'sesiones_expira ON sesiones (expira)', 'docs_coll_elim ON docs (coll, eliminado)', 'ops_t ON ops (t)', 'fotos_autor ON fotos (autor)', 'fotos_carpeta ON fotos (carpeta)', 'correos_estado ON correos (estado, creado)', 'correos_autor ON correos (autor, creado)', 'usuarios_cedula ON usuarios (cedula)', 'mensajes_clave ON mensajes_cola (clave)', 'gps_disp_servicio ON gps_dispositivos (servicio_id)', 'auditoria_accion_t ON auditoria (accion, t)'] as $ix) { try { db()->exec('CREATE INDEX ' . (es_sqlite() ? 'IF NOT EXISTS ' : '') . $ix); } catch (Throwable $e) {} }
}
// Migraciones automáticas al actualizar (sin borrar datos). Se ejecuta en cada arranque de la API; es barata.
function migrar() {
    static $hecho = false; if ($hecho) return; $hecho = true;
    if ((int) ajuste('esquema_v', 1) >= 8) return; // 6 = 1.6.37: carpeta de cada foto · 7 = 1.6.65: bitácora encadenada · 8 = 1.6.77: índice gps_pos_t
    esquema_columnas();
    if ((int) ajuste('esquema_v', 1) < 7) { try { auditoria_sellar_previos(); } catch (Throwable $e) { error_log('[rcc] sellar bitácora: ' . $e->getMessage()); } ajuste_guardar('esquema_v', '7'); }
    if ((int) ajuste('esquema_v', 1) < 8) ajuste_guardar('esquema_v', '8');
    // Cifra secretos que estén en texto plano en config.local.php
    $C = cfg_archivo(); $p = [];
    foreach (RCC_SECRETOS as $k) if (!empty($C[$k]) && is_string($C[$k]) && strncmp($C[$k], 'enc:v1:', 7) !== 0) $p[$k] = $C[$k];
    if ($p && is_writable(__DIR__ . '/../config.local.php')) cfg_guardar($p);
    if ((int) ajuste('esquema_v', 1) < 6) ajuste_guardar('esquema_v', '6');
}
function crear_esquema() {
    foreach (array_merge(esquema_sql(), esquema_extra()) as $s) {
        try { db()->exec($s); } catch (PDOException $e) {
            if (stripos($s, 'CREATE INDEX') === 0 && stripos($e->getMessage(), 'Duplicate') !== false) continue;
            throw $e;
        }
    }
    if (!q1('SELECT rev FROM contador WHERE id=1')) q('INSERT INTO contador (id, rev) VALUES (1, 0)');
    esquema_columnas(); if (!ajuste('esquema_v')) ajuste_guardar('esquema_v', '7');
}
function instalado() {
    try { return (bool) q1("SELECT id FROM usuarios WHERE rol='admin' LIMIT 1"); } catch (RccMantenimiento $e) { throw $e; } catch (Throwable $e) { return false; } // 1.9.72: mantenimiento ≠ «no instalado»
}
function auditar($accion, $detalle = null, $uid = null, $nivel = null, $antes = null, $despues = null) {
    // Bitácora de seguridad (SOC 2 / ISO 27001): quién (y con qué rol), qué, cuándo, desde dónde, nivel y, en los cambios, el valor antes y después.
    // 1.6.65: cada registro lleva un sello SHA-256 encadenado con el anterior: si alguien borra o cambia un registro, la verificación lo detecta.
    static $crit = ['ingreso_fallido' => 'aviso', 'captcha_rechazado' => 'aviso', 'escolta_rechazado' => 'aviso', 'clave_admin' => 'critico', 'desactivar' => 'critico', 'restaurar' => 'critico', 'actualizacion' => 'critico', 'rol_cambio' => 'critico', 'error_sistema' => 'critico', 'dos_pasos_fallido' => 'aviso', 'sesiones_cerradas' => 'aviso', 'datos_suprimidos' => 'critico', 'respaldo_restaurado' => 'critico', 'fotos_borradas' => 'critico', 'actualizacion_fallida' => 'critico', 'bitacora_alterada' => 'critico'];
    $nivel = $nivel ?: ($crit[$accion] ?? 'info'); $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    // 1.6.63: los eventos críticos avisan por Telegram y correo a los coordinadores
    if ($nivel === 'critico' && $accion !== 'alerta_seguridad') { try { require_once __DIR__ . '/avisos.php'; if (function_exists('aviso_critico')) aviso_critico($accion, (string) $detalle, $uid); } catch (Throwable $e) {} }
    $rol = null; if ($uid) { static $roles = []; if (!array_key_exists($uid, $roles)) { try { $roles[$uid] = (q1('SELECT rol FROM usuarios WHERE id=?', [$uid])['rol'] ?? null); } catch (Throwable $e) { $roles[$uid] = null; } } $rol = $roles[$uid]; }
    $A = $antes === null ? null : mb_substr(is_string($antes) ? $antes : json_encode($antes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 4000);
    $D = $despues === null ? null : mb_substr(is_string($despues) ? $despues : json_encode($despues, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 4000);
    $det = mb_substr((string) $detalle, 0, 255); $t = ahora_ms();
    try {
        $tx = !tx_abierta();
        if ($tx) { if (es_sqlite()) db()->exec('BEGIN IMMEDIATE'); else db()->beginTransaction(); }
        try {
            $prev = (string) (q1('SELECT hash FROM auditoria WHERE hash IS NOT NULL ORDER BY id DESC LIMIT 1' . (es_sqlite() ? '' : ' FOR UPDATE'))['hash'] ?? ajuste('aud_ancla', ''));
            $h = auditoria_sello($prev, $t, $uid, $rol, $accion, $det, $ip, $nivel, $A, $D);
            q('INSERT INTO auditoria (t, usuario_id, rol, accion, detalle, ip, nivel, antes, despues, hash) VALUES (?,?,?,?,?,?,?,?,?,?)', [$t, $uid, $rol, $accion, $det, $ip, $nivel, $A, $D, $h]);
            if ($tx) { if (es_sqlite()) db()->exec('COMMIT'); else db()->commit(); }
        } catch (Throwable $e) { if ($tx) { try { if (es_sqlite()) db()->exec('ROLLBACK'); else db()->rollBack(); } catch (Throwable $e3) {} } throw $e; }
    } catch (Throwable $e) {
        // Base sin las columnas nuevas (aún no migrada): registro simple, como antes
        try { q('INSERT INTO auditoria (t, usuario_id, accion, detalle, ip, nivel) VALUES (?,?,?,?,?,?)', [$t, $uid, $accion, $det, $ip, $nivel]); }
        catch (Throwable $e1) { try { q('INSERT INTO auditoria (t, usuario_id, accion, detalle, ip) VALUES (?,?,?,?,?)', [$t, $uid, $accion, $det, $ip]); } catch (Throwable $e2) {} }
    }
}
/* Sello de un registro: SHA-256 del sello anterior + todos sus campos (separados para que no se puedan mover datos entre campos) */
function auditoria_sello($prev, $t, $uid, $rol, $accion, $det, $ip, $nivel, $antes, $despues) {
    return hash('sha256', implode("\x1f", [(string) $prev, (string) $t, (string) $uid, (string) $rol, (string) $accion, (string) $det, (string) $ip, (string) $nivel, (string) $antes, (string) $despues]));
}
/* Al migrar (una sola vez) se sellan los registros que ya existían, en orden */
function auditoria_sellar_previos() {
    $prev = (string) ajuste('aud_ancla', '');
    foreach (q('SELECT * FROM auditoria ORDER BY id')->fetchAll() as $r) {
        if (!empty($r['hash'])) { $prev = $r['hash']; continue; }
        $h = auditoria_sello($prev, $r['t'], $r['usuario_id'], $r['rol'] ?? null, $r['accion'], $r['detalle'], $r['ip'], $r['nivel'] ?? null, $r['antes'] ?? null, $r['despues'] ?? null);
        q('UPDATE auditoria SET hash=? WHERE id=?', [$h, $r['id']]); $prev = $h;
    }
}
/* Verifica toda la cadena. Devuelve ['ok'=>bool, 'n'=>registros revisados, 'roto'=>id del primer registro alterado o null, 'motivo'=>texto] */
function auditoria_verificar() {
    $prev = (string) ajuste('aud_ancla', ''); $n = 0;
    $st = q('SELECT * FROM auditoria ORDER BY id');
    while ($r = $st->fetch()) {
        if (empty($r['hash'])) return ['ok' => false, 'n' => $n, 'roto' => (int) $r['id'], 'motivo' => 'Registro sin sello (insertado por fuera del sistema).', 't' => (int) $r['t']];
        $h = auditoria_sello($prev, $r['t'], $r['usuario_id'], $r['rol'] ?? null, $r['accion'], $r['detalle'], $r['ip'], $r['nivel'] ?? null, $r['antes'] ?? null, $r['despues'] ?? null);
        if (!hash_equals($h, (string) $r['hash'])) return ['ok' => false, 'n' => $n, 'roto' => (int) $r['id'], 'motivo' => $n === 0 && $prev !== '' ? 'Faltan registros al inicio que no se borraron por la limpieza programada.' : 'El registro fue modificado o falta uno anterior.', 't' => (int) $r['t']];
        $prev = $r['hash']; $n++;
    }
    return ['ok' => true, 'n' => $n, 'roto' => null, 'motivo' => ''];
}
/* Limpieza programada: antes de borrar registros viejos guarda el sello del último borrado como «ancla» para que la cadena siga verificable */
function auditoria_purgar($lim, $simular = false) {
    $n = (int) (q1('SELECT COUNT(*) n FROM auditoria WHERE t < ?', [$lim])['n'] ?? 0);
    if ($simular || !$n) return $n;
    $ult = q1('SELECT hash FROM auditoria WHERE t < ? ORDER BY id DESC LIMIT 1', [$lim]);
    if ($ult && !empty($ult['hash'])) ajuste_guardar('aud_ancla', (string) $ult['hash']);
    q('DELETE FROM auditoria WHERE t < ?', [$lim]);
    return $n;
}
/* 1.9.46: capacidad. La consulta «espera» (tiempo real) de cada pantalla abierta preguntaba MAX(rev) a la base cada 0,7 s;
   con miles de pantallas eran miles de consultas por segundo. Ahora el último número de cambio se guarda en memoria (APCu)
   o en un archivo pequeño y se consulta a la base como máximo una vez por segundo para todo el servidor. */
function rev_max_cache() {
    $sql = fn() => (int) (q1('SELECT MAX(rev) m FROM docs')['m'] ?? 0);
    if (function_exists('apcu_fetch') && filter_var(ini_get('apc.enabled'), FILTER_VALIDATE_BOOLEAN)) { $k = 'rcc_rev_' . md5(__DIR__); $ok = false; $v = apcu_fetch($k, $ok); if ($ok) return (int) $v; $v = $sql(); apcu_store($k, $v, 1); return $v; }
    $f = __DIR__ . '/../datos/rev.cache'; $c = @file_get_contents($f);
    if ($c !== false && preg_match('/^(\d+(?:\.\d+)?)\|(\d+)$/', $c, $m) && microtime(true) - (float) $m[1] < 0.9) return (int) $m[2];
    $v = $sql(); @file_put_contents($f, sprintf('%.3f', microtime(true)) . '|' . $v, LOCK_EX); return $v;
}
function ajuste($k, $def = null) { try { $r = q1('SELECT valor FROM ajustes WHERE clave=?', [$k]); return $r ? $r['valor'] : $def; } catch (Throwable $e) { return $def; } }
/* 1.9.71: escritura atómica (upsert). Antes se leía y después se insertaba: dos peticiones simultáneas que creaban el mismo ajuste
   (p. ej. el contador de límite de un equipo GPS en su primer envío) chocaban con la clave única y una terminaba en error 500. */
function ajuste_guardar($k, $v) { q(es_sqlite() ? 'INSERT INTO ajustes (clave, valor) VALUES (?,?) ON CONFLICT(clave) DO UPDATE SET valor=excluded.valor' : 'INSERT INTO ajustes (clave, valor) VALUES (?,?) ON DUPLICATE KEY UPDATE valor=VALUES(valor)', [$k, $v]); }


/* Recursos del servidor (Linux): CPU, memoria, tiempo encendido y red. En alojamiento compartido puede no estar disponible. */
function recursos_servidor() {
    $r = ['cpu_nucleos' => null, 'carga' => null, 'ram_total' => null, 'ram_libre' => null, 'uptime' => null, 'red_rx' => null, 'red_tx' => null, 'red_rx_s' => null, 'red_tx_s' => null, 'php_mem' => memory_get_peak_usage(true), 'so' => PHP_OS_FAMILY];
    try {
        if (function_exists('sys_getloadavg')) { $l = @sys_getloadavg(); if ($l) $r['carga'] = array_map(function ($x) { return round($x, 2); }, $l); }
        if (@is_readable('/proc/cpuinfo')) $r['cpu_nucleos'] = max(1, preg_match_all('/^processor/m', (string) @file_get_contents('/proc/cpuinfo')));
        if (@is_readable('/proc/meminfo')) { $m = (string) @file_get_contents('/proc/meminfo'); if (preg_match('/MemTotal:\s+(\d+)/', $m, $a)) $r['ram_total'] = (int) $a[1] * 1024; if (preg_match('/MemAvailable:\s+(\d+)/', $m, $a)) $r['ram_libre'] = (int) $a[1] * 1024; }
        if (@is_readable('/proc/uptime')) $r['uptime'] = (int) explode(' ', (string) @file_get_contents('/proc/uptime'))[0];
        $red = function () { $rx = 0; $tx = 0; if (!@is_readable('/proc/net/dev')) return null; foreach (explode("\n", (string) @file_get_contents('/proc/net/dev')) as $ln) { if (!preg_match('/^\s*([^:\s]+):\s*(\d+)(?:\s+\d+){7}\s+(\d+)/', $ln, $m)) continue; if ($m[1] === 'lo') continue; $rx += (float) $m[2]; $tx += (float) $m[3]; } return [$rx, $tx]; };
        $a = $red(); if ($a) { usleep(400000); $b = $red(); $r['red_rx'] = (int) $a[0]; $r['red_tx'] = (int) $a[1]; if ($b) { $r['red_rx_s'] = (int) max(0, ($b[0] - $a[0]) / 0.4); $r['red_tx_s'] = (int) max(0, ($b[1] - $a[1]) / 0.4); } }
    } catch (Throwable $e) {}
    return $r;
}
