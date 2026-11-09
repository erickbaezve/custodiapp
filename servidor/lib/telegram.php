<?php
require_once __DIR__ . '/db.php';
/* Telegram: los reportes también llegan por Telegram a cada destinatario que tenga su @usuario o número.
   Requisito de Telegram: cada destinatario debe abrir el bot de la empresa y tocar "Iniciar" una vez
   (o compartir su número con el botón del bot). Sin eso, Telegram no permite escribirle. */

function tg_token() { return cfg('telegram_token'); }
function tg_api($metodo, $params = [], $multipart = false) {
    $ch = curl_init('https://api.telegram.org/bot' . tg_token() . '/' . $metodo);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
        CURLOPT_POSTFIELDS => $multipart ? $params : http_build_query($params)]);
    $r = json_decode((string) curl_exec($ch), true); curl_close($ch);
    return $r ?: ['ok' => false, 'description' => 'sin respuesta'];
}
function tg_esquema() {
    db()->exec('CREATE TABLE IF NOT EXISTS telegram_chats (chat_id VARCHAR(30) PRIMARY KEY, usuario VARCHAR(64) NULL, telefono VARCHAR(30) NULL, nombre VARCHAR(120) NULL, actualizado BIGINT NOT NULL)');
}
function tg_registrar_update($u) {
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
    if (strpos($txt, '/start') === 0 || isset($m['contact'])) {
        tg_api('sendMessage', ['chat_id' => $chat, 'text' => isset($m['contact']) ? 'Número registrado. Recibirá aquí los reportes de sus servicios.' : 'Listo. Recibirá aquí los reportes de sus servicios. Si la sala de control lo registró por su número de teléfono, toque el botón para compartirlo.',
            'reply_markup' => json_encode(isset($m['contact']) ? ['remove_keyboard' => true] : ['keyboard' => [[['text' => 'Compartir mi número', 'request_contact' => true]]], 'resize_keyboard' => true, 'one_time_keyboard' => true])]);
    }
}
// Sin webhook (lo normal en cPanel) se leen los mensajes nuevos del bot antes de enviar
function tg_actualizar() {
    tg_esquema();
    $off = (int) ajuste('telegram_offset', 0);
    $r = tg_api('getUpdates', ['offset' => $off, 'timeout' => 0, 'allowed_updates' => json_encode(['message'])]);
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
    tg_actualizar();
    $ok = 0; $pend = []; $err = '';
    foreach (array_unique($destinos) as $d) {
        $chat = tg_chat_de($d); if (!$chat) { $pend[] = $d; continue; }
        $p = ['chat_id' => $chat, 'disable_web_page_preview' => 'true'];
        $r = $html ? tg_api('sendMessage', $p + ['text' => mb_substr($html, 0, 4000), 'parse_mode' => 'HTML']) : ['ok' => false];
        if (empty($r['ok'])) $r = tg_api('sendMessage', $p + ['text' => mb_substr($texto, 0, 4000)]); // respaldo en texto simple
        if (!empty($r['ok'])) $ok++; else { $pend[] = $d; $err = $r['description'] ?? ''; continue; }
        if (preg_match('/^\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)\s*$/', (string) $coords, $m)) tg_api('sendLocation', ['chat_id' => $chat, 'latitude' => $m[1], 'longitude' => $m[2]]);
        foreach (array_slice($adjuntos, 0, 6) as $a) {
            $tmp = tempnam(sys_get_temp_dir(), 'tg'); file_put_contents($tmp, base64_decode($a['content'] ?? ''));
            tg_api('sendPhoto', ['chat_id' => $chat, 'photo' => new CURLFile($tmp, $a['mimeType'] ?? 'image/jpeg', $a['filename'] ?? 'foto.jpg')], true);
            @unlink($tmp);
        }
    }
    return $ok . ' por Telegram' . ($pend ? ' · ' . count($pend) . ' sin iniciar el bot (' . implode(', ', $pend) . ')' : '') . ($err ? ' · ' . $err : '');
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
    elseif ($url) $o['pasos'][] = ['ok', 'Webhook de este sistema activo.' . (!empty($wh['result']['last_error_message']) ? ' Último error: ' . $wh['result']['last_error_message'] : '')];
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
