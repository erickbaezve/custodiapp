<?php
/* 1.9.44: Telegram con una CUENTA NORMAL (API completa MTProto, no un bot), pedido del dueño: «integrar la API de Telegram,
   no solamente el bot, para tener todos los chats, grupos y demás, y poder escribir a personas aunque no hayan escrito».
   Se conecta a un TelegramApiServer propio (github.com/xtrime-ru/TelegramApiServer, MIT, sobre MadelineProto; Docker,
   puerto 9503, solo accesible desde el mismo servidor o con usuario y clave). Rutas: /api/<método> (o /api/users/<sesión>/
   <método>), POST JSON; respuesta {"success":true,"response":…}. Inicio de sesión: phoneLogin(phone) → completePhoneLogin(code)
   → complete2falogin(password). Avisos: setWebhook(url) hacia ?r=tgu_webhook&k=<secreto>. Lectura: messages.getDialogs,
   messages.getHistory; envío: messages.sendMessage; primer contacto por número: contacts.importContacts.
   Identificador de cada chat: el id estilo Bot API (persona = id, grupo = -id, canal/supergrupo = -100…id).
   Riesgos: quien tenga la sesión ve todos los chats de esa cuenta; escribir en masa a desconocidos hace que Telegram la
   limite. Por eso: solo coordinador y operador, tope diario de contactos nuevos y espera mínima entre ellos. */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/docs.php';
require_once __DIR__ . '/seguridad.php';
require_once __DIR__ . '/openwa.php'; // owa_url_ok / owa_local: mismas reglas de dirección (mismo servidor o https pública)

function tgu_cfg() {
    if (!function_exists('msg_cfg')) require_once __DIR__ . '/mensajeria.php';
    $c = msg_cfg()['tgu'] ?? []; $c = is_array($c) ? $c : [];
    return array_merge(['activo' => false, 'url' => '', 'usuario' => '', 'sesion' => '', 'tope_nuevos' => 30, 'espera_nuevos' => 20], $c);
}
function tgu_listo() { $c = tgu_cfg(); return !empty($c['activo']) && $c['url'] !== '' && owa_url_ok(rtrim($c['url'], '/')); }
function tgu_sesion_ok($s) { return $s === '' || (bool) preg_match('#^[A-Za-z0-9_-]{1,40}(/[A-Za-z0-9_-]{1,40})?$#', (string) $s); }

function tgu_http($metodo, array $params = []) {
    $c = tgu_cfg(); $base = rtrim((string) $c['url'], '/');
    if ($base === '') throw new RuntimeException('Configure la dirección de TelegramApiServer en Integraciones.');
    if (!owa_url_ok($base)) throw new RuntimeException('La dirección de TelegramApiServer debe ser del mismo servidor (http://127.0.0.1:9503) o https con dominio público.');
    if (!preg_match('/^[A-Za-z0-9_.]{2,60}$/', $metodo)) throw new RuntimeException('Método no válido.');
    $ses = (string) $c['sesion']; if (!tgu_sesion_ok($ses)) throw new RuntimeException('Nombre de sesión no válido.');
    $url = $base . '/api/' . ($ses !== '' ? (str_contains($ses, '/') ? $ses : 'users/' . $ses) . '/' : '') . $metodo;
    $ch = curl_init($url); $hdr = ['Accept: application/json', 'Content-Type: application/json'];
    $op = [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($params ?: new stdClass(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), CURLOPT_HTTPHEADER => $hdr, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 40, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS];
    if ((string) $c['usuario'] !== '' && cfg('tgu_clave')) { $op[CURLOPT_HTTPAUTH] = CURLAUTH_BASIC; $op[CURLOPT_USERPWD] = $c['usuario'] . ':' . cfg('tgu_clave'); }
    if (!owa_local($url) && getenv('RCC_OWA_PRUEBAS') !== '1') { $fija = url_ip_fija($url, true); if ($fija) $op[CURLOPT_RESOLVE] = $fija; }
    curl_setopt_array($ch, $op); $o = (string) curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); $e = curl_error($ch);
    if ($code === 0) throw new RuntimeException('Sin conexión con TelegramApiServer: ' . $e);
    $j = json_decode($o, true);
    if ($code === 401 || $code === 403) throw new RuntimeException('TelegramApiServer rechazó el acceso (' . $code . '): revise el usuario y la clave, o que la dirección de este servidor esté permitida (IP_WHITELIST).');
    if (!is_array($j)) throw new RuntimeException('TelegramApiServer respondió ' . $code . ' sin datos.');
    if (array_key_exists('success', $j) && !$j['success']) {
        $m = ''; foreach ((array) ($j['errors'] ?? []) as $x) $m .= (is_array($x) ? ($x['message'] ?? json_encode($x)) : (string) $x) . ' ';
        throw new RuntimeException(tgu_error_txt(trim($m) ?: ('error ' . $code)));
    }
    return array_key_exists('response', $j) ? $j['response'] : $j;
}
function tgu_error_txt($m) {
    $m = mb_substr((string) $m, 0, 220);
    if (stripos($m, 'PHONE_CODE_INVALID') !== false) return 'El código no es correcto.';
    if (stripos($m, 'PHONE_CODE_EXPIRED') !== false) return 'El código venció: pida otro.';
    if (stripos($m, 'PASSWORD_HASH_INVALID') !== false) return 'La contraseña de dos pasos no es correcta.';
    if (stripos($m, 'PEER_FLOOD') !== false) return 'Telegram limitó esta cuenta por escribir a muchas personas nuevas. Espere y escriba solo a quien lo espera.';
    if (stripos($m, 'FLOOD_WAIT') !== false) return 'Telegram pide esperar antes de volver a intentar (' . $m . ').';
    if (stripos($m, 'USER_PRIVACY_RESTRICTED') !== false) return 'La privacidad de esa persona no permite que le escriban o la agreguen.';
    if (stripos($m, 'CHAT_WRITE_FORBIDDEN') !== false) return 'Esta cuenta no puede escribir en ese grupo o canal.';
    return 'Telegram: ' . $m;
}

/* ---- estado e inicio de sesión ---- */
function tgu_yo() { try { $r = tgu_http('getSelf'); } catch (RuntimeException $e) { if (stripos($e->getMessage(), 'Sin conexión') !== false || stripos($e->getMessage(), 'rechazó') !== false) throw $e; return null; }
    if (!is_array($r) || empty($r['id'])) return null;
    return ['id' => (string) $r['id'], 'nombre' => trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')), 'usuario' => (string) ($r['username'] ?? ''), 'telefono' => (string) ($r['phone'] ?? '')]; }
function tgu_estado() {
    $c = tgu_cfg(); if ($c['url'] === '') return ['estado' => 'sin_configurar'];
    $yo = tgu_yo(); $paso = (string) ajuste('tgu_paso', '');
    if ($yo) { if ($paso !== '') ajuste_guardar('tgu_paso', ''); return ['estado' => 'conectado', 'cuenta' => $yo, 'webhook' => (string) ajuste('tgu_webhook_ok', '') === '1']; }
    return ['estado' => $paso === 'codigo' ? 'esperando_codigo' : ($paso === '2fa' ? 'esperando_clave' : 'sin_sesion')];
}
function tgu_login($paso, $valor) {
    $valor = trim((string) $valor);
    if ($paso === 'telefono') { $t = '+' . preg_replace('/\D/', '', $valor); if (strlen($t) < 8) throw new RuntimeException('Escriba el número con código de país.'); tgu_http('phoneLogin', ['phone' => $t]); ajuste_guardar('tgu_paso', 'codigo'); return ['estado' => 'esperando_codigo']; }
    if ($paso === 'codigo') { $cod = preg_replace('/\D/', '', $valor); if (strlen($cod) < 4) throw new RuntimeException('Escriba el código que llegó a Telegram.');
        $r = tgu_http('completePhoneLogin', ['code' => $cod]);
        if (is_array($r) && (($r['_'] ?? '') === 'account.password' || !empty($r['has_password']) || ($r['_'] ?? '') === 'account.needPassword')) { ajuste_guardar('tgu_paso', '2fa'); return ['estado' => 'esperando_clave', 'pista' => mb_substr((string) ($r['hint'] ?? ''), 0, 60)]; }
        ajuste_guardar('tgu_paso', ''); return tgu_estado(); }
    if ($paso === 'clave') { if ($valor === '') throw new RuntimeException('Escriba la contraseña de dos pasos.'); tgu_http('complete2falogin', ['password' => $valor]); ajuste_guardar('tgu_paso', ''); return tgu_estado(); }
    throw new RuntimeException('Paso no válido.');
}
function tgu_secreto() { $s = (string) cfg('tgu_secreto', ''); if ($s === '') { $s = bin2hex(random_bytes(24)); if (!cfg_guardar(['tgu_secreto' => $s])) throw new RuntimeException('No se pudo guardar config.local.php (permiso de escritura).'); } return $s; }
function tgu_webhook_url() { return url_base() . 'api/index.php?r=tgu_webhook&k=' . tgu_secreto(); }
function tgu_secreto_ok($k) { $s = (string) cfg('tgu_secreto', ''); return $s !== '' && is_string($k) && hash_equals($s, $k); }
function tgu_registrar_webhook() { tgu_http('setWebhook', ['url' => tgu_webhook_url()]); ajuste_guardar('tgu_webhook_ok', '1'); return true; }

/* ---- base de datos local de chats y mensajes ---- */
function tgu_esquema() {
    static $h = false; if ($h) return; $h = true; if (ajuste('tgu_esq', '') === '1') return;
    $my = !es_sqlite(); $t = $my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''; $ai = $my ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    foreach (["CREATE TABLE IF NOT EXISTS tgu_chats (peer VARCHAR(24) PRIMARY KEY, tipo VARCHAR(10) NOT NULL, titulo VARCHAR(160) NULL, usuario VARCHAR(64) NULL, ultimo BIGINT NOT NULL DEFAULT 0, no_leidos INT NOT NULL DEFAULT 0, resumen VARCHAR(200) NULL, nota TEXT NULL)$t",
              "CREATE TABLE IF NOT EXISTS tgu_mensajes (id $ai, peer VARCHAR(24) NOT NULL, msg_id BIGINT NOT NULL, dir VARCHAR(3) NOT NULL, tipo VARCHAR(16) NOT NULL, texto TEXT NULL, t BIGINT NOT NULL, de VARCHAR(160) NULL, autor VARCHAR(40) NULL)$t",
              "CREATE UNIQUE INDEX IF NOT EXISTS tgu_msg_u ON tgu_mensajes (peer, msg_id)", "CREATE INDEX IF NOT EXISTS tgu_msg_peer ON tgu_mensajes (peer, msg_id)"] as $sql) {
        if ($my && str_starts_with($sql, 'CREATE')) { if (str_contains($sql, 'INDEX')) { $sql = str_replace('IF NOT EXISTS ', '', $sql); try { db()->exec($sql); } catch (Throwable $e) {} continue; } }
        db()->exec($sql);
    }
    ajuste_guardar('tgu_esq', '1');
}
// Peer de MTProto ({_:peerUser,user_id} …) → id estilo Bot API y tipo
function tgu_peer_id($p) {
    if (is_numeric($p)) return [(string) $p, (int) $p > 0 ? 'persona' : (str_starts_with((string) $p, '-100') ? 'canal' : 'grupo')];
    $p = (array) $p; $k = (string) ($p['_'] ?? '');
    if ($k === 'peerUser' || isset($p['user_id'])) return [(string) (int) $p['user_id'], 'persona'];
    if ($k === 'peerChat' || isset($p['chat_id'])) return [(string) (-(int) $p['chat_id']), 'grupo'];
    if ($k === 'peerChannel' || isset($p['channel_id'])) return ['-100' . (int) $p['channel_id'], 'canal'];
    return ['', ''];
}
function tgu_peer_ok($p) { return (bool) preg_match('/^-?\d{1,20}$/', (string) $p); }
// Texto que se guarda de un mensaje (con su tipo)
function tgu_msg_texto(array $m) {
    $tx = (string) ($m['message'] ?? ''); $md = (array) ($m['media'] ?? []); $k = (string) ($md['_'] ?? '');
    if ($k === 'messageMediaGeo' || $k === 'messageMediaGeoLive' || $k === 'messageMediaVenue') { $g = (array) ($md['geo'] ?? []); $lat = round((float) ($g['lat'] ?? 0), 6); $lon = round((float) ($g['long'] ?? 0), 6);
        return ['ubicacion', trim(($k === 'messageMediaVenue' ? ($md['title'] ?? '') . ' ' : '') . '📍 ' . $lat . ', ' . $lon . ' · https://maps.google.com/?q=' . $lat . ',' . $lon . ($tx !== '' ? "\n" . $tx : ''))]; }
    if ($k === 'messageMediaPhoto') return ['foto', '📷 Foto' . ($tx !== '' ? ': ' . $tx : '')];
    if ($k === 'messageMediaDocument') { $mt = (string) ($md['document']['mime_type'] ?? ''); $t = str_starts_with($mt, 'audio/') ? '🎤 Audio' : (str_starts_with($mt, 'video/') ? '🎬 Video' : (str_starts_with($mt, 'image/') ? '🖼 Imagen' : '📎 Archivo'));
        return ['archivo', $t . ($tx !== '' ? ': ' . $tx : '')]; }
    if ($k === 'messageMediaContact') return ['contacto', '👤 Contacto: ' . trim(($md['first_name'] ?? '') . ' ' . ($md['last_name'] ?? '')) . ' ' . ($md['phone_number'] ?? '')];
    if ($k !== '' && $tx === '') return ['otro', '[' . $k . ']'];
    if (($m['_'] ?? '') === 'messageService') return ['servicio', '· ' . str_replace('messageAction', '', (string) ($m['action']['_'] ?? 'acción'))];
    return ['texto', $tx];
}
function tgu_guardar_chat($peer, $tipo, $titulo = null, $usuario = null) {
    tgu_esquema(); $ex = q1('SELECT peer, titulo FROM tgu_chats WHERE peer=?', [$peer]);
    if (!$ex) q('INSERT INTO tgu_chats (peer, tipo, titulo, usuario, ultimo) VALUES (?,?,?,?,?)', [$peer, $tipo, $titulo !== null ? mb_substr($titulo, 0, 160) : null, $usuario ? mb_substr($usuario, 0, 64) : null, 0]);
    elseif ($titulo !== null && $titulo !== '') q('UPDATE tgu_chats SET titulo=?, usuario=COALESCE(?, usuario) WHERE peer=?', [mb_substr($titulo, 0, 160), $usuario ? mb_substr($usuario, 0, 64) : null, $peer]);
}
// Guarda un mensaje de MTProto. Devuelve true si es nuevo. $nombres: id → nombre de quien escribe (grupos)
function tgu_guardar_msg(array $m, array $nombres = [], $autor = null, $contar = true) {
    tgu_esquema(); if (empty($m['id']) || !isset($m['peer_id'])) return false;
    [$peer, $tipo] = tgu_peer_id($m['peer_id']); if ($peer === '') return false;
    $ex = q1('SELECT id FROM tgu_mensajes WHERE peer=? AND msg_id=?', [$peer, (int) $m['id']]); if ($ex) return false;
    [$t, $tx] = tgu_msg_texto($m); $out = !empty($m['out']); $ms = ((int) ($m['date'] ?? time())) * 1000;
    $de = null; if (!$out && $tipo !== 'persona' && isset($m['from_id'])) { [$fid] = tgu_peer_id($m['from_id']); $de = $nombres[$fid] ?? null; }
    tgu_guardar_chat($peer, $tipo);
    try { q('INSERT INTO tgu_mensajes (peer, msg_id, dir, tipo, texto, t, de, autor) VALUES (?,?,?,?,?,?,?,?)', [$peer, (int) $m['id'], $out ? 'out' : 'in', $t, mb_substr($tx, 0, 8000), $ms, $de, $autor]); } catch (Throwable $e) { return false; }
    $c = q1('SELECT ultimo FROM tgu_chats WHERE peer=?', [$peer]);
    if ($ms >= (int) ($c['ultimo'] ?? 0)) q('UPDATE tgu_chats SET ultimo=?, resumen=? WHERE peer=?', [$ms, mb_substr(($de ? $de . ': ' : ($out ? 'Usted: ' : '')) . preg_replace('/\s+/', ' ', $tx), 0, 200), $peer]);
    if (!$out && $contar) q('UPDATE tgu_chats SET no_leidos=no_leidos+1 WHERE peer=?', [$peer]);
    return true;
}
// Nombres de usuarios y títulos de chats que vienen junto a los mensajes (getDialogs / getHistory)
function tgu_indices(array $r) {
    $n = [];
    foreach ((array) ($r['users'] ?? []) as $u) if (isset($u['id'])) { $nom = trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? '')) ?: (string) ($u['username'] ?? ''); $n[(string) $u['id']] = $nom; tgu_guardar_chat_si((string) $u['id'], 'persona', $nom, $u['username'] ?? null); }
    foreach ((array) ($r['chats'] ?? []) as $c) if (isset($c['id'])) { $ch = ($c['_'] ?? '') === 'channel' || ($c['_'] ?? '') === 'channelForbidden'; $id = $ch ? '-100' . (int) $c['id'] : (string) (-(int) $c['id']);
        tgu_guardar_chat_si($id, $ch ? (empty($c['megagroup']) ? 'canal' : 'grupo') : 'grupo', (string) ($c['title'] ?? ''), $c['username'] ?? null); }
    return $n;
}
function tgu_guardar_chat_si($peer, $tipo, $titulo, $usuario) { if (q1('SELECT peer FROM tgu_chats WHERE peer=?', [$peer])) { if ($titulo !== '') q('UPDATE tgu_chats SET titulo=?, tipo=?, usuario=COALESCE(?, usuario) WHERE peer=?', [mb_substr($titulo, 0, 160), $tipo, $usuario ? mb_substr((string) $usuario, 0, 64) : null, $peer]); } }

/* ---- sincronizar (lista de chats y mensajes recientes) ---- */
function tgu_sincronizar($limite = 60) {
    tgu_esquema();
    $r = tgu_http('messages.getDialogs', ['offset_date' => 0, 'offset_id' => 0, 'offset_peer' => ['_' => 'inputPeerEmpty'], 'limit' => max(5, min(100, (int) $limite)), 'hash' => 0]);
    $r = (array) $r; $nuevos = 0; $chats = 0;
    foreach ((array) ($r['dialogs'] ?? []) as $d) { if (!isset($d['peer'])) continue; [$p, $tipo] = tgu_peer_id($d['peer']); if ($p === '') continue; tgu_guardar_chat($p, $tipo); $chats++;
        q('UPDATE tgu_chats SET no_leidos=? WHERE peer=?', [(int) ($d['unread_count'] ?? 0), $p]); }
    $nom = tgu_indices($r);
    foreach ((array) ($r['messages'] ?? []) as $m) if (is_array($m) && tgu_guardar_msg($m, $nom, null, false)) $nuevos++;
    ajuste_guardar('tgu_sinc', (string) ahora_ms());
    return ['chats' => $chats, 'mensajes' => $nuevos];
}
function tgu_historial($peer, $limite = 50) {
    if (!tgu_peer_ok($peer)) throw new RuntimeException('Chat no válido.');
    $r = (array) tgu_http('messages.getHistory', ['peer' => (int) $peer, 'limit' => max(5, min(100, (int) $limite)), 'offset_id' => 0, 'offset_date' => 0, 'add_offset' => 0, 'max_id' => 0, 'min_id' => 0, 'hash' => 0]);
    $nom = tgu_indices($r); $n = 0; foreach ((array) ($r['messages'] ?? []) as $m) if (is_array($m) && tgu_guardar_msg($m, $nom, null, false)) $n++;
    return $n;
}

/* ---- enviar ---- */
function tgu_id_de_envio($r) { // messages.sendMessage devuelve updates (updateShortSentMessage o updates con updateMessageID / updateNewMessage)
    if (!is_array($r)) return 0; if (isset($r['id']) && is_numeric($r['id'])) return (int) $r['id'];
    foreach ((array) ($r['updates'] ?? []) as $u) { if (($u['_'] ?? '') === 'updateMessageID' && isset($u['id'])) return (int) $u['id']; if (isset($u['message']['id'])) return (int) $u['message']['id']; }
    return 0;
}
function tgu_enviar($peer, $texto, $autor) {
    tgu_esquema(); if (!tgu_peer_ok($peer)) throw new RuntimeException('Chat no válido.');
    $texto = trim((string) $texto); if ($texto === '') throw new RuntimeException('Escriba el mensaje.'); if (mb_strlen($texto) > 4000) throw new RuntimeException('El mensaje es muy largo (máximo 4000 caracteres).');
    $r = tgu_http('messages.sendMessage', ['peer' => (int) $peer, 'message' => $texto]); $id = tgu_id_de_envio($r);
    $c = q1('SELECT tipo FROM tgu_chats WHERE peer=?', [$peer]);
    tgu_guardar_msg(['id' => $id ?: (int) (microtime(true) * 1000) % 2000000000, 'peer_id' => (int) $peer, 'out' => true, 'date' => time(), 'message' => $texto], [], $autor);
    q('UPDATE tgu_chats SET no_leidos=0 WHERE peer=?', [$peer]);
    return ['id' => $id, 'tipo' => $c['tipo'] ?? ''];
}
// Primer contacto por @usuario o por número (con tope diario y espera mínima entre contactos nuevos)
function tgu_nuevo_contacto($dest, $texto, $autor, $nombre = '') {
    tgu_esquema(); $c = tgu_cfg(); $dest = trim((string) $dest); $hoy = date('Y-m-d');
    $n = (int) ajuste('tgu_nuevos:' . $hoy, '0'); $tope = max(1, min(200, (int) $c['tope_nuevos']));
    if ($n >= $tope) throw new RuntimeException("Ya se escribió hoy a $tope personas nuevas (tope para que Telegram no limite la cuenta). Siga mañana o suba el tope en Integraciones.");
    $ult = (int) ajuste('tgu_nuevo_ult', '0'); $esp = max(0, (int) $c['espera_nuevos']);
    if ($ult && time() - $ult < $esp) throw new RuntimeException('Espere ' . ($esp - (time() - $ult)) . ' s antes de escribir a otra persona nueva (protege la cuenta).');
    if (preg_match('/^@?([A-Za-z][A-Za-z0-9_]{3,31})$/', $dest, $mm)) {
        $i = (array) tgu_http('getInfo', ['id' => '@' . $mm[1]]); $peer = (string) ($i['bot_api_id'] ?? ($i['User']['id'] ?? ($i['user_id'] ?? '')));
        if (!tgu_peer_ok($peer)) throw new RuntimeException('No se encontró @' . $mm[1] . ' en Telegram.');
        $u = (array) ($i['User'] ?? []); tgu_guardar_chat($peer, (int) $peer > 0 ? 'persona' : 'grupo', trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? '')) ?: ($i['Chat']['title'] ?? '@' . $mm[1]), $mm[1]);
    } else {
        $tel = '+' . preg_replace('/\D/', '', $dest); if (strlen($tel) < 8) throw new RuntimeException('Escriba un @usuario o un número con código de país.');
        $r = (array) tgu_http('contacts.importContacts', ['contacts' => [['_' => 'inputPhoneContact', 'client_id' => random_int(1, 2000000000), 'phone' => $tel, 'first_name' => mb_substr($nombre ?: $tel, 0, 60), 'last_name' => '']]]);
        $u = ((array) ($r['users'] ?? []))[0] ?? null; $uid = (string) ($u['id'] ?? (((array) ($r['imported'] ?? []))[0]['user_id'] ?? ''));
        if (!tgu_peer_ok($uid) || (int) $uid <= 0) throw new RuntimeException('Ese número no tiene Telegram o su privacidad no permite encontrarlo por número. Pídale su @usuario.');
        $peer = $uid; tgu_guardar_chat($peer, 'persona', trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? '')) ?: ($nombre ?: $tel), $u['username'] ?? null);
    }
    $o = tgu_enviar($peer, $texto, $autor);
    ajuste_guardar('tgu_nuevos:' . $hoy, (string) ($n + 1)); ajuste_guardar('tgu_nuevo_ult', (string) time());
    return ['peer' => $peer] + $o;
}

/* ---- webhook de TelegramApiServer: las actualizaciones pueden llegar sueltas, en lista o dentro de {update|result|params} ---- */
function tgu_updates_de($j) {
    if (!is_array($j)) return [];
    if (isset($j['_']) && is_string($j['_'])) return [$j];
    foreach (['update', 'result', 'params', 'response', 'data'] as $k) if (isset($j[$k]) && is_array($j[$k])) return tgu_updates_de($j[$k]);
    if (array_is_list($j)) { $o = []; foreach ($j as $x) $o = array_merge($o, tgu_updates_de($x)); return $o; }
    return [];
}
function tgu_procesar_webhook($raw) {
    tgu_esquema(); $n = 0; // las tablas antes de mirar si el chat ya existe (en una instalación nueva el primer aviso fallaba)
    foreach (tgu_updates_de(json_decode((string) $raw, true)) as $u) {
        $k = (string) ($u['_'] ?? '');
        if (in_array($k, ['updateNewMessage', 'updateNewChannelMessage'], true) && is_array($u['message'] ?? null)) {
            $m = $u['message']; if (($m['_'] ?? '') === 'messageEmpty') continue;
            $nuevoChat = false; if (isset($m['peer_id'])) { [$p] = tgu_peer_id($m['peer_id']); $nuevoChat = $p !== '' && !q1('SELECT titulo FROM tgu_chats WHERE peer=? AND titulo IS NOT NULL', [$p]); }
            $nom = []; if (!empty($m['from_id'])) { [$fid] = tgu_peer_id($m['from_id']); $x = q1('SELECT titulo FROM tgu_chats WHERE peer=?', [$fid]); if ($x && $x['titulo']) $nom[$fid] = $x['titulo']; }
            if (tgu_guardar_msg($m, $nom, null, empty($m['out']))) $n++;
            if ($nuevoChat) { try { [$p, $tipo] = tgu_peer_id($m['peer_id']); $i = (array) tgu_http('getInfo', ['id' => (int) $p]); $uu = (array) ($i['User'] ?? []); $cc = (array) ($i['Chat'] ?? []);
                tgu_guardar_chat($p, $tipo, trim(($uu['first_name'] ?? '') . ' ' . ($uu['last_name'] ?? '')) ?: (string) ($cc['title'] ?? ''), $uu['username'] ?? ($cc['username'] ?? null)); } catch (Throwable $e) {} }
        }
    }
    return $n;
}

/* ---- lista para la bandeja ---- */
function tgu_lista($filtro, $q) {
    tgu_esquema(); $o = [];
    foreach (q('SELECT * FROM tgu_chats ORDER BY ultimo DESC LIMIT 600')->fetchAll() as $c) {
        if ($filtro === 'personas' && $c['tipo'] !== 'persona') continue; if ($filtro === 'grupos' && $c['tipo'] !== 'grupo') continue; if ($filtro === 'canales' && $c['tipo'] !== 'canal') continue;
        if ($filtro === 'no_leidos' && !(int) $c['no_leidos']) continue;
        $f = ['peer' => $c['peer'], 'tipo' => $c['tipo'], 'titulo' => (string) ($c['titulo'] ?: ($c['usuario'] ? '@' . $c['usuario'] : $c['peer'])), 'usuario' => (string) $c['usuario'], 'ultimo' => (int) $c['ultimo'], 'no_leidos' => (int) $c['no_leidos'], 'resumen' => (string) $c['resumen']];
        if ($q !== '' && mb_stripos($f['titulo'] . ' ' . $f['usuario'] . ' ' . $f['resumen'], $q) === false) continue;
        $o[] = $f; if (count($o) >= 250) break;
    }
    return $o;
}
