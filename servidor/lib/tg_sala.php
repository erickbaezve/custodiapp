<?php
/* 1.9.29: la sala de control por Telegram (coordinadores y operadores). Telegram es la alternativa cuando no hay datos móviles
   (muchos planes lo incluyen gratis): desde el bot se aprueban o rechazan los reportes de custodios y choferes, se envían reportes de
   cualquier servicio, se consultan los servicios en ruta y su última ubicación, y llega un aviso al instante con cada reporte nuevo.

   Seguridad: el Telegram de un coordinador u operador se vincula con un código de un solo uso (10 minutos) que genera la app en
   «Mi cuenta → Sala por Telegram». El vínculo se guarda en el servidor (ajustes «tgs:<chat>» y «tgsu:<usuario>»), no en el perfil, y en
   cada mensaje se comprueba que el usuario siga activo y con rol de coordinador u operador. Quitar el acceso corta también Telegram. */
require_once __DIR__ . '/docs.php';
require_once __DIR__ . '/telegram.php';
require_once __DIR__ . '/tg_reporte.php';

/* ---------- vínculo ----------
   1.9.37: un mismo Telegram puede tener vinculados varios usuarios de la sala (p. ej. el coordinador y el operador de la misma persona).
   «tgs:<chat>» guarda la lista de usuarios (antes, uno solo: se sigue leyendo); «tgsu:<usuario>» su chat. Con el rol elegido en
   el bot (coordinador u operador) actúa ese usuario: las aprobaciones y la bitácora quedan a su nombre. */
function tgs_uids($chat) { $v = (string) ajuste('tgs:' . $chat, ''); if ($v === '') return []; $j = json_decode($v, true); return array_values(array_unique(array_filter(array_map('strval', is_array($j) ? $j : [$v])))); }
function tgs_uids_guardar($chat, $L) { ajuste_guardar('tgs:' . $chat, $L ? json_encode(array_values(array_unique($L))) : ''); }
function tgs_uno($chat, $uid) {
    $u = q1('SELECT id, rol, activo FROM usuarios WHERE id=?', [$uid]);
    if (!$u || !(int) $u['activo'] || !in_array($u['rol'], ['admin', 'operador'], true) || (string) ajuste('tgsu:' . $uid, '') !== (string) $chat) return null;
    $pf = doc_get('perfiles/' . $uid) ?: [];
    $nom = trim((string) ($pf['nombre'] ?? '')); if ($nom === '') $nom = $u['rol'] === 'admin' ? 'Coordinador' : 'Operador';
    return ['tipo' => 'sala', 'id' => $uid, 'uid' => $uid, 'rol' => $u['rol'], 'nombre' => $nom];
}
/* usuarios de la sala vinculados a este Telegram, por rol: ['coordinador' => …, 'operador' => …] */
function tgs_usuarios($chat) { $o = []; foreach (tgs_uids($chat) as $uid) { $u = tgs_uno($chat, $uid); if ($u) { $k = $u['rol'] === 'admin' ? 'coordinador' : 'operador'; if (!isset($o[$k])) $o[$k] = $u; } } return $o; }
/* el usuario de la sala con el que se está usando el bot (el del rol elegido; si no, el coordinador) */
function tgs_usuario($chat) {
    $U = tgs_usuarios($chat); if (!$U) return null;
    $m = (string) ajuste('tgmodo:' . $chat, ''); return $U[$m] ?? ($U['coordinador'] ?? $U['operador']);
}
function tgs_codigo($uid) {
    $c = (string) random_int(100000, 999999);
    ajuste_guardar('tgv:' . $c, json_encode(['uid' => $uid, 't' => time()]));
    return $c;
}
function tgs_vincular($chat, $code) {
    $f = json_decode((string) ajuste('tgvf:' . $chat, ''), true) ?: ['n' => 0, 't' => time()];
    if ($f['t'] < time() - 3600) $f = ['n' => 0, 't' => time()];
    if ($f['n'] >= 5) { tgr_enviar($chat, tgr_aviso('⛔', 'Demasiados intentos', 'Espere una hora y genere un código nuevo en la app.')); return true; }
    $code = preg_replace('/\D/', '', (string) $code); $v = $code !== '' ? json_decode((string) ajuste('tgv:' . $code, ''), true) : null;
    if (!$v || ($v['t'] ?? 0) < time() - 600) { $f['n']++; ajuste_guardar('tgvf:' . $chat, json_encode($f)); tgr_enviar($chat, tgr_aviso('⚠️', 'Código no válido o vencido', 'Genere uno nuevo en la app: <b>Mi cuenta → Sala por Telegram</b>.')); return true; }
    ajuste_guardar('tgv:' . $code, ''); $uid = (string) $v['uid'];
    $ant = (string) ajuste('tgsu:' . $uid, ''); if ($ant !== '' && $ant !== (string) $chat) tgs_uids_guardar($ant, array_diff(tgs_uids($ant), [$uid])); // el usuario deja su Telegram anterior
    $L = tgs_uids($chat); $L[] = $uid; tgs_uids_guardar($chat, $L); ajuste_guardar('tgsu:' . $uid, (string) $chat); ajuste_guardar('tgvf:' . $chat, '');
    try { auditar('tg_sala_vinculado', $uid, $uid); } catch (Throwable $e) {}
    $u = tgs_uno($chat, $uid);
    if (!$u) { tgr_enviar($chat, tgr_aviso('⛔', 'Sin acceso', 'Su usuario no tiene acceso de coordinador u operador.')); return true; }
    $k = $u['rol'] === 'admin' ? 'coordinador' : 'operador'; ajuste_guardar('tgmodo:' . $chat, $k);
    tgr_enviar($chat, tgr_tarjeta('✅ Telegram vinculado', [['👤', 'Usuario', $u['nombre']], ['🛡', 'Rol', $u['rol'] === 'admin' ? 'Coordinador' : 'Operador']], 'Desde aquí puede manejar la sala de control aunque no tenga datos móviles.' . (count(tgs_usuarios($chat)) > 1 ? ' Este Telegram tiene varios usuarios de la sala: cambie con «🔄 Cambiar de rol».' : '')));
    require_once __DIR__ . '/tg_roles.php'; tgx_comandos($chat, $k, count(tgx_roles($chat)) > 1); // 1.9.31
    tgs_menu($chat, $u); return true;
}
function tgs_desvincular($uid) {
    $c = (string) ajuste('tgsu:' . $uid, ''); if ($c !== '') tgs_uids_guardar($c, array_diff(tgs_uids($c), [(string) $uid])); ajuste_guardar('tgsu:' . $uid, '');
    return $c !== '';
}
function tgs_chats() {
    $o = [];
    foreach (q("SELECT clave, valor FROM ajustes WHERE clave LIKE 'tgsu:%'")->fetchAll() as $r) {
        if ((string) $r['valor'] === '') continue; $chat = (string) $r['valor'];
        if (tgs_usuarios($chat)) $o[$chat] = 1;
    }
    return array_map('strval', array_keys($o)); // sin repetir el chat (coordinador y operador en el mismo Telegram)
}

/* ---------- datos ---------- */
function tgs_servicios_activos() {
    $o = [];
    foreach (q("SELECT path, data FROM docs WHERE coll='servicios' AND eliminado=0")->fetchAll() as $r) {
        $s = json_decode((string) $r['data'], true); if (!is_array($s) || ($s['estado'] ?? '') === 'entregado') continue; // 1.9.38: también los de ejemplo, para probar
        $o[substr($r['path'], 10)] = $s;
    }
    uasort($o, fn($a, $b) => strcmp((string) ($b['actualizado'] ?? ''), (string) ($a['actualizado'] ?? '')));
    return $o;
}
/* 1.9.59: aprobar de una vez los reportes pendientes de un mismo convoy (mismo convoyGrupo). Devuelve [aprobados, errores] */
function tgs_convoy_pend($grupo) { $o = []; if ($grupo === '') return $o; if (function_exists('licencia_funcion') && !licencia_funcion('convoy')) return $o; /* 1.9.67 */ foreach (tgs_pendientes() as $p => $d) if ((string) ($d['convoyGrupo'] ?? '') === $grupo) $o[$p] = $d; return $o; }
function tgs_aprobar_convoy($grupo, $u, $canal = 'Telegram') {
    $n = 0; $err = []; foreach (tgs_convoy_pend((string) $grupo) as $p => $d) { [$ok, $m] = tgs_aprobar($p, $d, $u, $canal); if ($ok) $n++; else $err[] = ($d['numero'] ?? '') . ': ' . $m; }
    return [$n, $err];
}
function tgs_pendientes() {
    $o = [];
    foreach (q("SELECT path, data FROM docs WHERE coll LIKE 'propuestas/%/items' AND eliminado=0 AND data LIKE ?", ['%"rev":"pendiente"%'])->fetchAll() as $r) {
        $d = json_decode((string) $r['data'], true); if (!is_array($d) || ($d['rev'] ?? '') !== 'pendiente') continue;
        $o[$r['path']] = $d;
    }
    uasort($o, fn($a, $b) => strcmp((string) ($a['t'] ?? ''), (string) ($b['t'] ?? '')));
    return $o;
}
function tgs_h($path) { return substr(hash('sha256', $path), 0, 16); }
function tgs_pend_de($h) { foreach (tgs_pendientes() as $p => $d) if (tgs_h($p) === $h) return [$p, $d]; return null; }
function tgs_ciudad($c) { return trim(explode(' (', (string) $c)[0]); }
function tgs_hora($iso) { $t = strtotime((string) $iso); return $t ? date('d/m H:i', $t) : ''; }
function tgs_ico($s) { return ['programado' => '🗓', 'cargue' => '📦', 'ruta' => '🟢', 'detenido' => '🟡', 'novedad' => '🔴', 'entregado' => '✅'][$s['estado'] ?? ''] ?? '•'; }
const TGS_ESTADOS = ['programado' => 'Programado', 'cargue' => 'En cargue', 'ruta' => 'En ruta', 'detenido' => 'Detenido', 'novedad' => 'Con novedad', 'entregado' => 'Entregado'];
function tgs_hace($ms) { if (!$ms) return ''; $m = (int) round((ahora_ms() - (int) $ms) / 60000); return $m < 1 ? 'hace menos de 1 min' : ($m < 120 ? 'hace ' . $m . ' min' : 'hace ' . round($m / 60) . ' h'); }

/* GPS del servicio (custodio, custodio 2, chofer y camión), el más reciente primero */
function tgs_gps_servicio($s) {
    require_once __DIR__ . '/gps.php'; esquema_gps_asig();
    $c = []; $w = []; $e1 = (string) ($s['escolta']['escId'] ?? ''); $e2 = (string) ($s['escolta2']['escId'] ?? ''); $ch = (string) ($s['conductor']['conId'] ?? ''); $pl = strtoupper(preg_replace('/\s+/', '', (string) ($s['placa'] ?? '')));
    foreach ([$e1, $e2] as $x) if ($x !== '') { $w[] = "(asig_tipo='custodio' AND asig_id=?)"; $c[] = $x; }
    if ($ch !== '') { $w[] = "(asig_tipo='chofer' AND asig_id=?)"; $c[] = $ch; }
    if ($pl !== '') { $w[] = 'UPPER(placa)=?'; $c[] = $pl; }
    if (!$w) return [];
    return q('SELECT imei, nombre, protocolo, asig_tipo, asig_nombre, lat, lon, vel, ultimo FROM gps_dispositivos WHERE activo=1 AND lat IS NOT NULL AND ultimo IS NOT NULL AND (' . implode(' OR ', $w) . ') ORDER BY ultimo DESC LIMIT 6', $c)->fetchAll();
}
function tgs_gps_nom($d) { return ($d['asig_tipo'] === 'chofer' ? 'Chofer ' : ($d['asig_tipo'] === 'custodio' ? 'Custodio ' : 'Equipo ')) . ($d['asig_nombre'] ?: ($d['nombre'] ?: $d['imei'])) . (($d['protocolo'] ?? '') === 'telegram' ? ' · Telegram' : ''); }

/* ---------- pantallas ---------- */
function tgs_menu($chat, $u, $editar = null, $extra = null) {
    if ($extra === null) { require_once __DIR__ . '/tg_roles.php'; $extra = tgx_kb_rol(count(tgx_roles($chat)) > 1); }
    $P = count(tgs_pendientes()); $S = tgs_servicios_activos(); $R = 0; $N = 0; $G = 0;
    foreach ($S as $s) { $e = $s['estado'] ?? ''; if (in_array($e, ['ruta', 'detenido', 'novedad', 'cargue'], true)) $R++; if ($e === 'programado') $G++; if ($e === 'novedad' || ($s['ultimoNivel'] ?? '') === 'crit' || !empty($s['panico'])) $N++; }
    $txt = tgr_tarjeta('🛰 Sala de control', [['👤', $u['rol'] === 'admin' ? 'Coordinador' : 'Operador', $u['nombre']], '-',
        ['📋', 'Por aprobar', (string) $P], ['🚚', 'En curso', (string) $R], ['🗓', 'Programados', (string) $G], ['🔴', 'Con novedad', (string) $N]],
        '🔎 Escriba una guía o una placa para buscarla. Actualizado ' . date('H:i') . '.');
    $kb = ['inline_keyboard' => [
        [['text' => '📋 Por aprobar (' . $P . ')', 'callback_data' => 'g:p'], ['text' => '📝 Enviar reporte', 'callback_data' => 'g:rep']],
        [['text' => '🚚 En curso (' . $R . ')', 'callback_data' => 'g:r'], ['text' => '🔴 Novedades (' . $N . ')', 'callback_data' => 'g:n']],
        [['text' => '🗓 Programados', 'callback_data' => 'g:prog'], ['text' => '✅ Entregados hoy', 'callback_data' => 'g:ent']],
        [['text' => '⚠️ Vencimientos', 'callback_data' => 'g:ven'], ['text' => '📡 GPS', 'callback_data' => 'g:gps']],
        [['text' => '📊 Resumen del día', 'callback_data' => 'g:res'], ['text' => '🔎 Buscar', 'callback_data' => 'g:bus']],
        [['text' => '🔗 Vincular otro usuario', 'callback_data' => 'g:vinc'], ['text' => '🔄 Actualizar', 'callback_data' => 'g:m']],
    ]];
    $kb['inline_keyboard'] = array_merge($kb['inline_keyboard'], $extra);
    tgr_enviar($chat, $txt, $kb); return true;
}
function tgs_kb_menu($extra = []) { return ['inline_keyboard' => array_merge($extra, [[['text' => '☰ Menú', 'callback_data' => 'g:m']]])]; }
/* 1.9.96: «2 camiones · AB123CD, XY987ZW» cuando el reporte es para todo el convoy (vacío si no) */
function tgs_convoy_txt($d) { if (empty($d['convoyGrupo'])) return ''; $G = tgs_convoy_pend((string) $d['convoyGrupo']); if (count($G) < 2) return '';
    return count($G) . ' camiones · ' . implode(', ', array_filter(array_map(fn($x) => (string) ($x['placa'] ?? ''), $G))); }
function tgs_item_txt($d, $titulo = '📋 Reporte por aprobar') {
    $rec = !empty($d['recibeNombre']) || !empty($d['recibe']) ? ($d['recibeNombre'] ?? $d['recibe']) . (!empty($d['recibeDoc']) ? ' · Doc. ' . $d['recibeDoc'] : '') : '';
    return tgr_tarjeta($titulo . ' · Guía ' . tgh($d['numero'] ?? '—'), [
        ['🏢', 'Cliente', (string) ($d['cliente'] ?? '')], ['🚛', 'Placa', (string) ($d['placa'] ?? '')],
        ['👤', 'Por', ($d['porNombre'] ?? '—') . (($d['fuente'] ?? '') === 'telegram' ? ' (Telegram)' : '')], ['🕒', 'Hora', tgs_hora($d['t'] ?? '')], '-',
        ['📍', 'Ubicación', ($d['ubicacion'] ?? '—') . (!empty($d['coords']) ? ' (' . $d['coords'] . ')' : '')],
        ['📡', 'GPS de', !empty($d['gpsQuien']) ? $d['gpsQuien'] . (!empty($d['precision']) ? ' (±' . $d['precision'] . ' m)' : '') : ''],
        ['🚦', 'Estado', TGS_ESTADOS[$d['estado'] ?? ''] ?? (string) ($d['estado'] ?? '')], ['📌', 'Evento', (string) ($d['novedadTipo'] ?? '')], ['✍️', 'Detalle', (string) ($d['novedad'] ?? '')],
        ['🚚', 'Convoy', tgs_convoy_txt($d)],
        ['🔒', 'Precintos nuevos', implode(', ', (array) ($d['precintosNuevos'] ?? []))], ['🧑', 'Recibe', $rec], ['📷', 'Fotos', !empty($d['fotos']) ? (string) count($d['fotos']) : '']]);
}
function tgs_item_kb($path, $d) { // ✅ / ✖ / ubicación / fotos
    $h = tgs_h($path); $F = [[['text' => '✅ Aprobar y enviar', 'callback_data' => 'g:a:' . $h], ['text' => '✖ No enviar', 'callback_data' => 'g:x:' . $h]]];
    $F2 = []; if (!empty($d['coords'])) $F2[] = ['text' => '🗺 Ver ubicación', 'callback_data' => 'g:l:' . $h]; if (!empty($d['fotos'])) $F2[] = ['text' => '📷 Ver fotos (' . count($d['fotos']) . ')', 'callback_data' => 'g:f:' . $h];
    if ($F2) $F[] = $F2;
    $nc = !empty($d['convoyGrupo']) ? count(tgs_convoy_pend((string) $d['convoyGrupo'])) : 0;
    if ($nc > 1) $F[] = [['text' => '🚚 Aprobar todo el convoy (' . $nc . ')', 'callback_data' => 'g:ac:' . $h]];
    return ['inline_keyboard' => $F];
}
const TGS_MOTIVOS = ['La ubicación no coincide', 'Fotos poco claras o faltantes', 'Falta información en el detalle', 'Evento equivocado', 'Reporte duplicado'];
/* 1.9.57: cada motivo con su ícono (el «▫️» se veía como un cuadro gris vacío en el iPhone) */
const TGS_MOTIVOS_ICO = ['📍', '📷', '📝', '🔁', '♻️'];
/* 1.9.32: los reportes por aprobar se revisan uno por uno en la misma tarjeta («1 de 5», anterior / siguiente) */
function tgs_pend_lista($chat, $i = 0, $pre = '') {
    $P = tgs_pendientes(); $n = count($P);
    if (!$n) { tgr_enviar($chat, ($pre !== '' ? $pre . "\n\n" : '') . tgr_aviso('✅', 'Todo al día', 'No hay reportes por aprobar.'), tgs_kb_menu()); return true; }
    $i = max(0, min((int) $i, $n - 1)); $path = array_keys($P)[$i]; $d = $P[$path];
    $kb = tgs_item_kb($path, $d)['inline_keyboard'];
    $nav = []; if ($i > 0) $nav[] = ['text' => '⬅️ Anterior', 'callback_data' => 'g:pi:' . ($i - 1)]; if ($i < $n - 1) $nav[] = ['text' => 'Siguiente ➡️', 'callback_data' => 'g:pi:' . ($i + 1)];
    if ($nav) $kb[] = $nav; $kb[] = [['text' => '☰ Menú', 'callback_data' => 'g:m']];
    tgr_enviar($chat, ($pre !== '' ? $pre . "\n\n" : '') . tgs_item_txt($d, '📋 Por aprobar · ' . ($i + 1) . ' de ' . $n), ['inline_keyboard' => $kb]); return true;
}
function tgs_srv_txt($s) {
    $e = $s['escolta'] ?? []; $c = $s['conductor'] ?? [];
    $F = [['🏢', 'Cliente', (string) ($s['cliente'] ?? '')], ['🛣', 'Ruta', tgs_ciudad($s['origen'] ?? '') . ' → ' . tgs_ciudad($s['destino'] ?? '')], ['🚛', 'Placa', (string) ($s['placa'] ?? '')], '-',
        ['🧑‍✈️', 'Chofer', ($c['nombre'] ?? '—') . (!empty($c['tel']) ? ' · ' . $c['tel'] : '')],
        ['🛡', 'Custodio', !empty($s['sinEscolta']) || empty($e['nombre']) ? 'Sin custodio' : $e['nombre'] . (!empty($e['tel']) ? ' · ' . $e['tel'] : '')],
        ['🛡', 'Custodio 2', (string) ($s['escolta2']['nombre'] ?? '')], '-',
        ['🚦', 'Estado', (TGS_ESTADOS[$s['estado'] ?? ''] ?? '—') . (!empty($s['actualizado']) ? ' · ' . tgs_hora($s['actualizado']) : '')],
        ['📍', 'Ubicación', (string) ($s['ubicacion'] ?? '')], ['📌', 'Última novedad', (string) ($s['ultimaNovedad'] ?? '')],
        ['📡', 'GPS', !empty($s['gpsVivo']['ms']) ? ($s['gpsVivo']['quien'] ?? 'en vivo') . ' · ' . tgs_hace($s['gpsVivo']['ms']) : '']];
    return tgr_tarjeta(tgs_ico($s) . ' Guía ' . tgh($s['numero'] ?? '—'), $F);
}
function tgs_srv_lista($chat, $solo_novedad) {
    $o = []; foreach (tgs_servicios_activos() as $sid => $s) {
        if ($solo_novedad && !(($s['estado'] ?? '') === 'novedad' || ($s['ultimoNivel'] ?? '') === 'crit' || !empty($s['panico']))) continue;
        if (!$solo_novedad && ($s['estado'] ?? '') === 'programado') continue;
        $o[$sid] = $s;
    }
    if (!$o) { tgr_enviar($chat, $solo_novedad ? tgr_aviso('✅', 'Sin novedades', 'No hay servicios con novedad.') : tgr_aviso('ℹ️', 'Sin servicios', 'No hay servicios en curso.'), tgs_kb_menu()); return true; }
    $txt = '<b>' . ($solo_novedad ? '🔴 Servicios con novedad' : '🚚 Servicios en curso') . ' (' . count($o) . ')</b>' . "\n" . TGR_LINEA; $kb = [];
    foreach (array_slice($o, 0, 20, true) as $sid => $s) {
        $txt .= "\n\n" . tgs_ico($s) . ' <b>' . tgh($s['numero'] ?? '—') . '</b> · ' . tgh(tgs_ciudad($s['origen'] ?? '') . ' → ' . tgs_ciudad($s['destino'] ?? '')) . "\n" . '    📍 ' . tgh($s['ubicacion'] ?? '—') . (!empty($s['actualizado']) ? ' · <i>' . tgh(tgs_hora($s['actualizado'])) . '</i>' : '')
            . (!empty($s['ultimaNovedad']) && $solo_novedad ? "\n" . '    📌 ' . tgh(mb_substr($s['ultimaNovedad'], 0, 120)) : '');
        $kb[] = [['text' => tgs_ico($s) . ' ' . ($s['numero'] ?? '—') . ' · ' . ($s['placa'] ?? ''), 'callback_data' => 'g:s:' . $sid]];
    }
    if (count($o) > 20) $txt .= "\n\n<i>Se muestran 20 de " . count($o) . '. Escriba la guía o la placa para buscar otro.</i>';
    $kb[] = [['text' => '☰ Menú', 'callback_data' => 'g:m']];
    tgr_enviar($chat, $txt, ['inline_keyboard' => $kb]); return true;
}
function tgs_srv_detalle($chat, $sid) {
    $s = doc_get('servicios/' . $sid); if (!$s) { tgr_enviar($chat, tgr_aviso('ℹ️', 'Servicio no disponible', 'Ese servicio ya no existe.')); return true; }
    $kb = [[['text' => '📝 Reportar', 'callback_data' => 'r:s:' . $sid], ['text' => '🗺 Última ubicación', 'callback_data' => 'g:L:' . $sid]], [['text' => '📜 Historial', 'callback_data' => 'g:h:' . $sid]], [['text' => '⬅️ En curso', 'callback_data' => 'g:r'], ['text' => '☰ Menú', 'callback_data' => 'g:m']]];
    tgr_enviar($chat, tgs_srv_txt($s), ['inline_keyboard' => $kb]); return true;
}
function tgs_ubicacion($chat, $coords, $txt, $kb = null) {
    $c = array_map('floatval', explode(',', str_replace(' ', '', (string) $coords)));
    if (count($c) !== 2 || (!$c[0] && !$c[1])) { tgr_enviar($chat, tgr_aviso('ℹ️', 'Sin coordenadas', 'No hay coordenadas registradas.'), $kb); return; }
    tgr_editar_desde($chat, null); // el mapa va como mensaje nuevo y la tarjeta debajo
    tg_api('sendLocation', ['chat_id' => $chat, 'latitude' => $c[0], 'longitude' => $c[1]]);
    if ($txt !== '') tgr_enviar($chat, $txt, $kb);
}

/* ---------- aprobar, rechazar y publicar (las mismas reglas que la app) ---------- */
function tgs_nivel($r) { if (($r['estado'] ?? '') === 'novedad') return 'crit'; if (!empty($r['demora']) || ($r['estado'] ?? '') === 'detenido') return 'prec'; return 'ok'; }
function tgs_nov_txt($r) {
    $t = implode(': ', array_filter([(string) ($r['novedadTipo'] ?? ''), (string) ($r['novedad'] ?? '')]));
    $p = $r['permanencia'] ?? null;
    if ($p) { $pt = ($p['enCurso'] ? 'Detenido hace ' : 'Permanencia: ') . $p['min'] . ' min' . ($p['lugar'] ? ' en ' . $p['lugar'] : '') . (!empty($r['demora']) ? ' · DEMORA EXCESIVA' : ''); $t = $t !== '' ? $t . ' · ' . $pt : $pt; }
    return $t;
}
/* publica el reporte en el servicio, actualiza su resumen, dispara los avisos de salida/entrega y envía el correo. Devuelve [id, correo] */
/* 1.9.89: la marca manual de una parada (llegó / salió), igual que extraServicio() de la app, para reportes aprobados o publicados por Telegram */
function tgs_pnom($p) { return (string) (($p['nombre'] ?? '') ?: ($p['n'] ?? '')); }
/* 1.9.107 (pedido del dueño: «en una parada el chofer marca el reinicio, la sala también y el custodio también; con uno basta»):
   una llegada o una salida de parada se registra una sola vez. parada_ya_hecha: ya quedó en el servicio; parada_pend_otro: otro
   del servicio ya la envió y espera aprobación. El servicio guarda paradaPend para que todas las apps muestren «esperando aprobación». */
function parada_ya_hecha($s, $pa) { $i = (int) ($pa['i'] ?? -1); if ($i < 0) return null; $E = array_values((array) ($s['paradasEst'] ?? [])); $e = (array) ($E[$i] ?? []);
    if (($pa['a'] ?? '') === 'salio') return !empty($e['salio']) ? (string) (($e['porS'] ?? '') ?: 'otra persona') : null;
    return (!empty($e['llego']) && empty($e['salio'])) ? (string) (($e['por'] ?? '') ?: 'otra persona') : null; }
function parada_pend_otro($s, $pa, $excluir = '') { $p = (array) ($s['paradaPend'] ?? []);
    if (!$p || ($p['path'] ?? '') === $excluir || (int) ($p['i'] ?? -9) !== (int) ($pa['i'] ?? -1) || ($p['a'] ?? '') !== ($pa['a'] ?? '')) return null;
    $d = doc_get((string) ($p['path'] ?? '')); return ($d && ($d['rev'] ?? '') === 'pendiente') ? (string) (($p['por'] ?? '') ?: 'otra persona') : null; }
function parada_pend_limpiar($path, $d) { $sid = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($d['servicioId'] ?? '')); if ($sid === '') return;
    $s = doc_get('servicios/' . $sid); if ($s && (($s['paradaPend']['path'] ?? '') === $path)) { unset($s['paradaPend']); doc_put('servicios/' . $sid, $s, 'servidor'); } }
function tgs_parada_marcar($s, $rep) {
    $pa = $rep['parada'] ?? null; if (!is_array($pa) || !in_array($pa['a'] ?? '', ['llego', 'salio'], true)) return [];
    $P = array_values((array) ($s['paradasP'] ?? [])); $E = array_values((array) ($s['paradasEst'] ?? [])); $pi = (int) ($pa['i'] ?? -1); $n = (string) ($pa['n'] ?? '');
    $ts = ($t = strtotime((string) ($rep['t'] ?? ''))) ? $t * 1000 : (int) (microtime(true) * 1000); $qn = (string) (($rep['escoltaNombre'] ?? '') ?: ($rep['porNombre'] ?? ''));
    if ($pi >= 0 && tgs_pnom($P[$pi] ?? []) !== $n) { $pi = -1; foreach ($P as $k => $x) if (tgs_pnom($x) === $n) { $pi = $k; break; } }
    if ($pi < 0 && $pa['a'] === 'llego' && $n !== '') { $P[] = ['nombre' => $n, 'n' => $n, 'min' => '', 'extra' => true]; $pi = count($P) - 1; }
    if ($pi < 0 || !isset($P[$pi])) return [];
    for ($k = 0; $k <= $pi; $k++) if (!isset($E[$k]) || !is_array($E[$k])) $E[$k] = [];
    $e = $E[$pi];
    if ($pa['a'] === 'llego') { if (empty($e['llego']) || !empty($e['salio'])) { $e['llego'] = $ts; unset($e['salio']); } $e['por'] = $qn; $e['manual'] = true; }
    else { if (empty($e['llego'])) $e['llego'] = $ts; $e['salio'] = max($ts, (int) $e['llego']); $e['porS'] = $qn; $e['manual'] = true; }
    $E[$pi] = $e; if (!empty($rep['coords']) && empty($P[$pi]['coords'])) $P[$pi]['coords'] = (string) $rep['coords'];
    return ['paradasEst' => $E, 'paradasP' => $P];
}
/* opciones de parada del servicio: lo que falta en cada una (llegada o salida) y «otra parada» */
function tgs_parada_opciones($s) {
    $P = array_values((array) ($s['paradasP'] ?? [])); $E = array_values((array) ($s['paradasEst'] ?? [])); $o = [];
    foreach ($P as $i => $p) { $e = (array) ($E[$i] ?? []); $nm = 'Parada ' . ($i + 1) . ' · ' . tgs_pnom($p);
        if (empty($e['llego'])) $o[] = ['a' => 'llego', 'i' => $i, 'n' => tgs_pnom($p), 't' => '🅿️ Llegada · ' . $nm];
        elseif (empty($e['salio'])) $o[] = ['a' => 'salio', 'i' => $i, 'n' => tgs_pnom($p), 't' => '▶️ Salida · ' . $nm]; }
    $o[] = ['a' => 'llego', 'i' => -1, 'n' => '', 't' => '🅿️ Llegada a otra parada (no programada)'];
    return $o;
}
/* 1.9.98: una novedad ANTES de iniciar (en espera, varado, carga no lista, suspendido…) no saca el servicio del itinerario: el servicio
   sigue «programado» o pasa a «en cargue»; el reporte conserva su estado (y su alerta). Solo «Inicio de ruta» o un estado «en ruta» lo inician. */
function tgs_estado_tras($s, $rep) { $se = (string) ($s['estado'] ?? 'programado'); $re = (string) ($rep['estado'] ?? '');
    if (empty($s['inicioRuta']) && in_array($se, ['programado', 'cargue'], true) && ($rep['novedadTipo'] ?? '') !== 'Inicio de ruta' && !in_array($re, ['ruta', 'entregado'], true)) return $re === 'cargue' ? 'cargue' : $se;
    return $re; }
function tgs_publicar($sid, $s, $rep, $actor) {
    require_once __DIR__ . '/lugar.php'; $rep = lugar_corregir($rep); // 1.9.107: nunca solo coordenadas como ubicación
    if (($rep['novedadTipo'] ?? '') === 'Inicio de ruta' && empty($s['inicioRuta']) && ($ven = fichas_vencidas($s, 'es'))) throw new DomainException('No se puede iniciar el servicio: documentos vencidos — ' . implode('; ', $ven) . '. Actualice la ficha antes de salir.');
    $cfg = doc_get('config/general') ?: []; $umbral = (int) (($cfg['marca']['demoraMin'] ?? 0) ?: 45);
    $x = []; $det = ($rep['estado'] ?? '') === 'detenido'; $era = ($s['estado'] ?? '') === 'detenido'; $desde = ($s['detenidoDesde'] ?? null) ?: ($era ? ($s['actualizado'] ?? null) : null);
    if ($det && !$era) { $x['detenidoDesde'] = $rep['t']; $x['detenidoEn'] = $rep['ubicacion']; }
    if ($era && $desde) { $min = max(0, (int) round((strtotime((string) $rep['t']) - strtotime((string) $desde)) / 60)); $rep['permanencia'] = ['min' => $min, 'lugar' => ($s['detenidoEn'] ?? '') ?: ($s['ubicacion'] ?? ''), 'desde' => $desde, 'enCurso' => $det]; if ($min > $umbral) $rep['demora'] = true; if (!$det) { $x['detenidoDesde'] = null; $x['detenidoEn'] = null; } }
    if (!empty($rep['precintosNuevos'])) { $x['precintos'] = array_values((array) $rep['precintosNuevos']); $x['precintosN'] = array_map(fn($p) => preg_replace('/\s+/u', '', mb_strtoupper(trim((string) $p))), $x['precintos']); $x['sinPrecinto'] = false; } // 1.9.38 (precintosN igual que norm() de la app)
    $x = array_merge($x, tgs_parada_marcar($s, $rep)); // 1.9.89
    if (!empty($rep['recibe'])) $x['recibe'] = $rep['recibe']; if (!empty($rep['entregaTipo'])) { $x['entregaTipo'] = $rep['entregaTipo']; $x['entregaDet'] = (string) ($rep['entregaDet'] ?? ''); }
    $ahora = gmdate('Y-m-d\TH:i:s.v\Z'); $rid = 'tg' . bin2hex(random_bytes(8));
    $s2 = array_merge($s, ['ubicacion' => $rep['ubicacion'], 'coords' => $rep['coords'], 'estado' => tgs_estado_tras($s, $rep), 'ultimaNovedad' => tgs_nov_txt($rep), 'ultimoNivel' => tgs_nivel($rep), 'actualizado' => $ahora, 'ultimoRep' => $rep['t'],
        'ultimoEnvio' => !empty($s['ultimoEnvio']) && $s['ultimoEnvio'] > $rep['t'] ? $s['ultimoEnvio'] : $rep['t'],
        'inicioRuta' => ($s['inicioRuta'] ?? null) ?: ((($rep['novedadTipo'] ?? '') === 'Inicio de ruta' || $rep['estado'] === 'ruta') ? $rep['t'] : null),
        'entregadoEn' => $rep['estado'] === 'entregado' ? (($s['entregadoEn'] ?? null) ?: $rep['t']) : null], $x);
    db()->beginTransaction();
    try { doc_put('servicios/' . $sid . '/reportes/' . $rid, $rep, $actor); doc_put('servicios/' . $sid, $s2, $actor); db()->commit(); }
    catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); throw $e; }
    $ev = $rep['estado'] === 'entregado' ? 'entrega' : ((($rep['novedadTipo'] ?? '') === 'Inicio de ruta') ? 'inicio' : '');
    if ($ev) { try { require_once __DIR__ . '/mensajeria.php'; msg_evento_servicio($sid, $ev); msg_procesar(1); } catch (Throwable $e) { error_log('[rcc] mensajeria: ' . $e->getMessage()); } }
    if (($rep['estado'] ?? '') === 'novedad') { try { tgs_alerta_novedad($sid, $s2, $rep); } catch (Throwable $e) {} } // 1.9.30
    $co = 'sin destinatarios'; try { $co = tgs_correo($sid, $s2, $rep, $actor); } catch (Throwable $e) { $co = 'error: ' . $e->getMessage(); }
    try { $r2 = doc_get('servicios/' . $sid . '/reportes/' . $rid); if ($r2) { $r2['correo'] = $co; doc_put('servicios/' . $sid . '/reportes/' . $rid, $r2, $actor); } } catch (Throwable $e) {}
    return [$rid, $co];
}
/* correo del reporte hecho por el servidor (con la plantilla de la empresa) y aviso por Telegram a los destinatarios */
/* 1.9.58: el correo es el mismo modelo que envía la app (correo_reporte.php); aquí solo se agregan los destinatarios y el aviso por Telegram */
function tgs_correo_args($sid, $s, $rep) {
    if (function_exists('licencia_funcion') && !licencia_funcion('correo')) return 'correo no incluido en el plan';
    require_once __DIR__ . '/correo_reporte.php'; require_once __DIR__ . '/correo.php';
    [$to, $tg] = crep_destinatarios($s);
    if (!$to && !$tg) return 'sin destinatarios';
    $a = crep_armar($sid, $s, $rep);
    return ['to' => $to, 'subject' => $a['subject'], 'body' => $a['body'], 'htmlBody' => $a['htmlBody'], 'attachments' => $a['attachments'], 'tgAdjuntos' => $a['tgAdjuntos'] ?? $a['attachments'], 'telegram' => $tg, 'coords' => $a['coords'], 'telegramHtml' => tgs_tg_html($s, $rep, $a['filas'], $a['mapa']), 'clave' => $a['clave'], 'cc' => $a['cc']];
}
function tgs_correo($sid, $s, $rep, $actor) {
    $args = tgs_correo_args($sid, $s, $rep); if (is_string($args)) return $args;
    $op = 'tgs' . bin2hex(random_bytes(8)); $r = correo_encolar($op, $args, $actor); if ($r) return $r;
    $res = correo_procesar_cola(3); return (string) ($res[$op] ?? 'en cola');
}
/* aviso a los destinatarios por Telegram: la misma información en una tarjeta */
function tgs_tg_html($s, $rep, $filas, $mapa) {
    $crit = ($rep['estado'] ?? '') === 'novedad'; $fin = ($rep['estado'] ?? '') === 'entregado';
    $ico = ['Chofer' => '🧑‍✈️', 'Custodio' => '🛡', 'Custodios' => '🛡', 'Hora exacta' => '🕒', 'Estado' => '🚦', 'Ubicación' => '📍', 'Novedad' => '📌', 'Reportado por' => '👤', 'Empresa' => '🏢', 'Servicio' => '🧾', 'Ruta' => '🛣', 'Placa' => '🚛', 'Recibe' => '🧑', 'Choferes' => '🧑‍✈️', 'Datos reportados' => '📋', 'Precintos' => '🔒'];
    $marca = trim((string) (((doc_get('config/general') ?: [])['marca']['nombre'] ?? '')));
    if (!function_exists('crep_espera')) require_once __DIR__ . '/correo_reporte.php'; $esp = crep_espera($rep, $s); // 1.9.88
    if ($esp) $filas = array_merge([['Novedad', $esp['det']]], array_values(array_filter($filas, fn($f) => $f[0] !== 'Novedad')));
    $t = tgr_tarjeta(($crit ? '⚠️ ALERTA · Novedad crítica' : ($fin ? '✅ Carga entregada' : ($esp ? '🕓 ' . $esp['tit'] : '📍 Reporte de ubicación'))) . ' · Guía ' . tgh($s['numero'] ?? ''), array_map(fn($f) => [$ico[$f[0]] ?? '🔹', $f[0], $f[1]], $filas), $marca !== '' ? tgh($marca) : '');
    return $t . ($mapa ? "\n" . '🗺 <a href="' . htmlspecialchars($mapa, ENT_QUOTES, 'UTF-8') . '">Ver en el mapa</a>' : '');
}
/* 1.9.96: un reporte se aprueba UNA vez. Al tocar «Aprobar» el servidor publica y manda el correo (varios segundos) antes de marcarlo;
   un segundo toque en ese rato lo veía aún pendiente y lo publicaba otra vez («tengo que aprobar 2 veces»). Ahora el primero lo
   reclama con una fila única en la base (atómico); si el proceso se cae, el reclamo vence a los 2 minutos. */
/* Turno para revisar un reporte (atómico: la clave es única). 1.9.107: guarda también quién lo tomó; vence a los 2 minutos. */
function tgs_reclamar($path, $uid = '', $reentrar = false) { $k = 'apr:' . sha1($path); $v = time() . '|' . $uid;
    try { q('INSERT INTO ajustes (clave, valor) VALUES (?,?)', [$k, $v]); return true; }
    // $reentrar: solo para la web (propuesta_tomar), que toma el turno y luego escribe; aprobar dos veces seguidas no vuelve a publicar
    catch (Throwable $e) { $d = tgs_turno($path); if (!$d || time() - $d[0] > 120 || ($reentrar && $uid !== '' && $d[1] === $uid)) { ajuste_guardar($k, $v); return true; } return false; } }
/** [hora, uid] del turno vigente o null. */
function tgs_turno($path) { $v = (string) ajuste('apr:' . sha1($path), ''); if ($v === '') return null; $x = explode('|', $v, 2); return [(int) $x[0], (string) ($x[1] ?? '')]; }
function tgs_soltar($path) { try { q('DELETE FROM ajustes WHERE clave=?', ['apr:' . sha1($path)]); } catch (Throwable $e) {} }
function tgs_aprobar($path, $d, $u, $canal = 'Telegram') { $suf = $canal !== '' ? ' (' . $canal . ')' : '';
    $pfa = doc_get('perfiles/' . ($u['uid'] ?? '')) ?: []; if (($pfa['rol'] ?? '') === 'operador' && (($pfa['permisos']['aprobar'] ?? true) === false)) return [false, 'No tiene permiso para aprobar reportes.']; // 1.9.62
    if (!tgs_reclamar($path, (string) ($u['uid'] ?? ''))) return [false, 'Ese reporte lo está revisando otra persona.'];
    $d = doc_get($path) ?: $d; if (($d['rev'] ?? '') !== 'pendiente') { tgs_soltar($path); return [false, 'Ese reporte ya fue revisado.']; }
    // 1.9.107: la parada ya la registró otro (la sala, el chofer o el custodio): no se publica dos veces; el reporte queda «no enviado» con el motivo
    if (is_array($d['parada'] ?? null) && ($sv0 = doc_get('servicios/' . ($d['servicioId'] ?? ''))) && ($q0 = parada_ya_hecha($sv0, $d['parada']))) {
        tgs_soltar($path); tgs_rechazar($path, $d, $u, 'Ya lo había registrado ' . $q0 . '.', $canal); return [false, 'Esa parada ya la había registrado ' . $q0 . ': el reporte no se envió otra vez.']; }
    try { return tgs_aprobar_1($path, $d, $u, $suf); } finally { tgs_soltar($path); }
}
function tgs_aprobar_1($path, $d, $u, $suf) {
    $sid = (string) ($d['servicioId'] ?? ''); $s = $sid !== '' ? doc_get('servicios/' . $sid) : null; if (!$s) return [false, 'El servicio ya no existe.'];
    $rep = ['t' => (string) ($d['t'] ?? gmdate('c')), 'ubicacion' => (string) ($d['ubicacion'] ?? ''), 'coords' => (string) ($d['coords'] ?? ''), 'estado' => (string) (($d['estado'] ?? '') ?: ($s['estado'] ?? 'ruta')), 'novedadTipo' => (string) ($d['novedadTipo'] ?? ''), 'novedad' => (string) ($d['novedad'] ?? ''),
        'porId' => (string) ($d['porId'] ?? ''), 'porNombre' => 'Custodio', 'escoltaNombre' => (string) ($d['porNombre'] ?? ''), 'fotos' => array_values((array) ($d['fotos'] ?? [])), 'fuente' => 'escolta', 'aprobadoPor' => $u['uid'], 'aprobadoNombre' => $u['nombre'] . $suf];
    if (!empty($rep['coords']) && preg_match('/^Ubicación GPS( \(Telegram\)| de |$)/u', $rep['ubicacion'])) { $ll = array_map('floatval', explode(',', str_replace(' ', '', $rep['coords']))); if (count($ll) === 2) { require_once __DIR__ . '/lugar.php'; $nm = lugar_nombre($ll[0], $ll[1]); if ($nm !== '') $rep['ubicacion'] = $nm; } } // 1.9.34
    foreach (['presentes', 'vel', 'km', 'precision', 'fuenteGps', 'gpsQuien', 'precintosNuevos', 'recibe', 'recibeNombre', 'recibeDoc', 'recibeDocTipo', 'entregaTipo', 'entregaDet', 'firma', 'parada'] as $k) if (isset($d[$k]) && $d[$k] !== '' && $d[$k] !== null) $rep[$k] = $d[$k];
    if ($rep['ubicacion'] === '') return [false, 'El reporte no tiene ubicación: revíselo en la app.'];
    try { [$rid, $co] = tgs_publicar($sid, $s, $rep, $u['uid']); } catch (DomainException $e) { return [false, $e->getMessage()]; }
    parada_pend_limpiar($path, $d);
    doc_put($path, array_merge($d, ['rev' => 'aprobado', 'revisadoPor' => $u['uid'], 'revisadoNombre' => $u['nombre'] . $suf, 'revisadoEn' => gmdate('Y-m-d\TH:i:s.v\Z'), 'reporteId' => $rid, 'editadoAlAprobar' => false]), $u['uid']);
    try { require_once __DIR__ . '/tg_mas.php'; tgm_avisar_revision(doc_get($path) ?: []); } catch (Throwable $e) {} // 1.9.35
    try { auditar('reporte_aprobado_tg', ($d['numero'] ?? '') . ' · ' . ($d['novedadTipo'] ?? ''), $u['uid']); } catch (Throwable $e) {}
    return [true, $co];
}
function tgs_rechazar($path, $d, $u, $motivo, $canal = 'Telegram') { $suf = $canal !== '' ? ' (' . $canal . ')' : ''; // 1.9.96: también desde la app
    $pfa = doc_get('perfiles/' . ($u['uid'] ?? '')) ?: []; if (($pfa['rol'] ?? '') === 'operador' && (($pfa['permisos']['aprobar'] ?? true) === false)) return false; // 1.9.62
    // 1.9.107: también el «no enviar» toma el turno y comprueba que siga pendiente (una sola revisión en cualquier plataforma)
    if (!tgs_reclamar($path, (string) ($u['uid'] ?? ''))) return null; $d = doc_get($path) ?: $d; if (($d['rev'] ?? '') !== 'pendiente') { tgs_soltar($path); return null; }
    doc_put($path, array_merge($d, ['rev' => 'rechazado', 'motivo' => $motivo, 'revisadoPor' => $u['uid'], 'revisadoNombre' => $u['nombre'] . $suf, 'revisadoEn' => gmdate('Y-m-d\TH:i:s.v\Z')]), $u['uid']);
    try { require_once __DIR__ . '/tg_mas.php'; tgm_avisar_revision(doc_get($path) ?: []); } catch (Throwable $e) {} // 1.9.35
    try { auditar('reporte_rechazado_tg', ($d['numero'] ?? '') . ' · ' . $motivo, $u['uid']); } catch (Throwable $e) {}
    parada_pend_limpiar($path, $d); tgs_soltar($path); return true;
}
function tgs_aviso_toca($path, $d) { if (empty($d['convoyGrupo'])) return true; $G = tgs_convoy_pend((string) $d['convoyGrupo']); if (count($G) < 2) return true; ksort($G); return array_key_first($G) === $path; }
/* aviso al instante a la sala vinculada cuando llega un reporte por aprobar (desde la app o desde Telegram) */
function tgs_avisar_pendiente($path, $d) {
    if (!tg_token() || ($d['rev'] ?? '') !== 'pendiente' || !empty($d['ejemplo'])) return;
    // 1.9.96: un reporte «para todo el convoy» crea uno por camión; a la sala le llegaba el mismo aviso varias veces. Ahora va un solo
    // aviso (el del primero del grupo) con la línea del convoy y el botón «Aprobar todo el convoy».
    if (!tgs_aviso_toca($path, $d)) return;
    foreach (tgs_chats() as $c) { try { tgr_enviar($c, tgs_item_txt($d, '🔔 Nuevo reporte por aprobar'), tgs_item_kb($path, $d)); } catch (Throwable $e) {} }
}

/* 1.9.30: alertas a la sala vinculada por Telegram: botón de pánico y novedad crítica */
function tgs_alerta_panico($sv, $sid, $nombre, $co) {
    if (!tg_token()) return;
    $txt = tgr_tarjeta('🚨 BOTÓN DE PÁNICO · Guía ' . tgh($sv['numero'] ?? ''), [['👤', 'Activó', $nombre], ['🏢', 'Cliente', (string) ($sv['cliente'] ?? '')], ['🚛', 'Placa', (string) ($sv['placa'] ?? '')],
        ['🛣', 'Ruta', tgs_ciudad($sv['origen'] ?? '') . ' → ' . tgs_ciudad($sv['destino'] ?? '')], ['🧑‍✈️', 'Chofer', ($sv['conductor']['nombre'] ?? '') . (!empty($sv['conductor']['tel']) ? ' · ' . $sv['conductor']['tel'] : '')],
        ['🛡', 'Custodio', ($sv['escolta']['nombre'] ?? '') . (!empty($sv['escolta']['tel']) ? ' · ' . $sv['escolta']['tel'] : '')], ['🛡', 'Custodio 2', ($sv['escolta2']['nombre'] ?? '') . (!empty($sv['escolta2']['tel']) ? ' · ' . $sv['escolta2']['tel'] : '')], ['🕒', 'Hora', date('d/m H:i')], ['📍', 'Ubicación', $co !== '' ? $co : 'GPS no disponible']],
        'Atienda de inmediato: comuníquese con el custodio y el chofer y, si corresponde, con las autoridades.');
    $kb = ['inline_keyboard' => [[['text' => '🚚 Ver servicio', 'callback_data' => 'g:s:' . $sid], ['text' => '🗺 Última ubicación', 'callback_data' => 'g:L:' . $sid]]]];
    foreach (tgs_chats() as $c) { try { tgr_enviar($c, $txt, $kb); if ($co !== '') { [$la, $lo] = explode(',', $co); tg_api('sendLocation', ['chat_id' => $c, 'latitude' => $la, 'longitude' => $lo]); } } catch (Throwable $e) {} }
}
function tgs_alerta_novedad($sid, $s, $rep) {
    if (!tg_token() || !empty($s['ejemplo'])) return;
    $txt = tgr_tarjeta('🔴 Novedad crítica · Guía ' . tgh($s['numero'] ?? ''), [['🏢', 'Cliente', (string) ($s['cliente'] ?? '')], ['🚛', 'Placa', (string) ($s['placa'] ?? '')],
        ['📌', 'Evento', (string) ($rep['novedadTipo'] ?? '')], ['✍️', 'Detalle', (string) ($rep['novedad'] ?? '')], ['📍', 'Ubicación', ($rep['ubicacion'] ?? '') . (!empty($rep['coords']) ? ' (' . $rep['coords'] . ')' : '')],
        ['👤', 'Reportó', (string) (($rep['escoltaNombre'] ?? '') ?: ($rep['porNombre'] ?? ''))], ['🕒', 'Hora', tgs_hora($rep['t'] ?? '')]]);
    $kb = ['inline_keyboard' => [[['text' => '🚚 Ver servicio', 'callback_data' => 'g:s:' . $sid], ['text' => '🗺 Última ubicación', 'callback_data' => 'g:L:' . $sid]]]];
    foreach (tgs_chats() as $c) { try { tgr_enviar($c, $txt, $kb); } catch (Throwable $e) {} }
}

/* ---------- conversación ---------- */
function tgs_mensaje($chat, $m) {
    $txt = trim((string) ($m['text'] ?? ''));
    if (preg_match('#^/(?:start\s+v|vincular\s*)(\d{6})\b#i', $txt, $mm)) return tgs_vincular($chat, $mm[1]);
    if (preg_match('#^\s*(\d{6})\s*$#', $txt, $mm) && (int) ajuste('tgvp:' . $chat, 0) > time() - 600) { ajuste_guardar('tgvp:' . $chat, ''); return tgs_vincular($chat, $mm[1]); } // 1.9.35: código recibido por correo
    $u = tgs_usuario($chat); if (!$u) return false;
    require_once __DIR__ . '/tg_roles.php'; if (!tgx_es_sala($chat)) return false; // 1.9.31: está usando el bot con otro rol
    $x = json_decode((string) ajuste('tgsx:' . $chat, ''), true);
    if ($x && ($x['t'] ?? 0) > time() - 900 && $txt !== '' && $txt[0] !== '/') {
        ajuste_guardar('tgsx:' . $chat, ''); $pd = tgs_pend_de((string) $x['h']);
        if (!$pd) { tgr_enviar($chat, tgr_aviso('ℹ️', 'Ya revisado', 'Ese reporte ya fue revisado por otra persona.')); return true; }
        $rrT = tgs_rechazar($pd[0], $pd[1], $u, mb_substr($txt, 0, 300)); if ($rrT === null) return tgs_pend_lista($chat, 0, '⚠️ Ese reporte ya fue revisado por otra persona.'); if ($rrT === false) { tgr_enviar($chat, tgr_aviso('⛔', 'Sin permiso', 'No tiene permiso para aprobar o rechazar reportes. Pídaselo a un coordinador.')); return true; }
        return tgs_pend_lista($chat, 0, tgr_tarjeta('✖ Reporte no enviado · Guía ' . tgh($pd[1]['numero'] ?? ''), [['👤', 'Avisado', $pd[1]['porNombre'] ?? 'quien lo hizo'], ['📝', 'Motivo', mb_substr($txt, 0, 300)]]) . (count(tgs_pendientes()) ? "\n\n" . '➡️ <b>Siguiente:</b>' : ''));
    }
    if ($txt === '' || preg_match('#^/(start|menu|sala|inicio)\b#i', $txt)) return tgs_menu($chat, $u);
    if (preg_match('#^/(aprobar|pendientes)\b#i', $txt)) return tgs_pend_lista($chat);
    if (preg_match('#^/(ruta|encurso)\b#i', $txt)) return tgs_srv_lista($chat, false);
    if (preg_match('#^/(novedades|alertas)\b#i', $txt)) return tgs_srv_lista($chat, true);
    require_once __DIR__ . '/tg_mas.php'; // 1.9.35
    if (preg_match('#^/programados\b#i', $txt)) return tgm_lista($chat, 'prog');
    if (preg_match('#^/entregados\b#i', $txt)) return tgm_lista($chat, 'ent');
    if (preg_match('#^/vencimientos\b#i', $txt)) return tgm_vencimientos_ver($chat);
    if (preg_match('#^/gps\b#i', $txt)) return tgm_gps($chat);
    if (preg_match('#^/resumen\b#i', $txt)) return tgm_resumen($chat);
    if (preg_match('#^/desvincular\b#i', $txt)) { tgs_desvincular($u['uid']); tgr_enviar($chat, tgr_aviso('✅', 'Telegram desvinculado', 'Se quitó el usuario ' . tgh($u['nombre']) . ' (' . ($u['rol'] === 'admin' ? 'coordinador' : 'operador') . ') de este Telegram. Puede vincularlo de nuevo desde la app.')); return true; }
    if (preg_match('#^/(ayuda|help|comandos)\b#i', $txt)) { tgr_enviar($chat, tgr_tarjeta('ℹ️ Comandos de la sala', [['☰', '/menu', 'resumen y botones'], ['📋', '/aprobar', 'reportes por aprobar'], ['📝', '/reporte', 'enviar un reporte'], ['🚚', '/ruta', 'servicios en curso'], ['🔴', '/novedades', 'servicios con novedad'], ['🔓', '/desvincular', 'quitar este Telegram']], 'También puede escribir una guía o una placa para buscarla.'), tgs_kb_menu()); return true; }
    // búsqueda por guía o placa
    $q = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $txt)); $hall = [];
    if (strlen($q) >= 3) foreach (q("SELECT path, data FROM docs WHERE coll='servicios' AND eliminado=0")->fetchAll() as $r) {
        $s = json_decode((string) $r['data'], true); if (!is_array($s)) continue;
        $g = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($s['numero'] ?? ''))); $pl = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($s['placa'] ?? '')));
        if (($g !== '' && strpos($g, $q) !== false) || ($pl !== '' && strpos($pl, $q) !== false)) $hall[substr($r['path'], 10)] = $s;
        if (count($hall) >= 8) break;
    }
    if (count($hall) === 1) return tgs_srv_detalle($chat, array_key_first($hall));
    if ($hall) { $kb = []; foreach ($hall as $sid => $s) $kb[] = [['text' => tgs_ico($s) . ' ' . ($s['numero'] ?? '') . ' · ' . ($s['placa'] ?? ''), 'callback_data' => 'g:s:' . $sid]]; $kb[] = [['text' => '☰ Menú', 'callback_data' => 'g:m']]; tgr_enviar($chat, '🔎 <b>Encontré ' . count($hall) . ' servicios</b> con «' . tgh(mb_substr($txt, 0, 40)) . '»:', ['inline_keyboard' => $kb]); return true; }
    tgr_enviar($chat, '🔎 No encontré servicios con «' . tgh(mb_substr($txt, 0, 40)) . '».' . "\n" . '<i>Escriba la guía o la placa, o use el menú.</i>'); return tgs_menu($chat, $u);
}
function tgs_boton($chat, $data, $msgId = null) {
    if (strpos($data, 'g:') !== 0) return false;
    $u = tgs_usuario($chat); if (!$u) { tgr_enviar($chat, tgr_aviso('🔒', 'Sin vincular', 'Este Telegram no está vinculado a un coordinador u operador. Vincúlelo en la app: Mi cuenta → Sala por Telegram.')); return true; }
    if ($data === 'g:m') return tgs_menu($chat, $u, $msgId);
    if ($data === 'g:p') return tgs_pend_lista($chat);
    if ($data === 'g:r') return tgs_srv_lista($chat, false);
    if ($data === 'g:n') return tgs_srv_lista($chat, true);
    if ($data === 'g:rep') return tgr_inicio($chat, $u);
    require_once __DIR__ . '/tg_mas.php'; // 1.9.35
    if ($data === 'g:prog') return tgm_lista($chat, 'prog');
    if ($data === 'g:vinc') { // 1.9.38: vincular otro usuario de la sala (p. ej. su usuario operador) a este mismo Telegram
        [$usrV, $telV] = (function_exists('tgx_ident') ? tgx_ident($chat) : ['', '']); $C = tgm_staff_candidatos($usrV, $telV, $chat);
        $vinc = array_map(fn($x) => $x['nombre'] . ' (' . ($x['rol'] === 'admin' ? 'coordinador' : 'operador') . ')', tgs_usuarios($chat));
        tgr_enviar($chat, tgr_tarjeta('🔗 Vincular otro usuario de la sala', [['✅', 'Vinculados', implode(' · ', $vinc)]],
            ($C ? 'Toque el usuario para recibir el código en su correo. ' : 'No encontré otro usuario de la sala con su Telegram en el perfil. ') . 'También puede entrar a la app con ese usuario: Mi cuenta → Sala por Telegram → Generar código, y abrir el enlace al bot.'),
            ['inline_keyboard' => array_merge(tgm_kb_vincular($C), [[['text' => '☰ Menú', 'callback_data' => 'g:m']]])]); return true;
    }
    if ($data === 'g:ent') return tgm_lista($chat, 'ent');
    if ($data === 'g:ven') return tgm_vencimientos_ver($chat);
    if ($data === 'g:gps') return tgm_gps($chat);
    if ($data === 'g:res') return tgm_resumen($chat);
    if (preg_match('/^g:h:([A-Za-z0-9_-]+)$/', $data, $mm)) return tgm_historial($chat, $mm[1]);
    if ($data === 'g:bus') { tgr_enviar($chat, '🔎 <b>Buscar</b>' . "\n" . 'Escriba la <b>guía</b> o la <b>placa</b> (completa o una parte).', tgs_kb_menu()); return true; }
    if (preg_match('/^g:s:([A-Za-z0-9_-]+)$/', $data, $mm)) return tgs_srv_detalle($chat, $mm[1]);
    if (preg_match('/^g:L:([A-Za-z0-9_-]+)$/', $data, $mm)) {
        $s = doc_get('servicios/' . $mm[1]); if (!$s) return true; $kbL = ['inline_keyboard' => [[['text' => '⬅️ Volver al servicio', 'callback_data' => 'g:s:' . $mm[1]], ['text' => '☰ Menú', 'callback_data' => 'g:m']]]];
        $G = tgs_gps_servicio($s);
        if ($G) { $d = $G[0]; tgs_ubicacion($chat, $d['lat'] . ',' . $d['lon'], tgr_tarjeta('📡 Última ubicación · Guía ' . tgh($s['numero'] ?? ''), [['📡', 'GPS', tgs_gps_nom($d)], ['🕒', 'Señal', tgs_hace($d['ultimo'])], ['🏎', 'Velocidad', $d['vel'] !== null ? round((float) $d['vel']) . ' km/h' : ''], ['🧭', 'Coordenadas', round((float) $d['lat'], 6) . ', ' . round((float) $d['lon'], 6)]]), $kbL); }
        else tgs_ubicacion($chat, (string) ($s['coords'] ?? ''), tgr_tarjeta('📍 Último reporte · Guía ' . tgh($s['numero'] ?? ''), [['📍', 'Ubicación', (string) ($s['ubicacion'] ?? '—')], ['🕒', 'Hora', tgs_hora($s['actualizado'] ?? '')]], 'Sin GPS con señal en este servicio.'), $kbL);
        return true;
    }
    if (preg_match('/^g:pi:(\d+)$/', $data, $mm)) return tgs_pend_lista($chat, (int) $mm[1]); // 1.9.32
    if (preg_match('/^g:v:([0-9a-f]{16})$/', $data, $mm)) { ajuste_guardar('tgsx:' . $chat, ''); $P = tgs_pendientes(); $k = array_search($mm[1], array_map('tgs_h', array_keys($P)), true); return tgs_pend_lista($chat, $k === false ? 0 : $k); }
    if (preg_match('/^g:xm:([0-9a-f]{16}):(\d)$/', $data, $mm)) {
        ajuste_guardar('tgsx:' . $chat, ''); $pd = tgs_pend_de($mm[1]); $mo = TGS_MOTIVOS[(int) $mm[2]] ?? '';
        if (!$pd || $mo === '') { tgr_enviar($chat, tgr_aviso('ℹ️', 'Ya revisado', 'Ese reporte ya fue revisado.'), tgs_kb_menu([[['text' => '📋 Por aprobar', 'callback_data' => 'g:p']]])); return true; }
        $rrT = tgs_rechazar($pd[0], $pd[1], $u, $mo); if ($rrT === null) return tgs_pend_lista($chat, 0, '⚠️ Ese reporte ya fue revisado por otra persona.'); if ($rrT === false) { tgr_enviar($chat, tgr_aviso('⛔', 'Sin permiso', 'No tiene permiso para aprobar o rechazar reportes. Pídaselo a un coordinador.')); return true; }
        return tgs_pend_lista($chat, 0, '✖ <b>No enviado</b> · Guía ' . tgh($pd[1]['numero'] ?? '') . "\n" . '📝 <i>' . tgh($mo) . '</i> · se avisó a ' . tgh($pd[1]['porNombre'] ?? 'quien lo hizo') . (count(tgs_pendientes()) ? "\n" . TGR_LINEA . "\n" . '➡️ <b>Siguiente:</b>' : ''));
    }
    if (preg_match('/^g:ac:([0-9a-f]{16})$/', $data, $mm)) {
        $pd = tgs_pend_de($mm[1]); if (!$pd || empty($pd[1]['convoyGrupo'])) { tgr_enviar($chat, tgr_aviso('ℹ️', 'Ya revisado', 'Ese reporte ya fue revisado.'), tgs_kb_menu([[['text' => '📋 Por aprobar', 'callback_data' => 'g:p']]])); return true; }
        [$n, $err] = tgs_aprobar_convoy((string) $pd[1]['convoyGrupo'], $u);
        return tgs_pend_lista($chat, 0, '🚚 <b>Convoy aprobado</b> · ' . $n . ' reportes enviados al cliente' . ($err ? "\n" . '⚠️ ' . tgh(implode(' · ', $err)) : '') . (count(tgs_pendientes()) ? "\n" . TGR_LINEA . "\n" . '➡️ <b>Siguiente:</b>' : ''));
    }
    if (preg_match('/^g:([axlf]):([0-9a-f]{16})$/', $data, $mm)) {
        $pd = tgs_pend_de($mm[2]);
        if (!$pd) { tgr_enviar($chat, tgr_aviso('ℹ️', 'Ya revisado', 'Ese reporte ya fue revisado.'), tgs_kb_menu([[['text' => '📋 Por aprobar', 'callback_data' => 'g:p']]])); return true; }
        [$path, $d] = $pd;
        if ($mm[1] === 'l') { tgs_ubicacion($chat, (string) ($d['coords'] ?? ''), ''); return true; }
        if ($mm[1] === 'f') { tgs_fotos($chat, (array) ($d['fotos'] ?? [])); return true; }
        if ($mm[1] === 'x') { ajuste_guardar('tgsx:' . $chat, json_encode(['h' => $mm[2], 't' => time()]));
            $kb = []; foreach (TGS_MOTIVOS as $k => $mo) $kb[] = [['text' => (TGS_MOTIVOS_ICO[$k] ?? '•') . ' ' . $mo, 'callback_data' => 'g:xm:' . $mm[2] . ':' . $k]];
            $kb[] = [['text' => '⬅️ Volver al reporte', 'callback_data' => 'g:v:' . $mm[2]]];
            tgr_enviar($chat, tgr_tarjeta('✖️ No enviar al cliente', [['📄', 'Guía', (string) ($d['numero'] ?? '')], ['📌', 'Evento', (string) (($d['novedadTipo'] ?? '') ?: 'Reporte de ubicación')], ['📍', 'Ubicación', (string) ($d['ubicacion'] ?? '')], ['👤', 'Enviado por', (string) ($d['porNombre'] ?? '')]])
                . "\n\n" . '❓ <b>¿Por qué no se envía?</b>' . "\n" . 'Toque un motivo o <b>escríbalo</b> en el chat.' . "\n" . TGR_LINEA . "\n" . '<i>Se le avisará a ' . tgh($d['porNombre'] ?? 'quien lo hizo') . '.</i>', ['inline_keyboard' => $kb]); return true; }
        [$ok, $msg] = tgs_aprobar($path, $d, $u);
        if (!$ok) { tgr_enviar($chat, tgr_aviso('⛔', 'No se aprobó', tgh($msg)), ['inline_keyboard' => [[['text' => '📋 Por aprobar', 'callback_data' => 'g:p'], ['text' => '☰ Menú', 'callback_data' => 'g:m']]]]); return true; }
        $res = '✅ <b>Aprobado y enviado</b> · Guía ' . tgh($d['numero'] ?? '') . "\n" . '📨 <i>' . tgh($msg) . '</i>';
        return tgs_pend_lista($chat, 0, $res . (count(tgs_pendientes()) ? "\n" . TGR_LINEA . "\n" . '➡️ <b>Siguiente:</b>' : ''));
    }
    return tgs_menu($chat, $u);
}
function tgs_foto_bytes($id) {
    $id = strtolower(preg_replace('/[^a-f0-9]/i', '', (string) $id)); if ($id === '') return null;
    require_once __DIR__ . '/almacen.php'; $f = q1('SELECT * FROM fotos WHERE id=?', [$id]); return $f ? almacen_leer($f['almacen'], $f['clave']) : null;
}
function tgs_fotos($chat, $F) {
    foreach (array_slice($F, 0, 5) as $id) {
        $b = tgs_foto_bytes($id); if (!$b) continue;
        $tmp = tempnam(sys_get_temp_dir(), 'tgf'); file_put_contents($tmp, $b);
        tg_api('sendPhoto', ['chat_id' => $chat, 'photo' => new CURLFile($tmp, 'image/jpeg', 'foto.jpg')], true); @unlink($tmp);
    }
}
