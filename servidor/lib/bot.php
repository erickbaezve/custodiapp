<?php
/* 1.6.57: bot de consultas por Telegram y WhatsApp para visitantes y destinatarios.
   Costo: Telegram es gratis siempre. WhatsApp (API de Meta, la misma que ya usa el sistema): cuando la persona escribe primero,
   la conversación es «de servicio» y Meta no la cobra; el bot responde con texto libre dentro de las 24 h, sin plantillas.
   Seguridad: solo responde a quien está registrado (perfil de visitante o destinatario) y solo sobre los servicios de SUS empresas. */
require_once __DIR__ . '/docs.php';

function bot_cfg() {
    $c = json_decode((string) ajuste('bot_cfg', ''), true);
    return (is_array($c) ? $c : []) + ['tg' => false, 'wa' => false, 'quien' => 'visitantes', 'enlace' => true, 'bienvenida' => '', 'pie' => '', 'wa_verify' => ''];
}
function bot_sin_tilde($s) { return strtr(mb_strtolower(trim((string) $s), 'UTF-8'), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']); }
function bot_alnum($s) { return preg_replace('/[^a-z0-9]/', '', bot_sin_tilde($s)); }
function bot_tel($s) { $d = preg_replace('/\D/', '', (string) $s); return strlen($d) > 10 ? substr($d, -10) : $d; } // compara los últimos 10 dígitos (sin indicativo)
function bot_tg_usr($s) { return ltrim(mb_strtolower(trim((string) $s)), '@'); }

/* Quién escribe: devuelve ['nombre' => ..., 'empresas' => [...]] o null si no está registrado */
function bot_persona($canal, $tel, $usuario = '') {
    $t = bot_tel($tel); $u = bot_tg_usr($usuario); $cfg = bot_cfg(); $emp = []; $nombre = '';
    $coincide = function ($x) use ($canal, $t, $u) {
        if ($t !== '' && strlen($t) >= 7 && bot_tel($x['tel'] ?? '') === $t) return true;
        $tg = (string) ($x['telegram'] ?? '');
        if ($canal === 'telegram' && $tg !== '') { if ($u !== '' && bot_tg_usr($tg) === $u) return true; if ($t !== '' && preg_replace('/\D/', '', $tg) !== '' && bot_tel($tg) === $t) return true; }
        return false;
    };
    foreach (q("SELECT path, data FROM docs WHERE coll='perfiles' AND eliminado=0")->fetchAll() as $r) {
        $p = json_decode($r['data'], true) ?: [];
        if (($p['rol'] ?? '') !== 'visitante' || !$coincide($p)) continue;
        $uid = substr($r['path'], 9); $act = q1('SELECT activo FROM usuarios WHERE id=?', [$uid]); if ($act && !(int) $act['activo']) continue;
        $nombre = $nombre ?: (string) ($p['nombre'] ?? ''); $emp = array_merge($emp, (array) ($p['empresas'] ?? []));
    }
    if ($cfg['quien'] === 'destinatarios') {
        $g = doc_get('config/general') ?: [];
        foreach ((array) ($g['destinatarios'] ?? []) as $x) if (is_array($x) && $coincide($x)) { $nombre = $nombre ?: (string) ($x['nombre'] ?? ''); $emp = array_merge($emp, (array) ($x['clientes'] ?? [])); }
    }
    $emp = emp_lista($emp);
    return $emp ? ['nombre' => $nombre, 'empresas' => $emp] : null;
}

function bot_servicios(array $empresas) {
    $E = array_map('emp_norm', $empresas); $o = [];
    foreach (q("SELECT data FROM docs WHERE coll='servicios' AND eliminado=0")->fetchAll() as $r) {
        $s = json_decode($r['data'], true) ?: [];
        if (in_array(emp_norm($s['cliente'] ?? ''), $E, true)) $o[] = $s;
    }
    return $o;
}
function bot_ciudad($c) { return trim(explode(' (', (string) $c)[0]); }
function bot_hora($iso) { if (!$iso) return ''; $t = strtotime((string) $iso); if (!$t) return ''; static $tz = null; if ($tz === null) $tz = (string) (((doc_get('config/general') ?: [])['marca']['tz']) ?? '') ?: 'America/Caracas'; try { $d = (new DateTime('@' . $t))->setTimezone(new DateTimeZone($tz)); } catch (Throwable $e) { $d = new DateTime('@' . $t); } return $d->format('d/m/Y H:i'); }
function bot_estado($s) {
    $E = ['programado' => 'Programado', 'cargue' => 'En cargue', 'ruta' => 'En ruta', 'detenido' => 'Detenido', 'novedad' => 'Con novedad', 'entregado' => 'Entregado'];
    return $E[$s['estado'] ?? ''] ?? ucfirst(str_replace('_', ' ', (string) ($s['estado'] ?? '—')));
}
function bot_ico($s) { return ['programado' => '🗓', 'cargue' => '📦', 'ruta' => '🟢', 'detenido' => '🟡', 'novedad' => '🔴', 'entregado' => '✅'][$s['estado'] ?? ''] ?? '•'; }
function bot_boton($s) { $g = (string) ($s['numero'] ?? ''); if ($g !== '') $GLOBALS['bot_guias'][$g] = '🔎 ' . $g; } // 1.6.68: botón con la guía bajo la respuesta
function bot_activo($s) { return ($s['estado'] ?? '') !== 'entregado' && !empty($s['inicioRuta']); }

function bot_detalle($s, $cfg) {
    $ua = $s['gpsVivo']['t'] ?? ($s['actualizado'] ?? ''); $ub = trim((string) ($s['ubicacion'] ?? ''));
    $L = ['🚚 *Guía ' . ($s['numero'] ?? '—') . '*' . (!empty($s['placa']) ? '  ·  ' . $s['placa'] : ''), '━━━━━━━━━━━━━━',
        '🏢 *Cliente:* ' . ($s['cliente'] ?? '—'), '🛣 *Ruta:* ' . bot_ciudad($s['origen'] ?? '') . ' → ' . bot_ciudad($s['destino'] ?? ''), bot_ico($s) . ' *Estado:* ' . bot_estado($s)];
    if (!empty($s['inicioRuta'])) $L[] = '🕒 *Salida:* ' . bot_hora($s['inicioRuta']);
    if ($ub !== '' && ($s['estado'] ?? '') !== 'entregado') $L[] = '📍 *Último reporte:* ' . $ub . ($ua ? "\n      _" . bot_hora(is_numeric($ua) ? gmdate('c', (int) ($ua / 1000)) : $ua) . '_' : '');
    if (!empty($s['ultimaNovedad']) && ($s['estado'] ?? '') !== 'entregado') $L[] = '📝 *Novedad:* ' . $s['ultimaNovedad'];
    if (!empty($s['entregadoEn'])) $L[] = '✅ *Entregado:* ' . bot_hora($s['entregadoEn']);
    if (!empty($cfg['enlace']) && !empty($s['tokenPublico']) && function_exists('licencia_funcion') && licencia_funcion('enlace_publico')) $L[] = "\n🔗 *Seguimiento en vivo:*\n" . url_base() . 'seguimiento.html?t=' . $s['tokenPublico'];
    return implode("\n", $L);
}
function bot_linea($s, $extra) { bot_boton($s); return "\n" . bot_ico($s) . ' *' . ($s['numero'] ?? '—') . '*  ' . bot_ciudad($s['origen'] ?? '') . ' → ' . bot_ciudad($s['destino'] ?? '') . ($extra !== '' ? "\n      _" . $extra . '_' : ''); }

function bot_menu($cfg, $nombre) {
    require_once __DIR__ . '/telegram.php'; $emp = tg_empresa()['nombre']; // 1.9.0: el nombre de la empresa (Configuración), no el del remitente de correo
    $b = trim((string) $cfg['bienvenida']) ?: ('Hola' . ($nombre ? ' ' . $nombre : '') . ', soy el asistente de ' . $emp . '.');
    return '👋 ' . $b . "\n\n*¿Qué desea consultar?*\n1️⃣ Servicios en ruta\n2️⃣ Entregados (últimas 24 h)\n3️⃣ Próximas salidas\n4️⃣ Último reporte de cada servicio\n5️⃣ Contacto de la sala de control\n\n🔎 O envíe el *número de guía* o la *placa*.";
}

/* Responde un mensaje. Devuelve el texto a enviar. */
function bot_responder($canal, $texto, $tel, $usuario = '') {
    $cfg = bot_cfg(); $p = bot_persona($canal, $tel, $usuario);
    if (!$p) return 'Hola. Este ' . ($canal === 'telegram' ? 'usuario' : 'número') . ' no está registrado para consultar servicios. Pida a la empresa que lo agregue como destinatario o visitante' . ($canal === 'telegram' ? ' y toque «Compartir mi número».' : ' con este número de WhatsApp.');
    $q = bot_sin_tilde($texto); $pie = trim((string) $cfg['pie']); $fin = function ($t) use ($pie) { return $t . ($pie !== '' ? "\n\n" . $pie : ''); };
    if ($q === '' || in_array($q, ['hola', 'menu', 'inicio', 'ayuda', 'help', '0', '/start', '/menu', 'buenas', 'buenos dias', 'buenas tardes', 'buenas noches'], true)) return $fin(bot_menu($cfg, $p['nombre']));
    $S = bot_servicios($p['empresas']);
    if ($q === '1' || $q === '/ruta' || strpos($q, 'en ruta') !== false || $q === 'ruta') {
        $A = array_values(array_filter($S, 'bot_activo'));
        if (!$A) return $fin('No hay servicios en ruta en este momento.');
        usort($A, fn($a, $b) => strcmp((string) ($b['inicioRuta'] ?? ''), (string) ($a['inicioRuta'] ?? '')));
        $o = '🚚 *Servicios en ruta* (' . count($A) . ")\n━━━━━━━━━━━━━━"; foreach (array_slice($A, 0, 10) as $s) $o .= bot_linea($s, bot_estado($s) . (trim((string) ($s['ubicacion'] ?? '')) !== '' ? ' · 📍 ' . $s['ubicacion'] : ''));
        if (count($A) > 10) $o .= "\n… y " . (count($A) - 10) . ' más.';
        return $fin($o . "\n\nToque una guía o envíe su número para ver el detalle.");
    }
    if ($q === '2' || $q === '/entregados' || strpos($q, 'entregad') !== false) {
        $lim = time() - 86400; $D = array_values(array_filter($S, fn($s) => !empty($s['entregadoEn']) && strtotime($s['entregadoEn']) >= $lim));
        if (!$D) return $fin('No hay servicios entregados en las últimas 24 horas.');
        $o = '✅ *Entregados en las últimas 24 h* (' . count($D) . ")\n━━━━━━━━━━━━━━"; foreach (array_slice($D, 0, 10) as $s) $o .= bot_linea($s, 'Entregado ' . bot_hora($s['entregadoEn']));
        return $fin($o);
    }
    // 1.6.63: más opciones del menú
    if ($q === '3' || $q === '/salidas' || strpos($q, 'salida') !== false || strpos($q, 'programad') !== false) {
        $P = array_values(array_filter($S, fn($s) => ($s['estado'] ?? '') !== 'entregado' && empty($s['inicioRuta'])));
        if (!$P) return $fin('No hay salidas programadas para sus empresas.');
        usort($P, fn($a, $b) => strcmp((string) ($a['salidaProg'] ?? '9'), (string) ($b['salidaProg'] ?? '9')));
        $o = '🗓 *Próximas salidas* (' . count($P) . ")\n━━━━━━━━━━━━━━"; foreach (array_slice($P, 0, 10) as $s) $o .= bot_linea($s, 'Sale ' . (!empty($s['salidaProg']) ? bot_hora($s['salidaProg']) : 'sin hora definida'));
        return $fin($o);
    }
    if ($q === '4' || $q === '/reportes' || strpos($q, 'reporte') !== false || strpos($q, 'ubicacion') !== false) {
        $A = array_values(array_filter($S, 'bot_activo'));
        if (!$A) return $fin('No hay servicios en ruta en este momento.');
        $o = "📍 *Último reporte de cada servicio en ruta*\n━━━━━━━━━━━━━━"; foreach (array_slice($A, 0, 10) as $s) { $ua = $s['gpsVivo']['t'] ?? ($s['actualizado'] ?? ''); $o .= bot_linea($s, (trim((string) ($s['ubicacion'] ?? '')) ?: 'sin reporte') . ($ua ? ' · ' . bot_hora(is_numeric($ua) ? gmdate('c', (int) ($ua / 1000)) : $ua) : '')); }
        return $fin($o);
    }
    if ($q === '5' || $q === '/contacto' || strpos($q, 'contacto') !== false || strpos($q, 'sala') !== false) {
        $m = (doc_get('config/general') ?: [])['marca'] ?? []; $L = [];
        if (!empty($m['wa'])) $L[] = 'WhatsApp: +' . preg_replace('/\D/', '', (string) $m['wa']);
        if (!empty($m['tel'])) $L[] = 'Teléfono: ' . $m['tel'];
        if (!empty($m['tgu'])) $L[] = 'Telegram: ' . $m['tgu'];
        $co = (string) (cfg('responder_a') ?: cfg('correo_remitente') ?: ''); if ($co !== '') $L[] = 'Correo: ' . $co;
        return $fin("☎ *Sala de control de " . cfg('nombre_remitente', 'la empresa') . "*\n━━━━━━━━━━━━━━\n" . ($L ? implode("\n", $L) : 'Pida los datos de contacto a su empresa.'));
    }
    $k = bot_alnum($texto);
    if (strlen($k) >= 3) {
        $lim = time() - 7 * 86400; $H = [];
        foreach ($S as $s) {
            if (!empty($s['entregadoEn']) && strtotime($s['entregadoEn']) < $lim) continue;
            if (bot_alnum($s['numero'] ?? '') === $k || bot_alnum($s['placa'] ?? '') === $k) $H[] = $s;
        }
        if (count($H) === 1) return $fin(bot_detalle($H[0], $cfg));
        if ($H) { $o = '🔎 *Encontré ' . count($H) . " servicios*"; foreach (array_slice($H, 0, 5) as $s) $o .= "\n\n" . bot_detalle($s, $cfg); return $fin($o); }
    }
    return $fin("🤔 No encontré ese servicio entre los de su empresa.\nToque *En ruta* o envíe el número de guía exacto.");
}

/* Límite simple por remitente (sin cortar la respuesta del webhook): 20 mensajes cada 10 minutos */
function bot_permitido($clave) {
    $k = 'botlim:' . substr(hash('sha256', $clave), 0, 24); $v = json_decode((string) ajuste($k, ''), true) ?: ['n' => 0, 't' => time()];
    if (time() - (int) $v['t'] > 600) $v = ['n' => 0, 't' => time()];
    $v['n']++; ajuste_guardar($k, json_encode($v)); return $v['n'] <= 20;
}

/* ---------- WhatsApp (Cloud API de Meta) ---------- */
function bot_wa_cuerpo($to, $texto, $conBotones = true) {
    $to = preg_replace('/\D/', '', (string) $to); $G = array_slice(array_keys($GLOBALS['bot_guias'] ?? []), 0, 3);
    if (!$conBotones || mb_strlen($texto) > 1000) return ['messaging_product' => 'whatsapp', 'to' => $to, 'type' => 'text', 'text' => ['body' => mb_substr($texto, 0, 4000), 'preview_url' => false]];
    if (strpos($texto, '¿Qué desea consultar?') !== false) // menú: lista con las 5 opciones
        return ['messaging_product' => 'whatsapp', 'to' => $to, 'type' => 'interactive', 'interactive' => ['type' => 'list', 'body' => ['text' => $texto], 'action' => ['button' => 'Ver opciones', 'sections' => [['title' => 'Consultas', 'rows' => [
            ['id' => '1', 'title' => '🚚 En ruta'], ['id' => '2', 'title' => '✅ Entregados 24 h'], ['id' => '3', 'title' => '🗓 Próximas salidas'], ['id' => '4', 'title' => '📍 Últimos reportes'], ['id' => '5', 'title' => '☎ Contacto']]]]]]];
    $B = $G ? array_map(fn($g) => ['type' => 'reply', 'reply' => ['id' => mb_substr($g, 0, 200), 'title' => mb_substr('🔎 ' . $g, 0, 20)]], array_slice($G, 0, 2)) : [['type' => 'reply', 'reply' => ['id' => '1', 'title' => '🚚 En ruta']], ['type' => 'reply', 'reply' => ['id' => '2', 'title' => '✅ Entregados']]];
    $B[] = ['type' => 'reply', 'reply' => ['id' => 'menu', 'title' => '☰ Menú']];
    return ['messaging_product' => 'whatsapp', 'to' => $to, 'type' => 'interactive', 'interactive' => ['type' => 'button', 'body' => ['text' => $texto], 'action' => ['buttons' => $B]]];
}
function bot_wa_enviar($to, $texto, $conBotones = true) {
    require_once __DIR__ . '/mensajeria.php';
    $w = wa_cfg(); if (($w['proveedor'] ?? 'meta') === 'meta' && (empty($w['phoneId']) || !cfg('wa_token'))) return false; // 1.9.9: con OpenWA no hay ID de número ni token de Meta
    $body = bot_wa_cuerpo($to, $texto, $conBotones);
    // 1.9.2: por wa_graph (mismo envío) y la respuesta queda en la conversación del CRM de WhatsApp
    require_once __DIR__ . '/wa_crm.php';
    try { [$code, $out] = wa_graph('messages', $body); if ($code >= 200 && $code < 300) { try { wa_crm_saliente($to, 'bot', $texto, (string) (json_decode($out, true)['messages'][0]['id'] ?? ''), 'bot'); } catch (Throwable $e) {} return true; } error_log('[rcc] bot wa: HTTP ' . $code); return false; } catch (Throwable $e) { error_log('[rcc] bot wa: ' . $e->getMessage()); return false; }
}
function bot_licencia() { if (!function_exists('licencia_funcion')) require_once __DIR__ . '/licencia.php'; return licencia_funcion('bot'); }
function bot_wa_webhook($raw) {
    $cfg = bot_cfg(); if (!function_exists('licencia_funcion')) require_once __DIR__ . '/licencia.php';
    $roles = licencia_funcion('whatsapp'); /* 1.9.53: asistente por rol (custodios, choferes y sala) con cualquier proveedor */
    if ((empty($cfg['wa']) || !bot_licencia()) && !$roles) return 0;
    $j = json_decode($raw, true); $n = 0;
    foreach ((array) ($j['entry'] ?? []) as $en) foreach ((array) ($en['changes'] ?? []) as $ch) foreach ((array) ($ch['value']['messages'] ?? []) as $m) {
        $from = (string) ($m['from'] ?? ''); if ($from === '') continue;
        $txt = $m['type'] === 'text' ? (string) ($m['text']['body'] ?? '') : ($m['type'] === 'interactive' ? (string) ($m['interactive']['button_reply']['id'] ?? $m['interactive']['list_reply']['id'] ?? $m['interactive']['button_reply']['title'] ?? '') : ''); $GLOBALS['bot_guias'] = [];
        $loc = ($m['type'] ?? '') === 'location' && isset($m['location']['latitude']) ? round((float) $m['location']['latitude'], 6) . ',' . round((float) $m['location']['longitude'], 6) : null;
        if (!bot_permitido('wa:' . $from)) continue;
        if ($roles) { require_once __DIR__ . '/wa_roles.php'; $rr = war_responder($from, $txt, $loc); if ($rr !== null) { if ($rr !== '') { bot_wa_enviar($from, $rr, false); $n++; } continue; } }
        if (empty($cfg['wa']) || !bot_licencia()) continue;
        $rp = $txt === '' ? 'Por ahora solo entiendo mensajes de texto. Escriba «menu» para ver las opciones.' : bot_responder('whatsapp', $txt, $from);
        bot_wa_enviar($from, $rp, $txt !== '' && bot_persona('whatsapp', $from) !== null); $n++;
    }
    return $n;
}

/* ---------- Telegram (se llama desde tg_registrar_update) ---------- */
function bot_tg_mensaje($chat, $texto, $usuario, $tel, $editar = null) {
    $cfg = bot_cfg(); if (empty($cfg['tg']) || !bot_licencia()) return false;
    if (!bot_permitido('tg:' . $chat)) return true;
    $p = bot_persona('telegram', (string) $tel, (string) $usuario); $GLOBALS['bot_guias'] = [];
    $resp = bot_responder('telegram', $texto, (string) $tel, (string) $usuario);
    // 1.8.0: quita el teclado fijo de versiones anteriores («1 2 3 4 5 Menú» debajo del chat): Telegram lo conserva en el teléfono
    // hasta que el bot lo retire. Se hace una vez por chat con un mensaje que se borra enseguida; quedan solo los botones del mensaje.
    if ($p && ajuste('tg_kbq:' . $chat, '') !== '1') { try { $rq = tg_api('sendMessage', ['chat_id' => $chat, 'text' => '·', 'reply_markup' => json_encode(['remove_keyboard' => true])]); if (!empty($rq['result']['message_id'])) tg_api('deleteMessage', ['chat_id' => $chat, 'message_id' => (int) $rq['result']['message_id']]); ajuste_guardar('tg_kbq:' . $chat, '1'); } catch (Throwable $e) {} }
    $kb = $p ? ['inline_keyboard' => bot_tg_botones()] : ['keyboard' => [[['text' => 'Compartir mi número', 'request_contact' => true]]], 'resize_keyboard' => true, 'one_time_keyboard' => true];
    $q = ['chat_id' => $chat, 'text' => bot_tg_html(mb_substr($resp, 0, 3800)), 'parse_mode' => 'HTML', 'disable_web_page_preview' => true, 'reply_markup' => json_encode($kb)];
    // 1.6.78: al tocar un botón se actualiza el mismo mensaje (no se llena el chat); si Telegram rechaza el formato, se envía como texto simple
    if ($editar && $p) { $r = tg_api('editMessageText', $q + ['message_id' => (int) $editar]); if (!empty($r['ok']) || stripos((string) ($r['description'] ?? ''), 'not modified') !== false) return true; }
    $r = tg_api('sendMessage', $q);
    if (empty($r['ok'])) { $q['text'] = mb_substr(str_replace(['*', '_'], '', $resp), 0, 3800); unset($q['parse_mode']); tg_api('sendMessage', $q); }
    return true;
}

/* 1.6.68: formato de Telegram (negrita / cursiva) y botones dentro del mensaje */
function bot_tg_html($t) {
    $t = htmlspecialchars((string) $t, ENT_NOQUOTES, 'UTF-8');
    $t = preg_replace('/\*([^*\n]+)\*/u', '<b>$1</b>', $t);
    return preg_replace('/(?<![\w\/])_([^_\n]+)_(?![\w])/u', '<i>$1</i>', $t);
}
function bot_tg_botones() {
    $F = []; $G = array_slice(array_keys($GLOBALS['bot_guias'] ?? []), 0, 6);
    foreach (array_chunk($G, 2) as $par) $F[] = array_map(fn($g) => ['text' => '🔎 ' . $g, 'callback_data' => mb_substr($g, 0, 60)], $par);
    $F[] = [['text' => '🚚 En ruta', 'callback_data' => '1'], ['text' => '✅ Entregados', 'callback_data' => '2']];
    $F[] = [['text' => '🗓 Salidas', 'callback_data' => '3'], ['text' => '📍 Reportes', 'callback_data' => '4']];
    $F[] = [['text' => '☎ Contacto', 'callback_data' => '5'], ['text' => '☰ Menú', 'callback_data' => 'menu']];
    return $F;
}
