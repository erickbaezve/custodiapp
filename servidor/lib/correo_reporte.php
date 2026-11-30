<?php
/* 1.9.58: el correo del reporte, un solo modelo para todo el sistema. Lo arma el servidor con el mismo diseño que tenía la app
   (cabecera de la empresa con la guía y su código de barras, bloque principal, pasos, resumen del viaje, datos del servicio,
   reportes anteriores y pie legal). Lo usan la app (al enviar o reenviar un reporte) y la sala por Telegram (al aprobar o reportar).
   La app solo manda los datos del reporte y las imágenes que ya subió (mapa, QR, firma y foto de la entrega). */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/docs.php';
require_once __DIR__ . '/seguridad.php';
require_once __DIR__ . '/correo_plantillas.php'; // 1.9.73: plantillas A, B y C

const CREP_ESTADOS = ['programado' => 'Programado', 'cargue' => 'En cargue', 'ruta' => 'En ruta', 'detenido' => 'Detenido', 'novedad' => 'Con novedad', 'entregado' => 'Entregado'];
const CREP_NOVEDADES = ['Sin novedad' => 'ruta', 'Inicio de ruta' => 'ruta', 'Llegada a destino' => 'entregado', 'Desvío de ruta autorizado' => 'ruta', 'Parada autorizada (programada)' => 'detenido', 'Parada para descanso' => 'detenido', 'Parada para comer' => 'detenido', 'Abastecimiento de combustible' => 'detenido', 'Pernocta' => 'detenido', 'Espera de cargue / descargue' => 'detenido', 'Reanuda la marcha tras parada' => 'ruta', 'Paso por punto de control' => 'ruta', 'Control de autoridades (alcabala)' => 'detenido', 'Revisión de la carga por autoridades' => 'detenido', 'Congestión vehicular' => 'detenido', 'Vía cerrada o derrumbe' => 'detenido', 'Protesta o trancazo en la vía' => 'detenido', 'Lluvia fuerte o clima adverso' => 'ruta', 'Escasez de combustible en la zona' => 'detenido', 'Falla mecánica' => 'novedad', 'Pinchazo o daño de llanta' => 'novedad', 'Falla eléctrica o de batería' => 'novedad', 'Sobrecalentamiento del motor' => 'novedad', 'Accidente de tránsito' => 'novedad', 'Parada no autorizada' => 'novedad', 'Demora excesiva en parada' => 'novedad', 'Precinto roto o alterado' => 'novedad', 'Custodio separado del camión' => 'novedad', 'Pérdida de comunicación con el chofer' => 'novedad', 'Falla de GPS / sin señal' => 'novedad', 'Desvío de ruta no autorizado' => 'novedad', 'Vehículo sospechoso siguiendo' => 'novedad', 'Intento de robo o asalto' => 'novedad', 'Robo de mercancía' => 'novedad', 'En el punto de salida, esperando la carga' => 'cargue', 'Llegada a centro logístico' => 'detenido', 'Pernocta en centro logístico' => 'detenido', 'Recogiendo mercancía' => 'detenido', 'Cargando en origen' => 'detenido', 'Descargando en destino' => 'detenido', 'Entrega parcial de mercancía' => 'detenido', 'Cambio de camión' => 'detenido', 'Cambio de precintos' => 'detenido', 'Colocación de precinto en ruta' => 'detenido', 'Trasbordo de carga' => 'detenido', 'Otra novedad' => 'novedad'];
const CREP_PRECAUCION = ['Lluvia fuerte o clima adverso', 'Desvío de ruta autorizado', 'Escasez de combustible en la zona'];
const CREP_C128 = '212222 222122 222221 121223 121322 131222 122213 122312 132212 221213 221312 231212 112232 122132 122231 113222 123122 123221 223211 221132 221231 213212 223112 312131 311222 321122 321221 312212 322112 322211 212123 212321 232121 111323 131123 131321 112313 132113 132311 211313 231113 231311 112133 112331 132131 113123 113321 133121 313121 211331 231131 213113 213311 213131 311123 311321 331121 312113 312311 332111 314111 221411 431111 111224 111422 121124 121421 141122 141221 112214 112412 122114 122411 142112 142211 241211 221114 413111 241112 134111 111242 121142 121241 114212 124112 124211 411212 421112 421211 212141 214121 412121 111143 111341 131141 114113 114311 411113 411311 113141 114131 311141 411131 211412 211214 211232 2331112';

function crep_e($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function crep_cfg() { static $c = null; if ($c === null) $c = doc_get('config/general') ?: []; return $c; }
function crep_marca() { $m = (array) (crep_cfg()['marca'] ?? []); if (trim((string) ($m['nombre'] ?? '')) === '' && function_exists('licencia_estado')) { try { $e = trim((string) ((licencia_estado()['empresa'] ?? ''))); if ($e !== '') $m['nombre'] = $e; } catch (Throwable $x) {} } return $m; }
function crep_tz() { static $z = null; if ($z === null) { try { $z = new DateTimeZone((string) ((crep_marca()['tz'] ?? '') ?: 'America/Caracas')); } catch (Throwable $e) { $z = new DateTimeZone('America/Caracas'); } } return $z; }
function crep_fecha($iso, $fmt) { $t = strtotime((string) $iso); if (!$t) return (string) $iso; $d = new DateTime('@' . $t); $d->setTimezone(crep_tz()); return $d->format($fmt); }
function crep_hora_exacta($iso) { return crep_fecha($iso, 'd/m/Y h:i:s a') . ' (hora de ' . ((crep_marca()['pais'] ?? '') ?: 'Venezuela') . ')'; }
function crep_ciudad($c) { return trim(explode(' (', (string) $c)[0]); }
function crep_abr($c) {
    $c = (string) $c; if ($c === '') return '';
    static $P = null; if ($P === null) { $f = __DIR__ . '/paises.json'; $P = is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: []) : []; }
    foreach (($P[(string) (crep_marca()['pais'] ?? 'Venezuela')] ?? []) as $r) { $a = explode('|', $r); if (($a[0] . (($a[1] ?? '') !== '' ? ' (' . $a[1] . ')' : '')) === $c && !empty($a[4])) return $a[4]; }
    $cat = doc_get('catalogo/general') ?: []; foreach ((array) ($cat['ciudades'] ?? crep_cfg()['ciudades'] ?? []) as $x) { if (is_array($x) && (($x['nombre'] ?? '') . (!empty($x['estado']) ? ' (' . $x['estado'] . ')' : '')) === $c && !empty($x['codigo'])) return substr(preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $x['codigo'])), 0, 4); }
    return '';
}
function crep_nov_txt($r) {
    $t = implode(': ', array_filter([(string) ($r['novedadTipo'] ?? ''), (string) ($r['novedad'] ?? '')]));
    $p = $r['permanencia'] ?? null;
    if (is_array($p) && $p) { $m = (int) ($p['min'] ?? 0); $mt = $m >= 60 ? intdiv($m, 60) . ' h ' . ($m % 60) . ' min' : $m . ' min'; $pt = (!empty($p['enCurso']) ? 'Detenido hace ' : 'Permanencia: ') . $mt . (!empty($p['lugar']) ? ' en ' . $p['lugar'] : '') . (!empty($r['demora']) ? ' · DEMORA EXCESIVA' : ''); $t = $t !== '' ? $t . ' · ' . $pt : $pt; }
    return $t;
}
/* tipo de la novedad según el catálogo de novedades de la empresa (novedad = crítica, detenido = precaución) */
function crep_nov_estado($tipo) {
    if ($tipo === '' || $tipo === null) return '';
    foreach ((array) (crep_cfg()['novedades'] ?? []) as $g) foreach ((array) ($g[1] ?? []) as $n) if (is_array($n) && ($n[0] ?? '') === $tipo) return (string) ($n[1] ?? '');
    return CREP_NOVEDADES[$tipo] ?? '';
}
function crep_es_ini($r) { return ($r['novedadTipo'] ?? '') === 'Inicio de ruta'; }
/* 1.9.83: un reporte antes de salir (en el punto de salida esperando la carga, cargando, programado) nunca es «Su carga salió» */
function crep_antes_salida($r) { return in_array($r['estado'] ?? '', ['cargue', 'programado'], true) || in_array($r['novedadTipo'] ?? '', ['En el punto de salida, esperando la carga', 'Cargando en origen', 'Recogiendo mercancía'], true); }
/* 1.9.88: «En el punto de salida, esperando la carga» se cuenta como lo que es: el custodio (o chofer) llegó al origen y espera la carga */
function crep_espera($r, $s) {
    if (($r['novedadTipo'] ?? '') !== 'En el punto de salida, esperando la carga') return null;
    $esc = ($r['fuente'] ?? '') === 'escolta'; $nom = trim((string) ($esc ? (($r['escoltaNombre'] ?? '') ?: ($r['porNombre'] ?? '')) : ($r['porNombre'] ?? '')));
    $pf = !empty($r['porId']) ? (doc_get('perfiles/' . preg_replace('/[^A-Za-z0-9_-]/', '', (string) $r['porId'])) ?: []) : [];
    $rol = !empty($pf['chofer']) ? 'El chofer' : (($esc || ($pf['rol'] ?? '') === 'escolta') ? 'El custodio' : '');
    $orig = crep_ciudad($s['origen'] ?? ''); $lug = trim((string) ($r['ubicacion'] ?? ''));
    $quien = $rol !== '' ? $rol . ($nom !== '' && $nom !== 'Custodio' ? ' ' . $nom : '') : ($nom !== '' && $nom !== 'Custodio' && $nom !== 'Sala de control' ? $nom : 'El equipo de custodia');
    return ['tit' => 'Llegó al punto de salida y espera la carga', 'det' => $quien . ' llegó al punto de salida' . ($orig !== '' ? ' en ' . $orig : '') . ($lug !== '' && stripos($lug, $orig) === false ? ' (' . $lug . ')' : '') . ' y está esperando que carguen el camión.'];
}
function crep_es_fin($r) { return ($r['estado'] ?? '') === 'entregado' || ($r['novedadTipo'] ?? '') === 'Llegada a destino'; }
function crep_nivel($r) {
    if (($r['estado'] ?? '') === 'novedad' || crep_nov_estado($r['novedadTipo'] ?? '') === 'novedad') return 'crit';
    if (!empty($r['demora']) || ($r['estado'] ?? '') === 'detenido' || crep_nov_estado($r['novedadTipo'] ?? '') === 'detenido' || in_array($r['novedadTipo'] ?? '', CREP_PRECAUCION, true)) return 'prec';
    return 'ok';
}
function crep_quien($r) { if (($r['fuente'] ?? '') === 'escolta') return 'Enviado por el custodio' . (!empty($r['escoltaNombre']) ? ' ' . $r['escoltaNombre'] : '') . (!empty($r['aprobadoNombre']) ? ' - Aprobado por ' . $r['aprobadoNombre'] : ''); return (string) (($r['porNombre'] ?? '') ?: (($r['escoltaNombre'] ?? '') ?: '-')); }
function crep_extras($r) {
    $o = [];
    if (in_array($r['entregaTipo'] ?? '', ['parcial', 'danos'], true)) $o[] = (($r['entregaTipo'] === 'parcial') ? 'Entrega parcial' : 'Entrega con mercancía dañada') . (!empty($r['entregaDet']) ? ': ' . $r['entregaDet'] : '');
    if (!empty($r['fuenteGps'])) $o[] = (!empty($r['gpsQuien']) ? 'Posición del GPS de: ' . $r['gpsQuien'] : 'Posición del GPS') . (!empty($r['precision']) ? ' (±' . $r['precision'] . ' m)' : '');
    if (isset($r['vel']) && $r['vel'] !== null && $r['vel'] !== '') $o[] = 'Velocidad: ' . $r['vel'] . ' km/h';
    if (!empty($r['km'])) $o[] = 'Ubicación: ' . $r['km'];
    if (!empty($r['permanencia'])) { $p = crep_nov_txt(['permanencia' => $r['permanencia'], 'demora' => $r['demora'] ?? false]); $o[] = 'Detenido: ' . preg_replace('/^(Detenido hace |Permanencia: )/', '', $p); }
    if (!empty($r['precintosNuevos']) && is_array($r['precintosNuevos'])) $o[] = 'Precintos: ' . implode(', ', $r['precintosNuevos']);
    if (!empty($r['recibe'])) $o[] = 'Recibe: ' . $r['recibe'];
    return $o;
}
function crep_mapa_url($ub, $co) { $co = trim(str_replace(' ', '', (string) $co)); $q = preg_match('/^-?\d+(\.\d+)?,-?\d+(\.\d+)?$/', $co) ? $co : (string) $ub; return $q === '' ? '' : 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($q); }
/* colores: contraste WCAG como en la app */
function crep_rgb($h) { $h = ltrim($h, '#'); return [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))]; }
function crep_hex($c) { return sprintf('#%02x%02x%02x', max(0, min(255, (int) round($c[0]))), max(0, min(255, (int) round($c[1]))), max(0, min(255, (int) round($c[2])))); }
function crep_lum($h) { $r = array_map(function ($v) { $v /= 255; return $v <= 0.03928 ? $v / 12.92 : pow(($v + 0.055) / 1.055, 2.4); }, crep_rgb($h)); return 0.2126 * $r[0] + 0.7152 * $r[1] + 0.0722 * $r[2]; }
function crep_contraste($a, $b) { $x = crep_lum($a); $y = crep_lum($b); return (max($x, $y) + 0.05) / (min($x, $y) + 0.05); }
function crep_tinta($bg) { return crep_contraste('#ffffff', $bg) >= crep_contraste('#16202b', $bg) ? '#ffffff' : '#16202b'; }
function crep_ajusta($fg, $bg, $min) { if (crep_contraste($fg, $bg) >= $min) return $fg; $to = crep_lum($bg) > 0.4 ? [0, 0, 0] : [255, 255, 255]; $c = crep_rgb($fg); for ($k = 1; $k <= 20; $k++) { $m = crep_hex(array_map(fn($v, $i) => $v + ($to[$i] - $v) * $k / 20, $c, [0, 1, 2])); if (crep_contraste($m, $bg) >= $min) return $m; } return crep_tinta($bg); }
function crep_barras($txt, $alto = 30) {
    $txt = preg_replace('/[^\x20-\x7e]/', '', (string) $txt); if ($txt === '') return '';
    $C = explode(' ', CREP_C128); $cod = [104]; $sum = 104;
    for ($i = 0; $i < strlen($txt); $i++) { $v = ord($txt[$i]) - 32; $cod[] = $v; $sum += $v * ($i + 1); }
    $cod[] = $sum % 103; $cod[] = 106; $td = '';
    foreach ($cod as $c) { $p = $C[$c]; for ($j = 0; $j < strlen($p); $j++) $td .= '<td width="' . (int) $p[$j] . '" style="width:' . (int) $p[$j] . 'px;height:' . $alto . 'px;padding:0;font-size:0;line-height:0;background:' . ($j % 2 === 0 ? '#111111' : '#ffffff') . '"></td>'; }
    return '<table cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:0 auto"><tr>' . $td . '</tr></table>';
}
/* 1.9.83: código de barras a todo el ancho (en el celular de borde a borde) sin perder la lectura. Las barras hechas con celdas de tabla
   se redondean a píxeles enteros al estirarlas y el código deja de leerse; por eso va como imagen PNG nítida (4 px por módulo, 10 módulos
   blancos a cada lado), que el programa de correo escala de forma pareja. La dirección lleva la firma del servidor (como las fotos). */
function crep_barras_png($txt) {
    $txt = preg_replace('/[^\x20-\x7e]/', '', (string) $txt); if ($txt === '' || strlen($txt) > 40 || !function_exists('imagecreatetruecolor')) return null;
    $C = explode(' ', CREP_C128); $cod = [104]; $sum = 104;
    for ($i = 0; $i < strlen($txt); $i++) { $v = ord($txt[$i]) - 32; $cod[] = $v; $sum += $v * ($i + 1); }
    $cod[] = $sum % 103; $cod[] = 106; $M = []; foreach ($cod as $c) { $p = $C[$c]; for ($j = 0; $j < strlen($p); $j++) $M[] = [(int) $p[$j], $j % 2 === 0]; }
    $k = 4; $Q = 10; $W = (array_sum(array_column($M, 0)) + 2 * $Q) * $k; $H = 120;
    $im = imagecreatetruecolor($W, $H); $bl = imagecolorallocate($im, 255, 255, 255); $ng = imagecolorallocate($im, 17, 17, 17); imagefill($im, 0, 0, $bl);
    $x = $Q * $k; foreach ($M as [$n, $neg]) { if ($neg) imagefilledrectangle($im, $x, 0, $x + $n * $k - 1, $H - 1, $ng); $x += $n * $k; }
    ob_start(); imagepng($im, null, 9); $b = ob_get_clean(); imagedestroy($im); return $b;
}
function crep_barras_url($txt) { require_once __DIR__ . '/correo.php'; $txt = (string) $txt; return url_base() . 'api/index.php?r=barras&c=' . rawurlencode($txt) . '&f=' . correo_foto_firma('barras:' . $txt); }
function crep_barras_img($txt, $max = 460) {
    if (!function_exists('imagecreatetruecolor')) return crep_barras($txt, 40);
    return '<img src="' . crep_e(crep_barras_url($txt)) . '" width="' . $max . '" alt="' . crep_e($txt) . '" style="display:block;width:100%;max-width:' . $max . 'px;height:auto;border:0;margin:0 auto;background:#ffffff">';
}
function crep_cabecera($BM, $BC, $BK, $BCt, $guia, $nrep) {
    $md = in_array($BM['cabecera'] ?? '', ['logo', 'nombre', 'completo'], true) ? $BM['cabecera'] : 'ambos';
    $a = (int) ($BM['cabAlto'] ?? 0); $h = ($a >= 28 && $a <= 96) ? $a : 46;
    $lgId = strtolower((string) ($BM['logo'] ?? '')); $lg = preg_match('/^[a-f0-9]{32}$/', $lgId) ? url_base() . 'api/index.php?r=logo&v=' . $lgId : '';
    $tl = $lg !== '' && $md !== 'nombre';
    $ini2 = strtoupper(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', trim((string) (($BM['nombre'] ?? '') ?: 'RC'))), 0, 2))));
    $img = $tl ? '<td style="vertical-align:middle;padding-right:12px"><img class="lg" src="' . crep_e($lg) . '" alt="' . crep_e($BM['nombre'] ?? '') . '" style="display:block;border:0;height:auto;width:auto;max-height:' . $h . 'px;max-width:' . ($md === 'logo' ? 220 : 160) . 'px"></td>'
        : ($md === 'nombre' ? '' : '<td style="vertical-align:middle;padding-right:12px"><div style="width:' . $h . 'px;height:' . $h . 'px;border-radius:8px;background:' . $BK . ';color:' . $BCt . ';font-weight:bold;font-size:17px;text-align:center;line-height:' . $h . 'px">' . crep_e($ini2) . '</div></td>');
    $nom = ($md === 'logo' && $tl) ? '' : '<td style="vertical-align:middle"><div style="font-size:18px;font-weight:bold;line-height:1.2">' . crep_e(($BM['nombre'] ?? '') ?: 'Sala de control') . '</div><div style="font-size:12px;color:#5b6876;margin-top:2px">' . ($md === 'completo' && !empty($BM['eslogan']) ? crep_e($BM['eslogan']) : 'Sala de control 24 h' . (!empty($BM['tel']) ? ' · ' . crep_e($BM['tel']) : '')) . '</div></td>';
    $rot = $guia !== '' ? '<table class="bw" cellpadding="0" cellspacing="0" style="border-collapse:collapse;display:inline-table"><tr><td style="padding:0 0 3px;background:#ffffff">' . crep_barras($guia, 30) . '</td></tr><tr><td style="color:#16202b;text-align:center;padding:2px 0 0;white-space:nowrap"><span style="font-size:9px;letter-spacing:2px;font-weight:bold;opacity:.85">GUÍA&nbsp;</span><span style="font:bold 15px Consolas,Menlo,monospace;letter-spacing:1px">' . crep_e($guia) . '</span></td></tr></table>' : '';
    return '<tr><td class="rw" style="padding:16px 20px 14px;border-bottom:4px solid ' . $BC . '"><table width="100%" cellpadding="0" cellspacing="0"><tr><td class="egl" style="vertical-align:middle"><table cellpadding="0" cellspacing="0" style="border-collapse:collapse"><tr>' . $img . $nom . '</tr></table></td>'
        . '<td class="egc" style="vertical-align:middle;text-align:right">' . $rot . '<div style="font-size:11px;color:#5b6876;margin-top:4px;white-space:nowrap">Reporte N.º ' . (int) $nrep . '</div></td></tr></table></td></tr>';
}
function crep_pie_contacto($B, $BKI, $LK) {
    $dig = fn($x) => preg_replace('/\D/', '', (string) $x); $web = trim((string) ($B['web'] ?? '')); $tg = ltrim(trim((string) ($B['tgu'] ?? '')), '@');
    $dir = implode(', ', array_filter([$B['direccion'] ?? '', $B['ciudad'] ?? '', $B['estado'] ?? '', $B['pais'] ?? ''])); $A = ' style="color:' . $LK . ';text-decoration:underline"';
    $F = []; $IB = url_base() . 'icons/correo/';
    if (!empty($B['razon']) || !empty($B['rif'])) $F[] = ['emp', crep_e($B['razon'] ?? '') . (!empty($B['razon']) && !empty($B['rif']) ? ' · ' : '') . (!empty($B['rif']) ? 'ID fiscal ' . crep_e($B['rif']) : '')];
    if ($dir !== '') $F[] = ['pin', '<a href="' . crep_e(crep_mapa_url($dir, '')) . '"' . $A . '>' . crep_e($dir) . '</a>'];
    if (!empty($B['tel'])) $F[] = ['tel', 'Sala de control 24 h: <a href="tel:+' . $dig($B['tel']) . '"' . $A . '>' . crep_e($B['tel']) . '</a>'];
    if (!empty($B['wa'])) $F[] = ['wa', 'WhatsApp: <a href="https://wa.me/' . $dig($B['wa']) . '"' . $A . '>' . crep_e($B['wa']) . '</a>'];
    if ($tg !== '') { $num = preg_match('/^\+?\d{6,}$/', $tg); $F[] = ['tg', 'Telegram: <a href="https://t.me/' . ($num ? '+' . $dig($tg) : rawurlencode($tg)) . '"' . $A . '>' . crep_e($num ? $tg : '@' . $tg) . '</a>']; }
    if (!empty($B['correo'])) $F[] = ['mail', '<a href="mailto:' . crep_e($B['correo']) . '"' . $A . '>' . crep_e($B['correo']) . '</a>'];
    if ($web !== '') $F[] = ['web', '<a href="' . crep_e(preg_match('#^https?://#i', $web) ? $web : 'https://' . $web) . '"' . $A . '>' . crep_e(preg_replace('#^https?://#i', '', $web)) . '</a>'];
    $fila = fn($f) => '<tr><td width="26" valign="top" style="width:26px;padding:5px 0 4px"><img src="' . $IB . $f[0] . '-' . ($BKI === '#ffffff' ? 'w' : 'k') . '.png" width="18" height="18" alt="" style="display:block;width:18px;height:18px;border:0"></td><td valign="top" style="padding:4px 0;font-size:13px;line-height:1.45;color:' . $BKI . ';overflow-wrap:anywhere">' . $f[1] . '</td></tr>';
    $col = fn($L) => '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse">' . implode('', array_map($fila, $L)) . '</table>';
    $h2 = (int) ceil(count($F) / 2);
    return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin-top:8px"><tr><td class="fc" valign="top" style="display:block;width:100%;padding-right:12px">' . $col(array_slice($F, 0, $h2)) . '</td><td class="fc" valign="top" style="display:block;width:100%">' . $col(array_slice($F, $h2)) . '</td></tr></table>';
}
function crep_pasos($s, $r) {
    $p = (crep_es_fin($r) || ($s['estado'] ?? '') === 'entregado') ? 3 : ((!empty($s['inicioRuta']) || crep_es_ini($r) || in_array($r['estado'] ?? '', ['ruta', 'detenido', 'novedad'], true)) ? (crep_es_ini($r) ? 1 : 2) : 1);
    $o = ''; foreach (['Iniciando ruta', 'En ruta', 'Entregado'] as $i => $t) { $on = $i < $p; $cur = $i === $p - 1;
        $o .= '<td width="33%" style="text-align:center;padding:0 2px"><div style="height:6px;border-radius:3px;background:' . ($on ? '#1f7a4d' : '#d5dce3') . '"></div><table cellpadding="0" cellspacing="0" style="border-collapse:separate;margin:8px auto 4px"><tr><td width="24" height="24" align="center" valign="middle" style="width:24px;height:24px;padding:0;vertical-align:middle;border-radius:12px;font-size:12px;line-height:1;font-weight:bold;text-align:center;background:' . ($on ? '#1f7a4d' : '#ffffff') . ';color:' . ($on ? '#ffffff' : '#9aa5b1') . ';border:2px solid ' . ($on ? '#1f7a4d' : '#d5dce3') . '">' . ($on && !$cur ? '&#10003;' : ($i + 1)) . '</td></tr></table><div style="font-size:12px;font-weight:' . ($cur ? 'bold' : 'normal') . ';color:' . ($on ? '#16202b' : '#9aa5b1') . '">' . $t . '</div></td>'; }
    return '<tr><td class="rw" style="padding:12px 16px 6px"><table width="100%" cellpadding="0" cellspacing="0" style="table-layout:fixed"><tr>' . $o . '</tr></table></td></tr>';
}
function crep_firma($r, $IM) {
    if (!$IM || (empty($IM['firma']) && empty($IM['foto']))) return '';
    $cap = 'style="font-size:11px;letter-spacing:1px;color:#5b6876;font-weight:bold;text-transform:uppercase"'; $nom = (string) (($r['recibeNombre'] ?? '') ?: ($r['recibe'] ?? '')); $doc = trim(($r['recibeDocTipo'] ?? '') . ' ' . ($r['recibeDoc'] ?? ''));
    $fila = fn($l, $v) => $v !== '' ? '<div style="font-size:13px;color:#16202b;margin-top:3px"><span style="color:#5b6876">' . $l . ':</span> ' . $v . '</div>' : '';
    return '<tr><td class="rw" style="padding:6px 20px 12px"><table width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #d5dce3;border-collapse:separate;border-radius:8px">'
        . (!empty($IM['firma']) ? '<tr><td style="padding:12px 14px"><div ' . $cap . '>Firma de quien recibe</div><img src="' . crep_e($IM['firma']) . '" width="360" alt="Firma de quien recibe" style="display:block;width:100%;max-width:360px;height:auto;margin-top:6px;background:#ffffff;border:1px solid #e3e8ed;border-radius:6px">'
            . ($nom !== '' ? '<div style="font-size:15px;font-weight:bold;color:#16202b;margin-top:8px">' . crep_e($nom) . ($doc !== '' ? ' <span style="font-size:13px;font-weight:normal;color:#5b6876">· ' . crep_e($doc) . '</span>' : '') . '</div>' : '')
            . $fila('Fecha y hora', crep_e(crep_hora_exacta($r['t'] ?? ''))) . $fila('Ubicación', crep_e($r['ubicacion'] ?? '') . (!empty($r['coords']) ? ' <span style="color:#5b6876">(' . crep_e($r['coords']) . ')</span>' : '')) . $fila('Tomada por', crep_e(crep_quien($r))) . '</td></tr>' : '')
        . (!empty($IM['foto']) ? '<tr><td style="padding:' . (!empty($IM['firma']) ? '4px' : '12px') . ' 14px 14px"><div ' . $cap . '>Foto de la entrega</div><img src="' . crep_e($IM['foto']) . '" width="560" alt="Foto de la entrega" style="display:block;width:100%;max-width:560px;height:auto;margin-top:6px;border-radius:6px;border:1px solid #e3e8ed"></td></tr>' : '')
        . '</table></td></tr>';
}
/* imágenes públicas que el servidor ya conoce (cuando el reporte no viene de la app): firma y foto de la entrega, y el enlace de seguimiento */
/* 1.9.82: galería de fotos dentro del correo (2 por fila, se apilan en el celular) */
function crep_galeria($urls) {
    if (!$urls) return '';
    // 1.9.107 (captura del dueño: con una sola foto quedaba un hueco a la derecha): la foto sola (o la última impar) va a todo el ancho
    $o = ''; foreach (array_chunk($urls, 2) as $par) { $o .= '<tr>';
        if (count($par) < 2) $o .= '<td colspan="2" valign="top" style="padding:4px"><a href="' . crep_e($par[0]) . '" style="text-decoration:none"><img src="' . crep_e($par[0]) . '" width="568" alt="Foto del reporte" style="display:block;width:100%;max-width:568px;height:auto;border-radius:8px;border:0"></a></td>';
        else foreach ($par as $u) $o .= '<td class="cs" width="50%" valign="top" style="padding:4px"><a href="' . crep_e($u) . '" style="text-decoration:none"><img src="' . crep_e($u) . '" width="280" alt="Foto del reporte" style="display:block;width:100%;max-width:280px;height:auto;border-radius:8px;border:0"></a></td>';
        $o .= '</tr>'; }
    return '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin-top:6px;table-layout:fixed">' . $o . '</table>';
}
function crep_imgs_servidor($s, $r, $tipoE) {
    $tk = (string) ($s['tokenPublico'] ?? ''); if ($tipoE === '' || $tk === '') return null;
    $u = fn($id) => url_base() . 'api/index.php?r=pub_img&t=' . rawurlencode($tk) . '&id=' . $id; $fin = $tipoE === 'fin'; $pub = (array) ($s['pubImgs'] ?? []);
    $fId = $fin && preg_match('/^[a-f0-9]{32}$/', (string) ($r['firma'] ?? '')) && in_array($r['firma'], $pub, true) ? $r['firma'] : '';
    $pId = ''; if ($fin) foreach ((array) ($r['fotos'] ?? []) as $x) if (preg_match('/^[a-f0-9]{32}$/', (string) $x) && in_array($x, $pub, true)) { $pId = $x; break; }
    $mapa = preg_match('/^[a-f0-9]{32}$/', (string) ($s['mapaCorreo'] ?? '')) && in_array($s['mapaCorreo'], $pub, true) ? $u($s['mapaCorreo']) : '';
    return ['tk' => $tk, 'mapa' => $mapa, 'qr' => '', 'firma' => $fId ? $u($fId) : '', 'foto' => $pId ? $u($pId) : ''];
}
function crep_destinatarios($s) {
    $to = []; $tg = [];
    if (is_array($s['correos'] ?? null)) { foreach ($s['correos'] as $c) { if (empty($c['activo'])) continue; if (($c['mail'] ?? true) !== false && !empty($c['correo'])) $to[] = $c['correo']; if (!empty($c['tg']) && !empty($c['telegram'])) $tg[] = $c['telegram']; } }
    else { $cfg = crep_cfg(); foreach ((array) ($cfg['destinatarios'] ?? []) as $d) if (!empty($d['auto']) && !empty($d['correo'])) $to[] = $d['correo']; if (!$to) $to = array_values((array) ($cfg['correos'] ?? [])); }
    return [$to, $tg];
}
/* 1.9.60: chofer(es) y custodio(s) con su número y botones de contacto. 1.9.72: una sola columna (una tarjeta debajo de otra). */
function crep_equipo($P, $guia, $placa, $contacto = true) { // 1.9.73: $contacto = false oculta los botones (Marca → Diseño de documentos)
    if (!$P) return '';
    $dig = fn($x) => preg_replace('/\D/', '', (string) $x); $o = [];
    foreach ($P as $x) { $p = $x['p']; $tel = trim((string) ($p['tel'] ?? '')); $tg = '';
        if ($x['id'] !== '') { $f = doc_get($x['col'] . '/' . $x['id']) ?: []; $tg = ltrim(trim((string) ($f['telegram'] ?? '')), '@'); }
        /* 1.9.72: solo iconos (sin texto) y solo los canales que la persona tiene: llamar y WhatsApp si tiene teléfono, Telegram si lo tiene.
           Iconos PNG (los correos no muestran SVG); el nombre del canal queda como texto alternativo y título. */
        $IB = url_base() . 'icons/correo/';
        $btn = fn($href, $ico, $txt, $bg) => '<a href="' . crep_e($href) . '" title="' . $txt . '" style="display:inline-block;background:' . $bg . ';text-decoration:none;padding:8px;border-radius:8px;margin:8px 8px 0 0;line-height:0"><img src="' . $IB . $ico . '-w.png" width="20" height="20" alt="' . $txt . '" style="display:block;width:20px;height:20px;border:0"></a>';
        $msg = rawurlencode('Hola ' . explode(' ', (string) ($p['nombre'] ?? ''))[0] . ', le escribo por la guía ' . $guia . ' (' . $placa . ').');
        if (!$contacto) { $tel = ''; $tg = ''; }
        $b = ($tel !== '' ? $btn('tel:+' . $dig($tel), 'tel', 'Llamar', '#16202b') . $btn('https://wa.me/' . $dig($tel) . '?text=' . $msg, 'wa', 'WhatsApp', '#1f7a4d') : '')
            . ($tg !== '' ? $btn('https://t.me/' . (preg_match('/^\+?\d{6,}$/', $tg) ? '+' . $dig($tg) : rawurlencode($tg)), 'tg', 'Telegram', '#1d6fb8') : '');
        $o[] = '<tr><td valign="top" style="padding:0 0 8px 0"><div style="border:1px solid #e3e8ed;border-radius:8px;padding:10px 12px"><div style="font-size:11px;letter-spacing:.6px;text-transform:uppercase;color:#5b6876;font-weight:bold">' . crep_e($x['rol']) . '</div>'
            . '<div style="font-size:15px;font-weight:bold;color:#16202b;margin-top:2px">' . crep_e($p['nombre'] ?? '') . '</div>'
            . (!empty($p['cedula']) ? '<div style="font-size:12px;color:#5b6876">Doc. ' . crep_e($p['cedula']) . '</div>' : '')
            . (!empty($p['armado']) || !empty($p['vehiculo']) || !empty($p['tipoVeh']) ? '<div style="font-size:12px;color:#5b6876">' . crep_e(implode(' · ', array_filter([!empty($p['armado']) ? 'Armado' : (isset($p['armado']) ? 'No armado' : ''), (!empty($p['vehiculo']) || !empty($p['tipoVeh'])) ? ((($p['tipoVeh'] ?? '') === 'carro') ? 'Carro' : 'Moto') . (!empty($p['vehiculo']) ? ' ' . $p['vehiculo'] : '') : '']))) . '</div>' : '')
            . ($b !== '' ? '<div>' . $b . '</div>' : '') . '</div></td></tr>'; }
    return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin-bottom:8px">' . implode('', $o) . '</table>';
}
function crep_historial($sid, $r) {
    if (isset($GLOBALS['CREP_HIST_DEMO'])) { $H = $GLOBALS['CREP_HIST_DEMO']; usort($H, fn($a, $b) => strcmp((string) ($b['t'] ?? ''), (string) ($a['t'] ?? ''))); return $H; } // 1.9.74: ejemplos del panel
    $H = []; foreach (q("SELECT data FROM docs WHERE coll=? AND eliminado=0", ['servicios/' . $sid . '/reportes'])->fetchAll() as $rw) { $h = json_decode((string) $rw['data'], true); if (is_array($h)) $H[] = $h; }
    $ya = false; foreach ($H as $h) if (($h['t'] ?? '') === ($r['t'] ?? '') && ($h['porId'] ?? '') === ($r['porId'] ?? '')) { $ya = true; break; }
    if (!$ya) $H[] = $r;
    usort($H, fn($a, $b) => strcmp((string) ($b['t'] ?? ''), (string) ($a['t'] ?? ''))); return array_slice($H, 0, 500);
}
/* Arma el correo. $o: reenvio (nombre de quien reenvía o ''), IM (imágenes ya publicadas por la app), att (adjuntos de la app). */
function crep_armar($sid, $s, $r, $o = []) {
    require_once __DIR__ . '/correo.php'; // 1.9.82: enlaces firmados a las fotos (correo_foto_url)
    $BM = crep_marca(); $hist = crep_historial($sid, $r); $nH = count($hist); $reenvio = (string) ($o['reenvio'] ?? '');
    $c = (array) ($s['conductor'] ?? []); $c2 = (array) ($s['conductor2'] ?? []); $ocultar = ($BM['ocultar'] ?? true) !== false && !((($r['estado'] ?? '') === 'entregado' || crep_es_fin($r)) && crep_doc_tpl('cum') !== 'clasico'); $ocTel = !empty($BM['ocultarTel']); // 1.9.74: el cumplido nuevo lleva el documento del chofer y los custodios (con él cobran)
    /* 1.9.60: «ocultar» quita los documentos; los teléfonos se muestran (con botones de contacto) salvo «ocultarTel» */
    if ($ocultar) { $c['cedula'] = ''; $c2['cedula'] = ''; }
    if ($ocTel) { $c['tel'] = ''; $c2['tel'] = ''; }
    $esc = []; if (empty($s['sinEscolta'])) foreach (['escolta', 'escolta2'] as $k) if (!empty($s[$k]['nombre'])) $esc[] = $s[$k];
    $m = !empty($r['coords']) ? crep_mapa_url($r['ubicacion'] ?? '', $r['coords']) : '';
    $est = CREP_ESTADOS[$r['estado'] ?? ''] ?? (string) ($r['estado'] ?? ''); $X = crep_extras($r);
    $chofer = function ($c) { $x = []; if (!empty($c['cedula'])) $x[] = 'Doc. ' . $c['cedula']; if (!empty($c['tel'])) $x[] = $c['tel']; if (!empty($c['empresa'])) $x[] = $c['empresa']; return (string) ($c['nombre'] ?? '') . ($x ? ' · ' . implode(' · ', $x) : ''); };
    $personas = []; foreach ([[$c, 'conductores', 'conId', 'Chofer'], [$c2, 'conductores', 'conId', 'Chofer 2']] as [$pp, $col, $idk, $rol]) if (!empty($pp['nombre'])) $personas[] = ['rol' => $rol, 'p' => $pp, 'col' => $col, 'id' => (string) ($pp[$idk] ?? '')];
    foreach ($esc as $i => $pp) $personas[] = ['rol' => count($esc) > 1 ? 'Custodio ' . ($i + 1) : 'Custodio', 'p' => array_merge($pp, $ocTel ? ['tel' => ''] : [], $ocultar ? ['cedula' => ''] : []), 'col' => 'escoltas', 'id' => (string) ($pp['escId'] ?? '')];
    $placa = (string) ($s['placa'] ?? '') . (!empty($s['marca']) ? ' · ' . $s['marca'] : '');
    $lines = [['Hora exacta', crep_hora_exacta($r['t'] ?? '')], ['Estado', $est], ['Ubicación', ($r['ubicacion'] ?? '') . (!empty($r['coords']) ? ' (' . $r['coords'] . ')' : '')], ['Novedad', crep_nov_txt($r) ?: 'Sin novedad']];
    if ($X) $lines[] = ['Datos reportados', implode(' · ', $X)];
    $ruta = (crep_abr($s['origen'] ?? '') ? crep_abr($s['origen'] ?? '') . ' ' : '') . (($s['origen'] ?? '') ?: '—') . ' → ' . (crep_abr($s['destino'] ?? '') ? crep_abr($s['destino'] ?? '') . ' ' : '') . (($s['destino'] ?? '') ?: '—');
    $lines = array_merge($lines, [['Reportado por', crep_quien($r)], ['Empresa', ($s['cliente'] ?? '') ?: '—'], ['Servicio', (string) ($s['numero'] ?? '')], ['Ruta', $ruta], ['Placa', $placa],
        [!empty($c2['nombre']) ? 'Choferes' : 'Chofer', $chofer($c) . (!empty($c2['nombre']) ? ' / ' . $chofer($c2) : '')],
        [count($esc) > 1 ? 'Custodios' : 'Custodio', $esc ? implode(' / ', array_map(fn($x) => ($x['nombre'] ?? '') . ' · ' . (!empty($x['armado']) ? 'Armado' : 'No armado') . (!empty($x['vehiculo']) || !empty($x['tipoVeh']) ? ' · ' . (($x['tipoVeh'] ?? '') === 'carro' ? 'Carro' : 'Moto') . (!empty($x['vehiculo']) ? ' ' . $x['vehiculo'] : '') : '') . (!$ocTel && !empty($x['tel']) ? ' · ' . $x['tel'] : ''), $esc)) : 'Sin custodio'],
        ['Precintos', implode(', ', (array) ($s['precintos'] ?? []))]]);
    $crit = ($r['estado'] ?? '') === 'novedad' || crep_nov_estado($r['novedadTipo'] ?? '') === 'novedad';
    $text = (!empty($BM['nombre']) ? mb_strtoupper($BM['nombre']) . "\n" : '') . ($crit ? "⚠ ALERTA: NOVEDAD CRÍTICA\n\n" : '') . ($reenvio !== '' ? 'REENVÍO por ' . $reenvio . ' · ' . crep_hora_exacta(gmdate('c')) . "\n\n" : '')
        . 'REPORTE DE UBICACIÓN · ' . (!empty($s['cliente']) ? $s['cliente'] . ' · ' : '') . ($s['placa'] ?? '') . "\n\n" . implode("\n", array_map(fn($l) => $l[0] . ': ' . $l[1], $lines)) . ($m ? "\nMapa: " . $m : '')
        . "\n\nHISTORIAL COMPLETO DEL SERVICIO (" . $nH . " reportes, del más reciente al más antiguo)\n"
        . implode("\n", array_map(fn($h, $k) => "\n" . ($nH - $k) . '. ' . crep_hora_exacta($h['t'] ?? '') . "\n   Ubicación: " . (($h['ubicacion'] ?? '') ?: '—') . (!empty($h['coords']) ? ' (' . $h['coords'] . ')' : '') . "\n   Estado: " . (CREP_ESTADOS[$h['estado'] ?? ''] ?? (($h['estado'] ?? '') ?: '—')) . "\n   Novedad: " . (crep_nov_txt($h) ?: 'Sin novedad') . (crep_extras($h) ? "\n   Datos: " . implode(' · ', crep_extras($h)) : '') . "\n   Operador: " . (($h['porNombre'] ?? '') ?: '—'), $hist, array_keys($hist)));
    $EC = ['programado' => '#56626e', 'cargue' => '#56626e', 'ruta' => '#1d5fa8', 'detenido' => '#9a5b00', 'novedad' => '#b3261e', 'entregado' => '#1f7a4d']; $col = $EC[$r['estado'] ?? ''] ?? '#56626e';
    $NIV = ['crit' => ['#fbe4e2', '#b3261e', 'Crítica'], 'prec' => ['#fdf0d6', '#8a5a00', 'Precaución'], 'ok' => ['#e3f3ea', '#1f7a4d', 'Normal']]; [$nbg, $nfg, $nlab] = $NIV[crep_nivel($r)];
    $CL = (array) ($BM['colores'] ?? []); $hx = fn($v) => is_string($v) && preg_match('/^#[0-9a-f]{6}$/i', $v);
    $BC = $hx($CL['accent'] ?? '') ? $CL['accent'] : ($hx($BM['color'] ?? '') ? $BM['color'] : '#e08a00'); $BK = $hx($CL['bar'] ?? '') ? $CL['bar'] : '#16202b';
    $BKI = crep_tinta($BK); $BCt = crep_ajusta($BC, $BK, 3); $BPr = crep_ajusta('#ffd08a', $BK, 4.5); $BSp = crep_ajusta('#ffb4ab', $BK, 3.5); $BLk = crep_ajusta('#94a2b0', $BK, 3.5); $BLn = crep_ajusta('#2f3b48', $BK, 1.3);
    $ini = null; foreach (array_reverse($hist) as $h) if (!$ini && (($h['novedadTipo'] ?? '') === 'Inicio de ruta' || ($h['estado'] ?? '') === 'ruta')) $ini = $h['t'] ?? null;
    $ini = $ini ?: ($s['creado'] ?? null);
    $mins = $ini ? max(0, (int) round((strtotime((string) ($r['t'] ?? '')) - strtotime((string) $ini)) / 60)) : null; $dur = $mins === null ? '—' : intdiv($mins, 60) . ' h ' . ($mins % 60) . ' min';
    $precRoto = false; foreach ($hist as $h) if (($h['novedadTipo'] ?? '') === 'Precinto roto o alterado') $precRoto = true;
    $P = array_values((array) ($s['precintos'] ?? [])); $npre = count($P);
    $cap = 'style="font-size:11px;letter-spacing:1px;color:#5b6876;font-weight:bold;text-transform:uppercase"';
    $tipoE = (($r['estado'] ?? '') === 'entregado' || crep_es_fin($r)) ? 'fin' : ((crep_es_ini($r) || ($nH <= 1 && !crep_antes_salida($r))) && $reenvio === '' ? 'ini' : '');
    $fq = (int) ($s['frecuencia'] ?? 0); $fqT = $fq ? ($fq >= 60 ? ($fq / 60) . ($fq === 60 ? ' hora' : ' horas') : $fq . ' minutos') : '';
    $A0 = crep_ciudad($s['origen'] ?? ''); $B0 = crep_ciudad($s['destino'] ?? '');
    $especial = $tipoE === '' ? '' : '<tr><td class="rw" style="padding:32px 24px;background:' . ($tipoE === 'fin' ? '#1f7a4d' : $BK) . ';color:' . ($tipoE === 'fin' ? '#ffffff' : $BKI) . ';text-align:center"><div class="eh1" style="font-size:22px;letter-spacing:3px;font-weight:bold;opacity:.9">' . ($tipoE === 'fin' ? 'CARGA ENTREGADA' : 'INICIO DE SERVICIO') . '</div><div class="eh2" style="font-size:26px;font-weight:bold;margin-top:12px">' . crep_e($A0) . ' &rarr; ' . crep_e($B0) . '</div></td></tr>'
        . '<tr><td class="rw ebd" style="padding:20px 24px;font-size:17px;line-height:1.6">' . ($tipoE === 'ini'
            ? 'Le informamos que el servicio de <b>' . crep_e(($s['cliente'] ?? '') ?: 'su empresa') . '</b> con la guía <b>' . crep_e($s['numero'] ?? '') . '</b>, camión placa <b>' . crep_e($s['placa'] ?? '') . '</b>' . (!empty($s['carga']) ? ' y carga <b>' . crep_e($s['carga']) . '</b>' : '') . ', inició su recorrido desde <b>' . crep_e($A0) . '</b> hacia <b>' . crep_e($B0) . '</b> el ' . crep_e(crep_hora_exacta($ini ?: ($r['t'] ?? ''))) . '.<br><br>' . ($fqT ? 'Recibirá un <b>reporte de ubicación cada ' . $fqT . '</b> hasta la entrega.' : 'Recibirá reportes de ubicación durante todo el recorrido hasta la entrega.')
            : 'Le confirmamos que la carga de <b>' . crep_e(($s['cliente'] ?? '') ?: 'su empresa') . '</b> con la guía <b>' . crep_e($s['numero'] ?? '') . '</b> (placa <b>' . crep_e($s['placa'] ?? '') . '</b>) <b>llegó a su destino</b> en ' . crep_e($B0) . ' el ' . crep_e(crep_hora_exacta($r['t'] ?? '')) . '.<br><br>Tiempo total del recorrido: <b>' . crep_e($dur) . '</b> · Reportes enviados: <b>' . $nH . '</b>' . ($npre ? ' · Precintos: <b style="color:' . ($precRoto ? '#b3261e' : '#1f7a4d') . '">' . ($precRoto ? 'con novedad' : 'sin novedad') . '</b>' : '') . '.') . '</td></tr>';
    $a = crep_abr($s['origen'] ?? ''); $b = crep_abr($s['destino'] ?? '');
    $rutaAbr = ($a || $b) ? '<div style="margin-top:6px;font:bold 20px Arial,sans-serif;letter-spacing:2px;color:' . $BKI . '">' . crep_e($a ?: '···') . ' <span style="color:' . $BCt . ';font-weight:normal">&rarr;</span> ' . crep_e($b ?: '···') . '</div>' : '';
    $sello = '<span style="display:inline-block;border:1px dashed ' . $BCt . ';color:' . $BPr . ';font:bold 16px Arial,Helvetica,sans-serif;letter-spacing:.4px;padding:4px 10px;border-radius:4px;margin:3px 6px 0 0">';
    $chips = $X ? '<tr><td style="padding:0 16px 16px"><div ' . $cap . '>Datos reportados</div>' . implode('', array_map(fn($x) => '<span style="display:inline-block;background:#f4f6f8;border:1px solid #d5dce3;border-radius:6px;padding:4px 9px;margin:4px 6px 0 0;font-size:13px;color:#16202b">' . crep_e($x) . '</span>', $X)) . '</td></tr>' : '';
    $resumen = ''; foreach ([['Inicio de ruta', crep_e($ini ? crep_fecha($ini, 'd/m/Y h:i a') : '—'), '#16202b'], ['Tiempo en ruta', crep_e($dur), '#16202b'], ['Reportes enviados', (string) $nH, '#16202b'], ['Estado de los precintos', $npre ? ($precRoto ? 'Con novedad' : 'Sin novedad') : 'Sin precintos', $precRoto ? '#b3261e' : '#1f7a4d']] as $k)
        $resumen .= '<td class="rs4" width="25%" valign="top" style="padding:10px 6px;text-align:center;width:25%"><div style="font-size:11px;color:#5b6876">' . $k[0] . '</div><div style="font-weight:bold;font-size:14px;color:' . $k[2] . '">' . $k[1] . '</div></td>';
    $datos = ''; $DL = array_values(array_filter(array_slice($lines, $X ? 5 : 4), fn($l) => !in_array($l[0], ['Empresa', 'Servicio', 'Ruta', 'Precintos', 'Reportado por'], true) && !preg_match('/^(Chofer|Choferes|Custodio|Custodios)$/', $l[0]))); $DL[] = ['Reportado por', crep_quien($r)]; $nD = count($DL);
    foreach ($DL as $i => $l) { $bd = $i < $nD - 1 ? 'border-bottom:1px solid #e3e8ed' : '';
        if ($l[0] === 'Placa') { $pp = explode(' · ', (string) $l[1]); $v = '<span style="display:inline-block;background:#eef1f5;border:1px solid #d5dce3;color:#16202b;font:bold 14px Arial,Helvetica,sans-serif;letter-spacing:.3px;padding:2px 8px;border-radius:4px">' . crep_e($pp[0]) . '</span>' . (count($pp) > 1 ? ' <span style="font-size:13px;color:#5b6876">' . crep_e(implode(' · ', array_slice($pp, 1))) . '</span>' : ''); }
        elseif (preg_match('/^(Chofer|Custodio|Escolta)/', $l[0])) $v = implode('<br>', array_map(function ($pp) { $q = explode(' · ', $pp); return '<b style="font-size:14px">' . crep_e($q[0]) . '</b>' . (count($q) > 1 ? ' <span style="color:#5b6876;font-size:12px">· ' . crep_e(implode(' · ', array_slice($q, 1))) . '</span>' : ''); }, explode(' / ', (string) $l[1])));
        else $v = '<b style="font-size:14px">' . crep_e($l[1]) . '</b>';
        $datos .= '<tr><td class="dl" style="padding:9px 10px;font-size:11px;letter-spacing:.6px;text-transform:uppercase;color:#5b6876;width:34%;vertical-align:middle;' . $bd . '">' . crep_e($l[0]) . '</td><td class="dv" style="padding:9px 10px;vertical-align:middle;' . $bd . '">' . $v . '</td></tr>'; }
    $equipo = crep_equipo($personas, (string) ($s['numero'] ?? ''), (string) ($s['placa'] ?? ''));
    /* 1.9.60: manifiesto de carga */
    $ML = array_values(array_filter((array) ($s['manifiesto'] ?? []), fn($x) => is_array($x) && trim((string) ($x['desc'] ?? '')) !== ''));
    if ($ML) { $tc = 0; $tp = 0; $fm = ''; foreach ($ML as $x) { $tc += (float) ($x['cant'] ?? 0); $tp += (float) ($x['peso'] ?? 0);
            $fm .= '<tr><td style="padding:6px 8px;border-bottom:1px solid #e3e8ed;font-size:13px">' . crep_e($x['desc']) . '</td><td style="padding:6px 8px;border-bottom:1px solid #e3e8ed;font-size:13px;text-align:right;white-space:nowrap">' . crep_e(($x['cant'] ?? '') . (!empty($x['unidad']) ? ' ' . $x['unidad'] : '')) . '</td><td style="padding:6px 8px;border-bottom:1px solid #e3e8ed;font-size:13px;text-align:right;white-space:nowrap">' . crep_e(isset($x['peso']) && $x['peso'] !== null && $x['peso'] !== '' ? $x['peso'] . ' kg' : '') . '</td></tr>'; }
        $datos .= '<tr><td colspan="2" style="padding:10px"><div style="font-size:11px;letter-spacing:.6px;text-transform:uppercase;color:#5b6876;font-weight:bold;margin-bottom:4px">Manifiesto de carga · ' . count($ML) . ' renglones' . ($tp ? ' · ' . round($tp, 2) . ' kg' : '') . '</div><table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse">' . $fm . '</table></td></tr>'; }
    /* reportes anteriores: columnas fluidas (lado a lado en el computador, apiladas en el celular) */
    $anteriores = '';
    if ($nH > 1) {
        $W = [104, 118, 238, 238, 132]; $LB = ['Nivel', 'Fecha y hora', 'Ubicación', 'Novedad', 'Reportó'];
        $fila = function ($celdas, $extra, $cls = '') use ($W) { $o = '<!--[if mso]><table role="presentation" width="830" cellpadding="0" cellspacing="0"><tr><![endif]-->';
            foreach ($celdas as $i => $cc) { $fijo = $i < 2; $o .= '<!--[if mso]><td width="' . $W[$i] . '" valign="top"><![endif]--><div class="hc' . ($fijo ? ' hcf' : '') . '" style="display:inline-block;vertical-align:top;box-sizing:border-box;' . ($fijo ? 'width:' . $W[$i] . 'px' : 'width:100%;max-width:' . $W[$i] . 'px') . ';padding:5px 6px;font-size:13px;line-height:1.4;text-align:left">' . $cc . '</div><!--[if mso]></td><![endif]-->'; }
            return '<div class="hr' . ($cls ? ' ' . $cls : '') . '"' . $extra . '>' . $o . '<!--[if mso]></tr></table><![endif]--></div>'; };
        $lab = fn($i) => '<div class="lbm" style="display:none;font-size:10px;font-weight:bold;letter-spacing:.4px;color:#5b6876;text-transform:uppercase;margin-bottom:1px">' . $LB[$i] . '</div>';
        $anteriores = $fila(array_map(fn($t) => '<span style="font-size:10px;font-weight:bold;letter-spacing:.5px;color:#5b6876;text-transform:uppercase">' . $t . '</span>', $LB), ' style="display:none;font-size:0;border-bottom:2px solid #16202b;padding-left:10px"', 'h5h');
        foreach (array_slice($hist, 1) as $h) {
            $lv = crep_nivel($h); $tg = crep_es_fin($h) ? ['ENTREGADO', '#1f7a4d', '#ffffff', '#1f7a4d'] : (crep_es_ini($h) ? ['INICIO', '#1d5fa8', '#ffffff', '#1d5fa8'] : ($lv === 'crit' ? ['CRÍTICA', '#b3261e', '#ffffff', '#b3261e'] : ($lv === 'prec' ? ['PRECAUCIÓN', '#f2c200', '#1b1200', '#d4a800'] : ['NORMAL', '#ffffff', '#16202b', '#9aa5b1'])));
            $mu = !empty($h['coords']) ? crep_mapa_url('', $h['coords']) : ''; // 1.9.72: mapa solo con ubicación adjunta (antes buscaba el texto)
            $anteriores .= $fila([
                '<span style="display:inline-block;background:' . $tg[1] . ';color:' . $tg[2] . ';border:1px solid ' . $tg[3] . ';font-size:10px;font-weight:bold;letter-spacing:.5px;padding:2px 6px;border-radius:3px">' . $tg[0] . '</span>',
                '<span style="color:#16202b;font-weight:bold">' . crep_e(crep_fecha($h['t'] ?? '', 'd/m/Y')) . '</span><br><span style="color:#5b6876">' . crep_e(crep_fecha($h['t'] ?? '', 'h:i a')) . '</span>',
                $lab(2) . '<b>' . crep_e(($h['ubicacion'] ?? '') ?: '—') . '</b>' . ($mu && !empty($h['coords']) ? '<br><a href="' . crep_e($mu) . '" style="color:#1d5fa8;font-size:12px;font-weight:bold">Ver ubicación →</a>' : ''),
                $lab(3) . crep_e(crep_nov_txt($h) ?: 'Sin novedad') . ((isset($h['vel']) && $h['vel'] !== null) || !empty($h['km']) ? '<br><span style="font-size:11px;color:#5b6876">' . crep_e(implode(' · ', array_filter([isset($h['vel']) && $h['vel'] !== null ? $h['vel'] . ' km/h' : '', (string) ($h['km'] ?? '')]))) . '</span>' : ''),
                $lab(4) . '<span style="font-size:12px;color:#5b6876">' . crep_e(crep_quien($h)) . '</span>'
            ], ' style="font-size:0;border-bottom:1px solid #e3e8ed;border-left:4px solid ' . $tg[3] . ';padding:4px 0 4px 6px;margin-top:2px"');
        }
        $anteriores = '<tr><td class="rw" style="padding:14px 20px"><div style="font-size:15px;font-weight:bold;margin-bottom:8px;padding-bottom:6px;border-bottom:2px solid #16202b">Reportes anteriores (' . ($nH - 1) . ')</div>' . $anteriores . '</td></tr>';
    }
    $IM = isset($o['IM']) && is_array($o['IM']) ? $o['IM'] : crep_imgs_servidor($s, $r, $tipoE);
    // 1.9.82: en el cumplido, la firma y la foto de la entrega salen siempre (antes solo si estaban marcadas como públicas)
    if ($tipoE === 'fin') { $IM = is_array($IM) ? $IM : ['tk' => '', 'mapa' => '', 'qr' => ''];
        if (empty($IM['firma']) && preg_match('/^[a-f0-9]{32}$/', (string) ($r['firma'] ?? ''))) $IM['firma'] = correo_foto_url($r['firma']);
        if (empty($IM['foto'])) foreach ((array) ($r['fotos'] ?? []) as $x) if (preg_match('/^[a-f0-9]{32}$/', (string) $x) && $x !== ($r['firma'] ?? '')) { $IM['foto'] = correo_foto_url($x); break; } }
    $lic = !function_exists('licencia_funcion') || licencia_funcion('enlace_publico');
    $imgs = $IM ? ((!empty($IM['mapa']) ? '<tr><td class="rw" style="padding:10px 20px"><img src="' . crep_e($IM['mapa']) . '" width="840" alt="Ruta del servicio" style="width:100%;max-width:840px;height:auto;border-radius:8px;display:block;border:1px solid #d5dce3"></td></tr>' : '') . crep_firma($r, $IM)
        . ($lic && !empty($IM['tk']) ? '<tr><td class="rw" style="padding:4px 20px 10px;text-align:center"><a href="' . crep_e(url_base() . 'seguimiento.html?t=' . $IM['tk']) . '" style="display:inline-block;background:#1d5fa8;color:#ffffff;text-decoration:none;font-weight:bold;padding:11px 18px;border-radius:6px;font-size:15px">' . ($tipoE === 'fin' ? 'Ver prueba de entrega y calificar →' : 'Seguir mi carga en vivo →') . '</a></td></tr>' : '')
        . (!empty($IM['qr']) && $lic ? '<tr><td class="rw" style="padding:6px 20px 14px;text-align:center"><img src="' . crep_e($IM['qr']) . '" width="150" height="150" alt="Código QR de la prueba de entrega" style="display:inline-block"><div style="font-size:12px;color:#5b6876">Escanee el código para ver la prueba de entrega (firma, fotos y quien recibió).</div></td></tr>' : '')) : '';
    /* adjuntos: los de la app o las fotos del reporte que guarda el servidor */
    $att = isset($o['att']) && is_array($o['att']) ? $o['att'] : [];
    // 1.9.82: si la app no pudo bajar las fotos (lista vacía), se adjuntan las que guardó el servidor
    /* 1.9.85: si las fotos ya están en el servidor se adjuntan esas (con el sello de lugar, hora y quién); las de la app vienen sin sello */
    $guard = []; if (!function_exists('tgs_foto_bytes')) require_once __DIR__ . '/tg_sala.php';
    foreach (array_slice((array) ($r['fotos'] ?? []), 0, 6) as $i => $f) { if (!preg_match('/^[a-f0-9]{32}$/', (string) $f) || $f === ($r['firma'] ?? '')) continue; $bb = tgs_foto_bytes($f); if ($bb) $guard[] = ['filename' => preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($s['placa'] ?? 'foto')) . '_' . crep_fecha($r['t'] ?? '', 'YmdHis') . '_foto' . ($i + 1) . '.jpg', 'mimeType' => 'image/jpeg', 'content' => base64_encode($bb)]; }
    if ($guard) $att = $guard;
    if (!$att) { if (!function_exists('tgs_foto_bytes')) require_once __DIR__ . '/tg_sala.php'; foreach (array_slice((array) ($r['fotos'] ?? []), 0, 6) as $i => $f) { $bb = tgs_foto_bytes($f); if ($bb) $att[] = ['filename' => preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($s['placa'] ?? 'foto')) . '_' . crep_fecha($r['t'] ?? '', 'YmdHis') . '_foto' . ($i + 1) . '.jpg', 'mimeType' => 'image/jpeg', 'content' => base64_encode($bb)]; } }
    $nA = count($att);
    /* 1.9.85: por Telegram la firma de quien recibe va como foto (en el correo ya va dentro del mensaje) */
    $tgAtt = $att; if (preg_match('/^[a-f0-9]{32}$/', (string) ($r['firma'] ?? ''))) { if (!function_exists('tgs_foto_bytes')) require_once __DIR__ . '/tg_sala.php'; $fb = tgs_foto_bytes($r['firma']); if ($fb) $tgAtt[] = ['filename' => 'firma.png', 'mimeType' => (strncmp($fb, "\x89PNG", 4) === 0 ? 'image/png' : 'image/jpeg'), 'content' => base64_encode($fb)]; }
    // 1.9.82: las fotos del reporte se ven dentro del correo (además de ir adjuntas); la firma no se repite como foto
    $fIds = array_values(array_filter(array_slice((array) ($r['fotos'] ?? []), 0, 6), fn($x) => preg_match('/^[a-f0-9]{32}$/', (string) $x) && $x !== ($r['firma'] ?? '')));
    $fUrls = array_values(array_filter(array_map('correo_foto_url', $fIds)));
    if ($tipoE === 'fin' && !empty($IM['foto'])) $fUrls = array_values(array_filter($fUrls, fn($u) => $u !== $IM['foto'])); // la foto de la entrega ya va arriba
    $fotos = $nA || $fUrls ? '<tr><td style="padding:4px 20px 12px"><div style="font-size:11px;letter-spacing:1px;color:#5b6876;font-weight:bold">FOTOS DEL REPORTE (' . (count($fUrls) ?: $nA) . ')</div>' . crep_galeria($fUrls) . ($nA ? '<div style="font-size:13px;margin-top:6px;color:#5b6876">📎 ' . $nA . ' foto' . ($nA > 1 ? 's adjuntas' : ' adjunta') . ' en tamaño original</div>' : '') . '</td></tr>' : '';
    /* 1.9.73: plantillas A, B y C (Marca → Diseño de documentos). La clásica sigue igual. */
    $tpl = crep_doc_tpl($tipoE === 'fin' ? 'cum' : 'nov');
    if ($tpl !== 'clasico') {
        $hx2 = fn($e) => ['hora' => crep_fhora($e['t'] ?? ''), 'dia' => crep_fdia($e['t'] ?? ''), 'ubic' => (string) ($e['ubicacion'] ?? ''), 'nov' => (string) (($e['novedadTipo'] ?? '') ?: (crep_es_fin($e) ? 'Entregado' : 'Sin novedad')), 'tag' => crep_tag($e), 'fuente' => crep_fuente($e), 'mapa' => !empty($e['coords']) ? crep_mapa_url('', $e['coords']) : '', 'r' => $e];
        $PP = []; $EP = (array) ($s['paradasEst'] ?? []);
        foreach (array_values((array) ($s['paradasP'] ?? [])) as $i => $pp) { if (!is_array($pp) || trim((string) ($pp['n'] ?? '')) === '') continue; $e = (array) ($EP[$i] ?? []); $mx = (int) ($pp['min'] ?? 0);
            $hm = fn($ms) => crep_fecha(gmdate('c', (int) ($ms / 1000)), 'g:i a');
            if (!empty($e['llego'])) { $mm = (int) round(((!empty($e['salio']) ? (int) $e['salio'] : (int) (microtime(true) * 1000)) - (int) $e['llego']) / 60000); $exc = $mx && $mm > $mx;
                $PP[] = ['n' => (string) $pp['n'], 't' => 'Llegó ' . $hm($e['llego']) . (!empty($e['salio']) ? ' · salió ' . $hm($e['salio']) : ' · en la parada'), 'd' => $mm . ' min' . ($exc ? ' · +' . ($mm - $mx) : ''), 'c' => $exc ? '#8a5a00' : '#1f7a4d']; }
            else $PP[] = ['n' => (string) $pp['n'], 't' => (!empty($pp['hora']) ? 'Prevista ' . $pp['hora'] : 'Pendiente') . ($mx ? ' · ' . $mx . ' min' : ''), 'd' => 'Pendiente', 'c' => '#5b6876']; }
        $rinfo = crep_ruta_info($s); $kmReal = null; // 1.9.74: km planificados (catálogo o estimación) y recorridos (recorrido real)
        if ($tipoE === 'fin') { try { require_once __DIR__ . '/gps.php'; $kmReal = crep_km_real(gps_recorrido_servicio($sid, 2000)); } catch (Throwable $e) {} }
        $lgId = strtolower((string) ($BM['logo'] ?? '')); $nomE = (string) (($BM['nombre'] ?? '') ?: 'Sala de control');
        $M = ['BM' => $BM, 'empresa' => $nomE, 'razon' => (string) ($BM['razon'] ?? ''), 'conf' => (string) ($BM['conf'] ?? ''), 'logo' => preg_match('/^[a-f0-9]{32}$/', $lgId) ? url_base() . 'api/index.php?r=logo&v=' . $lgId : '',
            'ini2' => strtoupper(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', trim($nomE)), 0, 2)))),
            'BC' => $BC, 'BK' => $BK, 'BKI' => $BKI, 'BCt' => $BCt, 'BCi' => crep_tinta($BC), 'guia' => (string) ($s['numero'] ?? ''), 't' => (string) ($r['t'] ?? ''), 'fecha' => crep_fcorta($r['t'] ?? ''),
            'tipo' => $tipoE, 'nivel' => crep_nivel($r), 'tagAct' => crep_tag($r), 'crit' => $crit, 'novTipo' => ($ESP = crep_espera($r, $s)) ? $ESP['tit'] : (string) ($r['novedadTipo'] ?? ''), 'novDet' => $ESP ? $ESP['det'] . (trim((string) ($r['novedad'] ?? '')) !== '' ? ' ' . $r['novedad'] : '') : (string) ($r['novedad'] ?? ''), 'novTxt' => crep_nov_txt($r),
            'abrO' => $a, 'abrD' => $b, 'oCorta' => $A0 ?: '—', 'dCorta' => $B0 ?: '—', 'rutaTxt' => implode(' · ', array_filter([($a || $b) ? ($A0 ?: '—') . ' → ' . ($B0 ?: '—') : '', (string) ($s['cliente'] ?? '')])), // sin abreviaturas la ruta grande ya muestra las ciudades
            'paso' => (crep_es_fin($r) || ($s['estado'] ?? '') === 'entregado') ? 3 : ((crep_es_ini($r) || empty($s['inicioRuta'])) ? 1 : 2),
            'ubic' => (string) ($r['ubicacion'] ?? ''), 'fuente' => crep_fuente($r), 'mapLink' => $m,
            'mapa' => (string) (($IM['mapa'] ?? '') ?: ''), 'firma' => (string) (($IM['firma'] ?? '') ?: ''), 'foto' => (string) (($IM['foto'] ?? '') ?: ''), 'seg' => ($lic && !empty($IM['tk'])) ? url_base() . 'seguimiento.html?t=' . $IM['tk'] : '',
            'recibe' => (string) (($r['recibeNombre'] ?? '') ?: ($r['recibe'] ?? '')), 'recibeDoc' => trim(($r['recibeDocTipo'] ?? '') . ' ' . ($r['recibeDoc'] ?? '')),
            'datos' => array_values(array_filter([['Camión', $placa], ['Precintos', $P ? implode(', ', $P) : 'Sin precinto'], ['Cliente', (string) ($s['cliente'] ?? '')], $tipoE !== 'fin' && ($eta = crep_eta_ts($s)) ? ['Llegada estimada', crep_fcorta(gmdate('c', $eta))] : ['Inicio de ruta', $ini ? crep_fcorta($ini) : '']], fn($d) => trim((string) $d[1]) !== '')),
            'kpis' => array_values(array_filter([['Duración', $dur], $kmReal ? ['Recorrido', $kmReal . ' km'] : null, ['Reportes', (string) $nH], ['Precintos', $npre ? ($precRoto ? 'Con novedad' : 'Intactos') : 'Sin precintos']])),
            'kmPlan' => $rinfo['km'], 'kmReal' => $kmReal, 'personas' => crep_personas_contacto($personas, crep_doc_opc('tel')), 'placa' => (string) ($s['placa'] ?? ''),
            'iniTxt' => $ini ? crep_fcorta($ini) : '', 'etaTxt' => ($eta2 = crep_eta_ts($s)) ? crep_fcorta(gmdate('c', $eta2)) : '', 'avance' => crep_avance($s),
            'kmTxt' => $rinfo['km'] ? $rinfo['km'] . ' km' : '',
            'eslogan' => (string) (($BM['eslogan'] ?? '') ?: 'Sala de control 24 h'), 'fechaDia' => crep_fdia($r['t'] ?? ''), 'fechaHora' => crep_fhora($r['t'] ?? ''),
            'pdfCum' => ($lic && !empty($IM['tk']) && $tipoE === 'fin') ? url_base() . 'seguimiento.html?t=' . $IM['tk'] . '&imprimir=cumplido' : '',
            'equipo' => crep_equipo($personas, (string) ($s['numero'] ?? ''), (string) ($s['placa'] ?? ''), crep_doc_opc('tel')), 'paradas' => $PP,
            'hist' => array_map($hx2, array_slice($hist, 1)), 'histTodo' => array_map($hx2, $hist), 'reenvio' => $reenvio, 'nAdj' => $nA, 'fUrls' => $fUrls, 'sala' => crep_sala_nombres($hist), 'soloLogo' => (($BM['cabecera'] ?? '') === 'logo'), 'baja' => url_base() . 'api/index.php?r=baja'];
        $html = crep_tpl_html($tpl, $M);
    } else {
        $html = '<style>@media only screen and (min-width:621px){.h5h{display:block!important}.fc{display:table-cell!important;width:50%!important}}@media only screen and (max-width:620px){.hx{font-size:14px!important}.ub{font-size:16px!important}.bmaps{display:block!important;text-align:center!important;box-sizing:border-box!important;width:100%!important;padding:11px 12px!important}.eh1{font-size:12px!important;letter-spacing:2px!important}.eh2{font-size:15px!important;margin-top:8px!important}.ebd{font-size:15px!important}.rw{padding-left:12px!important;padding-right:12px!important}.rt td{font-size:12px!important}.rs4{display:inline-block!important;width:50%!important;box-sizing:border-box}.h5h{display:none!important}.hc{display:block!important;width:auto!important;max-width:none!important;padding:3px 8px!important}.hcf{display:inline-block!important;width:42%!important}.hcf+.hcf{width:56%!important;text-align:right!important}.lbm{display:block!important}.hr{padding-top:6px!important;padding-bottom:6px!important}.egl{display:block!important;width:100%!important}.egc{display:block!important;width:100%!important;text-align:left!important;padding-top:12px!important}.ew{padding:0!important;background-color:#ffffff!important}.et{border-radius:0!important;max-width:100%!important}.dl,.dv{display:block!important;width:auto!important}.dl{border-bottom:0!important;padding-bottom:0!important;padding-top:10px!important}.dv{padding-top:2px!important}.eqc{display:block!important;width:100%!important;padding:0 0 8px!important}}</style>'
        . '<div class="ew" style="background:#e9edf1;padding:12px 4px;font-family:Arial,Helvetica,sans-serif;color:#16202b;width:100%;box-sizing:border-box;overflow-wrap:anywhere;word-break:break-word"><table class="et" width="100%" cellpadding="0" cellspacing="0" style="width:100%;max-width:880px;margin:0 auto;background:#ffffff;border-collapse:collapse;border-radius:10px;overflow:hidden;table-layout:fixed">'
        . crep_cabecera($BM, $BC, $BK, $BCt, (string) ($s['numero'] ?? ''), $nH)
        . $especial . $imgs . ($reenvio !== '' ? '<tr><td style="background:#e2edf9;color:#1d5fa8;padding:8px 20px;font-weight:bold;font-size:13px">REENVÍO · ' . crep_e($reenvio) . ' · ' . crep_e(crep_hora_exacta(gmdate('c'))) . '</td></tr>' : '')
        . ($crit ? '<tr><td style="background:#b3261e;color:#ffffff;padding:11px 20px;font-size:15px;font-weight:bold;letter-spacing:.5px">⚠ ALERTA · NOVEDAD CRÍTICA · requiere atención</td></tr>' : '')
        . '<tr><td class="rw" style="padding:16px 20px 4px"><div ' . $cap . '>Preparado para</div><div style="font-size:20px;font-weight:bold;color:#1d5fa8">' . crep_e(($s['cliente'] ?? '') ?: '—') . '</div></td></tr>'
        . '<tr><td class="rw" style="padding:10px 20px"><table width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #d5dce3;border-collapse:separate;border-radius:8px">'
        . '<tr><td style="padding:14px 16px;background:' . $BK . ';border-radius:8px 8px 0 0"><span style="display:inline-block;background:' . $col . ';color:#fff;font-size:13px;font-weight:bold;padding:5px 12px;border-radius:999px;margin-left:6px;vertical-align:middle;text-transform:uppercase">' . crep_e($est) . '</span>'
            . $rutaAbr . '<div style="color:' . $BKI . ';opacity:.9;font-size:13px;margin-top:6px">' . crep_e((($s['origen'] ?? '') ?: '—') . ' → ' . (($s['destino'] ?? '') ?: '—')) . '</div>'
            . ($P ? '<div style="margin-top:10px;font-size:10px;letter-spacing:1px;color:' . $BPr . ';font-weight:bold">PRECINTOS</div><div style="margin-top:2px">' . implode('', array_map(fn($p) => $sello . crep_e($p) . '</span>', $P)) . '</div>' : '<div style="margin-top:6px;color:' . $BSp . ';font-size:12px;font-weight:bold">Sin precinto</div>') . '</td></tr>'
        . crep_pasos($s, $r)
        . '<tr><td style="padding:14px 16px 2px"><div ' . $cap . '>Hora exacta</div></td></tr><tr><td class="hx" style="padding:0 16px;font-size:18px;font-weight:bold;line-height:1.3">' . crep_e(crep_hora_exacta($r['t'] ?? '')) . '</td></tr>'
        . '<tr><td style="padding:12px 16px 2px"><div ' . $cap . '>Ubicación</div></td></tr><tr><td class="ub" style="padding:0 16px;font-size:20px;font-weight:bold;line-height:1.3">' . crep_e($r['ubicacion'] ?? '') . (!empty($r['coords']) ? ' <span style="font-size:12px;color:#5b6876;font-weight:normal">(' . crep_e($r['coords']) . ')</span>' : '') . '</td></tr>'
        . ($m ? '<tr><td style="padding:8px 16px"><a class="bmaps" href="' . crep_e($m) . '" style="display:inline-block;background:#1d5fa8;color:#ffffff;text-decoration:none;font-weight:bold;padding:9px 16px;border-radius:6px;font-size:14px">Ver en Google Maps →</a></td></tr>' : '')
        . '<tr><td style="padding:8px 16px 16px"><div style="background:' . $nbg . ';border-left:6px solid ' . $nfg . ';padding:12px 14px"><div style="font-size:11px;letter-spacing:1px;color:' . $nfg . ';font-weight:bold">NOVEDAD ' . mb_strtoupper($nlab) . '</div><div style="font-size:20px;font-weight:bold;color:' . $nfg . '">' . crep_e(($r['novedadTipo'] ?? '') ?: 'Sin novedad') . '</div>' . (!empty($r['novedad']) ? '<div style="font-size:15px;margin-top:4px;color:#16202b">' . crep_e($r['novedad']) . '</div>' : '') . '</div></td></tr>'
        . $chips . '</table></td></tr>'
        . '<tr><td class="rw" style="padding:4px 20px 12px"><table width="100%" cellpadding="0" cellspacing="0" style="background:#f3f6f9;border-radius:8px;table-layout:fixed"><tr>' . $resumen . '</tr></table></td></tr>'
        . $fotos . (($SN = crep_sala_nombres($hist)) ? '<tr><td style="padding:0 20px 12px">' . ct_sala(['sala' => $SN]) . '</td></tr>' : '')
        . '<tr><td class="rw" style="padding:10px 20px"><div style="font-size:15px;font-weight:bold;margin-bottom:8px;padding-bottom:6px;border-bottom:2px solid #16202b">Datos del servicio</div>' . $equipo . '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:separate;border-spacing:0;border:1px solid #e3e8ed;border-radius:6px">' . $datos . '</table></td></tr>'
        . $anteriores
        . '<tr><td style="background:' . $BK . ';color:' . $BKI . ';padding:18px 20px;font-size:12px;line-height:1.6"><div style="color:' . $BKI . ';font-weight:bold;font-size:14px">' . crep_e($BM['nombre'] ?? '') . '</div>'
        . crep_pie_contacto($BM, $BKI, $BPr)
        . '<div style="border-top:1px solid ' . $BLn . ';margin-top:10px;padding-top:10px;font-size:11px;color:' . $BLk . '">' . crep_e($BM['conf'] ?? '') . '<br>© ' . date('Y') . ' ' . crep_e(rtrim((string) (($BM['razon'] ?? '') ?: ($BM['nombre'] ?? '')), '.')) . '. Todos los derechos reservados.<br><a href="' . crep_e(url_base() . 'api/index.php?r=baja') . '" style="color:' . $BLk . ';font-size:11px;text-decoration:underline">Darse de baja de estos correos</a></div></td></tr>'
        . '</table></div>';
    }
    $html = str_replace('background:', 'background-color:', $html);
    $subject = $tipoE === 'fin' ? '✅ ¡Tu carga llegó a destino! · Guía ' . ($s['numero'] ?? '') . ' · ' . (!empty($s['cliente']) ? $s['cliente'] . ' · ' : '') . $B0
        : ($tipoE === 'ini' ? 'Vamos en camino con tu carga 🚛 · Guía ' . ($s['numero'] ?? '') . ' · ' . $A0 . ' → ' . $B0 . (!empty($s['cliente']) ? ' · ' . $s['cliente'] : '')
        : '[Guía ' . ($s['numero'] ?? '') . '] ' . ($reenvio !== '' ? 'REENVÍO · ' : '') . ($crit ? '⚠ ALERTA · ' : '') . '[' . $est . '] ' . (!empty($s['cliente']) ? $s['cliente'] . ' · ' : '') . ($s['placa'] ?? '') . ' · ' . (!empty($r['novedadTipo']) ? (($e2 = crep_espera($r, $s)) ? $e2['tit'] : $r['novedadTipo']) . ' · ' : '') . ($r['ubicacion'] ?? ''));
    // 1.9.80: asunto editable en «Correos del sistema» (vacío = el automático) y copias
    require_once __DIR__ . '/correos_editables.php'; $ck = $tipoE === 'fin' ? 'cumplido' : 'reporte';
    $subject = ce_txt($ck, 'asunto', 'es', $subject, ['guia' => (string) ($s['numero'] ?? ''), 'cliente' => (string) ($s['cliente'] ?? ''), 'evento' => (string) ($r['novedadTipo'] ?? $est), 'ruta' => $A0 . ' → ' . $B0, 'placa' => (string) ($s['placa'] ?? ''), 'empresa' => (string) ($BM['nombre'] ?? '')]);
    return ['subject' => $subject, 'body' => $text . ($nA ? "\n\nFotos adjuntas: " . $nA : ''), 'htmlBody' => $html, 'attachments' => $att, 'tgAdjuntos' => array_slice($tgAtt, 0, 7), 'coords' => (string) ($r['coords'] ?? ''), 'tipo' => $tipoE, 'filas' => $lines, 'mapa' => $m, 'clave' => $ck, 'cc' => ce_copias($ck)];
}
