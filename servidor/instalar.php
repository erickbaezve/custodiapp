<?php
/* Instalador web de Custodiapp. Abra https://su-dominio/instalar.php y siga los pasos.
   Cuando termina, se bloquea solo: no hace falta borrarlo. */
require_once __DIR__ . '/lib/docs.php';
require_once __DIR__ . '/lib/seguridad.php';
header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: DENY');
/* 1.9.24: la clave vitalicia (VIT-…) distingue mayúsculas y se comprueba aquí mismo con la clave pública del proveedor */
function inst_clave($s) { $s = trim((string) $s); return str_starts_with(strtoupper($s), 'VIT-') ? 'VIT-' . substr($s, 4) : strtoupper($s); }
function inst_vit($k) {
    $pub = is_file(__DIR__ . '/lib/licencia_pub.php') ? trim((string) (include __DIR__ . '/lib/licencia_pub.php')) : ''; $pk = base64_decode($pub, true);
    if (!function_exists('sodium_crypto_sign_verify_detached') || $pk === false || strlen($pk) !== 32) return 'Este paquete no trae la clave pública del proveedor: descargue el instalador oficial de su proveedor.';
    $d = fn($x) => base64_decode(strtr($x, '-_', '+/') . str_repeat('=', (4 - strlen($x) % 4) % 4), true);
    if (!preg_match('/^VIT-([A-Za-z0-9_-]+)\.([A-Za-z0-9_-]+)$/', $k, $m) || ($b = $d($m[1])) === false || ($g = $d($m[2])) === false || strlen($g) !== 64 || !sodium_crypto_sign_verify_detached($g, $b, $pk)) return 'La clave vitalicia no es válida. Cópiela completa, tal como se la entregó su proveedor.';
    $j = json_decode($b, true); $h = preg_replace('/^www\./', '', strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''))); $dom = strtolower((string) ($j['dom'] ?? ''));
    if ($dom !== '' && $h !== $dom && !str_ends_with($h, '.' . $dom) && !in_array($h, ['localhost', '127.0.0.1'], true)) return 'Esta licencia vitalicia es para ' . $dom . '; aquí está instalando en ' . $h . '.';
    return '';
}
$NONCE = base64_encode(random_bytes(16)); // 1.9.19: scripts en línea solo con este nonce (sin 'unsafe-inline')
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-$NONCE'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");

/* Correo de prueba con el formato de la empresa (usa los datos del formulario: aún no hay base de datos) */
function inst_prueba_html($v, $modo, $sh, $rem) {
    $col = preg_match('/^#[0-9a-f]{6}$/i', (string) ($v['emp_color'] ?? '')) ? $v['emp_color'] : '#e08a00';
    $nom = trim((string) ($v['emp_razon'] ?? '')) ?: 'Custodiapp';
    $GLOBALS['correo_marca'] = ['nombre' => $nom, 'eslogan' => trim((string) ($v['emp_eslogan'] ?? '')), 'color' => $col, 'colores' => ['accent' => $col], 'web' => trim((string) ($v['emp_web'] ?? '')), 'correo' => trim((string) ($v['emp_correo'] ?? ''))];
    $via = ['smtp' => 'SMTP' . ($sh !== '' ? ' · ' . $sh : ''), 'api' => 'API de correo (' . ($v['api_proveedor'] ?? 'brevo') . ')', 'mail' => 'Correo del servidor (mail)'][$modo] ?? $modo;
    $f = [['Estado', 'Conexión verificada'], ['Método de envío', $via], ['Remitente', $rem], ['Destinatario', trim((string) ($v['admin_correo'] ?? ''))], ['Fecha y hora', date('d/m/Y H:i')]];
    return correo_plantilla('Correo de salida conectado', '<p style="margin:0">El correo de salida de <b>' . htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') . '</b> quedó <b>conectado correctamente</b>. Los reportes, alertas y avisos del sistema se enviarán desde esta cuenta.</p><p style="margin:10px 0 0;color:#5b6876;font-size:13px">Este es un mensaje de prueba de la instalación; no necesita responderlo.</p>', 'ok', $f);
}
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
$cfgFile = __DIR__ . '/config.local.php';
$lockFile = __DIR__ . '/datos/.instalado';
/* 3) Bloqueo: una vez instalado, el instalador queda desactivado para siempre */
if (is_file($lockFile) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(404);
    echo '<!doctype html><meta charset="utf-8"><meta name="robots" content="noindex,nofollow,noarchive"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Instalador desactivado</title><body style="font:16px system-ui;background:#0f1218;color:#e8ecf2;display:grid;place-items:center;min-height:100vh;margin:0;text-align:center;padding:20px"><div><h1>Instalador desactivado</h1><p>El sistema ya está instalado. Por seguridad, este instalador no se puede volver a usar.</p><p><a style="color:#f5a524" href="./">Ir al sistema</a></p></div>';
    exit;
}
if (is_file($lockFile)) {
    http_response_code(403);
    if (!empty($_POST['accion'])) { header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => false, 'msg' => 'El sistema ya está instalado y el instalador se desactivó. Cierre esta pestaña y configure esto dentro del sistema: Más → Integraciones y sistema.'], JSON_UNESCAPED_UNICODE)); }
    exit('Instalador desactivado.');
}
/* 1) Verificación del hosting */
function requisitos() {
    $https = (($_SERVER['HTTPS'] ?? '') && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') || in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost', '127.0.0.1'], true) || str_starts_with($_SERVER['HTTP_HOST'] ?? '', '127.0.0.1');
    $dir = __DIR__ . '/datos'; @mkdir($dir, 0770, true);
    return [
        ['PHP 8.1 o superior (tiene ' . PHP_VERSION . ')', version_compare(PHP_VERSION, '8.1.0', '>='), true, 'cPanel → Seleccionar versión de PHP → elija 8.1, 8.2 o 8.3.'],
        ['Extensión PDO MySQL o SQLite', extension_loaded('pdo_mysql') || extension_loaded('pdo_sqlite'), true, 'cPanel: Seleccionar versión de PHP → Extensiones → pdo_mysql. VPS, Google Cloud o Amazon: instale php-mysql (apt install php-mysql) y reinicie el servidor web.'],
        ['Extensión cURL (Telegram, licencias)', function_exists('curl_init'), true, 'cPanel → Seleccionar versión de PHP → Extensiones → marque curl.'],
        ['Extensión OpenSSL (correo seguro)', extension_loaded('openssl'), true, 'Pida a su hosting activar openssl.'],
        ['Extensión mbstring', extension_loaded('mbstring'), true, 'cPanel → Seleccionar versión de PHP → Extensiones → marque mbstring.'],
        ['Extensión ZIP (actualizaciones automáticas)', class_exists('ZipArchive'), false, 'cPanel → Seleccionar versión de PHP → Extensiones → marque zip.'],
        ['Extensión GD (fotos)', extension_loaded('gd'), false, 'cPanel → Seleccionar versión de PHP → Extensiones → marque gd.'],
        ['Permiso de escritura en la carpeta del sistema', is_writable(__DIR__), true, 'Administrador de archivos → clic derecho en la carpeta → Permisos → 755.'],
        ['Permiso de escritura en la carpeta datos', is_dir($dir) && is_writable($dir), true, 'Cree la carpeta datos con permisos 755.'],
        ['Conexión segura HTTPS (candado)', $https, false, 'cPanel → SSL/TLS Status → Run AutoSSL. Sin HTTPS el sistema funciona, pero el GPS y la app instalable no.'],
    ];
}
function requisitos_html(&$bloquea) {
    $bloquea = false; $o = '<div class="card req"><h2 style="margin:0 0 8px">Verificación del hosting</h2>';
    foreach (requisitos() as $r) { [$t, $ok, $crit, $fix] = $r; if (!$ok && $crit) $bloquea = true;
        $o .= '<div class="rq ' . ($ok ? 'ok' : ($crit ? 'bad' : 'warn')) . '"><b>' . ($ok ? '✓' : ($crit ? '✕' : '!')) . '</b><span>' . h($t) . (!$ok ? '<small>' . h($fix) . '</small>' : '') . '</span></div>'; }
    return $o . ($bloquea ? '<p class="rqm">Corrija lo marcado en rojo y recargue esta página.</p>' : '') . '</div>';
}
$PAISES = ['Venezuela' => ['58', 'America/Caracas'], 'Colombia' => ['57', 'America/Bogota'], 'Perú' => ['51', 'America/Lima'], 'Ecuador' => ['593', 'America/Guayaquil'], 'Chile' => ['56', 'America/Santiago'], 'Argentina' => ['54', 'America/Argentina/Buenos_Aires'], 'México' => ['52', 'America/Mexico_City'], 'Panamá' => ['507', 'America/Panama'], 'Costa Rica' => ['506', 'America/Costa_Rica'], 'República Dominicana' => ['1', 'America/Santo_Domingo'], 'Guatemala' => ['502', 'America/Guatemala'], 'Honduras' => ['504', 'America/Tegucigalpa'], 'El Salvador' => ['503', 'America/El_Salvador'], 'Nicaragua' => ['505', 'America/Managua'], 'Bolivia' => ['591', 'America/La_Paz'], 'Paraguay' => ['595', 'America/Asuncion'], 'Uruguay' => ['598', 'America/Montevideo'], 'Brasil' => ['55', 'America/Sao_Paulo'], 'Puerto Rico' => ['1', 'America/Puerto_Rico'], 'Estados Unidos' => ['1', 'America/New_York'], 'España' => ['34', 'Europe/Madrid']];
$porEntorno = getenv('RCC_DB_DSN') || getenv('RCC_DB_HOST') || getenv('RCC_DB_SOCKET');
$err = ''; $ok = false; $paso = 1;

/* 1.7.6 (auditoría externa): protección CSRF de todo el instalador. Token por sesión en cada formulario y en las pruebas (fetch),
   y el origen de la petición debe ser este mismo sitio. */
if (session_status() !== PHP_SESSION_ACTIVE) { session_name('rcc_inst'); session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Strict', 'cookie_secure' => es_https(), 'use_strict_mode' => true]); }
if (empty($_SESSION['inst_csrf'])) $_SESSION['inst_csrf'] = bin2hex(random_bytes(32));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $orig = (string) ($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? ''); $hOrig = strtolower((string) parse_url($orig, PHP_URL_HOST)); $hEste = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
    if (!hash_equals($_SESSION['inst_csrf'], (string) ($_POST['csrf'] ?? '')) || ($orig !== '' && $hOrig !== $hEste)) {
        http_response_code(403);
        if (!empty($_POST['accion'])) { header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => false, 'msg' => 'La sesión del instalador venció. Recargue la página e intente de nuevo.'], JSON_UNESCAPED_UNICODE)); }
        exit('La sesión del instalador venció o la petición no viene de esta página. Recargue instalar.php e intente de nuevo.');
    }
}
ob_start(function ($html) { return str_replace('</form>', '<input type="hidden" name="csrf" value="' . htmlspecialchars($_SESSION['inst_csrf'] ?? '', ENT_QUOTES) . '"></form>', $html); });

$conecta = false;
try { if (cfg('db_dsn') || cfg('db_nombre')) { db(); $conecta = true; } } catch (Throwable $e) { $conecta = false; }
/* 1.7.6: si ya existe config.local.php pero la base no responde (caída temporal), el instalador NO deja reconfigurar nada:
   así una caída de la base no reabre el asistente. Reinstalar exige crear a mano el archivo datos/reinstalar.txt (por FTP/SSH). */
if (is_file($cfgFile) && !$conecta && !is_file(__DIR__ . '/datos/reinstalar.txt')) {
    http_response_code(503);
    if (!empty($_POST['accion'])) { header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => false, 'msg' => 'La base de datos configurada no responde. Revise el servidor de base de datos.'], JSON_UNESCAPED_UNICODE)); }
    exit('Instalador bloqueado: ya existe una configuración (config.local.php) pero la base de datos no responde. Revise el servidor de base de datos. Para reinstalar, un administrador del servidor debe crear el archivo datos/reinstalar.txt.');
}
if ($conecta && instalado()) {
    $paso = 3; @file_put_contents($lockFile, gmdate('c'));
    // 1.6.49 (auditoría): con la instalación verificada (base conectada, tablas y coordinador creados, bloqueo escrito) el instalador se borra solo.
    // Si no se pudo borrar (permisos), sigue desactivado por el bloqueo datos/.instalado y la pantalla final pide borrarlo a mano.
    if (is_file($lockFile)) register_shutdown_function(function () { @unlink(__FILE__); });
}
elseif ($conecta) { $paso = 2; }

$v = $_POST + ['db_tipo' => 'mysql', 'db_host' => 'localhost', 'db_puerto' => '3306', 'smtp_puerto' => '465', 'smtp_seguridad' => 'ssl'];
// Teléfonos (indicativo + número) y documentos (tipo + número) se componen aquí; el resto del instalador sigue usando emp_wa, admin_tel, admin_doc…
function inst_tel(&$v, $n) { if (isset($v[$n . '_num'])) { $d = ltrim(preg_replace('/\D/', '', (string) $v[$n . '_num']), '0'); $c = preg_replace('/\D/', '', (string) ($v[$n . '_cc'] ?? '')); $v[$n] = $d === '' ? '' : '+' . $c . $d; } }
function inst_doc(&$v, $n) { if (isset($v[$n . '_num'])) { $d = trim((string) $v[$n . '_num']); $t = preg_replace('/[^A-Z]/', '', strtoupper((string) ($v[$n . '_tipo'] ?? ''))); $v[$n] = $d === '' ? '' : ($t !== '' && $t !== 'OTRO' ? $t . '-' : '') . $d; } }
foreach (['emp_tel', 'emp_wa', 'admin_tel'] as $n) inst_tel($v, $n);
foreach (['emp_doc', 'admin_doc'] as $n) inst_doc($v, $n);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $paso === 1) {
    $c = [];
    if (($v['db_tipo'] ?? '') === 'sqlite') {
        $dir = __DIR__ . '/datos'; @mkdir($dir, 0770, true);
        $c['db_dsn'] = 'sqlite:' . $dir . '/rastreo.sqlite';
    } else {
        foreach (['db_host', 'db_puerto', 'db_nombre', 'db_usuario', 'db_clave'] as $k) $c[$k] = trim($v[$k] ?? '');
        if (!$c['db_nombre'] || !$c['db_usuario']) $err = 'Escriba el nombre de la base de datos y el usuario.';
    }
    if (!$err) {
        try {
            $dsn = $c['db_dsn'] ?? "mysql:host={$c['db_host']};port={$c['db_puerto']};dbname={$c['db_nombre']};charset=utf8mb4";
            new PDO($dsn, $c['db_usuario'] ?? null, $c['db_clave'] ?? null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $php = "<?php\n// Generado por el instalador. No lo comparta.\nreturn " . var_export($c, true) . ";\n";
            if (@file_put_contents($cfgFile, $php) === false) $err = 'No se pudo escribir config.local.php. Dé permiso de escritura a la carpeta o cree el archivo con este contenido:<pre>' . h($php) . '</pre>';
            else { @chmod($cfgFile, 0640); header('Location: instalar.php'); exit; }
        } catch (Throwable $e) {
            $err = 'No se pudo conectar a la base de datos: ' . h($e->getMessage()) . '. Revise los datos que creó en el panel de su hosting.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $paso === 2 && empty($_POST['accion'])) { // los botones «Probar» (accion) nunca instalan
    $nombre = trim($v['empresa'] ?? ''); $an = trim($v['admin_nombre'] ?? ''); $au = strtolower(trim($v['admin_usuario'] ?? '')); $ac = (string)($v['admin_clave'] ?? '');
    if (!$err && (trim($v['emp_wa'] ?? '') === '' || trim($v['emp_tg'] ?? '') === '')) $err = 'Escriba el WhatsApp y el Telegram de contacto de la empresa: los usan clientes y custodios para hablar con la sala de control.';
    if ($porEntorno && (!cfg('clave_instalacion') || !hash_equals((string)cfg('clave_instalacion'), (string)($v['clave_instalacion'] ?? '')))) $err = 'Clave de instalación incorrecta. Es el valor de la variable RCC_CLAVE_INSTALACION que definió en su nube.';
    elseif (!$nombre || !$an) $err = 'Escriba el nombre de la empresa y el suyo.';
    elseif (!preg_match('/^[a-z0-9._-]{4,30}$/', $au)) $err = 'Usuario no válido: 4 a 30 caracteres (letras, números, punto o guion).';
    // 1.8.9: si la app de códigos ya se comprobó (botón Probar o al escribir el código), queda vinculada aunque el código haya vencido
    elseif (trim($v['totp_cod'] ?? '') !== '' && !inst_totp_ok($v) && !(function ($sec, $cod) { $cod = preg_replace('/\D/', '', $cod); $p = (int) floor(time() / 30); for ($i = -1; $i <= 1; $i++) if (preg_match('/^[A-Z2-7]{32}$/', $sec) && hash_equals(totp_codigo($sec, $p + $i), $cod)) return true; return false; })((string) ($v['totp_sec'] ?? ''), (string) $v['totp_cod'])) $err = 'El código de la app de códigos no coincide. Revise que la hora del teléfono sea automática o deje el campo vacío para configurarla después.';
    elseif (!filter_var(trim($v['admin_correo'] ?? ''), FILTER_VALIDATE_EMAIL)) $err = 'Escriba su correo: allí se envía la prueba de conexión.';
    elseif (!preg_match('/^\+?[\d\s().-]{7,20}$/', trim($v['admin_tel'] ?? '')) || trim($v['admin_doc'] ?? '') === '') $err = 'Escriba su documento (tipo y número), su teléfono / WhatsApp (indicativo y número): son obligatorios para el coordinador.';
    if (!$err) { $wd = preg_replace('/\D/', '', (string) ($v['emp_wa'] ?? '')); if (strlen($wd) < 10 || strlen($wd) > 15) $err = 'El WhatsApp de la sala de control no es válido: escriba el código de país y el número completo.'; }
    if (!$err && trim($v['emp_tel'] ?? '') !== '' && strlen(preg_replace('/\D/', '', (string) $v['emp_tel'])) < 8) $err = 'El teléfono de la empresa no es válido: incluya indicativo y número.';
    if (!$err && trim($v['emp_correo'] ?? '') !== '' && !filter_var(trim($v['emp_correo']), FILTER_VALIDATE_EMAIL)) $err = 'El correo de la empresa no es válido.';
    $logoBytes = ''; $logoTipo = '';
    if (!$err && !empty($_FILES['emp_logo']['tmp_name']) && is_uploaded_file($_FILES['emp_logo']['tmp_name'])) {
        $lb = (string) file_get_contents($_FILES['emp_logo']['tmp_name']); $li = @getimagesizefromstring($lb);
        if (strlen($lb) > 3 * 1024 * 1024) $err = 'El logo supera 3 MB.';
        elseif (!$li || !in_array($li['mime'], ['image/png', 'image/jpeg', 'image/webp'], true)) $err = 'El logo debe ser PNG, JPG o WebP.';
        else { $logoBytes = $lb; $logoTipo = $li['mime']; }
    } elseif (!$err && !empty($_FILES['emp_logo']['error']) && $_FILES['emp_logo']['error'] !== UPLOAD_ERR_NO_FILE) $err = 'No se pudo recibir el logo (¿supera el límite de subida del hosting?). Puede subirlo después en Más → Mi empresa.';
    // Licencia: se valida con el servidor de licencias del proveedor
    if (!$err && !$porEntorno) {
        $lu = trim($v['licencia_url'] ?? ''); $lc = inst_clave($v['licencia_clave'] ?? '');
        if (str_starts_with($lc, 'VIT-')) { $ve = inst_vit($lc); if ($ve !== '') $err = $ve; }
        elseif ($lu === '' || $lc === '') $err = 'Escriba la URL del servidor de licencias y su clave de licencia (se las entrega su proveedor).';
        else {
            $raw = @file_get_contents($lu . (str_contains($lu, '?') ? '&' : '?') . http_build_query(['clave' => $lc, 'dominio' => $_SERVER['HTTP_HOST'] ?? '', 'v' => '1.1.0']), false, stream_context_create(['http' => ['timeout' => 8, 'ignore_errors' => true]]));
            $j = $raw ? json_decode($raw, true) : null;
            if (!is_array($j)) $err = 'No se pudo conectar con el servidor de licencias. Revise la URL.';
            elseif (!isset($j['firma']) || !hash_equals(hash_hmac('sha256', $j['datos'], $lc), $j['firma'])) $err = $j['aviso'] ?? 'Clave de licencia no válida.';
            else { $le = json_decode($j['datos'], true); if (in_array($le['estado'] ?? '', ['vencida', 'suspendida'], true)) $err = $le['aviso']; }
        }
    }
    // Correo: obligatorio y verificado enviando un mensaje de prueba
    if (!$err && !$porEntorno) {
        $modo = $v['correo_modo'] ?? 'smtp'; $sh = trim($v['smtp_host'] ?? ''); $su = trim($v['smtp_usuario'] ?? ''); $sc = (string) ($v['smtp_clave'] ?? '');
        $rem = trim($v['correo_remitente'] ?? '') ?: $su;
        if ($modo === 'smtp' && ($sh === '' || $su === '' || $sc === '')) $err = 'Configure el correo de salida (servidor, correo y clave). Sin correo el sistema no puede enviar reportes.';
        elseif ($modo === 'api' && (trim($v['api_clave'] ?? '') === '' || !filter_var($rem, FILTER_VALIDATE_EMAIL))) $err = 'Escriba la clave API y el correo remitente (de un dominio verificado en el servicio).';
        elseif ($modo === 'mail' && !filter_var($rem, FILTER_VALIDATE_EMAIL)) $err = 'Escriba el correo remitente (una cuenta de su dominio creada en cPanel).';
        else {
            try {
                require_once __DIR__ . '/lib/correo.php';
                correo_transporte($modo, ['host' => $sh, 'puerto' => (int) ($v['smtp_puerto'] ?? 465), 'seg' => $v['smtp_seguridad'] ?? 'ssl', 'usuario' => $su, 'clave' => $sc, 'api_proveedor' => $v['api_proveedor'] ?? 'brevo', 'api_clave' => trim($v['api_clave'] ?? '')],
                    $rem, 'Custodiapp', [trim($v['admin_correo'])], 'Prueba de conexión: Custodiapp', "El correo de salida quedó conectado correctamente.\n\nYa puede terminar la instalación.", (function_exists('correo_plantilla') ? inst_prueba_html($v, $modo, $sh, $rem) : '<p>El correo de salida quedó <b>conectado correctamente</b>.</p>'));
            } catch (Throwable $e) {
                $m = $e->getMessage(); $tip = '';
                if (stripos($m, '535') !== false || stripos($m, 'auth') !== false) $tip = ' Usuario o clave rechazados. En Gmail, Yahoo, iCloud y Outlook personal debe usar una <b>contraseña de aplicación</b> (vea las instrucciones del proveedor), no su clave normal.';
                elseif (stripos($m, 'conectar') !== false) $tip = ' Su hosting probablemente bloquea la salida por los puertos 465 y 587. Opciones: 1) botón «Puertos bloqueados: servidor local» (correo de su dominio, localhost:25); 2) «Brevo SMTP puerto 2525»; 3) en «Forma de envío» elija «Servicio de envío por API» (Brevo o Resend, usa HTTPS y nunca se bloquea).';
                $err = 'No se pudo verificar el correo: ' . h($m) . '.' . $tip;
            }
        }
    }
    if (!$err) {
        try {
            crear_esquema();
            $pkR = null;
            if (trim($v['pk_att'] ?? '') !== '') { // passkey registrada en el formulario: se valida antes de crear nada
                if (!hash_equals(hash_hmac('sha256', (string) ($v['pk_ch'] ?? '') . '|' . wa_host(), clave_maestra()), (string) ($v['pk_sig'] ?? ''))) throw new RuntimeException('La passkey no es válida. Regístrela de nuevo.');
                ajuste_guardar('wa_ch:reg:inst', json_encode(['c' => (string) $v['pk_ch'], 'e' => time() + 300]));
                try { $pkR = wa_registrar('inst', ['clientDataJSON' => $v['pk_cdj'] ?? '', 'attestationObject' => $v['pk_att'] ?? '']); }
                catch (Throwable $e) { throw new RuntimeException('No se pudo validar la passkey: ' . $e->getMessage()); }
            }
            db()->beginTransaction();
            $id = nuevo_id(); $t = ahora_ms();
            q('INSERT INTO usuarios (id, rol, usuario, clave_hash, nombre, creado) VALUES (?,?,?,?,?,?)', [$id, 'admin', $au, null, $an, $t]);
            if ($pkR) { passkeys_guardar($id, [['id' => $pkR['id'], 'pem' => $pkR['pem'], 'cnt' => $pkR['cnt'], 'alg' => $pkR['alg'], 'nombre' => 'Passkey del coordinador', 'creado' => time()]]); }
            if (trim($v['totp_cod'] ?? '') !== '' || inst_totp_ok($v)) q('UPDATE usuarios SET totp=? WHERE id=?', [cifrar((string) $v['totp_sec']), $id]); // segunda verificación: app de códigos (comprobada antes o ahora)
            doc_put('perfiles/' . $id, ['rol' => 'admin', 'usuario' => $au, 'nombre' => $an, 'documento' => trim($v['admin_doc'] ?? ''), 'empresa' => $nombre, 'cargo' => 'Coordinador', 'tel' => preg_replace('/[^\d+]/', '', trim($v['admin_tel'] ?? '')), 'telegram' => trim($v['admin_tg'] ?? ''), 'correo' => trim($v['admin_correo'] ?? ''), 'creado' => gmdate('c')], 'instalador');
            $cfg = doc_get('config/general') ?: ['correos' => [], 'destinatarios' => []];
            $pa = $PAISES[$v['pais'] ?? ''] ?? $PAISES['Venezuela']; $pn = isset($PAISES[$v['pais'] ?? '']) ? $v['pais'] : 'Venezuela';
            $cfg['marca'] = array_merge($cfg['marca'] ?? [], ['nombre' => $nombre, 'pais' => $pn, 'cc' => $pa[0], 'tz' => $pa[1], 'wa' => trim((string) ($v['emp_wa'] ?? '')), 'tel' => trim((string) ($v['emp_tel'] ?? '')), 'rif' => trim((string) ($v['emp_doc'] ?? '')), 'tgu' => trim((string) ($v['emp_tg'] ?? '')),
                'eslogan' => mb_substr(trim((string) ($v['emp_eslogan'] ?? '')), 0, 120), 'razon' => mb_substr(trim((string) ($v['emp_razon'] ?? '')), 0, 120), 'direccion' => mb_substr(trim((string) ($v['emp_dir'] ?? '')), 0, 160), 'estado' => mb_substr(trim((string) ($v['emp_estado'] ?? '')), 0, 60), 'ciudad' => mb_substr(trim((string) ($v['emp_ciudad'] ?? '')), 0, 60),
                'correo' => trim((string) ($v['emp_correo'] ?? '')) ?: trim((string) ($v['admin_correo'] ?? '')), 'web' => mb_substr(trim((string) ($v['emp_web'] ?? '')), 0, 120), 'color' => preg_match('/^#[0-9a-f]{6}$/i', (string) ($v['emp_color'] ?? '')) ? strtolower($v['emp_color']) : '#e08a00']);
            if ($logoBytes !== '') { try { require_once __DIR__ . '/lib/almacen.php'; $lid = bin2hex(random_bytes(16)); $lcl = 'fotos/' . gmdate('Y/m') . '/' . $lid; almacen_guardar($lcl, $logoBytes, $logoTipo); q('INSERT INTO fotos (id, almacen, clave, tipo, bytes, autor, creado) VALUES (?,?,?,?,?,?,?)', [$lid, almacen_tipo(), $lcl, $logoTipo, strlen($logoBytes), $id, $t]); $cfg['marca']['logo'] = $lid; } catch (Throwable $e) { /* el logo se puede subir después */ } }
            if (trim($v['sms_clave'] ?? '') !== '' || trim($v['sms_url'] ?? '') !== '' || trim($v['sms_usuario'] ?? '') !== '') $cfg['mensajeria']['sms'] = ['activo' => true, 'proveedor' => in_array($v['sms_prov'] ?? '', ['android', 'traccar', 'textbee', 'twilio', 'http'], true) ? $v['sms_prov'] : 'android', 'usuario' => trim($v['sms_usuario'] ?? ''), 'desde' => trim($v['sms_desde'] ?? ''), 'porHora' => max(1, min(500, (int) ($v['sms_hora'] ?? 30))), 'porDia' => max(1, min(5000, (int) ($v['sms_dia'] ?? 150))), 'minSeg' => max(1, min(300, (int) ($v['sms_min'] ?? 10))), 'maxSeg' => max(1, min(600, (int) ($v['sms_max'] ?? 20))), 'eventos' => ['inicio' => !empty($v['sms_ev_inicio']), 'entrega' => !empty($v['sms_ev_entrega'])]] + (trim($v['sms_url'] ?? '') !== '' ? ['url' => trim($v['sms_url'])] : []);
            if (trim($v['wa_phone'] ?? '') !== '') { $pl = []; foreach (['inicio' => 'inicio_servicio', 'entrega' => 'entrega_servicio', 'reenvio' => 'reporte_servicio', 'codigo' => 'codigo_acceso'] as $pk => $pn) { $nm = preg_replace('/[^a-z0-9_]/', '', strtolower(trim((string) ($v['wa_pn_' . $pk] ?? $pn)))) ?: $pn; $id = in_array($v['wa_pi_' . $pk] ?? 'es', ['es', 'en', 'pt_BR'], true) ? $v['wa_pi_' . $pk] : 'es'; $pl[$pk] = ['activo' => !empty($v['wa_pl_' . $pk]), 'nombre' => $nm, 'idioma' => $id]; } $cfg['mensajeria']['whatsapp'] = ['activo' => true, 'phoneId' => preg_replace('/\D/', '', $v['wa_phone']), 'plantillas' => $pl]; }
            doc_put('config/general', $cfg, 'instalador');
            $gpsClave = '';
            $gi = preg_replace('/[^A-Za-z0-9_.:-]/', '', (string) ($v['gps_imei'] ?? ''));
            if (strlen($gi) >= 3) {
                $gpsClave = rtrim(strtr(base64_encode(random_bytes(12)), '+/', 'AB'), '=');
                $gp = in_array($v['gps_prot'] ?? '', ['owntracks', 'traccar-client', 'gpslogger', 'traccar-servidor', 'teltonika', 'concox', 'externa', 'webhook'], true) ? $v['gps_prot'] : 'webhook';
                q('INSERT INTO gps_dispositivos (id, imei, nombre, protocolo, placa, activo, creado, clave_hash) VALUES (?,?,?,?,?,1,?,?)', [nuevo_id(), $gi, mb_substr(trim((string) ($v['gps_nombre'] ?? '')), 0, 120), $gp, strtoupper(preg_replace('/\s+/', '', (string) ($v['gps_placa'] ?? ''))), ahora_ms(), hash('sha256', 'gps:' . $gpsClave)]);
            }
            if (!empty($v['ejemplos'])) sembrar_ejemplos();
            db()->commit();
            // Correo de salida (opcional): se guarda en config.local.php, nunca en la base de datos
            if (!$porEntorno && is_file($cfgFile)) {
                $c = require $cfgFile;
                $c['correo_modo'] = $v['correo_modo'] ?? 'smtp';
                foreach (['smtp_host', 'smtp_puerto', 'smtp_seguridad', 'smtp_usuario', 'smtp_clave', 'api_proveedor', 'api_clave'] as $k) if (isset($v[$k])) $c[$k] = trim($v[$k]);
                $c['correo_remitente'] = trim($v['correo_remitente'] ?? '') ?: trim($v['smtp_usuario'] ?? ''); $c['nombre_remitente'] = 'Sala de control · ' . $nombre;
                foreach (['licencia_url', 'licencia_clave'] as $k) if (trim($v[$k] ?? '') !== '') $c[$k] = $k === 'licencia_clave' ? inst_clave($v[$k]) : trim($v[$k]);
                foreach (['recaptcha_sitio', 'recaptcha_secreto', 'telegram_token', 'sms_clave', 'wa_token'] as $k) if (trim($v[$k] ?? '') !== '') $c[$k] = trim($v[$k]);
                @file_put_contents($cfgFile, "<?php\n// Generado por el instalador. No lo comparta.\nreturn " . var_export($c, true) . ";\n");
            }
            auditar('instalacion', $nombre, $id);
            $paso = 3; $ok = true;
            // Correo con los datos de acceso y de la instalación para el coordinador (no incluye la clave)
            $mailEst = '';
            if (!$porEntorno) {
                try {
                    require_once __DIR__ . '/lib/correo.php';
                    $url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '') . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/') . '/';
                    $filas = [['Sistema', $url], ['Usuario', $au], ['Ingreso', 'Con código de verificación enviado a su correo'], ['Empresa', $nombre . (trim($v['emp_doc'] ?? '') !== '' ? ' · ' . trim($v['emp_doc']) : '')],
                        ['Coordinador', $an . ' · ' . trim($v['admin_doc'] ?? '')], ['Teléfono / WhatsApp', trim($v['admin_tel'] ?? '')], ['Telegram', trim($v['admin_tg'] ?? '')],
                        ['WhatsApp de la sala', trim($v['emp_wa'] ?? '')], ['Telegram de la sala', trim($v['emp_tg'] ?? '')], ['País y zona horaria', $pn . ' · ' . $pa[1]],
                        ['Correo de salida', ($v['correo_modo'] ?? 'smtp') === 'api' ? 'API ' . ($v['api_proveedor'] ?? '') : (($v['correo_modo'] ?? 'smtp') === 'mail' ? 'Correo interno del hosting' : trim($v['smtp_host'] ?? '') . ':' . trim($v['smtp_puerto'] ?? ''))],
                        ['Instalado el', gmdate('Y-m-d H:i') . ' UTC']];
                    if (!empty($gpsClave)) { $filas[] = ['Equipo GPS', $gi]; $filas[] = ['Clave del equipo GPS', $gpsClave]; $filas[] = ['Dirección GPS', $url . 'api/index.php?r=gps']; }
                    $txt = "Su sistema Custodiapp quedó instalado.\n\n"; foreach ($filas as $f) $txt .= $f[0] . ': ' . $f[1] . "\n"; $txt .= "\nGuarde este correo. Recomendaciones: active la verificación en dos pasos en Menú → Seguridad de mi cuenta y haga una copia de seguridad en Integraciones → Copias de seguridad.";
                    $html = correo_plantilla('Su sistema quedó instalado', '<p>Estos son sus datos de acceso y de la instalación. <b>El sistema no usa claves</b>: al ingresar recibirá un código en este correo.</p><p style="font-size:13px;color:#5b6876">Recomendado: active la verificación en dos pasos (Menú → Seguridad de mi cuenta) y haga una copia de seguridad en Integraciones → Copias de seguridad.</p>', 'ok', $filas, ['Abrir el sistema', $url]);
                    $rem = trim($v['correo_remitente'] ?? '') ?: trim($v['smtp_usuario'] ?? '');
                    correo_transporte($v['correo_modo'] ?? 'smtp', ['host' => trim($v['smtp_host'] ?? ''), 'puerto' => (int) ($v['smtp_puerto'] ?? 465), 'seg' => $v['smtp_seguridad'] ?? 'ssl', 'usuario' => trim($v['smtp_usuario'] ?? ''), 'clave' => (string) ($v['smtp_clave'] ?? ''), 'api_proveedor' => $v['api_proveedor'] ?? 'brevo', 'api_clave' => trim($v['api_clave'] ?? '')],
                        $rem, 'Custodiapp', [trim($v['admin_correo'])], 'Su sistema Custodiapp quedó instalado', $txt, $html);
                    $mailEst = 'ok';
                } catch (Throwable $e) { $mailEst = 'No se pudo enviar el correo con sus datos: ' . $e->getMessage(); }
            }
            @file_put_contents($lockFile, gmdate('c')); // bloquea el instalador
            try { require_once __DIR__ . '/lib/respaldo.php'; respaldo_crear('instalacion'); } catch (Throwable $e) {}
        } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); $err = 'No se pudo instalar: ' . h($e->getMessage()); }
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $paso === 2 && !empty($_POST['accion'])) inst_ajax($v, $porEntorno);
$sqlite = extension_loaded('pdo_sqlite'); $mysql = extension_loaded('pdo_mysql');
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="robots" content="noindex,nofollow,noarchive"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Instalar · Custodiapp</title>
<style>
:root{--bg:#eef1f4;--panel:#fff;--ink:#16202b;--muted:#5b6876;--line:#d5dce3;--accent:#e08a00;--bad:#b3261e;--ok:#1f7a4d}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.5 "IBM Plex Sans",system-ui,-apple-system,"Segoe UI",sans-serif}
header{background:#16202b;color:#fff;padding:18px 20px;border-bottom:4px solid var(--accent)}header b{font-size:22px;letter-spacing:.02em}
main{max-width:640px;margin:0 auto;padding:24px 16px 60px;display:grid;gap:16px}
.card{background:var(--panel);border:1px solid var(--line);border-radius:12px;padding:20px;display:grid;gap:14px}
h1{font-size:24px;margin:0}h2{font-size:17px;margin:0}.muted{color:var(--muted)}.small{font-size:13px}
.steps{display:flex;gap:8px;flex-wrap:wrap}.steps span{padding:4px 10px;border-radius:999px;background:#e8ecf0;font-size:13px;font-weight:600;color:var(--muted)}.steps .on{background:var(--accent);color:#1b1200}.steps .done{background:#e3f3ea;color:var(--ok)}
label{display:grid;gap:4px;font-size:13px;font-weight:500;color:var(--muted);align-content:end}input,select{font:inherit;color:var(--ink);padding:0 12px;height:44px;border:1px solid var(--line);border-radius:8px;width:100%;background:#fff}select{padding-right:8px}
.g2{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px 14px;align-items:end}
form.card{counter-reset:mod}form.card>fieldset,form.card>details{border:1px solid var(--line);border-radius:12px;padding:16px;margin:0;min-width:0;background:#fff;box-shadow:0 1px 0 rgba(22,32,43,.04)}form.card>fieldset>legend,form.card>details>summary{font-weight:700;font-size:16px;color:var(--ink)}form.card>fieldset.mod>legend{padding:0 8px}form.card>fieldset.mod>legend::before,form.card>details>summary::before{counter-increment:mod;content:counter(mod) " · ";color:var(--accent)}form.card>details[open]>summary{margin-bottom:10px}form.card>fieldset>p,form.card>details>p{margin:6px 0 12px}
.tel{display:grid;grid-template-columns:minmax(96px,40%) minmax(0,1fr);gap:8px}.tel.doc{grid-template-columns:minmax(76px,30%) minmax(0,1fr)}fieldset.mod{border:1px solid var(--line);border-radius:12px;padding:14px;margin:14px 0;min-width:0}fieldset.mod>legend{font-weight:700;padding:0 8px}
.btn{font:600 15px inherit;font-family:inherit;padding:12px 18px;border-radius:8px;border:0;background:var(--accent);color:#1b1200;cursor:pointer;width:100%}
.err{background:#fbe4e2;color:var(--bad);padding:12px;border-radius:8px}.okm{background:#e3f3ea;color:var(--ok);padding:12px;border-radius:8px}
.opt{display:flex;gap:10px;align-items:flex-start;padding:12px;border:1px solid var(--line);border-radius:10px;cursor:pointer}.opt input{width:auto;margin-top:4px}
.chips{display:flex;gap:6px;flex-wrap:wrap}.chips button{font:inherit;font-size:13px;padding:6px 10px;border-radius:999px;border:1px solid var(--line);background:#fff;cursor:pointer}
pre{white-space:pre-wrap;background:#f3f6f9;padding:10px;border-radius:8px;font-size:12px}
details summary{cursor:pointer;font-weight:600}
.req{margin-bottom:14px}.rq{display:flex;gap:10px;align-items:flex-start;padding:5px 0;font-size:14px}.rq b{width:22px;height:22px;border-radius:50%;display:grid;place-items:center;flex:none;color:#fff;font-size:12px}.rq.ok b{background:#2e9e62}.rq.bad b{background:#d64545}.rq.warn b{background:#d9a21b}.rq small{display:block;opacity:.75;font-size:12px}.rqm{color:#d64545;font-weight:600;margin:8px 0 0}.btn[disabled]{opacity:.5;cursor:not-allowed}
.modbar{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:12px;padding:10px;border:1px dashed var(--line);border-radius:10px;background:#f7f9fb;grid-column:1/-1}.mb{font:600 13px inherit;font-family:inherit;padding:8px 14px;border-radius:8px;border:1px solid var(--line);background:#fff;cursor:pointer}.mb.pr{background:var(--accent);border-color:var(--accent);color:#1b1200}.mb:disabled{opacity:.6}.chip{font-size:12px;font-weight:700;padding:3px 10px;border-radius:999px;background:#e8ecf0;color:var(--muted)}.chip.ok{background:#e3f3ea;color:var(--ok)}.chip.warn{background:#fff3d6;color:#8a5a00}.chip.bad{background:#fbe4e2;color:var(--bad)}.modmsg.ok{color:var(--ok)}.modmsg.bad{color:var(--bad)}.saved{outline:2px solid #bfe3cf;outline-offset:6px;border-radius:8px}

/* Módulos en acordeón */
form.card>fieldset.mod>legend,form.card>details>summary{cursor:pointer;display:flex;align-items:center;gap:10px;font-weight:700;list-style:none;width:100%}
form.card>details>summary::-webkit-details-marker{display:none}
form.card>fieldset.mod>legend{float:left;width:100%;padding:0;margin:0 0 10px}form.card>fieldset.mod>legend+*{clear:both}form.card>fieldset.mod.cerrado>legend{margin:0}form.card>fieldset.mod.cerrado{padding-top:12px;padding-bottom:12px}form.card>fieldset>legend::before,form.card>details>summary::before{content:none!important;display:none!important}.acc-t small{display:block;font-weight:400;font-size:12px;color:var(--muted);line-height:1.3;margin-top:1px}
.acc-n{display:inline-grid;place-items:center;width:24px;height:24px;border-radius:50%;background:var(--ink);color:#fff;font-size:12px;font-weight:700;flex:none}
.acc-ok .acc-n{background:var(--ok)}
.acc-t{flex:1;min-width:0}.acc-s{font-size:12px;font-weight:700;padding:2px 9px;border-radius:999px;background:#eef1f4;color:var(--muted);white-space:nowrap;flex:none}
.acc-ok .acc-s{background:#e3f4ea;color:var(--ok)}
.acc-c{flex:none;width:18px;height:18px;transition:transform .2s;color:var(--muted)}
form.card>details[open] .acc-c,form.card>fieldset.mod:not(.cerrado) .acc-c{transform:rotate(180deg)}
form.card>fieldset.mod.cerrado>*:not(legend){display:none!important}
.acc-sig{margin-top:12px;display:flex;justify-content:flex-end}.acc-sig[hidden]{display:none}
/* Subir logo */
.logoup{display:grid;gap:8px}.logoup>.lt{font-size:14px;font-weight:600}.logoup input[type=file]{position:absolute;width:1px;height:1px;opacity:0;overflow:hidden;pointer-events:none}
.logobox{display:flex;align-items:center;gap:14px;padding:14px;border:2px dashed var(--line);border-radius:12px;background:#f7f9fb;cursor:pointer;transition:border-color .15s,background .15s}
.logobox:hover,.logobox.drag{border-color:var(--accent);background:#fff8ec}
.logoprev{flex:none;width:64px;height:64px;border-radius:10px;border:1px solid var(--line);background:#fff;display:grid;place-items:center;overflow:hidden;color:var(--muted)}
.logoprev img{max-width:100%;max-height:100%;object-fit:contain}
.logotx{min-width:0;display:grid;gap:2px}.logotx b{font-size:14px}.logotx span{font-size:12px;color:var(--muted);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.logobtn{margin-left:auto;flex:none;font:600 13px inherit;font-family:inherit;padding:8px 14px;border-radius:8px;border:1px solid var(--accent);background:var(--accent);color:#1b1200;cursor:pointer}
.logoq{flex:none;font:600 12px inherit;font-family:inherit;border:0;background:transparent;color:var(--bad);cursor:pointer;padding:6px}
@media(max-width:520px){.logobox{flex-wrap:wrap}.logobtn{margin-left:0;width:100%}}
.g2 .full,.g2>.note{grid-column:1/-1}.plgrid{display:grid;gap:10px}.plrow{display:grid;grid-template-columns:1.1fr 1.4fr 1fr;gap:10px;align-items:end;padding:10px;border:1px solid var(--line);border-radius:10px;background:#fbfcfd}@media(max-width:640px){.plrow{grid-template-columns:1fr}}
details.sub{margin-top:10px;border:1px dashed var(--line);border-radius:10px;padding:8px 12px}details.sub>summary{font-size:13px}
.logoup{grid-column:1/-1}.logobox{width:100%}.logotx{flex:1}.logoq{margin-left:0}
</style></head><body>
<header><b>CUSTODIAPP</b> · Instalación</header>
<main>
<div class="steps"><span class="<?= $paso > 1 ? 'done' : 'on' ?>">1 · Base de datos</span><span class="<?= $paso > 2 ? 'done' : ($paso === 2 ? 'on' : '') ?>">2 · Empresa y coordinador</span><span class="<?= $paso === 3 ? 'on' : '' ?>">3 · Listo</span></div>
<?php if ($err): ?><div class="err"><?= $err ?></div><?php endif; ?>

<?php if ($paso === 1): ?>
<form method="post" class="card">
  <?php $bq = false; echo requisitos_html($bq); ?>
  <h1>Conectar la base de datos</h1>
  <p class="muted">En cPanel: abra <b>Bases de datos MySQL</b>, cree una base, un usuario con clave y agregue el usuario a la base con <b>todos los privilegios</b>. Luego escriba esos datos aquí.</p>
  <?php if ($mysql): ?><label class="opt"><input type="radio" name="db_tipo" value="mysql" <?= ($v['db_tipo'] ?? 'mysql') === 'mysql' ? 'checked' : '' ?>><span><b>MySQL o MariaDB</b> (recomendado)<br><span class="small muted">cPanel, Google Cloud SQL, Amazon RDS, cualquier servidor.</span></span></label><?php endif; ?>
  <?php if ($sqlite): ?><label class="opt"><input type="radio" name="db_tipo" value="sqlite" <?= ($v['db_tipo'] ?? '') === 'sqlite' ? 'checked' : '' ?>><span><b>Base de datos interna</b> (sin configurar nada)<br><span class="small muted">Para pruebas o una sola oficina con pocos usuarios.</span></span></label><?php endif; ?>
  <div class="g2">
    <label>Servidor<input name="db_host" value="<?= h($v['db_host']) ?>"></label>
    <label>Puerto<input name="db_puerto" value="<?= h($v['db_puerto']) ?>" inputmode="numeric"></label>
    <label>Nombre de la base de datos<input name="db_nombre" value="<?= h($v['db_nombre'] ?? '') ?>" placeholder="cuenta_rastreo"></label>
    <label>Usuario de la base de datos<input name="db_usuario" value="<?= h($v['db_usuario'] ?? '') ?>" placeholder="cuenta_rastreo"></label>
    <label>Clave de la base de datos<input name="db_clave" type="password" value="<?= h($v['db_clave'] ?? '') ?>"></label>
  </div>
  <button class="btn"<?= $bq ? ' disabled' : '' ?>>Probar y continuar</button>
</form>
<?php elseif ($paso === 2): ?>
<form method="post" class="card" autocomplete="off" enctype="multipart/form-data">
  <?php $bq = false; $rqh = requisitos_html($bq); if ($bq) echo $rqh; ?>
  <h1>Su empresa y el coordinador</h1>
  <p class="small muted">Cada módulo tiene su botón <b>Guardar</b> (queda guardado en este navegador mientras instala) y <b>Editar</b> por si algo quedó mal. Los bloques con <b>Probar</b> verifican la conexión antes de instalar.</p>
  <?php
  $ccDef = ($PAISES[$v['pais'] ?? 'Venezuela'] ?? $PAISES['Venezuela'])[0];
  $telH = function ($n, $lab, $req, $ph) use ($v, $ccDef, $PAISES) { $cc = (string) ($v[$n . '_cc'] ?? $ccDef); $o = '<label>' . $lab . '<div class="tel"><select name="' . $n . '_cc" aria-label="Indicativo">'; $hecho = false; foreach ($PAISES as $pn => $pv) { $sl = !$hecho && $cc === $pv[0]; if ($sl) $hecho = true; $o .= '<option value="' . $pv[0] . '"' . ($sl ? ' selected' : '') . ' title="' . h($pn) . '">+' . $pv[0] . ' ' . (['Venezuela'=>'VE','Colombia'=>'CO','Perú'=>'PE','Ecuador'=>'EC','Chile'=>'CL','Argentina'=>'AR','México'=>'MX','Panamá'=>'PA','Costa Rica'=>'CR','República Dominicana'=>'DO','Guatemala'=>'GT','Honduras'=>'HN','El Salvador'=>'SV','Nicaragua'=>'NI','Bolivia'=>'BO','Paraguay'=>'PY','Uruguay'=>'UY','Brasil'=>'BR','Puerto Rico'=>'PR','Estados Unidos'=>'US','España'=>'ES'][$pn] ?? '') . '</option>'; } return $o . '</select><input name="' . $n . '_num" inputmode="tel" value="' . h($v[$n . '_num'] ?? '') . '" placeholder="' . $ph . '"' . ($req ? ' required' : '') . '></div></label>'; };
  $docH = function ($n, $lab, $tipos, $req, $ph) use ($v) { $t = (string) ($v[$n . '_tipo'] ?? $tipos[0]); $o = '<label>' . $lab . '<div class="tel doc"><select name="' . $n . '_tipo" aria-label="Tipo de identificación">'; foreach ($tipos as $x) $o .= '<option' . ($t === $x ? ' selected' : '') . '>' . h($x) . '</option>'; return $o . '</select><input name="' . $n . '_num" value="' . h($v[$n . '_num'] ?? '') . '" placeholder="' . $ph . '"' . ($req ? ' required' : '') . ' autocomplete="off"></div></label>'; };
  ?>
  <fieldset class="mod" data-mod="empresa" data-mt="Empresa"><legend>Datos de la empresa</legend>
    <p class="small muted">Son los mismos de «Más → Mi empresa»: aparecen en los correos, los reportes, el pie del sistema y el contacto de la sala de control. Puede completarlos o cambiarlos después.</p>
    <div class="g2">
      <label>Logo de la empresa (opcional · PNG, JPG o WebP)<input type="file" name="emp_logo" accept="image/png,image/jpeg,image/webp"></label>
      <label>Color de la marca<input type="color" name="emp_color" value="<?= h($v['emp_color'] ?? '#e08a00') ?>" style="padding:4px"></label>
      <label>Nombre comercial de la empresa<input name="empresa" value="<?= h($v['empresa'] ?? '') ?>" required></label>
      <label>Eslogan o descripción (opcional)<input name="emp_eslogan" value="<?= h($v['emp_eslogan'] ?? '') ?>" placeholder="Seguridad para su carga, kilómetro a kilómetro"></label>
      <label>Razón social (opcional)<input name="emp_razon" value="<?= h($v['emp_razon'] ?? '') ?>" placeholder="Custodia Andina Compañía Anónima"></label>
      <?= $docH('emp_doc', 'Identificación fiscal de la empresa (opcional)', ['J', 'G', 'NIT', 'RUC', 'RUT', 'RFC', 'CUIT', 'CNPJ', 'EIN', 'OTRO'], false, 'Ej. 12345678-9') ?>
      <label>País (zona horaria e indicativo)<select name="pais"><?php foreach ($PAISES as $pn => $pv): ?><option<?= ($v['pais'] ?? 'Venezuela') === $pn ? ' selected' : '' ?>><?= h($pn) ?></option><?php endforeach; ?></select></label>
      <label>Estado / departamento<select name="emp_estado" data-v="<?= h($v['emp_estado'] ?? '') ?>"><option value="">—</option></select></label>
      <label>Ciudad<input name="emp_ciudad" list="dl_ciudades" value="<?= h($v['emp_ciudad'] ?? '') ?>" placeholder="Elija o escriba" autocomplete="off"></label><datalist id="dl_ciudades"></datalist>
      <label>Dirección (opcional)<input name="emp_dir" value="<?= h($v['emp_dir'] ?? '') ?>" placeholder="Av. Principal, Edif. Centro, piso 3"></label>
      <?= $telH('emp_tel', 'Teléfono de la sala de control (opcional)', false, '212 000 0000') ?>
      <?= $telH('emp_wa', 'WhatsApp de la sala de control', true, '414 000 0000') ?>
      <label>Telegram de contacto de la sala de control<input name="emp_tg" value="<?= h($v['emp_tg'] ?? '') ?>" placeholder="@salacontrol" required></label>
      <label>Correo de la empresa (opcional · por defecto el suyo)<input name="emp_correo" type="email" value="<?= h($v['emp_correo'] ?? '') ?>" placeholder="sala@sudominio.com"></label>
      <label>Sitio web (opcional)<input name="emp_web" value="<?= h($v['emp_web'] ?? '') ?>" placeholder="https://sudominio.com"></label>
    </div>
  </fieldset>
  <fieldset class="mod" data-mod="admin" data-probar="probar_totp" data-pl="Probar código de la app" data-mt="Coordinador"><legend>Coordinador</legend>
    <p class="small muted"><b>Recomendado:</b> al ingresar por primera vez registre también una passkey o una app de códigos como segundo método, por si el servidor de correo falla. El correo de salida (más abajo) es obligatorio.</p>
    <p class="small muted">Es la persona con acceso total. El sistema no usa claves: ingresará con un código que le llega a su correo (y luego puede sumar app de códigos, passkey, SMS o Telegram). Al terminar le llegará un correo con sus datos de acceso.</p>
    <div class="g2">
      <label>Nombre completo<input name="admin_nombre" value="<?= h($v['admin_nombre'] ?? '') ?>" required autocomplete="off"></label>
      <label>Usuario de acceso<input name="admin_usuario" value="<?= h($v['admin_usuario'] ?? '') ?>" placeholder="ej. admin" autocapitalize="none" required></label>
      <label>Correo (aquí llegan la prueba y sus datos)<input name="admin_correo" type="email" value="<?= h($v['admin_correo'] ?? '') ?>" required></label>
      <?= $docH('admin_doc', 'Documento de identidad', ['V', 'E', 'P', 'CC', 'CE', 'DNI', 'CPF', 'OTRO'], true, 'Ej. 12345678') ?>
      <?= $telH('admin_tel', 'Teléfono / WhatsApp personal', true, '414 000 0000') ?>
    </div>
    <div class="sec2" style="margin-top:14px;border:1px dashed var(--line,#444);border-radius:10px;padding:12px">
      <?php $totpSec = preg_match('/^[A-Z2-7]{32}$/', (string) ($v['totp_sec'] ?? '')) ? $v['totp_sec'] : b32_enc(random_bytes(20)); ?>
      <b>Segundo método de verificación (recomendado): passkey o app de códigos</b>
      <p class="small muted">Escanee el QR con Google Authenticator, Microsoft Authenticator o Authy y escriba el código de 6 dígitos que muestra. Así podrá entrar aunque el correo falle. Puede dejarlo vacío y hacerlo después. El SMS y Telegram se agregan al primer ingreso (el sistema se lo recordará).</p>
      <input type="hidden" name="totp_sec" id="tp_sec" value="<?= h($totpSec) ?>">
      <div class="g2" style="align-items:center">
        <div id="tp_qr" style="background:#fff;padding:8px;border-radius:8px;width:172px;height:172px"></div>
        <div>
          <div class="small muted">¿No puede escanear? Escriba esta clave en la app:</div>
          <code id="tp_txt" style="word-break:break-all;font-size:14px"><?= h(trim(chunk_split($totpSec, 4, ' '))) ?></code>
          <p class="small"><a id="tp_ab" href="#">Abrir en mi app de códigos (celular)</a></p>
        </div>
      </div>
      <label>Código de 6 dígitos de la app (opcional)<input name="totp_cod" inputmode="numeric" maxlength="6" autocomplete="off" placeholder="123456" value="<?= h($v['totp_cod'] ?? '') ?>"></label>
      <p class="small muted">Escriba el código y toque <b>«Probar código de la app»</b> (abajo, junto a «Guardar»): le confirma si la app quedó bien vinculada antes de instalar.</p>
      <div class="pkbox" style="margin:14px 0 0;padding-top:12px;border-top:1px solid var(--line,#d5dce3)">
        <?php $pkCh = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='); ?>
        <input type="hidden" name="pk_ch" id="pk_ch" value="<?= h($pkCh) ?>"><input type="hidden" name="pk_sig" id="pk_sig" value="<?= h(hash_hmac('sha256', $pkCh . '|' . wa_host(), clave_maestra())) ?>">
        <input type="hidden" name="pk_cdj" id="pk_cdj"><input type="hidden" name="pk_att" id="pk_att">
        <b>O registre una passkey ahora</b> <span class="small muted">(huella, rostro, PIN del equipo o llave física)</span>
        <div style="margin-top:6px"><button type="button" class="btn" id="pk_btn">🔐 Registrar passkey</button> <span id="pk_est" class="small"></span></div>
      </div>
    </div>
    <div style="display:none">
    </div>
  </fieldset>
  <?php if ($porEntorno): ?>
  <label>Clave de instalación (variable RCC_CLAVE_INSTALACION de su nube)<input name="clave_instalacion" type="password" required></label>
  <?php endif; ?>
  <?php if (!$porEntorno): ?>
  <fieldset class="mod lic" data-mod="licencia" data-probar="probar_licencia" data-pl="Comprobar licencia y llenar datos" data-mt="Licencia"><legend>Licencia</legend><p class="small muted">Datos que le entrega su proveedor. Sin una licencia válida el sistema no se instala. Al comprobarla se llenan solos el nombre de la empresa, el contacto y el correo que su proveedor registró (puede cambiarlos).</p><div class="g2">
    <label>URL del servidor de licencias<input name="licencia_url" value="<?= h($v['licencia_url'] ?? '') ?>" placeholder="https://proveedor.com/licencias/api.php (opcional con licencia vitalicia)"></label>
    <label>Clave de licencia<input name="licencia_clave" value="<?= h($v['licencia_clave'] ?? '') ?>" placeholder="XXXXX-XXXXX-XXXXX-XXXXX o la clave vitalicia VIT-…" required autocapitalize="none" spellcheck="false"></label></div></fieldset>
  <details open data-mod="correo" data-probar="probar_correo" data-pl="Enviar correo de prueba" data-mt="Correo de salida"><summary>Correo de salida para los reportes (obligatorio)</summary>
    <p class="small muted">Al pulsar «Instalar» se envía un correo de prueba a su correo. Si no llega o falla, no se instala.</p>
    <label>Forma de envío<select name="correo_modo" id="cmodo" data-onchange-modo="1">
      <option value="smtp"<?= ($v['correo_modo'] ?? 'smtp') === 'smtp' ? ' selected' : '' ?>>SMTP (cPanel, Gmail, Outlook…)</option>
      <option value="api"<?= ($v['correo_modo'] ?? '') === 'api' ? ' selected' : '' ?>>Servicio de envío por API: Brevo o Resend (si su hosting bloquea los puertos 465/587)</option>
      <option value="mail"<?= ($v['correo_modo'] ?? '') === 'mail' ? ' selected' : '' ?>>Correo interno del hosting (función mail de PHP)</option></select></label>
    <div id="m_api" class="g2" style="margin-top:10px">
      <label>Servicio<select name="api_proveedor"><option value="brevo">Brevo (gratis 300 correos/día)</option><option value="resend"<?= ($v['api_proveedor'] ?? '') === 'resend' ? ' selected' : '' ?>>Resend (gratis 100 correos/día)</option></select></label>
      <label>Clave API<input name="api_clave" type="password" placeholder="xkeysib-… o re_…"></label>
      <p class="small muted" style="grid-column:1/-1"><b>Brevo:</b> cree cuenta en brevo.com → Remitentes y dominios → verifique su dominio → SMTP y API → «Generar nueva clave API». <b>Resend:</b> resend.com → Domains → agregue y verifique su dominio → API Keys → «Create API key». Funciona por HTTPS (puerto 443), que ningún hosting bloquea.</p>
    </div>
    <label style="margin-top:10px">Correo remitente (el «De:» de los reportes)<input name="correo_remitente" type="email" value="<?= h($v['correo_remitente'] ?? '') ?>" placeholder="reportes@sudominio.com"></label>
    <div id="m_mail" class="small muted" style="margin-top:8px">Usa el correo interno del hosting, sin claves. Use un remitente de su propio dominio para no caer en spam.</div>
    <div id="ayuda" class="small" style="margin:8px 0"></div>
    <p class="small muted">Use una cuenta de correo de su empresa. En cPanel: <b>Cuentas de correo electrónico → Conectar dispositivos</b>; en Google Workspace, Microsoft 365 u otro proveedor, en su panel de correo. Allí se muestra estos datos.</p>
    <div class="chips" id="m_smtp1">
      <button type="button" data-pre-h="mail.<?= h(preg_replace('/^www\./', '', $_SERVER['HTTP_HOST'] ?? 'sudominio.com')) ?>" data-pre-p="465" data-pre-s="ssl" data-pre-k="cpanel">Correo de cPanel</button>
      <button type="button" data-pre-h="smtp.gmail.com" data-pre-p="465" data-pre-s="ssl" data-pre-k="gmail">Gmail / Google Workspace</button>
      <button type="button" data-pre-h="smtp.office365.com" data-pre-p="587" data-pre-s="tls" data-pre-k="ms">Outlook / Microsoft 365</button>
      <button type="button" data-pre-h="smtp.mail.yahoo.com" data-pre-p="465" data-pre-s="ssl" data-pre-k="yahoo">Yahoo</button>
      <button type="button" data-pre-h="smtp.zoho.com" data-pre-p="465" data-pre-s="ssl" data-pre-k="zoho">Zoho</button>
      <button type="button" data-pre-h="localhost" data-pre-p="25" data-pre-s="ninguna" data-pre-k="local">Puertos bloqueados: servidor local</button>
      <button type="button" data-pre-h="smtp-relay.brevo.com" data-pre-p="2525" data-pre-s="tls" data-pre-k="b2525">Brevo SMTP puerto 2525</button>
    </div>
    <div class="g2" style="margin-top:10px" id="m_smtp2">
      <label>Servidor SMTP<input id="sh" name="smtp_host" value="<?= h($v['smtp_host'] ?? '') ?>"></label>
      <label>Puerto<input id="sp" name="smtp_puerto" value="<?= h($v['smtp_puerto']) ?>"></label>
      <label>Seguridad<select id="ss" name="smtp_seguridad"><option value="ssl">SSL</option><option value="tls">STARTTLS</option><option value="ninguna">Ninguna</option></select></label>
      <label>Correo (usuario)<input name="smtp_usuario" type="email" value="<?= h($v['smtp_usuario'] ?? '') ?>" placeholder="reportes@sudominio.com"></label>
      <label>Clave del correo<input name="smtp_clave" type="password"></label>
    </div>
    <p class="small muted">Gmail y Microsoft piden una <b>contraseña de aplicación</b> (se crea en la seguridad de la cuenta).</p>
  </details>
  <details data-mod="captcha" data-mt="Anti-spam (reCAPTCHA)"><summary>Anti-spam: reCAPTCHA de Google (puede hacerlo después)</summary>
    <ol class="small muted"><li>Entre a <b>google.com/recaptcha/admin</b> y pulse «+» para crear un sitio.</li><li>Etiqueta: <b>custodiapp</b>. Tipo: <b>Desafío (v2)</b> → <b>Casilla «No soy un robot»</b>.</li><li>Dominio: <b><?= h(preg_replace('/^www\./', '', $_SERVER['HTTP_HOST'] ?? 'sudominio.com')) ?></b>. Envíe y copie las dos claves.</li></ol>
    <div class="g2" style="margin-top:10px">
      <label>reCAPTCHA · clave del sitio<input name="recaptcha_sitio" value="<?= h($v['recaptcha_sitio'] ?? '') ?>"></label>
      <label>reCAPTCHA · clave secreta<input name="recaptcha_secreto" type="password"></label>
    </div>
    <p class="small muted">Si luego necesita cambiarlas, está en el sistema: Más → Integraciones y sistema. Si el captcha falla, el ingreso no se bloquea.</p>
  </details>
  <details data-mod="telegram" data-probar="probar_telegram" data-pl="Probar con mi Telegram" data-mt="Telegram"><summary>Bot de avisos de Telegram (token; puede hacerlo después)</summary>
    <ol class="small muted"><li>En Telegram hable con <b>@BotFather</b>, envíe <b>/newbot</b> y siga los pasos.</li><li>Copie el <b>token</b> (123456789:AA…) y péguelo aquí.</li><li>Para probar: abra el bot desde su Telegram personal y toque <b>Iniciar</b>.</li></ol>
    <div class="g2" style="margin-top:10px">
      <label>Token del bot (de @BotFather)<input name="telegram_token" type="password" placeholder="123456:ABC…"></label>
      <label>Su Telegram personal (verificación y avisos, opcional)<input name="admin_tg" value="<?= h($v['admin_tg'] ?? '') ?>" placeholder="@usuario o número de chat"></label>
    </div>
  </details>
  <details data-mod="sms" data-probar="probar_sms" data-pl="Enviar SMS de prueba" data-mt="SMS automáticos"><summary>SMS automáticos (opcional · puede omitirlo)</summary>
    <p class="small muted">Sirve para enviar avisos por mensaje de texto. Se puede completar después en <b>Más → Integraciones y sistema → SMS automáticos</b>. Elija el proveedor y el formulario se ajusta a lo que ese servicio necesita.</p>
    <div class="g2">
      <label class="full">Proveedor<select name="sms_prov" id="sms_prov"><?php foreach (['android' => 'SMS Gateway for Android (celular, sin costo por mensaje)', 'traccar' => 'Traccar SMS Gateway (celular)', 'textbee' => 'TextBee (celular + API)', 'twilio' => 'Twilio (servicio con costo)', 'http' => 'Pasarela HTTP (otro proveedor)'] as $k => $l): ?><option value="<?= $k ?>"<?= ($v['sms_prov'] ?? '') === $k ? ' selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select></label>
      <div class="note full" id="sms_ayuda" style="background:#f7f9fb;border:1px solid var(--line);border-radius:10px;padding:10px 12px;font-size:13px;color:var(--muted)"></div>
      <label data-sf="url">URL de la pasarela<input name="sms_url" value="<?= h($v['sms_url'] ?? '') ?>" placeholder="https://…"></label>
      <label data-sf="usuario">Usuario, ID de dispositivo o SID<input name="sms_usuario" value="<?= h($v['sms_usuario'] ?? '') ?>"></label>
      <label data-sf="clave">Clave o token<input name="sms_clave" type="password" autocomplete="off"></label>
      <label data-sf="desde">Número remitente<input name="sms_desde" value="<?= h($v['sms_desde'] ?? '') ?>" placeholder="+1…"></label>
    </div>
    <details class="sub"><summary>Límites de envío y avisos</summary>
      <div class="g2" style="margin-top:8px">
        <label>Máximo por hora<input name="sms_hora" type="number" min="1" max="500" value="<?= h($v['sms_hora'] ?? '30') ?>"></label>
        <label>Máximo por día<input name="sms_dia" type="number" min="1" max="5000" value="<?= h($v['sms_dia'] ?? '150') ?>"></label>
        <label>Espera mínima entre mensajes (seg)<input name="sms_min" type="number" min="1" max="300" value="<?= h($v['sms_min'] ?? '10') ?>"></label>
        <label>Espera máxima (seg)<input name="sms_max" type="number" min="1" max="600" value="<?= h($v['sms_max'] ?? '20') ?>"></label>
        <label class="opt full" style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="sms_ev_inicio" value="1" <?= !isset($v['sms_prov']) || !empty($v['sms_ev_inicio']) ? 'checked' : '' ?>> Avisar el inicio del servicio</label>
        <label class="opt full" style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="sms_ev_entrega" value="1" <?= !isset($v['sms_prov']) || !empty($v['sms_ev_entrega']) ? 'checked' : '' ?>> Avisar la entrega</label>
      </div>
    </details>
    <p class="small muted">Si deja estos campos vacíos, el SMS queda apagado y lo configura después.</p>
  </details>
  <details data-mod="whatsapp" data-probar="probar_wa" data-pl="Probar conexión con Meta" data-mt="WhatsApp API"><summary>WhatsApp API (opcional · puede omitirlo)</summary>
    <p class="small muted">Necesita una cuenta de <b>WhatsApp Business en Meta</b> (business.facebook.com), el número verificado, el token permanente y las plantillas aprobadas. También se completa después en <b>Más → Integraciones y sistema → WhatsApp API</b>. Si no lo tiene a la mano, omítalo: el sistema funciona con correo y Telegram.</p>
    <div class="g2">
      <label>ID del número de teléfono (Phone number ID)<input name="wa_phone" value="<?= h($v['wa_phone'] ?? '') ?>" inputmode="numeric"></label>
      <label>Token de acceso permanente<input name="wa_token" type="password" autocomplete="off"></label>
    </div>
    <p class="small" style="margin:12px 0 6px"><b>Plantillas de mensaje</b> <span class="muted">(el nombre debe ser igual al aprobado por Meta; parámetros: {{1}} cliente, {{2}} guía, {{3}} ruta)</span></p>
    <div class="plgrid">
      <div class="plrow"><label class="opt" style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="wa_pl_inicio" value="1" <?= isset($v['wa_phone']) ? (!empty($v['wa_pl_inicio']) ? 'checked' : '') : 'checked' ?>> <b>Inicio del servicio</b></label>
        <label>Nombre de la plantilla<input name="wa_pn_inicio" value="<?= h($v['wa_pn_inicio'] ?? 'inicio_servicio') ?>" autocapitalize="off"></label>
        <label>Idioma<select name="wa_pi_inicio"><?php foreach (['es' => 'Español (es)', 'en' => 'English (en)', 'pt_BR' => 'Português (pt_BR)'] as $kk => $ll): ?><option value="<?= $kk ?>"<?= ($v['wa_pi_inicio'] ?? 'es') === $kk ? ' selected' : '' ?>><?= h($ll) ?></option><?php endforeach; ?></select></label></div>
      <div class="plrow"><label class="opt" style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="wa_pl_entrega" value="1" <?= isset($v['wa_phone']) ? (!empty($v['wa_pl_entrega']) ? 'checked' : '') : 'checked' ?>> <b>Entrega del servicio</b></label>
        <label>Nombre de la plantilla<input name="wa_pn_entrega" value="<?= h($v['wa_pn_entrega'] ?? 'entrega_servicio') ?>" autocapitalize="off"></label>
        <label>Idioma<select name="wa_pi_entrega"><?php foreach (['es' => 'Español (es)', 'en' => 'English (en)', 'pt_BR' => 'Português (pt_BR)'] as $kk => $ll): ?><option value="<?= $kk ?>"<?= ($v['wa_pi_entrega'] ?? 'es') === $kk ? ' selected' : '' ?>><?= h($ll) ?></option><?php endforeach; ?></select></label></div>
      <div class="plrow"><label class="opt" style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="wa_pl_reenvio" value="1" <?= isset($v['wa_phone']) ? (!empty($v['wa_pl_reenvio']) ? 'checked' : '') : '' ?>> <b>Reenvío de reportes</b></label>
        <label>Nombre de la plantilla<input name="wa_pn_reenvio" value="<?= h($v['wa_pn_reenvio'] ?? 'reporte_servicio') ?>" autocapitalize="off"></label>
        <label>Idioma<select name="wa_pi_reenvio"><?php foreach (['es' => 'Español (es)', 'en' => 'English (en)', 'pt_BR' => 'Português (pt_BR)'] as $kk => $ll): ?><option value="<?= $kk ?>"<?= ($v['wa_pi_reenvio'] ?? 'es') === $kk ? ' selected' : '' ?>><?= h($ll) ?></option><?php endforeach; ?></select></label></div>
      <div class="plrow"><label class="opt" style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="wa_pl_codigo" value="1" <?= isset($v['wa_phone']) ? (!empty($v['wa_pl_codigo']) ? 'checked' : '') : '' ?>> <b>Código de acceso</b></label>
        <label>Nombre de la plantilla<input name="wa_pn_codigo" value="<?= h($v['wa_pn_codigo'] ?? 'codigo_acceso') ?>" autocapitalize="off"></label>
        <label>Idioma<select name="wa_pi_codigo"><?php foreach (['es' => 'Español (es)', 'en' => 'English (en)', 'pt_BR' => 'Português (pt_BR)'] as $kk => $ll): ?><option value="<?= $kk ?>"<?= ($v['wa_pi_codigo'] ?? 'es') === $kk ? ' selected' : '' ?>><?= h($ll) ?></option><?php endforeach; ?></select></label></div>
    </div>
  </details>
  <details data-mod="gps" data-probar="probar_gps" data-pl="Comprobar datos" data-mt="Primer equipo GPS"><summary>Primer equipo GPS (opcional · puede omitirlo)</summary>
    <div class="g2">
      <label>Nombre del equipo<input name="gps_nombre" value="<?= h($v['gps_nombre'] ?? '') ?>" placeholder="Ej. Camión 01"></label>
      <label>IMEI o identificador<input name="gps_imei" value="<?= h($v['gps_imei'] ?? '') ?>" placeholder="El que muestra la app o el equipo"></label>
      <label>Tipo de equipo<select name="gps_prot" id="gps_prot"><?php foreach (['owntracks' => 'OwnTracks (celular Android / iPhone)', 'traccar-client' => 'Traccar Client (celular Android / iPhone)', 'gpslogger' => 'GPSLogger (Android)', 'traccar-servidor' => 'Servidor Traccar (reenvío)', 'teltonika' => 'Rastreador Teltonika (FMB/FMC)', 'concox' => 'Rastreador Concox / GT06', 'externa' => 'GPS de otra plataforma', 'webhook' => 'Webhook genérico'] as $k => $l): ?><option value="<?= $k ?>"<?= ($v['gps_prot'] ?? '') === $k ? ' selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select></label>
      <label>Placa asignada (opcional)<input name="gps_placa" value="<?= h($v['gps_placa'] ?? '') ?>" placeholder="ABC123"></label>
    </div>
    <div class="note" id="gps_ayuda" style="background:#f7f9fb;border:1px solid var(--line);border-radius:10px;padding:10px 12px;font-size:13px;color:var(--muted);margin-top:8px"></div>
    <p class="small muted">Al instalar se genera la clave del equipo y se muestra una sola vez en la pantalla final. Déjelo vacío para registrarlo después. Más detalles en <b>Más → Integraciones y sistema → Equipos GPS</b>. Opciones: la app <b>OwnTracks</b> o <b>Traccar Client</b> en el teléfono del custodio (gratis), un rastreador con webhook, o la plataforma externa que ya use. Necesita: el nombre del equipo, su IMEI o identificador y a quién se asigna (custodio, chofer o placa).</p>
  </details>
  <?php endif; ?>
  <label style="display:flex;gap:8px;align-items:center;flex-direction:row"><input type="checkbox" name="ejemplos" value="1" checked style="width:auto"> Cargar datos de ejemplo (Empresa Ejemplo, Chofer Ejemplo, Custodio Ejemplo, una ruta, 4 servicios: en ruta, con alcabala, programado sin custodio y entregado; 2 reportes del custodio por aprobar y un chat). Puede borrarlos luego desde el menú.</label>
  <button class="btn"<?= $bq ? ' disabled' : '' ?>>Instalar</button>
</form>
<script nonce="<?= $NONCE ?>" src="rcc-qr.js"></script>
<script nonce="<?= $NONCE ?>">(function(){var F=document.querySelector('form.card[autocomplete="off"]');if(!F)return;function up(){var sec=document.getElementById('tp_sec').value,u=(F.elements['admin_usuario'].value||'admin').trim(),e=(F.elements['empresa']?F.elements['empresa'].value:'')||'Custodiapp',uri='otpauth://totp/'+encodeURIComponent(e+':'+u)+'?secret='+sec+'&issuer='+encodeURIComponent(e)+'&digits=6&period=30';try{document.getElementById('tp_qr').innerHTML=qrSvg(uri,156)}catch(x){}document.getElementById('tp_ab').href=uri}up();F.elements['admin_usuario'].addEventListener('input',up);if(F.elements['empresa'])F.elements['empresa'].addEventListener('input',up)})()</script>
<script nonce="<?= $NONCE ?>">(function(){var F=document.querySelector('form.card[autocomplete="off"]'),b=document.getElementById('pk_btn');if(!F||!b)return;var est=document.getElementById('pk_est');
function u8(s){s=s.replace(/-/g,'+').replace(/_/g,'/');while(s.length%4)s+='=';var x=atob(s),a=new Uint8Array(x.length);for(var i=0;i<x.length;i++)a[i]=x.charCodeAt(i);return a}
function b64(buf){var a=new Uint8Array(buf),s='';for(var i=0;i<a.length;i++)s+=String.fromCharCode(a[i]);return btoa(s).replace(/\+/g,'-').replace(/\//g,'_').replace(/=+$/,'')}
if(!window.PublicKeyCredential||!navigator.credentials){b.disabled=true;est.textContent='Este navegador no admite passkeys: use la app de códigos o regístrela al primer ingreso.';return}
b.addEventListener('click',function(){var us=(F.elements['admin_usuario'].value||'').trim().toLowerCase();if(!us){est.textContent='Escriba antes el usuario de acceso.';return}
var nm=(F.elements['admin_nombre'].value||us),em=(F.elements['empresa']?F.elements['empresa'].value:'')||'Custodiapp';est.textContent='Siga las instrucciones del navegador…';
navigator.credentials.create({publicKey:{challenge:u8(document.getElementById('pk_ch').value),rp:{name:em,id:location.hostname},user:{id:new TextEncoder().encode(us),name:us,displayName:nm},pubKeyCredParams:[{type:'public-key',alg:-7},{type:'public-key',alg:-257}],authenticatorSelection:{residentKey:'preferred',userVerification:'preferred'},attestation:'none',timeout:60000}}).then(function(c){document.getElementById('pk_cdj').value=b64(c.response.clientDataJSON);document.getElementById('pk_att').value=b64(c.response.attestationObject);est.textContent='✔ Passkey registrada. Se guardará al terminar la instalación.';est.style.color='#1f7a4d';b.textContent='🔐 Registrar otra'},function(e){est.textContent=(e&&e.name==='NotAllowedError')?'Cancelado o sin respuesta. Intente de nuevo.':'No se pudo registrar: '+(e&&e.message||e);est.style.color='#b3261e'})})})()</script>
<script nonce="<?= $NONCE ?>">
(function(){var F=document.querySelector('form.card[autocomplete="off"]');if(!F)return;var KEY='rcc_inst_v1',D={};try{D=JSON.parse(localStorage.getItem(KEY)||'{}')}catch(e){}
var SKIP={gps_clave:1,admin_clave:1,admin_clave2:1,clave_instalacion:1,sms_clave:1,wa_token:1,smtp_clave:1,api_clave:1,recaptcha_secreto:1,telegram_token:1};
function sv(){try{localStorage.setItem(KEY,JSON.stringify(D))}catch(e){}}
[].forEach.call(F.elements,function(el){var n=el.name;if(!n||SKIP[n]||el.type==='submit'||el.type==='checkbox')return;if(D.f&&D.f[n]!=null&&el.value===''||(D.f&&D.f[n]!=null&&el.tagName==='SELECT'))el.value=D.f[n]});
D.f=D.f||{};D.m=D.m||{};
var GEO=<?= (string) @file_get_contents(__DIR__ . '/lib/geo.json') ?: '{}' ?>;(function(){var ps=F.elements['pais'],es=F.elements['emp_estado'],ci=F.elements['emp_ciudad'],dl=document.getElementById('dl_ciudades');if(!ps||!es||!ci)return;function est(){var L=GEO[ps.value]||[],seen={},h='<option value="">—</option>';L.forEach(function(r){if(!seen[r[1]]){seen[r[1]]=1;h+='<option>'+r[1].replace(/</g,'&lt;')+'</option>'}});es.innerHTML=h;var w=es.getAttribute('data-v');if(w){es.value=w;es.removeAttribute('data-v')}cds()}function cds(){var L=GEO[ps.value]||[],h='';L.forEach(function(r){if(!es.value||r[1]===es.value)h+='<option value="'+r[0].replace(/"/g,'&quot;')+'">'});dl.innerHTML=h}ps.addEventListener('change',est);es.addEventListener('change',function(){cds();var L=GEO[ps.value]||[];for(var i=0;i<L.length;i++)if(L[i][1]===es.value){if(!ci.value)ci.value=L[i][0];break}});est()})();
var PC=<?= json_encode(array_map(fn($x) => $x[0], $PAISES), JSON_UNESCAPED_UNICODE) ?>;var ps=F.elements['pais'];if(ps)ps.addEventListener('change',function(){['emp_tel_cc','emp_wa_cc','admin_tel_cc'].forEach(function(n){var el=F.elements[n];if(el&&PC[ps.value]){el.value=PC[ps.value];D.f[n]=el.value}});sv()});
F.addEventListener('input',function(e){var n=e.target.name;if(n&&!SKIP[n]&&e.target.type!=='checkbox'){D.f[n]=e.target.value;sv()}});F.addEventListener('change',function(e){var n=e.target.name;if(n&&!SKIP[n]&&e.target.type!=='checkbox'){D.f[n]=e.target.value;sv()}});
function lock(m,on){[].forEach.call(m.querySelectorAll('input,select'),function(el){if(el.type==='button')return;el.readOnly=on;el.style.pointerEvents=on?'none':'';el.style.opacity=on?'.75':''});m.classList.toggle('saved',on)}
[].forEach.call(F.querySelectorAll('[data-mod]'),function(m){var id=m.dataset.mod,bar=document.createElement('div');bar.className='modbar';
bar.innerHTML='<span class="chip" data-s>Pendiente</span><button type="button" class="mb" data-g>Guardar</button><button type="button" class="mb" data-e style="display:none">Editar</button>'+(m.dataset.probar?'<button type="button" class="mb pr" data-p>'+(m.dataset.pl||'Probar')+'</button>':'')+'<span class="small modmsg" data-m role="status"></span>';
m.appendChild(bar);var chip=bar.querySelector('[data-s]'),msg=bar.querySelector('[data-m]'),bg=bar.querySelector('[data-g]'),be=bar.querySelector('[data-e]');
function estado(t,c){chip.textContent=t;chip.className='chip '+(c||'')}
function guardado(ok){lock(m,true);bg.style.display='none';be.style.display='';estado(ok?'Guardado y comprobado':'Guardado','ok');D.m[id]=ok?2:1;sv()}
bg.onclick=function(){var bad=[].filter.call(m.querySelectorAll('input,select'),function(el){return el.required&&!el.value});if(bad.length){bad[0].focus();msg.textContent='Complete los campos obligatorios.';msg.className='small modmsg bad';return}msg.textContent='';msg.className='small modmsg';guardado(false)};
be.onclick=function(){lock(m,false);bg.style.display='';be.style.display='none';estado('Editando','warn');D.m[id]=0;sv()};
var bp=bar.querySelector('[data-p]');if(bp)bp.onclick=function(){msg.textContent='Probando…';msg.className='small modmsg';bp.disabled=true;var fd=new URLSearchParams();[].forEach.call(F.elements,function(el){if(!el.name||el.disabled||el.type==='file'||el.type==='submit'||el.type==='button')return;if((el.type==='checkbox'||el.type==='radio')&&!el.checked)return;fd.append(el.name,el.value)});fd.set('accion',m.dataset.probar);
var go=function(){return fetch('instalar.php',{method:'POST',body:fd,credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'}})};go().catch(function(){return new Promise(function(ok){setTimeout(ok,1200)}).then(go)}).then(function(r){return r.text().then(function(t){try{return JSON.parse(t)}catch(e){return{ok:false,msg:'El servidor respondió algo inesperado ('+r.status+'): '+t.replace(/<[^>]*>/g,' ').replace(/\s+/g,' ').trim().slice(0,160)}}})}).then(function(j){var _t=window.rccTr?window.rccTr(j.msg):null;var _ll=j.ok&&j.cliente&&window.instLlenar?window.instLlenar(j.cliente):0;msg.textContent=(j.ok?'✓ ':'✕ ')+(_t||j.msg)+(_ll?' '+(window.rccTr?window.rccTr('Se llenaron los datos de la empresa.'):'Se llenaron los datos de la empresa.'):'');msg.className='small modmsg '+(j.ok?'ok':'bad');bp.disabled=false;if(j.ok)guardado(true);else estado('Falló la prueba','bad')}).catch(function(){msg.textContent='✕ No se pudo hacer la prueba: el servidor no respondió (cortó la conexión o tardó demasiado). Si su hosting bloquea las conexiones salientes, omita este módulo y configúrelo después en el sistema.';msg.className='small modmsg bad';bp.disabled=false})};
if(D.m[id]===1||D.m[id]===2){guardado(D.m[id]===2)}});
/* 1.8.9: la app de códigos se comprueba sola al escribir los 6 dígitos y al tocar «Guardar» del bloque Coordinador; si está bien, queda guardada (no hay que esperar a llenar todo el formulario) */
(function(){var m=F.querySelector('[data-mod=admin]'),tc=F.elements['totp_cod'];if(!m||!tc)return;var pr=function(){var b=m.querySelector('[data-p]');if(b&&!b.disabled)b.click()};
  tc.addEventListener('input',function(){var v=tc.value.replace(/\D/g,'');if(v.length===6)pr()});
  var g=m.querySelector('[data-g]');if(g)g.addEventListener('click',function(e){if(tc.value.replace(/\D/g,'').length===6){e.stopImmediatePropagation();pr()}},true)})();
/* 1.6.56: la licencia va primero y, al comprobarla, llena los campos vacíos con los datos del panel de licencias */
(function(){var L=F.querySelector('[data-mod=licencia]'),E=F.querySelector('[data-mod=empresa]');if(L&&E&&E.parentNode===L.parentNode)E.parentNode.insertBefore(L,E)})();
window.instLlenar=function(c){if(!c)return;var n=0,put=function(nm,v){var el=F.elements[nm];if(!el||!v||el.value)return;el.value=v;el.dispatchEvent(new Event('input',{bubbles:true}));n++};
  put('empresa',c.nombre);put('admin_nombre',c.contacto);put('admin_correo',c.correo);put('emp_correo',c.correo);
  var tel=String(c.telefono||'').replace(/[^\d]/g,'');var tn=F.elements['admin_tel_num'],tc=F.elements['admin_tel_cc'];if(tel&&tn&&!tn.value){var cc='';
    if(/^\s*(\+|00)/.test(String(c.telefono))&&tc){[].forEach.call(tc.options,function(o){if(tel.indexOf(o.value)===0&&o.value.length>cc.length&&tel.length>o.value.length+6)cc=o.value});
      if(cc){tc.value=cc;var pn=(tc.options[tc.selectedIndex]||{}).title,ps=F.elements['pais'];if(pn&&ps&&[].some.call(ps.options,function(o){return o.text===pn})){ps.value=pn;ps.dispatchEvent(new Event('change',{bubbles:true}))}[].forEach.call(F.querySelectorAll('select[name$="_cc"]'),function(s){if(s!==tc&&!((F.elements[s.name.replace(/_cc$/,'_num')]||{}).value))s.value=cc})}}
    else if(tc&&tel.indexOf(String(tc.value))===0&&tel.length>String(tc.value).length+6)cc=String(tc.value);
    if(cc)tel=tel.slice(cc.length);tn.value=tel;n++}
  return n};
F.addEventListener('submit',function(){/* al instalar se limpia el borrador */try{localStorage.removeItem(KEY)}catch(e){}});
})();
</script>
<script nonce="<?= $NONCE ?>">
/* Módulos en acordeón: se llena uno, se guarda y se abre el siguiente */
(function(){var F=document.querySelector('form.card[enctype]');if(!F)return;
var CH='<svg class="acc-c" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6"/></svg>';
var M=[].slice.call(F.querySelectorAll(':scope>[data-mod]'));
function cab(m){return m.tagName==='DETAILS'?m.querySelector(':scope>summary'):m.querySelector(':scope>legend')}
function abierto(m){return m.tagName==='DETAILS'?m.open:!m.classList.contains('cerrado')}
function abrir(m,on){if(m.tagName==='DETAILS')m.open=on;else m.classList.toggle('cerrado',!on)}
function guardado(m){var c=m.querySelector('.modbar [data-s]');return !!c&&/^Guardado/.test(c.textContent)}
M.forEach(function(m,i){var h=cab(m);if(!h)return;var t=h.textContent.trim();h.innerHTML='<span class="acc-n">'+(i+1)+'</span><span class="acc-t"><b></b></span><span class="acc-s">Pendiente</span>'+CH;var mt=m.dataset.mt||t,tb=h.querySelector('.acc-t b');if(m.tagName==='DETAILS'&&mt!==t){tb.textContent=mt;var pm=t.match(/\(([^)]*)\)/);if(pm){var sm=document.createElement('small');sm.textContent=pm[1].charAt(0).toUpperCase()+pm[1].slice(1);h.querySelector('.acc-t').appendChild(sm)}}else tb.textContent=t;
 if(m.tagName!=='DETAILS')h.addEventListener('click',function(){abrir(m,!abierto(m))});
 var bar=m.querySelector('.modbar');
 if(bar){var nx=document.createElement('div');nx.className='acc-sig';nx.hidden=true;nx.innerHTML='<button type="button" class="mb pr">Continuar ›</button>';nx.firstChild.onclick=function(){sig(m)};bar.parentNode.insertBefore(nx,bar.nextSibling);m._nx=nx}
});
function estado(m){var h=cab(m),ok=guardado(m);if(!h)return;var s=h.querySelector('.acc-s');if(s)s.textContent=ok?'Listo':(m.dataset.mod==='empresa'||m.dataset.mod==='admin'||m.dataset.mod==='licencia'||m.dataset.mod==='correo'?'Pendiente':'Opcional');h.classList.toggle('acc-ok',ok);m.classList.toggle('acc-ok',ok);if(m._nx)m._nx.hidden=!ok}
function sig(m){var k=M.indexOf(m),n=null;for(var j=k+1;j<M.length;j++){if(!guardado(M[j])){n=M[j];break}}abrir(m,false);if(n){abrir(n,true);setTimeout(function(){n.scrollIntoView({behavior:'smooth',block:'start'})},60)}}
M.forEach(function(m){var c=m.querySelector('.modbar [data-s]');if(!c)return;var prev=guardado(m);new MutationObserver(function(){var ok=guardado(m);estado(m);if(ok&&!prev)sig(m);prev=ok}).observe(c,{childList:true,characterData:true,subtree:true})});
M.forEach(estado);
F.addEventListener('invalid',function(e){var m=e.target.closest&&e.target.closest('[data-mod]');if(m&&!abierto(m))abrir(m,true)},true);
var primero=M.filter(function(m){return !guardado(m)})[0];M.forEach(function(m){abrir(m,m===primero)});
/* Logo: botón con vista previa y arrastrar y soltar */
var inp=F.querySelector('input[name="emp_logo"]');if(inp){var lb=inp.closest('label');if(lb){var w=document.createElement('div');w.className='logoup';
 w.innerHTML='<span class="lt">Logo de la empresa <span style="font-weight:400;color:#5b6876">(opcional)</span></span><div class="logobox" tabindex="0" role="button" aria-label="Subir logo de la empresa"><div class="logoprev"><svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="9" cy="9" r="1.6"/><path d="M21 15l-5-5L5 21"/></svg></div><div class="logotx"><b>Arrastre su logo aquí o búsquelo</b><span>PNG, JPG o WebP · hasta 3 MB</span></div><button type="button" class="logobtn">Subir logo</button></div>';
 lb.parentNode.insertBefore(w,lb);w.appendChild(inp);lb.remove();
 var box=w.querySelector('.logobox'),prev=w.querySelector('.logoprev'),tx=w.querySelector('.logotx'),bt=w.querySelector('.logobtn'),ic=prev.innerHTML;
 function mostrar(){var f=inp.files&&inp.files[0];if(!f){prev.innerHTML=ic;tx.innerHTML='<b>Arrastre su logo aquí o búsquelo</b><span>PNG, JPG o WebP · hasta 3 MB</span>';bt.textContent='Subir logo';var q=w.querySelector('.logoq');if(q)q.remove();return}
  if(f.size>3*1024*1024){inp.value='';tx.innerHTML='<b style="color:#b3261e">El logo pesa más de 3 MB</b><span>Elija una imagen más liviana</span>';return}
  var u=URL.createObjectURL(f);prev.innerHTML='<img alt="Logo" src="'+u+'">';tx.innerHTML='<b></b><span></span>';tx.firstChild.textContent=f.name;tx.lastChild.textContent=Math.round(f.size/1024)+' KB · listo para subir';bt.textContent='Cambiar';
  if(!w.querySelector('.logoq')){var q=document.createElement('button');q.type='button';q.className='logoq';q.textContent='Quitar';q.onclick=function(e){e.stopPropagation();inp.value='';mostrar()};box.appendChild(q)}}
 box.addEventListener('click',function(e){if(e.target.classList.contains('logoq'))return;inp.click()});box.addEventListener('keydown',function(e){if(e.key==='Enter'||e.key===' '){e.preventDefault();inp.click()}});
 inp.addEventListener('change',mostrar);
 ['dragenter','dragover'].forEach(function(ev){box.addEventListener(ev,function(e){e.preventDefault();box.classList.add('drag')})});['dragleave','drop'].forEach(function(ev){box.addEventListener(ev,function(e){e.preventDefault();box.classList.remove('drag')})});
 box.addEventListener('drop',function(e){var f=e.dataTransfer&&e.dataTransfer.files&&e.dataTransfer.files[0];if(f&&/^image\/(png|jpeg|webp)$/.test(f.type)){var dt=new DataTransfer();dt.items.add(f);inp.files=dt.files;mostrar()}})}}
})();
</script>
<script nonce="<?= $NONCE ?>">
(function(){
var SP={android:{url:['URL de la pasarela','https://api.sms-gate.app/3rdparty/v1/message  ·  o http://IP-del-celular:8080'],usuario:['Usuario de la app',''],clave:['Contraseña de la app',''],desde:null,h:'<b>SMS Gateway for Android:</b> instale la app «SMS Gateway» en un celular Android con chip, actívela y copie el usuario y la contraseña que muestra. Para uso en la nube deje la URL por defecto; en red local escriba la IP del celular.'},
traccar:{url:['URL del celular (http://IP:puerto)','http://192.168.1.50:8082'],usuario:null,clave:['Token de autorización',''],desde:null,h:'<b>Traccar SMS Gateway:</b> instale la app en un celular Android, copie la URL local y el token que muestra y péguelos aquí.'},
textbee:{url:['URL de la API (opcional)','https://api.textbee.dev'],usuario:['ID del dispositivo',''],clave:['API key',''],desde:null,h:'<b>TextBee:</b> cree una cuenta en textbee.dev, registre su celular y copie el ID del dispositivo y la API key.'},
twilio:{url:null,usuario:['Account SID','AC…'],clave:['Auth Token',''],desde:['Número remitente de Twilio','+1…'],h:'<b>Twilio:</b> en console.twilio.com copie Account SID y Auth Token, y compre o verifique un número remitente (formato +indicativo…).'},
http:{url:['URL de la pasarela','https://…'],usuario:['Usuario (opcional)',''],clave:['Clave o token',''],desde:['Remitente (opcional)',''],h:'<b>Pasarela HTTP:</b> escriba la URL de su proveedor y las credenciales que le entregó. Se envía el número y el texto del mensaje.'}};
var ps=document.getElementById('sms_prov');
function smsUI(){var c=SP[ps.value]||SP.android;['url','usuario','clave','desde'].forEach(function(k){var l=document.querySelector('[data-sf="'+k+'"]');if(!l)return;var d=c[k];l.style.display=d?'':'none';if(d){var t=l.firstChild;t.textContent=d[0];var i=l.querySelector('input');i.placeholder=d[1]||''}});document.getElementById('sms_ayuda').innerHTML=c.h}
if(ps){ps.addEventListener('change',smsUI);smsUI()}
var GP={owntracks:'<b>OwnTracks:</b> instale la app en el celular del custodio o chofer; en Preferencias → Conexión elija modo HTTP y pegue la URL y la clave que se muestran al terminar la instalación. Se reporta por movimiento.',
'traccar-client':'<b>Traccar Client:</b> instale la app, escriba el identificador del equipo y la URL del servidor que se mostrarán al terminar la instalación. Intervalo recomendado: 1 minuto.',
gpslogger:'<b>GPSLogger (Android):</b> en «Registro en URL personalizada» pegue la URL con la clave que se muestra al terminar. Intervalo recomendado: 1 a 15 min.',
'traccar-servidor':'<b>Servidor Traccar:</b> si ya usa Traccar, active el reenvío de posiciones (forward) hacia la URL del sistema que se muestra al terminar.',
teltonika:'<b>Teltonika (FMB/FMC):</b> escriba el IMEI de 15 dígitos. El rastreador envía al puerto del sistema; la configuración completa se muestra en «Equipos GPS».',
concox:'<b>Concox / GT06:</b> escriba el IMEI de 15 dígitos. Configure el servidor por SMS con la IP y puerto que se indican en «Equipos GPS».',
externa:'<b>Otra plataforma:</b> si su proveedor de GPS ya tiene plataforma propia, registre el equipo para recibir sus posiciones por webhook.',
webhook:'<b>Webhook genérico:</b> cualquier rastreador o plataforma que pueda enviar posiciones por HTTP (latitud, longitud, fecha). Se entrega la URL y la clave al terminar.'};
var gp=document.getElementById('gps_prot');function gpsUI(){var e=document.getElementById('gps_ayuda');if(e)e.innerHTML=GP[gp.value]||''}
if(gp){gp.addEventListener('change',gpsUI);gpsUI()}
})();
</script>
<script nonce="<?= $NONCE ?>">var AY={cpanel:'<b>cPanel:</b> cPanel → Cuentas de correo electrónico → cree la cuenta (ej. reportes@sudominio.com) → «Conectar dispositivos» muestra servidor y puerto. Use la clave de esa cuenta.',
gmail:'<b>Gmail / Google Workspace:</b> 1) myaccount.google.com → Seguridad → active la <b>verificación en dos pasos</b>. 2) Busque «<b>Contraseñas de aplicaciones</b>», cree una llamada «Rastreo» y copie los 16 caracteres. 3) Péguela aquí como clave (sin espacios). Su clave normal de Gmail <b>no</b> funciona.',
ms:'<b>Outlook / Microsoft 365:</b> en cuentas de empresa, el administrador debe habilitar «SMTP autenticado» para el buzón (Centro de administración → Usuarios → Correo → Administrar aplicaciones de correo). En Outlook.com personal active la verificación en dos pasos y cree una <b>contraseña de aplicación</b> en account.microsoft.com → Seguridad.',
yahoo:'<b>Yahoo:</b> login.yahoo.com → Seguridad de la cuenta → «<b>Generar contraseña de aplicación</b>». Use esa contraseña aquí.',
local:'<b>Servidor de correo del mismo hosting (puerto 25 local):</b> si su hosting bloquea las conexiones a servidores externos, y está en cPanel, use el correo del mismo hosting con servidor <b>localhost</b>, puerto <b>25</b>, sin cifrado. En Google Cloud, Amazon o un VPS use el SMTP de su proveedor de correo por el puerto 465 o 587. Funciona solo con cuentas de su propio dominio en ese hosting.',
b2525:'<b>Brevo por puerto 2525:</b> en brevo.com → SMTP y API → pestaña SMTP copie el «Inicio de sesión» (usuario) y genere una «Clave SMTP». Muchos hostings que bloquean 465/587 dejan abierto el 2525. Si también está bloqueado, elija «Servicio de envío por API».',
zoho:'<b>Zoho Mail:</b> si tiene verificación en dos pasos, cree una contraseña específica de aplicación en accounts.zoho.com → Seguridad. Para cuentas de Europa use smtp.zoho.eu.'};
function modo(){var m=document.getElementById('cmodo').value;['m_smtp1','m_smtp2'].forEach(function(i){document.getElementById(i).style.display=m==='smtp'?'':'none'});document.getElementById('m_api').style.display=m==='api'?'':'none';document.getElementById('m_mail').style.display=m==='mail'?'':'none'}
document.addEventListener('DOMContentLoaded',function(){if(document.getElementById('cmodo'))modo()});
function pre(h,p,s,k){document.getElementById('sh').value=h;document.getElementById('sp').value=p;document.getElementById('ss').value=s;document.getElementById('ayuda').innerHTML=AY[k]||''}</script>
<?php else: ?>
<div class="card">
  <h1><?= $ok ? 'Instalación terminada' : 'El sistema ya está instalado' ?></h1>
  <?php if ($ok): ?><div class="okm">Listo. Ingrese con el usuario <b><?= h(strtolower(trim($v['admin_usuario']))) ?></b> y el código de su app de autenticación (o su passkey).</div><?php if (!empty($gpsClave)): ?><div class="okm">Equipo GPS registrado. Identificador: <b><?= h($gi) ?></b> · Clave del equipo: <code><?= h($gpsClave) ?></code>. Anótela ahora: no se vuelve a mostrar. Dirección de envío: <code><?= h((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '') . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/') ) ?>/api/index.php?r=gps</code></div><?php endif; ?><?php if (($mailEst ?? '') === 'ok'): ?><div class="okm">Le enviamos un correo con sus datos de acceso y de la instalación a <b><?= h(trim($v['admin_correo'] ?? '')) ?></b> (revise también spam).</div><?php elseif (!empty($mailEst)): ?><div class="okm" style="background:#fff4e5;border-color:#e08a00"><?= h($mailEst) ?>. Anote su usuario: <b><?= h(strtolower(trim($v['admin_usuario']))) ?></b>.</div><?php endif; ?><?php endif; ?>
  <p>Abra la aplicación: <a href="./"><b>Ir a Custodiapp</b></a></p>
  <p class="muted small">Para instalarla en la computadora o en el celular, ábrala en Chrome o Edge y elija <b>Instalar aplicación</b> (ícono en la barra de direcciones o en el menú ⋮). En iPhone: Compartir → Agregar a inicio.</p>
  <p class="muted small">Este instalador quedó bloqueado. Puede borrarlo si lo desea.</p>
</div>
<?php endif; ?>
</main><script nonce="<?= $NONCE ?>">/* 1.9.19: sin atributos onclick (CSP sin unsafe-inline) */document.addEventListener("click",function(e){var b=e.target.closest&&e.target.closest("[data-pre-h]");if(b&&typeof pre==="function")pre(b.dataset.preH,+b.dataset.preP,b.dataset.preS,b.dataset.preK)});document.addEventListener("change",function(e){if(e.target&&e.target.matches&&e.target.matches("[data-onchange-modo]")&&typeof modo==="function")modo()});</script><script nonce="<?= $NONCE ?>" src="rcc-i18n.js"></script><script nonce="<?= $NONCE ?>">
/* Ojo para mostrar u ocultar contraseñas: se agrega solo a cada campo de contraseña */
(function(){var OJO='<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>',NO='<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 3l18 18M10.6 5.1A10.4 10.4 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.2 4.1M6.6 6.6C3.9 8.3 2 12 2 12s3.6 7 10 7a10 10 0 0 0 5.4-1.6M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>';
  function poner(i){if(i.dataset.ojo)return;i.dataset.ojo="1";var w=document.createElement("span");w.className="pwdw";w.style.cssText="position:relative;display:block;width:100%";i.parentNode.insertBefore(w,i);w.appendChild(i);i.style.paddingRight="44px";i.style.width="100%";i.style.boxSizing="border-box";
    var b=document.createElement("button");b.type="button";b.className="ojo";b.setAttribute("aria-label","Mostrar contraseña");b.title="Mostrar contraseña";b.innerHTML=OJO;
    b.style.cssText="position:absolute;right:4px;top:50%;transform:translateY(-50%);border:0;background:transparent;color:inherit;opacity:.65;cursor:pointer;padding:6px;line-height:0;min-height:0;box-shadow:none";
    b.addEventListener("click",function(e){e.preventDefault();e.stopPropagation();var ver=i.type==="password";i.type=ver?"text":"password";b.innerHTML=ver?NO:OJO;var t=ver?"Ocultar contraseña":"Mostrar contraseña";b.title=t;b.setAttribute("aria-label",t);i.focus()});w.appendChild(b)}
  function todos(r){[].forEach.call((r||document).querySelectorAll('input[type="password"]'),poner)}
  window.ojosClave=todos;
  if(document.readyState!=="loading")todos();else document.addEventListener("DOMContentLoaded",function(){todos()});
  try{new MutationObserver(function(){todos()}).observe(document.documentElement,{childList:true,subtree:true})}catch(e){}
})();
</script></body></html>

<?php
function sembrar_ejemplos() {
    $t = fn($h) => gmdate('c', time() - (int) ($h * 3600)); $T = gmdate('c');
    $cat = doc_get('catalogo/general') ?: [];
    $cat['clientes'] = array_merge($cat['clientes'] ?? [], [['nombre' => 'Empresa Ejemplo C.A.', 'rif' => 'J-00000000-0', 'contacto' => 'Contacto Ejemplo', 'tel' => '0212-0000000', 'correo' => 'cliente@ejemplo.com', 'ciudad' => 'Caracas', 'ejemplo' => true]]);
    $cat['rutas'] = array_merge($cat['rutas'] ?? [], [['origen' => 'Caracas (Distrito Capital)', 'destino' => 'Valencia (Carabobo)', 'km' => '170', 'horas' => '3.5', 'ejemplo' => true]]);
    doc_put('catalogo/general', $cat, 'instalador');
    doc_put('conductores/ejemplo-conductor', ['nombre' => 'Chofer Ejemplo', 'cedula' => 'V-00000001', 'tel' => '0414-0000001', 'licencia' => 'L-0001', 'placa' => 'AB000CD', 'empresa' => 'Transporte Ejemplo', 'activo' => true, 'ejemplo' => true, 'creado' => $T, 'actualizado' => $T], 'instalador');
    foreach ([['ejemplo-camion-1', 'AB000CD', 'Camión Ejemplo', 'Cava refrigerada'], ['ejemplo-camion-2', 'XY000ZT', 'Camión Ejemplo', 'Furgón'], ['ejemplo-camion-3', 'EJ333AA', 'Camión Ejemplo', 'Plataforma']] as $cx)
        doc_put('camiones/' . $cx[0], ['placa' => $cx[1], 'marca' => $cx[2], 'modelo' => '2020', 'tipo' => $cx[3], 'color' => 'Blanco', 'empresa' => 'Transporte Ejemplo', 'activo' => true, 'ejemplo' => true, 'creado' => $T, 'actualizado' => $T], 'instalador');
    doc_put('escoltas/ejemplo-escolta', ['nombre' => 'Custodio Ejemplo', 'cedula' => 'V-00000002', 'tel' => '0424-0000002', 'vehiculo' => 'MOT00A', 'empresa' => 'Seguridad Ejemplo', 'activo' => true, 'ejemplo' => true, 'creado' => $T, 'actualizado' => $T], 'instalador');
    $base = ['cliente' => 'Empresa Ejemplo C.A.', 'carga' => 'Mercancía de ejemplo', 'marca' => 'Camión Ejemplo', 'frecuencia' => 30,
      'conductor' => ['nombre' => 'Chofer Ejemplo', 'cedula' => 'V-00000001', 'tel' => '0414-0000001', 'conId' => 'ejemplo-conductor'],
      'escolta' => ['nombre' => 'Custodio Ejemplo', 'cedula' => 'V-00000002', 'tel' => '0424-0000002', 'vehiculo' => 'MOT00A', 'escId' => 'ejemplo-escolta'],
      'correos' => [['correo' => 'cliente@ejemplo.com', 'nombre' => 'Contacto Ejemplo', 'telegram' => '', 'activo' => false]], 'ejemplo' => true, 'creadoNombre' => 'Datos de ejemplo'];
    doc_put('servicios/ejemplo-1', $base + ['numero' => 'EJEMPLO-01', 'origen' => 'Caracas (Distrito Capital)', 'destino' => 'Valencia (Carabobo)', 'placa' => 'AB000CD', 'precintos' => ['EJ-0001', 'EJ-0002'], 'precintosN' => ['EJ-0001', 'EJ-0002'], 'estado' => 'detenido', 'ubicacion' => 'Peaje de ejemplo', 'ultimoNivel' => 'prec', 'ultimaNovedad' => 'Control de autoridades (alcabala)', 'inicioRuta' => $t(2), 'actualizado' => $t(0.4), 'creado' => $t(3)], 'instalador');
    foreach ([['r1', 2, 'Patio de carga de ejemplo', 'ruta', 'Inicio de ruta'], ['r2', 1.2, 'Autopista de ejemplo km 40', 'ruta', 'Sin novedad'], ['r3', 0.4, 'Peaje de ejemplo', 'detenido', 'Control de autoridades (alcabala)']] as $x)
        doc_put('servicios/ejemplo-1/reportes/' . $x[0], ['t' => $t($x[1]), 'ubicacion' => $x[2], 'estado' => $x[3], 'novedadTipo' => $x[4], 'novedad' => '', 'porNombre' => 'Operador Ejemplo', 'ejemplo' => true], 'instalador');
    doc_put('servicios/ejemplo-2', $base + ['numero' => 'EJEMPLO-02', 'origen' => 'Maracaibo (Zulia)', 'destino' => 'Barquisimeto (Lara)', 'placa' => 'XY000ZT', 'precintos' => ['EJ-0003'], 'precintosN' => ['EJ-0003'], 'estado' => 'entregado', 'ubicacion' => 'Almacén del cliente de ejemplo', 'ultimoNivel' => 'ok', 'inicioRuta' => $t(30), 'entregadoEn' => $t(24), 'actualizado' => $t(24), 'creado' => $t(31)], 'instalador');
    foreach ([['r1', 30, 'Maracaibo, centro de carga', 'ruta', 'Inicio de ruta'], ['r2', 27, 'Carretera Lara-Zulia km 120', 'novedad', 'Pinchazo o daño de llanta'], ['r3', 24, 'Almacén del cliente de ejemplo', 'entregado', 'Llegada a destino']] as $x)
        doc_put('servicios/ejemplo-2/reportes/' . $x[0], ['t' => $t($x[1]), 'ubicacion' => $x[2], 'estado' => $x[3], 'novedadTipo' => $x[4], 'novedad' => '', 'porNombre' => 'Operador Ejemplo', 'ejemplo' => true], 'instalador');
    // Servicio en ruta con custodio en moto y 2 reportes del custodio por aprobar
    $esc = $base['escolta']; $esc['tipoVeh'] = 'moto';
    doc_put('servicios/ejemplo-3', array_merge($base, ['numero' => 'EJEMPLO-03', 'origen' => 'Valencia (Carabobo)', 'destino' => 'Maracaibo (Zulia)', 'placa' => 'EJ333AA', 'frecuencia' => 30, 'precintos' => ['EJ-0004'], 'precintosN' => ['EJ-0004'], 'estado' => 'ruta', 'ubicacion' => 'Barquisimeto (Lara), estación de servicio', 'coords' => '10.0678,-69.3474', 'ultimoNivel' => 'ok', 'ultimaNovedad' => 'Sin novedad', 'inicioRuta' => $t(5), 'actualizado' => $t(1.5), 'creado' => $t(6), 'escolta' => $esc]), 'instalador');
    foreach ([['r1', 5, 'Valencia, centro logístico de ejemplo', 'ruta', 'Inicio de ruta'], ['r2', 3, 'Autopista Centroccidental km 80', 'ruta', 'Sin novedad'], ['r3', 1.5, 'Barquisimeto (Lara), estación de servicio', 'ruta', 'Sin novedad']] as $x)
        doc_put('servicios/ejemplo-3/reportes/' . $x[0], ['t' => $t($x[1]), 'ubicacion' => $x[2], 'estado' => $x[3], 'novedadTipo' => $x[4], 'novedad' => '', 'porNombre' => 'Operador Ejemplo', 'ejemplo' => true], 'instalador');
    doc_put('propuestas/ejemplo-escolta', ['nombre' => 'Custodio Ejemplo', 'escoltaId' => 'ejemplo-escolta', 't' => $t(0.2), 'ejemplo' => true], 'instalador');
    doc_put('propuestas/ejemplo-escolta/items/p1', ['servicioId' => 'ejemplo-3', 'placa' => 'EJ333AA', 'numero' => 'EJEMPLO-03', 'cliente' => 'Empresa Ejemplo C.A.', 't' => $t(0.6), 'ubicacion' => 'Carora (Lara), peaje de ejemplo', 'coords' => '10.1756,-70.0806', 'estado' => 'ruta', 'novedadTipo' => 'Sin novedad', 'novedad' => 'Todo normal, avanzamos.', 'porNombre' => 'Custodio Ejemplo', 'rev' => 'pendiente', 'ejemplo' => true], 'instalador');
    doc_put('propuestas/ejemplo-escolta/items/p2', ['servicioId' => 'ejemplo-3', 'placa' => 'EJ333AA', 'numero' => 'EJEMPLO-03', 'cliente' => 'Empresa Ejemplo C.A.', 't' => $t(0.2), 'ubicacion' => 'Carretera Lara-Zulia km 30', 'coords' => '10.25,-70.4', 'estado' => 'detenido', 'novedadTipo' => 'Control de autoridades (alcabala)', 'novedad' => 'Revisión de documentos del camión.', 'porNombre' => 'Custodio Ejemplo', 'rev' => 'pendiente', 'ejemplo' => true], 'instalador');
    // Servicio programado sin custodio
    doc_put('servicios/ejemplo-4', array_merge($base, ['numero' => 'EJEMPLO-04', 'origen' => 'Caracas (Distrito Capital)', 'destino' => 'Barquisimeto (Lara)', 'placa' => 'EJ444BB', 'frecuencia' => 60, 'precintos' => ['EJ-0005'], 'precintosN' => ['EJ-0005'], 'estado' => 'programado', 'ubicacion' => '', 'escolta' => new stdClass(), 'sinEscolta' => true, 'actualizado' => $T, 'creado' => $T]), 'instalador');
    doc_put('chats/ejemplo-escolta', ['nombre' => 'Custodio Ejemplo', 'ultimo' => $t(0.3), 'ultimoTexto' => 'Buenas, vamos saliendo de Barquisimeto.', 'de' => 'escolta', 'noLeidoSala' => 1, 'ejemplo' => true], 'instalador');
    // Destinatarios de ejemplo y correos recordados por cliente
    doc_put('directorio/destinatarios', ['lista' => [['nombre' => 'Gerente de logística (ejemplo)', 'correo' => 'gerente@empresaejemplo.com', 'telegram' => '@gerente_ejemplo', 'auto' => false, 'ejemplo' => true], ['nombre' => 'Sala de control (ejemplo)', 'correo' => 'sala@ejemplo.com', 'telegram' => '', 'auto' => true, 'ejemplo' => true]], 'actualizado' => $T], 'instalador');
    doc_put('directorio/clientes', ['mapa' => ['EMPRESAEJEMPLOC.A.' => [['correo' => 'gerente@empresaejemplo.com', 'nombre' => 'Gerente de logística (ejemplo)', 'telegram' => '@gerente_ejemplo']]]], 'instalador');
    // Usuarios de ejemplo: operador y visitante (clave Ejemplo123) y custodio habilitado con cédula V-00000002
    foreach ([['operador', 'operador.ejemplo', 'Operador Ejemplo'], ['visitante', 'visitante.ejemplo', 'Visitante Ejemplo']] as $x) {
        if (q1('SELECT id FROM usuarios WHERE usuario=?', [$x[1]])) continue;
        $uid = nuevo_id(); q('INSERT INTO usuarios (id, rol, usuario, clave_hash, nombre, creado) VALUES (?,?,?,?,?,?)', [$uid, $x[0], $x[1], null, $x[2], ahora_ms()]);
        doc_put('perfiles/' . $uid, ['rol' => $x[0], 'usuario' => $x[1], 'nombre' => $x[2], 'cargo' => $x[0] === 'operador' ? 'Operador de sala' : 'Cliente', 'ejemplo' => true, 'creado' => $T], 'instalador');
    }
    doc_put('invitaciones/' . hash('sha256', 'esc:00000002'), ['rol' => 'escolta', 'nombre' => 'Custodio Ejemplo', 'documento' => 'V-00000002', 'escoltaId' => 'ejemplo-escolta', 'tel' => '0424-0000002', 'empresa' => 'Seguridad Ejemplo', 'cargo' => 'Custodio', 'fin' => '002', 'creado' => $T, 'ejemplo' => true], 'instalador');
    // El volumen de ejemplo (30 servicios, choferes, custodios, minutas y destinatarios) lo genera la app al primer ingreso del coordinador
    $cg = doc_get('config/general') ?: []; $cg['ejemplosMasivos'] = true; doc_put('config/general', $cg, 'instalador');
    doc_put('chats/ejemplo-escolta/msgs/m1', ['t' => $t(0.3), 'de' => 'escolta', 'nombre' => '', 'texto' => 'Buenas, vamos saliendo de Barquisimeto.', 'audio' => '', 'ejemplo' => true], 'instalador');
}

/* ---- Pruebas por módulo del instalador (responden JSON; solo mientras el sistema no está instalado) ---- */
function inst_totp_ok($v) { $s = (string) ($v['totp_sec'] ?? ''); return $s !== '' && !empty($_SESSION['inst_totp_ok']) && hash_equals((string) $_SESSION['inst_totp_ok'], hash('sha256', $s)); }
function inst_json($ok, $msg, $extra = []) { while (ob_get_level()) ob_end_clean(); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => $ok, 'msg' => $msg] + $extra, JSON_UNESCAPED_UNICODE); exit; }
function inst_http($url, $post = null, $headers = [], $basic = null) {
    if (!function_exists('curl_init')) { // hosting sin cURL: flujo de PHP
        $o = ['http' => ['method' => $post === null ? 'GET' : 'POST', 'timeout' => 9, 'ignore_errors' => true, 'header' => implode("\r\n", array_merge($post !== null && !$headers ? ['Content-Type: application/x-www-form-urlencoded'] : [], $headers, $basic ? ['Authorization: Basic ' . base64_encode($basic)] : []))]];
        if ($post !== null) $o['http']['content'] = is_array($post) ? http_build_query($post) : $post;
        $r = @file_get_contents($url, false, stream_context_create($o)); $c = 0; $hh = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?: []) : ($http_response_header ?? []); /* 1.8.3: PHP 8.5 marca obsoleta la variable */ if (!empty($hh[0]) && preg_match('/\s(\d{3})\s/', $hh[0], $m)) $c = (int) $m[1];
        $GLOBALS['INST_HTTP_CODE'] = $c; return [$r === false ? null : $r, $r === false ? 'sin respuesta del servidor remoto (¿el hosting bloquea conexiones salientes?)' : ''];
    }
    $ch = curl_init($url);
    // IPv4 forzado y plazos cortos: muchos hostings tienen IPv6 saliente roto y la prueba se quedaba colgada hasta que el navegador cortaba la conexión
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 9, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4, CURLOPT_USERAGENT => 'Custodiapp-instalador', CURLOPT_FOLLOWLOCATION => false]);
    if ($post !== null) { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, is_array($post) ? http_build_query($post) : $post); }
    if ($headers) curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    if ($basic) curl_setopt($ch, CURLOPT_USERPWD, $basic);
    $r = curl_exec($ch); $e = curl_error($ch); $GLOBALS['INST_HTTP_CODE'] = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); if (PHP_VERSION_ID < 80000) curl_close($ch); /* 1.8.6: obsoleta en PHP 8.5, sin efecto desde PHP 8 */ return [$r === false ? null : $r, $e];
}
function inst_ajax($v, $porEntorno) {
    @ini_set('display_errors', '0'); error_reporting(0); @set_time_limit(40); ignore_user_abort(true); ob_start(); // un aviso de PHP no debe romper la respuesta JSON
    $f = sys_get_temp_dir() . '/rcc_inst_' . md5($_SERVER['REMOTE_ADDR'] ?? ''); $n = (int) @file_get_contents($f); $t = @filemtime($f) ?: 0;
    if (time() - $t > 600) $n = 0; @file_put_contents($f, (string) ($n + 1)); if ($n > 60) inst_json(false, 'Demasiadas pruebas seguidas. Espere unos minutos.');
    if ($porEntorno && (!cfg('clave_instalacion') || !hash_equals((string) cfg('clave_instalacion'), (string) ($v['clave_instalacion'] ?? '')))) inst_json(false, 'Escriba primero la clave de instalación (variable RCC_CLAVE_INSTALACION).');
    $a = (string) $v['accion'];
    // 1.8.3: probar el código de la app de códigos del coordinador antes de instalar
    if ($a === 'probar_totp') {
        $sec = (string) ($v['totp_sec'] ?? ''); $cod = preg_replace('/\D/', '', (string) ($v['totp_cod'] ?? ''));
        if ($cod === '') inst_json(false, 'Escriba el código de 6 dígitos que muestra su app de códigos (o deje el campo vacío y configúrela después).');
        if (!preg_match('/^[A-Z2-7]{32}$/', $sec)) inst_json(false, 'Recargue la página para generar un QR nuevo.');
        $p = (int) floor(time() / 30); foreach ([-1, 0, 1] as $i) if (strlen($cod) === 6 && hash_equals(totp_codigo($sec, $p + $i), $cod)) { $_SESSION['inst_totp_ok'] = hash('sha256', $sec); inst_json(true, 'Código correcto: la app de códigos quedó vinculada y guardada. Ya no tiene que volver a escribir el código.', ['totp_ok' => true]); }
        inst_json(false, 'El código no coincide. Revise que escaneó este QR y que la hora del teléfono esté en automático, y escriba el código actual.');
    }
    if ($a === 'probar_licencia') {
        $lu = trim($v['licencia_url'] ?? ''); $lc = inst_clave($v['licencia_clave'] ?? '');
        if (str_starts_with($lc, 'VIT-')) { $ve = inst_vit($lc); inst_json($ve === '', $ve === '' ? 'Licencia vitalicia válida para este dominio.' : $ve); }
        if ($lu === '' || $lc === '') inst_json(false, 'Escriba la URL del servidor de licencias y la clave.');
        if (!preg_match('#^https?://#i', $lu)) inst_json(false, 'La URL debe empezar por https://');
        [$raw, $e] = inst_http($lu . (str_contains($lu, '?') ? '&' : '?') . http_build_query(['clave' => $lc, 'dominio' => $_SERVER['HTTP_HOST'] ?? '', 'v' => '1.1.0']));
        $j = $raw ? json_decode($raw, true) : null;
        if (!is_array($j)) inst_json(false, 'No se pudo conectar con el servidor de licencias. Revise la URL.' . ($e ? ' (' . $e . ')' : ''));
        if (!isset($j['firma'], $j['datos']) || !hash_equals(hash_hmac('sha256', $j['datos'], $lc), $j['firma'])) inst_json(false, $j['aviso'] ?? 'Clave de licencia no válida para este dominio.');
        $le = json_decode($j['datos'], true) ?: [];
        if (in_array($le['estado'] ?? '', ['vencida', 'suspendida'], true)) inst_json(false, $le['aviso'] ?? 'La licencia está vencida o suspendida.');
        // 1.6.56: también trae los datos de la empresa registrados en el panel de licencias para llenar el formulario
        $cli = [];
        [$raw2] = inst_http($lu . (str_contains($lu, '?') ? '&' : '?') . http_build_query(['clave' => $lc, 'dominio' => $_SERVER['HTTP_HOST'] ?? '', 'v' => '1.1.0', 'datos' => 1]));
        $j2 = $raw2 ? json_decode($raw2, true) : null;
        if (is_array($j2) && isset($j2['firma'], $j2['datos']) && hash_equals(hash_hmac('sha256', $j2['datos'], $lc), $j2['firma'])) { $l2 = json_decode($j2['datos'], true) ?: []; if (!empty($l2['cliente']) && is_array($l2['cliente'])) $cli = array_map(fn($x) => mb_substr(trim((string) $x), 0, 160), $l2['cliente']); }
        inst_json(true, 'Licencia válida' . (!empty($le['empresa']) ? ' · ' . $le['empresa'] : '') . (!empty($le['plan']) ? ' · plan ' . $le['plan'] : '') . '.', $cli ? ['cliente' => $cli] : []);
    }
    if ($a === 'probar_correo') {
        $modo = $v['correo_modo'] ?? 'smtp'; $sh = trim($v['smtp_host'] ?? ''); $su = trim($v['smtp_usuario'] ?? ''); $sc = (string) ($v['smtp_clave'] ?? ''); $para = trim($v['admin_correo'] ?? '');
        $rem = trim($v['correo_remitente'] ?? '') ?: $su;
        if (!filter_var($para, FILTER_VALIDATE_EMAIL)) inst_json(false, 'Escriba su correo en «Empresa y coordinador»: allí llega la prueba.');
        if ($modo === 'smtp' && ($sh === '' || $su === '' || $sc === '')) inst_json(false, 'Complete servidor, correo y clave.');
        if ($modo === 'api' && (trim($v['api_clave'] ?? '') === '' || !filter_var($rem, FILTER_VALIDATE_EMAIL))) inst_json(false, 'Escriba la clave API y el correo remitente.');
        if ($modo === 'mail' && !filter_var($rem, FILTER_VALIDATE_EMAIL)) inst_json(false, 'Escriba el correo remitente.');
        try {
            require_once __DIR__ . '/lib/correo.php';
            correo_transporte($modo, ['host' => $sh, 'puerto' => (int) ($v['smtp_puerto'] ?? 465), 'seg' => $v['smtp_seguridad'] ?? 'ssl', 'usuario' => $su, 'clave' => $sc, 'api_proveedor' => $v['api_proveedor'] ?? 'brevo', 'api_clave' => $v['api_clave'] ?? ''],
                $rem, 'Custodiapp', [$para], 'Prueba de conexión: Custodiapp', "El correo de salida quedó conectado correctamente.", inst_prueba_html($v, $modo, $sh, $rem));
            inst_json(true, 'Correo de prueba enviado a ' . $para . '. Revise su bandeja (y spam).');
        } catch (Throwable $e) {
            $m = $e->getMessage(); $tip = (stripos($m, '535') !== false || stripos($m, 'auth') !== false) ? ' Usuario o clave rechazados: en Gmail, Yahoo y Outlook use una contraseña de aplicación.' : (stripos($m, 'conectar') !== false ? ' Su hosting puede estar bloqueando los puertos 465/587: pruebe «servidor local», Brevo puerto 2525 o el modo API.' : '');
            inst_json(false, 'No se pudo enviar: ' . $m . '.' . $tip);
        }
    }
    if ($a === 'probar_telegram') {
        // 1.8.9: diagnóstico claro. Telegram no entrega los mensajes del bot (getUpdates) si el bot tiene un webhook activo (por ejemplo,
        // conectado a la instalación actual) ni guarda mensajes de más de 24 h: en esos casos ya no se dice «no inició el bot» por error.
        $TG = rtrim(getenv('RCC_TG_BASE') ?: 'https://api.telegram.org', '/'); // RCC_TG_BASE solo para pruebas
        $tk = trim($v['telegram_token'] ?? ''); $dest = ltrim(trim($v['admin_tg'] ?? ''), '@');
        if (!preg_match('/^\d{6,12}:[A-Za-z0-9_-]{30,}$/', $tk)) inst_json(false, 'El token no tiene el formato correcto (123456789:AA…). Cópielo de @BotFather.');
        [$raw, $e] = inst_http("$TG/bot$tk/getMe"); $j = json_decode((string) $raw, true);
        if (empty($j['ok'])) inst_json(false, 'Telegram rechazó el token' . ($e ? ' (' . $e . ')' : '') . '. Verifique que esté completo.');
        $bot = $j['result']['username'] ?? '';
        if ($dest === '') inst_json(true, 'Token válido: bot @' . $bot . '. Escriba su Telegram personal (módulo 2) e inicie el bot para recibir un mensaje de prueba.');
        $chat = preg_match('/^-?\d{5,}$/', $dest) ? $dest : null; // también acepta el número de chat (ID) de Telegram
        if (!$chat) {
            [$raw] = inst_http("$TG/bot$tk/getUpdates?limit=100&timeout=0"); $u = json_decode((string) $raw, true);
            if (empty($u['ok'])) {
                [$rw] = inst_http("$TG/bot$tk/getWebhookInfo"); $wi = json_decode((string) $rw, true); $wh = (string) ($wi['result']['url'] ?? '');
                if ($wh !== '') inst_json(true, 'Token válido: bot @' . $bot . '. Este bot está conectado por webhook a ' . (parse_url($wh, PHP_URL_HOST) ?: $wh) . ': allí llegan sus mensajes, por eso esta prueba no puede ver si usted lo inició. Si es su instalación actual, el bot ya funciona y puede continuar. Para recibir aquí el mensaje de prueba, escriba su número de chat (ID) en lugar de @usuario.');
                inst_json(false, 'Token válido (bot @' . $bot . '), pero Telegram no entregó los mensajes del bot: ' . ($u['description'] ?? 'sin respuesta') . '.');
            }
            foreach (($u['result'] ?? []) as $x) {
                $m = $x['message'] ?? ($x['edited_message'] ?? ($x['callback_query'] ?? ($x['my_chat_member'] ?? null))); if (!$m) continue;
                $fr = $m['from'] ?? ($m['chat'] ?? []); $ch = $m['chat']['id'] ?? ($m['message']['chat']['id'] ?? ($fr['id'] ?? null));
                if (strcasecmp((string) ($fr['username'] ?? ''), $dest) === 0) $chat = $ch;
            }
            if (!$chat) inst_json(false, 'Token válido (bot @' . $bot . '), pero no hay un mensaje reciente de @' . $dest . ': Telegram solo guarda las últimas 24 horas. Abra @' . $bot . ', escriba /start (aunque ya lo haya iniciado antes) y vuelva a tocar «Probar». Revise también que su usuario sea @' . $dest . '.');
        }
        [$raw] = inst_http("$TG/bot$tk/sendMessage", ['chat_id' => $chat, 'text' => '✅ Prueba de Custodiapp: el bot quedó conectado.']); $r = json_decode((string) $raw, true);
        inst_json(!empty($r['ok']), !empty($r['ok']) ? 'Todo bien: bot @' . $bot . ' conectado y mensaje de prueba enviado a ' . (preg_match('/^-?\d+$/', $dest) ? 'su chat' : '@' . $dest) . '.' : 'Token válido (bot @' . $bot . '), pero no se pudo enviar el mensaje: ' . ($r['description'] ?? 'error') . '. Si escribió su número de chat, abra el bot y toque «Iniciar».');
    }
    if ($a === 'probar_captcha') {
        $si = trim($v['recaptcha_sitio'] ?? ''); $se = trim($v['recaptcha_secreto'] ?? '');
        if ($si === '' || $se === '') inst_json(false, 'Escriba la clave del sitio y la clave secreta.');
        if (!preg_match('/^6L[A-Za-z0-9_-]{30,}$/', $si)) inst_json(false, 'La clave del sitio no parece válida (empieza por 6L…).');
        [$raw, $e] = inst_http('https://www.google.com/recaptcha/api/siteverify', ['secret' => $se, 'response' => 'prueba']); $j = json_decode((string) $raw, true);
        if (!is_array($j)) inst_json(true, 'No se pudo contactar a Google para comprobar la clave secreta; se guardará igual. Si Google no responde, el sistema deja entrar con clave y verificación en dos pasos.');
        $ec = $j['error-codes'] ?? [];
        if (in_array('invalid-input-secret', $ec, true) || in_array('missing-input-secret', $ec, true)) inst_json(false, 'Google rechazó la clave secreta. Copie la «Clave secreta» (no la del sitio).');
        inst_json(true, 'Claves aceptadas por Google. Tipo recomendado: v2 · casilla «No soy un robot».');
    }
    if ($a === 'probar_sms') {
        $p = in_array($v['sms_prov'] ?? '', ['android', 'traccar', 'textbee', 'twilio', 'http'], true) ? $v['sms_prov'] : 'android';
        $url = trim($v['sms_url'] ?? ''); $us = trim($v['sms_usuario'] ?? ''); $cl = trim($v['sms_clave'] ?? ''); $des = trim($v['sms_desde'] ?? '');
        $to = preg_replace('/[^\d+]/', '', (string) ($v['admin_tel'] ?? '')); if ($to !== '' && $to[0] !== '+') $to = '+' . $to;
        if (strlen($to) < 8) inst_json(false, 'Escriba su teléfono (con indicativo) en «Coordinador»: allí llega el SMS de prueba.');
        $txt = 'Prueba de Custodiapp: el SMS quedó conectado.';
        if ($cl === '') inst_json(false, 'Escriba la clave o el token de la pasarela.');
        if ($p === 'twilio') { if ($us === '' || $des === '') inst_json(false, 'Twilio necesita el SID (usuario) y el número remitente.'); [$raw, $e] = inst_http("https://api.twilio.com/2010-04-01/Accounts/$us/Messages.json", http_build_query(['To' => $to, 'From' => $des, 'Body' => $txt]), [], $us . ':' . $cl); }
        elseif ($p === 'textbee') { if ($us === '') inst_json(false, 'TextBee necesita el ID del dispositivo (usuario).'); [$raw, $e] = inst_http('https://api.textbee.dev/api/v1/gateway/devices/' . rawurlencode($us) . '/send-sms', json_encode(['recipients' => [$to], 'message' => $txt]), ['Content-Type: application/json', 'x-api-key: ' . $cl]); }
        else {
            if ($p !== 'android' && $url === '') inst_json(false, 'Escriba la URL de la pasarela.');
            if ($url === '') $url = 'https://api.sms-gate.app/3rdparty/v1/message';
            if (!preg_match('#^https?://#i', $url)) inst_json(false, 'La URL debe empezar por https:// (o http:// en red local).');
            if ($p === 'traccar') [$raw, $e] = inst_http($url, json_encode(['to' => $to, 'message' => $txt]), ['Content-Type: application/json', 'Authorization: ' . $cl]);
            elseif ($p === 'http') [$raw, $e] = inst_http($url, json_encode(['to' => $to, 'message' => $txt]), ['Content-Type: application/json', 'Authorization: Bearer ' . $cl]);
            else [$raw, $e] = inst_http($url, json_encode(['message' => $txt, 'phoneNumbers' => [$to]]), ['Content-Type: application/json'], $us . ':' . $cl);
        }
        $c = (int) ($GLOBALS['INST_HTTP_CODE'] ?? 0);
        if ($raw === null || $c === 0) inst_json(false, 'No se pudo conectar con la pasarela' . ($e ? ' (' . $e . ')' : '') . '. Revise la URL y que su hosting permita conexiones salientes.');
        if ($c >= 200 && $c < 300) inst_json(true, 'SMS de prueba enviado a ' . $to . '. Debería llegar en unos segundos.');
        inst_json(false, 'La pasarela respondió ' . $c . ($c === 401 || $c === 403 ? ' (usuario o clave rechazados)' : '') . ': ' . mb_substr(trim(strip_tags((string) $raw)), 0, 140));
    }
    if ($a === 'probar_wa') {
        $id = preg_replace('/\D/', '', (string) ($v['wa_phone'] ?? '')); $tk = trim($v['wa_token'] ?? '');
        if ($id === '' || $tk === '') inst_json(false, 'Escriba el ID del número de teléfono y el token de acceso.');
        [$raw, $e] = inst_http('https://graph.facebook.com/v20.0/' . $id . '?fields=display_phone_number,verified_name,quality_rating', null, ['Authorization: Bearer ' . $tk]);
        $c = (int) ($GLOBALS['INST_HTTP_CODE'] ?? 0); $j = json_decode((string) $raw, true);
        if ($raw === null || $c === 0) inst_json(false, 'No se pudo conectar con Meta' . ($e ? ' (' . $e . ')' : '') . '. Su hosting puede estar bloqueando conexiones salientes.');
        if (!empty($j['display_phone_number'])) inst_json(true, 'Conexión correcta con Meta: ' . $j['display_phone_number'] . (!empty($j['verified_name']) ? ' · ' . $j['verified_name'] : '') . '. Las plantillas se activan después en el sistema.');
        inst_json(false, 'Meta rechazó los datos: ' . ($j['error']['message'] ?? ('respuesta ' . $c)) . ' Verifique el ID del número y el token permanente.');
    }
    if ($a === 'probar_gps') {
        $gi = preg_replace('/[^A-Za-z0-9_.:-]/', '', (string) ($v['gps_imei'] ?? '')); $gn = trim($v['gps_nombre'] ?? '');
        if ($gi === '') inst_json(false, 'Escriba el IMEI o identificador del equipo.');
        if (strlen($gi) < 4) inst_json(false, 'El identificador es muy corto.');
        $prot = (string) ($v['gps_prot'] ?? 'webhook'); $imeiNum = ctype_digit($gi);
        if (in_array($prot, ['teltonika', 'concox'], true) && (!$imeiNum || strlen($gi) < 14 || strlen($gi) > 16)) inst_json(false, 'Para ' . ucfirst($prot) . ' el IMEI tiene 15 dígitos (solo números).');
        inst_json(true, 'Datos válidos' . ($gn !== '' ? ' para «' . $gn . '»' : '') . ': ' . $gi . '. Al instalar se crea el equipo y se muestra su clave una sola vez; el equipo enviará sus posiciones cuando lo configure.');
    }
    inst_json(false, 'Acción desconocida.');
}
