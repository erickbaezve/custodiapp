<?php
/* 1.8.1: Notificaciones push (Web Push) para custodios y choferes (pedido del dueño).
   Sin librerías: firma VAPID (ES256, RFC 8292) y cifrado del mensaje aes128gcm (RFC 8291) con OpenSSL de PHP.
   Llegan aunque la app web instalada esté cerrada (Android/Chrome/Edge/Firefox; iPhone con iOS 16.4+ y la app añadida a inicio).
   Las suscripciones solo se aceptan hacia los servicios push conocidos (evita que el servidor llame a direcciones arbitrarias). */
require_once __DIR__ . '/db.php';

const PUSH_HOSTS = ['fcm.googleapis.com', 'android.googleapis.com', 'updates.push.services.mozilla.com', 'push.services.mozilla.com', 'web.push.apple.com', 'notify.windows.com', 'push.apple.com'];

function push_esquema() {
    static $h = false; if ($h) return; $h = true; if (ajuste('push_esq', '') === '2') return; // 1.9.0: «2» agrega push_listas
    $my = !es_sqlite(); $t = $my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''; $ai = $my ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    foreach (["CREATE TABLE IF NOT EXISTS push_subs (id $ai, usuario_id VARCHAR(40) NOT NULL, endpoint VARCHAR(600) NOT NULL, p256dh VARCHAR(120) NOT NULL, auth VARCHAR(40) NOT NULL, agente VARCHAR(160) NULL, creado BIGINT NOT NULL, ultimo BIGINT NULL)$t",
              "CREATE TABLE IF NOT EXISTS push_listas (id VARCHAR(24) PRIMARY KEY, nombre VARCHAR(120) NOT NULL, ids TEXT NOT NULL, creado BIGINT NOT NULL)$t",
              "CREATE TABLE IF NOT EXISTS push_envios (id $ai, t BIGINT NOT NULL, autor VARCHAR(40) NULL, grupo VARCHAR(20) NOT NULL, titulo VARCHAR(120) NOT NULL, texto VARCHAR(500) NULL, personas INT NOT NULL DEFAULT 0, ok INT NOT NULL DEFAULT 0, fallos INT NOT NULL DEFAULT 0)$t"] as $sql) db()->exec($sql);
    ajuste_guardar('push_esq', '2');
}
require_once __DIR__ . '/seguridad.php'; // b64u_enc / b64u_dec
function b64u($s) { return b64u_enc($s); }
function push_raw_pub($key) { $x = openssl_pkey_get_details($key)['ec']; return "\x04" . str_pad($x['x'], 32, "\0", STR_PAD_LEFT) . str_pad($x['y'], 32, "\0", STR_PAD_LEFT); }
// Punto P-256 sin comprimir (65 bytes) → clave pública PEM
function push_pem_pub($raw) { return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $raw), 64, "\n") . "-----END PUBLIC KEY-----\n"; }
// Claves VAPID del servidor: se crean una vez y se guardan en ajustes (la privada nunca sale del servidor)
function push_vapid() {
    $v = json_decode((string) ajuste('push_vapid', ''), true);
    if (!is_array($v) || empty($v['priv'])) {
        $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]); if (!$k) throw new RuntimeException('OpenSSL no pudo crear las claves de notificaciones.');
        openssl_pkey_export($k, $pem); $v = ['priv' => $pem, 'pub' => b64u(push_raw_pub($k))]; ajuste_guardar('push_vapid', json_encode($v));
    }
    return $v;
}
function push_der_a_raw($der) {
    // firma ECDSA en DER (SEQUENCE{INTEGER r, INTEGER s}) → r||s de 32 bytes cada uno (formato JWS)
    $p = 2; if (ord($der[1]) & 0x80) $p += ord($der[1]) & 0x7f; $o = '';
    for ($i = 0; $i < 2; $i++) { $p++; $l = ord($der[$p]); $p++; $n = substr($der, $p, $l); $p += $l; $o .= str_pad(ltrim($n, "\0"), 32, "\0", STR_PAD_LEFT); }
    return $o;
}
function push_jwt($aud) {
    $v = push_vapid(); $sub = rtrim((string) cfg('url_publica', ''), '/'); if (!preg_match('#^https://#', $sub)) $sub = 'mailto:avisos@' . preg_replace('/:\d+$/', '', function_exists('host_peticion') ? host_peticion() : 'localhost');
    $h = b64u(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])); $c = b64u(json_encode(['aud' => $aud, 'exp' => time() + 12 * 3600, 'sub' => $sub]));
    if (!openssl_sign("$h.$c", $sig, openssl_pkey_get_private($v['priv']), OPENSSL_ALGO_SHA256)) throw new RuntimeException('No se pudo firmar la notificación.');
    return "$h.$c." . b64u(push_der_a_raw($sig));
}
// Cifra el mensaje para una suscripción (RFC 8291, aes128gcm, un solo registro)
function push_cifrar($texto, $p256dh, $auth) {
    $ua = b64u_dec($p256dh); $au = b64u_dec($auth); if (strlen($ua) !== 65 || strlen($au) < 16) throw new RuntimeException('Suscripción con claves inválidas.');
    $as = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]); $asPub = push_raw_pub($as);
    $sec = openssl_pkey_derive(openssl_pkey_get_public(push_pem_pub($ua)), $as); if ($sec === false) throw new RuntimeException('No se pudo cifrar la notificación.');
    $ikm = hash_hkdf('sha256', $sec, 32, "WebPush: info\0" . $ua . $asPub, $au);
    $salt = random_bytes(16);
    $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
    $ct = openssl_encrypt($texto . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);
    return $salt . pack('N', 4096) . chr(65) . $asPub . $ct . $tag;
}
function push_host_ok($url) {
    // 1.8.7 (auditoría interna): formato estricto antes de confiar en parse_url. Sin «@», «\\», «#», espacios ni puerto, y el host escrito
    // tiene que ser el mismo que lee PHP: así un enlace como https://malo.com\@fcm.googleapis.com/ no engaña al filtro (SSRF).
    $url = (string) $url;
    if (strlen($url) > 600 || !preg_match('#^https://([a-z0-9.-]+)(/[A-Za-z0-9._~:/?=&%+!$,;*()\[\]-]*)?$#i', $url, $m)) return false;
    $h = strtolower(rtrim($m[1], '.')); $p = parse_url($url);
    if (!$p || strtolower((string) ($p['host'] ?? '')) !== strtolower($m[1]) || isset($p['port']) || isset($p['user']) || isset($p['pass'])) return false;
    foreach (PUSH_HOSTS as $x) if ($h === $x || str_ends_with($h, '.' . $x)) return true; return false;
}

// Envía a una suscripción; devuelve el código HTTP (201 = entregado al servicio push; 404/410 = suscripción vencida)
function push_enviar_sub($s, array $msg) {
    // 1.9.7: teléfonos con la app nativa de Android (Firebase Cloud Messaging)
    if (str_starts_with((string) $s['endpoint'], 'fcm:')) { require_once __DIR__ . '/fcm.php'; return fcm_enviar(substr($s['endpoint'], 4), $msg); }
    if (!push_host_ok($s['endpoint'])) return 400;
    $p = parse_url($s['endpoint']); $aud = 'https://' . $p['host'];
    $body = push_cifrar(json_encode($msg, JSON_UNESCAPED_UNICODE), $s['p256dh'], $s['auth']);
    $ch = curl_init($s['endpoint']);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => ['Content-Type: application/octet-stream', 'Content-Encoding: aes128gcm', 'TTL: 86400', 'Urgency: high', 'Authorization: vapid t=' . push_jwt($aud) . ', k=' . push_vapid()['pub']]]);
    curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    return $code;
}
// Personas del grupo: 'custodios', 'choferes', 'todos' (custodios y choferes) o una lista de ids
function push_destinatarios($grupo, $ids = []) {
    $o = [];
    foreach (q("SELECT id, nombre FROM usuarios WHERE rol='escolta' AND activo=1")->fetchAll() as $u) {
        $ch = !empty((doc_get('perfiles/' . $u['id']) ?: [])['chofer']);
        if ($grupo === 'todos' || ($grupo === 'choferes' && $ch) || ($grupo === 'custodios' && !$ch) || ($grupo === 'personas' && in_array($u['id'], $ids, true))) $o[$u['id']] = ['nombre' => $u['nombre'], 'chofer' => $ch];
    }
    return $o;
}
function push_enviar_grupo($grupo, $ids, $titulo, $texto, $autor) {
    push_esquema(); $P = push_destinatarios($grupo, $ids); $ok = 0; $fallos = 0; $sin = 0; $quitadas = 0;
    $msg = ['t' => mb_substr($titulo, 0, 120), 'b' => mb_substr($texto, 0, 500), 'u' => './', 'id' => bin2hex(random_bytes(4))];
    foreach ($P as $uid => $x) {
        $S = q('SELECT * FROM push_subs WHERE usuario_id=?', [$uid])->fetchAll(); if (!$S) { $sin++; continue; } $alguna = false;
        foreach ($S as $s) {
            try { $c = push_enviar_sub($s, $msg); } catch (Throwable $e) { $c = 0; }
            if ($c >= 200 && $c < 300) { $alguna = true; q('UPDATE push_subs SET ultimo=? WHERE id=?', [ahora_ms(), $s['id']]); }
            elseif ($c === 404 || $c === 410) { q('DELETE FROM push_subs WHERE id=?', [$s['id']]); $quitadas++; }
        }
        $alguna ? $ok++ : $fallos++;
    }
    q('INSERT INTO push_envios (t, autor, grupo, titulo, texto, personas, ok, fallos) VALUES (?,?,?,?,?,?,?,?)', [ahora_ms(), $autor, $grupo, $msg['t'], $msg['b'], count($P), $ok, $fallos + $sin]);
    return ['personas' => count($P), 'ok' => $ok, 'fallos' => $fallos, 'sin_app' => $sin, 'quitadas' => $quitadas];
}
