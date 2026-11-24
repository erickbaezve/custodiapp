<?php
/* 1.9.9: WhatsApp por OpenWA (https://github.com/rmyndharis/OpenWA, MIT), alternativa a la API oficial de Meta (pedido del dueño).
   OpenWA es un servidor propio (Docker, puerto 2785) que conecta un número de WhatsApp escaneando un QR, como WhatsApp Web.
   NO es oficial: WhatsApp puede bloquear el número. Use un número dedicado. Sin plantillas ni ventana de 24 h.
   Configuración (Integraciones → WhatsApp → Proveedor «OpenWA»): dirección del servidor OpenWA, clave de API (secreto cifrado
   «owa_clave») y nombre de la sesión. Al «Conectar» se crea/arranca la sesión y se registra el webhook firmado (HMAC-SHA256 del
   cuerpo con el secreto «owa_secreto», encabezado X-OpenWA-Signature: sha256=<hex>) hacia ?r=owa_webhook.
   Rutas usadas (openapi.json de OpenWA): POST /api/sessions · GET /api/sessions/{id} · POST /api/sessions/{id}/start ·
   GET /api/sessions/{id}/qr (qrCode = data URL) · POST /api/sessions/{id}/messages/send-text {chatId,text} → {messageId} ·
   GET/POST/DELETE /api/sessions/{id}/webhooks. Encabezado X-API-Key. */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/docs.php';
require_once __DIR__ . '/seguridad.php';

function owa_es() { if (!function_exists('wa_cfg')) require_once __DIR__ . '/mensajeria.php'; return (wa_cfg()['proveedor'] ?? 'meta') === 'openwa'; }
function owa_cfg() { if (!function_exists('wa_cfg')) require_once __DIR__ . '/mensajeria.php'; $w = wa_cfg(); return ['url' => rtrim((string) ($w['owa_url'] ?? ''), '/'), 'sesion' => (string) ($w['owa_sesion'] ?? ''), 'id' => (string) ajuste('owa_sesion_id', ''), 'clave' => (string) cfg('owa_clave', '')]; }
function owa_listo() { $c = owa_cfg(); return owa_es() && $c['url'] !== '' && $c['clave'] !== '' && $c['sesion'] !== '' && owa_url_ok($c['url']); }
// Dirección del servidor OpenWA: https pública, o el mismo servidor (localhost / 127.0.0.1, instalación típica en el mismo VPS)
function owa_local($u) { $h = strtolower((string) parse_url((string) $u, PHP_URL_HOST)); return in_array($h, ['localhost', '127.0.0.1', '[::1]', '::1'], true); }
function owa_url_ok($u) {
    if (!preg_match('#^https?://[A-Za-z0-9.\[\]:-]+(:\d{2,5})?(/[A-Za-z0-9._~/-]*)?$#', (string) $u)) return false;
    if (owa_local($u)) return true;
    if (getenv('RCC_OWA_PRUEBAS') === '1') return true; // solo pruebas (OpenWA simulado)
    return stripos($u, 'https://') === 0 && url_ip_fija($u, true) !== null; // fuera del servidor, solo https y dirección pública
}
function owa_sesion_nombre_ok($s) { return (bool) preg_match('/^[A-Za-z0-9-]{1,60}$/', (string) $s); }

function owa_http($metodo, $ruta, $cuerpo = null) {
    $c = owa_cfg(); if ($c['url'] === '' || $c['clave'] === '') throw new RuntimeException('Configure la dirección y la clave de OpenWA.');
    if (!owa_url_ok($c['url'])) throw new RuntimeException('La dirección de OpenWA debe ser https con dominio público, o del mismo servidor (http://127.0.0.1:2785).');
    $url = $c['url'] . $ruta; $ch = curl_init($url);
    $hdr = ['X-API-Key: ' . $c['clave'], 'Accept: application/json'];
    if ($cuerpo !== null) $hdr[] = 'Content-Type: application/json';
    $op = [CURLOPT_CUSTOMREQUEST => $metodo, CURLOPT_HTTPHEADER => $hdr, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS];
    if ($cuerpo !== null) $op[CURLOPT_POSTFIELDS] = json_encode($cuerpo, JSON_UNESCAPED_UNICODE);
    if (!owa_local($url) && getenv('RCC_OWA_PRUEBAS') !== '1') { $fija = url_ip_fija($url, true); if ($fija) $op[CURLOPT_RESOLVE] = $fija; } // conexión a la IP revisada
    curl_setopt_array($ch, $op); $o = (string) curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); $e = curl_error($ch);
    if ($code === 0) throw new RuntimeException('Sin conexión con OpenWA: ' . $e);
    $j = json_decode($o, true); return [$code, is_array($j) ? $j : []];
}
function owa_error($code, $j) { $m = $j['message'] ?? ''; if (is_array($m)) $m = implode(' · ', $m); return 'OpenWA respondió ' . $code . ($m !== '' ? ': ' . mb_substr((string) $m, 0, 160) : '') . ($code === 401 ? ' (clave de API equivocada)' : ''); }
function owa_sid() { $c = owa_cfg(); if ($c['id'] === '') throw new RuntimeException('Toque «Conectar» en Integraciones → WhatsApp para crear la sesión de OpenWA.'); return rawurlencode($c['id']); }

function owa_tel_chat($tel) { $d = preg_replace('/\D/', '', (string) $tel); if (strlen($d) < 7 || strlen($d) > 15) throw new RuntimeException('Número de WhatsApp no válido.'); return $d . '@c.us'; }
function owa_enviar_texto($tel, $texto) {
    $texto = trim((string) $texto); if ($texto === '') throw new RuntimeException('Mensaje vacío.');
    [$code, $j] = owa_http('POST', '/api/sessions/' . owa_sid() . '/messages/send-text', ['chatId' => owa_tel_chat($tel), 'text' => mb_substr($texto, 0, 4000)]);
    if ($code < 200 || $code >= 300) throw new RuntimeException(owa_error($code, $j));
    return (string) ($j['messageId'] ?? '');
}

/* 1.9.38: ubicación (send-location) e imagen con texto (send-image, en base64; OpenWA no acepta archivos sueltos) */
function owa_enviar_ubicacion($tel, $lat, $lon, $desc = '') {
    [$code, $j] = owa_http('POST', '/api/sessions/' . owa_sid() . '/messages/send-location', ['chatId' => owa_tel_chat($tel), 'latitude' => (float) $lat, 'longitude' => (float) $lon, 'description' => mb_substr((string) $desc, 0, 1000)]);
    if ($code < 200 || $code >= 300) throw new RuntimeException(owa_error($code, $j));
    return (string) ($j['messageId'] ?? '');
}
function owa_enviar_imagen($tel, $bytes, $mime, $caption = '') {
    if (strlen((string) $bytes) > 15 * 1024 * 1024) throw new RuntimeException('La imagen es demasiado grande para WhatsApp.');
    [$code, $j] = owa_http('POST', '/api/sessions/' . owa_sid() . '/messages/send-image', ['chatId' => owa_tel_chat($tel), 'base64' => base64_encode((string) $bytes), 'mimetype' => $mime ?: 'image/jpeg', 'filename' => 'foto.jpg', 'caption' => mb_substr((string) $caption, 0, 1000)]);
    if ($code < 200 || $code >= 300) throw new RuntimeException(owa_error($code, $j));
    return (string) ($j['messageId'] ?? '');
}
// Crea (si no existe) y arranca la sesión, y registra el webhook firmado hacia este sistema. Devuelve el estado.
function owa_conectar($urlWebhook) {
    $c = owa_cfg(); if (!owa_sesion_nombre_ok($c['sesion'])) throw new RuntimeException('Nombre de sesión no válido (letras, números y guion).');
    $id = $c['id']; $ses = null;
    if ($id !== '') { [$code, $j] = owa_http('GET', '/api/sessions/' . rawurlencode($id)); if ($code === 200) $ses = $j; elseif ($code !== 404) throw new RuntimeException(owa_error($code, $j)); }
    if (!$ses) { // buscar por nombre o crearla
        [$code, $j] = owa_http('GET', '/api/sessions');
        if ($code === 200) foreach ((array) (array_is_list($j) ? $j : ($j['data'] ?? $j['sessions'] ?? [])) as $x) if (is_array($x) && ($x['name'] ?? '') === $c['sesion']) { $ses = $x; break; }
        if (!$ses) { [$code, $j] = owa_http('POST', '/api/sessions', ['name' => $c['sesion']]); if ($code !== 201 && $code !== 200) throw new RuntimeException(owa_error($code, $j)); $ses = $j; }
        $id = (string) ($ses['id'] ?? ''); if ($id === '') throw new RuntimeException('OpenWA no devolvió el identificador de la sesión.');
        ajuste_guardar('owa_sesion_id', $id);
    }
    if (in_array($ses['status'] ?? '', ['created', 'disconnected', 'failed'], true)) { [$code, $j] = owa_http('POST', '/api/sessions/' . rawurlencode($id) . '/start'); if ($code >= 300) throw new RuntimeException(owa_error($code, $j)); }
    // webhook: se quita el anterior hacia esta dirección y se registra uno nuevo con un secreto nuevo
    [$code, $L] = owa_http('GET', '/api/sessions/' . rawurlencode($id) . '/webhooks');
    if ($code === 200) foreach ((array) (array_is_list($L) ? $L : ($L['data'] ?? [])) as $w) if (is_array($w) && ($w['url'] ?? '') === $urlWebhook && !empty($w['id'])) owa_http('DELETE', '/api/sessions/' . rawurlencode($id) . '/webhooks/' . rawurlencode($w['id']));
    $sec = bin2hex(random_bytes(24));
    [$code, $j] = owa_http('POST', '/api/sessions/' . rawurlencode($id) . '/webhooks', ['url' => $urlWebhook, 'events' => ['message.received', 'message.ack', 'message.failed', 'session.status'], 'secret' => $sec, 'retryCount' => 3]);
    if ($code !== 201 && $code !== 200) throw new RuntimeException('No se pudo registrar el webhook en OpenWA: ' . owa_error($code, $j));
    if (!cfg_guardar(['owa_secreto' => $sec])) throw new RuntimeException('No se pudo guardar config.local.php (permiso de escritura).');
    return owa_estado();
}
function owa_estado() {
    $c = owa_cfg(); if ($c['id'] === '') return ['estado' => 'sin_sesion'];
    [$code, $j] = owa_http('GET', '/api/sessions/' . rawurlencode($c['id']));
    if ($code === 404) { ajuste_guardar('owa_sesion_id', ''); return ['estado' => 'sin_sesion']; }
    if ($code !== 200) throw new RuntimeException(owa_error($code, $j));
    $o = ['estado' => (string) ($j['status'] ?? ''), 'telefono' => (string) ($j['phone'] ?? ''), 'nombre' => (string) ($j['pushName'] ?? ''), 'error' => (string) ($j['lastError'] ?? ''), 'restriccion' => !empty($j['restriction'])];
    if ($o['estado'] === 'qr_ready') { [$c2, $q] = owa_http('GET', '/api/sessions/' . rawurlencode($c['id']) . '/qr'); if ($c2 === 200 && preg_match('#^data:image/(png|jpeg|svg\+xml);base64,[A-Za-z0-9+/=]+$#', (string) ($q['qrCode'] ?? ''))) $o['qr'] = $q['qrCode']; }
    return $o;
}

/* Webhook de OpenWA → mismo formato interno que el de Meta, para que el CRM y el bot no cambien. */
function owa_firma_ok($raw, $sig) { $s = (string) cfg('owa_secreto', ''); return $s !== '' && preg_match('/^sha256=[0-9a-f]{64}$/i', (string) $sig) && hash_equals('sha256=' . hash_hmac('sha256', (string) $raw, $s), strtolower((string) $sig)); }
function owa_a_meta($raw) {
    $j = json_decode((string) $raw, true); if (!is_array($j)) return null; $ev = (string) ($j['event'] ?? ''); $d = (array) ($j['data'] ?? []);
    $tel = function ($w) { return preg_replace('/\D/', '', explode('@', (string) $w)[0]); };
    if ($ev === 'message.received') {
        if (!empty($d['fromMe']) || !empty($d['isGroup']) || !empty($d['isStatusBroadcast'])) return null;
        $from = (string) ($d['from'] ?? ''); $num = str_ends_with($from, '@c.us') || str_ends_with($from, '@s.whatsapp.net') ? $tel($from) : preg_replace('/\D/', '', (string) ($d['senderPhone'] ?? ''));
        if (strlen($num) < 7) return null;
        $tipo = (string) ($d['type'] ?? 'text'); $txt = (string) ($d['body'] ?? '');
        $m = ['from' => $num, 'id' => 'owa:' . mb_substr((string) (is_array($d['id'] ?? null) ? ($d['id']['_serialized'] ?? '') : ($d['id'] ?? $d['messageId'] ?? '')), 0, 150), 'timestamp' => (string) ((int) ($d['timestamp'] ?? time()))];
        if ($tipo === 'chat' || $tipo === 'text' || $txt !== '' && !in_array($tipo, ['image', 'video', 'audio', 'ptt', 'document', 'sticker', 'location'], true)) { $m['type'] = 'text'; $m['text'] = ['body' => $txt]; }
        elseif ($tipo === 'location') { $m['type'] = 'location'; $m['location'] = ['latitude' => $d['location']['latitude'] ?? 0, 'longitude' => $d['location']['longitude'] ?? 0, 'name' => $d['location']['description'] ?? 'Ubicación']; }
        else { $t2 = $tipo === 'ptt' ? 'audio' : $tipo; $m['type'] = in_array($t2, ['image', 'video', 'audio', 'document', 'sticker'], true) ? $t2 : 'text'; if ($m['type'] === 'text') $m['text'] = ['body' => $txt]; else $m[$t2] = ['caption' => $txt]; }
        $nom = (string) ($d['pushName'] ?? $d['senderName'] ?? $d['notifyName'] ?? ($d['contact']['pushname'] ?? '') ?? '');
        return ['entry' => [['changes' => [['value' => ['contacts' => [['wa_id' => $num, 'profile' => ['name' => $nom]]], 'messages' => [$m]]]]]]];
    }
    if ($ev === 'message.ack' || $ev === 'message.failed') {
        $id = (string) ($d['messageId'] ?? (is_array($d['id'] ?? null) ? ($d['id']['_serialized'] ?? '') : ($d['id'] ?? ''))); if ($id === '') return null;
        $st = (string) ($d['status'] ?? ''); if ($st === '') $st = [-1 => 'failed', 1 => 'sent', 2 => 'delivered', 3 => 'read'][(int) ($d['ack'] ?? 0)] ?? '';
        if ($ev === 'message.failed') $st = 'failed'; if (!in_array($st, ['sent', 'delivered', 'read', 'failed'], true)) return null;
        return ['entry' => [['changes' => [['value' => ['statuses' => [['id' => 'owa:' . mb_substr($id, 0, 150), 'status' => $st]]]]]]]];
    }
    if ($ev === 'session.status') ajuste_guardar('owa_ultimo_estado', json_encode(['t' => time(), 'estado' => (string) ($d['status'] ?? $d['state'] ?? '')]));
    return null;
}
// Envío con cuerpo de la API de Meta (lo que arman el bot y el CRM) → texto por OpenWA. Devuelve [código, json estilo Meta].
function owa_desde_meta(array $b) {
    $to = (string) ($b['to'] ?? ''); $t = (string) ($b['type'] ?? 'text');
    if ($t === 'text') $txt = (string) ($b['text']['body'] ?? '');
    elseif ($t === 'interactive') { // botones y listas del bot: como texto con las opciones numeradas
        $i = (array) ($b['interactive'] ?? []); $txt = (string) ($i['body']['text'] ?? ''); $op = [];
        foreach ((array) ($i['action']['buttons'] ?? []) as $x) $op[] = ($x['reply']['id'] ?? '') . ' · ' . ($x['reply']['title'] ?? '');
        foreach ((array) ($i['action']['sections'] ?? []) as $sec) foreach ((array) ($sec['rows'] ?? []) as $x) $op[] = ($x['id'] ?? '') . ' · ' . ($x['title'] ?? '');
        if ($op) $txt .= "\n\n" . implode("\n", array_filter($op, fn($x) => trim($x, ' ·') !== ''));
    } else throw new RuntimeException('Con OpenWA no se usan plantillas de Meta: escriba el mensaje como texto.');
    $id = owa_enviar_texto($to, $txt);
    return [201, json_encode(['messages' => [['id' => 'owa:' . $id]]])];
}
// Texto de los avisos automáticos (inicio, entrega, reenvío) que con Meta van como plantillas aprobadas
function owa_texto_plantilla($plantilla, array $p) {
    $w = wa_cfg(); $tipo = ''; foreach ((array) ($w['plantillas'] ?? []) as $k => $pl) if (($pl['nombre'] ?? '') === $plantilla) $tipo = $k;
    $emp = mb_substr((string) (((doc_get('config/general') ?: [])['marca']['nombre']) ?? 'Sala de control'), 0, 40) ?: 'Sala de control';
    [$nom, $g, $ruta, $x] = array_pad(array_map('strval', $p), 4, '');
    $h = 'Hola ' . ($nom !== '' ? $nom : 'cliente') . '. ';
    if ($tipo === 'entrega') return $h . "$emp: su carga guía $g fue entregada ($ruta) · $x. Gracias por confiar en nosotros.";
    if ($tipo === 'reenvio') return $h . "$emp: reporte de su carga guía $g ($ruta): $x.";
    if ($tipo === 'inicio') return $h . "$emp: su carga guía $g salió ($ruta) · $x. Le avisaremos al entregarla.";
    return $h . "$emp: " . implode(' · ', array_filter([$g, $ruta, $x]));
}
