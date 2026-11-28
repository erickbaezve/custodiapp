<?php
/* 1.9.51: navegación del custodio y del chofer hacia el destino del servicio.
   Calcula la ruta más corta en carretera (OSRM: público por defecto, o un servidor OSRM propio en Integraciones → Mapas)
   y devuelve la línea de la ruta y los pasos (giros, rotondas, salidas) para mostrarlos como un navegador. */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/seguridad.php';

const NAV_PUBLICO = 'https://router.project-osrm.org';
/* La dirección pública es fija en el código y a la URL solo se le agregan coordenadas numéricas ya validadas (no hay SSRF posible).
   Un OSRM propio lo escribe solo el coordinador y puede estar en el mismo VPS (por ejemplo http://127.0.0.1:5000). */
function nav_base() { $u = trim((string) ajuste('nav_osrm', '')); return $u !== '' ? rtrim($u, '/') : NAV_PUBLICO; }
function nav_coord($p) {
    if (!is_array($p) || count($p) < 2) return null; $la = (float) $p[0]; $lo = (float) $p[1];
    if (!is_numeric($p[0]) || !is_numeric($p[1]) || $la < -90 || $la > 90 || $lo < -180 || $lo > 180 || ($la == 0 && $lo == 0)) return null;
    return [round($la, 6), round($lo, 6)];
}
function nav_get($url) {
    $ch = curl_init($url);
    if (!preg_match('#^https?://#i', $url)) throw new RuntimeException('Dirección del servidor de rutas no válida.');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_USERAGENT => 'Custodiapp/' . (defined('RCC_VERSION') ? RCC_VERSION : '1')]);
    $b = (string) curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); $e = curl_error($ch); if (PHP_VERSION_ID < 80000) curl_close($ch);
    if ($c === 0) throw new RuntimeException('Sin conexión con el servidor de rutas: ' . $e);
    return [$c, $b];
}
/* $a y $b: [lat, lon]. Devuelve distancia (m), duración (s), puntos de la ruta [[lat, lon]…] y pasos. */
/* 1.9.65: con $alt = true también devuelve las rutas alternas (hasta 2) para que el custodio elija si una vía está cerrada o congestionada */
function nav_ruta($a, $b, $alt = false) {
    $url = nav_base() . '/route/v1/driving/' . $a[1] . ',' . $a[0] . ';' . $b[1] . ',' . $b[0] . '?overview=full&geometries=geojson&steps=true&alternatives=' . ($alt ? 'true' : 'false');
    [$c, $txt] = nav_get($url); $j = json_decode($txt, true);
    if (!is_array($j)) throw new RuntimeException('El servidor de rutas respondió ' . $c . '.');
    if (($j['code'] ?? '') !== 'Ok' || empty($j['routes'][0])) {
        $cod = (string) ($j['code'] ?? $c);
        throw new RuntimeException($cod === 'NoRoute' ? 'No se encontró un camino por carretera hasta el destino.' : ($cod === 'NoSegment' ? 'El punto de partida o el destino está lejos de una carretera.' : 'El servidor de rutas no pudo calcular la ruta (' . $cod . ').'));
    }
    $o = nav_una($j['routes'][0]);
    if ($alt) $o['alternas'] = array_map('nav_una', array_slice($j['routes'], 1, 2));
    return $o;
}
function nav_una($r) {
    $pts = [];
    foreach (($r['geometry']['coordinates'] ?? []) as $p) $pts[] = [round((float) $p[1], 5), round((float) $p[0], 5)];
    $pts = nav_aligerar($pts);
    $pasos = [];
    foreach (($r['legs'] ?? []) as $leg) foreach (($leg['steps'] ?? []) as $s) {
        $m = $s['maneuver'] ?? []; $loc = $m['location'] ?? [0, 0];
        $pasos[] = ['tipo' => (string) ($m['type'] ?? ''), 'mod' => (string) ($m['modifier'] ?? ''), 'salida' => isset($m['exit']) ? (int) $m['exit'] : null,
            'calle' => mb_substr(trim((string) ($s['name'] ?? '')), 0, 80), 'ref' => mb_substr(trim((string) ($s['ref'] ?? '')), 0, 30),
            'dist' => (int) round((float) ($s['distance'] ?? 0)), 'dur' => (int) round((float) ($s['duration'] ?? 0)), 'en' => [round((float) $loc[1], 5), round((float) $loc[0], 5)]];
    }
    return ['dist' => (int) round((float) ($r['distance'] ?? 0)), 'dur' => (int) round((float) ($r['duration'] ?? 0)), 'puntos' => $pts, 'pasos' => $pasos, 'fuente' => nav_base() === NAV_PUBLICO ? 'osrm' : 'propio'];
}

/* 1.9.96: una ruta larga (cientos de km) trae decenas de miles de puntos: tardaba en llegar al teléfono y trababa el mapa
   («Calculando la ruta más corta…» sin indicaciones). Se dejan todos los puntos de los primeros 30 km (donde el custodio está
   siguiendo la ruta y se mide si se salió) y, más allá, uno cada tanto, hasta unos 3000 en total. Los pasos (maniobras) no cambian. */
function nav_aligerar($pts, $max = 3000, $cerca = 30000) {
    $n = count($pts); if ($n <= $max) return $pts;
    $o = [$pts[0]]; $acum = 0.0; $paso = (int) ceil($n / $max);
    for ($i = 1; $i < $n; $i++) {
        [$a1, $o1] = $pts[$i - 1]; [$a2, $o2] = $pts[$i];
        $acum += 6371000 * 2 * asin(min(1, sqrt(sin(deg2rad($a2 - $a1) / 2) ** 2 + cos(deg2rad($a1)) * cos(deg2rad($a2)) * sin(deg2rad($o2 - $o1) / 2) ** 2)));
        if ($acum <= $cerca || $i % $paso === 0 || $i === $n - 1) $o[] = $pts[$i];
    }
    return $o;
}

