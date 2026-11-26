<?php
/* 1.9.26: reportes de custodios y choferes por Telegram. Conversación guiada con el bot:
   /reporte → elige el servicio → comparte su ubicación (botón de Telegram) → elige el evento → escribe el detalle (o «Sin detalle»)
   → envía fotos y toca «Listo». En la entrega pide además nombre y documento de quien recibe y la foto del documento firmado.
   El reporte llega a «Reportes por aprobar» igual que desde la app (propuestas/<usuario>/items). Se reconoce a la persona por el
   usuario o el teléfono de Telegram registrado en su ficha (Custodios o Choferes). El estado de la conversación dura 30 minutos. */
require_once __DIR__ . '/docs.php';
require_once __DIR__ . '/telegram.php';

const TGR_EVENTOS = ['Sin novedad', 'Inicio de ruta', 'Alcabala o control', 'Pinchazo o daño de llanta', 'Parada autorizada (programada)', 'Llegada a destino', 'Otra novedad', 'Cambio de precinto', 'Reanuda la marcha tras parada'];

function tgr_norm_tel($s) { $d = preg_replace('/\D/', '', (string) $s); return strlen($d) > 10 ? substr($d, -10) : $d; }
/* custodio o chofer dueño de este Telegram (1.9.31: tgr_personas devuelve todas sus fichas: puede ser custodio y chofer) */
function tgr_persona($usr, $tel) { return tgr_personas($usr, $tel)[0] ?? null; }
function tgr_personas($usr, $tel) {
    $usr = ltrim(strtolower(trim((string) $usr)), '@'); $tel = tgr_norm_tel($tel); $o = [];
    foreach ([['escoltas', 'custodio'], ['conductores', 'chofer']] as [$col, $tipo]) {
        foreach (q("SELECT path, data FROM docs WHERE coll=? AND eliminado=0", [$col])->fetchAll() as $r) {
            $d = json_decode((string) $r['data'], true); if (!is_array($d) || (isset($d['activo']) && $d['activo'] === false)) continue;
            $tg = ltrim(strtolower(trim((string) ($d['telegram'] ?? ''))), '@');
            $ok = ($usr !== '' && $tg !== '' && $tg === $usr) || ($tel !== '' && strlen($tel) >= 7 && (tgr_norm_tel($d['tel'] ?? '') === $tel || tgr_norm_tel($tg) === $tel));
            if ($ok) { $o[] = ['id' => substr($r['path'], strlen($col) + 1), 'tipo' => $tipo, 'nombre' => (string) ($d['nombre'] ?? '')]; break; }
        }
    }
    return $o;
}
/* 1.9.29: ubicación de Telegram como un GPS más del custodio o chofer (equipo «tg-<id>», protocolo «telegram»), aparte del de la app.
   Cada punto entra por gps_punto(): recorrido, posición en vivo del servicio, paradas programadas y botones de ubicación del reporte. */
function tgr_imei($id) { $i = 'tg-' . $id; return strlen($i) <= 32 ? $i : 'tg-' . substr(hash('sha256', (string) $id), 0, 29); }
function tgr_vivo($chat, $m, $editado) {
    $L = $m['location'] ?? null; if (!is_array($L) || !isset($L['latitude'], $L['longitude'])) return false;
    $lat = (float) $L['latitude']; $lon = (float) $L['longitude']; if (abs($lat) > 90 || abs($lon) > 180 || ($lat == 0 && $lon == 0)) return false;
    $vivo = !empty($L['live_period']);
    require_once __DIR__ . '/tg_sala.php';
    $c = q1('SELECT usuario, telefono FROM telegram_chats WHERE chat_id=?', [$chat]) ?: [];
    $usr = strtolower((string) ($m['from']['username'] ?? '')) ?: (string) ($c['usuario'] ?? '');
    $p = tgr_persona($usr, (string) ($c['telefono'] ?? ''));
    if (!$p) { if ($vivo && !$editado && !tgs_usuario($chat)) tgr_enviar($chat, tgr_sin_ficha()); return false; } // la sala sin ficha no es un GPS
    require_once __DIR__ . '/gps.php'; esquema_gps_asig(); $imei = tgr_imei($p['id']);
    if (!q1('SELECT id FROM gps_dispositivos WHERE imei=?', [$imei])) {
        try { q('INSERT INTO gps_dispositivos (id, imei, nombre, protocolo, placa, servicio_id, activo, creado, clave_hash) VALUES (?,?,?,?,?,?,1,?,?)', [nuevo_id(), $imei, 'Telegram · ' . $p['nombre'], 'telegram', '', '', ahora_ms(), hash('sha256', 'gps:' . bin2hex(random_bytes(12)))]); }
        catch (PDOException $e) { if ($e->getCode() !== '23000') throw $e; }
    }
    q('UPDATE gps_dispositivos SET asig_tipo=?, asig_id=?, asig_nombre=?, nombre=?, intervalo=COALESCE(intervalo, 1) WHERE imei=?', [$p['tipo'], $p['id'], $p['nombre'], 'Telegram · ' . $p['nombre'], $imei]);
    $d = q1('SELECT * FROM gps_dispositivos WHERE imei=?', [$imei]); if (!$d || !(int) $d['activo']) return true; // apagado por el coordinador en el Mapa de GPS
    $t = ((int) ($m['edit_date'] ?? ($m['date'] ?? time()))) * 1000;
    gps_punto($d, $imei, $lat, $lon, ['t' => $t, 'vel' => null, 'rumbo' => $L['heading'] ?? null, 'fuente' => 'telegram']);
    if ($vivo && !$editado && !tgr_estado($chat)) {
        $S = tgr_servicios($p);
        tgr_enviar($chat, $S ? '📡 Ubicación en tiempo real activada. La sala de control ve su posición en el mapa mientras la siga compartiendo.' . "\n\n" . tgr_tarjeta('🚚 Sus servicios en curso', array_map(fn($s) => [tgr_ico($s), $s['numero'] ?? '', tgr_ciudad($s['origen'] ?? '') . ' → ' . tgr_ciudad($s['destino'] ?? '')], array_slice(array_values($S), 0, 5)), 'Para dejar de compartirla, toque «Detener» en el mensaje de la ubicación.') : '📡 Ubicación en tiempo real recibida. Aún no tiene servicios en curso: la sala de control la verá en el Mapa de GPS.', ['inline_keyboard' => [[['text' => '☰ Menú', 'callback_data' => 't:act']]]]);
    }
    return true;
}
function tgr_servicios($p) {
    if (($p['tipo'] ?? '') === 'sala') { require_once __DIR__ . '/tg_sala.php'; return tgs_servicios_activos(); } // 1.9.29: la sala reporta en cualquier servicio
    $o = [];
    foreach (q("SELECT path, data FROM docs WHERE coll='servicios' AND eliminado=0")->fetchAll() as $r) {
        $s = json_decode((string) $r['data'], true); if (!is_array($s) || ($s['estado'] ?? '') === 'entregado') continue;
        $mio = ($s['escolta']['escId'] ?? '') === $p['id'] || ($s['escolta2']['escId'] ?? '') === $p['id'] || ($s['conductor']['conId'] ?? '') === $p['id'] || ($s['conductor2']['conId'] ?? '') === $p['id'];
        if ($mio) $o[substr($r['path'], 10)] = $s;
    }
    return $o;
}
function tgr_estado($chat) { $e = json_decode((string) ajuste('tgr:' . $chat, ''), true); return is_array($e) && ($e['t'] ?? 0) > time() - 1800 ? $e : null; }
function tgr_guardar($chat, $e) { $e['t'] = time(); ajuste_guardar('tgr:' . $chat, $e === null ? '' : json_encode($e, JSON_UNESCAPED_UNICODE)); }
function tgr_fin($chat) { ajuste_guardar('tgr:' . $chat, ''); }
/* 1.9.29: todos los mensajes del bot van en HTML de Telegram (negritas, tarjetas y pasos). Lo que escribe la gente se escapa con tgh().
   Si Telegram rechaza el formato, se reenvía como texto simple. */
/* 1.9.32: pantallas dinámicas. Al tocar un botón, la primera respuesta reemplaza el mensaje tocado (editMessageText) en vez de llenar
   el chat; si esa respuesta necesita un teclado de respuesta (p. ej. «Enviar mi ubicación»), se quitan los botones viejos y se envía nueva. */
function tgr_editar_desde($chat, $id) { $GLOBALS['tg_editar'] = $id ? ['chat' => (string) $chat, 'id' => (int) $id] : null; }
function tgr_enviar($chat, $txt, $kb = null) {
    $q = ['chat_id' => $chat, 'text' => mb_substr((string) $txt, 0, 4000), 'parse_mode' => 'HTML', 'disable_web_page_preview' => 'true']; if ($kb !== null) $q['reply_markup'] = json_encode($kb);
    $ed = $GLOBALS['tg_editar'] ?? null;
    if ($ed && $ed['chat'] === (string) $chat) {
        $GLOBALS['tg_editar'] = null;
        if ($kb === null || isset($kb['inline_keyboard'])) {
            $r = tg_api('editMessageText', $q + ['message_id' => $ed['id']]);
            if (!empty($r['ok']) || stripos((string) ($r['description'] ?? ''), 'not modified') !== false) return $r;
        } else tg_api('editMessageReplyMarkup', ['chat_id' => $chat, 'message_id' => $ed['id'], 'reply_markup' => json_encode(['inline_keyboard' => []])]);
    }
    $r = tg_api('sendMessage', $q);
    if (empty($r['ok']) && stripos((string) ($r['description'] ?? ''), 'parse') !== false) { unset($q['parse_mode']); $q['text'] = html_entity_decode(strip_tags((string) $txt), ENT_QUOTES, 'UTF-8'); $r = tg_api('sendMessage', $q); }
    return $r;
}
function tgh($s) { return htmlspecialchars((string) $s, ENT_NOQUOTES, 'UTF-8'); }
const TGR_LINEA = '━━━━━━━━━━━━━━━━';
/* tarjeta: título (HTML) + línea + filas [ícono, etiqueta, valor] + pie en cursiva (HTML) */
function tgr_tarjeta($titulo, $filas, $pie = '') {
    $t = '<b>' . $titulo . '</b>' . "\n" . TGR_LINEA;
    foreach ($filas as $f) { if (!$f) continue; if ($f === '-') { $t .= "\n"; continue; } if ((string) $f[2] === '') continue; $t .= "\n" . $f[0] . ' <b>' . tgh($f[1]) . ':</b> ' . tgh($f[2]); }
    return $t . ($pie !== '' ? "\n" . TGR_LINEA . "\n<i>" . $pie . '</i>' : '');
}
function tgr_aviso($ico, $titulo, $txt) { return $ico . ' <b>' . tgh($titulo) . '</b>' . "\n" . $txt; }
function tgr_sin_ficha() { return tgr_aviso('🔎', 'No encuentro su ficha', 'No encuentro su ficha de custodio o chofer con este Telegram. Pida a la sala de control que registre su usuario de Telegram (o su teléfono) en su ficha, y toque «Compartir mi número».'); }
function tgr_ciudad($c) { return trim(explode(' (', (string) $c)[0]); }
function tgr_ico($s) { return ['programado' => '🗓', 'cargue' => '📦', 'ruta' => '🟢', 'detenido' => '🟡', 'novedad' => '🔴', 'entregado' => '✅'][$s['estado'] ?? ''] ?? '•'; }
/* encabezado de cada paso: «📝 Nuevo reporte · Paso 2 de 5», la guía elegida y la pregunta */
function tgr_paso($n, $e, $ico, $titulo, $txt) {
    $tot = ($e['evento'] ?? '') === 'Llegada a destino' ? 7 : 5; $s = !empty($e['sid']) ? doc_get('servicios/' . $e['sid']) : null;
    return '📝 <b>Nuevo reporte</b> · <i>Paso ' . $n . ' de ' . $tot . '</i>' . ($s ? "\n" . '🚚 Guía <b>' . tgh($s['numero'] ?? '') . '</b> · ' . tgh(tgr_ciudad($s['origen'] ?? '') . ' → ' . tgr_ciudad($s['destino'] ?? '')) : '') . "\n" . TGR_LINEA . "\n" . $ico . ' <b>' . tgh($titulo) . '</b>' . "\n" . $txt;
}
/* así quedará el reporte */
function tgr_resumen($e) {
    $s = !empty($e['sid']) ? doc_get('servicios/' . $e['sid']) : null;
    return tgr_tarjeta('🧾 Reporte · Guía ' . tgh($s['numero'] ?? ''), [
        ['🛣', 'Ruta', $s ? tgr_ciudad($s['origen'] ?? '') . ' → ' . tgr_ciudad($s['destino'] ?? '') : ''],
        ['📍', 'Ubicación', (string) ($e['ubicacion'] ?? '') . (!empty($e['coords']) ? ' (' . $e['coords'] . ')' : '')],
        ['📌', 'Evento', (string) ($e['evento'] ?? '')], ['🅿️', 'Parada', !empty($e['parada']) ? (($e['parada']['a'] ?? '') === 'salio' ? 'Salida de ' : 'Llegada a ') . (($e['parada']['i'] ?? -1) >= 0 ? 'la parada ' . ((int) $e['parada']['i'] + 1) . ' · ' : '') . ($e['parada']['n'] ?? '') : ''], ['✍️', 'Detalle', (string) ($e['detalle'] ?? '') ?: 'Sin detalle'],
        ['🔒', 'Precintos nuevos', implode(', ', (array) ($e['precintosNuevos'] ?? []))],
        ['🧑', 'Recibe', !empty($e['recNom']) ? $e['recNom'] . (!empty($e['recDoc']) ? ' · Doc. ' . $e['recDoc'] : '') : ''],
        ['📷', 'Fotos', count($e['fotos'] ?? []) ? (string) count($e['fotos']) : '']]);
}


/* foto de Telegram → almacén de fotos del sistema (misma tabla que las fotos de la app) */
function tgr_foto($fileId, $autor, $sello = []) {
    $f = tg_api('getFile', ['file_id' => $fileId]); $ruta = (string) ($f['result']['file_path'] ?? ''); if ($ruta === '') return '';
    $tok = (string) cfg('telegram_token'); $base = getenv('RCC_TG_BASE') ?: 'https://api.telegram.org';
    $bytes = @file_get_contents($base . '/file/bot' . $tok . '/' . $ruta); if ($bytes === false || strlen($bytes) > 12 * 1024 * 1024) return '';
    $info = @getimagesizefromstring($bytes); $tipo = $info['mime'] ?? ''; if (!in_array($tipo, ['image/jpeg', 'image/png', 'image/webp'], true)) return '';
    if ($sello) { require_once __DIR__ . '/lugar.php'; $sb = foto_sello($bytes, $sello); if ($sb !== $bytes) { $bytes = $sb; $tipo = 'image/jpeg'; } } // 1.9.34/1.9.36: datos del reporte y mini mapa
    require_once __DIR__ . '/almacen.php';
    $id = bin2hex(random_bytes(16)); $clave = 'fotos/reportes/' . gmdate('Y/m') . '/' . $id;
    almacen_guardar($clave, $bytes, $tipo);
    q('INSERT INTO fotos (id, almacen, clave, tipo, bytes, autor, creado, carpeta) VALUES (?,?,?,?,?,?,?,?)', [$id, almacen_tipo(), $clave, $tipo, strlen($bytes), $autor, ahora_ms(), 'reportes']);
    return $id;
}
/* usuario del sistema del custodio o chofer (si tiene app); si no, uno propio de Telegram */
function tgr_uid($p) {
    if (($p['tipo'] ?? '') === 'sala') return $p['uid'];
    foreach (q("SELECT path, data FROM docs WHERE coll='perfiles' AND eliminado=0")->fetchAll() as $r) { $d = json_decode((string) $r['data'], true); if (($d['escoltaId'] ?? '') === $p['id']) return substr($r['path'], 9); }
    return 'tg-' . preg_replace('/[^A-Za-z0-9_-]/', '', $p['id']);
}
/* 1.9.34: lo que se imprime en cada foto (quién, guía, hora, ubicación con nombre, evento o entrega, empresa) */
function tgr_sello($e, $p, $firma = false) {
    $s = !empty($e['sid']) ? (doc_get('servicios/' . $e['sid']) ?: []) : []; $marca = trim((string) (((doc_get('config/general') ?: [])['marca']['nombre'] ?? '')));
    $rol = ($p['tipo'] ?? '') === 'sala' ? (($p['rol'] ?? '') === 'admin' ? 'Coordinador' : 'Operador') : (($p['tipo'] ?? '') === 'chofer' ? 'Chofer' : 'Custodio');
    $ll = !empty($e['coords']) ? array_map('floatval', explode(',', str_replace(' ', '', $e['coords']))) : [];
    $tu = ''; try { $tu = (string) (q1('SELECT usuario FROM telegram_chats WHERE chat_id=?', [(string) ($GLOBALS['tg_chat_actual'] ?? '')])['usuario'] ?? ''); } catch (Throwable $x) {}
    return ['quien' => (string) ($p['nombre'] ?? ''), 'rol' => $rol, 'usuario' => $tu !== '' ? '@' . $tu : '', 'guia' => (string) ($s['numero'] ?? ''), 'placa' => (string) ($s['placa'] ?? ''), 'cliente' => (string) ($s['cliente'] ?? ''),
        'lugar' => (string) ($e['ubicacion'] ?? ''), 'lat' => count($ll) === 2 ? $ll[0] : null, 'lon' => count($ll) === 2 ? $ll[1] : null, 'prec' => (int) ($e['precision'] ?? 0),
        'fecha' => function_exists('hora_local') ? hora_local(null, 'd/m/Y h:i a') : date('d/m/Y h:i a'),
        'evento' => $firma ? 'Entrega · Recibe: ' . ($e['recNom'] ?? '') . (!empty($e['recDoc']) ? ' · Doc. ' . $e['recDoc'] : '') : trim(($e['evento'] ?? '') . (!empty($e['detalle']) ? ': ' . $e['detalle'] : '')),
        'empresa' => $marca, 'canal' => 'Telegram'];
}
function tgr_estado_de($e, $s) { return $e['evento'] === 'Llegada a destino' ? 'entregado' : ($e['evento'] === 'Parada autorizada (programada)' ? 'detenido' : ($e['evento'] === 'Reanuda la marcha tras parada' ? 'ruta' : (($s['estado'] ?? '') === 'detenido' ? 'detenido' : 'ruta'))); } // 1.9.89: parada = detenido; reanudar = en ruta
function tgr_crear($e, $p, $chat = '') {
    $s = doc_get('servicios/' . $e['sid']); if (!$s) return false;
    $uid = tgr_uid($p); $t = gmdate('Y-m-d\TH:i:s.v\Z');
    $it = ['servicioId' => $e['sid'], 'placa' => (string) ($s['placa'] ?? ''), 'numero' => (string) ($s['numero'] ?? ''), 'cliente' => (string) ($s['cliente'] ?? ''), 't' => $t,
        'ubicacion' => (string) ($e['ubicacion'] ?? 'Ubicación compartida por Telegram'), 'coords' => (string) ($e['coords'] ?? ''), 'estado' => tgr_estado_de($e, $s),
        'novedadTipo' => (string) $e['evento'], 'novedad' => (string) ($e['detalle'] ?? ''), 'porId' => $uid, 'porNombre' => $p['nombre'], 'rev' => 'pendiente', 'fotos' => array_values($e['fotos'] ?? []), 'fuente' => 'telegram'] + ($chat !== '' ? ['tgChat' => (string) $chat] : []);
    if (!empty($e['recNom'])) { $it['recibeNombre'] = $e['recNom']; $it['recibeDoc'] = (string) ($e['recDoc'] ?? ''); $it['entregaTipo'] = 'completa'; }
    foreach (['gpsQuien', 'fuenteGps', 'precision', 'precintosNuevos', 'parada'] as $k) if (!empty($e[$k])) $it[$k] = $e[$k]; // 1.9.34 / 1.9.38 / 1.9.89 parada
    db()->beginTransaction();
    try { if (!doc_get('propuestas/' . $uid)) doc_put('propuestas/' . $uid, ['nombre' => $p['nombre'], 'escoltaId' => $p['id'], 't' => $t], 'telegram');
        $ip = 'propuestas/' . $uid . '/items/tg' . bin2hex(random_bytes(8)); doc_put($ip, $it, 'telegram'); db()->commit(); }
    catch (Throwable $x) { if (db()->inTransaction()) db()->rollBack(); return false; }
    try { require_once __DIR__ . '/tg_sala.php'; tgs_avisar_pendiente($ip, $it); } catch (Throwable $x) {} // 1.9.29: aviso a la sala por Telegram
    try { auditar('reporte_telegram', ($s['numero'] ?? '') . ' · ' . $e['evento'] . ' · ' . $p['nombre'], null); } catch (Throwable $x) {}
    return true;
}

function tgr_kb_nav($atras = true) { return array_values(array_filter([$atras ? ['text' => '⬅️ Atrás', 'callback_data' => 'r:b'] : null, ['text' => '✖ Cancelar', 'callback_data' => 'r:x']])); }
function tgr_kb_menu($p) { return ['text' => '☰ Menú', 'callback_data' => (($p['tipo'] ?? '') === 'sala') ? 'g:m' : 't:act']; }
/* respuestas rápidas del detalle, por evento (mismo orden que TGR_EVENTOS) */
const TGR_FRASES = [
    ['Todo en orden', 'Tránsito fluido', 'Tránsito lento'],
    ['Salida a tiempo', 'Salida con retraso', 'Carga verificada y precintada'],
    ['Revisión de documentos, todo en orden', 'Revisión de la carga, todo en orden', 'Retenidos en la alcabala'],
    ['Cambio de llanta en curso', 'Esperando auxilio', 'Llanta cambiada, seguimos en ruta'],
    ['Parada para comer', 'Parada para combustible', 'Descanso del chofer'],
    ['Llegada sin novedad', 'Esperando para descargar', 'Descargando'],
    [],
    ['Precinto anterior roto en revisión', 'Cambio autorizado por la sala', 'Precinto reemplazado en alcabala'],
    ['Seguimos en ruta', 'Salimos sin novedad', 'Retomamos tras el descanso'], // 1.9.89: reanudar tras la parada
];
function tgr_inicio($chat, $p) {
    $S = tgr_servicios($p);
    if (!$S) { tgr_fin($chat); tgr_enviar($chat, tgr_aviso('ℹ️', 'Sin servicios en curso', 'No tiene servicios en curso para reportar. Si cree que es un error, comuníquese con la sala de control.'), ['inline_keyboard' => [[tgr_kb_menu($p)]]]); return true; }
    $sala = ($p['tipo'] ?? '') === 'sala'; $kb = [];
    foreach (array_slice($S, 0, $sala ? 20 : 8, true) as $sid => $s) $kb[] = [['text' => tgr_ico($s) . ' ' . ($s['numero'] ?? '') . ' · ' . tgr_ciudad($s['origen'] ?? '') . ' → ' . tgr_ciudad($s['destino'] ?? ''), 'callback_data' => 'r:s:' . $sid]];
    $kb[] = [['text' => '✖ Cancelar', 'callback_data' => 'r:x']];
    tgr_guardar($chat, ['paso' => 'srv', 'pid' => $p['id']]);
    tgr_enviar($chat, tgr_paso(1, null, '🚚', '¿De cuál servicio es el reporte?', 'Toque la guía. ' . ($sala ? 'Se muestran los servicios que no se han entregado.' : 'Se muestran sus servicios en curso.')), ['inline_keyboard' => $kb]); return true;
}
function tgr_pedir_ubi($chat, $e, $p) {
    $e['paso'] = 'ubi'; unset($e['coords'], $e['ubicacion'], $e['gpsQuien'], $e['fuenteGps']); tgr_guardar($chat, $e);
    if (($p['tipo'] ?? '') === 'sala') {
        $G = tgs_gps_servicio(doc_get('servicios/' . $e['sid']) ?: []); $kb = [];
        if ($G) $kb[] = [['text' => '📡 Más reciente · ' . tgs_gps_nom($G[0]) . ' · ' . tgs_hace($G[0]['ultimo']), 'callback_data' => 'r:g:0']];
        foreach (array_slice($G, 1, 4, true) as $k => $d) $kb[] = [['text' => '📡 ' . tgs_gps_nom($d) . ' · ' . tgs_hace($d['ultimo']), 'callback_data' => 'r:g:' . $k]];
        $kb[] = tgr_kb_nav();
        tgr_enviar($chat, tgr_paso(2, $e, '📍', 'Ubicación', ($G ? 'Toque el GPS del servicio o <b>escriba</b>' : '<b>Escriba</b>') . ' la ubicación (por ejemplo «Peaje de Tapa Tapa»).'), ['inline_keyboard' => $kb]); return true;
    }
    tgr_enviar($chat, tgr_paso(2, $e, '📍', 'Ubicación', 'Toque <b>«📍 Enviar mi ubicación»</b> (abajo, junto al teclado). Usa el GPS del teléfono.'),
        ['keyboard' => [[['text' => '📍 Enviar mi ubicación', 'request_location' => true]], [['text' => '⬅️ Atrás'], ['text' => '✖ Cancelar']]], 'resize_keyboard' => true, 'one_time_keyboard' => true]); return true;
}
function tgr_pedir_evento($chat, $e) {
    $e['paso'] = 'evt'; tgr_guardar($chat, $e);
    $ico = ['✅', '🚦', '🛃', '🛞', '🅿️', '🏁', '⚠️', '🔒', '▶️'];
    $kb = []; foreach (array_chunk(array_keys(TGR_EVENTOS), 2) as $par) $kb[] = array_map(fn($i) => ['text' => ($ico[$i] ?? '•') . ' ' . TGR_EVENTOS[$i], 'callback_data' => 'r:e:' . $i], $par);
    $kb[] = tgr_kb_nav();
    tgr_enviar($chat, tgr_paso(3, $e, '📌', '¿Qué evento reporta?', 'Toque una opción.'), ['inline_keyboard' => $kb]); return true;
}
/* 1.9.89: parada: qué parada marca. Llegada → las que faltan por llegar y «otra parada»; reanudar → las que tienen llegada y no salida */
function tgr_pedir_parada($chat, $e) {
    require_once __DIR__ . '/tg_sala.php'; $s = doc_get('servicios/' . $e['sid']) ?: []; $sal = $e['evento'] === 'Reanuda la marcha tras parada';
    $O = array_values(array_filter(tgs_parada_opciones($s), fn($x) => $sal ? $x['a'] === 'salio' : $x['a'] === 'llego'));
    $e['paso'] = 'par'; tgr_guardar($chat, $e);
    if (!$O) return tgr_pedir_detalle($chat, $e); // sin paradas programadas pendientes de salida
    $kb = []; foreach ($O as $k => $x) $kb[] = [['text' => $x['t'], 'callback_data' => 'r:pa:' . $k]];
    $kb[] = [['text' => '➖ No marcar ninguna parada', 'callback_data' => 'r:psn']]; $kb[] = tgr_kb_nav();
    tgr_enviar($chat, tgr_paso(3, $e, '🅿️', $sal ? '¿De qué parada salen?' : '¿A qué parada llegaron?', 'Queda anotada con la hora y quién la marcó, aunque la parada no tenga coordenadas.'), ['inline_keyboard' => $kb]); return true;
}
/* 1.9.38: cambio de precinto: se escriben los precintos nuevos (quedan en el servicio al aprobar el reporte) */
function tgr_pedir_precintos($chat, $e) {
    $e['paso'] = 'prec'; tgr_guardar($chat, $e); $s = !empty($e['sid']) ? (doc_get('servicios/' . $e['sid']) ?: []) : [];
    $act = implode(', ', (array) ($s['precintos'] ?? []));
    tgr_enviar($chat, tgr_paso(4, $e, '🔒', 'Precintos nuevos', ($act !== '' ? 'Precintos actuales: <b>' . tgh($act) . '</b>' . "\n" : '') . 'Escriba el número de los precintos nuevos (si son varios, sepárelos con coma).'), ['inline_keyboard' => [tgr_kb_nav()]]); return true;
}
function tgr_pedir_detalle($chat, $e) {
    $e['paso'] = 'det'; tgr_guardar($chat, $e); $i = array_search($e['evento'] ?? '', TGR_EVENTOS, true); $obl = ($e['evento'] ?? '') === 'Otra novedad';
    $kb = []; foreach ((TGR_FRASES[$i] ?? []) as $k => $f) $kb[] = [['text' => '💬 ' . $f, 'callback_data' => 'r:dq:' . $k]];
    if (!$obl) $kb[] = [['text' => '➖ Sin detalle', 'callback_data' => 'r:sd']];
    $kb[] = tgr_kb_nav();
    tgr_enviar($chat, tgr_paso(4, $e, '✍️', 'Detalle', $obl ? 'Escriba qué pasó <b>(obligatorio)</b>.' : 'Toque una respuesta rápida o <b>escriba</b> el detalle.'), ['inline_keyboard' => $kb]); return true;
}
function tgr_pedir_recnom($chat, $e) { $e['paso'] = 'recnom'; tgr_guardar($chat, $e); tgr_enviar($chat, tgr_paso(5, $e, '🧑', 'Entrega: ¿quién recibe?', 'Escriba el <b>nombre completo</b> de quien recibe la carga.'), ['inline_keyboard' => [tgr_kb_nav()]]); return true; }
function tgr_pedir_recdoc($chat, $e) { $e['paso'] = 'recdoc'; tgr_guardar($chat, $e); tgr_enviar($chat, tgr_paso(6, $e, '🪪', 'Documento de quien recibe', 'Escriba el número de documento de <b>' . tgh($e['recNom'] ?? '') . '</b>.'), ['inline_keyboard' => [tgr_kb_nav()]]); return true; }
function tgr_pedir_firma($chat, $e) { $e['paso'] = 'firma'; if (!empty($e['firmaFoto'])) $e['fotos'] = array_values(array_diff((array) ($e['fotos'] ?? []), [$e['firmaFoto']])); unset($e['firmaFoto']); tgr_guardar($chat, $e); tgr_enviar($chat, tgr_paso(7, $e, '📄', 'Documento firmado', 'Envíe una <b>foto del documento firmado</b> por quien recibe (o de los precintos). Toque 📎 o la cámara.'), ['inline_keyboard' => [tgr_kb_nav()]]); return true; }
function tgr_pedir_fotos($chat, $e, $pre = '') {
    $e['paso'] = 'fot'; tgr_guardar($chat, $e);
    tgr_enviar($chat, ($pre !== '' ? $pre . "\n\n" : tgr_paso(($e['evento'] ?? '') === 'Llegada a destino' ? 7 : 5, $e, '📷', 'Fotos (opcional)', 'Envíe las fotos que tenga (📎 o la cámara) y toque <b>«Listo»</b>. Así quedará su reporte:') . "\n\n") . tgr_resumen($e), tgr_kb_listo()); return true;
}
function tgr_tras_detalle($chat, $e) { return ($e['evento'] ?? '') === 'Llegada a destino' ? tgr_pedir_recnom($chat, $e) : tgr_pedir_fotos($chat, $e); }
/* «⬅️ Atrás»: vuelve al paso anterior conservando lo ya respondido */
function tgr_atras($chat, $e, $p) {
    switch ($e['paso'] ?? '') {
        case 'ubi': return tgr_inicio($chat, $p);
        case 'evt': return tgr_pedir_ubi($chat, $e, $p);
        case 'prec': return tgr_pedir_evento($chat, $e);
        case 'det': return ($e['evento'] ?? '') === 'Cambio de precinto' ? tgr_pedir_precintos($chat, $e) : (in_array($e['evento'] ?? '', ['Parada autorizada (programada)', 'Reanuda la marcha tras parada'], true) ? tgr_pedir_parada($chat, $e) : tgr_pedir_evento($chat, $e));
        case 'par': unset($e['parada']); return tgr_pedir_evento($chat, $e); // 1.9.89
        case 'recnom': return tgr_pedir_detalle($chat, $e);
        case 'recdoc': return tgr_pedir_recnom($chat, $e);
        case 'firma': return tgr_pedir_recdoc($chat, $e);
        case 'fot': return ($e['evento'] ?? '') === 'Llegada a destino' ? tgr_pedir_firma($chat, $e) : tgr_pedir_detalle($chat, $e);
    }
    return tgr_inicio($chat, $p);
}
function tgr_kb_listo() { return ['inline_keyboard' => [[['text' => '✅ Listo, enviar reporte', 'callback_data' => 'r:fin']], tgr_kb_nav()]]; }
/* Devuelve true si el mensaje o el botón era de esta conversación (el bot de consultas no lo responde) */
function tgr_mensaje($chat, $m, $usr, $tel) {
    $txt = trim((string) ($m['text'] ?? '')); $e = tgr_estado($chat);
    if (preg_match('#^/(panico|pánico|sos)\b#iu', $txt)) return tgr_panico_pedir($chat, $usr, $tel); // 1.9.30
    $inicio = preg_match('#^/?(reporte|reportar)\b#i', $txt);
    if (!$e && !$inicio) return false;
    require_once __DIR__ . '/tg_roles.php'; $p = tgx_actor($chat, $usr, $tel); // 1.9.31: según el rol elegido
    if (!$p) { if ($inicio) { tgr_enviar($chat, tgr_sin_ficha(), ['keyboard' => [[['text' => '📱 Compartir mi número', 'request_contact' => true]]], 'resize_keyboard' => true, 'one_time_keyboard' => true]); return true; } return false; }
    if ($inicio || !$e) return tgr_inicio($chat, $p);
    // botones del teclado de respuesta (paso de la ubicación)
    if ($txt === '✖ Cancelar') { tgr_fin($chat); tgr_enviar($chat, '✖ <b>Reporte cancelado.</b>', ['remove_keyboard' => true]); tgr_enviar($chat, 'Puede empezar otro cuando quiera.', ['inline_keyboard' => [[['text' => '📝 Nuevo reporte', 'callback_data' => 'r:new'], tgr_kb_menu($p)]]]); return true; }
    if ($txt === '⬅️ Atrás') { tgr_enviar($chat, '⬅️', ['remove_keyboard' => true]); return tgr_atras($chat, $e, $p); }
    if (isset($m['location'])) {
        if ($e['paso'] !== 'ubi') return true;
        $la = (float) $m['location']['latitude']; $lo = (float) $m['location']['longitude']; $e['coords'] = round($la, 6) . ', ' . round($lo, 6);
        require_once __DIR__ . '/lugar.php'; $nom = lugar_nombre($la, $lo); // 1.9.34: el nombre del lugar, como el buscador de la app
        $e['ubicacion'] = $nom !== '' ? $nom : 'Ubicación GPS (Telegram)'; $e['gpsQuien'] = 'Telegram de ' . ($p['nombre'] ?? ''); $e['fuenteGps'] = true;
        if (!empty($m['location']['horizontal_accuracy'])) $e['precision'] = (int) round((float) $m['location']['horizontal_accuracy']);
        tgr_enviar($chat, '✅ <b>Ubicación recibida</b>' . "\n" . '📍 ' . tgh($e['ubicacion']) . "\n" . '<code>' . tgh($e['coords']) . '</code>' . (!empty($e['precision']) ? ' · ±' . $e['precision'] . ' m' : ''), ['remove_keyboard' => true]); return tgr_pedir_evento($chat, $e);
    }
    if (!empty($m['photo']) && in_array($e['paso'], ['fot', 'firma'], true)) {
        $ph = end($m['photo']); $GLOBALS['tg_chat_actual'] = $chat; $id = tgr_foto((string) ($ph['file_id'] ?? ''), tgr_uid($p), tgr_sello($e, $p, $e['paso'] === 'firma'));
        if ($id === '') { tgr_enviar($chat, tgr_aviso('⚠️', 'No se pudo guardar la foto', 'Intente enviarla de nuevo.'), tgr_kb_listo()); return true; }
        $e['fotos'][] = $id; if ($e['paso'] === 'firma') $e['firmaFoto'] = $id;
        return tgr_pedir_fotos($chat, $e, '📷 <b>Foto ' . count($e['fotos']) . ' recibida.</b> Envíe otra o toque <b>«Listo»</b>:');
    }
    if ($txt !== '') {
        if ($e['paso'] === 'prec') { // 1.9.38
            $L = array_values(array_unique(array_filter(array_map(fn($x) => mb_strtoupper(mb_substr(trim($x), 0, 30)), preg_split('/[,;\n]+/', $txt)), fn($x) => $x !== '')));
            if (!$L) { tgr_enviar($chat, '🔒 Escriba al menos un número de precinto.'); return true; }
            $e['precintosNuevos'] = array_slice($L, 0, 10); tgr_enviar($chat, '✅ <b>Precintos nuevos:</b> ' . tgh(implode(', ', $e['precintosNuevos']))); return tgr_pedir_detalle($chat, $e);
        }
        if ($e['paso'] === 'det') { $e['detalle'] = mb_substr($txt, 0, 500); return tgr_tras_detalle($chat, $e); }
        if ($e['paso'] === 'recnom') { $e['recNom'] = mb_substr($txt, 0, 80); return tgr_pedir_recdoc($chat, $e); }
        if ($e['paso'] === 'recdoc') { $e['recDoc'] = mb_substr($txt, 0, 30); return tgr_pedir_firma($chat, $e); }
        if ($e['paso'] === 'ubi' && ($p['tipo'] ?? '') === 'sala') { $e['ubicacion'] = mb_substr($txt, 0, 160); $e['coords'] = ''; tgr_enviar($chat, '✅ <b>Ubicación:</b> ' . tgh($e['ubicacion'])); return tgr_pedir_evento($chat, $e); }
        if ($e['paso'] === 'ubi') { tgr_enviar($chat, '👇 Toque el botón <b>«📍 Enviar mi ubicación»</b> que aparece abajo, junto al teclado.'); return true; }
        if ($e['paso'] === 'evt') { tgr_enviar($chat, '👆 Toque el evento en los botones del mensaje anterior.'); return true; }
        if ($e['paso'] === 'srv') { tgr_enviar($chat, '👆 Toque la guía en los botones del mensaje anterior.'); return true; }
        if ($e['paso'] === 'fot' || $e['paso'] === 'firma') { tgr_enviar($chat, '📷 Envíe una foto o toque <b>«Listo»</b>.', $e['paso'] === 'fot' ? tgr_kb_listo() : ['inline_keyboard' => [tgr_kb_nav()]]); return true; }
    }
    return true;
}
/* 1.9.30: botón de pánico por Telegram (sirve sin datos móviles en la app). /panico → elige el servicio (confirma) → alerta. */
function tgr_panico_pedir($chat, $usr, $tel) {
    require_once __DIR__ . '/tg_sala.php'; $p = tgr_persona($usr, $tel);
    if (!$p) { tgr_enviar($chat, tgr_sin_ficha()); return true; }
    $S = tgr_servicios($p); if (!$S) { tgr_enviar($chat, tgr_aviso('ℹ️', 'Sin servicios en curso', 'El botón de pánico funciona con un servicio en curso. Si está en peligro, llame a la sala de control o a las autoridades.')); return true; }
    $kb = []; foreach (array_slice($S, 0, 6, true) as $sid => $s) $kb[] = [['text' => '🚨 CONFIRMAR PÁNICO · ' . ($s['numero'] ?? ''), 'callback_data' => 'r:p:' . $sid]];
    $kb[] = [['text' => '✖ Cancelar', 'callback_data' => 't:act']];
    tgr_enviar($chat, tgr_aviso('🚨', 'Botón de pánico', 'Toque <b>CONFIRMAR PÁNICO</b> para alertar de inmediato a la sala de control.' . "\n" . '<i>Después, si puede, comparta su ubicación en tiempo real con este bot.</i>'), ['inline_keyboard' => $kb]); return true;
}
function tgr_panico_activar($chat, $sid, $usr, $tel) {
    $p = tgr_persona($usr, $tel); if (!$p) { tgr_enviar($chat, tgr_sin_ficha()); return true; }
    $S = tgr_servicios($p); if (!isset($S[$sid])) { tgr_enviar($chat, tgr_aviso('ℹ️', 'Servicio no disponible', 'Ese servicio ya no está en curso.')); return true; }
    $ult = (int) ajuste('tgpan:' . $chat, 0); if ($ult > time() - 60) { tgr_enviar($chat, tgr_aviso('🚨', 'Alerta ya enviada', 'La sala de control ya recibió su alerta. Si puede, comparta su ubicación en tiempo real.')); return true; }
    ajuste_guardar('tgpan:' . $chat, (string) time()); $sv = $S[$sid];
    // ubicación: la última de su Telegram (menos de 15 min) o la posición en vivo del servicio
    $co = ''; require_once __DIR__ . '/gps.php'; $d = q1('SELECT lat, lon, ultimo FROM gps_dispositivos WHERE imei=?', [tgr_imei($p['id'])]);
    if ($d && $d['lat'] !== null && (int) $d['ultimo'] > ahora_ms() - 900000) $co = round((float) $d['lat'], 6) . ',' . round((float) $d['lon'], 6);
    elseif (!empty($sv['gpsVivo']['coords']) && (int) ($sv['gpsVivo']['ms'] ?? 0) > ahora_ms() - 900000) $co = str_replace(' ', '', (string) $sv['gpsVivo']['coords']);
    require_once __DIR__ . '/panico.php'; panico_alertar($sv, $sid, $p['nombre'] . ' (Telegram)', $co, null);
    tgr_enviar($chat, tgr_aviso('🚨', 'Alerta enviada a la sala de control', $co !== '' ? 'Se envió su última ubicación.' : 'No tenemos su ubicación reciente.') . "\n" . '<b>Comparta su ubicación en tiempo real</b> con este bot (📎 → Ubicación → En tiempo real) para que la sala lo siga.', ['keyboard' => [[['text' => '📍 Enviar mi ubicación', 'request_location' => true]]], 'resize_keyboard' => true, 'one_time_keyboard' => true]);
    return true;
}
function tgr_boton($chat, $data, $usr, $tel) {
    if (strpos($data, 'r:') !== 0) return false;
    $e = tgr_estado($chat) ?? []; require_once __DIR__ . '/tg_roles.php'; $p = tgx_actor($chat, $usr, $tel); // 1.9.31
    if ($data === 'r:pan') return tgr_panico_pedir($chat, $usr, $tel);
    if ($data === 'r:new') { if (!$p) { tgr_enviar($chat, tgr_sin_ficha()); return true; } return tgr_inicio($chat, $p); }
    if (preg_match('/^r:p:([A-Za-z0-9_-]+)$/', $data, $mm)) return tgr_panico_activar($chat, $mm[1], $usr, $tel); // 1.9.30
    if ($data === 'r:x') { $ub = ($e['paso'] ?? '') === 'ubi' && ($p['tipo'] ?? '') !== 'sala'; tgr_fin($chat);
        if ($ub) tgr_enviar($chat, '✖', ['remove_keyboard' => true]); // quita el teclado de «Enviar mi ubicación»
        tgr_enviar($chat, '✖ <b>Reporte cancelado.</b>' . "\n" . 'Puede empezar otro cuando quiera.', ['inline_keyboard' => [[['text' => '📝 Nuevo reporte', 'callback_data' => 'r:new'], $p ? tgr_kb_menu($p) : ['text' => '☰ Menú', 'callback_data' => 't:act']]]]); return true; }
    if (!$p) { tgr_enviar($chat, tgr_sin_ficha()); return true; }
    $sala = ($p['tipo'] ?? '') === 'sala';
    if ($data === 'r:b' && $e) return tgr_atras($chat, $e, $p); // 1.9.32
    if (preg_match('/^r:dq:(\d)$/', $data, $mm) && ($e['paso'] ?? '') === 'det') { // 1.9.32: respuesta rápida del detalle
        $i = array_search($e['evento'] ?? '', TGR_EVENTOS, true); $f = TGR_FRASES[$i][(int) $mm[1]] ?? null; if ($f === null) return tgr_pedir_detalle($chat, $e);
        $e['detalle'] = $f; return tgr_tras_detalle($chat, $e);
    }
    if (preg_match('/^r:s:([A-Za-z0-9_-]+)$/', $data, $mm)) {
        if (!isset(tgr_servicios($p)[$mm[1]])) { tgr_enviar($chat, tgr_aviso('ℹ️', 'Servicio no disponible', 'Ese servicio ya no está en curso.')); return true; }
        return tgr_pedir_ubi($chat, ['paso' => 'ubi', 'pid' => $p['id'], 'sid' => $mm[1], 'fotos' => []], $p);
    }
    if (preg_match('/^r:e:(\d+)$/', $data, $mm) && ($e['paso'] ?? '') === 'evt' && isset(TGR_EVENTOS[(int) $mm[1]])) {
        $e['evento'] = TGR_EVENTOS[(int) $mm[1]]; unset($e['detalle'], $e['parada']); if ($e['evento'] === 'Cambio de precinto') return tgr_pedir_precintos($chat, $e); // 1.9.38
        if (in_array($e['evento'], ['Parada autorizada (programada)', 'Reanuda la marcha tras parada'], true)) return tgr_pedir_parada($chat, $e); // 1.9.89
        unset($e['precintosNuevos']); return tgr_pedir_detalle($chat, $e);
    }
    if (preg_match('/^r:g:(\d)$/', $data, $mm) && ($e['paso'] ?? '') === 'ubi' && $sala) {
        $G = tgs_gps_servicio(doc_get('servicios/' . $e['sid']) ?: []); $d = $G[(int) $mm[1]] ?? null;
        if (!$d) { tgr_enviar($chat, tgr_aviso('⚠️', 'GPS sin posición', 'Ese GPS ya no tiene posición. Escriba la ubicación.'), ['inline_keyboard' => [tgr_kb_nav()]]); return true; }
        require_once __DIR__ . '/lugar.php'; $nom = lugar_nombre((float) $d['lat'], (float) $d['lon']); // 1.9.34
        $e['coords'] = round((float) $d['lat'], 6) . ', ' . round((float) $d['lon'], 6); $e['ubicacion'] = $nom !== '' ? $nom : 'Ubicación GPS de ' . tgs_gps_nom($d); $e['gpsQuien'] = tgs_gps_nom($d); $e['fuenteGps'] = true;
        tgr_enviar($chat, '✅ <b>' . tgh($e['ubicacion']) . '</b>' . "\n" . '<code>' . tgh($e['coords']) . '</code> · ' . tgh(tgs_hace($d['ultimo']))); return tgr_pedir_evento($chat, $e);
    }
    if (preg_match('/^r:pa:(\d+)$/', $data, $mm) && ($e['paso'] ?? '') === 'par') { // 1.9.89: qué parada (llegada o salida)
        require_once __DIR__ . '/tg_sala.php'; $O = array_values(array_filter(tgs_parada_opciones(doc_get('servicios/' . $e['sid']) ?: []), fn($x) => $e['evento'] === 'Reanuda la marcha tras parada' ? $x['a'] === 'salio' : $x['a'] === 'llego')); $op = $O[(int) $mm[1]] ?? null;
        if (!$op) return tgr_pedir_parada($chat, $e);
        $e['parada'] = ['i' => $op['i'], 'a' => $op['a'], 'n' => $op['i'] >= 0 ? $op['n'] : mb_substr((string) ($e['ubicacion'] ?? ''), 0, 80)];
        if ($e['parada']['i'] < 0 && $e['parada']['n'] === '') unset($e['parada']);
        return tgr_pedir_detalle($chat, $e);
    }
    if ($data === 'r:psn' && ($e['paso'] ?? '') === 'par') { unset($e['parada']); return tgr_pedir_detalle($chat, $e); }
    if ($data === 'r:sd' && ($e['paso'] ?? '') === 'det') { $e['detalle'] = ''; return tgr_tras_detalle($chat, $e); }
    if ($data === 'r:fin' && ($e['paso'] ?? '') === 'fot') {
        if (($e['evento'] ?? '') === 'Llegada a destino' && empty($e['firmaFoto'])) return tgr_pedir_firma($chat, $e);
        if ($sala) { // 1.9.29: el reporte de la sala sale directo al cliente
            $s = doc_get('servicios/' . $e['sid']); $res = tgr_resumen($e); tgr_fin($chat);
            if (!$s) { tgr_enviar($chat, tgr_aviso('ℹ️', 'Servicio no disponible', 'El servicio ya no existe.')); return true; }
            $rep = ['t' => gmdate('Y-m-d\TH:i:s.v\Z'), 'ubicacion' => (string) ($e['ubicacion'] ?? ''), 'coords' => (string) ($e['coords'] ?? ''), 'estado' => tgr_estado_de($e, $s), 'novedadTipo' => (string) $e['evento'], 'novedad' => (string) ($e['detalle'] ?? ''),
                'porId' => $p['uid'], 'porNombre' => $p['nombre'], 'fotos' => array_values($e['fotos'] ?? []), 'fuente' => 'telegram'] + (!empty($e['parada']) ? ['parada' => $e['parada']] : []); // 1.9.89
            if (!empty($e['gpsQuien'])) { $rep['gpsQuien'] = $e['gpsQuien']; $rep['fuenteGps'] = true; } if (!empty($e['precision'])) $rep['precision'] = $e['precision']; if (!empty($e['precintosNuevos'])) $rep['precintosNuevos'] = $e['precintosNuevos'];
            if (!empty($e['recNom'])) { $rep['recibeNombre'] = $e['recNom']; $rep['recibeDoc'] = (string) ($e['recDoc'] ?? ''); $rep['recibe'] = $e['recNom']; $rep['entregaTipo'] = 'completa'; }
            try { [$rid, $co] = tgs_publicar($e['sid'], $s, $rep, $p['uid']); } catch (DomainException $x) { tgr_enviar($chat, tgr_aviso('⛔', 'No se publicó', tgh($x->getMessage()))); return true; } catch (Throwable $x) { tgr_enviar($chat, tgr_aviso('⚠️', 'No se pudo guardar', 'Intente de nuevo.')); return true; }
            tgr_enviar($chat, '✅ <b>Reporte publicado</b>' . "\n\n" . $res . "\n\n" . '📨 <b>Notificación:</b> ' . tgh($co), ['inline_keyboard' => [[['text' => '📝 Otro reporte', 'callback_data' => 'g:rep'], ['text' => '☰ Menú', 'callback_data' => 'g:m']]]]); return true;
        }
        $res = tgr_resumen($e); $ok = tgr_crear($e, $p, $chat); tgr_fin($chat);
        tgr_enviar($chat, $ok ? '✅ <b>Reporte enviado</b>' . "\n\n" . $res . "\n\n" . '<i>La sala de control lo revisa antes de enviarlo al cliente. Le avisaremos aquí.</i>' : tgr_aviso('⚠️', 'No se pudo guardar el reporte', 'Intente de nuevo.'), ['inline_keyboard' => [[['text' => '📝 Otro reporte', 'callback_data' => 'r:new'], tgr_kb_menu($p)]]]); return true;
    }
    tgr_enviar($chat, tgr_aviso('ℹ️', 'Ese paso ya pasó', 'Puede empezar un reporte nuevo.'), ['inline_keyboard' => [[['text' => '📝 Nuevo reporte', 'callback_data' => 'r:new'], tgr_kb_menu($p)]]]); return true;
}
