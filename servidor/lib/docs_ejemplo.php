<?php
/* 1.9.74: ejemplos de los correos (Marca → Diseño de correos y documentos · «Ver ejemplo» y «Enviar un correo de prueba»).
   Arma el correo de novedad o de cumplido con un servicio de demostración que no se guarda: usa la marca real de la empresa
   y la plantilla pedida, sin tocar la base de datos. */
require_once __DIR__ . '/correo_reporte.php';

function docs_ejemplo_datos() {
    $ahora = time(); $iso = fn($h) => gmdate('c', $ahora - (int) ($h * 3600));
    $s = ['numero' => 'EJ-261124-001', 'cliente' => 'Cliente de ejemplo', 'origen' => 'Cali (Valle del Cauca)', 'destino' => 'Bogotá (Cundinamarca)', 'origenCoords' => '3.4516,-76.532', 'destExacto' => true, 'destCoords' => '4.711,-74.0721',
        'placa' => 'ABC123', 'marca' => 'Ford Cargo', 'precintos' => ['EJ-7779'], 'estado' => 'ruta', 'inicioRuta' => $iso(30),
        'conductor' => ['nombre' => 'Chofer de Ejemplo', 'cedula' => '12.345.678', 'tel' => '+57 300 000 0001'],
        'escolta' => ['nombre' => 'Custodio de Ejemplo', 'cedula' => '87.654.321', 'tel' => '+57 300 000 0002', 'armado' => true, 'tipoVeh' => 'moto', 'vehiculo' => 'XYZ12A'],
        'paradasP' => [['n' => 'Peaje de ejemplo', 'min' => '20']], 'paradasEst' => [['llego' => ($ahora - 20 * 3600) * 1000, 'salio' => ($ahora - 20 * 3600 + 900) * 1000]]];
    $H = [];
    foreach ([[30, 'Bodega de salida', 'Inicio de ruta', '3.53,-76.49', 'ruta'], [22, 'Peaje de ejemplo', 'Control de autoridades (alcabala)', '4.43,-75.42', 'detenido'], [14, 'Alto de ejemplo', 'Congestión vehicular', '', 'detenido'], [6, 'Variante de ejemplo', 'Sin novedad', '4.43,-75.20', 'ruta']] as $h)
        $H[] = ['t' => $iso($h[0]), 'ubicacion' => $h[1], 'novedadTipo' => $h[2], 'coords' => $h[3], 'estado' => $h[4], 'porNombre' => 'Sala de control', 'fuenteGps' => $h[3] ? 'gps' : '', 'gpsQuien' => $h[3] ? 'Custodio de Ejemplo' : ''];
    $nov = ['t' => $iso(0), 'ubicacion' => 'Vía de ejemplo, km 12', 'coords' => '4.63,-74.46', 'fuenteGps' => 'gps', 'gpsQuien' => 'Camión ABC123', 'novedadTipo' => 'Congestión vehicular', 'novedad' => 'Paso a un carril por obras. La carga y los precintos están bien.', 'estado' => 'detenido', 'porNombre' => 'Sala de control'];
    $fin = ['t' => $iso(0), 'ubicacion' => 'Bodega del cliente', 'coords' => '4.63,-74.11', 'fuenteGps' => 'gps', 'gpsQuien' => 'Chofer de Ejemplo', 'novedadTipo' => 'Llegada a destino', 'estado' => 'entregado', 'recibeNombre' => 'Persona que recibe', 'recibeDocTipo' => 'C.C.', 'recibeDoc' => '11.222.333', 'porNombre' => 'Sala de control'];
    return [$s, $H, $nov, $fin];
}
/* $tipo: 'nov' o 'cum'; $tpl: 'clasico', 'A', 'B' o 'C' (null = la elegida por la empresa) */
function docs_ejemplo_correo($tipo, $tpl = null) {
    [$s, $H, $nov, $fin] = docs_ejemplo_datos(); $r = $tipo === 'cum' ? $fin : $nov;
    if ($tipo === 'cum') { $s['estado'] = 'entregado'; $s['entregadoEn'] = $fin['t']; }
    $GLOBALS['CREP_HIST_DEMO'] = array_merge($H, [$r]);
    if ($tpl !== null) $GLOBALS['CREP_TPL_FORZADO'] = $tpl;
    try { $x = crep_armar('ejemplo', $s, $r, ['IM' => ['tk' => '', 'mapa' => url_base() . 'icons/correo/mapa-ejemplo.png', 'qr' => '', 'firma' => '', 'foto' => ''], 'att' => []]); }
    finally { unset($GLOBALS['CREP_HIST_DEMO'], $GLOBALS['CREP_TPL_FORZADO']); }
    require_once __DIR__ . '/correo_oscuro.php';
    return ['asunto' => '[Ejemplo] ' . $x['subject'], 'texto' => $x['body'], 'html' => correo_modo_oscuro($x['htmlBody'])];
}
/* «Enviar un correo de prueba»: el de novedad y el de cumplido con los diseños guardados. $enviar se cambia en las pruebas. */
function docs_prueba_enviar($para, $enviar = 'enviar_correo') {
    foreach (['nov', 'cum'] as $t) { $x = docs_ejemplo_correo($t); $enviar([$para], $x['asunto'], $x['texto'], $x['html']); } // 1.9.75: el destinatario va en una lista (antes: TypeError en array_map)
    return 2;
}
