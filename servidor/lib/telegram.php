<?php
require_once __DIR__ . '/db.php';
/* Telegram: los reportes también llegan por Telegram a cada destinatario que tenga su @usuario o número.
   Requisito de Telegram: cada destinatario debe abrir el bot de la empresa y tocar "Iniciar" una vez
   (o compartir su número con el botón del bot). Sin eso, Telegram no permite escribirle. */

function tg_token() { return cfg('telegram_token'); }
function tg_api($metodo, $params = [], $multipart = false) {
    $ch = curl_init(rtrim(getenv('RCC_TG_BASE') ?: 'https://api.telegram.org', '/') . '/bot' . tg_token() . '/' . $metodo); // RCC_TG_BASE: solo pruebas
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
        CURLOPT_POSTFIELDS => $multipart ? $params : http_build_query($params)]);
    $r = json_decode((string) curl_exec($ch), true); if (PHP_VERSION_ID < 80000) curl_close($ch); /* 1.8.6: obsoleta en PHP 8.5, sin efecto desde PHP 8 */
    return $r ?: ['ok' => false, 'description' => 'sin respuesta'];
}
function tg_esquema() {
    db()->exec('CREATE TABLE IF NOT EXISTS telegram_chats (chat_id VARCHAR(30) PRIMARY KEY, usuario VARCHAR(64) NULL, telefono VARCHAR(30) NULL, nombre VARCHAR(120) NULL, actualizado BIGINT NOT NULL)');
}
function tg_registrar_update($u) {
    // 1.6.68: botón tocado dentro de un mensaje del bot
    if (isset($u['callback_query']['message']['chat']['id'])) {
        $cq = $u['callback_query']; $chat = (string) $cq['message']['chat']['id']; tg_api('answerCallbackQuery', ['callback_query_id' => $cq['id'] ?? '', 'text' => '⏳']);
        $old = q1('SELECT * FROM telegram_chats WHERE chat_id=?', [$chat]); $usr = strtolower($cq['from']['username'] ?? '') ?: ($old['usuario'] ?? '');
        try { require_once __DIR__ . '/tg_reporte.php'; tgr_editar_desde($chat, $cq['message']['message_id'] ?? null); } catch (Throwable $e) {} // 1.9.32: la respuesta reemplaza el mensaje tocado
        try { require_once __DIR__ . '/tg_roles.php'; if (tgx_boton($chat, (string) ($cq['data'] ?? ''), $usr, (string) ($old['telefono'] ?? ''), $cq['message']['message_id'] ?? null)) return; } catch (Throwable $e) { error_log('[rcc] tg roles: ' . $e->getMessage()); } // 1.9.31
        try { require_once __DIR__ . '/tg_sala.php'; if (tgs_boton($chat, (string) ($cq['data'] ?? ''), $cq['message']['message_id'] ?? null)) return; } catch (Throwable $e) { error_log('[rcc] tg sala: ' . $e->getMessage()); } // 1.9.29
        try { require_once __DIR__ . '/tg_reporte.php'; if (tgr_boton($chat, (string) ($cq['data'] ?? ''), $usr, (string) ($old['telefono'] ?? ''))) return; } catch (Throwable $e) { error_log('[rcc] tg reporte: ' . $e->getMessage()); } // 1.9.26: reportes por Telegram
        require_once __DIR__ . '/bot.php'; bot_tg_mensaje($chat, (string) ($cq['data'] ?? 'menu'), $usr, (string) ($old['telefono'] ?? ''), $cq['message']['message_id'] ?? null); return;
    }
    // 1.9.29: ubicación en tiempo real de Telegram. Mientras la persona la comparte, Telegram envía cada movimiento como mensaje editado.
    if (isset($u['edited_message']['location'], $u['edited_message']['chat']['id'])) {
        try { require_once __DIR__ . '/tg_reporte.php'; tgr_vivo((string) $u['edited_message']['chat']['id'], $u['edited_message'], true); } catch (Throwable $e) { error_log('[rcc] tg ubicacion: ' . $e->getMessage()); }
        return;
    }
    $m = $u['message'] ?? null; if (!$m || !isset($m['chat']['id'])) return;
    $chat = (string) $m['chat']['id']; $from = $m['from'] ?? [];
    $tel = isset($m['contact']['phone_number']) && ($m['contact']['user_id'] ?? null) == ($from['id'] ?? -1) ? preg_replace('/[^0-9]/', '', $m['contact']['phone_number']) : null;
    $old = q1('SELECT * FROM telegram_chats WHERE chat_id=?', [$chat]);
    $usr = strtolower($from['username'] ?? '') ?: ($old['usuario'] ?? null);
    $tel = $tel ?: ($old['telefono'] ?? null);
    $nom = trim(($from['first_name'] ?? '') . ' ' . ($from['last_name'] ?? ''));
    if ($old) q('UPDATE telegram_chats SET usuario=?, telefono=?, nombre=?, actualizado=? WHERE chat_id=?', [$usr, $tel, $nom, ahora_ms(), $chat]);
    else q('INSERT INTO telegram_chats (chat_id, usuario, telefono, nombre, actualizado) VALUES (?,?,?,?,?)', [$chat, $usr, $tel, $nom, ahora_ms()]);
    $txt = $m['text'] ?? '';
    if (isset($m['location'])) { try { require_once __DIR__ . '/tg_reporte.php'; tgr_vivo($chat, $m, false); } catch (Throwable $e) { error_log('[rcc] tg ubicacion: ' . $e->getMessage()); } }
    try { require_once __DIR__ . '/tg_roles.php'; if (!isset($m['contact']) && tgx_mensaje($chat, $m, (string) $usr, (string) $tel)) return; } catch (Throwable $e) { error_log('[rcc] tg roles: ' . $e->getMessage()); } // 1.9.31: menú según el rol
    try { require_once __DIR__ . '/tg_reporte.php'; if (strpos($txt, '/start') !== 0 && !isset($m['contact']) && tgr_mensaje($chat, $m, (string) $usr, (string) $tel)) return; } catch (Throwable $e) { error_log('[rcc] tg reporte: ' . $e->getMessage()); } // 1.9.26
    // 1.9.29: coordinadores y operadores vinculados manejan la sala desde Telegram (y «/start v123456» vincula)
    try { require_once __DIR__ . '/tg_sala.php'; if (!isset($m['contact']) && tgs_mensaje($chat, $m)) return; } catch (Throwable $e) { error_log('[rcc] tg sala: ' . $e->getMessage()); }
    // 1.6.57: bot de consultas (si está activado): todo lo que no sea /start ni compartir número lo responde el bot
    if ($txt !== '' && strpos($txt, '/start') !== 0 && !isset($m['contact'])) { require_once __DIR__ . '/bot.php'; if (bot_tg_mensaje($chat, $txt, $usr, $tel)) return; }
    if (strpos($txt, '/start') === 0 || isset($m['contact'])) {
        // 1.9.29: bienvenida con formato; al custodio o chofer reconocido se le explica qué puede hacer desde Telegram
        $base = isset($m['contact']) ? 'Número registrado. Recibirá aquí los reportes de sus servicios.' : 'Listo. Recibirá aquí los reportes de sus servicios. Si la sala de control lo registró por su número de teléfono, toque el botón para compartirlo.';
        $bv = '👋 <b>' . (isset($m['contact']) ? '✅ ' : '') . htmlspecialchars($nom !== '' ? $nom : 'Bienvenido', ENT_NOQUOTES, 'UTF-8') . '</b>' . "\n" . $base;
        try { require_once __DIR__ . '/tg_reporte.php'; $pp = tgr_persona((string) $usr, (string) $tel);
            if ($pp) $bv .= "\n\n" . tgr_tarjeta('🛡 ' . ($pp['tipo'] === 'chofer' ? 'Chofer' : 'Custodio') . ' · ' . tgh($pp['nombre']), [['📝', '/reporte', 'enviar un reporte con ubicación, evento y fotos'], ['📡', 'Ubicación en tiempo real', 'compártala con este bot durante el viaje (📎 → Ubicación → En tiempo real)'], ['🚨', '/panico', 'alerta inmediata a la sala de control']], 'Sirve aunque no tenga datos móviles en la app.'); } catch (Throwable $e) {}
        tg_api('sendMessage', ['chat_id' => $chat, 'text' => $bv, 'parse_mode' => 'HTML',
            'reply_markup' => json_encode(isset($m['contact']) ? ['remove_keyboard' => true] : ['keyboard' => [[['text' => 'Compartir mi número', 'request_contact' => true]]], 'resize_keyboard' => true, 'one_time_keyboard' => true])]);        try { require_once __DIR__ . '/tg_roles.php'; tgx_inicio($chat, (string) $usr, (string) $tel); } catch (Throwable $e) { error_log('[rcc] tg roles: ' . $e->getMessage()); } // 1.9.31: al reconocerlo, su menú (o elegir rol)
    }
}
// Sin webhook (lo normal en cPanel) se leen los mensajes nuevos del bot antes de enviar
/* 1.6.78: los webhooks registrados antes de la 1.6.69 solo pedían «message»: Telegram no enviaba los toques de los botones. Se corrige solo una vez. */
function tg_webhook_al_dia() {
    if (ajuste('tg_wh_v', '') === '4') return; // 1.9.29: «4» = también pide los mensajes editados (ubicación en tiempo real)
    $i = tg_api('getWebhookInfo'); $url = (string) ($i['result']['url'] ?? '');
    if ($url === '') { // 1.6.82: sin webhook y con https se activa solo (respuesta inmediata del bot y de sus botones)
        if (ajuste('tg_wh_off', '') === '1' || !function_exists('es_https') || !es_https()) return; // sin https se reintenta luego
        $sec = (string) cfg('telegram_secreto', ''); if ($sec === '') { $sec = bin2hex(random_bytes(16)); if (!cfg_guardar(['telegram_secreto' => $sec])) return; }
        $r = tg_api('setWebhook', ['url' => url_base() . 'api/index.php?r=telegram', 'secret_token' => $sec, 'allowed_updates' => json_encode(['message', 'edited_message', 'callback_query'])]);
        if (!empty($r['ok'])) { ajuste_guardar('tg_wh_v', '4'); auditar('bot_tg_webhook', 'activado solo (https)'); } return; }
    ajuste_guardar('tg_wh_v', '4');
    $al = (array) ($i['result']['allowed_updates'] ?? []); if ($al && in_array('callback_query', $al, true) && in_array('edited_message', $al, true)) return;
    $sec = (string) cfg('telegram_secreto', ''); $q = ['url' => $url, 'allowed_updates' => json_encode(['message', 'edited_message', 'callback_query'])]; if ($sec !== '') $q['secret_token'] = $sec;
    tg_api('setWebhook', $q);
}
/* 1.9.18: «Wrong response from the webhook: 403 Forbidden». El webhook se registra con una clave secreta que Telegram envía en cada
   mensaje; si la guardada en config.local.php no coincide (al reinstalar se escribe un archivo nuevo sin ella, o cambió el token),
   el sistema rechaza todo y nadie aparece como «iniciado». Se anota cada rechazo para saber si el 403 lo dio el sistema
   (se repara solo, volviendo a registrar el webhook con la clave vigente) o el servidor web (cortafuegos: se explica qué permitir). */
function tg_wh_rechazo_anotar($motivo) {
    try { $p = json_decode((string) ajuste('tg_wh_rech', ''), true) ?: []; if ((int) ($p['t'] ?? 0) > ahora_ms() - 60000) return;
        ajuste_guardar('tg_wh_rech', json_encode(['t' => ahora_ms(), 'm' => $motivo])); } catch (Throwable $e) {}
}
function tg_wh_rechazo_reciente() { $p = json_decode((string) ajuste('tg_wh_rech', ''), true) ?: []; return (int) ($p['t'] ?? 0) > ahora_ms() - 48 * 3600000 ? $p : null; }
/* Vuelve a registrar el webhook de ESTE sistema con su clave (si falta, crea una). Sin $forzar solo actúa si Telegram reporta un error
   y el sistema anotó rechazos por clave. Devuelve null si no hizo nada, o [estado, mensaje]. */
function tg_webhook_reparar($forzar = false) {
    $i = tg_api('getWebhookInfo'); $url = (string) ($i['result']['url'] ?? '');
    if ($url === '' || strpos($url, 'r=telegram') === false) return null; // sin webhook o de otro sistema: no se toca
    $err = (string) ($i['result']['last_error_message'] ?? '');
    if (!$forzar && !($err !== '' && tg_wh_rechazo_reciente())) return null;
    $sec = (string) cfg('telegram_secreto', '');
    if ($sec === '') { $sec = bin2hex(random_bytes(16)); if (!cfg_guardar(['telegram_secreto' => $sec])) return ['bad', 'No se pudo guardar la clave del webhook en config.local.php (dé permiso de escritura al archivo).']; }
    $r = tg_api('setWebhook', ['url' => url_base() . 'api/index.php?r=telegram', 'secret_token' => $sec, 'allowed_updates' => json_encode(['message', 'edited_message', 'callback_query'])]);
    if (empty($r['ok'])) return ['bad', 'Telegram no aceptó el webhook: ' . ($r['description'] ?? 'sin respuesta') . '.'];
    ajuste_guardar('tg_wh_rech', ''); try { auditar('bot_tg_webhook', 'reparado: la clave no coincidía'); } catch (Throwable $e) {}
    $pend = (int) ($i['result']['pending_update_count'] ?? 0);
    return ['ok', 'Webhook reparado: la clave secreta no coincidía (pasa al reinstalar o al cambiar el token) y el sistema rechazaba los mensajes del bot.' . ($pend ? ' Los ' . $pend . ' mensajes en espera llegarán ahora.' : '') . ' Si alguien tocó «Iniciar» antes, pídale que lo toque de nuevo.'];
}
function tg_actualizar() {
    tg_esquema(); try { tg_webhook_al_dia(); } catch (Throwable $e) {}
    try { if ((int) ajuste('tg_rep_t', 0) < time() - 600) { ajuste_guardar('tg_rep_t', (string) time()); tg_webhook_reparar(false); } } catch (Throwable $e) {} // 1.9.18: reparación automática
    $off = (int) ajuste('telegram_offset', 0);
    $r = tg_api('getUpdates', ['offset' => $off, 'timeout' => 0, 'allowed_updates' => json_encode(['message', 'edited_message', 'callback_query'])]);
    if (empty($r['ok'])) return;
    foreach ($r['result'] as $u) { tg_registrar_update($u); $off = $u['update_id'] + 1; }
    ajuste_guardar('telegram_offset', (string)$off);
}
function tg_chat_de($dest) {
    $d = trim((string)$dest); if ($d === '') return null;
    if (preg_match('/^-?\d{5,}$/', $d) && q1('SELECT chat_id FROM telegram_chats WHERE chat_id=?', [$d])) return $d;
    if ($d[0] === '@' || preg_match('/[a-z_]/i', $d)) { $r = q1('SELECT chat_id FROM telegram_chats WHERE usuario=?', [strtolower(ltrim($d, '@'))]); return $r['chat_id'] ?? null; }
    $tel = preg_replace('/[^0-9]/', '', $d); if (strlen($tel) < 7) return null;
    foreach (q('SELECT chat_id, telefono FROM telegram_chats WHERE telefono IS NOT NULL')->fetchAll() as $r) {
        if (substr($r['telefono'], -10) === substr($tel, -10)) return $r['chat_id'];
    }
    return null;
}
// Devuelve un resumen: "2 enviados" o "1 sin iniciar el bot"
function tg_enviar($destinos, $texto, $adjuntos = [], $html = '', $coords = '') {
    if (!tg_token() || !$destinos) return null;
    if (function_exists('licencia_funcion') && !licencia_funcion('telegram')) return null; // apagado por el plan
    /* 1.9.90: leer los mensajes del bot (getUpdates) antes de cada envío sumaba una o dos llamadas a Telegram por reporte. Con el
       webhook activo los chats nuevos ya llegan solos: se lee como máximo una vez por minuto. */
    $leido = false; if ((int) ajuste('tg_act_t', 0) < time() - 60) { ajuste_guardar('tg_act_t', (string) time()); tg_actualizar(); $leido = true; } else tg_esquema();
    $ok = 0; $pend = []; $err = ''; $fid = []; // 1.9.90: la foto se sube una sola vez; a los demás destinatarios va por su file_id
    $fotos = array_values(array_filter(array_slice((array) $adjuntos, 0, 7), fn($a) => is_array($a) && !empty($a['content'])));
    foreach (array_unique($destinos) as $d) {
        $chat = tg_chat_de($d);
        if (!$chat && !$leido) { $leido = true; ajuste_guardar('tg_act_t', (string) time()); tg_actualizar(); $chat = tg_chat_de($d); } // alguien que recién tocó «Iniciar»
        if (!$chat) { $pend[] = $d; continue; }
        $p = ['chat_id' => $chat, 'disable_web_page_preview' => 'true'];
        $r = $html ? tg_api('sendMessage', $p + ['text' => mb_substr($html, 0, 4000), 'parse_mode' => 'HTML']) : ['ok' => false];
        if (empty($r['ok'])) $r = tg_api('sendMessage', $p + ['text' => mb_substr($texto, 0, 4000)]); // respaldo en texto simple
        if (!empty($r['ok'])) $ok++; else { $pend[] = $d; $err = $r['description'] ?? ''; continue; }
        if (preg_match('/^\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)\s*$/', (string) $coords, $m)) tg_api('sendLocation', ['chat_id' => $chat, 'latitude' => $m[1], 'longitude' => $m[2]]);
        if ($fotos) $fid = tg_enviar_fotos($chat, $fotos, $fid); // 1.9.85: hasta 6 fotos y la firma

    }
    return $ok . ' por Telegram' . ($pend ? ' · ' . count($pend) . ' sin iniciar el bot (' . implode(', ', $pend) . ')' : '') . ($err ? ' · ' . $err : '');
}
/* 1.9.90: fotos del reporte. Varias van en un solo álbum (sendMediaGroup, una llamada en vez de una por foto). La primera vez se suben
   los archivos; Telegram devuelve su file_id y a los siguientes destinatarios se envía ese file_id, sin volver a subir las fotos. */
function tg_file_id($m) { $p = (array) ($m['photo'] ?? []); $u = end($p); return is_array($u) ? (string) ($u['file_id'] ?? '') : ''; }
function tg_enviar_fotos($chat, $fotos, $fid) {
    $reusar = count($fid) === count($fotos) && !in_array('', $fid, true);
    $tmps = []; $arch = function ($i) use ($fotos, &$tmps) { $a = $fotos[$i]; $t = tempnam(sys_get_temp_dir(), 'tg'); file_put_contents($t, base64_decode($a['content'])); $tmps[] = $t; return new CURLFile($t, $a['mimeType'] ?? 'image/jpeg', $a['filename'] ?? 'foto.jpg'); };
    try {
        if (count($fotos) === 1) {
            $r = tg_api('sendPhoto', ['chat_id' => $chat, 'photo' => $reusar ? $fid[0] : $arch(0)], !$reusar);
            if ($reusar && empty($r['ok'])) $r = tg_api('sendPhoto', ['chat_id' => $chat, 'photo' => $arch(0)], true);
            return [tg_file_id($r['result'] ?? [])];
        }
        $med = []; $p = ['chat_id' => $chat];
        foreach ($fotos as $i => $a) { if ($reusar) $med[] = ['type' => 'photo', 'media' => $fid[$i]]; else { $med[] = ['type' => 'photo', 'media' => 'attach://f' . $i]; $p['f' . $i] = $arch($i); } }
        $r = tg_api('sendMediaGroup', $p + ['media' => json_encode($med)], true);
        if ($reusar && empty($r['ok'])) return tg_enviar_fotos($chat, $fotos, []);
        if (empty($r['ok'])) { $o = []; foreach ($fotos as $i => $a) { $x = tg_api('sendPhoto', ['chat_id' => $chat, 'photo' => $arch($i)], true); $o[] = tg_file_id($x['result'] ?? []); } return $o; } // respaldo: una por una
        return array_map('tg_file_id', array_values((array) ($r['result'] ?? [])));
    } finally { foreach ($tmps as $t) @unlink($t); }
}
/* Diagnóstico completo para el botón «Probar Telegram» de Configuración */
function tg_diagnostico($destino = '') {
    $o = ['token' => (bool) tg_token(), 'pasos' => []];
    if (!tg_token()) { $o['pasos'][] = ['bad', 'No hay token del bot. Péguelo en Configuración → Telegram (lo entrega @BotFather).']; return $o; }
    if (!function_exists('curl_init')) { $o['pasos'][] = ['bad', 'El hosting no tiene la extensión cURL de PHP activa. Actívela en cPanel → Seleccionar versión de PHP → Extensiones → curl.']; return $o; }
    $me = tg_api('getMe');
    if (empty($me['ok'])) { $o['pasos'][] = ['bad', 'Telegram rechazó el token: ' . ($me['description'] ?? 'sin respuesta') . '. Si dice «sin respuesta», el hosting bloquea la salida a api.telegram.org.']; return $o; }
    $o['bot'] = $me['result']['username'] ?? ''; $o['pasos'][] = ['ok', 'Token válido: bot @' . $o['bot'] . '.'];
    $wh = tg_api('getWebhookInfo'); $url = $wh['result']['url'] ?? '';
    if ($url && strpos($url, 'r=telegram') === false) $o['pasos'][] = ['bad', 'El bot tiene un webhook de otro sistema (' . $url . '). Los mensajes no llegan aquí. Bórrelo con el botón «Quitar webhook ajeno».'];
    elseif ($url) {
        // 1.9.18: si Telegram reporta un error, se distingue si lo causó el sistema (clave) o el servidor web (cortafuegos)
        $le = (string) ($wh['result']['last_error_message'] ?? ''); $led = (int) ($wh['result']['last_error_date'] ?? 0); $pend = (int) ($wh['result']['pending_update_count'] ?? 0);
        $rep = $le !== '' ? tg_webhook_reparar(false) : null;
        if ($rep) $o['pasos'][] = $rep;
        elseif ($le === '' || ($led && $led < time() - 3600)) $o['pasos'][] = ['ok', 'Webhook de este sistema activo.' . ($le !== '' ? ' (Último error, de hace más de una hora: ' . $le . ')' : '')];
        elseif (stripos($le, '403') !== false || stripos($le, '401') !== false) $o['pasos'][] = ['bad', 'Telegram recibe «' . $le . '» del servidor web antes de llegar a Custodiapp: un cortafuegos bloquea a Telegram (en aaPanel: Nginx WAF / anti-CC o Security; también Cloudflare o ModSecurity del hosting). Permita las direcciones de Telegram 149.154.160.0/20 y 91.108.4.0/22, o la ruta /api/index.php?r=telegram. Mientras tanto toque «Usar sin webhook»: el sistema leerá los mensajes del bot cada vez que alguien lo use.' . ($pend ? ' Hay ' . $pend . ' mensajes en espera.' : '')];
        else $o['pasos'][] = ['bad', 'Telegram no puede entregar los mensajes al webhook: ' . $le . ($pend ? ' (' . $pend . ' en espera)' : '') . '. Revise que el sitio tenga HTTPS válido y responda desde internet, o toque «Usar sin webhook».'];
    }
    else { tg_actualizar(); $o['pasos'][] = ['ok', 'Lectura de mensajes del bot sin webhook: correcta.']; }
    tg_esquema();
    $o['contactos'] = q('SELECT chat_id, usuario, telefono, nombre FROM telegram_chats ORDER BY actualizado DESC LIMIT 50')->fetchAll();
    $o['pasos'][] = [count($o['contactos']) ? 'ok' : 'warn', count($o['contactos']) . ' persona(s) han iniciado el bot.' . (count($o['contactos']) ? '' : ' Cada destinatario debe abrir @' . $o['bot'] . ' y tocar «Iniciar».')];
    if ($destino !== '') {
        $chat = tg_chat_de($destino);
        if (!$chat) $o['pasos'][] = ['bad', '«' . $destino . '» todavía no ha iniciado el bot (o su @usuario/número no coincide). Pídale que abra @' . $o['bot'] . ', toque «Iniciar» y comparta su número.'];
        else {
            $r = tg_api('sendMessage', ['chat_id' => $chat, 'parse_mode' => 'HTML', 'text' => "✅ <b>Prueba de conexión</b>\nEste chat recibirá los reportes de los servicios de " . htmlspecialchars((string) (doc_get('config/general')['marca']['nombre'] ?? 'la sala de control')) . '.']);
            $o['pasos'][] = !empty($r['ok']) ? ['ok', 'Mensaje de prueba enviado a ' . $destino . '.'] : ['bad', 'No se pudo enviar: ' . ($r['description'] ?? '')];
        }
    }
    return $o;
}

/* 1.9.0 (pedido del dueño): cada empresa tiene SU bot (su token en config.local.php) y el bot toma los datos de la empresa:
   nombre visible, descripción («¿Qué puede hacer este bot?»), descripción corta (perfil) con sus contactos, y sin el menú de
   comandos (solo botones dentro de los mensajes). Se aplica al guardar el token, con el botón de Integraciones y solo
   cuando cambian los datos (revisión en el cron). La foto del bot solo se cambia desde @BotFather (Telegram no lo permite por API). */
function tg_empresa() {
    $m = []; try { if (function_exists('doc_get')) $m = (doc_get('config/general') ?: [])['marca'] ?? []; } catch (Throwable $e) {}
    $nom = trim((string) ($m['nombre'] ?? '')) ?: trim((string) cfg('nombre_remitente', ''));
    if ($nom === '') { try { require_once __DIR__ . '/licencia.php'; $nom = trim((string) (licencia_estado()['empresa'] ?? '')); } catch (Throwable $e) {} }
    return ['nombre' => $nom !== '' ? $nom : 'Custodiapp', 'eslogan' => trim((string) ($m['eslogan'] ?? '')), 'tel' => trim((string) ($m['tel'] ?? '')), 'wa' => trim((string) ($m['wa'] ?? '')), 'correo' => trim((string) ($m['correo'] ?? '')), 'web' => trim((string) ($m['web'] ?? ''))];
}
function tg_perfil_textos() {
    $E = tg_empresa(); $c = [];
    if ($E['tel'] !== '') $c[] = '☎ ' . $E['tel']; if ($E['wa'] !== '') $c[] = 'WhatsApp ' . $E['wa']; if ($E['correo'] !== '') $c[] = '✉ ' . $E['correo']; if ($E['web'] !== '') $c[] = $E['web'];
    $nombre = mb_substr($E['nombre'], 0, 64);
    $corta = mb_substr($E['nombre'] . ($E['eslogan'] !== '' ? ' · ' . $E['eslogan'] : '') . ' — avisos y consultas de sus servicios.', 0, 120);
    $larga = mb_substr('Bot oficial de ' . $E['nombre'] . ($E['eslogan'] !== '' ? ' — ' . $E['eslogan'] : '') . ".\n\nConsulte sus servicios en ruta, entregas, próximas salidas y el último reporte, y reciba los avisos de la sala de control.\n\nToque «Iniciar» para comenzar." . ($c ? "\n\nContacto: " . implode(' · ', $c) : ''), 0, 512);
    return ['nombre' => $nombre, 'corta' => $corta, 'larga' => $larga];
}
function tg_personalizar($forzar = false) {
    if (!tg_token()) return ['ok' => false, 'mensaje' => 'No hay bot de Telegram configurado.'];
    $T = tg_perfil_textos(); $h = hash('sha256', json_encode($T) . substr(hash('sha256', (string) tg_token()), 0, 16));
    if (!$forzar && ajuste('tg_perfil_hash', '') === $h) return ['ok' => true, 'sin_cambios' => true, 'perfil' => $T];
    $R = ['nombre' => tg_api('setMyName', ['name' => $T['nombre']]), 'corta' => tg_api('setMyShortDescription', ['short_description' => $T['corta']]), 'larga' => tg_api('setMyDescription', ['description' => $T['larga']]),
          'comandos' => tg_api('deleteMyCommands'), 'menu' => tg_api('setChatMenuButton', ['menu_button' => json_encode(['type' => 'default'])])];
    $mal = []; foreach ($R as $k => $r) if (empty($r['ok'])) $mal[$k] = (string) ($r['description'] ?? 'error');
    if (!$mal) ajuste_guardar('tg_perfil_hash', $h);
    $me = tg_api('getMe'); $u = (string) ($me['result']['username'] ?? '');
    return ['ok' => !$mal, 'errores' => $mal, 'perfil' => $T, 'bot' => $u, 'mensaje' => !$mal ? 'Bot @' . $u . ' personalizado con los datos de ' . $T['nombre'] . '.' : 'Telegram rechazó parte de la personalización: ' . implode(' · ', array_map(fn($k, $v) => $k . ': ' . $v, array_keys($mal), $mal))];
}
