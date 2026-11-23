<?php
/* 1.9.31: un mismo Telegram puede tener varios roles (coordinador u operador vinculado, custodio, chofer, visitante o destinatario).
   Al iniciar (/start, /menu) el bot reconoce todos: con uno solo va directo a su menú; con varios pregunta «¿Cómo quiere usar el bot?».
   El rol elegido queda en el ajuste «tgmodo:<chat>», se cambia con «🔄 Cambiar de rol» o /rol, y decide qué menú, qué comandos
   (botón «Menú» de Telegram, por chat con setMyCommands) y qué conversaciones atiende el bot. */
require_once __DIR__ . '/docs.php';
require_once __DIR__ . '/telegram.php';
require_once __DIR__ . '/tg_reporte.php';
require_once __DIR__ . '/tg_sala.php';

const TGX_ROLES = ['coordinador' => '🛰 Coordinador', 'operador' => '🎧 Operador', 'custodio' => '🛡 Custodio', 'chofer' => '🚛 Chofer', 'visitante' => '👁 Visitante'];

function tgx_ident($chat, $usr = null, $tel = null) {
    if ($usr === null || $tel === null) { $c = q1('SELECT usuario, telefono FROM telegram_chats WHERE chat_id=?', [$chat]) ?: []; $usr = $usr ?? (string) ($c['usuario'] ?? ''); $tel = $tel ?? (string) ($c['telefono'] ?? ''); }
    return [(string) $usr, (string) $tel];
}
/* todos los roles de este Telegram, en orden: sala, custodio, chofer, visitante */
function tgx_roles($chat, $usr = null, $tel = null) {
    [$usr, $tel] = tgx_ident($chat, $usr, $tel); $R = [];
    foreach (tgs_usuarios($chat) as $k => $u) $R[$k] = $u; // 1.9.37: coordinador y operador pueden estar en el mismo Telegram
    foreach (tgr_personas($usr, $tel) as $p) if (!isset($R[$p['tipo']])) $R[$p['tipo']] = $p;
    try { require_once __DIR__ . '/bot.php'; $v = bot_persona('telegram', $tel, $usr); if ($v) $R['visitante'] = ['tipo' => 'visitante', 'nombre' => (string) ($v['nombre'] ?? '')] + $v; } catch (Throwable $e) {}
    return $R;
}
/* rol con el que está usando el bot: el elegido (si sigue vigente) o el primero */
function tgx_modo($chat, $usr = null, $tel = null, $R = null) {
    $R = $R ?? tgx_roles($chat, $usr, $tel); if (!$R) return '';
    $m = (string) ajuste('tgmodo:' . $chat, ''); return isset($R[$m]) ? $m : array_key_first($R);
}
function tgx_es_sala($chat) { $m = tgx_modo($chat); return $m === 'coordinador' || $m === 'operador'; }
/* quién hace el reporte: la sala o la ficha de custodio/chofer, según el rol elegido */
function tgx_actor($chat, $usr, $tel) {
    $R = tgx_roles($chat, $usr, $tel); $m = tgx_modo($chat, $usr, $tel, $R);
    if (in_array($m, ['coordinador', 'operador', 'custodio', 'chofer'], true)) return $R[$m];
    return $R['coordinador'] ?? $R['operador'] ?? $R['custodio'] ?? $R['chofer'] ?? null;
}

/* ---------- comandos del botón «Menú» de Telegram, según el rol ---------- */
function tgx_comandos_de($k, $varios) {
    $C = [
        'sala' => [['menu', 'Sala de control'], ['aprobar', 'Reportes por aprobar'], ['reporte', 'Enviar un reporte'], ['ruta', 'Servicios en curso'], ['novedades', 'Servicios con novedad'], ['programados', 'Servicios programados'], ['entregados', 'Entregados hoy'], ['vencimientos', 'Documentos por vencer'], ['gps', 'GPS con señal'], ['resumen', 'Resumen del día'], ['ayuda', 'Comandos']],
        'persona' => [['menu', 'Mis servicios'], ['reporte', 'Enviar un reporte'], ['panico', 'Botón de pánico'], ['servicio', 'Datos de mi servicio'], ['misreportes', 'Mis reportes'], ['sala', 'Contactar a la sala'], ['ayuda', 'Comandos']],
        'visitante' => [['menu', 'Consultar mis servicios'], ['ayuda', 'Comandos']],
    ][in_array($k, ['coordinador', 'operador'], true) ? 'sala' : (in_array($k, ['custodio', 'chofer'], true) ? 'persona' : 'visitante')];
    if ($varios) $C[] = ['rol', 'Cambiar de rol'];
    return array_map(fn($c) => ['command' => $c[0], 'description' => $c[1]], $C);
}
function tgx_comandos($chat, $k, $varios) {
    try {
        if (ajuste('tg_cmd_v', '') !== '1') { tg_api('setMyCommands', ['commands' => json_encode([['command' => 'start', 'description' => 'Empezar'], ['command' => 'menu', 'description' => 'Menú']])]); ajuste_guardar('tg_cmd_v', '1'); }
        tg_api('setMyCommands', ['commands' => json_encode(tgx_comandos_de($k, $varios), JSON_UNESCAPED_UNICODE), 'scope' => json_encode(['type' => 'chat', 'chat_id' => (int) $chat])]);
    } catch (Throwable $e) {}
}

/* ---------- pantallas ---------- */
function tgx_elegir($chat, $R) {
    $nom = ''; foreach ($R as $x) if (!empty($x['nombre'])) { $nom = $x['nombre']; break; }
    $kb = []; foreach ($R as $k => $x) $kb[] = [['text' => TGX_ROLES[$k] . (in_array($k, ['coordinador', 'operador'], true) ? ' · ' . $x['nombre'] : ''), 'callback_data' => 't:m:' . $k]];
    require_once __DIR__ . '/tg_mas.php'; [$usrE, $telE] = tgx_ident($chat); $kb = array_merge($kb, tgm_kb_vincular(tgm_staff_candidatos($usrE, $telE, $chat))); // 1.9.37
    tgr_enviar($chat, '👋 <b>' . tgh($nom !== '' ? $nom : 'Bienvenido') . '</b>' . "\n" . TGR_LINEA . "\n" . '🔀 <b>¿Cómo quiere usar el bot?</b>' . "\n" . 'Este Telegram tiene ' . count($R) . ' roles. Elija uno; puede cambiarlo cuando quiera con <b>«🔄 Cambiar de rol»</b> o /rol.', ['inline_keyboard' => $kb]);
    return true;
}
function tgx_kb_rol($varios) { return $varios ? [[['text' => '🔄 Cambiar de rol', 'callback_data' => 't:rol']]] : []; }
function tgx_menu($chat, $k, $R, $editar = null) {
    $varios = count($R) > 1; $x = $R[$k];
    if ($k === 'coordinador' || $k === 'operador') return tgs_menu($chat, $x, $editar, array_merge([[['text' => '⚠️ Geocercas', 'callback_data' => 't:geo']]], tgx_kb_rol($varios))); // 1.9.53
    if ($k === 'custodio' || $k === 'chofer') {
        $S = tgr_servicios($x); $F = [];
        foreach (array_slice($S, 0, 6, true) as $s) $F[] = [tgr_ico($s), $s['numero'] ?? '', tgr_ciudad($s['origen'] ?? '') . ' → ' . tgr_ciudad($s['destino'] ?? '') . (!empty($s['placa']) ? ' · ' . $s['placa'] : '')];
        $txt = tgr_tarjeta(TGX_ROLES[$k] . ' · ' . tgh($x['nombre']), $F ?: [['ℹ️', 'Servicios', 'No tiene servicios en curso']], $S ? 'Toque «Enviar reporte» para reportar en uno de sus servicios.' : 'Cuando la sala le asigne un servicio aparecerá aquí.');
        $kb = [[['text' => '📝 Enviar reporte', 'callback_data' => 'r:new'], ['text' => '🚨 Pánico', 'callback_data' => 'r:pan']],
            [['text' => '🚚 Mi servicio', 'callback_data' => 't:srv'], ['text' => '📜 Mis reportes', 'callback_data' => 't:mis']],
            [['text' => '🧭 Navegar', 'callback_data' => 't:nav'], ['text' => '🔍 Verificar precinto', 'callback_data' => 't:prec']], // 1.9.53
            [['text' => '📡 Ubicación en tiempo real', 'callback_data' => 't:viv'], ['text' => '☎ Sala de control', 'callback_data' => 't:sala']],
            [['text' => '🔄 Actualizar', 'callback_data' => 't:act']]];
        tgr_enviar($chat, $txt, ['inline_keyboard' => array_merge($kb, tgx_kb_rol($varios))]); return true;
    }
    // visitante o destinatario: el bot de consultas (si está activado) o el aviso de que aquí recibe los reportes
    require_once __DIR__ . '/bot.php';
    if (!empty(bot_cfg()['tg']) && bot_licencia()) { [$usr, $tel] = tgx_ident($chat); bot_tg_mensaje($chat, 'menu', $usr, $tel); if ($varios) tgr_enviar($chat, '🔀 <i>Puede cambiar de rol cuando quiera.</i>', ['inline_keyboard' => tgx_kb_rol(true)]); return true; }
    tgr_enviar($chat, tgr_tarjeta(TGX_ROLES['visitante'] . ' · ' . tgh($x['nombre'] ?? ''), [['🏢', 'Empresas', implode(', ', array_slice((array) ($x['empresas'] ?? []), 0, 5))]], 'Aquí recibirá los reportes de sus servicios.'), $varios ? ['inline_keyboard' => tgx_kb_rol(true)] : null);
    return true;
}
/* /start, /menu: con un rol va directo; con varios pregunta (salvo que ya haya elegido y no pida cambiar) */
function tgx_inicio($chat, $usr, $tel, $forzar_elegir = false) {
    $R = tgx_roles($chat, $usr, $tel);
    // 1.9.35: coordinador u operador que aún no vinculó este Telegram: se le ofrece vincularlo (código a su correo)
    require_once __DIR__ . '/tg_mas.php'; $cands = tgm_staff_candidatos($usr, $tel, $chat); // 1.9.37: también si ya vinculó otro de sus usuarios de la sala
    if ($cands && (!$R || (int) ajuste('tgof:' . $chat, 0) < time() - 86400)) { ajuste_guardar('tgof:' . $chat, (string) time()); tgm_ofrecer_vinculo($chat, $cands); if (!$R) return true; }
    if (!$R) return false;
    $elegido = (string) ajuste('tgmodo:' . $chat, '');
    if (count($R) > 1 && ($forzar_elegir || !isset($R[$elegido]))) return tgx_elegir($chat, $R);
    $k = tgx_modo($chat, $usr, $tel, $R); ajuste_guardar('tgmodo:' . $chat, $k); tgx_comandos($chat, $k, count($R) > 1);
    return tgx_menu($chat, $k, $R);
}
function tgx_ayuda($chat, $k, $varios) {
    $L = array_map(fn($c) => ['▫️', '/' . $c['command'], $c['description']], tgx_comandos_de($k, $varios));
    $pie = in_array($k, ['coordinador', 'operador'], true) ? 'También puede escribir una guía o una placa para buscarla.' : (in_array($k, ['custodio', 'chofer'], true) ? 'Para que la sala lo siga, comparta su ubicación en tiempo real con este bot (📎 → Ubicación → En tiempo real).' : 'También puede escribir el número de guía o la placa.');
    tgr_enviar($chat, tgr_tarjeta('ℹ️ Comandos · ' . TGX_ROLES[$k], $L, $pie), ['inline_keyboard' => [[['text' => '☰ Menú', 'callback_data' => in_array($k, ['coordinador', 'operador'], true) ? 'g:m' : 't:act']]]]); return true;
}

/* ---------- entrada ---------- */
function tgx_mensaje($chat, $m, $usr, $tel) {
    $txt = trim((string) ($m['text'] ?? ''));
    if ($txt === '' || preg_match('#^/(start\s+v\d|vincular)#i', $txt)) return false; // el vínculo de la sala lo atiende tg_sala
    $pp = (string) ajuste('tgprec:' . $chat, ''); /* 1.9.53: respuesta a «Verificar precinto» */
    if ($pp !== '' && $txt[0] !== '/') { ajuste_guardar('tgprec:' . $chat, ''); require_once __DIR__ . '/campo.php'; $p = tgx_actor($chat, $usr, $tel); $s = doc_get('servicios/' . $pp) ?: [];
        if ($p && $s) { [$ok, $msg] = campo_verificar_precinto($pp, $s, $p, $txt, 'telegram'); tgr_enviar($chat, ($ok ? '✅ ' : '⚠️ ') . tgh($msg)); return true; } }
    if (preg_match('#^/rol\b#i', $txt)) { $R = tgx_roles($chat, $usr, $tel); if (!$R) return false; return count($R) > 1 ? tgx_elegir($chat, $R) : tgx_inicio($chat, $usr, $tel); }
    if (preg_match('#^/(start|menu|inicio|sala)\b#i', $txt)) { tgr_fin($chat); return tgx_inicio($chat, $usr, $tel); }
    if (preg_match('#^/(servicio|misreportes|sala)\b#i', $txt, $mc)) { // 1.9.35: comandos del custodio y del chofer
        $R = tgx_roles($chat, $usr, $tel); $k = tgx_modo($chat, $usr, $tel, $R);
        if (!in_array($k, ['custodio', 'chofer'], true)) return false;
        require_once __DIR__ . '/tg_mas.php'; $c = strtolower($mc[1]);
        return $c === 'sala' ? tgm_contacto($chat) : ($c === 'servicio' ? tgm_mi_servicio($chat, $R[$k]) : tgm_mis_reportes($chat, $R[$k]));
    }
    if (preg_match('#^/(ayuda|help|comandos)\b#i', $txt)) { $R = tgx_roles($chat, $usr, $tel); if (!$R) return false; return tgx_ayuda($chat, tgx_modo($chat, $usr, $tel, $R), count($R) > 1); }
    return false;
}
function tgx_boton($chat, $data, $usr, $tel, $msgId = null) {
    if ($data === 't:rol') { $R = tgx_roles($chat, $usr, $tel); return $R ? tgx_elegir($chat, $R) : true; }
    if (preg_match('/^t:m:(coordinador|operador|custodio|chofer|visitante)$/', $data, $mm)) {
        $R = tgx_roles($chat, $usr, $tel); if (!isset($R[$mm[1]])) { tgr_enviar($chat, tgr_aviso('ℹ️', 'Rol no disponible', 'Este Telegram ya no tiene ese rol.')); return true; }
        tgr_fin($chat); ajuste_guardar('tgmodo:' . $chat, $mm[1]); tgx_comandos($chat, $mm[1], count($R) > 1);
        return tgx_menu($chat, $mm[1], $R);
    }
    // 1.9.53: navegar al destino (o a la salida), verificar el precinto y geocercas
    if (preg_match('/^t:(nav|prec)(?::([A-Za-z0-9_-]+))?$/', $data, $mn)) {
        require_once __DIR__ . '/campo.php'; $p = tgx_actor($chat, $usr, $tel); if (!$p) { tgr_enviar($chat, tgr_sin_ficha()); return true; }
        $S = tgr_servicios($p); if (!$S) { tgr_enviar($chat, tgr_aviso('ℹ️', 'Sin servicios', 'No tiene servicios en curso.')); return true; }
        $sid = $mn[2] ?? ''; if ($sid === '' && count($S) === 1) $sid = (string) array_key_first($S);
        if ($sid === '' || !isset($S[$sid])) { $kb = []; foreach (array_slice($S, 0, 8, true) as $id => $s) $kb[] = [['text' => ($s['numero'] ?? '') . ' · ' . tgr_ciudad($s['origen'] ?? '') . ' → ' . tgr_ciudad($s['destino'] ?? ''), 'callback_data' => 't:' . $mn[1] . ':' . $id]];
            tgr_enviar($chat, '<b>¿En cuál servicio?</b>', ['inline_keyboard' => $kb]); return true; }
        $s = $S[$sid];
        if ($mn[1] === 'nav') { $sal = empty($s['inicioRuta']); [$ll, $dir, $g, $w] = campo_nav($s, $sal);
            if ($ll) tg_api('sendLocation', ['chat_id' => $chat, 'latitude' => $ll[0], 'longitude' => $ll[1]]);
            tgr_enviar($chat, '🧭 <b>' . ($sal ? 'Navegar a la salida' : 'Navegar al destino') . '</b> · ' . tgh($s['numero'] ?? '') . "
📍 " . tgh($dir), ['inline_keyboard' => [[['text' => 'Google Maps', 'url' => $g], ['text' => 'Waze', 'url' => $w]]]]); return true; }
        ajuste_guardar('tgprec:' . $chat, $sid); tgr_enviar($chat, '🔍 <b>Verificar precinto</b> · ' . tgh($s['numero'] ?? '') . "
" . 'Escriba el número del precinto que ve en el camión.'); return true;
    }
    if ($data === 't:geo') { require_once __DIR__ . '/campo.php'; $A = campo_geo_alertas();
        tgr_enviar($chat, $A ? '<b>Geocercas · ' . count($A) . '</b>' . "
" . implode("
", array_map(fn($a) => tgh(campo_geo_txt($a)), $A)) : '✅ <b>Geocercas</b>' . "
" . 'Ningún servicio en zonas de riesgo ni detenido en zonas prohibidas.'); return true; }
    if ($data === 't:act') { $R = tgx_roles($chat, $usr, $tel); return $R ? tgx_menu($chat, tgx_modo($chat, $usr, $tel, $R), $R) : true; }
    if (preg_match('/^t:vinc:([A-Za-z0-9_-]+)$/', $data, $mv)) { require_once __DIR__ . '/tg_mas.php'; return tgm_enviar_codigo($chat, $usr, $tel, $mv[1]); } // 1.9.37: vincular otro usuario de la sala
    if (in_array($data, ['t:mis', 't:srv', 't:sala', 't:vinc'], true)) { // 1.9.35
        require_once __DIR__ . '/tg_mas.php';
        if ($data === 't:sala') return tgm_contacto($chat);
        if ($data === 't:vinc') return tgm_enviar_codigo($chat, $usr, $tel);
        $R = tgx_roles($chat, $usr, $tel); $k = tgx_modo($chat, $usr, $tel, $R); $p = in_array($k, ['custodio', 'chofer'], true) ? $R[$k] : ($R['custodio'] ?? $R['chofer'] ?? null);
        if (!$p) { tgr_enviar($chat, tgr_sin_ficha()); return true; }
        return $data === 't:mis' ? tgm_mis_reportes($chat, $p) : tgm_mi_servicio($chat, $p);
    }
    if ($data === 't:viv') {
        tgr_enviar($chat, tgr_tarjeta('📡 Ubicación en tiempo real', [['1️⃣', 'Paso 1', 'toque 📎 (adjuntar) en este chat'], ['2️⃣', 'Paso 2', 'elija «Ubicación»'], ['3️⃣', 'Paso 3', '«Compartir ubicación en tiempo real» y elija «8 horas» o «Hasta que la detenga»']], 'La sala lo ve en el mapa como un GPS más, aparte de la app. Para dejar de compartirla toque «Detener».'), ['inline_keyboard' => [[['text' => '⬅️ Volver al menú', 'callback_data' => 't:act']]]]);
        return true;
    }
    return false;
}
