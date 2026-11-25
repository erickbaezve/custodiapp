<?php
/* 1.9.30: alerta del botón de pánico en una sola función. La usan la app (API «panico») y el bot de Telegram (/panico, sirve sin datos
   móviles). Avisa a los destinatarios marcados para todos los servicios (Telegram y correo) y a la sala vinculada por Telegram. */
require_once __DIR__ . '/docs.php';
require_once __DIR__ . '/telegram.php';
require_once __DIR__ . '/correo.php';

function panico_alertar($sv, $sid, $nombre, $co, $actor) {
    $co = preg_match('/^-?\d+(\.\d+)?,-?\d+(\.\d+)?$/', str_replace(' ', '', (string) $co)) ? str_replace(' ', '', (string) $co) : '';
    $cfg = doc_get('config/general') ?: []; $dir = doc_get('directorio/destinatarios') ?: [];
    $L = array_merge($cfg['destinatarios'] ?? [], $dir['lista'] ?? []); $tg = []; $mails = [];
    foreach ($L as $d) if (!empty($d['auto'])) { if (!empty($d['telegram'])) $tg[] = $d['telegram']; if (!empty($d['correo'])) $mails[] = $d['correo']; }
    
    $cus = implode(' · ', array_filter([empty($sv['sinEscolta']) ? (($sv['escolta']['nombre'] ?? '') . (!empty($sv['escolta']['tel']) ? ' (' . $sv['escolta']['tel'] . ')' : '')) : '', empty($sv['sinEscolta']) && !empty($sv['escolta2']['nombre']) ? $sv['escolta2']['nombre'] . (!empty($sv['escolta2']['tel']) ? ' (' . $sv['escolta2']['tel'] . ')' : '') : ''])); // 1.9.33: los dos custodios
    $txt = "ALERTA · BOTÓN DE PÁNICO\nActivó: " . $nombre . ($cus !== '' ? "\nCustodios del servicio: " . $cus : '') . "\nGuía: " . ($sv['numero'] ?? '') . " · Placa: " . ($sv['placa'] ?? '') . "\nCliente: " . ($sv['cliente'] ?? '') . "\nRuta: " . ($sv['origen'] ?? '') . " → " . ($sv['destino'] ?? '') . "\nHora: " . hora_local() . ($co ? "\nUbicación: https://maps.google.com/?q=" . $co : "\nUbicación GPS no disponible");
    $html = '<b>🚨 BOTÓN DE PÁNICO</b>' . "\n" . htmlspecialchars("Activó: " . $nombre . ($cus !== '' ? "\nCustodios del servicio: " . $cus : '') . "\nGuía: " . ($sv['numero'] ?? '') . " · Placa: " . ($sv['placa'] ?? '') . "\nCliente: " . ($sv['cliente'] ?? '') . "\nRuta: " . ($sv['origen'] ?? '') . ' → ' . ($sv['destino'] ?? '')) . ($co ? "\n<a href=\"https://maps.google.com/?q=$co\">Ver ubicación</a>" : '');
    $r1 = null; $r2 = null;
    try { if ($tg) $r1 = tg_enviar($tg, $txt, [], $html, $co); } catch (Throwable $e) { $r1 = $e->getMessage(); }
    // 1.9.80: textos editables en «Correos del sistema» (el botón de pánico no se puede apagar; sí lleva copias)
    require_once __DIR__ . '/correos_editables.php'; $CK = ce_catalogo()['panico']; $vP = ['nombre' => $nombre, 'guia' => (string) ($sv['numero'] ?? ''), 'cliente' => (string) ($sv['cliente'] ?? ''), 'ruta' => ($sv['origen'] ?? '') . ' → ' . ($sv['destino'] ?? ''), 'placa' => (string) ($sv['placa'] ?? ''), 'fecha' => hora_local(), 'empresa' => ce_empresa()];
    try { if ($mails) { ce_enviar('panico', array_values(array_unique($mails)), ce_txt('panico', 'asunto', 'es', $CK['asunto'][0], $vP), $txt, correo_plantilla(ce_txt('panico', 'titulo', 'es', $CK['titulo'][0], $vP), ce_html(ce_txt('panico', 'texto', 'es', $CK['texto'][0], $vP)), 'alerta', [['Custodio', $nombre], ['Guía', $sv['numero'] ?? ''], ['Cliente', $sv['cliente'] ?? ''], ['Ruta', ($sv['origen'] ?? '') . ' → ' . ($sv['destino'] ?? '')], ['Placa', $sv['placa'] ?? ''], ['Chofer', ($sv['conductor']['nombre'] ?? '') . (!empty($sv['conductor']['tel']) ? ' · ' . $sv['conductor']['tel'] : '')], ['Custodios del servicio', $cus], ['Hora', hora_local()], ['Ubicación GPS', $co ?: 'No disponible']], $co ? ['Ver ubicación en el mapa', 'https://maps.google.com/?q=' . $co] : null, '', ce_txt('panico', 'etiqueta', 'es', $CK['etiqueta'][0], $vP))); $r2 = 'enviado'; } } catch (Throwable $e) { $r2 = $e->getMessage(); }
    auditar('panico', ($sv['numero'] ?? '') . ' ' . $co, $actor);
    try { require_once __DIR__ . '/tg_sala.php'; tgs_alerta_panico($sv, $sid, $nombre, $co); } catch (Throwable $e) { error_log('[rcc] tg sala: ' . $e->getMessage()); }
    return [$r1, $r2];
}
