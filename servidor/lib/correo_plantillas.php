<?php
/* 1.9.73: plantillas A (Compacto), B (Línea de tiempo) y C (Ejecutivo) del correo del reporte y del cumplido.
   El coordinador elige en Marca → Diseño de documentos (config/general · marca.docs = {nov, cum, pub, pdf}: 'clasico'|'A'|'B'|'C')
   y qué mostrar (marca.docsOpc = {rutas, equipo, tel, paradas}). crep_armar() arma el modelo $M y, si la plantilla no es la clásica,
   llama a crep_tpl_html(). Todo en tablas con estilos en línea (Gmail, Outlook, Apple Mail); en el celular las columnas se apilan. */

const CREP_TPLS = ['clasico', 'A', 'B', 'C'];
const CREP_NIV_COL = ['ok' => ['#e3f3ea', '#1f7a4d', 'Normal'], 'prec' => ['#fdf0d6', '#8a5a00', 'Precaución'], 'crit' => ['#fbe4e2', '#b3261e', 'Crítica'], 'ini' => ['#e5eefa', '#1d5fa8', 'Inicio'], 'fin' => ['#e3f3ea', '#1f7a4d', 'Entregado']];
const CREP_MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

/* plantilla elegida para un documento: nov (correo de novedad), cum (correo de cumplido), pub (link público), pdf */
function crep_doc_tpl($doc) { $d = (array) ((crep_marca()['docs'] ?? null) ?: []); $v = (string) ($d[$doc] ?? 'A'); return in_array($v, CREP_TPLS, true) ? $v : 'A'; }
function crep_doc_opc($k) { $d = (array) ((crep_marca()['docsOpc'] ?? null) ?: []); return ($d[$k] ?? true) !== false; }
function crep_fcorta($iso) { $t = strtotime((string) $iso); if (!$t) return ''; $d = new DateTime('@' . $t); $d->setTimezone(crep_tz()); return $d->format('j') . ' ' . CREP_MESES[(int) $d->format('n') - 1] . ' · ' . $d->format('g:i a'); }
function crep_fdia($iso) { $t = strtotime((string) $iso); if (!$t) return ''; $d = new DateTime('@' . $t); $d->setTimezone(crep_tz()); return $d->format('j') . ' ' . CREP_MESES[(int) $d->format('n') - 1]; }
function crep_fhora($iso) { return crep_fecha($iso, 'g:i a'); }
/* nivel visual de un reporte: inicio, entregado, crítica, precaución o normal */
function crep_tag($h) { return crep_es_fin($h) ? 'fin' : (crep_es_ini($h) ? 'ini' : crep_nivel($h)); }
/* de dónde viene la ubicación (1.9.72: el mapa solo con coordenadas adjuntas) */
function crep_fuente($r) {
    if (!empty($r['fuenteGps'])) return !empty($r['gpsQuien']) ? 'GPS de ' . $r['gpsQuien'] : 'GPS';
    if (!empty($r['coords'])) return 'Ubicación adjunta';
    return ($r['fuente'] ?? '') === 'escolta' ? 'Escrita por el custodio' : 'Escrita por la sala';
}

/* ---------- piezas comunes ---------- */
function ct_logo($M, $tam, $fondo, $tinta, $redondo = false) {
    if ($M['logo'] !== '') return '<img src="' . crep_e($M['logo']) . '" alt="' . crep_e($M['empresa']) . '" style="display:block;border:0;max-height:' . $tam . 'px;max-width:' . ($tam * 3) . 'px;height:auto;width:auto">';
    return '<div style="width:' . $tam . 'px;height:' . $tam . 'px;line-height:' . $tam . 'px;border-radius:' . ($redondo ? $tam / 2 : 10) . 'px;background:' . $fondo . ';color:' . $tinta . ';font-weight:bold;font-size:' . (int) ($tam * 0.36) . 'px;text-align:center">' . crep_e($M['ini2']) . '</div>';
}
function ct_barras($M, $alto, $caja = true) {
    if ($M['guia'] === '') return '';
    $b = '<table cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:0 auto"><tr><td style="background:#ffffff;padding:6px 8px 4px">' . crep_barras($M['guia'], $alto) . '</td></tr><tr><td style="background:#ffffff;text-align:center;padding:0 8px 6px;font:bold 12px Arial,Helvetica,sans-serif;letter-spacing:2px;color:#16202b">' . crep_e($M['guia']) . '</td></tr></table>';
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
    $ley = '<div style="font-size:12px;color:#5b6876;padding:8px 4px 0"><span style="display:inline-block;width:20px;border-top:3px dashed #1d5fa8;vertical-align:middle"></span>&nbsp;Ruta planificada &nbsp;&nbsp; <span style="display:inline-block;width:20px;border-top:5px solid #3f8a53;vertical-align:middle"></span>&nbsp;Recorrido real</div>';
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
function ct_datos($L, $fondo = '#f3f5f8') {
    $o = ''; foreach (array_chunk($L, 2) as $par) { $o .= '<tr>'; foreach ($par as $d) $o .= '<td class="cs" width="50%" valign="top" style="padding:4px"><div style="background:' . $fondo . ';border-radius:10px;padding:9px 12px"><div style="font-size:11px;color:#5b6876">' . crep_e($d[0]) . '</div><div style="font-size:15px;font-weight:bold;color:#16202b">' . crep_e($d[1]) . '</div></div></td>'; if (count($par) < 2) $o .= '<td class="cs" width="50%"></td>'; $o .= '</tr>'; }
    return '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;table-layout:fixed">' . $o . '</table>';
}
function ct_novedad($M) {
    if ($M['tipo'] !== '' || $M['nivel'] === 'ok' && $M['novTxt'] === '') return '';
    [$bg, $fg, $lab] = CREP_NIV_COL[$M['nivel']];
    return '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:separate;border-radius:12px;background:' . $bg . '"><tr><td style="padding:14px 18px;border-left:6px solid ' . $fg . ';border-radius:12px"><div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:' . $fg . '">NOVEDAD ' . mb_strtoupper($lab) . '</div><div style="font-size:19px;font-weight:bold;color:' . $fg . ';padding-top:2px">' . crep_e($M['novTipo'] ?: 'Sin novedad') . '</div>' . ($M['novDet'] !== '' ? '<div style="font-size:15px;color:#16202b;padding-top:4px;line-height:1.45">' . crep_e($M['novDet']) . '</div>' : '') . '</td></tr></table>';
}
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
function ct_equipo($M) { return crep_doc_opc('equipo') && $M['equipo'] !== '' ? '<div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:#5b6876;padding-bottom:6px">EQUIPO DEL SERVICIO</div>' . $M['equipo'] : ''; }
function ct_resumen($M) {
    $c = ['ok' => 0, 'prec' => 0, 'crit' => 0]; foreach ($M['histTodo'] as $h) { $n = crep_nivel($h['r']); $c[$n]++; }
    $o = ''; foreach ([['ok', 'Normales'], ['prec', 'Precaución'], ['crit', 'Críticas']] as [$k, $t]) { [$bg, $fg] = CREP_NIV_COL[$k]; $o .= '<td width="33%" style="padding:3px"><div style="background:' . $bg . ';border-radius:10px;padding:9px 10px"><div style="font-size:20px;font-weight:bold;color:' . $fg . '">' . $c[$k] . '</div><div style="font-size:12px;font-weight:bold;color:' . $fg . '">' . $t . '</div></div></td>'; }
    return '<table width="100%" cellpadding="0" cellspacing="0" style="table-layout:fixed;border-collapse:collapse"><tr>' . $o . '</tr></table>';
}
function ct_entrega($M) {
    if ($M['tipo'] !== 'fin') return '';
    $o = '<div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:#5b6876">RECIBIÓ</div><div style="font-size:17px;font-weight:bold;color:#16202b;padding-top:4px">' . crep_e($M['recibe'] ?: '—') . '</div>' . ($M['recibeDoc'] !== '' ? '<div style="font-size:13px;color:#5b6876">' . crep_e($M['recibeDoc']) . '</div>' : '');
    $img = []; if ($M['firma'] !== '') $img[] = '<td class="cs" width="50%" valign="top" style="padding:4px"><div style="font-size:11px;color:#5b6876;padding-bottom:4px">Firma</div><img src="' . crep_e($M['firma']) . '" width="280" alt="Firma de quien recibe" style="display:block;width:100%;max-width:280px;height:auto;border:1px solid #e3e8ed;border-radius:8px;background:#ffffff"></td>';
    if ($M['foto'] !== '') $img[] = '<td class="cs" width="50%" valign="top" style="padding:4px"><div style="font-size:11px;color:#5b6876;padding-bottom:4px">Foto de la entrega</div><img src="' . crep_e($M['foto']) . '" width="280" alt="Foto de la entrega" style="display:block;width:100%;max-width:280px;height:auto;border-radius:8px"></td>';
    return $o . ($img ? '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin-top:8px"><tr>' . implode('', $img) . '</tr></table>' : '');
}
function ct_pie($M, $fondo, $tinta) {
    $Lk = crep_ajusta('#9fb0c2', $fondo, 3.5);
    return '<div style="font-size:15px;font-weight:bold;color:' . $tinta . '">' . crep_e(($M['razon'] ?: $M['empresa'])) . '</div>' . crep_pie_contacto($M['BM'], $tinta, crep_ajusta('#c9d6e4', $fondo, 4.5))
        . '<div style="border-top:1px solid ' . crep_ajusta('#2b3746', $fondo, 1.3) . ';margin-top:10px;padding-top:10px;font-size:11px;color:' . $Lk . '">' . ($M['conf'] !== '' ? crep_e($M['conf']) . '<br>' : '') . 'Recibe este correo porque es destinatario de la guía ' . crep_e($M['guia']) . '. <a href="' . crep_e($M['baja']) . '" style="color:' . $Lk . ';text-decoration:underline">Darse de baja de estos correos</a></div>';
}
function ct_reenvio($M) { return $M['reenvio'] !== '' ? '<div style="background:#e2edf9;color:#1d5fa8;padding:8px 14px;border-radius:8px;font-weight:bold;font-size:13px">REENVÍO · ' . crep_e($M['reenvio']) . '</div>' : ''; }
function ct_fotos($M) { return $M['nAdj'] ? '<div style="font-size:14px;color:#16202b">📎 ' . $M['nAdj'] . ' foto' . ($M['nAdj'] > 1 ? 's adjuntas' : ' adjunta') . ' a este correo</div>' : ''; }

/* envoltorio: estilos para el celular (Gmail y Apple Mail respetan @media) */
function ct_doc($fondo, $ancho, $cuerpo) {
    return '<style>@media only screen and (max-width:620px){.cs{display:block!important;width:100%!important;box-sizing:border-box}.pd{padding-left:14px!important;padding-right:14px!important}.big{font-size:26px!important}}</style>'
        . '<div style="background:' . $fondo . ';padding:16px 6px;font-family:Arial,Helvetica,sans-serif;color:#16202b;width:100%;box-sizing:border-box;overflow-wrap:anywhere;word-break:break-word">'
        . '<table width="100%" cellpadding="0" cellspacing="0" style="width:100%;max-width:' . $ancho . 'px;margin:0 auto;border-collapse:collapse">' . $cuerpo . '</table></div>';
}
/* una tarjeta blanca (fila de la tabla principal) */
function ct_card($html, $estilo = '', $pad = '18px 20px') { return $html === '' ? '' : '<tr><td style="padding:0 0 12px"><table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:separate;background:#ffffff;border-radius:14px;' . $estilo . '"><tr><td class="pd" style="padding:' . $pad . '">' . $html . '</td></tr></table></td></tr>'; }

/* ---------- A · Compacto ---------- */
function crep_tpl_A($M) {
    $ac = $M['BC']; $fin = $M['tipo'] === 'fin'; $acc = $fin ? '#1f7a4d' : $ac;
    $tit = $fin ? 'Carga entregada' : ($M['tipo'] === 'ini' ? 'Su carga inició el recorrido' : ($M['novTipo'] ?: 'Reporte de ubicación'));
    $head = '<table width="100%" cellpadding="0" cellspacing="0"><tr><td width="56" valign="middle" style="padding-right:12px">' . ct_logo($M, 46, $M['BK'], $M['BCt']) . '</td><td valign="middle"><div style="font-size:16px;font-weight:bold">' . crep_e($M['empresa']) . '</div><div style="font-size:12px;color:#5b6876">' . crep_e($M['fecha']) . '</div></td></tr></table>'
        . '<div style="padding-top:14px">' . ($M['tipo'] === '' ? ct_chip($M['nivel'], CREP_NIV_COL[$M['nivel']][2]) : ct_chip($M['tipo'])) . '</div>'
        . '<div class="big" style="font-size:22px;font-weight:bold;line-height:1.25;padding-top:8px">' . crep_e($tit) . '</div>'
        . '<div style="padding-top:12px">' . ct_barras($M, 40) . '</div>'
        . '<div style="padding-top:12px">' . ct_ruta($M, 30, '#16202b', '#16202b') . '</div><div style="font-size:13px;color:#5b6876;padding-top:4px">' . crep_e($M['rutaTxt']) . '</div>'
        . '<div style="padding-top:12px">' . ct_pasos($M) . '</div>';
    $c = ct_card($head, 'border-top:5px solid ' . $acc) . ($M['reenvio'] !== '' ? ct_card(ct_reenvio($M), '', '10px 12px') : '');
    if ($M['crit']) $c .= ct_card('<div style="font-size:15px;font-weight:bold;color:#ffffff">⚠ ALERTA · NOVEDAD CRÍTICA · requiere atención</div>', 'background:#b3261e', '12px 18px');
    $c .= ct_card(ct_novedad($M), '', '0');
    if ($fin) $c .= ct_card(ct_datos($M['kpis']));
    $c .= ct_card(ct_ubic($M, $fin ? 'LUGAR DE ENTREGA' : ($M['tipo'] === 'ini' ? 'PUNTO DE SALIDA' : 'UBICACIÓN REPORTADA')));
    if ($fin) $c .= ct_card(ct_entrega($M));
    $c .= ct_card(ct_mapa($M), '', '12px');
    $c .= $M['seg'] !== '' ? '<tr><td style="padding:0 0 12px">' . ct_boton($M, $ac, $M['BCi']) . '</td></tr>' : '';
    if ($fin) $c .= ct_card('<div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:#5b6876;padding-bottom:8px">NOVEDADES DEL VIAJE</div>' . ct_resumen($M));
    $c .= ct_card(ct_datos($M['datos'])) . ct_card(ct_fotos($M)) . ct_card(ct_equipo($M)) . ct_card(ct_paradas($M));
    $c .= ct_card($M['hist'] ? '<div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:#5b6876;padding-bottom:4px">REPORTES ANTERIORES (' . count($M['hist']) . ')</div>' . ct_hist($M) : '');
    $c .= ct_card(ct_pie($M, $M['BK'], $M['BKI']), 'background:' . $M['BK']);
    return ct_doc('#eef1f5', 680, $c);
}

/* ---------- B · Línea de tiempo ---------- */
function crep_tpl_B($M) {
    $fin = $M['tipo'] === 'fin'; $BK = $M['BK']; $I = $M['BKI'];
    $h = '<tr><td class="pd" style="background:' . $BK . ';padding:20px 22px;border-radius:14px 14px 0 0"><table width="100%" cellpadding="0" cellspacing="0"><tr><td width="56" valign="middle" style="padding-right:12px">' . ct_logo($M, 44, $M['BC'], $M['BCi']) . '</td><td valign="middle"><div style="font-size:16px;font-weight:bold;color:' . $I . '">' . crep_e($M['empresa']) . '</div><div style="font-size:12px;color:' . crep_ajusta('#c4ccd6', $BK, 4.5) . '">' . crep_e($M['fecha']) . '</div></td></tr></table>'
        . '<div style="padding-top:14px">' . ct_barras($M, 38, false) . '</div>'
        . '<div style="padding-top:12px">' . ct_ruta($M, 30, $I, $M['BCt']) . '</div><div style="font-size:13px;color:' . crep_ajusta('#c4ccd6', $BK, 4.5) . ';padding-top:4px">' . crep_e($M['rutaTxt']) . '</div>'
        . '<div style="padding-top:12px">' . ct_pasos($M, crep_ajusta('#2b3746', $BK, 1.2), crep_ajusta('#9fb0c2', $BK, 3.5)) . '</div></td></tr>';
    [$bg, $fg, $lab] = CREP_NIV_COL[$fin ? 'fin' : ($M['tipo'] === 'ini' ? 'ini' : $M['nivel'])];
    $ban = $fin ? 'CARGA ENTREGADA' : ($M['tipo'] === 'ini' ? 'INICIO DEL SERVICIO' : 'NOVEDAD ' . mb_strtoupper($lab));
    $h .= '<tr><td class="pd" style="background:' . $fg . ';padding:14px 22px;color:#ffffff"><div style="font-size:12px;font-weight:bold;letter-spacing:1.2px">' . $ban . '</div><div style="font-size:19px;font-weight:bold;padding-top:2px">' . crep_e($fin ? $M['fecha'] : ($M['novTipo'] ?: 'Sin novedad')) . '</div></td></tr>';
    $cuerpo = ct_reenvio($M) . ct_ubic($M, $fin ? 'LUGAR DE ENTREGA' : 'DÓNDE ESTÁ') . ($M['novDet'] !== '' && !$fin ? '<div style="font-size:15px;line-height:1.45;padding-top:10px">' . crep_e($M['novDet']) . '</div>' : '')
        . ($fin ? '<div style="padding-top:14px">' . ct_datos($M['kpis']) . '</div><div style="padding-top:14px">' . ct_entrega($M) . '</div>' : '')
        . (ct_mapa($M) !== '' ? '<div style="padding-top:14px">' . ct_mapa($M) . '</div>' : '') . (ct_fotos($M) !== '' ? '<div style="padding-top:10px">' . ct_fotos($M) . '</div>' : '');
    $h .= '<tr><td class="pd" style="background:#ffffff;padding:20px 22px">' . $cuerpo . '</td></tr>';
    /* línea de tiempo del viaje (el reporte actual arriba) */
    $tl = ''; $L = array_merge([['hora' => crep_fhora($M['t']), 'dia' => crep_fdia($M['t']), 'ubic' => $M['ubic'], 'nov' => $M['novTipo'] ?: ($fin ? 'Entregado' : 'Sin novedad'), 'tag' => $M['tagAct'], 'fuente' => $M['fuente'], 'mapa' => $M['mapLink']]], array_slice($M['hist'], 0, 11));
    foreach ($L as $x) { [$bg2, $fg2] = CREP_NIV_COL[$x['tag']];
        $tl .= '<tr><td width="22" valign="top" align="center" style="width:22px;padding-top:4px"><div style="width:12px;height:12px;border-radius:6px;background:' . $fg2 . ';font-size:0">&nbsp;</div></td>'
            . '<td valign="top" style="padding:0 0 16px 10px"><div style="font-size:12px;color:#5b6876">' . crep_e($x['dia'] . ' · ' . $x['hora']) . '</div><div style="font-size:16px;font-weight:bold;color:#16202b;padding-top:2px">' . crep_e($x['ubic'] ?: '—') . '</div><div style="padding-top:4px">' . ct_chip($x['tag'], $x['nov']) . ($x['mapa'] !== '' ? ' &nbsp;<a href="' . crep_e($x['mapa']) . '" style="font-size:12px;color:#1d5fa8">Mapa</a>' : '') . '</div></td></tr>'; }
    $h .= '<tr><td class="pd" style="background:#ffffff;padding:4px 22px 8px"><div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:#5b6876;padding-bottom:10px">EL VIAJE</div><table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse">' . $tl . '</table></td></tr>';
    if ($fin) $h .= '<tr><td class="pd" style="background:#ffffff;padding:4px 22px 12px">' . ct_resumen($M) . '</td></tr>';
    $h .= $M['seg'] !== '' ? '<tr><td class="pd" style="background:#ffffff;padding:4px 22px 14px">' . ct_boton($M, $M['BC'], $M['BCi']) . '</td></tr>' : '';
    $eq = ct_equipo($M); $pa = ct_paradas($M);
    if ($eq . $pa !== '') $h .= '<tr><td class="pd" style="background:#ffffff;padding:6px 22px 16px;border-top:2px solid #16202b">' . $eq . ($pa !== '' ? '<div style="padding-top:12px">' . $pa . '</div>' : '') . '<div style="font-size:13px;color:#5b6876;padding-top:8px">' . crep_e(implode(' · ', array_map(fn($d) => $d[0] . ': ' . $d[1], $M['datos']))) . '</div></td></tr>';
    $h .= '<tr><td class="pd" style="background:' . $BK . ';padding:20px 22px;border-radius:0 0 14px 14px">' . ct_pie($M, $BK, $I) . '</td></tr>';
    return ct_doc('#e4e8ee', 680, $h);
}

/* ---------- C · Ejecutivo ---------- */
function crep_tpl_C($M) {
    $fin = $M['tipo'] === 'fin'; $tag = $fin ? 'fin' : ($M['tipo'] === 'ini' ? 'ini' : $M['nivel']); [$bg, $fg, $lab] = CREP_NIV_COL[$tag];
    $tit = $fin ? 'Carga entregada' : ($M['tipo'] === 'ini' ? 'Inicio del servicio' : ($M['novTipo'] ?: 'Sin novedad'));
    $h = '<tr><td style="padding:0 4px 12px"><table width="100%" cellpadding="0" cellspacing="0"><tr><td width="52" valign="middle" style="padding-right:10px">' . ct_logo($M, 42, '#16202b', '#ffffff', true) . '</td><td valign="middle"><div style="font-size:17px;font-weight:bold">' . crep_e($M['empresa']) . '</div><div style="font-size:12px;color:#5b6876">' . ($fin ? 'Cumplido de entrega' : 'Reporte de novedad') . ' · ' . crep_e($M['fecha']) . '</div></td></tr></table></td></tr>';
    $cel = array_merge([['HORA', $M['fecha']], ['RUTA', $M['oCorta'] . ' → ' . $M['dCorta']]], array_map(fn($d) => [mb_strtoupper($d[0]), $d[1]], array_slice($M['datos'], 0, 2)));
    $tc = ''; foreach (array_chunk($cel, 2) as $par) { $tc .= '<tr>'; foreach ($par as $d) $tc .= '<td class="cs" width="50%" valign="top" style="padding:11px 18px;border-top:1px solid #ece8de"><div style="font-size:11px;font-weight:bold;letter-spacing:1px;color:#5b6876">' . crep_e($d[0]) . '</div><div style="font-size:15px;font-weight:bold;color:#16202b">' . crep_e($d[1]) . '</div></td>'; $tc .= '</tr>'; }
    $caja = '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:separate;background:#ffffff;border:1px solid #e4e0d6;border-radius:12px">'
        . '<tr><td style="background:' . $bg . ';padding:14px 18px;border-radius:12px 12px 0 0"><div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:' . $fg . '">' . mb_strtoupper($lab) . '</div><div style="font-size:18px;font-weight:bold;color:' . $fg . '">' . crep_e($tit) . '</div></td></tr>'
        . '<tr><td style="padding:16px 18px">' . ct_reenvio($M) . ct_ubic($M, $fin ? 'LUGAR DE ENTREGA' : 'DÓNDE') . '</td></tr>'
        . '<tr><td><table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse">' . $tc . '</table></td></tr>'
        . ($M['novDet'] !== '' && !$fin ? '<tr><td style="padding:12px 18px;border-top:1px solid #ece8de"><div style="font-size:11px;font-weight:bold;letter-spacing:1px;color:#5b6876">COMENTARIO</div><div style="font-size:15px;line-height:1.45;padding-top:4px">' . crep_e($M['novDet']) . '</div></td></tr>' : '')
        . ($fin ? '<tr><td style="padding:12px 18px;border-top:1px solid #ece8de">' . ct_entrega($M) . '<div style="padding-top:12px">' . ct_datos($M['kpis'], '#f6f4ef') . '</div></td></tr>' : '')
        . '<tr><td style="padding:6px 18px 16px">' . ct_barras($M, 40, false) . '</td></tr></table>';
    $h .= '<tr><td style="padding:0 0 12px">' . $caja . '</td></tr>';
    $sec = fn($x) => $x === '' ? '' : '<tr><td style="padding:0 0 12px"><table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:separate;background:#ffffff;border:1px solid #e4e0d6;border-radius:12px"><tr><td class="pd" style="padding:14px 18px">' . $x . '</td></tr></table></td></tr>';
    $h .= $sec(ct_mapa($M)) . ($M['seg'] !== '' ? '<tr><td style="padding:0 0 12px">' . ct_boton($M, '#16202b', '#ffffff') . '</td></tr>' : '') . $sec(ct_fotos($M));
    if ($fin) $h .= $sec('<div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:#5b6876;padding-bottom:8px">NOVEDADES DEL VIAJE</div>' . ct_resumen($M));
    $h .= $sec(ct_equipo($M)) . $sec(ct_paradas($M));
    if ($M['hist']) { $o = ''; foreach (array_slice($M['hist'], 0, 12) as $x) { $fg2 = CREP_NIV_COL[$x['tag']][1];
            $o .= '<tr><td width="4" style="width:4px;background:' . $fg2 . ';font-size:0">&nbsp;</td><td style="padding:9px 10px;border-top:1px solid #e4e0d6"><div style="font-size:14px;font-weight:bold">' . crep_e($x['ubic'] ?: '—') . ($x['mapa'] !== '' ? ' · <a href="' . crep_e($x['mapa']) . '" style="color:#1d5fa8;font-weight:normal">Mapa</a>' : '') . '</div><div style="font-size:12px;font-weight:bold;color:' . $fg2 . '">' . crep_e($x['nov']) . '</div></td><td align="right" style="padding:9px 0;border-top:1px solid #e4e0d6;font-size:12px;color:#5b6876;white-space:nowrap">' . crep_e($x['dia'] . ' ' . $x['hora']) . '</td></tr>'; }
        $h .= '<tr><td style="padding:0 4px 12px"><div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:#5b6876;padding-bottom:6px">ANTES</div><table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse">' . $o . '</table></td></tr>'; }
    $h .= '<tr><td style="padding:14px 4px 4px;border-top:2px solid #16202b">' . ct_pie($M, '#f6f4ef', '#16202b') . '</td></tr>';
    return ct_doc('#f6f4ef', 680, $h);
}
function crep_tpl_html($tpl, $M) { return $tpl === 'B' ? crep_tpl_B($M) : ($tpl === 'C' ? crep_tpl_C($M) : crep_tpl_A($M)); }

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
