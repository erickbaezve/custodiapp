<?php
/* 1.9.73: plantillas A (Compacto), B (Línea de tiempo) y C (Ejecutivo) del correo del reporte y del cumplido.
   El coordinador elige en Marca → Diseño de documentos (config/general · marca.docs = {nov, cum, pub, pdf}: 'clasico'|'A'|'B'|'C')
   y qué mostrar (marca.docsOpc = {rutas, equipo, tel, paradas}). crep_armar() arma el modelo $M y, si la plantilla no es la clásica,
   llama a crep_tpl_html(). Todo en tablas con estilos en línea (Gmail, Outlook, Apple Mail); en el celular las columnas se apilan. */

const CREP_TPLS = ['clasico', 'A', 'B', 'C', 'D', 'E'];
const CREP_NIV_COL = ['ok' => ['#e3f3ea', '#1f7a4d', 'Normal'], 'prec' => ['#fdf0d6', '#8a5a00', 'Precaución'], 'crit' => ['#fbe4e2', '#b3261e', 'Crítica'], 'ini' => ['#e5eefa', '#1d5fa8', 'Inicio'], 'fin' => ['#e3f3ea', '#1f7a4d', 'Entregado']];
const CREP_MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

/* plantilla elegida para un documento: nov (correo de novedad), cum (correo de cumplido), pub (link público), pdf */
function crep_doc_tpl($doc) { if (isset($GLOBALS['CREP_TPL_FORZADO']) && in_array($GLOBALS['CREP_TPL_FORZADO'], CREP_TPLS, true)) return $GLOBALS['CREP_TPL_FORZADO']; $d = (array) ((crep_marca()['docs'] ?? null) ?: []); $v = (string) ($d[$doc] ?? 'A'); return in_array($v, CREP_TPLS, true) ? $v : 'A'; }
function crep_doc_opc($k) { $d = (array) ((crep_marca()['docsOpc'] ?? null) ?: []); return ($d[$k] ?? true) !== false; }
function crep_fcorta($iso) { $t = strtotime((string) $iso); if (!$t) return ''; $d = new DateTime('@' . $t); $d->setTimezone(crep_tz()); return $d->format('j') . ' ' . CREP_MESES[(int) $d->format('n') - 1] . ' · ' . $d->format('g:i a'); }
function crep_fdia($iso) { $t = strtotime((string) $iso); if (!$t) return ''; $d = new DateTime('@' . $t); $d->setTimezone(crep_tz()); return $d->format('j') . ' ' . CREP_MESES[(int) $d->format('n') - 1]; }
function crep_fhora($iso) { return crep_fecha($iso, 'g:i a'); }
/* nivel visual de un reporte: inicio, entregado, crítica, precaución o normal */
function crep_tag($h) { return crep_es_fin($h) ? 'fin' : (crep_es_ini($h) ? 'ini' : crep_nivel($h)); }
/* de dónde viene la ubicación (1.9.72: el mapa solo con coordenadas adjuntas) */
function crep_fuente($r) { // 1.9.82: de dónde salió la ubicación y quién hizo el reporte (operador, custodio o chofer)
    // 1.9.83: el reporte del custodio guarda porNombre «Custodio»: se muestra su nombre real y quién lo aprobó en la sala
    $esc = ($r['fuente'] ?? '') === 'escolta'; $q = trim((string) ($esc ? (($r['escoltaNombre'] ?? '') ?: ($r['porNombre'] ?? '')) : (($r['porNombre'] ?? '') ?: ($r['escoltaNombre'] ?? ''))));
    if (!empty($r['fuenteGps'])) $b = !empty($r['gpsQuien']) ? 'GPS de ' . $r['gpsQuien'] : 'GPS';
    elseif (!empty($r['coords'])) $b = 'Ubicación adjunta';
    else $b = ($r['fuente'] ?? '') === 'escolta' ? 'Escrita por el custodio' : 'Escrita por la sala';
    /* 1.9.83: «Reportó» siempre (antes se ocultaba si el nombre ya salía en «GPS de …», y el cliente no veía quién reportó) */
    return $b . ($q !== '' ? ' · Reportó: ' . $q : '') . ($esc && !empty($r['aprobadoNombre']) ? ' · Aprobó: ' . $r['aprobadoNombre'] : '');
}
/* 1.9.83: quién hizo el reporte, corto (link público): «Reportó: X» y, si lo envió el custodio o chofer, «Aprobó: Y» */
function crep_quien_corto($r) {
    $esc = ($r['fuente'] ?? '') === 'escolta'; $q = trim((string) ($esc ? (($r['escoltaNombre'] ?? '') ?: ($r['porNombre'] ?? '')) : (($r['porNombre'] ?? '') ?: ($r['escoltaNombre'] ?? ''))));
    return trim(($q !== '' ? 'Reportó: ' . $q : '') . ($esc && !empty($r['aprobadoNombre']) ? ($q !== '' ? ' · ' : '') . 'Aprobó: ' . $r['aprobadoNombre'] : ''));
}
/* 1.9.83: operadores y coordinadores de la sala de control que atendieron el servicio (reportaron o aprobaron) */
function crep_sala_nombres(array $hist) {
    $o = []; $gen = ['', '-', 'custodio', 'sala de control', 'gps', 'sistema', 'coordinador'];
    foreach ($hist as $h) {
        $n = ($h['fuente'] ?? '') === 'escolta' || ($h['fuente'] ?? '') === 'telegram_escolta' ? (string) ($h['aprobadoNombre'] ?? '') : (string) (($h['porNombre'] ?? '') ?: ($h['aprobadoNombre'] ?? ''));
        if (($h['fuente'] ?? '') !== 'escolta' && !empty($h['aprobadoNombre'])) $n2 = (string) $h['aprobadoNombre']; else $n2 = '';
        foreach ([$n, $n2] as $x) { $x = trim($x); $base = trim(preg_replace('/\s*\((Operador|Coordinador|Telegram)\)$/u', '', $x)); $k = mb_strtolower($base);
            if (in_array($k, $gen, true) || strpos($k, 'custodio ·') === 0) continue;
            /* 1.9.83: «Nombre (Telegram)» (aprobó desde Telegram) es la misma persona: se muestra una vez, con su rol si se conoce */
            $rol = preg_match('/\((Operador|Coordinador)\)$/u', $x); if (!isset($o[$k]) || ($rol && !preg_match('/\((Operador|Coordinador)\)$/u', $o[$k]))) $o[$k] = $rol ? $x : $base; }
    }
    return array_values($o);
}
function ct_sala($M) { $L = (array) ($M['sala'] ?? []); if (!$L) return '';
    return '<div style="font-size:11px;font-weight:bold;letter-spacing:1px;color:#5b6876;padding-top:10px">SALA DE CONTROL A CARGO</div><div style="font-size:14px;color:#16202b;padding-top:4px">' . crep_e(implode(' · ', $L)) . '</div>'; }

/* ---------- piezas comunes ---------- */
function ct_logo($M, $tam, $fondo, $tinta, $redondo = false) {
    if ($M['logo'] !== '') return '<img class="lg" src="' . crep_e($M['logo']) . '" alt="' . crep_e($M['empresa']) . '" style="display:block;border:0;max-height:' . $tam . 'px;max-width:' . ($tam * 3) . 'px;height:auto;width:auto">';
    return '<div style="width:' . $tam . 'px;height:' . $tam . 'px;line-height:' . $tam . 'px;border-radius:' . ($redondo ? $tam / 2 : 10) . 'px;background:' . $fondo . ';color:' . $tinta . ';font-weight:bold;font-size:' . (int) ($tam * 0.36) . 'px;text-align:center">' . crep_e($M['ini2']) . '</div>';
}
function ct_barras($M, $alto, $caja = true) {
    if ($M['guia'] === '') return '';
    /* 1.9.83: a todo el ancho disponible (en el celular de borde a borde), máx. 460 px, con zona de silencio para que se pueda escanear */
    $b = '<table class="bw" width="100%" cellpadding="0" cellspacing="0" style="width:100%;max-width:460px;border-collapse:collapse;margin:0 auto"><tr><td style="background:#ffffff;padding:6px 0 4px">' . crep_barras_img($M['guia']) . '</td></tr><tr><td style="background:#ffffff;text-align:center;padding:0 8px 6px;font:bold 13px Arial,Helvetica,sans-serif;letter-spacing:2px;color:#16202b">' . crep_e($M['guia']) . '</td></tr></table>';
    return $caja ? '<table width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e3e8ed;border-radius:10px;border-collapse:separate"><tr><td style="padding:6px">' . $b . '</td></tr></table>' : $b;
}
function ct_ruta($M, $tam, $tinta, $flecha) {
    $a = $M['abrO'] ?: $M['oCorta']; $b = $M['abrD'] ?: $M['dCorta'];
    return '<div style="font:bold ' . $tam . 'px Arial,Helvetica,sans-serif;color:' . $tinta . ';letter-spacing:-.3px;line-height:1.15">' . crep_e($a) . ' <span style="color:' . $flecha . ';font-weight:normal">&rarr;</span> ' . crep_e($b) . '</div>';
}
function ct_pasos($M, $inactivo = '#dfe4ea', $txtInactivo = '#5b6876') {
    $o = ''; foreach (['Inicio', 'En ruta', 'Entregado'] as $i => $t) { $on = $i < $M['paso']; $c = $on ? ($M['paso'] === 1 && $i === 0 ? '#1d5fa8' : '#3f8a53') : $inactivo;
        $o .= '<td width="33%" style="padding:0 2px"><div style="height:6px;border-radius:3px;background:' . $c . ';font-size:0;line-height:0">&nbsp;</div><div style="font-size:11px;font-weight:bold;color:' . ($on ? $c : $txtInactivo) . ';padding-top:5px">' . $t . '</div></td>'; }
    return '<table width="100%" cellpadding="0" cellspacing="0" style="table-layout:fixed;border-collapse:collapse"><tr>' . $o . '</tr></table>';
}
function ct_chip($nivel, $txt = null) { [$bg, $fg, $lab] = CREP_NIV_COL[$nivel] ?? CREP_NIV_COL['ok']; return '<span style="display:inline-block;background:' . $bg . ';color:' . $fg . ';font-size:12px;font-weight:bold;padding:4px 10px;border-radius:999px;line-height:1.3">' . crep_e($txt ?? $lab) . '</span>'; }
function ct_mapa($M) {
    if (!$M['mapa'] || !crep_doc_opc('rutas')) return '';
    $kp = $M['tipo'] === 'fin' && $M['kmPlan'] ? ' ' . $M['kmPlan'] . ' km' : ''; $kr = $M['tipo'] === 'fin' && $M['kmReal'] ? ' ' . $M['kmReal'] . ' km' : '';
    $ley = '<div style="font-size:12px;color:#5b6876;padding:8px 4px 0"><span style="display:inline-block;width:20px;border-top:3px dashed #1d5fa8;vertical-align:middle"></span>&nbsp;' . ($kp ? 'Planificada' . $kp : 'Ruta planificada') . ' &nbsp;&nbsp; <span style="display:inline-block;width:20px;border-top:5px solid #3f8a53;vertical-align:middle"></span>&nbsp;' . ($kr ? 'Recorrida' . $kr : 'Recorrido real') . '</div>';
    return '<img src="' . crep_e($M['mapa']) . '" width="640" alt="Ruta planificada y recorrido del servicio" style="display:block;width:100%;max-width:640px;height:auto;border-radius:10px;border:0">' . $ley;
}
function ct_boton($M, $bg, $tinta) {
    if ($M['seg'] === '') return '';
    return '<a href="' . crep_e($M['seg']) . '" style="display:block;text-align:center;background:' . $bg . ';color:' . $tinta . ';text-decoration:none;font-weight:bold;font-size:16px;padding:15px 12px;border-radius:12px">' . ($M['tipo'] === 'fin' ? 'Ver la prueba de entrega' : 'Seguir mi carga en vivo') . '</a>';
}
function ct_ubic($M, $lab = 'UBICACIÓN REPORTADA') {
    return '<div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:#5b6876">' . $lab . '</div><div style="font-size:22px;font-weight:bold;line-height:1.25;color:#16202b;padding-top:4px">' . crep_e($M['ubic'] ?: '—') . '</div>'
        . '<div style="font-size:14px;color:#5b6876;padding-top:4px">' . crep_e($M['fuente']) . ($M['mapLink'] !== '' ? ' · <a href="' . crep_e($M['mapLink']) . '" style="color:#1d5fa8;font-weight:bold">Ver en el mapa</a>' : '') . '</div>';
}
/* cuadrícula de datos en 2 columnas que se apila en el celular */
function ct_datos($L, $fondo = '#f3f5f8', $apila = true) {
    $cs = $apila ? ' class="cs"' : '';
    $o = ''; foreach (array_chunk($L, 2) as $par) { $o .= '<tr>'; foreach ($par as $d) $o .= '<td' . $cs . ' width="50%" valign="top" style="padding:4px"><div style="background:' . $fondo . ';border-radius:10px;padding:9px 12px"><div style="font-size:11px;color:#5b6876">' . crep_e($d[0]) . '</div><div style="font-size:15px;font-weight:bold;color:#16202b">' . crep_e($d[1]) . '</div></div></td>'; if (count($par) < 2) $o .= '<td' . $cs . ' width="50%"></td>'; $o .= '</tr>'; }
    return '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;table-layout:fixed">' . $o . '</table>';
}
function ct_novedad($M, $conReenvio = false) {
    /* 1.9.83: el aviso de reenvío va dentro del mismo bloque y con su mismo color (antes eran dos tarjetas sobre fondo blanco) */
    $rv = $conReenvio && $M['reenvio'] !== '';
    if ($M['tipo'] !== '' || $M['nivel'] === 'ok' && $M['novTxt'] === '') return $rv ? ct_bloque_color('#e2edf9', '#1d5fa8', '<div style="font-size:13px;font-weight:bold;letter-spacing:.5px;color:#1d5fa8">REENVÍO · ' . crep_e($M['reenvio']) . '</div>') : '';
    [$bg, $fg, $lab] = CREP_NIV_COL[$M['nivel']];
    return '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:separate;border-radius:12px;background:' . $bg . '"><tr><td style="padding:14px 18px;border-left:6px solid ' . $fg . ';border-radius:12px">' . ($rv ? '<div style="font-size:12px;font-weight:bold;letter-spacing:.5px;color:' . $fg . ';padding-bottom:8px;margin-bottom:8px;border-bottom:1px dashed ' . $fg . '">REENVÍO · ' . crep_e($M['reenvio']) . '</div>' : '') . '<div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:' . $fg . '">NOVEDAD ' . mb_strtoupper($lab) . '</div><div style="font-size:19px;font-weight:bold;color:' . $fg . ';padding-top:2px">' . crep_e($M['novTipo'] ?: 'Sin novedad') . '</div>' . ($M['novDet'] !== '' ? '<div style="font-size:15px;color:#16202b;padding-top:4px;line-height:1.45">' . crep_e($M['novDet']) . '</div>' : '') . '</td></tr></table>';
}
function ct_bloque_color($bg, $fg, $html) { return '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:separate;border-radius:12px;background:' . $bg . '"><tr><td style="padding:12px 18px;border-left:6px solid ' . $fg . ';border-radius:12px">' . $html . '</td></tr></table>'; }
/* bloque de color sin la tarjeta blanca detrás */
function ct_fila($html) { return $html === '' ? '' : '<tr><td style="padding:0 0 12px">' . $html . '</td></tr>'; }
function ct_hist($M, $max = 12) {
    if (!$M['hist']) return '';
    $o = ''; foreach (array_slice($M['hist'], 0, $max) as $h) { [$bg, $fg, $lab] = CREP_NIV_COL[$h['tag']];
        $o .= '<tr><td width="4" style="width:4px;background:' . $fg . ';border-radius:2px;font-size:0">&nbsp;</td><td width="78" valign="top" style="width:78px;padding:10px 8px 10px 10px;font-size:13px;color:#16202b;border-bottom:1px solid #e6eaef"><b>' . crep_e($h['hora']) . '</b><br><span style="color:#5b6876">' . crep_e($h['dia']) . '</span></td>'
            . '<td valign="top" style="padding:10px 4px;border-bottom:1px solid #e6eaef"><div style="font-size:15px;font-weight:bold;color:#16202b">' . crep_e($h['ubic'] ?: '—') . '</div><div style="padding-top:4px">' . ct_chip($h['tag'], $h['nov']) . '</div><div style="font-size:12px;color:#5b6876;padding-top:4px">' . crep_e($h['fuente']) . ($h['mapa'] !== '' ? ' · <a href="' . crep_e($h['mapa']) . '" style="color:#1d5fa8">Mapa</a>' : '') . '</div></td></tr>'; }
    return '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse">' . $o . '</table>';
}
function ct_paradas($M) {
    if (!$M['paradas'] || !crep_doc_opc('paradas')) return '';
    $o = ''; foreach ($M['paradas'] as $p) $o .= '<tr><td style="padding:9px 0;border-top:1px solid #e6eaef"><div style="font-size:14px;font-weight:bold;color:#16202b">' . crep_e($p['n']) . '</div><div style="font-size:12px;color:#5b6876">' . crep_e($p['t']) . '</div></td><td align="right" style="padding:9px 0;border-top:1px solid #e6eaef;font-size:13px;font-weight:bold;color:' . $p['c'] . ';white-space:nowrap">' . crep_e($p['d']) . '</td></tr>';
    return '<div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:#5b6876;padding-bottom:4px">PARADAS PROGRAMADAS</div><table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse">' . $o . '</table>';
}
/* 1.9.74: equipo en filas como en la propuesta. $forma: 'cuad' (A), 'circ' (B, con iniciales) o 'borde' (C). Solo los canales que la persona tiene. */
function ct_ico($href, $ico, $txt, $bg, $forma) {
    $IB = url_base() . 'icons/correo/';
    if ($forma === 'borde') return '<a href="' . crep_e($href) . '" title="' . $txt . '" style="display:inline-block;border:1px solid #d5dbe2;border-radius:10px;padding:10px;line-height:0;margin-left:6px;text-decoration:none"><img src="' . $IB . $ico . '-k.png" width="18" height="18" alt="' . $txt . '" style="display:block;width:18px;height:18px;border:0"></a>';
    return '<a href="' . crep_e($href) . '" title="' . $txt . '" style="display:inline-block;background:' . $bg . ';background-image:linear-gradient(' . $bg . ',' . $bg . ');border-radius:' . ($forma === 'circ' ? '20px' : '10px') . ';padding:11px;line-height:0;margin-left:6px;text-decoration:none"><img src="' . $IB . $ico . '-w.png" width="18" height="18" alt="' . $txt . '" style="display:block;width:18px;height:18px;border:0"></a>';
}
function ct_equipo($M, $forma = 'cuad') {
    if (!crep_doc_opc('equipo') || !$M['personas']) return '';
    $o = ''; $C = []; foreach ($M['personas'] as $i => $p) {
        $msg = rawurlencode('Hola ' . explode(' ', $p['nombre'])[0] . ', le escribo por la guía ' . $M['guia'] . ' (' . $M['placa'] . ').');
        $b = ($p['tel'] !== '' ? ct_ico('tel:+' . $p['tel'], 'tel', 'Llamar', '#16202b', $forma) . ct_ico('https://wa.me/' . $p['tel'] . '?text=' . $msg, 'wa', 'WhatsApp', '#1f7a4d', $forma) : '')
            . ($p['tg'] !== '' ? ct_ico('https://t.me/' . (preg_match('/^\+?\d{6,}$/', $p['tg']) ? '+' . preg_replace('/\D/', '', $p['tg']) : rawurlencode($p['tg'])), 'tg', 'Telegram', '#1d6fb8', $forma) : '');
        $bd = $i === 0 && $forma === 'borde' ? '' : 'border-top:1px solid #e6eaef;';
        $ini = $forma === 'circ' ? '<td width="50" valign="middle" style="width:50px;padding:10px 10px 10px 0;' . $bd . '"><table cellpadding="0" cellspacing="0" style="border-collapse:separate"><tr><td width="40" height="40" align="center" valign="middle" style="width:40px;height:40px;padding:0;vertical-align:middle;border-radius:20px;background:#e6eaef;text-align:center;font-weight:bold;font-size:14px;line-height:1;color:#16202b">' . crep_e($p['ini']) . '</td></tr></table></td>' : '';
        $t = $forma === 'circ' ? '<div style="font-size:15px;font-weight:bold;color:#16202b">' . crep_e($p['nombre']) . '</div><div style="font-size:12px;color:#5b6876">' . crep_e(implode(' · ', array_filter([$p['rol'], $p['ext']]))) . '</div>'
            : ($forma === 'borde' ? '<div style="font-size:12px;color:#5b6876">' . crep_e(implode(' · ', array_filter([$p['rol'], explode(' · ', $p['ext'])[0]]))) . '</div><div style="font-size:15px;font-weight:bold;color:#16202b">' . crep_e($p['nombre']) . '</div>'
            : '<div style="font-size:11px;font-weight:bold;letter-spacing:1px;color:#5b6876">' . crep_e(mb_strtoupper($p['rol'])) . '</div><div style="font-size:15px;font-weight:bold;color:#16202b">' . crep_e($p['nombre']) . '</div>' . ($p['extra'] !== '' ? '<div style="font-size:13px;color:#5b6876">' . crep_e($p['extra']) . '</div>' : ''));
        $C[] = '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse"><tr>' . str_replace($bd, '', $ini) . '<td valign="middle" style="padding:10px 0">' . $t . '</td><td align="right" valign="middle" style="padding:10px 0;white-space:nowrap">' . $b . '</td></tr></table>'; }
    /* 1.9.74: dos columnas en PC (3 personas: 2 + 1; 4: 2 + 2); en el celular una debajo de otra */
    foreach (array_chunk($C, 2) as $par) { $o .= '<tr>'; foreach ($par as $k => $x) $o .= '<td class="cs eq" width="50%" valign="top" style="border-top:1px solid #e6eaef;padding:0 ' . ($k ? '0 0 10px' : '10px 0 0') . '">' . $x . '</td>'; if (count($par) < 2) $o .= '<td class="cs" width="50%" style="border-top:1px solid #e6eaef"></td>'; $o .= '</tr>'; }
    $tit = $forma === 'borde' ? '' : '<div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:#5b6876;padding-bottom:4px">' . ($forma === 'circ' ? 'QUIÉN LLEVA SU CARGA' : 'EQUIPO DEL SERVICIO') . '</div>';
    return $tit . '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;table-layout:fixed">' . $o . '</table>';
}
/* 1.9.74: cumplido: chofer y custodios con los datos con que cobran (rol, nombre, documento, vehículo y placa), en 2 columnas, antes del mapa */
function ct_equipo_cum($M) {
    if (!crep_doc_opc('equipo') || !$M['personas']) return '';
    $C = []; foreach ($M['personas'] as $p) { $ch = strpos($p['rol'], 'Chofer') === 0; $veh = $ch ? $M['placa'] : (preg_match('/(Moto|Carro)[^·]*/u', $p['ext'], $m) ? trim($m[0]) : '');
        $C[] = '<div style="font-size:11px;font-weight:bold;letter-spacing:1px;color:#5b6876">' . crep_e(mb_strtoupper($p['rol']) . (strpos($p['ext'], 'No armado') === 0 ? ' · NO ARMADO' : (strpos($p['ext'], 'Armado') === 0 ? ' · ARMADO' : ''))) . '</div><div style="font-size:16px;font-weight:bold;color:#16202b;padding-top:2px">' . crep_e($p['nombre']) . '</div>'
            . '<div style="font-size:13px;color:#16202b;padding-top:2px">' . crep_e(implode(' · ', array_filter([$p['doc'] !== '' ? 'Doc. ' . $p['doc'] : '', $veh !== '' ? ($ch ? 'Camión ' : '') . $veh : '']))) . '</div>'; }
    $o = ''; foreach (array_chunk($C, 2) as $par) { $o .= '<tr>'; foreach ($par as $k => $x) $o .= '<td class="cs eq" width="50%" valign="top" style="border-top:1px solid #e6eaef;padding:10px ' . ($k ? '0 10px 10px' : '10px 10px 0') . '">' . $x . '</td>'; if (count($par) < 2) $o .= '<td class="cs" width="50%" style="border-top:1px solid #e6eaef"></td>'; $o .= '</tr>'; }
    return '<div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:#5b6876;padding-bottom:6px">CHOFER Y CUSTODIOS DEL SERVICIO</div><table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;table-layout:fixed">' . $o . '</table>';
}
function ct_resumen($M) {
    $c = ['ok' => 0, 'prec' => 0, 'crit' => 0]; foreach ($M['histTodo'] as $h) { $n = crep_nivel($h['r']); $c[$n]++; }
    $o = ''; foreach ([['ok', 'Normales'], ['prec', 'Precaución'], ['crit', 'Críticas']] as [$k, $t]) { [$bg, $fg] = CREP_NIV_COL[$k]; $o .= '<td width="33%" style="padding:3px"><div style="background:' . $bg . ';border-radius:10px;padding:9px 10px"><div style="font-size:20px;font-weight:bold;color:' . $fg . '">' . $c[$k] . '</div><div style="font-size:12px;font-weight:bold;color:' . $fg . '">' . $t . '</div></div></td>'; }
    return '<table width="100%" cellpadding="0" cellspacing="0" style="table-layout:fixed;border-collapse:collapse"><tr>' . $o . '</tr></table>';
}
function ct_entrega($M) {
    if ($M['tipo'] !== 'fin') return '';
    $o = '<div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:#5b6876">RECIBIÓ</div><div style="font-size:17px;font-weight:bold;color:#16202b;padding-top:4px">' . crep_e($M['recibe'] ?: '—') . '</div>' . ($M['recibeDoc'] !== '' ? '<div style="font-size:13px;color:#5b6876">' . crep_e($M['recibeDoc']) . '</div>' : '');
    $img = []; if ($M['firma'] !== '') $img[] = '<td class="cs" width="50%" valign="top" style="padding:4px"><div style="font-size:11px;color:#5b6876;padding-bottom:4px">Firma</div><img src="' . crep_e($M['firma']) . '" width="280" alt="Firma de quien recibe" style="display:block;width:100%;max-width:100%;box-sizing:border-box;height:auto;border:1px solid #e3e8ed;border-radius:8px;background:#ffffff"></td>';
    if ($M['foto'] !== '') $img[] = '<td class="cs" width="50%" valign="top" style="padding:4px"><div style="font-size:11px;color:#5b6876;padding-bottom:4px">Foto de la entrega</div><img src="' . crep_e($M['foto']) . '" width="280" alt="Foto de la entrega" style="display:block;width:100%;max-width:100%;height:auto;border-radius:8px"></td>';
    $pdf = $M['pdfCum'] !== '' ? '<a href="' . crep_e($M['pdfCum']) . '" style="display:block;text-align:center;background:#16202b;color:#ffffff;text-decoration:none;font-weight:bold;font-size:15px;padding:14px 12px;border-radius:10px;margin-top:10px">&#8595;&nbsp; Descargar cumplido (PDF)</a>' : '';
    return $o . ($img ? '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin-top:8px"><tr>' . implode('', $img) . '</tr></table>' : '') . $pdf;
}
function ct_pie($M, $fondo, $tinta) {
    $Lk = crep_ajusta('#9fb0c2', $fondo, 3.5);
    return '<div style="font-size:15px;font-weight:bold;color:' . $tinta . '">' . crep_e(($M['razon'] ?: $M['empresa'])) . '</div>' . crep_pie_contacto($M['BM'], $tinta, crep_ajusta('#c9d6e4', $fondo, 4.5))
        . '<div style="border-top:1px solid ' . crep_ajusta('#2b3746', $fondo, 1.3) . ';margin-top:10px;padding-top:10px;font-size:11px;color:' . $Lk . '">' . ($M['conf'] !== '' ? crep_e($M['conf']) . '<br>' : '') . 'Recibe este correo porque es destinatario de la guía ' . crep_e($M['guia']) . '. <a href="' . crep_e($M['baja']) . '" style="color:' . $Lk . ';text-decoration:underline">Darse de baja de estos correos</a></div>';
}
/* 1.9.74: pie de la propuesta: pares etiqueta/valor. A: logo + cuadrícula de 3 columnas (1 en el celular). B: «Etiqueta · valor» por línea. */
function crep_pie_pares($B, $LK) {
    $dig = fn($x) => preg_replace('/\D/', '', (string) $x); $A = ' style="color:' . $LK . ';text-decoration:none"'; $F = [];
    if (!empty($B['rif'])) $F[] = ['ID FISCAL', crep_e($B['rif'])];
    $dir = implode(', ', array_filter([$B['direccion'] ?? '', $B['ciudad'] ?? '', $B['estado'] ?? '', $B['pais'] ?? ''])); if ($dir !== '') $F[] = ['DIRECCIÓN', '<a href="' . crep_e(crep_mapa_url($dir, '')) . '"' . $A . '>' . crep_e($dir) . '</a>'];
    if (!empty($B['tel'])) $F[] = ['SALA DE CONTROL 24 H', '<a href="tel:+' . $dig($B['tel']) . '"' . $A . '>' . crep_e($B['tel']) . '</a>'];
    if (!empty($B['wa'])) $F[] = ['WHATSAPP', '<a href="https://wa.me/' . $dig($B['wa']) . '"' . $A . '>' . crep_e($B['wa']) . '</a>'];
    $tg = ltrim(trim((string) ($B['tgu'] ?? '')), '@'); if ($tg !== '') { $num = preg_match('/^\+?\d{6,}$/', $tg); $F[] = ['TELEGRAM', '<a href="https://t.me/' . ($num ? '+' . $dig($tg) : rawurlencode($tg)) . '"' . $A . '>' . crep_e($num ? $tg : '@' . $tg) . '</a>']; }
    $web = trim((string) ($B['web'] ?? '')); $cw = array_filter([!empty($B['correo']) ? '<a href="mailto:' . crep_e($B['correo']) . '"' . $A . '>' . crep_e($B['correo']) . '</a>' : '', $web !== '' ? '<a href="' . crep_e(preg_match('#^https?://#i', $web) ? $web : 'https://' . $web) . '"' . $A . '>' . crep_e(preg_replace('#^https?://#i', '', $web)) . '</a>' : '']);
    if ($cw) $F[] = ['CORREO · WEB', implode(' · ', $cw)];
    return $F;
}
function ct_pie_A($M) {
    $BK = $M['BK']; $I = $M['BKI']; $Lk = crep_ajusta('#9fb0c2', $BK, 3.5); $V = crep_ajusta('#e7ecf2', $BK, 7); $F = crep_pie_pares($M['BM'], $V);
    $o = ''; foreach (array_chunk($F, 3) as $fila) { $o .= '<tr>'; foreach ($fila as $f) $o .= '<td class="cs" width="33%" valign="top" style="padding:6px 10px 6px 0"><div style="font-size:11px;letter-spacing:1px;color:' . $Lk . '">' . $f[0] . '</div><div style="font-size:14px;color:' . $V . '">' . $f[1] . '</div></td>'; for ($i = count($fila); $i < 3; $i++) $o .= '<td class="cs" width="33%"></td>'; $o .= '</tr>'; }
    return '<table width="100%" cellpadding="0" cellspacing="0"><tr><td width="46" valign="middle" style="width:46px;padding-right:10px">' . ct_logo($M, 36, $M['BC'], $M['BCi']) . '</td><td valign="middle" style="font-size:15px;font-weight:bold;color:' . $I . '">' . crep_e($M['razon'] ?: $M['empresa']) . '</td></tr></table>'
        . '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;table-layout:fixed;margin-top:8px">' . $o . '</table>'
        . '<div style="border-top:1px solid ' . crep_ajusta('#2b3746', $BK, 1.3) . ';margin-top:10px;padding-top:10px;font-size:12px;color:' . $Lk . '">' . ($M['conf'] !== '' ? crep_e($M['conf']) . '<br>' : '') . 'Recibe este correo porque es destinatario de la guía ' . crep_e($M['guia']) . '. <a href="' . crep_e($M['baja']) . '" style="color:' . crep_ajusta('#c9d6e4', $BK, 4.5) . '">Dejar de recibir estos correos</a></div>';
}
function ct_pie_B($M) {
    $BK = $M['BK']; $I = $M['BKI']; $Lk = crep_ajusta('#9fb0c2', $BK, 3.5); $V = crep_ajusta('#e7ecf2', $BK, 7);
    $o = ''; foreach (crep_pie_pares($M['BM'], $V) as $f) $o .= '<div style="font-size:13px;color:' . $V . ';padding-top:6px"><span style="color:' . $Lk . '">' . (['ID FISCAL' => 'ID fiscal', 'DIRECCIÓN' => 'Dirección', 'SALA DE CONTROL 24 H' => 'Sala 24 h', 'WHATSAPP' => 'WhatsApp', 'TELEGRAM' => 'Telegram', 'CORREO · WEB' => 'Correo · web'][$f[0]] ?? $f[0]) . '</span> · ' . $f[1] . '</div>';
    return '<div style="font-size:15px;font-weight:bold;color:' . $I . '">' . crep_e($M['razon'] ?: $M['empresa']) . '</div>' . $o
        . '<div style="border-top:1px solid ' . crep_ajusta('#2b3746', $BK, 1.3) . ';margin-top:10px;padding-top:8px;font-size:12px;color:' . $Lk . '">' . ($M['conf'] !== '' ? crep_e($M['conf']) . '<br>' : '') . '<a href="' . crep_e($M['baja']) . '" style="color:' . crep_ajusta('#c9d6e4', $BK, 4.5) . '">Dejar de recibir estos correos</a></div>';
}
function ct_pie_texto($M) {
    $B = $M['BM']; $L = array_filter([trim(($M['razon'] ?: $M['empresa']) . (!empty($B['rif']) ? ' · ID fiscal ' . $B['rif'] : '')), implode(', ', array_filter([$B['direccion'] ?? '', $B['ciudad'] ?? '', $B['estado'] ?? '', $B['pais'] ?? ''])),
        implode(' · ', array_filter([!empty($B['tel']) ? 'Sala 24 h ' . $B['tel'] : '', !empty($B['wa']) ? 'WhatsApp ' . $B['wa'] : ''])), implode(' · ', array_filter([!empty($B['tgu']) ? 'Telegram @' . ltrim((string) $B['tgu'], '@') : '', $B['correo'] ?? '', $B['web'] ?? '']))]);
    $o = ''; foreach (array_values($L) as $i => $x) $o .= '<div style="font-size:' . ($i ? '13px;color:#5b6876' : '14px;font-weight:bold;color:#16202b') . ';padding-top:' . ($i ? '3' : '0') . 'px">' . crep_e($x) . '</div>';
    return $o . '<div style="padding-top:8px;font-size:12px"><a href="' . crep_e($M['baja']) . '" style="color:#1d5fa8">Dejar de recibir estos correos</a></div>';
}
function ct_reenvio($M) { return $M['reenvio'] !== '' ? '<div style="background:#e2edf9;color:#1d5fa8;padding:8px 14px;border-radius:8px;font-weight:bold;font-size:13px">REENVÍO · ' . crep_e($M['reenvio']) . '</div>' : ''; }
function ct_fotos($M) { // 1.9.82: las fotos se ven en el correo; abajo, cuántas van adjuntas en tamaño original
    $u = (array) ($M['fUrls'] ?? []); if (!$u && !$M['nAdj']) return ct_sala($M);
    return '<div style="font-size:11px;font-weight:bold;letter-spacing:1px;color:#5b6876">FOTOS DEL REPORTE (' . (count($u) ?: $M['nAdj']) . ')</div>' . crep_galeria($u) . ($M['nAdj'] ? '<div style="font-size:13px;color:#5b6876;padding-top:6px">📎 ' . $M['nAdj'] . ' foto' . ($M['nAdj'] > 1 ? 's adjuntas' : ' adjunta') . ' en tamaño original</div>' : '') . ct_sala($M); }
/* 1.9.82: nombre de la empresa junto al logo; vacío si en Marca se eligió «solo el logo» */
function ct_nom($M) { return !empty($M['soloLogo']) && $M['logo'] !== '' ? '' : crep_e($M['empresa']); }

/* envoltorio: estilos para el celular (Gmail y Apple Mail respetan @media) */
function ct_doc($fondo, $ancho, $cuerpo) {
    return '<meta name="color-scheme" content="light only"><meta name="supported-color-schemes" content="light only"><style>:root{color-scheme:light only;supported-color-schemes:light only}@media only screen and (max-width:620px){.eq{padding:0!important}.cs{display:block!important;width:100%!important;box-sizing:border-box}.pd{padding-left:14px!important;padding-right:14px!important}.big{font-size:26px!important}}</style>'
        . '<div style="background:' . $fondo . ';padding:16px 6px;font-family:Arial,Helvetica,sans-serif;color:#16202b;width:100%;box-sizing:border-box;overflow-wrap:anywhere;word-break:break-word">'
        . '<table width="100%" cellpadding="0" cellspacing="0" style="width:100%;max-width:' . $ancho . 'px;margin:0 auto;border-collapse:collapse">' . $cuerpo . '</table></div>';
}
/* una tarjeta blanca (fila de la tabla principal) */
function ct_card($html, $estilo = '', $pad = '18px 20px') { return $html === '' ? '' : '<tr><td style="padding:0 0 12px"><table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:separate;background:#ffffff;border-radius:14px;' . $estilo . '"><tr><td class="pd" style="padding:' . $pad . '">' . $html . '</td></tr></table></td></tr>'; }

/* ---------- A · Compacto (propuesta «Correo A»: móvil en una columna, PC con ubicación y mapa lado a lado) ---------- */
function ct_pasos_A($M) {
    $L = [['Inicio', $M['iniTxt'] ?? ''], ['En ruta', isset($M['avance']) && $M['avance'] !== null && $M['paso'] === 2 ? $M['avance'] . ' %' : ''], ['Entregado', ($M['etaTxt'] ?? '') !== '' ? 'estimado ' . $M['etaTxt'] : '']];
    $o = ''; foreach ($L as $i => [$t, $d]) { $on = $i < $M['paso']; $c = $on ? ($M['paso'] === 1 && $i === 0 ? '#1d5fa8' : '#3f8a53') : '#dfe4ea'; $tc = $on ? ($M['paso'] === 1 ? '#1d5fa8' : '#1f6b3a') : '#5b6876';
        $o .= '<td width="33%" valign="top" style="padding:0 3px"><div style="height:6px;border-radius:3px;background:' . $c . ';font-size:0;line-height:0">&nbsp;</div><div style="font-size:11px;font-weight:bold;color:' . $tc . ';padding-top:6px">' . $t . ($d !== '' ? '<span class="pq" style="font-weight:normal"> · ' . crep_e($d) . '</span>' : '') . '</div></td>'; }
    return '<table width="100%" cellpadding="0" cellspacing="0" style="table-layout:fixed;border-collapse:collapse"><tr>' . $o . '</tr></table>';
}
function ct_hist_tabla($M, $max = 12) {
    $act = ['hora' => crep_fhora($M['t']), 'dia' => crep_fdia($M['t']), 'ubic' => $M['ubic'], 'nov' => $M['novTipo'] ?: 'Sin novedad', 'tag' => $M['tagAct'], 'fuente' => $M['fuente'], 'mapa' => $M['mapLink']];
    $L = array_merge([$act], array_values(array_filter($M['hist'], fn($h) => !($h['hora'] === $act['hora'] && $h['dia'] === $act['dia'] && $h['ubic'] === $act['ubic']))));
    if (count($L) < 2) return '';
    $th = 'font-size:11px;font-weight:bold;letter-spacing:1px;color:#5b6876;padding:8px 6px 8px 0;border-top:1px solid #e6eaef';
    $o = '<tr class="hd"><td width="120" style="' . $th . '">HORA</td><td style="' . $th . '">UBICACIÓN</td><td width="160" style="' . $th . '">NOVEDAD</td></tr>';
    foreach (array_slice($L, 0, $max) as $h) $o .= '<tr><td class="cs" width="120" valign="top" style="padding:11px 6px 2px 0;border-top:1px solid #e6eaef;font-size:13px;color:#16202b"><b>' . crep_e($h['hora']) . '</b> · ' . crep_e($h['dia']) . '</td>'
        . '<td class="cs cb" valign="top" style="padding:11px 6px 2px 0;border-top:1px solid #e6eaef"><div style="font-size:15px;font-weight:bold;color:#16202b">' . crep_e($h['ubic'] ?: '—') . '</div><div style="font-size:12px;color:#5b6876">' . crep_e($h['fuente']) . ($h['mapa'] !== '' ? ' · <a href="' . crep_e($h['mapa']) . '" style="color:#1d5fa8">Mapa</a>' : '') . '</div></td>'
        . '<td class="cs cb" width="160" valign="top" style="padding:11px 0 10px;border-top:1px solid #e6eaef">' . ct_chip($h['tag'], $h['nov']) . '</td></tr>';
    return '<div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:#5b6876;padding-bottom:6px">REPORTES DEL SERVICIO</div><table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse">' . $o . '</table>';
}
function crep_tpl_A($M) {
    if ($M['tipo'] === 'fin') return crep_tpl_A_fin($M);
    $ac = $M['BC']; $ini = $M['tipo'] === 'ini';
    $sub = ($ini ? 'Inicio de ruta' : 'Reporte de novedad') . ' · ' . $M['fechaDia'] . ' · ' . $M['fechaHora'];
    $tit = $ini ? 'Su carga salió de ' . $M['oCorta'] : ($M['novTipo'] ?: 'Reporte de ubicación');
    $chip = $ini ? ct_chip('ini', 'Inicio de ruta') : ct_chip($M['nivel'], CREP_NIV_COL[$M['nivel']][2] . ' · ' . ($M['novTipo'] ?: 'Sin novedad'));
    $head = '<table width="100%" cellpadding="0" cellspacing="0"><tr><td class="cs" valign="middle"><table cellpadding="0" cellspacing="0"><tr><td width="64" valign="middle" style="padding-right:12px">' . ct_logo($M, 50, $M['BK'], $M['BCt']) . '</td><td valign="middle"><div style="font-size:17px;font-weight:bold">' . ct_nom($M) . '</div><div style="font-size:13px;color:#5b6876">' . crep_e($sub) . '</div></td></tr></table></td>'
        . '<td class="cs" width="44%" align="right" valign="middle" style="padding-top:8px">' . ct_barras($M, 40, false) . '</td></tr></table>'
        . '<div style="padding-top:14px">' . $chip . '</div><div class="big" style="font-size:22px;font-weight:bold;line-height:1.25;padding-top:8px">' . crep_e($tit) . '</div>'
        . '<div style="padding-top:10px">' . ct_ruta($M, 34, '#16202b', '#16202b') . '</div><div style="font-size:14px;color:#5b6876;padding-top:4px">' . crep_e(implode(' · ', array_filter([$M['rutaTxt'], $M['kmTxt'] ?? '']))) . '</div>'
        . '<div style="padding-top:14px">' . ct_pasos_A($M) . '</div>';
    $c = ct_card($head, 'border-top:5px solid ' . $ac, '20px 22px');
    if ($M['crit']) $c .= ct_card('<div style="font-size:15px;font-weight:bold;color:#ffffff">⚠ ALERTA · NOVEDAD CRÍTICA · requiere atención</div>', 'background:#b3261e', '12px 18px');
    $c .= ct_fila(ct_novedad($M, true));
    $ub = ct_ubic($M, $ini ? 'PUNTO DE SALIDA' : 'UBICACIÓN REPORTADA') . ($M['datos'] ? '<div style="padding-top:10px">' . ct_datos($M['datos'], '#f3f5f8', false) . '</div>' : '');
    $mp = ct_mapa($M);
    $c .= $mp !== '' ? ct_t2($ub, $mp) : ct_card($ub);
    $c .= $M['seg'] !== '' ? '<tr><td style="padding:0 0 12px">' . ct_boton($M, $ac, $M['BCi']) . '</td></tr>' : '';
    $c .= ct_card(ct_fotos($M)) . ct_card(ct_equipo($M, 'cuad')) . ct_card(ct_paradas($M)) . ct_card(ct_hist_tabla($M));
    $c .= ct_card(ct_pie_A($M), 'background:' . $M['BK'], '20px 22px');
    return str_replace('@media only screen and (max-width:620px){', '@media only screen and (max-width:620px){.t2{padding:0 0 12px!important}.hd,.pq{display:none!important}.cb{padding-top:2px!important;border-top:0!important}', ct_doc('#e4e8ee', 720, $c));
}

/* ---------- A · cumplido (propuesta «Correo de cumplido»): PC en dos columnas, en el celular se apila ---------- */
function ct_t2($a, $b, $gap = 12) { // dos tarjetas lado a lado (una debajo de otra en el celular)
    if ($a === '' || $b === '') return ct_card($a . $b);
    $td = fn($x, $p) => '<td class="cs t2" width="50%" valign="top" style="padding:' . $p . '"><table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:separate;background:#ffffff;border-radius:14px;height:100%"><tr><td class="pd" valign="top" style="padding:18px 20px">' . $x . '</td></tr></table></td>';
    return '<tr><td style="padding:0 0 12px"><table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;table-layout:fixed"><tr>' . $td($a, '0 ' . ($gap / 2) . 'px 0 0') . $td($b, '0 0 0 ' . ($gap / 2) . 'px') . '</tr></table></td></tr>';
}
function crep_tpl_A_fin($M) {
    $lab = fn($t, $mt = 0) => '<div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:#5b6876;padding:' . $mt . 'px 0 6px">' . $t . '</div>';
    $head = '<table width="100%" cellpadding="0" cellspacing="0"><tr><td class="cs" valign="middle"><table cellpadding="0" cellspacing="0"><tr><td width="60" valign="middle" style="padding-right:12px">' . ct_logo($M, 48, $M['BK'], $M['BCt']) . '</td><td valign="middle"><div style="font-size:16px;font-weight:bold">' . ct_nom($M) . '</div><div style="font-size:13px;color:#5b6876">Cumplido de entrega</div></td></tr></table></td>'
        . '<td class="cs" width="44%" align="right" valign="middle" style="padding-top:6px">' . ct_barras($M, 40, false) . '</td></tr></table>';
    $head .= '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:separate;background:#e3f3ea;border-radius:12px;margin-top:14px"><tr><td width="58" valign="middle" style="padding:14px 0 14px 16px"><table cellpadding="0" cellspacing="0" style="border-collapse:separate"><tr><td width="44" height="44" align="center" valign="middle" style="width:44px;height:44px;padding:0;vertical-align:middle;border-radius:22px;background:#1f7a4d;color:#ffffff;text-align:center;font-size:24px;line-height:1;font-weight:bold">&#10003;</td></tr></table></td>'
        . '<td valign="middle" style="padding:14px 16px 14px 12px"><div style="font-size:22px;font-weight:bold;color:#1f6b3a">Carga entregada</div><div style="font-size:14px;color:#1f6b3a">' . crep_e($M['fecha']) . '</div></td></tr></table>';
    $head .= '<div style="padding-top:14px">' . ct_ruta($M, 28, '#16202b', '#16202b') . '</div><div style="font-size:13px;color:#5b6876;padding-top:4px">' . crep_e($M['rutaTxt']) . '</div>';
    $k = $M['kpis']; $kc = '';
    foreach ($k as $x) $kc .= '<td class="k2" width="' . (int) (100 / max(1, count($k))) . '%" valign="top" style="padding:4px"><div style="background:#f3f5f8;border-radius:10px;padding:10px 12px"><div style="font-size:11px;color:#5b6876">' . crep_e($x[0]) . '</div><div style="font-size:15px;font-weight:bold;color:#16202b">' . crep_e($x[1]) . '</div></div></td>';
    $head .= '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;table-layout:fixed;margin-top:12px"><tr>' . $kc . '</tr></table>';
    $c = ct_card($head, 'border-top:5px solid #1f7a4d', '20px 22px') . ($M['reenvio'] !== '' ? ct_fila(ct_bloque_color('#e2edf9', '#1d5fa8', '<div style="font-size:13px;font-weight:bold;letter-spacing:.5px;color:#1d5fa8">REENVÍO · ' . crep_e($M['reenvio']) . '</div>')) : '');
    $mapa = ct_mapa($M); $mapa = $mapa !== '' ? $lab('RUTA PLANIFICADA Y RECORRIDO REAL') . $mapa : '';
    $prec = ''; foreach ($M['kpis'] as $x) if ($x[0] === 'Precintos') $prec = $x[1];
    $ent = ct_ubic($M, 'LUGAR DE ENTREGA') . $lab('RECIBIÓ', 14) . '<div style="font-size:16px;font-weight:bold;color:#16202b">' . crep_e($M['recibe'] ?: '—') . '</div>'
        . '<div style="font-size:13px;color:#5b6876;padding-top:2px">' . crep_e(implode(' · ', array_filter([$M['recibeDoc'], $prec ? (stripos($prec, 'sin') === 0 ? mb_strtolower($prec) : 'precintos ' . mb_strtolower($prec)) : '' /* 1.9.84: antes «precintos sin precintos» */]))) . '</div>';
    $c .= ct_card(ct_equipo_cum($M)) . ct_t2($mapa, $ent);
    $cel = [];
    if ($M['firma'] !== '') $cel[] = '<div style="font-size:11px;color:#5b6876;padding-bottom:4px">Firma</div><img src="' . crep_e($M['firma']) . '" width="520" alt="Firma de quien recibe" style="display:block;width:100%;box-sizing:border-box;max-width:100%;box-sizing:border-box;height:auto;border:1px dashed #c4ccd6;border-radius:10px;background:#ffffff">';
    if ($M['foto'] !== '') $cel[] = '<div style="font-size:11px;color:#5b6876;padding-bottom:4px">Foto de la entrega</div><img src="' . crep_e($M['foto']) . '" width="200" alt="Foto de la entrega" style="display:block;width:100%;max-width:100%;height:auto;border-radius:10px">';
    if ($M['pdfCum'] !== '') $cel[] = '<a href="' . crep_e($M['pdfCum']) . '" style="display:block;text-align:center;background:#16202b;color:#ffffff;text-decoration:none;font-weight:bold;font-size:15px;padding:22px 12px;border-radius:10px;margin-top:' . ($cel ? '18' : '0') . 'px"><span style="font-size:22px">&#8595;</span><br>Descargar cumplido (PDF)</a>';
    if ($cel) { $w = (int) (100 / count($cel)); $c .= ct_card('<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;table-layout:fixed"><tr>' . implode('', array_map(fn($x) => '<td class="cs" width="' . $w . '%" valign="top" style="padding:4px">' . $x . '</td>', $cel)) . '</tr></table>', '', '14px 18px'); }
    $c .= ct_card(ct_fotos($M));
    $nv = ''; foreach (array_slice(array_values(array_filter($M['hist'], fn($h) => in_array($h['tag'], ['prec', 'crit'], true))), 0, 6) as $h) { $fg = CREP_NIV_COL[$h['tag']][1];
        $nv .= '<tr><td width="4" style="width:4px;background:' . $fg . ';border-radius:2px;font-size:0">&nbsp;</td><td style="padding:8px 0 8px 10px;border-top:1px solid #e6eaef"><div style="font-size:14px;font-weight:bold;color:#16202b">' . crep_e($h['ubic'] ?: '—') . '</div><div style="font-size:12px;font-weight:bold;color:' . $fg . '">' . crep_e($h['nov'] . ' · ' . $h['dia'] . ' ' . $h['hora']) . '</div></td></tr>'; }
    $nov = $lab('NOVEDADES DEL VIAJE') . ct_resumen($M) . ($nv !== '' ? '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin-top:8px">' . $nv . '</table>' : '');
    $der = ct_paradas($M);
    $c .= ct_t2($nov, $der);
    $c .= ct_card(ct_pie_A($M), 'background:' . $M['BK'], '20px 22px');
    return str_replace('@media only screen and (max-width:620px){', '@media only screen and (max-width:620px){.k2{display:inline-block!important;width:50%!important;box-sizing:border-box}.t2{padding:0 0 12px!important}', ct_doc('#e4e8ee', 720, $c));
}

/* ---------- B · Línea de tiempo ---------- */
function crep_tpl_B($M) {
    $fin = $M['tipo'] === 'fin'; $BK = $M['BK']; $I = $M['BKI'];
    $h = '<tr><td class="pd" style="background:' . $BK . ';padding:20px 22px;border-radius:14px 14px 0 0"><table width="100%" cellpadding="0" cellspacing="0"><tr><td width="56" valign="middle" style="padding-right:12px">' . ($M['logo'] !== '' ? '<div style="display:inline-block;background:#ffffff;border-radius:8px;padding:5px 8px">' . ct_logo($M, 40, $M['BC'], $M['BCi']) . '</div>' : ct_logo($M, 44, $M['BC'], $M['BCi'])) . '</td><td valign="middle"><div style="font-size:16px;font-weight:bold;color:' . $I . '">' . ct_nom($M) . '</div><div style="font-size:12px;color:' . crep_ajusta('#c4ccd6', $BK, 4.5) . '">' . crep_e($M['fecha']) . '</div></td></tr></table>'
        . '<div style="padding-top:14px">' . ct_barras($M, 38, false) . '</div>'
        . '<div style="padding-top:12px">' . ct_ruta($M, 30, $I, $M['BCt']) . '</div><div style="font-size:13px;color:' . crep_ajusta('#c4ccd6', $BK, 4.5) . ';padding-top:4px">' . crep_e(implode(' · ', array_filter([$M['rutaTxt'], $M['placa']]))) . '</div></td></tr>';
    [$bg, $fg, $lab] = CREP_NIV_COL[$fin ? 'fin' : ($M['tipo'] === 'ini' ? 'ini' : $M['nivel'])];
    $ok = !$fin && $M['tipo'] !== 'ini' && $M['nivel'] === 'ok';
    $ban = $fin ? 'CARGA ENTREGADA' : ($M['tipo'] === 'ini' ? 'INICIO DEL SERVICIO' : ($ok ? 'REPORTE EN RUTA' : 'NOVEDAD ' . mb_strtoupper($lab)));
    $h .= '<tr><td class="pd" style="background:' . $fg . ';padding:14px 22px;color:#ffffff"><table cellpadding="0" cellspacing="0"><tr><td width="40" valign="middle" style="padding-right:12px"><table cellpadding="0" cellspacing="0" style="border-collapse:separate"><tr><td width="26" height="26" align="center" valign="middle" style="width:26px;height:26px;padding:0;vertical-align:middle;border:2px solid #ffffff;border-radius:15px;text-align:center;font-weight:bold;font-size:15px;line-height:1;color:#ffffff">' . ($fin || $ok ? '&#10003;' : ($M['tipo'] === 'ini' ? '&#8594;' : '!')) . '</td></tr></table></td><td valign="middle" style="color:#ffffff"><div style="font-size:12px;font-weight:bold;letter-spacing:1.2px">' . $ban . '</div><div style="font-size:19px;font-weight:bold;padding-top:2px">' . crep_e($fin ? $M['fecha'] : ($M['novTipo'] ?: 'Sin novedad')) . '</div></td></tr></table></td></tr>';
    $cuerpo = ct_reenvio($M) . ($fin ? ct_ubic($M, 'LUGAR DE ENTREGA') : preg_replace('#^<div[^>]*>DÓNDE ESTÁ</div>#u', '', ct_ubic($M, 'DÓNDE ESTÁ'))) . ($M['novDet'] !== '' && !$fin ? '<div style="font-size:15px;line-height:1.45;padding-top:10px">' . crep_e($M['novDet']) . '</div>' : '')
        . ($fin ? '<div style="padding-top:14px">' . ct_datos($M['kpis']) . '</div><div style="padding-top:14px">' . ct_entrega($M) . '</div>' : '')
        . ($fin && ct_equipo_cum($M) !== '' ? '<div style="padding-top:16px">' . ct_equipo_cum($M) . '</div>' : '') . (ct_mapa($M) !== '' ? '<div style="padding-top:14px">' . ct_mapa($M) . '</div>' : '') . (ct_fotos($M) !== '' ? '<div style="padding-top:10px">' . ct_fotos($M) . '</div>' : '');
    $h .= '<tr><td class="pd" style="background:#ffffff;padding:20px 22px">' . $cuerpo . '</td></tr>';
    /* línea de tiempo del viaje (el reporte actual arriba) */
    $tl = ''; $L = array_merge([['hora' => crep_fhora($M['t']), 'dia' => crep_fdia($M['t']), 'ubic' => $M['ubic'], 'nov' => $M['novTipo'] ?: ($fin ? 'Entregado' : 'Sin novedad'), 'tag' => $M['tagAct'], 'fuente' => $M['fuente'], 'mapa' => $M['mapLink']]], array_slice($M['hist'], 0, 11));
    $ix = 0; foreach ($L as $x) { [$bg2, $fg2] = CREP_NIV_COL[$x['tag']];
        $tl .= '<tr><td width="22" valign="top" align="center" style="width:22px;padding-top:4px"><div style="width:12px;height:12px;border-radius:6px;background:' . $fg2 . ';font-size:0;margin:0 auto">&nbsp;</div>' . (++$ix < count($L) ? '<div style="width:2px;height:58px;background:#dfe4ea;margin:4px auto 0;font-size:0">&nbsp;</div>' : '') . '</td>'
            . '<td valign="top" style="padding:0 0 16px 10px"><div style="font-size:12px;color:#5b6876">' . crep_e($x['dia'] . ' · ' . $x['hora']) . '</div><div style="font-size:16px;font-weight:bold;color:#16202b;padding-top:2px">' . crep_e($x['ubic'] ?: '—') . '</div><div style="padding-top:4px">' . ct_chip($x['tag'], $x['nov']) . ($x['mapa'] !== '' ? ' &nbsp;<a href="' . crep_e($x['mapa']) . '" style="font-size:12px;color:#1d5fa8">Mapa</a>' : '') . '</div></td></tr>'; }
    $h .= '<tr><td class="pd" style="background:#ffffff;padding:4px 22px 8px"><div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:#5b6876;padding-bottom:10px">EL VIAJE</div><table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse">' . $tl . '</table></td></tr>';
    if ($fin) $h .= '<tr><td class="pd" style="background:#ffffff;padding:4px 22px 12px">' . ct_resumen($M) . '</td></tr>';
    $h .= $M['seg'] !== '' && !$fin ? '<tr><td class="pd" style="background:#ffffff;padding:4px 22px 14px">' . ct_boton($M, $M['BC'], $M['BCi']) . '</td></tr>' : '';
    $eq = $fin ? '' : ct_equipo($M, 'circ'); $pa = ct_paradas($M);
    if ($eq . $pa !== '') $h .= '<tr><td class="pd" style="background:#ffffff;padding:6px 22px 16px;border-top:2px solid #16202b">' . $eq . ($pa !== '' ? '<div style="padding-top:12px">' . $pa . '</div>' : '') . '<div style="font-size:13px;color:#5b6876;padding-top:8px">' . implode(' · ', array_map(fn($d) => crep_e($d[0]) . ' <b style="color:#16202b">' . crep_e($d[1]) . '</b>', $M['datos'])) . '</div></td></tr>';
    $h .= '<tr><td class="pd" style="background:' . $BK . ';padding:20px 22px;border-radius:0 0 14px 14px">' . ct_pie_B($M) . '</td></tr>';
    return ct_doc('#e4e8ee', 680, $h);
}

/* ---------- C · Ejecutivo ---------- */
function crep_tpl_C($M) {
    $fin = $M['tipo'] === 'fin'; $tag = $fin ? 'fin' : ($M['tipo'] === 'ini' ? 'ini' : $M['nivel']); [$bg, $fg, $lab] = CREP_NIV_COL[$tag];
    $tit = $fin ? 'Carga entregada' : ($M['tipo'] === 'ini' ? 'Inicio del servicio' : ($M['novTipo'] ?: 'Sin novedad'));
    $h = '<tr><td style="padding:0 4px 12px"><table width="100%" cellpadding="0" cellspacing="0"><tr><td width="52" valign="middle" style="padding-right:10px">' . ct_logo($M, 42, '#16202b', '#ffffff', true) . '</td><td valign="middle"><div style="font-size:17px;font-weight:bold">' . ct_nom($M) . '</div><div style="font-size:12px;color:#5b6876">' . ($fin ? 'Cumplido de entrega' : ($M['tipo'] === 'ini' ? 'Inicio del servicio' : 'Reporte de novedad')) . '</div></td></tr></table></td></tr>';
    $dk = array_column($M['datos'], 1, 0); $cel = array_values(array_filter([['HORA', $M['fecha']], ['RUTA', $M['oCorta'] . ' → ' . $M['dCorta']], $fin ? ['CLIENTE', (string) ($dk['Cliente'] ?? '')] : ['CAMIÓN', (string) ($M['placa'] ?: ($dk['Camión'] ?? ''))], $fin ? ['CAMIÓN', (string) ($M['placa'] ?: ($dk['Camión'] ?? ''))] : null, !$fin && isset($dk['Llegada estimada']) ? ['LLEGADA ESTIMADA', $dk['Llegada estimada']] : (!$fin ? ['PRECINTOS', (string) ($dk['Precintos'] ?? '')] : null)], fn($d) => $d && $d[1] !== ''));
    $tc = ''; foreach (array_chunk($cel, 2) as $par) { $tc .= '<tr>'; foreach ($par as $d) $tc .= '<td width="50%" valign="top" style="padding:11px 18px;border-top:1px solid #ece8de"><div style="font-size:11px;font-weight:bold;letter-spacing:1px;color:#5b6876">' . crep_e($d[0]) . '</div><div style="font-size:15px;font-weight:bold;color:#16202b">' . crep_e($d[1]) . '</div></td>'; $tc .= '</tr>'; }
    $caja = '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:separate;background:#ffffff;border:1px solid #e4e0d6;border-radius:12px">'
        . '<tr><td style="background:' . $bg . ';padding:14px 18px;border-radius:12px 12px 0 0"><table cellpadding="0" cellspacing="0"><tr><td width="34" valign="middle" style="padding-right:10px;font-size:22px;font-weight:bold;color:' . $fg . '">' . ($fin ? '&#10003;' : ($tag === 'ini' ? '&#8594;' : ($tag === 'ok' ? '&#9679;' : '&#9888;'))) . '</td><td valign="middle"><div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:' . $fg . '">' . mb_strtoupper($lab) . '</div><div style="font-size:18px;font-weight:bold;color:' . $fg . '">' . crep_e($tit) . '</div></td></tr></table></td></tr>'
        . '<tr><td style="padding:16px 18px">' . ct_reenvio($M) . ct_ubic($M, $fin ? 'LUGAR DE ENTREGA' : 'DÓNDE') . '</td></tr>'
        . '<tr><td><table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse">' . $tc . '</table></td></tr>'
        . ($M['novDet'] !== '' && !$fin ? '<tr><td style="padding:12px 18px;border-top:1px solid #ece8de"><div style="font-size:11px;font-weight:bold;letter-spacing:1px;color:#5b6876">COMENTARIO DE LA SALA</div><div style="font-size:15px;line-height:1.45;padding-top:4px">' . crep_e($M['novDet']) . '</div></td></tr>' : '')
        . ($fin ? '<tr><td style="padding:12px 18px;border-top:1px solid #ece8de">' . ct_entrega($M) . '<div style="padding-top:12px">' . ct_datos($M['kpis'], '#f6f4ef', false) . '</div></td></tr>' : '')
        . '<tr><td style="padding:6px 18px 16px">' . str_replace('letter-spacing:2px;color:#16202b">', 'letter-spacing:2px;color:#16202b">GUÍA ', ct_barras($M, 40, false)) . '</td></tr></table>';
    $h .= '<tr><td style="padding:0 0 12px">' . $caja . '</td></tr>';
    $sec = fn($x) => $x === '' ? '' : '<tr><td style="padding:0 0 12px"><table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:separate;background:#ffffff;border:1px solid #e4e0d6;border-radius:12px"><tr><td class="pd" style="padding:14px 18px">' . $x . '</td></tr></table></td></tr>';
    $mC = ct_mapa($M); if ($mC !== '') $mC = preg_replace('#<div style="font-size:12px;color:\#5b6876;padding:8px 4px 0">.*</div>$#s', '<div style="font-size:12px;color:#5b6876;padding:8px 4px 0">Ruta planificada (línea punteada azul) y recorrido real (línea verde)' . ($M['kmReal'] ? ': ' . $M['kmReal'] . ' km recorridos' : '') . '.' . ($M['mapLink'] === '' && !$fin ? ' Este reporte no trae GPS, así que no se marca en el mapa.' : '') . '</div>', $mC);
    $h .= ($fin ? $sec(ct_equipo_cum($M)) : '') . $sec($mC) . ($M['seg'] !== '' && !$fin ? '<tr><td style="padding:0 0 12px">' . ct_boton($M, '#16202b', '#ffffff') . '</td></tr>' : '') . $sec(ct_fotos($M));
    if ($fin) $h .= $sec('<div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:#5b6876;padding-bottom:8px">NOVEDADES DEL VIAJE</div>' . ct_resumen($M));
    $h .= ($fin ? '' : $sec(ct_equipo($M, 'borde'))) . $sec(ct_paradas($M));
    if ($M['hist']) { $o = ''; foreach (array_slice($M['hist'], 0, 12) as $x) { $fg2 = CREP_NIV_COL[$x['tag']][1];
            $o .= '<tr><td width="4" style="width:4px;background:' . $fg2 . ';font-size:0">&nbsp;</td><td style="padding:9px 10px;border-top:1px solid #e4e0d6"><div style="font-size:14px;font-weight:bold">' . crep_e($x['ubic'] ?: '—') . ($x['mapa'] !== '' ? ' · <a href="' . crep_e($x['mapa']) . '" style="color:#1d5fa8;font-weight:normal">Mapa</a>' : '') . '</div><div style="font-size:12px;font-weight:bold;color:' . $fg2 . '">' . crep_e($x['nov']) . '</div></td><td align="right" style="padding:9px 0;border-top:1px solid #e4e0d6;font-size:12px;color:#5b6876;white-space:nowrap">' . crep_e($x['dia'] . ' ' . $x['hora']) . '</td></tr>'; }
        $h .= '<tr><td style="padding:0 4px 12px"><div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:#5b6876;padding-bottom:6px">ANTES</div><table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse">' . $o . '</table></td></tr>'; }
    $h .= '<tr><td style="padding:14px 4px 4px;border-top:2px solid #16202b">' . ct_pie_texto($M) . '</td></tr>';
    return ct_doc('#f6f4ef', 680, $h);
}
/* ---------- D · Tarjetas (1.9.77): franja grande con el color de la gravedad, indicadores en bloques y tarjetas redondeadas ---------- */
function crep_tpl_D($M) {
    $fin = $M['tipo'] === 'fin'; $ini = $M['tipo'] === 'ini'; $tag = $fin ? 'fin' : ($ini ? 'ini' : $M['nivel']); [$bg, $fg, $lab] = CREP_NIV_COL[$tag];
    $ok = !$fin && !$ini && $M['nivel'] === 'ok';
    $etq = $fin ? 'CARGA ENTREGADA' : ($ini ? 'INICIO DEL SERVICIO' : ($ok ? 'REPORTE EN RUTA' : 'NOVEDAD ' . mb_strtoupper($lab)));
    $tit = $fin ? 'Carga entregada' : ($ini ? 'Su carga salió de ' . $M['oCorta'] : ($M['novTipo'] ?: 'Sin novedad'));
    $card = fn($h, $pad = '18px 20px', $extra = '') => $h === '' ? '' : '<tr><td style="padding:0 0 12px"><table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:separate;background:#ffffff;border-radius:18px;box-shadow:0 1px 3px rgba(16,24,40,.08);' . $extra . '"><tr><td class="pd" style="padding:' . $pad . '">' . $h . '</td></tr></table></td></tr>';
    $lbl = fn($t) => '<div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:#5b6876;padding-bottom:8px">' . $t . '</div>';
    $c = '<tr><td style="padding:0 4px 12px"><table width="100%" cellpadding="0" cellspacing="0"><tr><td width="52" valign="middle" style="padding-right:10px">' . ct_logo($M, 42, $M['BK'], $M['BCt']) . '</td><td valign="middle"><div style="font-size:16px;font-weight:bold">' . ct_nom($M) . '</div><div style="font-size:12px;color:#5b6876">' . crep_e($M['fechaDia'] . ' · ' . $M['fechaHora']) . '</div></td></tr></table></td></tr>';
    $c .= $card('<div style="font-size:12px;font-weight:bold;letter-spacing:1.4px;color:#ffffff;opacity:.9">' . $etq . '</div><div class="big" style="font-size:26px;font-weight:bold;line-height:1.2;color:#ffffff;padding-top:4px">' . crep_e($tit) . '</div>'
        . '<div style="font-size:15px;color:#ffffff;padding-top:8px">' . crep_e($M['ubic'] ?: '—') . '</div>' . ($M['novDet'] !== '' && !$fin ? '<div style="font-size:14px;color:#ffffff;opacity:.92;padding-top:6px;line-height:1.45">' . crep_e($M['novDet']) . '</div>' : ''), '22px 22px', 'background:' . $fg . ';background-image:linear-gradient(' . $fg . ',' . $fg . ')');
    $k = $fin ? $M['kpis'] : array_values(array_filter([['Hora del reporte', $M['fechaDia'] . ' · ' . $M['fechaHora']], isset($M['avance']) && $M['avance'] !== null ? ['Avance', $M['avance'] . ' %'] : null, ($M['etaTxt'] ?? '') !== '' ? ['Llegada estimada', $M['etaTxt']] : null, ['Camión', $M['placa']]], fn($x) => $x && $x[1] !== ''));
    $kc = ''; foreach (array_chunk($k, 2) as $par) { $kc .= '<tr>'; foreach ($par as $x) $kc .= '<td width="50%" valign="top" style="padding:4px"><div style="background:' . $bg . ';border-radius:14px;padding:12px 14px"><div style="font-size:11px;color:' . $fg . ';font-weight:bold;letter-spacing:.5px">' . crep_e(mb_strtoupper($x[0])) . '</div><div style="font-size:16px;font-weight:bold;color:#16202b;padding-top:2px">' . crep_e($x[1]) . '</div></div></td>'; if (count($par) < 2) $kc .= '<td width="50%"></td>'; $kc .= '</tr>'; }
    $c .= $card('<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;table-layout:fixed">' . $kc . '</table>', '12px');
    $c .= $card('<table width="100%" cellpadding="0" cellspacing="0"><tr><td class="cs" valign="middle">' . ct_ruta($M, 26, '#16202b', $M['BC']) . '<div style="font-size:13px;color:#5b6876;padding-top:4px">' . crep_e(implode(' · ', array_filter([$M['rutaTxt'], $M['kmTxt'] ?? '']))) . '</div><div style="font-size:13px;color:#5b6876;padding-top:4px">' . crep_e($M['fuente']) . ($M['mapLink'] !== '' ? ' · <a href="' . crep_e($M['mapLink']) . '" style="color:#1d5fa8;font-weight:bold">Ver en el mapa</a>' : '') . '</div></td><td class="cs" align="right" valign="middle" style="padding-top:8px">' . ct_barras($M, 36, false) . '</td></tr></table>');
    if ($fin) { $c .= $card(ct_equipo_cum($M)); $c .= $card(ct_entrega($M)); }
    $c .= $card(ct_mapa($M), '12px');
    $c .= $M['seg'] !== '' && !$fin ? '<tr><td style="padding:0 0 12px">' . ct_boton($M, $M['BC'], $M['BCi']) . '</td></tr>' : '';
    $c .= $card(ct_fotos($M));
    if ($fin) $c .= $card($lbl('NOVEDADES DEL VIAJE') . ct_resumen($M));
    else $c .= $card(ct_equipo($M, 'circ'));
    $c .= $card(ct_paradas($M)) . $card(ct_hist_tabla($M));
    $c .= $card(ct_pie_A($M), '20px 22px', 'background:' . $M['BK']);
    return str_replace('@media only screen and (max-width:620px){', '@media only screen and (max-width:620px){.hd,.pq{display:none!important}.cb{padding-top:2px!important;border-top:0!important}', ct_doc('#eef1f5', 640, $c));
}

/* ---------- E · Minimalista (1.9.77): tipo carta, sin recuadros, líneas finas; se lee bien también en el modo oscuro de los correos ---------- */
function crep_tpl_E($M) {
    $fin = $M['tipo'] === 'fin'; $ini = $M['tipo'] === 'ini'; $tag = $fin ? 'fin' : ($ini ? 'ini' : $M['nivel']); [$bg, $fg, $lab] = CREP_NIV_COL[$tag];
    $tit = $fin ? 'Carga entregada' : ($ini ? 'Inicio del servicio' : ($M['novTipo'] ?: 'Sin novedad'));
    $hr = '<tr><td style="padding:14px 0"><div style="border-top:1px solid #dfe4ea;font-size:0;line-height:0">&nbsp;</div></td></tr>';
    $sec = fn($t, $h) => $h === '' ? '' : '<tr><td style="padding:0"><div style="font-size:11px;font-weight:bold;letter-spacing:1.4px;color:#8a96a3;padding-bottom:8px">' . $t . '</div>' . $h . '</td></tr>' . $hr;
    $c = '<tr><td style="padding:0 0 18px"><table width="100%" cellpadding="0" cellspacing="0"><tr><td valign="middle" style="font-size:14px;font-weight:bold;color:#16202b">' . ($M['logo'] !== '' ? ct_logo($M, 34, '#16202b', '#ffffff') : crep_e($M['empresa'])) . '</td><td align="right" valign="middle" style="font-size:12px;color:#8a96a3">' . crep_e($M['fecha']) . '</td></tr></table></td></tr>';
    $c .= '<tr><td style="padding:0"><div style="font-size:12px;font-weight:bold;letter-spacing:1.4px;color:' . $fg . '">&#9679; ' . crep_e(mb_strtoupper($fin ? 'Entregado' : ($ini ? 'Inicio' : $lab))) . '</div><div class="big" style="font-size:28px;font-weight:bold;line-height:1.2;color:#16202b;padding-top:6px">' . crep_e($tit) . '</div>'
        . '<div style="font-size:16px;color:#16202b;padding-top:10px">' . crep_e($M['ubic'] ?: '—') . '</div><div style="font-size:13px;color:#5b6876;padding-top:4px">' . crep_e($M['fuente']) . ($M['mapLink'] !== '' ? ' · <a href="' . crep_e($M['mapLink']) . '" style="color:#1d5fa8">Ver en el mapa</a>' : '') . '</div>'
        . ($M['novDet'] !== '' && !$fin ? '<div style="font-size:15px;line-height:1.5;color:#16202b;padding-top:10px">' . crep_e($M['novDet']) . '</div>' : '') . '</td></tr>' . $hr;
    $kv = array_values(array_filter(array_merge([['Guía', $M['guia']], ['Ruta', $M['oCorta'] . ' → ' . $M['dCorta']]], $M['datos'], $fin ? $M['kpis'] : []), fn($x) => trim((string) $x[1]) !== ''));
    $o = ''; $vis = []; foreach ($kv as $x) { if (isset($vis[$x[0]])) continue; $vis[$x[0]] = 1; $o .= '<tr><td width="38%" valign="top" style="padding:6px 0;font-size:13px;color:#5b6876">' . crep_e($x[0]) . '</td><td valign="top" style="padding:6px 0;font-size:14px;font-weight:bold;color:#16202b">' . crep_e($x[1]) . '</td></tr>'; }
    $c .= $sec('DATOS DEL SERVICIO', '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse">' . $o . '</table>');
    if ($fin) { $c .= $sec('CHOFER Y CUSTODIOS', str_replace('CHOFER Y CUSTODIOS DEL SERVICIO', '', ct_equipo_cum($M))); $c .= $sec('ENTREGA', ct_entrega($M)); }
    if (ct_fotos($M) !== '') $c .= '<tr><td style="padding:0 0 14px">' . ct_fotos($M) . '</td></tr>'; // 1.9.82: fotos del reporte
    $c .= $sec('RUTA PLANIFICADA Y RECORRIDO REAL', ct_mapa($M));
    $c .= $M['seg'] !== '' && !$fin ? '<tr><td style="padding:0 0 14px"><a href="' . crep_e($M['seg']) . '" style="display:inline-block;color:#16202b;font-weight:bold;font-size:15px;text-decoration:underline">Seguir mi carga en vivo &rarr;</a></td></tr>' . $hr : '';
    if ($fin) $c .= $sec('NOVEDADES DEL VIAJE', ct_resumen($M)); else $c .= $sec('EQUIPO', str_replace('EQUIPO DEL SERVICIO', '', ct_equipo($M, 'borde')));
    $c .= $sec('PARADAS', str_replace('PARADAS PROGRAMADAS', '', ct_paradas($M)));
    if ($M['hist']) { $h = ''; foreach (array_slice($M['hist'], 0, 12) as $x) { $f2 = CREP_NIV_COL[$x['tag']][1]; $h .= '<tr><td width="110" valign="top" style="padding:5px 0;font-size:12px;color:#8a96a3;white-space:nowrap">' . crep_e($x['dia'] . ' ' . $x['hora']) . '</td><td valign="top" style="padding:5px 0;font-size:14px;color:#16202b">' . crep_e($x['ubic'] ?: '—') . ' <span style="color:' . $f2 . ';font-weight:bold;font-size:12px">· ' . crep_e($x['nov']) . '</span></td></tr>'; }
        $c .= $sec('REPORTES ANTERIORES', '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse">' . $h . '</table>'); }
    $c .= '<tr><td style="padding:0">' . ct_pie_texto($M) . '</td></tr>';
    return ct_doc('#ffffff', 600, '<tr><td style="padding:0 0 4px"><div style="height:3px;background:' . $M['BC'] . ';font-size:0;line-height:0">&nbsp;</div></td></tr><tr><td class="pd" style="padding:22px 20px"><table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse">' . $c . '</table></td></tr>');
}

function crep_tpl_html($tpl, $M) { if ($tpl === 'D') return crep_tpl_D($M); if ($tpl === 'E') return crep_tpl_E($M); return $tpl === 'B' ? crep_tpl_B($M) : ($tpl === 'C' ? crep_tpl_C($M) : crep_tpl_A($M)); }

/* 1.9.73: coordenadas de una ciudad «Nombre (Estado)» (paises.json o catálogo de la empresa), para la ruta planificada del link público */
function crep_ciudad_ll($c) {
    $c = (string) $c; if ($c === '') return null;
    static $P = null; if ($P === null) { $f = __DIR__ . '/paises.json'; $P = is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: []) : []; }
    foreach (($P[(string) (crep_marca()['pais'] ?? 'Venezuela')] ?? []) as $r) { $a = explode('|', $r); if (($a[0] . (($a[1] ?? '') !== '' ? ' (' . $a[1] . ')' : '')) === $c && is_numeric($a[2] ?? null)) return [(float) $a[2], (float) $a[3]]; }
    $cat = doc_get('catalogo/general') ?: []; foreach ((array) ($cat['ciudades'] ?? crep_cfg()['ciudades'] ?? []) as $x) if (is_array($x) && (($x['nombre'] ?? '') . (!empty($x['estado']) ? ' (' . $x['estado'] . ')' : '')) === $c) { $ll = crep_ll($x['coords'] ?? ''); if ($ll) return $ll; }
    return null;
}
function crep_ll($v) { $c = array_map('trim', explode(',', (string) $v)); return count($c) === 2 && is_numeric($c[0]) && is_numeric($c[1]) && ((float) $c[0] || (float) $c[1]) ? [(float) $c[0], (float) $c[1]] : null; }
/* ruta planificada aproximada: salida, paradas con coordenadas y destino (tramos rectos; la app dibuja la de calles en el correo) */
function crep_plan($s) {
    $o = crep_ll($s['origenCoords'] ?? '') ?: crep_ciudad_ll($s['origen'] ?? ''); $d = (!empty($s['destExacto']) ? crep_ll($s['destCoords'] ?? '') : null) ?: crep_ciudad_ll($s['destino'] ?? '');
    if (!$o || !$d) return [];
    $P = [$o]; foreach ((array) ($s['paradasP'] ?? []) as $p) { $ll = is_array($p) ? crep_ll($p['coords'] ?? '') : null; if ($ll) $P[] = $ll; } $P[] = $d;
    return $P;
}

/* 1.9.74: datos de la ruta igual que la app (durEsperada/estRuta): horas y km del catálogo de rutas; si no está, estimación por distancia
   entre ciudades (×1,3 por carretera, 50 km/h, +0,5 h). Llegada estimada = inicio de ruta + horas. Km recorridos sobre el recorrido real. */
function crep_dist_km($a, $b) { $r = M_PI / 180; $x = sin(($b[0] - $a[0]) * $r / 2) ** 2 + cos($a[0] * $r) * cos($b[0] * $r) * sin(($b[1] - $a[1]) * $r / 2) ** 2; return 2 * 6371 * asin(min(1, sqrt($x))); }
function crep_ruta_info($s) {
    $num = fn($v) => (float) str_replace(',', '.', (string) $v);
    $cat = doc_get('catalogo/general') ?: []; $R = (array) (($cat['rutas'] ?? null) ?: (crep_cfg()['rutas'] ?? []));
    foreach ($R as $x) if (is_array($x) && ($x['origen'] ?? '') === ($s['origen'] ?? '') && ($x['destino'] ?? '') === ($s['destino'] ?? '')) { $h = $num($x['horas'] ?? ''); $k = $num($x['km'] ?? ''); if ($h > 0 || $k > 0) return ['h' => $h > 0 ? $h : null, 'km' => $k > 0 ? round($k) : null]; }
    $a = crep_ll($s['origenCoords'] ?? '') ?: crep_ciudad_ll($s['origen'] ?? ''); $b = (!empty($s['destExacto']) ? crep_ll($s['destCoords'] ?? '') : null) ?: crep_ciudad_ll($s['destino'] ?? '');
    if (!$a || !$b) return ['h' => null, 'km' => null];
    $km = crep_dist_km($a, $b) * 1.3; return ['h' => round(($km / 50 + 0.5) * 10) / 10, 'km' => (int) round($km)];
}
/* 1.9.75: km que faltan (posición más reciente → destino, por carretera ≈ línea recta × 1,3) */
function crep_km_falta($s) {
    $d = (!empty($s['destExacto']) ? crep_ll($s['destCoords'] ?? '') : null) ?: crep_ciudad_ll($s['destino'] ?? ''); if (!$d) return null;
    $p = crep_ll($s['gpsVivo']['coords'] ?? '') ?: crep_ll($s['coords'] ?? ''); return $p ? crep_dist_km($p, $d) * 1.3 : null;
}
/* llegada estimada: con la posición actual, ahora + lo que falta a 50 km/h (nunca antes de lo planificado); sin posición, lo planificado
   (inicio + horas de la ruta) solo si todavía no pasó: no se muestra una hora vencida */
function crep_eta_ts($s) { $ini = strtotime((string) ($s['inicioRuta'] ?? '')); if (!$ini || !empty($s['entregadoEn'])) return null; $i = crep_ruta_info($s);
    $plan = $i['h'] ? (int) ($ini + $i['h'] * 3600) : null; $kf = crep_km_falta($s);
    if ($kf !== null) { $alt = (int) (time() + ($kf / 50 + 0.15) * 3600); return $plan ? max($plan, $alt) : $alt; }
    return $plan && $plan > time() ? $plan : null; }
function crep_avance($s) { if (!empty($s['entregadoEn'])) return 100; $ini = strtotime((string) ($s['inicioRuta'] ?? '')); if (!$ini) return null; $i = crep_ruta_info($s); $kf = crep_km_falta($s);
    if ($kf !== null && $i['km']) return max(1, min(99, (int) round((1 - $kf / $i['km']) * 100)));
    $eta = crep_eta_ts($s); return $eta && $eta > $ini ? max(1, min(99, (int) round((time() - $ini) * 100 / ($eta - $ini)))) : null; }
function crep_km_real($P) { $t = 0; for ($i = 1; $i < count($P); $i++) $t += crep_dist_km($P[$i - 1], $P[$i]); return $t > 0 ? (int) round($t) : null; }
/* personas del servicio con sus canales: teléfono (llamar y WhatsApp) y Telegram de su ficha; $contacto = false los quita */
function crep_personas_contacto($P, $contacto = true) {
    $o = []; foreach ($P as $x) { $p = $x['p']; $tel = trim((string) ($p['tel'] ?? '')); $tg = '';
        if ($x['id'] !== '') { $f = doc_get($x['col'] . '/' . $x['id']) ?: []; $tg = ltrim(trim((string) ($f['telegram'] ?? '')), '@'); }
        $ext = isset($p['armado']) || !empty($p['vehiculo']) || !empty($p['tipoVeh']) ? implode(' · ', array_filter([!empty($p['armado']) ? 'Armado' : (isset($p['armado']) ? 'No armado' : ''), (!empty($p['vehiculo']) || !empty($p['tipoVeh'])) ? ((($p['tipoVeh'] ?? '') === 'carro') ? 'Carro' : 'Moto') . (!empty($p['vehiculo']) ? ' ' . $p['vehiculo'] : '') : ''])) : '';
        $nom = (string) ($p['nombre'] ?? '');
        $o[] = ['rol' => (string) $x['rol'], 'nombre' => $nom, 'ini' => strtoupper(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', trim($nom)), 0, 2)))), 'doc' => trim((string) ($p['cedula'] ?? '')), 'ext' => $ext, 'extra' => implode(' · ', array_filter([$ext, $contacto && $tel === '' && $tg === '' ? 'sin teléfono registrado' : ''])), /* 1.9.83: sin el número: para eso están los botones */
            'tel' => $contacto ? preg_replace('/\D/', '', $tel) : '', 'tg' => $contacto ? $tg : '']; }
    return $o;
}
