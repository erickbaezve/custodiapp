<?php
// Configuración: variables de entorno (Docker, Google Cloud, AWS) o config.local.php (cPanel).
// Las variables de entorno tienen prioridad. Los secretos se guardan cifrados (AES-256-GCM).

const RCC_SECRETOS = ['db_clave', 'smtp_clave', 'api_clave', 'telegram_token', 'wa_token', 'sms_clave', 'sms_token', 'recaptcha_secreto', 'licencia_clave', 'ia_clave', 'gps_clave', 'wa_app_secreto', 'telegram_secreto', 'fcm_cuenta', 'owa_clave', 'owa_secreto', 'wuz_clave', 'evo_clave', 'bly_clave', 'gw_secreto', 'tgu_clave', 'tgu_secreto', 'gd_secreto', 'gd_refresh'];

function cfg($k, $def = null) {
    $C = cfg_archivo();
    $env = getenv('RCC_' . strtoupper($k));
    if ($env !== false && $env !== '') return $env;
    if (!array_key_exists($k, $C) || $C[$k] === '') return $def;
    $v = $C[$k];
    return is_string($v) && strncmp($v, 'enc:v1:', 7) === 0 ? descifrar($v) : $v;
}
function cfg_archivo($recargar = false) {
    static $C = null;
    if ($C === null || $recargar) {
        $C = [];
        $f = __DIR__ . '/../config.local.php';
        if (is_file($f)) { if (function_exists('opcache_invalidate')) @opcache_invalidate($f, true); $x = require $f; if (is_array($x)) $C = $x; }
    }
    return $C;
}
// Guarda cambios en config.local.php cifrando los secretos. Devuelve false si no hay permiso de escritura.
function cfg_guardar(array $cambios) {
    $f = __DIR__ . '/../config.local.php';
    $c = cfg_archivo(true);
    foreach ($cambios as $k => $v) $c[$k] = $v;
    foreach (RCC_SECRETOS as $k) if (isset($c[$k]) && is_string($c[$k]) && $c[$k] !== '' && strncmp($c[$k], 'enc:v1:', 7) !== 0) $c[$k] = cifrar($c[$k]);
    $ok = @file_put_contents($f, "<?php\n// Configuración del servidor. No la comparta. Los secretos van cifrados (AES-256-GCM).\nreturn " . var_export($c, true) . ";\n", LOCK_EX) !== false;
    if ($ok) { @chmod($f, 0640); cfg_archivo(true); }
    return $ok;
}

/* ----- Cifrado en reposo ----- */
function clave_maestra() {
    static $k = null;
    if ($k !== null) return $k;
    $env = getenv('RCC_CLAVE_MAESTRA');
    /* 1.9.68 (auditoría INF-03): «b64:<contenido de datos/.clave_maestra>» es la MISMA clave que el archivo (sirve para sacarla del
       volumen de datos sin cambiarla). Cualquier otro texto se deriva con SHA-256 (como antes). */
    if ($env && str_starts_with($env, 'b64:') && ($rw = base64_decode(substr($env, 4), true)) !== false && strlen($rw) === 32) return $k = $rw;
    if ($env) return $k = hash('sha256', $env, true);
    $d = __DIR__ . '/../datos'; $f = $d . '/.clave_maestra';
    if (!is_file($f)) { @mkdir($d, 0750, true); @file_put_contents($f, base64_encode(random_bytes(32)), LOCK_EX); @chmod($f, 0600); }
    $raw = base64_decode((string) @file_get_contents($f), true);
    if (!$raw || strlen($raw) !== 32) throw new RuntimeException('No se pudo leer la clave maestra (datos/.clave_maestra).');
    return $k = $raw;
}
/* 1.9.72 (INF-05): mientras se rota la clave maestra (existe datos/.rotacion.json) la web, la API y el cron no trabajan: responden
   «mantenimiento» (503) para no guardar nada con la clave equivocada. La consola de la rotación define RCC_ROTACION. Con la clave por
   variable, la rotación confirmada espera a que se ponga la nueva en RCC_CLAVE_MAESTRA: al reiniciar con ella, se termina sola. */
class RccMantenimiento extends RuntimeException {}
function rotacion_diario() { return __DIR__ . '/../datos/.rotacion.json'; }
function rotacion_revisar() {
    if (defined('RCC_ROTACION')) return; $f = rotacion_diario(); if (!is_file($f)) return;
    $j = json_decode((string) @file_get_contents($f), true);
    if (is_array($j) && ($j['fase'] ?? '') === 'esperando_variable' && hash_equals((string) ($j['huella_nueva'] ?? ''), substr(hash('sha256', 'huella|' . hash_hmac('sha256', 'custodiapp-respaldo-v1', clave_maestra(), true)), 0, 16))) { @unlink($f); return; }
    throw new RccMantenimiento('Mantenimiento: se está cambiando la clave maestra del servidor. Intente de nuevo en unos minutos.');
}
function cifrar($txt) {
    $iv = random_bytes(12); $tag = '';
    $c = openssl_encrypt((string) $txt, 'aes-256-gcm', clave_maestra(), OPENSSL_RAW_DATA, $iv, $tag);
    return 'enc:v1:' . base64_encode($iv . $tag . $c);
}
function descifrar($v) {
    $b = base64_decode(substr((string) $v, 7), true);
    if ($b === false || strlen($b) < 29) return '';
    $p = openssl_decrypt(substr($b, 28), 'aes-256-gcm', clave_maestra(), OPENSSL_RAW_DATA, substr($b, 0, 12), substr($b, 12, 16));
    return $p === false ? '' : $p;
}
