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

/* 1.9.107 (captura del dueño: tres reportes salieron con «7.661782,-72.596685» como ubicación): si la ubicación del reporte está vacía,
   son coordenadas o un texto genérico («Ubicación GPS», «Ubicación adjunta»), se reemplaza por el nombre del lugar (punto del catálogo
   o dirección). Si no se puede (sin red), se deja como estaba. */
function lugar_es_generico($u) { $u = trim((string) $u); return $u === '' || (bool) preg_match('/^-?\d{1,3}\.\d+\s*,\s*-?\d{1,3}\.\d+$/', $u) || (bool) preg_match('/^Ubicación (GPS|adjunta)\b/u', $u); }
function lugar_corregir(array $r) {
    if (!lugar_es_generico($r['ubicacion'] ?? '')) return $r;
    $ll = lugar_ll($r['coords'] ?? '') ?: lugar_ll($r['ubicacion'] ?? ''); if (!$ll) return $r;
    $nm = ''; try { $nm = lugar_nombre($ll[0], $ll[1]); } catch (Throwable $e) {}
    if ($nm !== '') { $r['ubicacion'] = $nm; if (empty($r['coords'])) $r['coords'] = $ll[0] . ',' . $ll[1]; }
    return $r;
}

/* ---------- sellado de fotos (1.9.36): franja sutil con los datos y mini mapa abajo a la derecha ----------
   foto_sello($bytes, $d): $d = quien, rol, usuario, guia, placa, cliente, lugar, lat, lon, prec, fecha, evento, empresa, canal.
   La franja es un degradado (transparente → oscuro), el texto va a la izquierda y el mapa (OpenStreetMap, zoom 16, con el punto y
   «© OpenStreetMap») a la derecha con bordes redondeados. Sin ubicación no hay mapa. Los mosaicos del mapa se guardan 30 días. */
function foto_tile($z, $x, $y) {
    if (!function_exists('dir_datos')) @include_once __DIR__ . '/almacen.php';
    $dir = (function_exists('dir_datos') ? dir_datos() : sys_get_temp_dir()) . '/mapas/' . $z . '/' . $x; $f = $dir . '/' . $y . '.png';
    if (is_file($f) && filemtime($f) > time() - 30 * 86400) return @file_get_contents($f) ?: null;
    if (!function_exists('curl_init')) return null;
    $base = getenv('RCC_TILE_BASE') ?: 'https://tile.openstreetmap.org';
    $ch = curl_init(rtrim($base, '/') . "/$z/$x/$y.png"); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_USERAGENT => 'Custodiapp/1.0 (sala de control)']);
    $b = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); if (PHP_VERSION_ID < 80000) curl_close($ch);
    if (!$b || $code !== 200 || !@imagecreatefromstring($b)) return null;
    @mkdir($dir, 0775, true); @file_put_contents($f, $b); return $b;
}
/* recorte de 256 x 256 px centrado en el punto (une hasta 4 mosaicos) */
function foto_mapa($lat, $lon, $z = 16) {
    $n = 2 ** $z; $xf = ($lon + 180) / 360 * $n; $r = deg2rad($lat); $yf = (1 - log(tan($r) + 1 / cos($r)) / M_PI) / 2 * $n;
    $px = $xf * 256; $py = $yf * 256; $x0 = (int) floor(($px - 128) / 256); $y0 = (int) floor(($py - 128) / 256);
    $c = imagecreatetruecolor(512, 512); imagefill($c, 0, 0, imagecolorallocate($c, 230, 230, 225)); $ok = 0;
    for ($i = 0; $i < 2; $i++) for ($j = 0; $j < 2; $j++) { $b = foto_tile($z, ($x0 + $i) % $n, $y0 + $j); if ($b && ($t = @imagecreatefromstring($b))) { imagecopy($c, $t, $i * 256, $j * 256, 0, 0, 256, 256); img_libera($t); $ok++; } }
    if (!$ok) { img_libera($c); return null; }
    $m = imagecreatetruecolor(256, 256); imagecopy($m, $c, 0, 0, (int) round($px - 128 - $x0 * 256), (int) round($py - 128 - $y0 * 256), 256, 256); img_libera($c);
    return $m;
}
/* 1.9.91: tamaño y calidad de las fotos según «Calidad de las fotos nuevas» (Configuración). El sello guardaba siempre al 85 %: la foto
   sellada pesaba ~35 % más que la que mandó el teléfono, y esa es la que va en el correo y en Telegram. */
function foto_calidad() {
    static $Q = null; if ($Q !== null) return $Q;
    $cc = 'media'; try { if (function_exists('doc_get')) $cc = (string) ((doc_get('config/general')['marca']['fotoCalidad'] ?? 'media') ?: 'media'); } catch (Throwable $e) {}
    return $Q = (['alta' => [1600, 80], 'media' => [1280, 72], 'ahorro' => [1024, 65]][$cc] ?? [1280, 72]);
}
function foto_sello($bytes, array $d) {
    if (!function_exists('imagecreatefromstring') || !function_exists('imagettftext')) return $bytes;
    $fR = __DIR__ . '/fuentes/DejaVuSans.ttf'; $fB = __DIR__ . '/fuentes/DejaVuSans-Bold.ttf'; if (!is_file($fR) || !is_file($fB)) return $bytes;
    $im = @imagecreatefromstring($bytes); if (!$im) return $bytes;
    $W = imagesx($im); $H = imagesy($im); $k = min(1, foto_calidad()[0] / max($W, $H));
    if ($k < 1) { $nn = imagecreatetruecolor((int) round($W * $k), (int) round($H * $k)); imagecopyresampled($nn, $im, 0, 0, 0, 0, imagesx($nn), imagesy($nn), $W, $H); img_libera($im); $im = $nn; $W = imagesx($im); $H = imagesy($im); }
    if (!imageistruecolor($im)) { $t = imagecreatetruecolor($W, $H); imagecopy($t, $im, 0, 0, 0, 0, $W, $H); img_libera($im); $im = $t; }
    $u = min($W, $H); $fs = max(10, (int) round($u * 0.02)); $fs2 = max(9, (int) round($fs * 0.82)); $pad = (int) round($u * 0.025); $lh = (int) round($fs * 1.45); $lh2 = (int) round($fs2 * 1.45);
    $L = [];   // [texto, tamaño, negrita, color]
    $quien = trim(($d['quien'] ?? '') . (!empty($d['rol']) ? ' · ' . $d['rol'] : '')); if ($quien !== '') $L[] = [$quien, $fs, true, 'am', (string) ($d['usuario'] ?? '')];
    $srv = implode(' · ', array_filter([!empty($d['guia']) ? 'Guía ' . $d['guia'] : '', (string) ($d['placa'] ?? ''), (string) ($d['cliente'] ?? '')])); if ($srv !== '') $L[] = [$srv, $fs, false, 'bl'];
    if (!empty($d['ubiDe'])) $L[] = ['Ubicación de: ' . $d['ubiDe'], $fs2, false, 'gr']; // 1.9.38: de quién es la ubicación (fotos de la sala)
    if (!empty($d['lugar'])) $L[] = [$d['lugar'], $fs, false, 'bl'];
    if (!empty($d['evento'])) $L[] = [$d['evento'], $fs2, false, 'bl'];
    $pie = implode(' · ', array_filter([(string) ($d['fecha'] ?? ''), isset($d['lat'], $d['lon']) && ($d['lat'] || $d['lon']) ? number_format((float) $d['lat'], 5, '.', '') . ', ' . number_format((float) $d['lon'], 5, '.', '') . (!empty($d['prec']) ? ' ±' . (int) $d['prec'] . ' m' : '') : '']));
    if ($pie !== '') $L[] = [$pie, $fs2, false, 'gr'];
    $marca = implode(' · ', array_filter([(string) ($d['empresa'] ?? ''), !empty($d['canal']) ? 'Enviado desde ' . $d['canal'] : ''])); if ($marca !== '') $L[] = [$marca, $fs2, false, 'gr'];
    // mini mapa
    $mapa = null; $ms = 0; if (isset($d['lat'], $d['lon']) && ($d['lat'] || $d['lon'])) { $ms = (int) round(min($W * 0.19, $H * 0.24)); if ($ms >= 80) { try { $mapa = foto_mapa((float) $d['lat'], (float) $d['lon']); } catch (Throwable $e) { $mapa = null; } } }
    $maxW = $W - 2 * $pad - ($mapa ? $ms + $pad : 0);
    $ancho = fn($t, $sz, $f) => (($b = imagettfbbox($sz, 0, $f, $t)) ? $b[2] - $b[0] : 0);
    $R = [];
    foreach ($L as $li) {
        [$t, $sz, $bold, $col] = $li; $extra = $li[4] ?? ''; $f = $bold ? $fB : $fR; $cur = ''; $n = 0;
        foreach (preg_split('/\s+/u', trim($t)) as $w) { $pr = $cur === '' ? $w : $cur . ' ' . $w; if ($cur !== '' && $ancho($pr, $sz, $f) > $maxW && $n < 1) { $R[] = [$cur, $sz, $f, $col, '']; $cur = $w; $n++; } else $cur = $pr; }
        while (mb_strlen($cur) > 4 && $ancho($cur, $sz, $f) > $maxW) $cur = mb_substr($cur, 0, -2) . '…';
        $R[] = [$cur, $sz, $f, $col, $extra];
    }
    $alto = 0; foreach ($R as $r) $alto += $r[1] === $fs ? $lh : $lh2;
    $bh = $alto + 2 * $pad; $grad = (int) round($bh * 0.6); $top = $H - $bh - $grad;
    imagealphablending($im, true);   // degradado: de transparente a un velo oscuro suave (el mapa va sobre la foto, a la derecha)
    for ($y = $top; $y < $H; $y++) { $a = $y < $H - $bh ? 127 - (int) round(65 * ($y - $top) / max(1, $grad)) : 62; imageline($im, 0, $y, $W - 1, $y, imagecolorallocatealpha($im, 0, 0, 0, max(62, min(127, $a)))); }
    $C = ['am' => imagecolorallocate($im, 255, 214, 102), 'bl' => imagecolorallocate($im, 255, 255, 255), 'gr' => imagecolorallocate($im, 205, 212, 220)];
    $y = $H - $pad - $alto;
    foreach ($R as [$t, $sz, $f, $col, $ex]) { $y += $sz === $fs ? $lh : $lh2; $yb = $y - (int) round(($sz === $fs ? $lh : $lh2) * 0.28); $bb = imagettftext($im, $sz, 0, $pad, $yb, $C[$col], $f, $t);
        if ($ex !== '' && $bb) imagettftext($im, $fs2, 0, $bb[2] + (int) round($fs * 0.5), $yb, $C['gr'], $fR, $ex); }
    if ($mapa) {
        $mx = $W - $pad - $ms; $my = $H - $pad - $ms; $bw = max(2, (int) round($ms * 0.015)); $rad = (int) round($ms * 0.09);
        $sc = imagecreatetruecolor($ms, $ms); imagecopyresampled($sc, $mapa, 0, 0, 0, 0, $ms, $ms, 256, 256); img_libera($mapa);
        // pin en el centro y crédito del mapa
        $cx = (int) ($ms / 2); $cy = (int) ($ms / 2); $pr = max(5, (int) round($ms * 0.05));
        imagefilledellipse($sc, $cx, $cy, $pr * 3, $pr * 3, imagecolorallocatealpha($sc, 224, 138, 0, 80)); imagefilledellipse($sc, $cx, $cy, $pr * 2, $pr * 2, imagecolorallocate($sc, 255, 255, 255)); imagefilledellipse($sc, $cx, $cy, (int) round($pr * 1.3), (int) round($pr * 1.3), imagecolorallocate($sc, 224, 90, 0));
        $cs = max(6, (int) round($ms * 0.042)); $tb = imagettfbbox($cs, 0, $fR, '© OpenStreetMap'); $tw = abs($tb[2] - $tb[0]) + 2;
        imagefilledrectangle($sc, $ms - $tw - $rad - 4, $ms - $cs - 8, $ms, $ms, imagecolorallocatealpha($sc, 255, 255, 255, 35)); imagettftext($sc, $cs, 0, $ms - $tw - $rad - 1, $ms - 5, imagecolorallocate($sc, 70, 70, 70), $fR, '© OpenStreetMap');
        // borde blanco con esquinas redondeadas
        imagefilledrectangle($im, $mx - $bw + $rad, $my - $bw, $mx + $ms + $bw - $rad, $my + $ms + $bw, $wh = imagecolorallocatealpha($im, 255, 255, 255, 20));
        imagefilledrectangle($im, $mx - $bw, $my - $bw + $rad, $mx + $ms + $bw, $my + $ms + $bw - $rad, $wh);
        foreach ([[$mx - $bw + $rad, $my - $bw + $rad], [$mx + $ms + $bw - $rad, $my - $bw + $rad], [$mx - $bw + $rad, $my + $ms + $bw - $rad], [$mx + $ms + $bw - $rad, $my + $ms + $bw - $rad]] as [$ex, $ey]) imagefilledellipse($im, $ex, $ey, 2 * $rad, 2 * $rad, $wh);
        for ($yy = 0; $yy < $ms; $yy++) for ($xx = 0; $xx < $ms; $xx++) {
            $dx = $xx < $rad ? $rad - $xx : ($xx >= $ms - $rad ? $xx - ($ms - $rad - 1) : 0); $dy = $yy < $rad ? $rad - $yy : ($yy >= $ms - $rad ? $yy - ($ms - $rad - 1) : 0);
            if ($dx && $dy && $dx * $dx + $dy * $dy > $rad * $rad) continue;
            imagesetpixel($im, $mx + $xx, $my + $yy, imagecolorat($sc, $xx, $yy));
        }
        img_libera($sc);
    }
    ob_start(); imagejpeg($im, null, foto_calidad()[1]); $o = ob_get_clean(); img_libera($im);
    return $o ?: $bytes;
}
/* datos del sello de una foto subida por la app o la web: quién (de su sesión), servicio, lugar y hora (de los datos que envía) */
function foto_rol($pf, $rol) { return ['admin' => 'Coordinador', 'operador' => 'Operador', 'visitante' => 'Visitante'][$rol] ?? (!empty($pf['chofer']) ? 'Chofer' : 'Custodio'); }
function foto_datos_subida($u, $json) {
    $m = strlen($json) <= 4000 ? (json_decode($json, true) ?: []) : []; $pf = doc_get('perfiles/' . $u['id']) ?: [];
    $us = q1('SELECT usuario FROM usuarios WHERE id=?', [$u['id']]) ?: [];
    $d = ['quien' => trim((string) (($pf['nombre'] ?? '') ?: ($u['nombre'] ?? ''))), 'rol' => foto_rol($pf, (string) ($u['rol'] ?? '')), 'usuario' => !empty($us['usuario']) && !preg_match('/^\d+$/', (string) $us['usuario']) ? '@' . $us['usuario'] : '',
        'empresa' => trim((string) (((doc_get('config/general') ?: [])['marca']['nombre'] ?? ''))), 'canal' => mb_substr(trim((string) ($m['canal'] ?? '')), 0, 30)];
    $sid = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($m['sid'] ?? '')); $s = $sid !== '' ? (doc_get('servicios/' . $sid) ?: []) : [];
    $d['guia'] = (string) (($s['numero'] ?? '') ?: mb_substr((string) ($m['guia'] ?? ''), 0, 40)); $d['placa'] = (string) (($s['placa'] ?? '') ?: mb_substr((string) ($m['placa'] ?? ''), 0, 20)); $d['cliente'] = (string) (($s['cliente'] ?? '') ?: mb_substr((string) ($m['cliente'] ?? ''), 0, 60));
    $t = (int) ($m['t'] ?? 0); if ($t < ahora_ms() - 7 * 86400000 || $t > ahora_ms() + 600000) $t = ahora_ms(); // hora de la toma (la foto puede subirse después, sin señal)
    $d['fecha'] = function_exists('hora_local') ? hora_local($t, 'd/m/Y h:i a') : date('d/m/Y h:i a', (int) ($t / 1000));
    $la = isset($m['lat']) ? (float) $m['lat'] : 0; $lo = isset($m['lon']) ? (float) $m['lon'] : 0;
    $d['ubiDe'] = mb_substr(trim((string) ($m['ubiDe'] ?? '')), 0, 80);
    // 1.9.38: foto de la sala sin ubicación propia: la más reciente del servicio (GPS de custodio, chofer o camión; si no, la del último reporte), diciendo de quién es
    if (!($la || $lo) && $s && in_array($u['rol'] ?? '', ['admin', 'operador'], true)) {
        try { require_once __DIR__ . '/tg_sala.php'; $G = tgs_gps_servicio($s); } catch (Throwable $e) { $G = []; }
        if ($G) { $la = (float) $G[0]['lat']; $lo = (float) $G[0]['lon']; $d['ubiDe'] = tgs_gps_nom($G[0]) . ' · ' . tgs_hace($G[0]['ultimo']); }
        elseif (!empty($s['coords']) && ($ll = lugar_ll($s['coords']))) { [$la, $lo] = $ll; $d['ubiDe'] = 'último reporte' . (!empty($s['actualizado']) ? ' · ' . hora_local(strtotime($s['actualizado']) * 1000, 'd/m h:i a') : ''); }
    }
    if (($la || $lo) && abs($la) <= 90 && abs($lo) <= 180) { $d['lat'] = $la; $d['lon'] = $lo; $d['prec'] = (int) ($m['acc'] ?? 0); $d['lugar'] = lugar_nombre($la, $lo); }
    $d['evento'] = mb_substr(trim((string) ($m['evento'] ?? '')), 0, 140);
    return $d;
}
/* compatibilidad: sello con líneas sueltas (antes de 1.9.36) */
function foto_sellar($bytes, array $lineas) { return foto_sello($bytes, ['quien' => $lineas[0] ?? '', 'guia' => '', 'lugar' => implode(' · ', array_slice($lineas, 1, 3)), 'evento' => $lineas[4] ?? '', 'empresa' => $lineas[5] ?? '']); }
