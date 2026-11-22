<?php
/* 1.9.39: más servidores propios de WhatsApp (no oficiales), además de OpenWA (pedido del dueño: «Integra también WuzAPI,
   Baileys API y Evolution API»). Todos se conectan escaneando un QR, como WhatsApp Web; WhatsApp puede bloquear el número.
   Esta capa deja a la mensajería, al bot y al CRM hablar igual con cualquiera: gw_texto / gw_ubicacion / gw_imagen,
   gw_conectar / gw_estado (estados con los mismos nombres de OpenWA) y gw_a_meta (webhook → formato de Meta).
   - WuzAPI (github.com/asternic/wuzapi, Go + whatsmeow, puerto 8080). Encabezado «Token: <token del usuario>».
     POST /chat/send/text {Phone,Body} · /chat/send/image {Phone,Image:"data:…;base64,…",Caption} ·
     /chat/send/location {Phone,Latitude,Longitude,Name} · GET /session/status {data:{connected,loggedIn}} ·
     GET /session/qr {data:{QRCode}} · POST /session/connect {Subscribe,Immediate} · POST /webhook {webhookURL}.
     El webhook llega en JSON o en formulario (jsonData=…): {type:"Message", event:{Info:{…}, Message:{…}}}.
   - Evolution API v2 (github.com/EvolutionAPI/evolution-api, Node + Baileys, puerto 8080). Encabezado «apikey».
     POST /instance/create · GET /instance/connect/{inst} (base64 del QR) · GET /instance/connectionState/{inst} ·
     POST /message/sendText/{inst} {number,text} · /message/sendMedia/{inst} · /message/sendLocation/{inst} ·
     POST /webhook/set/{inst}. Webhook: {event:"messages.upsert", data:{key:{remoteJid,fromMe,id}, pushName, message}}.
   - Baileys API (github.com/nizarfadlan/baileys-api, continuación de ookamiiixd/baileys-api, puerto 3000; ambos
     archivados). Encabezado «x-api-key» (y Authorization: Bearer). POST /sessions/add {sessionId} (qr) ·
     GET /sessions/{id}/status · POST /{id}/messages/send {jid,type:"number",message}. El webhook se pone en el .env
     de ese servidor (URL_WEBHOOK): copie la dirección que muestra Integraciones.
   El webhook de las tres entra por ?r=gw_webhook&p=<proveedor>&k=<secreto> (secreto «gw_secreto», cifrado). */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/docs.php';
require_once __DIR__ . '/seguridad.php';
require_once __DIR__ . '/openwa.php';

const GW_PROVEEDORES = ['openwa', 'wuzapi', 'evolution', 'baileys'];
const GW_NOMBRE = ['openwa' => 'OpenWA', 'wuzapi' => 'WuzAPI', 'evolution' => 'Evolution API', 'baileys' => 'Baileys API'];
const GW_PREFIJO = ['openwa' => 'owa', 'wuzapi' => 'wuz', 'evolution' => 'evo', 'baileys' => 'bly'];

function gw_wcfg() { if (!function_exists('wa_cfg')) require_once __DIR__ . '/mensajeria.php'; return wa_cfg(); }
// Proveedor no oficial elegido ('' si es la API de Meta)
function gw_prov() { $p = (string) (gw_wcfg()['proveedor'] ?? 'meta'); return in_array($p, GW_PROVEEDORES, true) ? $p : ''; }
function gw_cfg($p = null) {
    $p = $p ?? gw_prov(); $w = gw_wcfg(); $x = GW_PREFIJO[$p] ?? '';
    if ($p === 'openwa') { $c = owa_cfg(); return ['url' => $c['url'], 'inst' => $c['sesion'], 'clave' => $c['clave']]; }
    return ['url' => rtrim((string) ($w[$x . '_url'] ?? ''), '/'), 'inst' => (string) ($w[$x . '_instancia'] ?? ($p === 'wuzapi' ? '' : 'custodiapp')), 'clave' => (string) cfg($x . '_clave', '')];
}
function gw_listo($p = null) {
    $p = $p ?? gw_prov(); if ($p === '') return false; if ($p === 'openwa') return owa_listo() && (bool) cfg('owa_secreto');
    $c = gw_cfg($p); return $c['url'] !== '' && $c['clave'] !== '' && owa_url_ok($c['url']) && ($p === 'wuzapi' || owa_sesion_nombre_ok($c['inst'])) && (bool) cfg('gw_secreto');
}
function gw_secreto() { $s = (string) cfg('gw_secreto', ''); if ($s === '') { $s = bin2hex(random_bytes(24)); if (!cfg_guardar(['gw_secreto' => $s])) throw new RuntimeException('No se pudo guardar config.local.php (permiso de escritura).'); } return $s; }
function gw_webhook_url($p = null) { $p = $p ?? gw_prov(); if ($p === 'openwa') return url_base() . 'api/index.php?r=owa_webhook'; return url_base() . 'api/index.php?r=gw_webhook&p=' . $p . '&k=' . gw_secreto(); }
function gw_secreto_ok($k) { $s = (string) cfg('gw_secreto', ''); return $s !== '' && is_string($k) && hash_equals($s, $k); }

function gw_http($p, $metodo, $ruta, $cuerpo = null) {
    $c = gw_cfg($p); $n = GW_NOMBRE[$p];
    if ($c['url'] === '' || $c['clave'] === '') throw new RuntimeException("Configure la dirección y la clave de $n.");
    if (!owa_url_ok($c['url'])) throw new RuntimeException("La dirección de $n debe ser https con dominio público, o del mismo servidor (http://127.0.0.1:8080).");
    $url = $c['url'] . $ruta; $ch = curl_init($url);
    $hdr = ['Accept: application/json'];
    if ($p === 'wuzapi') $hdr[] = 'Token: ' . $c['clave'];
    elseif ($p === 'evolution') $hdr[] = 'apikey: ' . $c['clave'];
    else { $hdr[] = 'x-api-key: ' . $c['clave']; $hdr[] = 'Authorization: Bearer ' . $c['clave']; }
    if ($cuerpo !== null) $hdr[] = 'Content-Type: application/json';
    $op = [CURLOPT_CUSTOMREQUEST => $metodo, CURLOPT_HTTPHEADER => $hdr, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS];
    if ($cuerpo !== null) $op[CURLOPT_POSTFIELDS] = json_encode($cuerpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!owa_local($url) && getenv('RCC_OWA_PRUEBAS') !== '1') { $fija = url_ip_fija($url, true); if ($fija) $op[CURLOPT_RESOLVE] = $fija; }
    curl_setopt_array($ch, $op); $o = (string) curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); $e = curl_error($ch);
    if ($code === 0) throw new RuntimeException("Sin conexión con $n: " . $e);
    $j = json_decode($o, true); return [$code, is_array($j) ? $j : []];
}
function gw_error($p, $code, $j) {
    $m = $j['message'] ?? $j['error'] ?? ($j['response']['message'] ?? ''); if (is_array($m)) $m = implode(' · ', array_map(fn($x) => is_scalar($x) ? (string) $x : json_encode($x), $m));
    return GW_NOMBRE[$p] . ' respondió ' . $code . ($m !== '' ? ': ' . mb_substr((string) $m, 0, 160) : '') . (in_array($code, [401, 403], true) ? ' (clave o token equivocado)' : '');
}
function gw_ok($p, $r) { [$code, $j] = $r; if ($code < 200 || $code >= 300 || (isset($j['success']) && $j['success'] === false)) throw new RuntimeException(gw_error($p, $code, $j)); return $j; }
function gw_num($tel) { $d = preg_replace('/\D/', '', (string) $tel); if (strlen($d) < 7 || strlen($d) > 15) throw new RuntimeException('Número de WhatsApp no válido.'); return $d; }
function gw_inst($p) { return rawurlencode(gw_cfg($p)['inst']); }
function gw_id_de($p, $j) { // identificador del mensaje enviado según cada servidor
    $id = $j['data']['Id'] ?? $j['data']['id'] ?? $j['key']['id'] ?? $j['data']['key']['id'] ?? $j['id'] ?? $j['messageId'] ?? '';
    return GW_PREFIJO[$p] . ':' . mb_substr((string) (is_scalar($id) ? $id : ''), 0, 150);
}
function bly_enviar($num, array $message) { $s = gw_inst('baileys'); return gw_ok('baileys', gw_http('baileys', 'POST', '/' . $s . '/messages/send', ['jid' => $num, 'type' => 'number', 'message' => $message])); }

/* ---- envío ---- */
function gw_texto($tel, $texto, $p = null) {
    $p = $p ?? gw_prov(); $texto = mb_substr(trim((string) $texto), 0, 4000); if ($texto === '') throw new RuntimeException('Mensaje vacío.');
    if ($p === 'openwa') return 'owa:' . owa_enviar_texto($tel, $texto);
    $n = gw_num($tel);
    if ($p === 'wuzapi') $j = gw_ok($p, gw_http($p, 'POST', '/chat/send/text', ['Phone' => $n, 'Body' => $texto]));
    elseif ($p === 'evolution') $j = gw_ok($p, gw_http($p, 'POST', '/message/sendText/' . gw_inst($p), ['number' => $n, 'text' => $texto]));
    elseif ($p === 'baileys') $j = bly_enviar($n, ['text' => $texto]);
    else throw new RuntimeException('Proveedor de WhatsApp no válido.');
    return gw_id_de($p, $j);
}
function gw_ubicacion($tel, $lat, $lon, $desc = '', $p = null) {
    $p = $p ?? gw_prov(); $lat = (float) $lat; $lon = (float) $lon; $desc = mb_substr((string) $desc, 0, 300);
    if ($p === 'openwa') return 'owa:' . owa_enviar_ubicacion($tel, $lat, $lon, $desc);
    $n = gw_num($tel);
    if ($p === 'wuzapi') $j = gw_ok($p, gw_http($p, 'POST', '/chat/send/location', ['Phone' => $n, 'Latitude' => $lat, 'Longitude' => $lon, 'Name' => $desc]));
    elseif ($p === 'evolution') $j = gw_ok($p, gw_http($p, 'POST', '/message/sendLocation/' . gw_inst($p), ['number' => $n, 'name' => $desc, 'address' => $desc, 'latitude' => $lat, 'longitude' => $lon]));
    else $j = bly_enviar($n, ['location' => ['degreesLatitude' => $lat, 'degreesLongitude' => $lon, 'name' => $desc]]);
    return gw_id_de($p, $j);
}
function gw_imagen($tel, $bytes, $mime, $caption = '', $p = null) {
    $p = $p ?? gw_prov(); $mime = in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) ? $mime : 'image/jpeg'; $caption = mb_substr((string) $caption, 0, 1000);
    if (strlen((string) $bytes) > 15 * 1024 * 1024) throw new RuntimeException('La imagen es demasiado grande para WhatsApp.');
    if ($p === 'openwa') return 'owa:' . owa_enviar_imagen($tel, $bytes, $mime, $caption);
    $n = gw_num($tel); $b64 = base64_encode((string) $bytes);
    if ($p === 'wuzapi') $j = gw_ok($p, gw_http($p, 'POST', '/chat/send/image', ['Phone' => $n, 'Image' => 'data:' . $mime . ';base64,' . $b64, 'Caption' => $caption]));
    elseif ($p === 'evolution') $j = gw_ok($p, gw_http($p, 'POST', '/message/sendMedia/' . gw_inst($p), ['number' => $n, 'mediatype' => 'image', 'mimetype' => $mime, 'caption' => $caption, 'media' => $b64, 'fileName' => 'foto.jpg']));
    else $j = bly_enviar($n, ['image' => ['url' => 'data:' . $mime . ';base64,' . $b64], 'caption' => $caption, 'mimetype' => $mime]);
    return gw_id_de($p, $j);
}

/* ---- conexión y estado (mismos nombres de estado que OpenWA: sin_sesion, initializing, qr_ready, ready, disconnected) ---- */
function gw_qr_ok($q) { $q = (string) $q; if ($q !== '' && !str_starts_with($q, 'data:')) $q = 'data:image/png;base64,' . $q; return preg_match('#^data:image/(png|jpeg|svg\+xml);base64,[A-Za-z0-9+/=]+$#', $q) ? $q : ''; }
function gw_conectar($p = null) {
    $p = $p ?? gw_prov(); if ($p === '') throw new RuntimeException('Elija primero un proveedor de WhatsApp no oficial y guarde.');
    if ($p === 'openwa') return owa_conectar(gw_webhook_url('openwa'));
    $c = gw_cfg($p); if ($p !== 'wuzapi' && !owa_sesion_nombre_ok($c['inst'])) throw new RuntimeException('Nombre de la instancia no válido (letras, números y guion).');
    $url = gw_webhook_url($p);
    if ($p === 'wuzapi') {
        gw_ok($p, gw_http($p, 'POST', '/webhook', ['webhookURL' => $url, 'events' => ['Message', 'ReadReceipt']]));
        [$code, $j] = gw_http($p, 'POST', '/session/connect', ['Subscribe' => ['Message', 'ReadReceipt'], 'Immediate' => true]);
        if (($code < 200 || $code >= 300) && !preg_match('/already connected/i', json_encode($j))) throw new RuntimeException(gw_error($p, $code, $j));
    } elseif ($p === 'evolution') {
        $i = gw_inst($p); [$code, $j] = gw_http($p, 'GET', '/instance/connectionState/' . $i);
        if ($code === 404) gw_ok($p, gw_http($p, 'POST', '/instance/create', ['instanceName' => $c['inst'], 'integration' => 'WHATSAPP-BAILEYS', 'qrcode' => true]));
        elseif ($code < 200 || $code >= 300) throw new RuntimeException(gw_error($p, $code, $j));
        gw_ok($p, gw_http($p, 'POST', '/webhook/set/' . $i, ['webhook' => ['enabled' => true, 'url' => $url, 'byEvents' => false, 'base64' => false, 'events' => ['MESSAGES_UPSERT', 'MESSAGES_UPDATE', 'CONNECTION_UPDATE']]]));
    } else {
        [$code, $j] = gw_http($p, 'GET', '/sessions/' . gw_inst($p) . '/status');
        if ($code === 404) { [$c2, $j2] = gw_http($p, 'POST', '/sessions/add', ['sessionId' => $c['inst']]); if ($c2 < 200 || $c2 >= 300) throw new RuntimeException(gw_error($p, $c2, $j2)); $q = gw_qr_ok($j2['qr'] ?? $j2['data']['qr'] ?? ''); if ($q !== '') return ['estado' => 'qr_ready', 'qr' => $q, 'webhook_manual' => $url]; }
        elseif ($code < 200 || $code >= 300) throw new RuntimeException(gw_error($p, $code, $j));
    }
    $o = gw_estado($p); if ($p === 'baileys') $o['webhook_manual'] = $url; return $o;
}
function gw_estado($p = null) {
    $p = $p ?? gw_prov(); if ($p === '') return ['estado' => 'sin_sesion'];
    if ($p === 'openwa') return owa_estado();
    if ($p === 'wuzapi') {
        $j = gw_ok($p, gw_http($p, 'GET', '/session/status')); $d = (array) ($j['data'] ?? []);
        $con = !empty($d['connected'] ?? $d['Connected'] ?? false); $log = !empty($d['loggedIn'] ?? $d['LoggedIn'] ?? false);
        $o = ['estado' => $log ? 'ready' : ($con ? 'qr_ready' : 'disconnected'), 'telefono' => preg_match('/^(\d{7,15})/', (string) ($d['jid'] ?? ''), $mj) ? $mj[1] : '', 'nombre' => (string) ($d['name'] ?? '')];
        if ($con && !$log) { [$c2, $q] = gw_http($p, 'GET', '/session/qr'); $qr = $c2 === 200 ? gw_qr_ok($q['data']['QRCode'] ?? '') : ''; if ($qr !== '') $o['qr'] = $qr; else $o['estado'] = 'initializing'; }
        return $o;
    }
    if ($p === 'evolution') {
        [$code, $j] = gw_http($p, 'GET', '/instance/connectionState/' . gw_inst($p));
        if ($code === 404) return ['estado' => 'sin_sesion']; if ($code < 200 || $code >= 300) throw new RuntimeException(gw_error($p, $code, $j));
        $s = (string) ($j['instance']['state'] ?? $j['state'] ?? '');
        if ($s === 'open') return ['estado' => 'ready'];
        [$c2, $q] = gw_http($p, 'GET', '/instance/connect/' . gw_inst($p)); $qr = $c2 >= 200 && $c2 < 300 ? gw_qr_ok($q['base64'] ?? $q['qrcode']['base64'] ?? '') : '';
        return $qr !== '' ? ['estado' => 'qr_ready', 'qr' => $qr, 'codigo' => mb_substr((string) ($q['pairingCode'] ?? ''), 0, 20)] : ['estado' => $s === 'connecting' ? 'initializing' : 'disconnected'];
    }
    [$code, $j] = gw_http($p, 'GET', '/sessions/' . gw_inst($p) . '/status');
    if ($code === 404) return ['estado' => 'sin_sesion']; if ($code < 200 || $code >= 300) throw new RuntimeException(gw_error($p, $code, $j));
    $s = strtolower((string) ($j['status'] ?? $j['data']['status'] ?? ''));
    $o = ['estado' => in_array($s, ['authenticated', 'connected', 'open'], true) ? 'ready' : (in_array($s, ['connecting', 'qr'], true) ? 'qr_ready' : ($s === 'disconnected' ? 'disconnected' : 'initializing'))];
    $qr = gw_qr_ok($j['qr'] ?? $j['data']['qr'] ?? ''); if ($qr !== '' && $o['estado'] !== 'ready') { $o['estado'] = 'qr_ready'; $o['qr'] = $qr; }
    return $o;
}

/* ---- webhook → formato de Meta (para el CRM y el bot) ---- */
function gw_meta_msj($p, $num, $id, $ts, $nom, array $m) {
    $num = preg_replace('/\D/', '', (string) $num); if (strlen($num) < 7 || strlen($num) > 15 || (string) $id === '') return null;
    $m = array_merge(['from' => $num, 'id' => GW_PREFIJO[$p] . ':' . mb_substr((string) $id, 0, 150), 'timestamp' => (string) ((int) $ts ?: time())], $m);
    return ['entry' => [['changes' => [['value' => ['contacts' => [['wa_id' => $num, 'profile' => ['name' => mb_substr((string) $nom, 0, 80)]]], 'messages' => [$m]]]]]]];
}
function gw_meta_estado($p, array $L) { // [[id, estado]]
    $s = []; foreach ($L as [$id, $st]) if ((string) $id !== '' && in_array($st, ['sent', 'delivered', 'read', 'failed'], true)) $s[] = ['id' => GW_PREFIJO[$p] . ':' . mb_substr((string) $id, 0, 150), 'status' => $st];
    return $s ? ['entry' => [['changes' => [['value' => ['statuses' => $s]]]]]] : null;
}
// Contenido de un mensaje de WhatsApp (protobuf de Baileys/whatsmeow en JSON) → campos de Meta
function gw_contenido(array $msg) {
    foreach (['ephemeralMessage', 'viewOnceMessage', 'viewOnceMessageV2', 'documentWithCaptionMessage'] as $k) if (isset($msg[$k]['message']) && is_array($msg[$k]['message'])) $msg = $msg[$k]['message'];
    if (isset($msg['conversation']) && (string) $msg['conversation'] !== '') return ['type' => 'text', 'text' => ['body' => (string) $msg['conversation']]];
    if (isset($msg['extendedTextMessage']['text'])) return ['type' => 'text', 'text' => ['body' => (string) $msg['extendedTextMessage']['text']]];
    foreach (['locationMessage', 'liveLocationMessage'] as $k) if (isset($msg[$k])) { $l = (array) $msg[$k]; return ['type' => 'location', 'location' => ['latitude' => (float) ($l['degreesLatitude'] ?? 0), 'longitude' => (float) ($l['degreesLongitude'] ?? 0), 'name' => (string) ($l['name'] ?? $l['address'] ?? $l['caption'] ?? 'Ubicación')]]; }
    foreach (['imageMessage' => 'image', 'videoMessage' => 'video', 'audioMessage' => 'audio', 'documentMessage' => 'document', 'stickerMessage' => 'sticker'] as $k => $t) if (isset($msg[$k])) return ['type' => $t, $t => ['caption' => (string) ($msg[$k]['caption'] ?? '')]];
    if (isset($msg['buttonsResponseMessage']['selectedButtonId'])) return ['type' => 'text', 'text' => ['body' => (string) $msg['buttonsResponseMessage']['selectedButtonId']]];
    if (isset($msg['listResponseMessage']['singleSelectReply']['selectedRowId'])) return ['type' => 'text', 'text' => ['body' => (string) $msg['listResponseMessage']['singleSelectReply']['selectedRowId']]];
    return null;
}
// Número de un JID: solo chats personales (no grupos, difusión ni estados). «57300…:12@s.whatsapp.net» → 57300…
function gw_jid_num($jid) { $j = (string) $jid; if (!preg_match('/^(\d{7,15})(?::\d+)?@(s\.whatsapp\.net|c\.us)$/', $j, $m)) return ''; return $m[1]; }
// Mensaje con la forma de Baileys (Evolution y Baileys API): {key:{remoteJid,fromMe,id,remoteJidAlt?}, message, pushName, messageTimestamp}
function gw_baileys_msj($p, array $d) {
    $k = (array) ($d['key'] ?? []); if (!empty($k['fromMe'])) return null;
    $num = gw_jid_num($k['remoteJid'] ?? ''); if ($num === '') $num = gw_jid_num($k['remoteJidAlt'] ?? $k['senderPn'] ?? $d['sender'] ?? ''); if ($num === '') return null;
    $c = gw_contenido((array) ($d['message'] ?? [])); if (!$c) return null;
    $ts = $d['messageTimestamp'] ?? time(); if (is_array($ts)) $ts = $ts['low'] ?? time();
    return gw_meta_msj($p, $num, $k['id'] ?? '', $ts, $d['pushName'] ?? '', $c);
}
function gw_baileys_st($s) {
    if (is_numeric($s)) return [0 => 'failed', 1 => 'sent', 2 => 'sent', 3 => 'delivered', 4 => 'read', 5 => 'read'][(int) $s] ?? '';
    return ['ERROR' => 'failed', 'PENDING' => 'sent', 'SERVER_ACK' => 'sent', 'DELIVERY_ACK' => 'delivered', 'READ' => 'read', 'PLAYED' => 'read'][strtoupper((string) $s)] ?? '';
}
// $raw: cuerpo; $form: campos de formulario (WuzAPI en modo «form» manda jsonData=…). Devuelve lista de cuerpos estilo Meta.
function gw_a_meta($p, $raw, array $form = []) {
    $j = json_decode((string) $raw, true); if (!is_array($j) && isset($form['jsonData'])) $j = json_decode((string) $form['jsonData'], true); if (!is_array($j)) return [];
    $out = [];
    if ($p === 'wuzapi') {
        $t = (string) ($j['type'] ?? ''); $e = (array) ($j['event'] ?? []);
        if ($t === 'Message') {
            $in = (array) ($e['Info'] ?? []); if (!empty($in['IsFromMe']) || !empty($in['IsGroup'])) return [];
            $num = gw_jid_num($in['Sender'] ?? ''); if ($num === '') $num = gw_jid_num($in['SenderAlt'] ?? $in['Chat'] ?? ''); if ($num === '') return [];
            $c = gw_contenido((array) ($e['Message'] ?? [])); $ts = $in['Timestamp'] ?? ''; $ts = is_numeric($ts) ? (int) $ts : (strtotime((string) $ts) ?: time());
            if ($c && ($m = gw_meta_msj($p, $num, $in['ID'] ?? $in['Id'] ?? '', $ts, $in['PushName'] ?? '', $c))) $out[] = $m;
        } elseif ($t === 'ReadReceipt') {
            $st = strtolower((string) ($e['Type'] ?? $j['state'] ?? '')); $st = in_array($st, ['read', 'read-self', 'played'], true) ? 'read' : ($st === '' || $st === 'delivered' ? 'delivered' : '');
            if ($st && ($m = gw_meta_estado($p, array_map(fn($id) => [$id, $st], (array) ($e['MessageIDs'] ?? $e['MessageIds'] ?? []))))) $out[] = $m;
        } elseif (in_array($t, ['Connected', 'LoggedOut', 'Disconnected'], true)) ajuste_guardar('gw_ultimo_estado', json_encode(['t' => time(), 'p' => $p, 'estado' => $t]));
        return $out;
    }
    // Evolution: {event:"messages.upsert", data:{…}} · Baileys API: {event, data:[…]} o {event, data:{messages:[…]}}
    $ev = strtolower(str_replace('_', '.', (string) ($j['event'] ?? $j['type'] ?? ''))); $d = $j['data'] ?? [];
    $lista = is_array($d) && array_is_list($d) ? $d : (isset($d['messages']) && is_array($d['messages']) ? $d['messages'] : [$d]);
    if ($ev === 'messages.upsert') { foreach ($lista as $x) if (is_array($x) && ($m = gw_baileys_msj($p, $x))) $out[] = $m; }
    elseif ($ev === 'messages.update') {
        $L = []; foreach ($lista as $x) { if (!is_array($x)) continue; if (!empty($x['fromMe'] ?? $x['key']['fromMe'] ?? true) === false) continue;
            $id = $x['keyId'] ?? $x['key']['id'] ?? $x['messageId'] ?? ''; $st = gw_baileys_st($x['status'] ?? $x['update']['status'] ?? ''); if ($st) $L[] = [$id, $st]; }
        if ($m = gw_meta_estado($p, $L)) $out[] = $m;
    } elseif ($ev === 'connection.update') ajuste_guardar('gw_ultimo_estado', json_encode(['t' => time(), 'p' => $p, 'estado' => (string) ($d['state'] ?? $d['connection'] ?? '')]));
    return $out;
}

// Cuerpo de la API de Meta (lo que arman el bot y el CRM) → texto por el servidor elegido. Devuelve [código, json estilo Meta].
function gw_desde_meta(array $b) {
    $p = gw_prov(); $to = (string) ($b['to'] ?? ''); $t = (string) ($b['type'] ?? 'text');
    if ($t === 'text') $txt = (string) ($b['text']['body'] ?? '');
    elseif ($t === 'interactive') { // botones y listas del bot: como texto con las opciones numeradas
        $i = (array) ($b['interactive'] ?? []); $txt = (string) ($i['body']['text'] ?? ''); $op = [];
        foreach ((array) ($i['action']['buttons'] ?? []) as $x) $op[] = ($x['reply']['id'] ?? '') . ' · ' . ($x['reply']['title'] ?? '');
        foreach ((array) ($i['action']['sections'] ?? []) as $sec) foreach ((array) ($sec['rows'] ?? []) as $x) $op[] = ($x['id'] ?? '') . ' · ' . ($x['title'] ?? '');
        if ($op) $txt .= "\n\n" . implode("\n", array_filter($op, fn($x) => trim($x, ' ·') !== ''));
    } else throw new RuntimeException('Con ' . (GW_NOMBRE[$p] ?? 'este proveedor') . ' no se usan plantillas de Meta: escriba el mensaje como texto.');
    return [201, json_encode(['messages' => [['id' => gw_texto($to, $txt, $p)]]])];
}
