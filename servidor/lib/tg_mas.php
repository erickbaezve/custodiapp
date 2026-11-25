<?php
/* 1.9.35: lo que ya estaba en la app, también en Telegram.
   - Aviso a quien hizo el reporte cuando la sala lo aprueba o no (desde la app o desde Telegram), con quién lo revisó y el motivo.
   - Sala: programados, entregados hoy, historial del servicio, documentos por vencer, GPS con señal y resumen del día.
   - Custodio y chofer: mis reportes (estado), datos de mi servicio (ruta, paradas programadas, precintos) y contacto de la sala.
   - Coordinador u operador que escribe al bot sin estar vinculado: «Vincular» le envía el código a su correo registrado. */
require_once __DIR__ . '/docs.php';
require_once __DIR__ . '/telegram.php';
require_once __DIR__ . '/tg_reporte.php';
require_once __DIR__ . '/tg_sala.php';

/* ---------- aviso de aprobación o rechazo a quien hizo el reporte ---------- */
function tgm_chat_autor($d) {
    if (!empty($d['tgChat'])) return (string) $d['tgChat'];
    $uid = (string) ($d['porId'] ?? ''); if ($uid === '') return null;
    $pf = doc_get('perfiles/' . $uid) ?: []; $eid = (string) ($pf['escoltaId'] ?? ''); $f = [];
    if ($eid !== '') $f = doc_get((!empty($pf['chofer']) ? 'conductores/' : 'escoltas/') . $eid) ?: (doc_get('escoltas/' . $eid) ?: (doc_get('conductores/' . $eid) ?: []));
    foreach ([(string) ($f['telegram'] ?? ''), (string) ($pf['telegram'] ?? ''), (string) ($f['tel'] ?? ''), (string) ($pf['tel'] ?? '')] as $x) if ($x !== '' && ($c = tg_chat_de($x))) return $c;
    return null;
}
function tgm_avisar_revision($d) {
    if (!tg_token() || !empty($d['ejemplo'])) return;
    $chat = tgm_chat_autor($d); if (!$chat) return;
    $ok = ($d['rev'] ?? '') === 'aprobado';
    $txt = tgr_tarjeta(($ok ? '✅ Reporte aprobado y enviado al cliente' : '✖ Reporte no enviado') . ' · Guía ' . tgh($d['numero'] ?? ''), [
        ['📌', 'Evento', (string) ($d['novedadTipo'] ?? '')], ['📍', 'Ubicación', (string) ($d['ubicacion'] ?? '')], ['🕒', 'Reportado', tgs_hora($d['t'] ?? '')],
        $ok ? null : ['📝', 'Motivo', (string) ($d['motivo'] ?? '')],
        ['👤', $ok ? 'Aprobó' : 'Revisó', (string) ($d['revisadoNombre'] ?? 'Sala de control')], ['🕒', 'Revisado', tgs_hora($d['revisadoEn'] ?? gmdate('c'))]],
        $ok ? 'Gracias. El cliente ya recibió su reporte.' : 'Corrija lo indicado y envíe un reporte nuevo.');
    try { tgr_enviar($chat, $txt, ['inline_keyboard' => [[['text' => '📝 Nuevo reporte', 'callback_data' => 'r:new'], ['text' => '📜 Mis reportes', 'callback_data' => 't:mis']], [['text' => '☰ Menú', 'callback_data' => 't:act']]]]); } catch (Throwable $e) {}
}

/* ---------- sala ---------- */
function tgm_hoy() { $t = function_exists('hora_local') ? hora_local(null, 'Y-m-d') : date('Y-m-d'); return $t; }
function tgm_es_hoy($iso) { if (!$iso) return false; $t = strtotime((string) $iso); return $t && (function_exists('hora_local') ? hora_local($t * 1000, 'Y-m-d') : date('Y-m-d', $t)) === tgm_hoy(); }
function tgm_lista($chat, $modo) {
    $o = [];
    foreach (q("SELECT path, data FROM docs WHERE coll='servicios' AND eliminado=0")->fetchAll() as $r) {
        $s = json_decode((string) $r['data'], true); if (!is_array($s)) continue; $e = $s['estado'] ?? '';
        if ($modo === 'prog' && $e === 'programado') $o[substr($r['path'], 10)] = $s;
        if ($modo === 'ent' && $e === 'entregado' && tgm_es_hoy($s['entregadoEn'] ?? '')) $o[substr($r['path'], 10)] = $s;
    }
    if ($modo === 'prog') uasort($o, fn($a, $b) => strcmp((string) ($a['salidaProg'] ?? 'z'), (string) ($b['salidaProg'] ?? 'z')));
    else uasort($o, fn($a, $b) => strcmp((string) ($b['entregadoEn'] ?? ''), (string) ($a['entregadoEn'] ?? '')));
    $tit = $modo === 'prog' ? '🗓 Servicios programados' : '✅ Entregados hoy';
    if (!$o) { tgr_enviar($chat, tgr_aviso('ℹ️', $tit, $modo === 'prog' ? 'No hay servicios programados.' : 'Hoy no se ha entregado ningún servicio.'), tgs_kb_menu()); return true; }
    $txt = '<b>' . $tit . ' (' . count($o) . ')</b>' . "\n" . TGR_LINEA; $kb = [];
    foreach (array_slice($o, 0, 20, true) as $sid => $s) {
        $txt .= "\n\n" . tgs_ico($s) . ' <b>' . tgh($s['numero'] ?? '—') . '</b> · ' . tgh(tgs_ciudad($s['origen'] ?? '') . ' → ' . tgs_ciudad($s['destino'] ?? '')) . "\n    "
            . ($modo === 'prog' ? '🕒 ' . tgh(!empty($s['salidaProg']) ? 'Salida ' . tgs_hora($s['salidaProg']) : 'Sin hora de salida') : '🏁 ' . tgh('Entregado ' . tgs_hora($s['entregadoEn'] ?? '')) . (!empty($s['recibe']) ? ' · Recibió ' . tgh($s['recibe']) : ''))
            . (!empty($s['cliente']) ? ' · ' . tgh($s['cliente']) : '');
        $kb[] = [['text' => tgs_ico($s) . ' ' . ($s['numero'] ?? '—') . ' · ' . ($s['placa'] ?? ''), 'callback_data' => 'g:s:' . $sid]];
    }
    $kb[] = [['text' => '☰ Menú', 'callback_data' => 'g:m']];
    tgr_enviar($chat, $txt, ['inline_keyboard' => $kb]); return true;
}
function tgm_historial($chat, $sid) {
    $s = doc_get('servicios/' . $sid); if (!$s) { tgr_enviar($chat, tgr_aviso('ℹ️', 'Servicio no disponible', 'Ese servicio ya no existe.'), tgs_kb_menu()); return true; }
    $H = []; foreach (q("SELECT data FROM docs WHERE coll=? AND eliminado=0", ['servicios/' . $sid . '/reportes'])->fetchAll() as $r) { $h = json_decode((string) $r['data'], true); if (is_array($h)) $H[] = $h; }
    usort($H, fn($a, $b) => strcmp((string) ($b['t'] ?? ''), (string) ($a['t'] ?? '')));
    $txt = '<b>📜 Historial · Guía ' . tgh($s['numero'] ?? '') . '</b> (' . count($H) . ' reportes)' . "\n" . TGR_LINEA;
    if (!$H) $txt .= "\n" . 'Todavía no tiene reportes.';
    foreach (array_slice($H, 0, 12) as $h) {
        $nv = ($h['estado'] ?? '') === 'novedad' ? '🔴' : ((($h['estado'] ?? '') === 'detenido' || !empty($h['demora'])) ? '🟡' : (($h['estado'] ?? '') === 'entregado' ? '✅' : '🟢'));
        $txt .= "\n\n" . $nv . ' <b>' . tgh(tgs_hora($h['t'] ?? '')) . '</b> · ' . tgh(TGS_ESTADOS[$h['estado'] ?? ''] ?? '') . "\n    📍 " . tgh(($h['ubicacion'] ?? '') ?: '—') . "\n    📌 " . tgh(tgs_nov_txt($h) ?: 'Sin novedad') . "\n    👤 <i>" . tgh((($h['escoltaNombre'] ?? '') ?: ($h['porNombre'] ?? '')) ?: '—') . '</i>';
    }
    if (count($H) > 12) $txt .= "\n\n<i>Se muestran los 12 más recientes.</i>";
    tgr_enviar($chat, $txt, ['inline_keyboard' => [[['text' => '⬅️ Volver al servicio', 'callback_data' => 'g:s:' . $sid], ['text' => '☰ Menú', 'callback_data' => 'g:m']]]]); return true;
}
/* documentos que vencen en 15 días o ya vencieron (mismas reglas que la barra de la app) */
function tgm_vencimientos() {
    $hoy = strtotime(tgm_hoy() . ' 00:00:00'); $o = [];
    $add = function ($quien, $tipo, $doc, $f) use (&$o, $hoy) { if (!$f || !preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $f)) return; $d = (int) round((strtotime(substr($f, 0, 10) . ' 00:00:00') - $hoy) / 86400); if ($d <= 15) $o[] = ['quien' => $quien, 'tipo' => $tipo, 'doc' => $doc, 'f' => substr($f, 0, 10), 'dias' => $d]; };
    $R = fn($c) => array_map(fn($r) => json_decode((string) $r['data'], true) ?: [], q("SELECT data FROM docs WHERE coll=? AND eliminado=0", [$c])->fetchAll());
    foreach ($R('conductores') as $c) { if (($c['activo'] ?? true) === false) continue; $add($c['nombre'] ?? '', 'Chofer', 'licencia', $c['licVence'] ?? ''); $add($c['nombre'] ?? '', 'Chofer', 'certificado médico', $c['medVence'] ?? ''); }
    foreach ($R('escoltas') as $e) { if (($e['activo'] ?? true) === false) continue; foreach (['licVence' => 'licencia', 'permVence' => 'permiso / porte', 'soatVence' => 'SOAT / seguro', 'tecnoVence' => 'revisión tecnomecánica'] as $k => $n) $add($e['nombre'] ?? '', 'Custodio', $n, $e[$k] ?? ''); }
    foreach ($R('camiones') as $c) { if (($c['activo'] ?? true) === false) continue; $add($c['placa'] ?? '', 'Camión', 'SOAT / seguro', $c['soatVence'] ?? ''); $add($c['placa'] ?? '', 'Camión', 'revisión tecnomecánica', $c['tecnoVence'] ?? ''); }
    usort($o, fn($a, $b) => $a['dias'] <=> $b['dias']); return $o;
}
function tgm_vencimientos_ver($chat) {
    $V = tgm_vencimientos();
    if (!$V) { tgr_enviar($chat, tgr_aviso('✅', 'Documentos al día', 'Ningún documento vence en los próximos 15 días.'), tgs_kb_menu()); return true; }
    $nv = count(array_filter($V, fn($x) => $x['dias'] < 0));
    $txt = '<b>⚠️ Documentos por vencer (' . count($V) . ')</b>' . ($nv ? ' · <b>' . $nv . ' vencidos</b>' : '') . "\n" . TGR_LINEA;
    foreach (array_slice($V, 0, 30) as $x) $txt .= "\n" . ($x['dias'] < 0 ? '🔴' : ($x['dias'] <= 5 ? '🟠' : '🟡')) . ' <b>' . tgh($x['quien']) . '</b> · ' . tgh($x['tipo']) . "\n    " . tgh(ucfirst($x['doc'])) . ': ' . ($x['dias'] < 0 ? '<b>vencido hace ' . (-$x['dias']) . ' d</b>' : ($x['dias'] === 0 ? '<b>vence hoy</b>' : 'vence en ' . $x['dias'] . ' d')) . ' (' . tgh(date('d/m/Y', strtotime($x['f']))) . ')';
    $txt .= "\n" . TGR_LINEA . "\n<i>Con documentos vencidos el servicio no puede iniciar la ruta. Actualice las fichas en la app.</i>";
    tgr_enviar($chat, $txt, tgs_kb_menu()); return true;
}
function tgm_gps($chat) {
    require_once __DIR__ . '/gps.php'; esquema_gps_asig();
    $L = q('SELECT nombre, protocolo, asig_tipo, asig_nombre, imei, ultimo, vel FROM gps_dispositivos WHERE activo=1 AND ultimo IS NOT NULL ORDER BY ultimo DESC LIMIT 25')->fetchAll();
    if (!$L) { tgr_enviar($chat, tgr_aviso('ℹ️', 'GPS', 'Ningún equipo GPS ha enviado señal todavía.'), tgs_kb_menu()); return true; }
    $txt = '<b>📡 GPS con señal (' . count($L) . ')</b>' . "\n" . TGR_LINEA;
    foreach ($L as $d) { $m = (int) round((ahora_ms() - (int) $d['ultimo']) / 60000); $txt .= "\n" . ($m <= 30 ? '🟢' : ($m <= 120 ? '🟡' : '🔴')) . ' <b>' . tgh(tgs_gps_nom($d)) . '</b> · ' . tgh(tgs_hace($d['ultimo'])) . ($d['vel'] !== null && (float) $d['vel'] > 0 ? ' · ' . round((float) $d['vel']) . ' km/h' : ''); }
    $txt .= "\n" . TGR_LINEA . "\n<i>🟢 menos de 30 min · 🟡 hasta 2 h · 🔴 más de 2 h sin señal</i>";
    tgr_enviar($chat, $txt, tgs_kb_menu()); return true;
}
function tgm_resumen($chat) {
    $S = q("SELECT path, data FROM docs WHERE coll='servicios' AND eliminado=0")->fetchAll(); $c = ['curso' => 0, 'prog' => 0, 'progHoy' => 0, 'ent' => 0, 'nov' => 0, 'pan' => 0]; $reps = 0; $crit = 0;
    foreach ($S as $r) { $s = json_decode((string) $r['data'], true); if (!is_array($s)) continue; $e = $s['estado'] ?? '';
        if (in_array($e, ['ruta', 'detenido', 'novedad', 'cargue'], true)) $c['curso']++; if ($e === 'programado') { $c['prog']++; if (tgm_es_hoy($s['salidaProg'] ?? '')) $c['progHoy']++; }
        if ($e === 'entregado' && tgm_es_hoy($s['entregadoEn'] ?? '')) $c['ent']++; if ($e !== 'entregado' && ($e === 'novedad' || ($s['ultimoNivel'] ?? '') === 'crit')) $c['nov']++; if ($e !== 'entregado' && !empty($s['panico'])) $c['pan']++; }
    foreach (q("SELECT data FROM docs WHERE coll LIKE 'servicios/%/reportes' AND eliminado=0 AND data LIKE ?", ['%"t":"' . gmdate('Y-m-') . '%'])->fetchAll() as $r) { $h = json_decode((string) $r['data'], true); if (is_array($h) && tgm_es_hoy($h['t'] ?? '')) { $reps++; if (($h['estado'] ?? '') === 'novedad') $crit++; } }
    $V = tgm_vencimientos();
    tgr_enviar($chat, tgr_tarjeta('📊 Resumen de hoy · ' . tgh(date('d/m/Y', strtotime(tgm_hoy()))), [
        ['🚚', 'En curso', (string) $c['curso']], ['🗓', 'Programados', $c['prog'] . ($c['progHoy'] ? ' (' . $c['progHoy'] . ' salen hoy)' : '')], ['✅', 'Entregados hoy', (string) $c['ent']], '-',
        ['📝', 'Reportes de hoy', (string) $reps], ['🔴', 'Novedades críticas hoy', (string) $crit], ['📋', 'Por aprobar', (string) count(tgs_pendientes())], ['🚨', 'Con pánico activo', (string) $c['pan']], '-',
        ['⚠️', 'Documentos por vencer', count($V) . (($n = count(array_filter($V, fn($x) => $x['dias'] < 0))) ? ' (' . $n . ' vencidos)' : '')]]),
        ['inline_keyboard' => [[['text' => '🚚 En curso', 'callback_data' => 'g:r'], ['text' => '🔴 Novedades', 'callback_data' => 'g:n']], [['text' => '⚠️ Vencimientos', 'callback_data' => 'g:ven'], ['text' => '☰ Menú', 'callback_data' => 'g:m']]]]);
    return true;
}

/* ---------- custodio y chofer ---------- */
function tgm_mis_reportes($chat, $p) {
    $uid = tgr_uid($p); $L = [];
    foreach (q("SELECT data FROM docs WHERE coll=? AND eliminado=0", ['propuestas/' . $uid . '/items'])->fetchAll() as $r) { $d = json_decode((string) $r['data'], true); if (is_array($d)) $L[] = $d; }
    usort($L, fn($a, $b) => strcmp((string) ($b['t'] ?? ''), (string) ($a['t'] ?? '')));
    $kb = ['inline_keyboard' => [[['text' => '📝 Nuevo reporte', 'callback_data' => 'r:new'], ['text' => '☰ Menú', 'callback_data' => 't:act']]]];
    if (!$L) { tgr_enviar($chat, tgr_aviso('ℹ️', 'Mis reportes', 'Todavía no ha enviado reportes.'), $kb); return true; }
    $txt = '<b>📜 Mis reportes</b> (últimos ' . min(10, count($L)) . ')' . "\n" . TGR_LINEA;
    foreach (array_slice($L, 0, 10) as $d) {
        $ic = ['aprobado' => '✅ Aprobado', 'rechazado' => '✖ No enviado', 'pendiente' => '⏳ Por aprobar'][$d['rev'] ?? ''] ?? '•';
        $txt .= "\n\n" . '<b>' . tgh($ic) . '</b> · Guía ' . tgh($d['numero'] ?? '') . ' · ' . tgh(tgs_hora($d['t'] ?? '')) . "\n    📌 " . tgh(($d['novedadTipo'] ?? '') . (!empty($d['novedad']) ? ': ' . mb_substr($d['novedad'], 0, 60) : '')) . "\n    📍 " . tgh(mb_substr((string) ($d['ubicacion'] ?? ''), 0, 80))
            . (($d['rev'] ?? '') === 'rechazado' && !empty($d['motivo']) ? "\n    📝 <i>" . tgh($d['motivo']) . '</i>' : '');
    }
    tgr_enviar($chat, $txt, $kb); return true;
}
function tgm_mi_servicio($chat, $p) {
    $S = tgr_servicios($p); $kb = ['inline_keyboard' => [[['text' => '📝 Enviar reporte', 'callback_data' => 'r:new'], ['text' => '☰ Menú', 'callback_data' => 't:act']]]];
    if (!$S) { tgr_enviar($chat, tgr_aviso('ℹ️', 'Sin servicios en curso', 'Cuando la sala le asigne un servicio aparecerá aquí.'), $kb); return true; }
    $out = [];
    foreach (array_slice($S, 0, 3, true) as $sid => $s) {
        $F = [['🏢', 'Cliente', (string) ($s['cliente'] ?? '')], ['🛣', 'Ruta', tgs_ciudad($s['origen'] ?? '') . ' → ' . tgs_ciudad($s['destino'] ?? '')], ['🚛', 'Placa', ($s['placa'] ?? '') . (!empty($s['marca']) ? ' · ' . $s['marca'] : '')],
            ['📦', 'Carga', (string) ($s['carga'] ?? '')], ['🔒', 'Precintos', !empty($s['sinPrecinto']) ? 'Sin precinto' : implode(', ', (array) ($s['precintos'] ?? []))], '-',
            ['🧑‍✈️', 'Chofer', ($s['conductor']['nombre'] ?? '') . (!empty($s['conductor']['tel']) ? ' · ' . $s['conductor']['tel'] : '')],
            ['🛡', 'Custodio', ($s['escolta']['nombre'] ?? '') . (!empty($s['escolta']['tel']) ? ' · ' . $s['escolta']['tel'] : '')], ['🛡', 'Custodio 2', ($s['escolta2']['nombre'] ?? '') . (!empty($s['escolta2']['tel']) ? ' · ' . $s['escolta2']['tel'] : '')], '-',
            ['🚦', 'Estado', (TGS_ESTADOS[$s['estado'] ?? ''] ?? '') . (!empty($s['actualizado']) ? ' · ' . tgs_hora($s['actualizado']) : '')], ['🕒', 'Salida programada', !empty($s['salidaProg']) ? tgs_hora($s['salidaProg']) : ''],
            ['📍', 'Último reporte', (string) ($s['ubicacion'] ?? '')]];
        $t = tgr_tarjeta(tgs_ico($s) . ' Guía ' . tgh($s['numero'] ?? ''), $F);
        $P = (array) ($s['paradasP'] ?? []); $E = (array) ($s['paradasEst'] ?? []);
        if ($P) { $t .= "\n\n<b>🅿️ Paradas programadas</b>"; foreach ($P as $i => $pp) { $es = $E[$i] ?? []; $t .= "\n" . (!empty($es['salio']) ? '✅' : (!empty($es['llego']) ? '🟡' : '⬜')) . ' ' . tgh($pp['nombre'] ?? ($pp['n'] ?? '')) . (!empty($pp['hora']) ? ' · ' . tgh($pp['hora']) : '') . (!empty($pp['min']) ? ' · ' . (int) $pp['min'] . ' min' : '') . (!empty($es['llego']) ? ' · llegó ' . date('H:i', (int) ($es['llego'] / 1000)) : ''); } }
        $out[] = $t;
    }
    tgr_enviar($chat, implode("\n\n", $out), $kb); return true;
}
function tgm_contacto($chat) {
    $m = ((doc_get('config/general') ?: [])['marca'] ?? []); $tel = trim((string) ($m['tel'] ?? '')); $wa = preg_replace('/\D/', '', (string) ($m['wa'] ?? '')); $cc = preg_replace('/\D/', '', (string) ($m['cc'] ?? '58'));
    if ($wa !== '' && ($wa[0] === '0' || strlen($wa) <= 10)) $wa = $cc . ltrim($wa, '0'); // número nacional (0414…) → internacional (58414…)
    $txt = tgr_tarjeta('☎ Sala de control' . (!empty($m['nombre']) ? ' · ' . tgh($m['nombre']) : ''), [['📞', 'Teléfono', $tel], ['💬', 'WhatsApp', $wa !== '' ? '+' . $wa : ''], ['✉️', 'Correo', (string) ($m['correo'] ?? '')]], 'En una emergencia use /panico: la sala recibe la alerta al instante con su ubicación.');
    if ($tel === '' && $wa === '' && empty($m['correo'])) $txt = tgr_aviso('ℹ️', 'Sala de control', 'La empresa aún no cargó sus datos de contacto. En una emergencia use /panico.');
    $kb = []; if ($wa !== '') $kb[] = [['text' => '💬 Escribir por WhatsApp', 'url' => 'https://wa.me/' . $wa]];
    $kb[] = [['text' => '🚨 Pánico', 'callback_data' => 'r:pan'], ['text' => '☰ Menú', 'callback_data' => 't:act']];
    tgr_enviar($chat, $txt, ['inline_keyboard' => $kb]); return true;
}

/* ---------- coordinador u operador sin vincular: código por correo ---------- */
function tgm_staff_todos($usr, $tel) {
    $u = ltrim(strtolower(trim((string) $usr)), '@'); $t = tgr_norm_tel($tel); $o = [];
    foreach (q("SELECT path, data FROM docs WHERE coll='perfiles' AND eliminado=0")->fetchAll() as $r) {
        $p = json_decode((string) $r['data'], true); if (!is_array($p) || !in_array($p['rol'] ?? '', ['admin', 'operador'], true)) continue;
        $tg = ltrim(strtolower(trim((string) ($p['telegram'] ?? ''))), '@');
        $ok = ($u !== '' && $tg !== '' && $tg === $u) || ($t !== '' && strlen($t) >= 7 && (tgr_norm_tel($p['tel'] ?? '') === $t || tgr_norm_tel($tg) === $t));
        if (!$ok) continue; $uid = substr($r['path'], 9); $us = q1('SELECT rol, activo, usuario FROM usuarios WHERE id=?', [$uid]);
        if ($us && (int) $us['activo'] && in_array($us['rol'], ['admin', 'operador'], true)) $o[] = ['uid' => $uid, 'rol' => $us['rol'], 'nombre' => (string) ($p['nombre'] ?? ''), 'correo' => (string) (($p['correo'] ?? '') ?: (filter_var((string) ($us['usuario'] ?? ''), FILTER_VALIDATE_EMAIL) ? $us['usuario'] : ''))];
    }
    return $o;
}
/* 1.9.37: los usuarios de la sala de esta persona que aún no están vinculados a ESTE Telegram (p. ej. su usuario operador) */
function tgm_staff_candidato($usr, $tel, $chat = null) { $L = tgm_staff_candidatos($usr, $tel, $chat); return $L[0] ?? null; }
function tgm_staff_candidatos($usr, $tel, $chat = null) {
    $L = tgm_staff_todos($usr, $tel); if ($chat === null) return $L;
    return array_values(array_filter($L, fn($c) => (string) ajuste('tgsu:' . $c['uid'], '') !== (string) $chat));
}
function tgm_kb_vincular($cands) { return array_map(fn($c) => [['text' => '🔗 Vincular como ' . ($c['rol'] === 'admin' ? 'coordinador' : 'operador') . ' (código a mi correo)', 'callback_data' => 't:vinc:' . $c['uid']]], $cands); }
function tgm_ofrecer_vinculo($chat, $c) {
    $cands = isset($c['uid']) ? [$c] : $c; if (!$cands) return false;
    $roles = implode(' y ', array_unique(array_map(fn($x) => $x['rol'] === 'admin' ? 'coordinador' : 'operador', $cands)));
    tgr_enviar($chat, tgr_aviso('🛰', 'Sala de control', 'Usted también es <b>' . $roles . '</b> en el sistema. Vincule este Telegram para manejar la sala con ese usuario (aprobar reportes, servicios en curso, alertas) aunque no tenga datos móviles.'),
        ['inline_keyboard' => tgm_kb_vincular($cands)]);
    return true;
}
function tgm_enviar_codigo($chat, $usr, $tel, $uid = '') {
    $C = tgm_staff_candidatos($usr, $tel, $chat); $c = null; foreach ($C as $x) if ($uid === '' || $x['uid'] === $uid) { $c = $x; break; } // solo un usuario que coincide con este Telegram
    if (!$c) { tgr_enviar($chat, tgr_aviso('ℹ️', 'Sin acceso', 'Este Telegram no corresponde a un coordinador u operador. Vincúlelo desde la app: Mi cuenta → Sala por Telegram.')); return true; }
    if ((int) ajuste('tgvm:' . $chat, 0) > time() - 120) { tgr_enviar($chat, tgr_aviso('📧', 'Código ya enviado', 'Revise su correo y escriba aquí el código de 6 dígitos.')); return true; }
    if (!filter_var($c['correo'], FILTER_VALIDATE_EMAIL)) { tgr_enviar($chat, tgr_aviso('ℹ️', 'Sin correo', 'Su usuario no tiene correo registrado. Vincúlelo desde la app: Mi cuenta → Sala por Telegram.')); return true; }
    ajuste_guardar('tgvm:' . $chat, (string) time()); $code = tgs_codigo($c['uid']); ajuste_guardar('tgvp:' . $chat, (string) time());
    try { require_once __DIR__ . '/correo.php'; enviar_correo([$c['correo']], 'Código para vincular Telegram: ' . $code, 'Su código para vincular Telegram con la sala de control es ' . $code . '. Vence en 10 minutos. Si no lo pidió, ignore este correo.', (function () use ($code, $c) { require_once __DIR__ . '/avisos.php'; $M = cod_motivo('telegram', 'es'); return correo_codigo_html($M['titulo'], $code, htmlspecialchars($M['texto']), ['tono' => 'info', 'accion' => $M['titulo'], 'usuario' => (string) ($c['nombre'] ?? '')]); })()); }
    catch (Throwable $e) { tgr_enviar($chat, tgr_aviso('⚠️', 'No se pudo enviar el correo', 'Vincúlelo desde la app: Mi cuenta → Sala por Telegram.')); return true; }
    try { auditar('tg_sala_codigo_correo', $c['uid'], $c['uid']); } catch (Throwable $e) {}
    $mail = preg_replace('/^(.).*?(@.*)$/u', '$1***$2', $c['correo']);
    tgr_enviar($chat, tgr_aviso('📧', 'Código enviado', 'Le enviamos un código de 6 dígitos a <b>' . tgh($mail) . '</b>. Escríbalo aquí (vence en 10 minutos).')); return true;
}
