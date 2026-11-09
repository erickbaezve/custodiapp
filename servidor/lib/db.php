<?php
require_once __DIR__ . '/config.php';

function db() {
    static $pdo = null;
    if ($pdo) return $pdo;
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

function q($sql, $p = []) { $s = db()->prepare($sql); $s->execute($p); return $s; }
function q1($sql, $p = []) { $r = q($sql, $p)->fetch(); return $r ?: null; }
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
        // Usuarios con acceso (administrador, operador, escolta)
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
          expira BIGINT NOT NULL,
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
    foreach (['ALTER TABLE sesiones ADD COLUMN visto BIGINT NULL', 'ALTER TABLE sesiones ADD COLUMN ip VARCHAR(64) NULL', 'ALTER TABLE auditoria ADD COLUMN nivel VARCHAR(10) NULL', 'ALTER TABLE usuarios ADD COLUMN totp VARCHAR(200) NULL', 'ALTER TABLE gps_dispositivos ADD COLUMN clave_hash VARCHAR(100) NULL', 'ALTER TABLE fotos ADD COLUMN carpeta VARCHAR(30) NULL'] as $s) { try { db()->exec($s); } catch (Throwable $e) {} }
    foreach (esquema_extra() as $s) { try { db()->exec($s); } catch (Throwable $e) {} }
    // Índices de apoyo (1.5): consultas por usuario, colección, cola de correo y limpieza. Si ya existen, el error se ignora.
    foreach (['sesiones_usuario ON sesiones (usuario_id)', 'sesiones_expira ON sesiones (expira)', 'docs_coll_elim ON docs (coll, eliminado)', 'ops_t ON ops (t)', 'fotos_autor ON fotos (autor)', 'fotos_carpeta ON fotos (carpeta)', 'correos_estado ON correos (estado, creado)', 'correos_autor ON correos (autor, creado)', 'usuarios_cedula ON usuarios (cedula)', 'mensajes_clave ON mensajes_cola (clave)', 'gps_disp_servicio ON gps_dispositivos (servicio_id)'] as $ix) { try { db()->exec('CREATE INDEX ' . (es_sqlite() ? 'IF NOT EXISTS ' : '') . $ix); } catch (Throwable $e) {} }
}
// Migraciones automáticas al actualizar (sin borrar datos). Se ejecuta en cada arranque de la API; es barata.
function migrar() {
    static $hecho = false; if ($hecho) return; $hecho = true;
    if ((int) ajuste('esquema_v', 1) >= 6) return; // 6 = 1.6.37: carpeta de cada foto
    esquema_columnas();
    // Cifra secretos que estén en texto plano en config.local.php
    $C = cfg_archivo(); $p = [];
    foreach (RCC_SECRETOS as $k) if (!empty($C[$k]) && is_string($C[$k]) && strncmp($C[$k], 'enc:v1:', 7) !== 0) $p[$k] = $C[$k];
    if ($p && is_writable(__DIR__ . '/../config.local.php')) cfg_guardar($p);
    ajuste_guardar('esquema_v', '6');
}
function crear_esquema() {
    foreach (array_merge(esquema_sql(), esquema_extra()) as $s) {
        try { db()->exec($s); } catch (PDOException $e) {
            if (stripos($s, 'CREATE INDEX') === 0 && stripos($e->getMessage(), 'Duplicate') !== false) continue;
            throw $e;
        }
    }
    if (!q1('SELECT rev FROM contador WHERE id=1')) q('INSERT INTO contador (id, rev) VALUES (1, 0)');
    esquema_columnas(); if (!ajuste('esquema_v')) ajuste_guardar('esquema_v', '6');
}
function instalado() {
    try { return (bool) q1("SELECT id FROM usuarios WHERE rol='admin' LIMIT 1"); } catch (Throwable $e) { return false; }
}
function auditar($accion, $detalle = null, $uid = null, $nivel = null) {
    // Bitácora de seguridad (SOC 2 / ISO 27001): quién, qué, cuándo, desde dónde y nivel (info, aviso, critico)
    static $crit = ['ingreso_fallido' => 'aviso', 'captcha_rechazado' => 'aviso', 'escolta_rechazado' => 'aviso', 'clave_admin' => 'critico', 'desactivar' => 'critico', 'restaurar' => 'critico', 'actualizacion' => 'critico', 'rol_cambio' => 'critico', 'error_sistema' => 'critico', 'dos_pasos_fallido' => 'aviso', 'sesiones_cerradas' => 'aviso', 'datos_suprimidos' => 'critico'];
    $nivel = $nivel ?: ($crit[$accion] ?? 'info'); $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    try { q('INSERT INTO auditoria (t, usuario_id, accion, detalle, ip, nivel) VALUES (?,?,?,?,?,?)', [ahora_ms(), $uid, $accion, mb_substr((string)$detalle, 0, 255), $ip, $nivel]); }
    catch (Throwable $e) { try { q('INSERT INTO auditoria (t, usuario_id, accion, detalle, ip) VALUES (?,?,?,?,?)', [ahora_ms(), $uid, $accion, mb_substr((string)$detalle, 0, 255), $ip]); } catch (Throwable $e2) {} }
}
function ajuste($k, $def = null) { try { $r = q1('SELECT valor FROM ajustes WHERE clave=?', [$k]); return $r ? $r['valor'] : $def; } catch (Throwable $e) { return $def; } }
function ajuste_guardar($k, $v) { if (q1('SELECT clave FROM ajustes WHERE clave=?', [$k])) q('UPDATE ajustes SET valor=? WHERE clave=?', [$v, $k]); else q('INSERT INTO ajustes (clave, valor) VALUES (?,?)', [$k, $v]); }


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
