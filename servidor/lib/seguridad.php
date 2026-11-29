<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/docs.php';

function ip_en_rangos($ip, array $rangos) {
    $a = @inet_pton((string) $ip); if ($a === false) return false;
    foreach ($rangos as $r) { $r = trim((string) $r); if ($r === '') continue;
        if (strpos($r, '/') === false) { $b = @inet_pton($r); if ($b !== false && $a === $b) return true; continue; }
        [$net, $bits] = explode('/', $r, 2); $b = @inet_pton($net); if ($b === false || strlen($a) !== strlen($b)) continue;
        $bits = (int) $bits; $n = intdiv($bits, 8); $rem = $bits % 8;
        if (substr($a, 0, $n) !== substr($b, 0, $n)) continue;
        if ($rem === 0) return true; $m = (0xff << (8 - $rem)) & 0xff; if ((ord($a[$n]) & $m) === (ord($b[$n]) & $m)) return true; }
    return false;
}
const RANGOS_PROXY_LOCALES = ['127.0.0.0/8', '::1', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', 'fc00::/7'];
const RANGOS_CLOUDFLARE = ['173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22', '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32'];
/* 1.6.72 (auditoría §3): proxies de confianza. Los encabezados X-Forwarded-* y CF-Connecting-IP solo se creen si la conexión viene de un proxy de confianza:
   con confiar_proxy activo, la lista proxies_confianza (IPs o rangos separados por coma) o, si está vacía, la red local/privada y los rangos oficiales de Cloudflare. */
function proxies_confianza() { static $L = null; if ($L !== null) return $L; if (!cfg('confiar_proxy')) return $L = [];
    $c = trim((string) cfg('proxies_confianza', '')); return $L = $c !== '' ? preg_split('/[\s,]+/', $c) : array_merge(RANGOS_PROXY_LOCALES, RANGOS_CLOUDFLARE); }
function proxy_confiable() { $r = (string) ($_SERVER['REMOTE_ADDR'] ?? ''); $P = proxies_confianza(); return $r !== '' && $P && ip_en_rangos($r, $P); }
function ip_cliente() {
    $r = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'); if (!proxy_confiable()) return $r;
    $cf = trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '')); if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP) && ip_en_rangos($r, RANGOS_CLOUDFLARE)) return $cf;
    // X-Forwarded-For: de derecha a izquierda, la primera IP que no sea de un proxy de confianza (la de la izquierda la puede inventar el cliente)
    foreach (array_reverse(array_map('trim', explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')))) as $ip) { if (!filter_var($ip, FILTER_VALIDATE_IP)) break; if (!ip_en_rangos($ip, proxies_confianza())) return $ip; }
    return $r;
}
function host_peticion() { $h = proxy_confiable() && !empty($_SERVER['HTTP_X_FORWARDED_HOST']) ? trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_HOST'])[0]) : (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    return strtolower(preg_replace('/[^A-Za-z0-9.:\-\[\]]/', '', $h)) ?: 'localhost'; }
/* 1.6.79: ingreso sin revelar si el usuario o la cédula existen. Destino genérico del código y máximo 3 códigos cada 15 minutos por usuario. */
function dest_generico($canal) { return ['correo' => 'su correo registrado', 'telegram' => 'su Telegram registrado', 'sms' => 'su teléfono registrado', 'whatsapp' => 'su WhatsApp registrado'][$canal] ?? 'su medio registrado'; }
function envio_limite($clave) {
    $k = 'envio:' . substr(hash('sha256', (string) $clave), 0, 32); $L = array_values(array_filter(json_decode((string) ajuste($k, '[]'), true) ?: [], fn($t) => $t > time() - 900));
    if (count($L) >= 3) { $min = max(1, (int) ceil(($L[0] + 900 - time()) / 60)); err(str_replace('%', $min, 'Ya pidió 3 códigos. Espere % min para pedir otro; mientras tanto revise su correo (también la carpeta de spam).'), 429); }
    $L[] = time(); ajuste_guardar($k, json_encode($L));
}
// Respuesta señuelo: misma forma y demora que un usuario real (no se envía nada)
/* 1.9.68 (auditoría AUTH-03): un usuario que no existe recibe una lista de métodos parecida a la de uno real (correo y, según una huella
   fija del nombre, app de códigos o Telegram), siempre la misma para ese nombre. Así la lista ya no revela qué usuarios existen. */
function metodos_senuelo($un) { $b = ord(hash_hmac('sha256', 'senuelo|' . strtolower((string) $un), clave_maestra(), true)[0]); $m = [];
    if ($b & 1) $m[] = 'app'; $m[] = 'correo'; if (($b & 6) === 6 && cfg('telegram_token')) $m[] = 'telegram'; return $m; }
function ingreso_senuelo($clave, $in) {
    usleep(random_int(250000, 600000));
    if (preg_replace('/\D/', '', (string) ($in['codigo'] ?? '')) === '') { envio_limite($clave); $M = metodos_senuelo(usr_norm($in['usuario'] ?? '')); $q = (string) ($in['metodo'] ?? '');
        $me = in_array($q, $M, true) ? $q : $M[0]; $alt = array_values(array_diff($M, [$me]));
        responder(['requiere_codigo' => true, 'metodo' => $me, 'correo' => $me === 'app' ? 'su app de códigos' : dest_generico($me), 'alternos' => $alt]); }
    err('Código incorrecto. Revise el último código recibido.', 401);
}
// Límite de intentos: $max por ventana de $minutos para una clave (ej. "login:ip")
function limite($clave, $max, $minutos) {
    $f = limite_contar($clave, $max, $minutos);
    if ($f) responder(['error' => 'limite', 'mensaje' => "Demasiados intentos. Espere $f minuto" . ($f > 1 ? 's' : '') . ' e intente de nuevo.'], 429);
}
// 1.6.83: cuenta (o solo consulta, con $sumar=false) y devuelve 0 si está dentro del límite, o los minutos que faltan si lo pasó
function limite_contar($clave, $max, $minutos, $sumar = true) {
    $k = substr(hash('sha256', $clave), 0, 40); $t = ahora_ms(); $v = $minutos * 60000;
    /* 1.9.71 (misión final): leer y sumar es UNA transacción con bloqueo; antes, muchas peticiones simultáneas leían el mismo número y
       sumaban de menos (se podía pasar del límite de intentos de ingreso). */
    $d = db_reintentar(function () use ($k, $t, $v, $sumar) { $tx = $sumar ? tx_ini() : false;
        try { $r = q1('SELECT valor FROM ajustes WHERE clave=?' . ($tx && !es_sqlite() ? ' FOR UPDATE' : ''), ['lim:' . $k]); $d = $r ? json_decode($r['valor'], true) : null;
            if (!$d || $t - $d['desde'] > $v) $d = ['desde' => $t, 'n' => 0];
            if ($sumar) { $d['n']++; ajuste_guardar('lim:' . $k, json_encode($d)); }
            if ($tx) tx_ok(); return $d; } catch (Throwable $e) { if ($tx) tx_mal(); throw $e; } });
    if ($d['n'] <= $max) return 0;
    if ($sumar && $d['n'] === $max + 1 && function_exists('aviso_ataque')) aviso_ataque('Demasiados intentos seguidos (' . explode(':', $clave)[0] . ')', substr((string) (explode(':', $clave, 2)[1] ?? ''), 0, 40));
    return max(1, (int) ceil(($v - ($t - $d['desde'])) / 60000));
}
function recaptcha_version() { return cfg('recaptcha_version', 'v2') === 'v3' ? 'v3' : 'v2'; } // v2 = casilla "No soy un robot"
/* Interruptor de emergencia: crear el archivo datos/sin_captcha.txt (por FTP o el administrador de archivos del hosting) apaga el captcha al instante; borrarlo lo reactiva. */
function recaptcha_activo() { return (bool) (cfg('recaptcha_sitio') && cfg('recaptcha_secreto')) && !@file_exists(__DIR__ . '/../datos/sin_captcha.txt'); }
// Google reCAPTCHA v3 (invisible). Si no está configurado, no se exige.
/* 1.6.62: captcha propio (código en imagen) cuando no hay claves de Google: el ingreso SIEMPRE lleva captcha.
   Se guarda solo el hash, vale 10 minutos y una sola vez. Apagado de emergencia: datos/sin_captcha.txt o 'captcha_propio_apagado' => true. */
function captcha_propio_activo() { return !recaptcha_activo() && !@file_exists(__DIR__ . '/../datos/sin_captcha.txt') && !cfg('captcha_propio_apagado'); }
function captcha_propio_nuevo() {
    $A = 'ABCDEFGHJKLMNPRSTUVWXYZ23456789'; $c = ''; for ($i = 0; $i < 5; $i++) $c .= $A[random_int(0, strlen($A) - 1)];
    $id = bin2hex(random_bytes(10)); $exp = time() + 600;
    try { q("DELETE FROM ajustes WHERE clave LIKE 'capi:%' AND clave < ?", ['capi:' . time()]); } catch (Throwable $e) {}
    ajuste_guardar('capi:' . $exp . ':' . $id, hash('sha256', $c . '|' . $id));
    $img = '';
    if (function_exists('imagecreatetruecolor')) {
        $w = 75; $h = 24; $im = imagecreatetruecolor($w, $h); imagefill($im, 0, 0, imagecolorallocate($im, 246, 247, 249));
        for ($i = 0; $i < 5; $i++) imageline($im, random_int(0, $w), random_int(0, $h), random_int(0, $w), random_int(0, $h), imagecolorallocate($im, random_int(150, 210), random_int(150, 210), random_int(150, 210)));
        for ($i = 0; $i < 5; $i++) imagestring($im, 5, 6 + $i * 13 + random_int(-1, 1), random_int(2, 7), $c[$i], imagecolorallocate($im, random_int(10, 70), random_int(30, 80), random_int(60, 120)));
        for ($i = 0; $i < 60; $i++) imagesetpixel($im, random_int(0, $w - 1), random_int(0, $h - 1), imagecolorallocate($im, random_int(90, 200), random_int(90, 200), random_int(90, 200)));
        $big = imagecreatetruecolor($w * 2, $h * 2); imagecopyresampled($big, $im, 0, 0, 0, 0, $w * 2, $h * 2, $w, $h);
        ob_start(); imagepng($big); $img = 'data:image/png;base64,' . base64_encode(ob_get_clean());
    }
    return ['id' => $id, 'img' => $img, 'texto' => $img === '' ? implode(' ', str_split($c)) : ''];
}
function captcha_propio_verificar($token, $accion) {
    $p = explode(':', (string) $token, 3);
    if (count($p) !== 3 || $p[0] !== 'propio' || !preg_match('/^[a-f0-9]{20}$/', $p[1]) || trim($p[2]) === '') responder(['error' => 'captcha', 'mensaje' => 'Escriba el código de la imagen.'], 400);
    $r = q1("SELECT clave, valor FROM ajustes WHERE clave LIKE ?", ['capi:%:' . $p[1]]);
    if ($r) q('DELETE FROM ajustes WHERE clave=?', [$r['clave']]); // un solo uso
    $exp = $r ? (int) explode(':', $r['clave'])[1] : 0;
    $txt = strtoupper(preg_replace('/\s+/', '', $p[2]));
    if (!$r || $exp < time() || !hash_equals((string) $r['valor'], hash('sha256', $txt . '|' . $p[1]))) { auditar('captcha_rechazado', $accion . ' propio'); responder(['error' => 'captcha', 'mensaje' => 'El código de la imagen no coincide o venció. Escriba el código nuevo.'], 400); }
}
function exigir_recaptcha($token, $accion) {
    if (!recaptcha_activo()) { if (captcha_propio_activo()) captcha_propio_verificar($token, $accion); return; }
    if (!$token) responder(['error' => 'captcha', 'mensaje' => 'Marque la casilla "No soy un robot".'], 400);
    $ch = curl_init('https://www.google.com/recaptcha/api/siteverify');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
        CURLOPT_POSTFIELDS => http_build_query(['secret' => cfg('recaptcha_secreto'), 'response' => $token, 'remoteip' => ip_cliente()])]);
    $r = json_decode((string) curl_exec($ch), true); if (PHP_VERSION_ID < 80000) curl_close($ch); /* 1.8.6: obsoleta en PHP 8.5, sin efecto desde PHP 8 */
    // 1.6.49 (auditoría): falla CERRADA. Si Google no responde o las claves están mal, no se deja pasar.
    // Emergencia (claves mal configuradas y nadie puede entrar): 'recaptcha_falla_abierta' => true en config.local.php, o quitar las claves del captcha.
    $ec = (array) ($r['error-codes'] ?? []);
    if ($r === null || in_array('invalid-input-secret', $ec, true) || in_array('missing-input-secret', $ec, true) || in_array('invalid-keys', $ec, true)) {
        auditar('captcha_no_disponible', $accion . ' ' . implode(',', $ec), null, 'critico');
        if (cfg('recaptcha_falla_abierta')) return;
        responder(['error' => 'captcha', 'mensaje' => 'No se pudo comprobar la verificación anti-spam en este momento. Intente de nuevo en unos minutos; si persiste, avise al coordinador.'], 503);
    }
    $min = (float) cfg('recaptcha_puntaje', 0.5);
    $v3 = recaptcha_version() === 'v3';
    if (empty($r['success']) || ($v3 && (($r['action'] ?? $accion) !== $accion || (isset($r['score']) && $r['score'] < $min)))) {
        auditar('captcha_rechazado', $accion . ' ' . ($r['score'] ?? '?'));
        responder(['error' => 'captcha', 'mensaje' => 'La verificación anti-spam no fue superada. Intente de nuevo.'], 400);
    }
}
function sin_saltos($s) { return trim(str_replace(["\r", "\n", "\0"], ' ', (string)$s)); }

/* ----- Cabeceras HTTP estrictas (también en Nginx / Cloud Run, donde .htaccess no aplica) ----- */
function cabeceras_seguras() {
    if (headers_sent()) return;
    header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Cross-Origin-Opener-Policy: same-origin'); header('Cross-Origin-Resource-Policy: same-origin');
    @header_remove('X-Powered-By'); // no revelar la versión de PHP
    header('Permissions-Policy: camera=(self), geolocation=(self), microphone=(self)');
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
    if (es_https()) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}
/* Destinos de pasarelas (SMS/WhatsApp): se rechazan direcciones de este mismo servidor y de metadatos de la nube (SSRF). Las redes locales sí se permiten (pasarelas SMS en la LAN). */
/* 1.7.5 (auditoría externa, SSRF): resuelve el dominio UNA vez, valida cada IP y devuelve la entrada para CURLOPT_RESOLVE,
   así curl se conecta a la IP ya revisada (evita el «DNS rebinding» entre la revisión y la conexión). $publica=true exige IP pública. */
function url_ip_fija($url, $publica = false) {
    $p = parse_url((string) $url); if (!$p || empty($p['host']) || !in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true) || isset($p['user'])) return null;
    $h = trim($p['host'], '[]'); $ips = filter_var($h, FILTER_VALIDATE_IP) ? [$h] : (array) @gethostbynamel($h);
    if (!$ips) return null;
    $fl = FILTER_FLAG_NO_RES_RANGE | ($publica ? FILTER_FLAG_NO_PRIV_RANGE : 0);
    foreach ($ips as $ip) { if (!filter_var($ip, FILTER_VALIDATE_IP, $fl)) return null; if (preg_match('/^(::ffff:(127\.|0\.|169\.254\.)|fe[89ab][0-9a-f]:|fd00:ec2:)/i', $ip)) return null; }
    $port = (int) ($p['port'] ?? (strtolower($p['scheme']) === 'https' ? 443 : 80));
    return filter_var($h, FILTER_VALIDATE_IP) ? [] : [$h . ':' . $port . ':' . $ips[0]];
}
function url_destino_segura($url) {
    $p = parse_url((string) $url); if (!$p || empty($p['host']) || !in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true)) return false;
    $h = trim($p['host'], '[]'); $ips = filter_var($h, FILTER_VALIDATE_IP) ? [$h] : (array) @gethostbynamel($h);
    if (!$ips) return false;
    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_RES_RANGE)) return false; // 0.0.0.0/8, 127/8, 169.254/16 (metadatos de la nube), 240/4, ::1, ::
        if (preg_match('/^(::ffff:(127\.|0\.|169\.254\.)|fe[89ab][0-9a-f]:|fd00:ec2:)/i', $ip)) return false; // IPv4 mapeada, enlace local y metadatos de AWS por IPv6
    }
    return true;
}
function es_https() { return (($_SERVER['HTTPS'] ?? '') && $_SERVER['HTTPS'] !== 'off') || (proxy_confiable() && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'); }

/* ----- Verificación en dos pasos con app de códigos (TOTP, RFC 6238): Google/Microsoft Authenticator, Authy ----- */
function b32_enc($b) { $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = ''; foreach (str_split($b) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT); $o = ''; foreach (str_split($bits, 5) as $g) $o .= $a[bindec(str_pad($g, 5, '0'))]; return $o; }
function b32_dec($s) { $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = ''; foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $s))) as $c) $bits .= str_pad(decbin(strpos($a, $c)), 5, '0', STR_PAD_LEFT); $o = ''; foreach (str_split($bits, 8) as $g) if (strlen($g) === 8) $o .= chr(bindec($g)); return $o; }
function totp_codigo($secreto, $paso) {
    $h = hash_hmac('sha1', pack('N*', 0) . pack('N*', $paso), b32_dec($secreto), true);
    $o = ord($h[19]) & 0xf;
    $n = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
    return str_pad((string) ($n % 1000000), 6, '0', STR_PAD_LEFT);
}
// Acepta el código actual y ±1 intervalo (30 s) por desfase de reloj; impide reusar el mismo intervalo
function totp_verificar($secreto, $codigo, $uid = '') {
    $codigo = preg_replace('/\D/', '', (string) $codigo); if (strlen($codigo) !== 6) return false;
    $p = (int) floor(time() / 30);
    for ($i = -1; $i <= 1; $i++) if (hash_equals(totp_codigo($secreto, $p + $i), $codigo)) {
        if ($uid) { $k = 'totp_ult:' . $uid; if ((int) ajuste($k, 0) >= $p + $i) return false; ajuste_guardar($k, (string) ($p + $i)); }
        return true;
    }
    return false;
}
// Dirección pública del sistema (para enlaces y para configurar equipos GPS)
function url_base() {
    $u = (string) cfg('url_publica', ''); if ($u) return rtrim($u, '/') . '/';
    $h = host_peticion(); // sin url_publica configurada (recomendado configurarla: ver HARDENING.md)
    $dir = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/api/index.php'))), '/');
    return (es_https() ? 'https' : 'http') . '://' . $h . $dir . '/';
}
// Fecha/hora en la zona horaria de la empresa (Configuración → país)
function hora_local($ms = null, $fmt = 'd/m/Y h:i a') {
    static $tz = null;
    if ($tz === null) { $z = (string) (((doc_get('config/general') ?: [])['marca']['tz']) ?? 'America/Caracas'); try { $tz = new DateTimeZone($z ?: 'America/Caracas'); } catch (Throwable $e) { $tz = new DateTimeZone('America/Caracas'); } }
    $d = new DateTime('@' . (int) floor(($ms ?? ahora_ms()) / 1000)); $d->setTimezone($tz); return $d->format($fmt);
}
/* Clave segura: mínimo 10 caracteres con mayúscula, minúscula y número. Devuelve el motivo o '' si está bien. */
function clave_debil($c) {
    $c = (string) $c;
    if (strlen($c) < 10) return 'La clave debe tener al menos 10 caracteres.';
    if (!preg_match('/[A-ZÁÉÍÓÚÑ]/u', $c)) return 'La clave debe tener al menos una letra MAYÚSCULA.';
    if (!preg_match('/[a-záéíóúñ]/u', $c)) return 'La clave debe tener al menos una letra minúscula.';
    if (!preg_match('/\d/', $c)) return 'La clave debe tener al menos un número.';
    if (preg_match('/^(.)\1+$/', $c) || in_array(strtolower($c), ['1234567890', 'contraseña1', 'password12', 'qwerty1234'], true)) return 'La clave es demasiado fácil de adivinar.';
    return '';
}

/* ----- Passkey / llave de seguridad física (WebAuthn): verificación en el propio servidor, sin librerías ----- */
function b64u_enc($b) { return rtrim(strtr(base64_encode((string) $b), '+/', '-_'), '='); }
function b64u_dec($s) { return (string) base64_decode(strtr((string) $s, '-_', '+/') . str_repeat('=', (4 - strlen((string) $s) % 4) % 4)); }
// CBOR mínimo (lo que usan las respuestas WebAuthn): enteros, bytes, texto, listas, mapas y simples
function cbor_dec($d, &$o = 0) {
    $ib = ord($d[$o++]); $mt = $ib >> 5; $ai = $ib & 31;
    if ($ai < 24) $n = $ai;
    elseif ($ai === 24) $n = ord($d[$o++]);
    elseif ($ai === 25) { $n = unpack('n', substr($d, $o, 2))[1]; $o += 2; }
    elseif ($ai === 26) { $n = unpack('N', substr($d, $o, 4))[1]; $o += 4; }
    elseif ($ai === 27) { $h = unpack('N2', substr($d, $o, 8)); $n = ($h[1] << 32) | $h[2]; $o += 8; }
    else throw new Exception('cbor');
    switch ($mt) {
        case 0: return $n;
        case 1: return -1 - $n;
        case 2: $r = substr($d, $o, $n); $o += $n; return $r;
        case 3: $r = substr($d, $o, $n); $o += $n; return $r;
        case 4: $a = []; for ($i = 0; $i < $n; $i++) $a[] = cbor_dec($d, $o); return $a;
        case 5: $m = []; for ($i = 0; $i < $n; $i++) { $k = cbor_dec($d, $o); $m[$k] = cbor_dec($d, $o); } return $m;
        case 6: return cbor_dec($d, $o);
        case 7: return $ai === 20 ? false : ($ai === 21 ? true : null);
    }
    throw new Exception('cbor');
}
function der_len($n) { return $n < 128 ? chr($n) : ($n < 256 ? "\x81" . chr($n) : "\x82" . pack('n', $n)); }
function der_int($b) { $b = ltrim($b, "\x00"); if ($b === '' || ord($b[0]) > 127) $b = "\x00" . $b; return "\x02" . der_len(strlen($b)) . $b; }
// Clave pública COSE (ES256 o RS256) → PEM
function cose_a_pem($k) {
    $alg = $k[3] ?? 0;
    if ($alg === -7 && ($k[1] ?? 0) === 2) {
        $x = (string) ($k[-2] ?? ''); $y = (string) ($k[-3] ?? ''); if (strlen($x) !== 32 || strlen($y) !== 32) return null;
        $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . "\x04" . $x . $y;
    } elseif ($alg === -257 && ($k[1] ?? 0) === 3) {
        $seq = der_int((string) ($k[-1] ?? '')) . der_int((string) ($k[-2] ?? '')); $rsa = "\x30" . der_len(strlen($seq)) . $seq;
        $bit = "\x03" . der_len(strlen($rsa) + 1) . "\x00" . $rsa; $ai = hex2bin('300d06092a864886f70d0101010500');
        $body = $ai . $bit; $der = "\x30" . der_len(strlen($body)) . $body;
    } else return null;
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
}
function wa_host() { return preg_replace('/:\d+$/', '', host_peticion()); }
function wa_origen_ok($origin) {
    $h = host_peticion(); $esp = [(es_https() ? 'https' : 'http') . '://' . $h];
    if ($h && !es_https() && preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', $h)) $esp[] = 'http://' . $h;
    $u = rtrim((string) cfg('url_publica', ''), '/'); if ($u) { $p = parse_url($u); if (!empty($p['host'])) $esp[] = ($p['scheme'] ?? 'https') . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : ''); }
    if (in_array(strtolower((string) $origin), array_map('strtolower', $esp), true)) return true;
    // 1.9.103: la app Android firma con «android:apk-key-hash:…» (sensible a mayúsculas: es base64url)
    require_once __DIR__ . '/app_firma.php'; return in_array((string) $origin, app_origenes(), true);
}
// Desafío de un solo uso (vence en 5 min)
function wa_desafio($uid, $tipo) { $c = b64u_enc(random_bytes(32)); ajuste_guardar('wa_ch:' . $tipo . ':' . $uid, json_encode(['c' => $c, 'e' => time() + 300])); return $c; }
function wa_desafio_tomar($uid, $tipo) { $k = 'wa_ch:' . $tipo . ':' . $uid; $g = json_decode((string) ajuste($k, ''), true); ajuste_guardar($k, ''); return ($g && ($g['e'] ?? 0) >= time()) ? (string) $g['c'] : ''; }
function wa_cliente($cdj, $tipo, $esperado) {
    $c = json_decode($cdj, true);
    if (!is_array($c) || ($c['type'] ?? '') !== $tipo || !$esperado || !hash_equals($esperado, (string) ($c['challenge'] ?? ''))) throw new Exception('Desafío no válido o vencido. Intente de nuevo.');
    if (!wa_origen_ok($c['origin'] ?? '')) throw new Exception('El origen del navegador no coincide con este sistema.');
}
function wa_authdata($ad) {
    if (strlen($ad) < 37) throw new Exception('Datos de la llave incompletos.');
    if (!hash_equals(hash('sha256', wa_host(), true), substr($ad, 0, 32))) throw new Exception('La llave pertenece a otro dominio.');
    $fl = ord($ad[32]); if (!($fl & 1)) throw new Exception('Falta la presencia del usuario (toque la llave).');
    return ['flags' => $fl, 'cnt' => unpack('N', substr($ad, 33, 4))[1]];
}
// Registro: devuelve ['id'=>b64u, 'pem'=>..., 'cnt'=>n, 'alg'=>n]
function wa_registrar($uid, $in) {
    $esp = wa_desafio_tomar($uid, 'reg');
    $cdj = b64u_dec($in['clientDataJSON'] ?? ''); wa_cliente($cdj, 'webauthn.create', $esp);
    $o = 0; $att = cbor_dec(b64u_dec($in['attestationObject'] ?? ''), $o); $ad = (string) ($att['authData'] ?? '');
    $info = wa_authdata($ad); if (!($info['flags'] & 0x40)) throw new Exception('La llave no envió su clave pública.');
    $p = 37 + 16; $cl = unpack('n', substr($ad, $p, 2))[1]; $p += 2; $cid = substr($ad, $p, $cl); $p += $cl;
    $key = cbor_dec($ad, $p); $pem = cose_a_pem($key); if (!$pem) throw new Exception('Tipo de llave no compatible (se aceptan ES256 y RS256).');
    return ['id' => b64u_enc($cid), 'pem' => $pem, 'cnt' => $info['cnt'], 'alg' => $key[3]];
}
// Verificación al ingresar: devuelve el id de la credencial usada (y actualiza el contador)
function wa_verificar($uid, $in, &$lista, $exigirUV = false) {
    $esp = wa_desafio_tomar($uid, 'ing'); $id = (string) ($in['id'] ?? ''); $idx = -1;
    foreach ($lista as $i => $c) if (hash_equals($c['id'], $id)) $idx = $i;
    if ($idx < 0) throw new Exception('Esa llave no está registrada en su cuenta.');
    $cdj = b64u_dec($in['clientDataJSON'] ?? ''); wa_cliente($cdj, 'webauthn.get', $esp);
    $ad = b64u_dec($in['authenticatorData'] ?? ''); $info = wa_authdata($ad);
    if ($exigirUV && !($info['flags'] & 4)) throw new Exception('La passkey no verificó su identidad (huella, rostro o PIN). Inténtelo de nuevo.');
    $ok = openssl_verify($ad . hash('sha256', $cdj, true), b64u_dec($in['signature'] ?? ''), $lista[$idx]['pem'], OPENSSL_ALGO_SHA256) === 1;
    if (!$ok) throw new Exception('La firma de la llave no es válida.');
    $viejo = (int) ($lista[$idx]['cnt'] ?? 0); if ($info['cnt'] !== 0 || $viejo !== 0) { if ($info['cnt'] <= $viejo) throw new Exception('Llave rechazada (contador repetido).'); }
    $lista[$idx]['cnt'] = $info['cnt']; $lista[$idx]['uso'] = time();
    return $id;
}
function passkeys_de($uid) { $l = json_decode((string) ajuste('passkeys:' . $uid, '[]'), true); return is_array($l) ? $l : []; }
function passkeys_guardar($uid, $l) { ajuste_guardar('passkeys:' . $uid, json_encode(array_values($l))); }
