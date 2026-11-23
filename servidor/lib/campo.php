<?php
/* 1.9.53: funciones de campo compartidas por Telegram y WhatsApp: navegar al destino (o a la salida), verificar el precinto
   y geocercas (zonas de riesgo y prohibidas del catálogo) calculadas en el servidor, con aviso a la sala. */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/docs.php';

function campo_ll($t) { if (!preg_match('/(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)/', (string) $t, $m)) return null; return [(float) $m[1], (float) $m[2]]; }
function campo_km($a, $b) { $r = M_PI / 180; $dl = ($b[0] - $a[0]) * $r; $dn = ($b[1] - $a[1]) * $r; $x = sin($dl / 2) ** 2 + cos($a[0] * $r) * cos($b[0] * $r) * sin($dn / 2) ** 2; return 6371 * 2 * asin(min(1, sqrt($x))); }
function campo_ciudad($c) { return trim(explode(' (', (string) $c)[0]); }

/* Destino de la navegación: punto exacto de entrega (o de salida, antes de salir). Devuelve [coords|null, texto, urlGoogle, urlWaze] */
function campo_nav($s, $salida = false) {
    $ll = $salida ? campo_ll($s['origenCoords'] ?? '') : (!empty($s['destExacto']) ? campo_ll($s['destCoords'] ?? '') : null);
    if (!$ll && !$salida) $ll = campo_ll($s['destCoords'] ?? '');
    $dir = $salida ? (trim((string) ($s['origenDir'] ?? '')) ?: campo_ciudad($s['origen'] ?? '')) : (trim((string) ($s['destDir'] ?? '')) ?: campo_ciudad($s['destino'] ?? ''));
    if ($ll) { $g = 'https://www.google.com/maps/dir/?api=1&destination=' . $ll[0] . ',' . $ll[1] . '&travelmode=driving'; $w = 'https://waze.com/ul?ll=' . $ll[0] . '%2C' . $ll[1] . '&navigate=yes'; }
    else { $q = rawurlencode($dir); $g = 'https://www.google.com/maps/dir/?api=1&destination=' . $q . '&travelmode=driving'; $w = 'https://waze.com/ul?q=' . $q . '&navigate=yes'; }
    return [$ll, $dir, $g, $w];
}
function campo_norm_prec($t) { return preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $t)); }
/* Verifica el precinto leído contra los registrados; si no coincide crea una novedad por aprobar para la sala. Devuelve [ok, mensaje] */
function campo_verificar_precinto($sid, $s, $p, $cod, $fuente = 'telegram') {
    $L = array_values((array) ($s['precintos'] ?? [])); $c = campo_norm_prec($cod);
    foreach ($L as $x) if (campo_norm_prec($x) === $c && $c !== '') return [true, 'El precinto ' . trim((string) $cod) . ' coincide con el registrado.'];
    require_once __DIR__ . '/tg_reporte.php';
    $e = ['sid' => $sid, 'ubicacion' => (string) (($s['ubicacion'] ?? '') ?: 'Ubicación no informada'), 'coords' => '', 'evento' => 'Precinto no coincide',
        'detalle' => 'Precinto leído: ' . trim((string) $cod) . '. Registrado: ' . ($L ? implode(', ', $L) : 'sin precinto') . '. (' . $fuente . ')', 'fotos' => []];
    try { tgr_crear($e, $p); } catch (Throwable $x) { error_log('[rcc] precinto: ' . $x->getMessage()); }
    return [false, 'El precinto ' . trim((string) $cod) . ' NO coincide con el registrado (' . ($L ? implode(', ', $L) : 'sin precinto') . '). Se avisó a la sala de control.'];
}

/* Geocercas: servicios en curso dentro de una zona de riesgo, o detenidos en una zona prohibida */
function campo_zonas() {
    $c = doc_get('catalogo/general') ?: []; $o = [];
    foreach ((array) ($c['puntos'] ?? []) as $p) if (in_array($p['tipo'] ?? '', ['riesgo', 'prohibida'], true) && ($ll = campo_ll($p['coords'] ?? ''))) $o[] = $p + ['ll' => $ll];
    return $o;
}
function campo_pos($s) { return campo_ll($s['gpsVivo']['coords'] ?? '') ?: campo_ll($s['coords'] ?? ''); }
function campo_geo_alertas() {
    $Z = campo_zonas(); if (!$Z) return []; $o = [];
    foreach (q("SELECT path, data FROM docs WHERE coll='servicios' AND eliminado=0")->fetchAll() as $r) {
        $s = json_decode((string) $r['data'], true); if (!is_array($s) || ($s['estado'] ?? '') === 'entregado' || empty($s['inicioRuta'])) continue;
        $pos = campo_pos($s); if (!$pos) continue; $sid = substr($r['path'], 10);
        foreach ($Z as $z) {
            if (campo_km($pos, $z['ll']) * 1000 > (float) ($z['radio'] ?? 500)) continue;
            if ($z['tipo'] === 'riesgo') $o[] = ['sid' => $sid, 's' => $s, 'z' => $z, 'k' => $sid . '|' . ($z['id'] ?? $z['nombre']) . '|r', 't' => 'Dentro de zona de riesgo'];
            elseif (in_array($s['estado'] ?? '', ['detenido', 'novedad'], true)) $o[] = ['sid' => $sid, 's' => $s, 'z' => $z, 'k' => $sid . '|' . ($z['id'] ?? $z['nombre']) . '|p', 't' => 'Detenido en zona prohibida'];
        }
    }
    return $o;
}
function campo_geo_txt($a) { return '⚠️ ' . ($a['s']['numero'] ?? '') . ' · ' . $a['t'] . ' «' . ($a['z']['nombre'] ?? '') . '»' . (!empty($a['s']['placa']) ? ' · ' . $a['s']['placa'] : ''); }
/* Cron: aviso una sola vez (cada 6 h como mucho) por servicio y zona a la sala vinculada por Telegram */
function campo_geo_avisar() {
    $A = campo_geo_alertas(); if (!$A) return 0; $n = 0;
    require_once __DIR__ . '/tg_sala.php'; $chats = array_keys(tgs_chats());
    foreach ($A as $a) {
        $k = 'geoav:' . substr(hash('sha256', $a['k']), 0, 24); if (ahora_ms() - (int) ajuste($k, 0) < 6 * 3600000) continue; ajuste_guardar($k, (string) ahora_ms());
        foreach ($chats as $c) { try { tgr_enviar($c, '<b>Geocerca</b>' . "\n" . htmlspecialchars(campo_geo_txt($a), ENT_QUOTES, 'UTF-8')); } catch (Throwable $e) {} }
        $n++;
    }
    return $n;
}
