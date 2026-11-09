<?php
// Coordenadas de las ciudades del catálogo (misma tabla que la app) para saber si el camión está cerca del destino.
function coord_ciudad($txt) {
    static $T = [
        "Caracas" => [10.4806, -66.9036],
        "Barcelona" => [10.1333, -64.6833],
        "Barinas" => [8.6226, -70.2075],
        "Barquisimeto" => [10.0678, -69.3474],
        "Ciudad Bolívar" => [8.1292, -63.5409],
        "Coro" => [11.4045, -69.6734],
        "Cumaná" => [10.4536, -64.1826],
        "Guanare" => [9.0418, -69.7421],
        "La Asunción" => [11.0333, -63.8628],
        "La Guaira" => [10.6012, -66.933],
        "Los Teques" => [10.3447, -67.0433],
        "Maracaibo" => [10.6545, -71.6406],
        "Maracay" => [10.2469, -67.5958],
        "Maturín" => [9.7457, -63.1832],
        "Mérida" => [8.5897, -71.1561],
        "Puerto Ayacucho" => [5.6639, -67.6236],
        "San Carlos" => [9.6612, -68.5827],
        "San Cristóbal" => [7.7669, -72.225],
        "San Felipe" => [10.3399, -68.7425],
        "San Fernando de Apure" => [7.8878, -67.4724],
        "San Juan de los Morros" => [9.9119, -67.354],
        "Trujillo" => [9.3667, -70.4333],
        "Tucupita" => [9.057, -62.0507],
        "Valencia" => [10.162, -68.0077]
    ];
    $c = trim(explode(' (', (string) $txt)[0]);
    // Ciudades del país de la empresa (lib/paises.json, generado desde herramientas/paises.json)
    static $P = null; if ($P === null) { $f = __DIR__ . '/paises.json'; $P = is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: []) : []; }
    try { $pais = (string) ((doc_get('config/general')['marca']['pais'] ?? '')); } catch (Throwable $e) { $pais = ''; }
    foreach (($P[$pais] ?? []) as $r) { $a = explode('|', $r); if ($a[0] === $c) return [(float) $a[2], (float) $a[3]]; }
    return $T[$c] ?? null;
}
function km_entre($a, $b) {
    $r = M_PI / 180; $dl = ($b[0] - $a[0]) * $r; $dn = ($b[1] - $a[1]) * $r;
    $x = sin($dl / 2) ** 2 + cos($a[0] * $r) * cos($b[0] * $r) * sin($dn / 2) ** 2;
    return 6371 * 2 * asin(min(1, sqrt($x)));
}
