<?php
/* 1.9.53: asistente de WhatsApp por rol (como el de Telegram), con cualquier proveedor de WhatsApp (Meta, OpenWA, WuzAPI,
   Evolution o Baileys: todos llegan en el formato de Meta). Se reconoce a la persona por el número que escribe:
   - custodio o chofer (teléfono de su ficha): sus servicios, reporte, pánico, navegar, verificar precinto, sala;
   - coordinador u operador (teléfono de su perfil): reportes por aprobar (aprobar o rechazar), en ruta, alertas y búsqueda.
   Los destinatarios y visitantes siguen con el bot de consultas. Menús de texto con números (sirven en todos los proveedores). */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/docs.php';
require_once __DIR__ . '/tg_reporte.php';
require_once __DIR__ . '/campo.php';

function war_estado($tel) { $j = json_decode((string) ajuste('wars:' . $tel, ''), true); return is_array($j) && (ahora_ms() - (int) ($j['t'] ?? 0)) < 1800000 ? $j : []; }
function war_guardar($tel, $e) { ajuste_guardar('wars:' . $tel, $e ? json_encode($e + ['t' => ahora_ms()], JSON_UNESCAPED_UNICODE) : ''); }
function war_quien($tel) {
    $P = tgr_personas('', $tel); if ($P) return ['tipo' => 'campo', 'p' => $P[0]];
    require_once __DIR__ . '/tg_mas.php'; $S = tgm_staff_todos('', $tel); if ($S) return ['tipo' => 'sala', 'u' => $S[0]];
    return null;
}
function war_srv_linea($i, $s) { return '*' . $i . '* · *' . ($s['numero'] ?? '—') . '*' . ' · ' . campo_ciudad($s['origen'] ?? '') . ' → ' . campo_ciudad($s['destino'] ?? '') . (!empty($s['placa']) ? ' · ' . $s['placa'] : ''); }
function war_menu_campo($p) {
    return "👷 *" . ($p['nombre'] ?? '') . "*\n_" . (($p['tipo'] ?? '') === 'chofer' ? 'Chofer' : 'Custodio') . "_\n━━━━━━━━━━━━━━━\n*1* · 🚚 Mis servicios\n*2* · 📝 Enviar reporte\n*3* · 🧭 Navegar al destino\n*4* · 🔍 Verificar precinto\n*5* · 🚨 Pánico\n*6* · ☎️ Sala de control\n━━━━━━━━━━━━━━━\n_Envíe el número de la opción. Escriba *menu* para volver aquí._";
}
function war_menu_sala($u) {
    return "🛡 *Sala de control*\n_" . ($u['nombre'] ?? '') . ' · ' . (($u['rol'] ?? '') === 'admin' ? 'Coordinador' : 'Operador') . "_\n━━━━━━━━━━━━━━━\n*1* · 📋 Reportes por aprobar\n*2* · 🚚 Servicios en ruta\n*3* · ⚠️ Alertas (pánico, novedades y geocercas)\n*B dato* · 🔎 Buscar guía, placa o precinto\n━━━━━━━━━━━━━━━\n_Envíe el número de la opción. Escriba *menu* para volver aquí._";
}
/* Elige el servicio: si hay uno, ese; si hay varios, pide el número */
function war_elegir($tel, $e, $S, $accion) {
    if (!$S) return 'No tiene servicios en curso.';
    if (count($S) === 1) return null;
    $ids = array_keys($S); $o = "¿En cuál servicio?\n"; foreach (array_values($S) as $i => $s) $o .= "\n" . war_srv_linea($i + 1, $s);
    war_guardar($tel, ['paso' => 'elegir', 'accion' => $accion, 'ids' => $ids]); return $o . "\n\nEnvíe el número.";
}
function war_accion_campo($tel, $p, $accion, $sid, $S) {
    $s = $S[$sid] ?? doc_get('servicios/' . $sid); if (!$s) { war_guardar($tel, []); return 'Ese servicio ya no está disponible.'; }
    if ($accion === 'nav') { $salida = empty($s['inicioRuta']); [$ll, $dir, $g, $w] = campo_nav($s, $salida); war_guardar($tel, []);
        return '🧭 *' . ($salida ? 'Navegar a la salida' : 'Navegar al destino') . '* · ' . ($s['numero'] ?? '') . "\n📍 " . $dir . "\n\nGoogle Maps: " . $g . "\nWaze: " . $w; }
    if ($accion === 'prec') { war_guardar($tel, ['paso' => 'prec', 'sid' => $sid]); return '🔍 Escriba el número del precinto que ve en el camión (servicio ' . ($s['numero'] ?? '') . ').'; }
    if ($accion === 'rep') { war_guardar($tel, ['paso' => 'ubi', 'sid' => $sid]); return '📍 Envíe su *ubicación* (📎 → Ubicación) o escriba dónde está (servicio ' . ($s['numero'] ?? '') . ').'; }
    if ($accion === 'pan') { war_guardar($tel, ['paso' => 'pan', 'sid' => $sid]); return '🚨 ¿Activar el *pánico* en el servicio ' . ($s['numero'] ?? '') . '? Responda *SI* para confirmar.'; }
    return war_menu_campo($p);
}
function war_campo($tel, $p, $txt, $loc) {
    $q = mb_strtolower(trim($txt)); $e = war_estado($tel); $S = tgr_servicios($p);
    if (in_array($q, ['menu', 'menú', 'opciones', 'inicio', '0', 'cancelar'], true)) { war_guardar($tel, []); return war_menu_campo($p); }
    $paso = $e['paso'] ?? '';
    if ($paso === 'elegir' && preg_match('/^\d+$/', $q)) { $sid = $e['ids'][(int) $q - 1] ?? ''; if ($sid === '') return 'Número no válido. Envíe uno de la lista o «menu».'; return war_accion_campo($tel, $p, $e['accion'], $sid, $S); }
    if ($paso === 'prec' && $q !== '') { $s = doc_get('servicios/' . $e['sid']) ?: []; war_guardar($tel, []); [$ok, $m] = campo_verificar_precinto($e['sid'], $s, $p, $txt, 'whatsapp'); return ($ok ? '✅ ' : '⚠️ ') . $m; }
    if ($paso === 'pan') { war_guardar($tel, []); if (!in_array($q, ['si', 'sí', 's'], true)) return 'Pánico cancelado.';
        $s = doc_get('servicios/' . $e['sid']) ?: []; if (!$s) return 'Servicio no encontrado.';
        require_once __DIR__ . '/panico.php'; try { panico_alertar($s, $e['sid'], (string) ($p['nombre'] ?? ''), (string) ($loc ?? ''), tgr_uid($p)); } catch (Throwable $x) { error_log('[rcc] wa pánico: ' . $x->getMessage()); }
        return '🚨 *Pánico activado.* La sala de control fue avisada. Si puede, envíe su ubicación.'; }
    if ($paso === 'ubi') { if ($loc) war_guardar($tel, ['paso' => 'nov', 'sid' => $e['sid'], 'coords' => $loc, 'ubi' => 'Ubicación compartida por WhatsApp']); elseif ($q !== '') war_guardar($tel, ['paso' => 'nov', 'sid' => $e['sid'], 'coords' => '', 'ubi' => trim($txt)]); else return 'Envíe su ubicación o escriba dónde está.';
        return '📝 Escriba la novedad, o *sin novedad*.'; }
    if ($paso === 'nov' && $q !== '') { $sn = in_array($q, ['sin novedad', 'ok', 'todo bien', 'sin novedades'], true);
        $r = ['sid' => $e['sid'], 'ubicacion' => $e['ubi'], 'coords' => $e['coords'], 'evento' => $sn ? 'Sin novedad' : 'Novedad en ruta', 'detalle' => $sn ? '' : trim($txt) . ' (WhatsApp)', 'fotos' => []];
        war_guardar($tel, []); try { tgr_crear($r, $p); } catch (Throwable $x) { return 'No se pudo enviar el reporte. Intente de nuevo.'; }
        return '✅ *Reporte enviado.* La sala de control lo revisará.'; }
    $A = ['2' => 'rep', '3' => 'nav', '4' => 'prec', '5' => 'pan'];
    if ($q === 'panico' || $q === 'pánico' || $q === 'sos') $q = '5';
    if (isset($A[$q])) { $m = war_elegir($tel, $e, $S, $A[$q]); if ($m !== null) return $m; return war_accion_campo($tel, $p, $A[$q], array_key_first($S), $S); }
    if ($q === '1') { if (!$S) return 'No tiene servicios en curso.'; $o = '🚚 *Mis servicios*'; $i = 0; foreach ($S as $s) $o .= "\n" . war_srv_linea(++$i, $s) . ' · ' . ($s['estado'] ?? ''); return $o; }
    if ($q === '6') { $m = (doc_get('config/general') ?: [])['marca'] ?? []; return '☎ *Sala de control*' . (!empty($m['wa']) ? "\nWhatsApp: +" . preg_replace('/\D/', '', (string) $m['wa']) : '') . (!empty($m['tel']) ? "\nTeléfono: " . $m['tel'] : ''); }
    return ''; /* texto libre: no responde el asistente (la sala lo atiende en el CRM de WhatsApp) */
}
function war_sala($tel, $u, $txt) {
    require_once __DIR__ . '/tg_sala.php'; $q = mb_strtolower(trim($txt)); $e = war_estado($tel);
    if (in_array($q, ['menu', 'menú', 'opciones', 'inicio', '0'], true)) { war_guardar($tel, []); return war_menu_sala($u); }
    if ($q === '1') { $P = tgs_pendientes(); if (!$P) return '✅ No hay reportes por aprobar.'; $paths = array_slice(array_keys($P), 0, 8); war_guardar($tel, ['paso' => 'apr', 'paths' => $paths]);
        $o = '📋 *Reportes por aprobar* (' . count($P) . ')'; foreach ($paths as $i => $pa) { $d = $P[$pa]; $o .= "\n\n" . ($i + 1) . ') ' . ($d['numero'] ?? '') . ' · ' . ($d['porNombre'] ?? '') . "\n   📍 " . ($d['ubicacion'] ?? '') . "\n   " . (($d['novedadTipo'] ?? '') ?: 'Sin novedad') . (!empty($d['novedad']) ? ': ' . $d['novedad'] : ''); }
        return $o . "\n\nAprobar: *A 1*  ·  Rechazar: *X 1 motivo*"; }
    if (preg_match('/^([ax])\s*(\d+)\s*(.*)$/u', $q, $m) && !empty($e['paths'])) { $pa = $e['paths'][(int) $m[2] - 1] ?? ''; $d = $pa ? doc_get($pa) : null;
        if (!$d || ($d['rev'] ?? '') !== 'pendiente') return 'Ese reporte ya fue revisado o no existe. Envíe 1 para ver la lista.';
        $uu = ['uid' => $u['uid'], 'nombre' => $u['nombre'] . ' (WhatsApp)'];
        if ($m[1] === 'a') { $r = tgs_aprobar($pa, $d, $uu); return is_array($r) && isset($r[0]) && $r[0] === false ? '⚠️ ' . $r[1] : '✅ Reporte aprobado: ' . ($d['numero'] ?? ''); }
        $mot = trim($m[3]); if ($mot === '') return 'Escriba el motivo: *X ' . $m[2] . ' motivo*'; tgs_rechazar($pa, $d, $uu, $mot); return '✖ Reporte rechazado: ' . ($d['numero'] ?? ''); }
    if ($q === '2') { $A = tgs_servicios_activos(); if (!$A) return 'No hay servicios en ruta.'; $o = '🚚 *En ruta* (' . count($A) . ')'; $i = 0; foreach (array_slice($A, 0, 15) as $s) $o .= "\n" . war_srv_linea(++$i, $s) . ' · ' . ($s['estado'] ?? '') . (!empty($s['ubicacion']) ? ' · 📍 ' . $s['ubicacion'] : ''); return $o; }
    if ($q === '3') { $o = []; foreach (tgs_servicios_activos() as $s) if (($s['estado'] ?? '') === 'novedad') $o[] = (!empty($s['panico']) ? '🚨 PÁNICO · ' : '🔴 ') . ($s['numero'] ?? '') . ' · ' . ($s['ubicacion'] ?? '');
        foreach (campo_geo_alertas() as $a) $o[] = campo_geo_txt($a); return $o ? "⚠️ *Alertas*\n" . implode("\n", $o) : '✅ Sin alertas en este momento.'; }
    if (preg_match('/^b\s+(.{3,})$/iu', trim($txt), $m)) { $k = campo_norm_prec($m[1]); $o = [];
        foreach (q("SELECT path, data FROM docs WHERE coll='servicios' AND eliminado=0")->fetchAll() as $r) { $s = json_decode((string) $r['data'], true); if (!is_array($s)) continue;
            $hay = campo_norm_prec($s['numero'] ?? '') === $k || campo_norm_prec($s['placa'] ?? '') === $k; foreach ((array) ($s['precintos'] ?? []) as $pr) if (campo_norm_prec($pr) === $k) $hay = true;
            if ($hay) $o[] = ($s['numero'] ?? '') . ' · ' . ($s['cliente'] ?? '') . ' · ' . campo_ciudad($s['origen'] ?? '') . ' → ' . campo_ciudad($s['destino'] ?? '') . ' · ' . ($s['estado'] ?? '') . (!empty($s['ubicacion']) ? ' · 📍 ' . $s['ubicacion'] : ''); }
        return $o ? "🔎 *Encontrado*\n" . implode("\n", array_slice($o, 0, 5)) : 'No encontré ese dato.'; }
    return ''; /* texto libre: sin respuesta automática */
}
/* Devuelve la respuesta ('' = no responder: texto libre para la sala), o null si el número no es de la sala ni de un custodio/chofer (sigue el bot de consultas) */
function war_responder($from, $txt, $loc = null) {
    $tel = preg_replace('/\D/', '', (string) $from); $w = war_quien($tel); if (!$w) return null;
    return $w['tipo'] === 'campo' ? war_campo($tel, $w['p'], (string) $txt, $loc) : war_sala($tel, $w['u'], (string) $txt);
}
