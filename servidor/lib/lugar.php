<?php
/* 1.9.34: el servidor nombra un punto GPS igual que la app: punto de control o ciudad del catálogo si está a menos de 200 m; si no,
   la dirección (vía, barrio, pueblo o municipio) de OpenStreetMap (o LocationIQ con su clave, Integraciones → Mapas) y, si hay un
   punto del catálogo a menos de 5 km, «· a 2 km de Peaje Tazón». Las direcciones se guardan 30 días (por punto de ~11 m) y entre
   consultas a OpenStreetMap se espera 1,1 s (su regla de uso). Lo usan Telegram (ubicación del reporte, GPS de la sala) y el sellado
   de fotos. RCC_GEO_BASE (solo pruebas) reemplaza el servicio de mapas. */
require_once __DIR__ . '/docs.php';

const LUGAR_RADIO_KM = 0.2;
function lugar_dist_km($a1, $o1, $a2, $o2) { $p = M_PI / 180; $x = sin(($a2 - $a1) * $p / 2) ** 2 + cos($a1 * $p) * cos($a2 * $p) * sin(($o2 - $o1) * $p / 2) ** 2; return 2 * 6371 * asin(min(1, sqrt($x))); }
function lugar_ll($c) { return preg_match('/(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)/', (string) $c, $m) ? [(float) $m[1], (float) $m[2]] : null; }
/* punto de control, peaje o ciudad del catálogo más cercano (hasta 40 km) */
function lugar_punto($lat, $lon) {
    $cat = doc_get('catalogo/general') ?: []; $cfg = doc_get('config/general') ?: [];
    $L = array_merge((array) ($cat['puntos'] ?? []), (array) (($cat['ciudades'] ?? null) ?: ($cfg['ciudades'] ?? [])));
    $best = null;
    foreach ($L as $p) { if (!is_array($p) || empty($p['nombre'])) continue; $q = lugar_ll($p['coords'] ?? ''); if (!$q) continue; $d = lugar_dist_km($lat, $lon, $q[0], $q[1]); if (!$best || $d < $best[1]) $best = [$p, $d]; }
    if (!$best || $best[1] > 40) return null;
    [$p, $d] = $best; $ex = $d <= LUGAR_RADIO_KM;
    $t = $ex ? $p['nombre'] : 'A ' . ($d < 1 ? (round($d * 100) * 10) . ' m' : str_replace('.', ',', number_format($d, 1, '.', '')) . ' km') . ' de ' . $p['nombre'];
    if (!empty($p['via'])) $t .= ' (' . $p['via'] . (!empty($p['km']) ? ' km ' . $p['km'] : '') . ')';
    return ['txt' => $t, 'd' => $d, 'exacto' => $ex];
}
/* dirección del punto (OpenStreetMap o LocationIQ) */
function lugar_via($lat, $lon) {
    $ck = 'geo:' . number_format($lat, 4, '.', '') . ',' . number_format($lon, 4, '.', '');
    $c = json_decode((string) ajuste($ck, ''), true); if (is_array($c) && ($c[1] ?? 0) > time() - 30 * 86400) return (string) $c[0];
    if (!function_exists('curl_init')) return '';
    $m = ((doc_get('config/general') ?: [])['marca'] ?? []); $k = trim((string) ($m['geoKey'] ?? '')); $q = '&format=json&zoom=18&addressdetails=1&accept-language=es&lat=' . $lat . '&lon=' . $lon;
    $base = getenv('RCC_GEO_BASE');
    $url = $base ? rtrim($base, '/') . '/reverse?' . ltrim($q, '&') : ((($m['geoProv'] ?? '') === 'locationiq' && $k !== '') ? 'https://us1.locationiq.com/v1/reverse?key=' . rawurlencode($k) . $q : 'https://nominatim.openstreetmap.org/reverse?' . ltrim($q, '&'));
    if (!$base) { $ult = (float) ajuste('geo_ult', 0); $w = $ult + 1.1 - microtime(true); if ($w > 0) usleep((int) (min(1.2, $w) * 1000000) + 100000); ajuste_guardar('geo_ult', (string) microtime(true)); }
    $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_USERAGENT => 'Custodiapp/1.0 (sala de control)']);
    $j = json_decode((string) curl_exec($ch), true); if (PHP_VERSION_ID < 80000) curl_close($ch);
    $a = is_array($j) ? (array) ($j['address'] ?? []) : []; if (!$a) return '';
    $via = $a['road'] ?? ($a['highway'] ?? ($a['pedestrian'] ?? '')); $barrio = $a['neighbourhood'] ?? ($a['suburb'] ?? ($a['quarter'] ?? ($a['hamlet'] ?? ''))); $pueblo = $a['village'] ?? ($a['town'] ?? ($a['city'] ?? '')); $mun = $a['municipality'] ?? ($a['county'] ?? '');
    $P = []; if ($via !== '') $P[] = $via; if ($barrio !== '' && $barrio !== $pueblo && $barrio !== $via) $P[] = $barrio;
    if ($pueblo !== '') $P[] = $pueblo; elseif ($mun !== '') $P[] = 'municipio ' . preg_replace('/^municipio\s+/i', '', $mun);
    if (!empty($a['state']) && $pueblo !== '') $P[count($P) - 1] .= ' (' . $a['state'] . ')';
    $t = implode(', ', $P); if ($t !== '') try { ajuste_guardar($ck, json_encode([$t, time()], JSON_UNESCAPED_UNICODE)); } catch (Throwable $e) {}
    return $t;
}
/* nombre del lugar: «Peaje Tazón» o «Autopista Regional del Centro, Maracay (Aragua) · a 2 km de Peaje Tazón» */
function lugar_nombre($lat, $lon) {
    $lat = (float) $lat; $lon = (float) $lon; if (!$lat && !$lon) return '';
    $np = null; try { $np = lugar_punto($lat, $lon); } catch (Throwable $e) {}
    if ($np && $np['exacto']) return $np['txt'];
    $dir = ''; try { $dir = lugar_via($lat, $lon); } catch (Throwable $e) {}
    if ($dir !== '') return $dir . ($np && $np['d'] <= 5 ? ' · ' . mb_strtolower(mb_substr($np['txt'], 0, 1)) . mb_substr($np['txt'], 1) : '');
    return $np ? $np['txt'] : '';
}

/* ---------- sellado de fotos: franja con los datos del reporte (como las fotos de la app) ---------- */
function foto_sellar($bytes, array $lineas) {
    if (!function_exists('imagecreatefromstring') || !function_exists('imagettftext')) return $bytes;
    $fR = __DIR__ . '/fuentes/DejaVuSans.ttf'; $fB = __DIR__ . '/fuentes/DejaVuSans-Bold.ttf'; if (!is_file($fR) || !is_file($fB)) return $bytes;
    $im = @imagecreatefromstring($bytes); if (!$im) return $bytes;
    $W = imagesx($im); $H = imagesy($im); $k = min(1, 1600 / max($W, $H));
    if ($k < 1) { $n = imagecreatetruecolor((int) round($W * $k), (int) round($H * $k)); imagecopyresampled($n, $im, 0, 0, 0, 0, imagesx($n), imagesy($n), $W, $H); imagedestroy($im); $im = $n; $W = imagesx($im); $H = imagesy($im); }
    $lineas = array_values(array_filter(array_map(fn($l) => trim((string) $l), $lineas), fn($l) => $l !== ''));
    $fs = max(11, (int) round(min($W, $H) * 0.026)); $pad = (int) round($fs * 0.7); $lh = (int) round($fs * 1.5); $maxW = $W - 2 * $pad;
    // las líneas largas pasan a la línea siguiente (hasta 3); solo si aun así no caben se cortan con «…»
    $ancho = fn($t, $f) => (($b = imagettfbbox($fs, 0, $f, $t)) ? $b[2] - $b[0] : 0);
    $R = [];
    foreach ($lineas as $i => $t) {
        $f = $i === 0 ? $fB : $fR; $cur = ''; $n = 0;
        foreach (preg_split('/\s+/u', $t) as $w) {
            $prueba = $cur === '' ? $w : $cur . ' ' . $w;
            if ($cur !== '' && $ancho($prueba, $f) > $maxW && $n < 2) { $R[] = [$cur, $f, $i]; $cur = '   ' . $w; $n++; } else $cur = $prueba;
        }
        while (mb_strlen($cur) > 4 && $ancho($cur, $f) > $maxW) $cur = mb_substr($cur, 0, -2) . '…';
        $R[] = [$cur, $f, $i];
    }
    $bh = count($R) * $lh + 2 * $pad;
    imagealphablending($im, true); imagefilledrectangle($im, 0, $H - $bh, $W, $H, imagecolorallocatealpha($im, 0, 0, 0, 40));
    $bl = imagecolorallocate($im, 255, 255, 255); $am = imagecolorallocate($im, 255, 214, 102);
    foreach ($R as $k => [$t, $f, $i]) imagettftext($im, $fs, 0, $pad, $H - $bh + $pad + $fs + $k * $lh, $i === 0 ? $am : $bl, $f, $t);
    ob_start(); imagejpeg($im, null, 85); $o = ob_get_clean(); imagedestroy($im);
    return $o ?: $bytes;
}
