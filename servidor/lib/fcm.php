<?php
/* 1.9.7: Notificaciones push en la app nativa de Android con Firebase Cloud Messaging (FCM, API HTTP v1).
   Cada empresa usa su propio proyecto de Firebase y lo configura en Integraciones → Notificaciones push:
     - google-services.json (datos públicos de la app: proyecto, app, clave de API y remitente) → ajuste «fcm_app»;
       la app nativa los pide al servidor y arranca Firebase con ellos (el mismo APK sirve para cualquier empresa);
     - clave de la cuenta de servicio (JSON con clave privada) → secreto cifrado «fcm_cuenta» en config.local.php; nunca vuelve al navegador.
   El servidor solo se conecta a oauth2.googleapis.com y fcm.googleapis.com (nunca a una dirección que venga en el JSON subido).
   RCC_FCM_OAUTH y RCC_FCM_BASE solo se usan en pruebas (Google simulado). */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/seguridad.php';

const FCM_PAQUETE = 'com.rastreocargacritica.app';

function fcm_app() { $a = json_decode((string) ajuste('fcm_app', ''), true); return is_array($a) && !empty($a['projectId']) ? $a : null; }
function fcm_cuenta() { $c = json_decode((string) cfg('fcm_cuenta', ''), true); return is_array($c) && !empty($c['private_key']) && !empty($c['client_email']) ? $c : null; }
function fcm_listo() { $a = fcm_app(); $c = fcm_cuenta(); return $a && $c && ($c['project_id'] ?? '') === $a['projectId']; }

// Lee google-services.json y devuelve los datos públicos que necesita la app (del cliente Android con el paquete de Custodiapp)
const FCM_PAQUETE_NATIVA = 'com.custodiapp.campo'; // 1.9.104: app nativa Custodiapp Ruta
function fcm_leer_google_services($txt) {
    $j = json_decode((string) $txt, true); if (!is_array($j) || empty($j['project_info']['project_id'])) throw new RuntimeException('El archivo no parece un google-services.json de Firebase.');
    $de = function ($paq) use ($j) { foreach ((array) ($j['client'] ?? []) as $c) if (($c['client_info']['android_client_info']['package_name'] ?? '') === $paq) return $c; return null; };
    // 1.9.104: sirve la app anterior (FCM_PAQUETE), la nativa (FCM_PAQUETE_NATIVA) o las dos
    $cl = $de(FCM_PAQUETE); $na = $de(FCM_PAQUETE_NATIVA);
    if (!$cl && !$na) throw new RuntimeException('El google-services.json no tiene una app Android con el paquete ' . FCM_PAQUETE_NATIVA . ' (ni ' . FCM_PAQUETE . '). Agréguela en Firebase y descárguelo de nuevo.');
    $base = $cl ?: $na;
    $o = ['projectId' => (string) $j['project_info']['project_id'], 'senderId' => (string) ($j['project_info']['project_number'] ?? ''), 'appId' => (string) ($base['client_info']['mobilesdk_app_id'] ?? ''), 'apiKey' => (string) ($base['api_key'][0]['current_key'] ?? '')];
    if ($na) { $o['appIdNativa'] = (string) ($na['client_info']['mobilesdk_app_id'] ?? ''); $o['apiKeyNativa'] = (string) ($na['api_key'][0]['current_key'] ?? ''); }
    foreach ($o as $k => $v) if ($v === '' || !preg_match('/^[A-Za-z0-9:._-]{3,200}$/', $v)) throw new RuntimeException('Al google-services.json le falta un dato válido (' . $k . ').');
    return $o;
}
function fcm_leer_cuenta($txt) {
    $j = json_decode((string) $txt, true);
    if (!is_array($j) || ($j['type'] ?? '') !== 'service_account' || empty($j['private_key']) || empty($j['client_email']) || empty($j['project_id'])) throw new RuntimeException('El archivo no parece la clave de una cuenta de servicio de Firebase (Configuración del proyecto → Cuentas de servicio → Generar nueva clave privada).');
    if (!openssl_pkey_get_private((string) $j['private_key'])) throw new RuntimeException('La clave privada de la cuenta de servicio no es válida.');
    return ['type' => 'service_account', 'project_id' => (string) $j['project_id'], 'client_email' => (string) $j['client_email'], 'private_key' => (string) $j['private_key']];
}

function fcm_http($url, $body, array $hdr) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $hdr, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => getenv('RCC_FCM_BASE') ? (CURLPROTO_HTTP | CURLPROTO_HTTPS) : CURLPROTO_HTTPS]);
    $o = (string) curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); return [$c, $o];
}
// Token de acceso OAuth2 (JWT firmado con la cuenta de servicio). Se guarda cifrado ~55 min.
function fcm_acceso($forzar = false) {
    $c = fcm_cuenta(); if (!$c) throw new RuntimeException('Falta la clave de la cuenta de servicio de Firebase.');
    $g = json_decode((string) ajuste('fcm_tok', ''), true);
    if (!$forzar && is_array($g) && ($g['e'] ?? 0) > time() + 60 && ($g['k'] ?? '') === hash('sha256', $c['client_email'])) { $t = descifrar($g['t'] ?? ''); if ($t !== '') return $t; }
    $aud = 'https://oauth2.googleapis.com/token'; $ahora = time();
    $h = b64u_enc(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])); $p = b64u_enc(json_encode(['iss' => $c['client_email'], 'scope' => 'https://www.googleapis.com/auth/firebase.messaging', 'aud' => $aud, 'iat' => $ahora, 'exp' => $ahora + 3600]));
    if (!openssl_sign("$h.$p", $sig, openssl_pkey_get_private($c['private_key']), OPENSSL_ALGO_SHA256)) throw new RuntimeException('No se pudo firmar con la clave de Firebase.');
    [$code, $out] = fcm_http(getenv('RCC_FCM_OAUTH') ?: $aud, http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => "$h.$p." . b64u_enc($sig)]), ['Content-Type: application/x-www-form-urlencoded']);
    $j = json_decode($out, true);
    if ($code !== 200 || empty($j['access_token'])) throw new RuntimeException('Google rechazó la clave de la cuenta de servicio (' . $code . '): ' . mb_substr((string) ($j['error_description'] ?? $j['error'] ?? $out), 0, 160));
    ajuste_guardar('fcm_tok', json_encode(['t' => cifrar($j['access_token']), 'e' => $ahora + min(3300, (int) ($j['expires_in'] ?? 3600) - 60), 'k' => hash('sha256', $c['client_email'])]));
    return $j['access_token'];
}
// Envía un aviso a un teléfono. Devuelve el código HTTP como Web Push: 200 = entregado a Google; 404 = token vencido (se borra)
function fcm_enviar($token, array $msg) {
    if (!fcm_listo()) return 503; $a = fcm_app();
    $body = json_encode(['message' => ['token' => $token, 'data' => ['t' => (string) ($msg['t'] ?? ''), 'b' => (string) ($msg['b'] ?? ''), 'u' => (string) ($msg['u'] ?? './'), 'id' => (string) ($msg['id'] ?? '')], 'android' => ['priority' => 'HIGH', 'ttl' => '86400s']]], JSON_UNESCAPED_UNICODE);
    $url = rtrim(getenv('RCC_FCM_BASE') ?: 'https://fcm.googleapis.com', '/') . '/v1/projects/' . rawurlencode($a['projectId']) . '/messages:send';
    for ($i = 0; $i < 2; $i++) {
        [$code, $out] = fcm_http($url, $body, ['Content-Type: application/json', 'Authorization: Bearer ' . fcm_acceso($i > 0)]);
        if ($code === 401 && $i === 0) continue; // token de acceso vencido: se renueva una vez
        if ($code === 404 || ($code === 400 && stripos($out, 'registration token') !== false) || stripos($out, 'UNREGISTERED') !== false) return 404;
        return $code;
    }
    return $code;
}
function fcm_token_ok($t) { return is_string($t) && preg_match('/^[A-Za-z0-9:_-]{20,1000}$/', $t); }
