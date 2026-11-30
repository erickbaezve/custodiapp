<?php
/* Acciones agregadas en 1.4.0 (se incluye desde api/index.php; no se abre directo). */
if (!defined('RCC_API')) { http_response_code(403); exit; }

function solo_admin() { $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el coordinador.', 403); return $u; }

// 1.9.0: Notificaciones push, Difusión y Centro de seguridad se activan o desactivan por cliente en el panel de licencias.
// La baja (de push o de una lista de difusión) siempre se permite.
if (preg_match('/^(push|difusion|centro|wa_crm)_/', (string) $r) && !in_array($r, ['push_baja', 'difusion_baja'], true)) {
    require_once __DIR__ . '/../lib/licencia.php';
    $fl = str_starts_with($r, 'push_') ? 'push' : (str_starts_with($r, 'difusion_') ? 'difusion' : (str_starts_with($r, 'wa_crm_') ? 'wa_crm' : 'centro_seguridad'));
    if (!licencia_funcion($fl)) err(['push' => 'Las notificaciones push no están incluidas en el plan contratado.', 'difusion' => 'La difusión no está incluida en el plan contratado.', 'centro_seguridad' => 'El Centro de seguridad no está incluido en el plan contratado.', 'wa_crm' => 'El CRM de WhatsApp no está incluido en el plan contratado.'][$fl], 402);
}
// 1.9.67: funciones nuevas que también dependen del plan (por omisión siguen activas para los clientes que ya las tenían)
$RCC_FN_RUTA = ['aprobar_convoy' => ['convoy', 'El reporte para todo el convoy no está incluido en el plan contratado.'], 'nav_ruta' => ['navegacion', 'La navegación GPS no está incluida en el plan contratado.']];
if (isset($RCC_FN_RUTA[$r])) { require_once __DIR__ . '/../lib/licencia.php'; if (!licencia_funcion($RCC_FN_RUTA[$r][0])) err($RCC_FN_RUTA[$r][1], 402); }
switch ($r) {

case 'seguridad_prueba': {
    // Revisión de seguridad (solo coordinador): comprueba desde el propio servidor que los archivos privados NO se pueden descargar.
    // Importante en nginx/OpenLiteSpeed/Apache sin AllowOverride, donde .htaccess puede no aplicarse.
    solo_admin();
    $https = (($_SERVER['HTTPS'] ?? '') && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost'; $dir = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/api/index.php')), '/');
    $base = ($https ? 'https://' : 'http://') . $host . $dir . '/';
    $dd = dir_datos(); $db = ''; foreach (glob($dd . '/*.sqlite*') ?: [] as $f) { $db = basename($f); break; }
    $rf = ''; foreach (glob($dd . '/*') ?: [] as $f) if (is_file($f) && basename($f)[0] !== '.') { $rf = basename($f); break; }
    $pruebas = [['config.local.php', 'Configuración con claves'], ['lib/config.php', 'Código interno'], ['cron.php', 'Tareas programadas'], ['datos/', 'Carpeta de datos']];
    if ($db) $pruebas[] = ['datos/' . $db, 'Base de datos']; elseif ($rf) $pruebas[] = ['datos/' . $rf, 'Archivo de datos'];
    $res = [];
    foreach ($pruebas as $t) {
        $ch = curl_init($base . $t[0]); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_FOLLOWLOCATION => false, CURLOPT_RANGE => '0-399', CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, /* 1.7.6: certificado verificado */ CURLOPT_USERAGENT => 'rcc-autoprueba']);
        $b = curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); $er = curl_errno($ch); if (PHP_VERSION_ID < 80000) curl_close($ch); /* 1.8.6: obsoleta en PHP 8.5, sin efecto desde PHP 8 */
        $b = (string) $b; $expuesto = false; $nota = '';
        if ($er) $nota = 'No se pudo comprobar desde el servidor.';
        elseif ($c >= 200 && $c < 300) { $expuesto = (strpos($b, '<?php') !== false || strpos($b, 'SQLite format') === 0 || stripos($b, 'Index of') !== false || ($t[0] === 'datos/' && $b !== '')) ; $nota = $expuesto ? 'SE PUEDE DESCARGAR: bloquéelo en el servidor web.' : 'Responde, pero no entrega el contenido.'; }
        else $nota = 'Bloqueado (' . $c . ').';
        $res[] = ['ruta' => $t[0], 'que' => $t[1], 'codigo' => $c, 'expuesto' => $expuesto, 'nota' => $nota, 'ok' => !$er && !$expuesto];
    }
    $ini = fn($k) => strtolower((string) ini_get($k));
    $otros = [
        ['k' => 'HTTPS', 'ok' => $https, 'nota' => $https ? 'La conexión es cifrada.' : 'Está entrando sin HTTPS: active el certificado SSL.'],
        ['k' => 'display_errors', 'ok' => !in_array($ini('display_errors'), ['1', 'on', 'true', 'stdout'], true), 'nota' => 'Los errores de PHP no deben mostrarse en pantalla (desactívelo en php.ini).'],
        ['k' => 'expose_php', 'ok' => !in_array($ini('expose_php'), ['1', 'on', 'true'], true), 'nota' => 'Oculta la versión de PHP (expose_php=Off).'],
        ['k' => 'Versión de PHP', 'ok' => version_compare(PHP_VERSION, '8.1.0', '>='), 'nota' => 'PHP ' . PHP_VERSION . ' (use 8.1 o superior con parches al día).'],
        ['k' => 'Extensión GD (fotos)', 'ok' => function_exists('imagecreatefromstring'), 'nota' => 'Necesaria para comprimir fotos.'],
    ];
    $servidor = (string) ($_SERVER['SERVER_SOFTWARE'] ?? '');
    responder(['servidor' => $servidor, 'archivos' => $res, 'otros' => $otros, 'ok' => !array_filter($res, fn($x) => !$x['ok']) && !array_filter($otros, fn($x) => !$x['ok'] && $x['k'] === 'HTTPS')]);
}

/* ----- GPS de marca blanca: OwnTracks, Traccar Client, pasarelas Teltonika/Concox ----- */
case 'gps': {
    require_once __DIR__ . '/../lib/gps.php';
    // 1.6.44: límite por equipo (no por IP): Traccar o una pasarela envían todos los equipos desde la misma IP
    $idg = (string) ($_GET['id'] ?? $_GET['imei'] ?? $_GET['deviceid'] ?? $_POST['id'] ?? $_POST['imei'] ?? '');
    limite('gps:' . ip_cliente(), 20000, 10);
    // 1.6.83: solo se bloquea al equipo que falla la clave (20 fallas en 10 min). Un equipo válido que envía muy seguido
    // (cada segundo, o vacía su memoria al recuperar señal) ya no se bloquea: el exceso se acepta y se descarta, así el equipo no reintenta en bucle
    if ($idg !== '') { $f = limite_contar('gpsf:' . $idg, 20, 10, false); if ($f) limite('gpsf:' . $idg, 20, 10); }
    if ($idg !== '' && limite_contar('gpsd:' . $idg, 600, 10)) { echo '[]'; exit; }
    if (!licencia_funcion('gps')) err('El rastreo GPS no está incluido en el plan contratado.', 402);
    [$code, $msg] = gps_recibir();
    if ($code === 401 && $idg !== '') limite('gpsf:' . $idg, 20, 10);
    if ($code !== 200) err($msg, $code);
    // 1.9.4: al teléfono del custodio o chofer se le avisa cuando ya no tiene servicios en curso (la app apaga el GPS y los SMS)
    if (str_starts_with($idg, 'app-') && !gps_persona_activa($idg)) header('X-RCC-Detener: 1');
    // 1.9.10: el teléfono toma en cada envío la frecuencia que fijó el panel (GPS y SMS sin señal)
    if (str_starts_with($idg, 'app-')) { esquema_gps_asig(); $dg = q1('SELECT intervalo, sms_min FROM gps_dispositivos WHERE imei=?', [preg_replace('/[^A-Za-z0-9_.:-]/', '', $idg)]); if ($dg) { $cf = gps_app_cfg($dg); header('X-RCC-Cfg: seg=' . $cf['seg'] . ';sms=' . $cf['sms']); } }
    echo '[]'; exit; // OwnTracks espera un arreglo JSON
}
case 'gps_app': {
    // 1.6.86: la app de Android/iPhone del custodio o chofer registra el teléfono como equipo GPS al iniciar sesión.
    // Queda asignado a esa persona (la posición se pega a su servicio activo) y recibe una clave nueva en cada registro.
    solo_post(); $u = usuario_actual(); if ($u['rol'] !== 'escolta') err('Solo para custodios y choferes.', 403);
    require_once __DIR__ . '/../lib/gps.php';
    if (!licencia_funcion('gps')) err('El rastreo GPS no está incluido en el plan contratado.', 402);
    $ctx = ctx_usuario($u); $eid = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($ctx['perfil']['escoltaId'] ?? ''));
    if ($eid === '') err('Su usuario no está asociado a un custodio o chofer.');
    $chofer = !empty($ctx['perfil']['chofer']); $imei = 'app-' . $eid; $nom = mb_substr(trim((string) ($ctx['perfil']['nombre'] ?? $u['nombre'] ?? $u['usuario'])), 0, 100);
    $clave = rtrim(strtr(base64_encode(random_bytes(12)), '+/', 'AB'), '='); $h = hash('sha256', 'gps:' . $clave);
    gps_app_equipo($eid, $chofer, $nom, $h);
    auditar('gps_app', $imei, $u['id']);
    $cf = gps_app_cfg(q1('SELECT intervalo, sms_min FROM gps_dispositivos WHERE imei=?', [$imei]) ?: []);
    responder(['imei' => $imei, 'clave' => $clave, 'url' => url_base() . 'api/index.php?r=gps&id=' . rawurlencode($imei), 'segundos' => $cf['seg'], 'sms_min' => $cf['sms']]);
}
case 'gps_sms_clave': {
    // 1.6.87: clave para firmar los SMS de ubicación (estable por persona) y número que los recibe. No cambia la clave del GPS por internet.
    solo_post(); $u = usuario_actual(); if ($u['rol'] !== 'escolta') err('Solo para custodios y choferes.', 403);
    require_once __DIR__ . '/../lib/gps.php';
    if (!licencia_funcion('gps')) err('El rastreo GPS no está incluido en el plan contratado.', 402);
    $num = preg_replace('/[^0-9+]/', '', (string) ajuste('gps_sms_num', '')); if ($num === '') responder(['sms' => '']);
    $ctx = ctx_usuario($u); $eid = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($ctx['perfil']['escoltaId'] ?? '')); if ($eid === '') err('Su usuario no está asociado a un custodio o chofer.');
    gps_app_equipo($eid, !empty($ctx['perfil']['chofer']), mb_substr(trim((string) ($ctx['perfil']['nombre'] ?? $u['nombre'] ?? $u['usuario'])), 0, 100));
    $cf = gps_app_cfg(q1('SELECT intervalo, sms_min FROM gps_dispositivos WHERE imei=?', ['app-' . $eid]) ?: []);
    responder(['sms' => $num, 'eid' => $eid, 'sk' => gps_sms_clave($eid), 'minutos' => $cf['sms']]);
}
case 'gps_frecuencia': {
    // 1.9.10: el coordinador o el operador fija cada cuánto envía la ubicación el teléfono de un custodio o chofer y cada cuánto
    // sale el SMS sin señal. El teléfono lo toma en su próximo envío. «todos»: a todos los teléfonos y como valor de la empresa.
    solo_post(); $u = usuario_actual(); if (!in_array($u['rol'], ['admin', 'operador'], true)) err('Sin permiso', 403);
    require_once __DIR__ . '/../lib/gps.php';
    if (!licencia_funcion('gps')) err('El rastreo GPS no está incluido en el plan contratado.', 402);
    $in = entrada(); $g = (int) ($in['gps'] ?? 0); $s = (int) ($in['sms'] ?? 0);
    if ($g < 1 || $g > 60) err('El GPS se envía cada 1 a 60 minutos.');
    if ($s < 10 || $s > 240) err('El SMS sin señal sale cada 10 a 240 minutos.');
    esquema_gps_asig();
    if (!empty($in['todos'])) {
        ajuste_guardar('gps_app_def', json_encode(['gps' => $g, 'sms' => $s]));
        $n = q("UPDATE gps_dispositivos SET intervalo=?, sms_min=? WHERE protocolo='app'", [$g, $s])->rowCount();
        auditar('gps_frecuencia', 'todos: GPS ' . $g . ' min, SMS ' . $s . ' min', $u['id']);
        responder(['ok' => true, 'equipos' => $n]);
    }
    $imei = preg_replace('/[^A-Za-z0-9_.:-]/', '', (string) ($in['imei'] ?? ''));
    $d = q1('SELECT imei, protocolo FROM gps_dispositivos WHERE imei=?', [$imei]); if (!$d) err('Equipo no encontrado.', 404);
    if ($d['protocolo'] !== 'app') err('Solo los teléfonos con la app de Custodiapp reciben la frecuencia desde aquí. En otros equipos se configura en el propio equipo.');
    q('UPDATE gps_dispositivos SET intervalo=?, sms_min=? WHERE imei=?', [$g, $s, $imei]);
    auditar('gps_frecuencia', $imei . ': GPS ' . $g . ' min, SMS ' . $s . ' min', $u['id']);
    responder(['ok' => true, 'equipos' => 1]);
}
case 'gps_sms_cfg': {
    // 1.6.87: número que recibe los SMS de ubicación y dirección (con clave) para la app pasarela o el proveedor de SMS
    $u = solo_admin(); require_once __DIR__ . '/../lib/gps.php';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') { $in = entrada();
        if (array_key_exists('numero', $in)) ajuste_guardar('gps_sms_num', preg_replace('/[^0-9+]/', '', (string) $in['numero']));
        if (!empty($in['nuevo_token'])) ajuste_guardar('gps_sms_token', '');
        auditar('gps_sms_config', null, $u['id']); }
    responder(['numero' => (string) ajuste('gps_sms_num', ''), 'url' => url_base() . 'api/index.php?r=sms_entrante&t=' . gps_sms_token(), 'ultimo' => (int) ajuste('gps_sms_ultimo', 0)]);
}
case 'sms_entrante': {
    // 1.6.87: SMS recibidos en el número de la empresa, reenviados por una app pasarela (Android) o un proveedor (Twilio, etc.).
    // Acepta JSON {message|text|body, phoneNumber|from} (también {payload:{...}}) o formulario Body/From. Requiere ?t=<clave>.
    require_once __DIR__ . '/../lib/gps.php';
    limite('smsin:' . ip_cliente(), 600, 10);
    $tok = (string) ajuste('gps_sms_token', ''); if (strlen($tok) < 20 || !hash_equals($tok, (string) ($_GET['t'] ?? ''))) err('No autorizado', 403);
    if (!licencia_funcion('gps')) err('El rastreo GPS no está incluido en el plan contratado.', 402);
    $j = json_decode((string) file_get_contents('php://input'), true); $L = [];
    $uno = function ($x) use (&$L) { if (!is_array($x)) return; $p = isset($x['payload']) && is_array($x['payload']) ? $x['payload'] : $x; $m = $p['message'] ?? $p['text'] ?? $p['body'] ?? $p['Body'] ?? $p['msg'] ?? $p['content'] ?? null; if (is_string($m)) $L[] = [$m, (string) ($p['phoneNumber'] ?? $p['from'] ?? $p['From'] ?? $p['sender'] ?? '')]; };
    if (is_array($j)) { if (array_is_list($j)) foreach ($j as $x) $uno($x); else $uno($j); } else $uno($_POST + $_GET);
    $ok = 0; $mot = [];
    foreach (array_slice($L, 0, 50) as [$m, $de]) { [$a, $why] = gps_sms_procesar($m, $de); if ($a) $ok++; else $mot[] = $why; }
    if ($ok) ajuste_guardar('gps_sms_ultimo', (string) ahora_ms());
    if (isset($_POST['Body'])) { header('Content-Type: text/xml'); echo '<Response></Response>'; exit; } // Twilio espera TwiML
    responder(['ok' => true, 'aceptados' => $ok, 'rechazados' => $mot]);
}
case 'gps_dispositivos': {
    require_once __DIR__ . '/../lib/gps.php';
    $u = usuario_actual(); if (!in_array($u['rol'], ['admin', 'operador'], true)) err('Sin permiso', 403);
    if (!licencia_funcion('gps')) responder(['dispositivos' => [], 'plan' => false]);
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        esquema_gps_asig();
        // 1.9.38: teléfonos (app o Telegram) de un chofer que quedaron como custodio se corrigen por su ficha
        try { foreach (q("SELECT imei, asig_id FROM gps_dispositivos WHERE asig_tipo='custodio' AND (imei LIKE 'app-%' OR imei LIKE 'tg-%')")->fetchAll() as $gC) if (gps_es_chofer((string) $gC['asig_id'], false)) q("UPDATE gps_dispositivos SET asig_tipo='chofer' WHERE imei=?", [$gC['imei']]); } catch (Throwable $e) {}
        $L = q('SELECT id, imei, nombre, protocolo, placa, servicio_id, activo, ultimo, lat, lon, vel, asig_tipo, asig_id, asig_nombre, plataforma, url_externa, intervalo, sms_min FROM gps_dispositivos ORDER BY nombre')->fetchAll();
        [$di, $ds] = gps_app_def();
        foreach ($L as &$gx) { $kt = (int) ajuste('gpsk:' . substr((string) $gx['imei'], 0, 60), 0); $gx['k_url'] = $kt ?: null; } unset($gx); // 1.9.68 (GPS-04): último uso de k= en la dirección
        responder(['dispositivos' => $L, 'url' => url_base() . 'api/index.php?r=gps', 'app_def' => ['gps' => $di, 'sms' => $ds], 'odo_pend' => gps_odo_lista(), 'k_url' => ajuste('gps_k_url', 'si') !== 'no']);
    }
    if ($u['rol'] !== 'admin') err('Solo el coordinador.', 403);
    $in = entrada(); $imei = preg_replace('/[^A-Za-z0-9_.:-]/', '', (string) ($in['imei'] ?? ''));
    if (!empty($in['borrar'])) { q('DELETE FROM gps_dispositivos WHERE imei=?', [$imei]); auditar('gps_borrar', $imei, $u['id']); responder(['ok' => true]); }
    if (strlen($imei) < 3) err('Escriba el identificador del equipo (IMEI o el ID que muestra la app).');
    $prot = in_array($in['protocolo'] ?? '', ['app', 'owntracks', 'traccar-client', 'gpslogger', 'traccar-servidor', 'teltonika', 'concox', 'webhook', 'externa'], true) ? $in['protocolo'] : 'webhook';
    $d = q1('SELECT id FROM gps_dispositivos WHERE imei=?', [$imei]); $clave = null;
    $placa = strtoupper(preg_replace('/\s+/', '', (string) ($in['placa'] ?? '')));
    if ($d) q('UPDATE gps_dispositivos SET nombre=?, protocolo=?, placa=?, servicio_id=?, activo=? WHERE imei=?', [mb_substr((string) ($in['nombre'] ?? ''), 0, 120), $prot, $placa, (string) ($in['servicio_id'] ?? ''), empty($in['inactivo']) ? 1 : 0, $imei]);
    else { $clave = rtrim(strtr(base64_encode(random_bytes(12)), '+/', 'AB'), '='); q('INSERT INTO gps_dispositivos (id, imei, nombre, protocolo, placa, servicio_id, activo, creado, clave_hash) VALUES (?,?,?,?,?,?,1,?,?)', [nuevo_id(), $imei, mb_substr((string) ($in['nombre'] ?? ''), 0, 120), $prot, $placa, (string) ($in['servicio_id'] ?? ''), ahora_ms(), hash('sha256', 'gps:' . $clave)]); }
    if (!empty($in['nueva_clave']) && $d) { $clave = rtrim(strtr(base64_encode(random_bytes(12)), '+/', 'AB'), '='); q('UPDATE gps_dispositivos SET clave_hash=? WHERE imei=?', [hash('sha256', 'gps:' . $clave), $imei]); }
    // Asignación a una persona: chofer o custodio (la posición se pega a su servicio activo)
    esquema_gps_asig(); $at = in_array($in['asig_tipo'] ?? '', ['chofer', 'custodio'], true) ? $in['asig_tipo'] : null;
    q('UPDATE gps_dispositivos SET asig_tipo=?, asig_id=?, asig_nombre=? WHERE imei=?', [$at, $at ? mb_substr((string) ($in['asig_id'] ?? ''), 0, 80) : null, $at ? mb_substr((string) ($in['asig_nombre'] ?? ''), 0, 120) : null, $imei]);
    q('UPDATE gps_dispositivos SET intervalo=? WHERE imei=?', [max(1, min(60, (int) ($in['intervalo'] ?? 15) ?: 15)), $imei]);
    // GPS independiente de otra plataforma (Wialon, GPS Gate, Navixy…): nombre y enlace de seguimiento para abrirlo desde el sistema
    $ux = trim((string) ($in['url_externa'] ?? '')); if ($ux !== '' && !preg_match('#^https?://[^\s"<>]+$#i', $ux)) err('El enlace de seguimiento debe empezar con https://');
    q('UPDATE gps_dispositivos SET plataforma=?, url_externa=? WHERE imei=?', [mb_substr(trim(strip_tags((string) ($in['plataforma'] ?? ''))), 0, 80), mb_substr($ux, 0, 500), $imei]);
    auditar('gps_equipo', $imei, $u['id']);
    responder(['ok' => true, 'clave' => $clave, 'url' => url_base() . 'api/index.php?r=gps']);
}
/* 1.9.68 (auditoría 2.1): lecturas de odómetro que no pasaron la validación. El coordinador las aprueba o las rechaza. */
case 'gps_odo_pendientes': {
    require_once __DIR__ . '/../lib/gps.php'; $u = usuario_actual(); if (!in_array($u['rol'], ['admin', 'operador'], true)) err('Sin permiso', 403);
    if (!licencia_funcion('gps')) err('El rastreo GPS no está incluido en el plan contratado.', 402);
    responder(['lecturas' => gps_odo_lista(!empty($_GET['todas']))]);
}
case 'gps_odo_resolver': {
    solo_post(); require_once __DIR__ . '/../lib/gps.php'; $u = solo_admin(); if (!licencia_funcion('gps')) err('El rastreo GPS no está incluido en el plan contratado.', 402);
    $in = entrada(); $ac = (string) ($in['accion'] ?? ''); if (!in_array($ac, ['aprobar', 'rechazar'], true)) err('Acción no válida.', 400);
    try { gps_odo_resolver((int) ($in['id'] ?? 0), $ac === 'aprobar', $u['id'], (string) ($in['nota'] ?? '')); } catch (RuntimeException $e) { err($e->getMessage(), 409); }
    responder(['ok' => true, 'lecturas' => gps_odo_lista()]);
}
/* 1.9.68 (GPS-04): permitir o no la clave en la dirección (k=) para equipos que no pueden mandar encabezados */
case 'gps_k_url': {
    solo_post(); $u = solo_admin(); $si = !empty(entrada()['permitir']); ajuste_guardar('gps_k_url', $si ? 'si' : 'no'); auditar('gps_k_url', $si ? 'permitida' : 'desactivada', $u['id']); responder(['ok' => true, 'k_url' => $si]);
}
case 'docs_ejemplo': { // 1.9.74: «Ver ejemplo» del correo de novedad o de cumplido con la plantilla elegida (datos de demostración)
    solo_admin(); $t = (string) ($_GET['tipo'] ?? ''); $p = (string) ($_GET['tpl'] ?? '');
    if (!in_array($t, ['nov', 'cum'], true) || !in_array($p, ['clasico', 'A', 'B', 'C', 'D', 'E'], true)) err('Ejemplo no válido');
    require_once __DIR__ . '/../lib/docs_ejemplo.php'; $x = docs_ejemplo_correo($t, $p); responder(['asunto' => $x['asunto'], 'html' => $x['html']]);
}
case 'correos_catalogo': { // 1.9.80: «Correos del sistema»: lista de correos con sus textos originales (es, en, pt)
    solo_admin(); require_once __DIR__ . '/../lib/correos_editables.php'; responder(['correos' => ce_catalogo_publico()]);
}
case 'correos_vista': { // 1.9.80: vista previa de un correo con el borrador (sin guardarlo)
    solo_admin(); $b = entrada(); require_once __DIR__ . '/../lib/correos_editables.php'; require_once __DIR__ . '/../lib/correo.php';
    ce_borrador(is_array($b['correos'] ?? null) ? $b['correos'] : null, is_array($b['dis'] ?? null) ? $b['dis'] : null);
    try { [$as, $h] = ce_vista((string) ($b['clave'] ?? ''), (string) ($b['idioma'] ?? 'es')); } catch (RuntimeException $e) { err($e->getMessage()); }
    responder(['asunto' => $as, 'html' => $h]);
}
case 'correos_prueba': { // 1.9.80: envía el ejemplo de un correo (con los textos guardados) a un correo de prueba
    solo_admin(); $b = entrada(); $para = trim((string) ($b['correo'] ?? '')); if (!filter_var($para, FILTER_VALIDATE_EMAIL)) err('Escriba un correo válido para la prueba.');
    require_once __DIR__ . '/../lib/correos_editables.php'; require_once __DIR__ . '/../lib/correo.php';
    try { [$as, $h] = ce_vista((string) ($b['clave'] ?? ''), (string) ($b['idioma'] ?? 'es')); enviar_correo([$para], '[Prueba] ' . $as, strip_tags($as), $h); } catch (RuntimeException $e) { err($e->getMessage()); } catch (Throwable $e) { err('No se pudo enviar la prueba: ' . $e->getMessage()); }
    responder(['ok' => true]);
}
case 'docs_prueba': { // 1.9.74: «Enviar un correo de prueba»: el de novedad y el de cumplido con las plantillas guardadas
    solo_admin(); $b = entrada(); $para = trim((string) ($b['correo'] ?? ''));
    if (!filter_var($para, FILTER_VALIDATE_EMAIL)) err('Escriba un correo válido para la prueba.');
    require_once __DIR__ . '/../lib/docs_ejemplo.php'; require_once __DIR__ . '/../lib/correo.php';
    docs_prueba_enviar($para);
    auditar('docs_prueba', 'Correo de prueba de los diseños a ' . $para); responder(['ok' => true, 'enviados' => 2]);
}
case 'servicio_recorrido': { // 1.9.73: recorrido real del servicio (mapa del correo y del PDF)
    $u = usuario_actual(); if (!in_array($u['rol'], ['admin', 'operador'], true)) err('Sin permiso', 403);
    $sid = (string) ($_GET['sid'] ?? ''); if (!preg_match('/^[A-Za-z0-9_-]{1,80}$/', $sid)) err('Servicio no válido');
    require_once __DIR__ . '/../lib/gps.php'; responder(['puntos' => gps_recorrido_servicio($sid)]);
}
case 'gps_ruta': {
    $u = usuario_actual(); if (!in_array($u['rol'], ['admin', 'operador'], true)) err('Sin permiso', 403); // 1.7.5: antes un destinatario podía ver el recorrido de cualquier equipo
    if (!licencia_funcion('gps')) err('El rastreo GPS no está incluido en el plan contratado.', 402);
    $imei = (string) ($_GET['imei'] ?? ''); $desde = (int) ($_GET['desde'] ?? (ahora_ms() - 86400000)); $hasta = (int) ($_GET['hasta'] ?? 0);
    if ($hasta > $desde) { $pts = q('SELECT t, lat, lon, vel FROM gps_posiciones WHERE imei=? AND t>? AND t<=? ORDER BY t LIMIT 12000', [$imei, $desde, $hasta])->fetchAll(); responder(['puntos' => $pts]); }
    responder(['puntos' => q('SELECT t, lat, lon, vel FROM gps_posiciones WHERE imei=? AND t>? ORDER BY t LIMIT 3000', [$imei, $desde])->fetchAll()]);
}

/* ----- Verificación en dos pasos con app de códigos ----- */
case 'limpieza_cfg': {
    solo_admin(); require_once __DIR__ . '/../lib/limpieza.php';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') { $in = entrada(); limpieza_guardar_cfg($in); auditar('limpieza_config', null, usuario_actual()['id']); }
    $res = json_decode((string) ajuste('limpieza_resumen', ''), true);
    responder(['cfg' => limpieza_cfg(), 'ultima' => (int) ajuste('limpieza_ultima', 0) * 1000, 'resumen' => $res, 'previa' => limpieza_ejecutar(true)]);
}
case 'limpieza_ejecutar': {
    solo_post(); $u = solo_admin(); require_once __DIR__ . '/../lib/limpieza.php';
    $r = limpieza_ejecutar(false, $u['id']); responder(['ok' => true, 'r' => $r]);
}
case 'usuario_dos_reset': {
    // Para quien perdió su teléfono, su app de códigos o su passkey: borra su verificación en dos pasos y los equipos de confianza. En el próximo ingreso recibe el código por correo/Telegram/SMS y puede elegir otro método.
    solo_post(); $a = usuario_actual(); if ($a['rol'] !== 'admin') err('Solo el coordinador.', 403);
    $in = entrada(); $u = q1('SELECT * FROM usuarios WHERE id=?', [(string) ($in['uid'] ?? '')]);
    if (!$u || $u['rol'] === 'escolta') err('Usuario no encontrado.', 404);
    if ($u['rol'] === 'admin' && $u['id'] !== $a['id'] && $a['id'] !== primer_admin_id()) err('Solo el coordinador principal puede restablecer a otro coordinador.', 403);
    foreach (['2fa:', '2fa_disp:', '2fa_canal:', 'totp_p:', '2fa_metodo:', '2fa_cfg:', 'passkeys:', 'fuerte_plazo:', '2fa_dispF:'] as $k) { try { ajuste_guardar($k . $u['id'], ''); } catch (Throwable $e) {} }
    q('UPDATE usuarios SET totp=NULL, intentos=0, bloqueado_hasta=0 WHERE id=?', [$u['id']]); sesion_revocar_usuario($u['id'], 'usuario');
    auditar('dos_pasos_restablecido', $u['usuario'], $a['id'], 'aviso'); responder(['ok' => true]);
}
case 'dos_pasos': {
    $u = usuario_actual();
    require_once __DIR__ . '/../lib/mensajeria.php';
    $in = $_SERVER['REQUEST_METHOD'] === 'POST' ? entrada() : []; $acc = (string) ($in['accion'] ?? '');
    // 1.9.105: custodios y choferes solo manejan sus passkeys (su código de ingreso lo define la sala de control)
    if ($u['rol'] === 'escolta') {
        if ($acc === '') responder(['passkeys' => array_map(fn($c) => ['id' => $c['id'], 'nombre' => $c['nombre'] ?? 'Llave', 'creado' => $c['creado'] ?? 0, 'uso' => $c['uso'] ?? 0], passkeys_de($u['id'])), 'escolta' => true]);
        if ($acc === 'passkey_quitar') { $id = (string) ($in['id'] ?? ''); passkeys_guardar($u['id'], array_values(array_filter(passkeys_de($u['id']), fn($c) => $c['id'] !== $id))); auditar('dos_pasos_passkey', 'quitada', $u['id'], 'aviso'); responder(['ok' => true]); }
        if (!in_array($acc, ['passkey_opciones', 'passkey_registrar'], true)) err('No aplica al custodio.', 400);
    }
    $pf = doc_get('perfiles/' . $u['id']) ?: []; $correo = (string) ($pf['correo'] ?? ''); $tel = (string) ($pf['tel'] ?? '');
    $conf_clave = function () use ($u, $in) { confirmar_accion($u, $in, 'dos_pasos'); };
    $fallback = function () use ($u, $pf, $correo, $tel) { $d = dos_canales($correo, $tel, $pf); $m = ''; foreach (['correo', 'telegram', 'sms', 'whatsapp'] as $x) if (in_array($x, $d, true)) { $m = $x; break; } ajuste_guardar('2fa_metodo:' . $u['id'], $m); };
    $agregarAct = function ($mt) use ($u, $pf) { $a = dos_activos($u, $pf); if (!in_array($mt, $a, true)) $a[] = $mt; ajuste_guardar('2fa_activos:' . $u['id'], json_encode(array_values($a))); };
    if ($acc === '') {
        $M = dos_metodo($u, $pf); $PK = passkeys_de($u['id']);
        responder(['metodo' => $M['metodo'], 'app' => !empty($u['totp']), 'passkeys' => array_map(fn($c) => ['id' => $c['id'], 'nombre' => $c['nombre'] ?? 'Llave', 'creado' => $c['creado'] ?? 0, 'uso' => $c['uso'] ?? 0], $PK),
            'canales' => dos_canales($correo, $tel, $pf), 'activos' => dos_activos($u, $pf), 'razones' => dos_razones($correo, $tel, $pf), 'correo' => $correo ? preg_replace('/^(.).*(@.*)$/', '$1•••$2', $correo) : '', 'tel' => $tel ? '•••' . substr(preg_replace('/\D/', '', $tel), -3) : '', 'https' => (es_https() && !filter_var(wa_host(), FILTER_VALIDATE_IP)) || preg_match('/^(localhost|127\.0\.0\.1)$/', wa_host()),
            'siempre' => !empty(((doc_get('config/general') ?: [])['seguridad']['dosPasosSiempre'] ?? false))]);
    }
    // Método por mensaje: se envía un código de prueba al canal elegido y solo se guarda si el usuario lo escribe bien
    if ($acc === 'probar') {
        $cn = (string) ($in['canal'] ?? ''); if (!in_array($cn, dos_canales($correo, $tel, $pf), true)) err('Ese canal no está disponible: revise su correo, teléfono y Telegram en «Mi perfil».');
        limite('2faprobar:' . $u['id'], 6, 15); $c = (string) random_int(100000, 999999);
        ajuste_guardar('2fa_cfg:' . $u['id'], json_encode(['h' => password_hash($c, PASSWORD_DEFAULT), 'e' => time() + 600, 'n' => 0, 'c' => $cn]));
        if (!dos_enviar($cn, $c, $correo, $tel, $pf, 'metodo')) err('No se pudo enviar el código por ' . dos_nombre($cn) . '. Revise la configuración de ese canal.', 503);
        responder(['ok' => true, 'destino' => dos_destino($cn, $correo, $tel, $pf)]);
    }
    if ($acc === 'metodo' || $acc === 'activar_metodo') {
        $mt = (string) ($in['metodo'] ?? ''); $solo = $acc === 'activar_metodo';
        $ajusta = function () use ($u, $mt, $solo, $pf, $in) { $hay = dos_metodo($u, $pf)['metodo'] ?? ''; if (!$solo || !empty($in['principal']) || $hay === '' || $hay === 'auto') ajuste_guardar('2fa_metodo:' . $u['id'], $mt); };
        if (in_array($mt, ['correo', 'sms', 'whatsapp', 'telegram'], true)) {
            $g = json_decode((string) ajuste('2fa_cfg:' . $u['id'], ''), true); $cod = preg_replace('/\D/', '', (string) ($in['codigo'] ?? ''));
            if (!$g || ($g['c'] ?? '') !== $mt || ($g['e'] ?? 0) < time() || ($g['n'] ?? 0) >= 5) err('Primero pida el código de prueba.');
            if (!password_verify($cod, $g['h'])) { $g['n']++; ajuste_guardar('2fa_cfg:' . $u['id'], json_encode($g)); err('Código incorrecto.', 401); }
            ajuste_guardar('2fa_cfg:' . $u['id'], ''); ajuste_guardar('2fa_canal:' . $u['id'], $mt); $agregarAct($mt); $ajusta();
        } elseif ($mt === 'app') { if (empty($u['totp'])) err('Primero active la app de códigos.'); $agregarAct($mt); $ajusta(); }
        elseif ($mt === 'passkey') { if (!passkeys_de($u['id'])) err('Primero registre una passkey o llave de seguridad.'); $agregarAct($mt); $ajusta(); }
        else err('Método no válido.');
        auditar('dos_pasos_metodo', $mt, $u['id'], 'aviso'); responder(['ok' => true]);
    }
    if ($acc === 'principal') { // «Hacer principal»: debe estar encendido
        $mt = (string) ($in['metodo'] ?? ''); if (!in_array($mt, dos_activos($u, $pf), true)) err('Primero encienda ese método.');
        ajuste_guardar('2fa_metodo:' . $u['id'], $mt); auditar('dos_pasos_metodo', $mt, $u['id'], 'aviso'); responder(['ok' => true]);
    }
    if ($acc === 'desactivar') { // apaga uno; siempre debe quedar al menos uno encendido
        $mt = (string) ($in['metodo'] ?? ''); $a = array_values(array_diff(dos_activos($u, $pf), [$mt]));
        if (!$a) err('Siempre debe haber al menos un método activo: encienda otro antes de apagar este.');
        ajuste_guardar('2fa_activos:' . $u['id'], json_encode($a));
        if ((string) ajuste('2fa_metodo:' . $u['id'], '') === $mt) ajuste_guardar('2fa_metodo:' . $u['id'], $a[0]);
        auditar('dos_pasos_metodo', 'apaga ' . $mt, $u['id'], 'aviso'); responder(['ok' => true]);
    }
    if ($acc === 'iniciar') {
        $sec = b32_enc(random_bytes(20)); ajuste_guardar('totp_p:' . $u['id'], cifrar($sec));
        $emp = (string) ((doc_get('config/general') ?: [])['marca']['nombre'] ?? 'Rastreo Carga Critica');
        $cuenta = rawurlencode($emp . ':' . ($u['usuario'] ?: $u['nombre']));
        responder(['secreto' => trim(chunk_split($sec, 4, ' ')), 'uri' => "otpauth://totp/$cuenta?secret=$sec&issuer=" . rawurlencode($emp) . '&digits=6&period=30']);
    }
    if ($acc === 'activar') {
        $p = ajuste('totp_p:' . $u['id']); if (!$p) err('Vuelva a empezar la configuración.');
        $sec = descifrar($p); limite('totpact:' . $u['id'], 10, 15);
        if (!totp_verificar($sec, $in['codigo'] ?? '', $u['id'])) err('El código no coincide. Revise que la hora del teléfono sea automática y escriba el código actual.');
        q('UPDATE usuarios SET totp=? WHERE id=?', [cifrar($sec), $u['id']]); ajuste_guardar('totp_p:' . $u['id'], ''); $agregarAct('app'); if (dos_metodo($u, $pf)['metodo'] === '' || dos_metodo($u, $pf)['metodo'] === 'auto') ajuste_guardar('2fa_metodo:' . $u['id'], 'app');
        auditar('dos_pasos_app', 'activada', $u['id'], 'aviso'); responder(['ok' => true]);
    }
    $ultimoFuerte = function ($mt) use ($u) { if (dos_fuerte_exigido($u) && dos_fuerte_metodos($u) === [$mt] && !($mt === 'passkey' && count(passkeys_de($u['id'])) > 1)) err('Su empresa exige app de códigos o passkey a los coordinadores: configure otro de esos métodos antes de quitar este.'); }; // 1.9.19
    if ($acc === 'quitar') {
        $ultimoFuerte('app'); $conf_clave(); q('UPDATE usuarios SET totp=NULL WHERE id=?', [$u['id']]);
        if ((string) ajuste('2fa_metodo:' . $u['id'], '') === 'app') $fallback();
        auditar('dos_pasos_app', 'quitada', $u['id'], 'aviso'); responder(['ok' => true]);
    }
    // Passkey / llave de seguridad (WebAuthn)
    if ($acc === 'passkey_opciones') {
        $PK = passkeys_de($u['id']);
        responder(['challenge' => wa_desafio($u['id'], 'reg'), 'rp' => ['name' => (string) (((doc_get('config/general') ?: [])['marca']['nombre'] ?? '') ?: 'Custodiapp'), 'id' => wa_host()],
            'user' => ['id' => b64u_enc(hash('sha256', $u['id'], true)), 'name' => (string) ($u['usuario'] ?: $u['nombre']), 'displayName' => (string) $u['nombre']],
            'pubKeyCredParams' => [['type' => 'public-key', 'alg' => -7], ['type' => 'public-key', 'alg' => -257]],
            'authenticatorSelection' => ['residentKey' => 'preferred', 'userVerification' => 'preferred'], 'attestation' => 'none', 'timeout' => 60000,
            'excludeCredentials' => array_map(fn($c) => ['type' => 'public-key', 'id' => $c['id']], $PK)]);
    }
    if ($acc === 'passkey_registrar') {
        limite('wareg:' . $u['id'], 10, 15);
        try { $r = wa_registrar($u['id'], $in); } catch (Throwable $e) { err($e->getMessage(), 400); }
        $PK = passkeys_de($u['id']); foreach ($PK as $c) if ($c['id'] === $r['id']) err('Esa llave ya está registrada.');
        $PK[] = ['id' => $r['id'], 'pem' => $r['pem'], 'cnt' => $r['cnt'], 'alg' => $r['alg'], 'nombre' => mb_substr(trim((string) ($in['nombre'] ?? '')) ?: 'Passkey', 0, 40), 'creado' => time()];
        passkeys_guardar($u['id'], $PK); if ($u['rol'] !== 'escolta') { $agregarAct('passkey'); if (count($PK) === 1) ajuste_guardar('2fa_metodo:' . $u['id'], 'passkey'); }
        auditar('dos_pasos_passkey', 'registrada', $u['id'], 'aviso'); responder(['ok' => true]);
    }
    if ($acc === 'passkey_quitar') {
        $ultimoFuerte('passkey'); $conf_clave(); $id = (string) ($in['id'] ?? ''); $PK = array_values(array_filter(passkeys_de($u['id']), fn($c) => $c['id'] !== $id)); passkeys_guardar($u['id'], $PK);
        if (!$PK && (string) ajuste('2fa_metodo:' . $u['id'], '') === 'passkey') $fallback();
        auditar('dos_pasos_passkey', 'quitada', $u['id'], 'aviso'); responder(['ok' => true]);
    }
    err('Acción no válida.');
}

/* ----- Sesiones: el coordinador cierra las sesiones de un usuario (p. ej. perdió el teléfono) ----- */
case 'sesiones_cerrar': {
    solo_post(); $a = solo_admin(); $uid = (string) (entrada()['uid'] ?? '');
    $n = sesion_revocar_usuario($uid, 'usuario');
    if (!empty(entrada()['quitar_app'])) { q('UPDATE usuarios SET totp=NULL WHERE id=?', [$uid]); foreach (['2fa_metodo:', '2fa_cfg:', 'passkeys:'] as $k2) ajuste_guardar($k2 . $uid, ''); auditar('dos_pasos_reiniciada', $uid, $a['id'], 'aviso'); }
    ajuste_guardar('2fa_disp:' . $uid, '[]');
    auditar('sesiones_cerradas', $uid . ' (' . $n . ')', $a['id']); responder(['ok' => true, 'cerradas' => $n]);
}
case 'sesiones_info': {
    $a = solo_admin(); $o = [];
    foreach (q('SELECT usuario_id, MAX(COALESCE(visto, creado)) v, COUNT(*) n FROM sesiones WHERE expira>? GROUP BY usuario_id', [ahora_ms()])->fetchAll() as $s) $o[$s['usuario_id']] = ['visto' => (int) $s['v'], 'n' => (int) $s['n']];
    $app = []; foreach (q("SELECT id FROM usuarios WHERE totp IS NOT NULL AND totp<>''")->fetchAll() as $x) $app[] = $x['id'];
    $met = []; require_once __DIR__ . '/../lib/mensajeria.php'; foreach (q("SELECT * FROM usuarios WHERE rol<>'escolta'")->fetchAll() as $x) $met[$x['id']] = dos_metodo($x, doc_get('perfiles/' . $x['id']) ?: [])['metodo'];
    responder(['sesiones' => $o, 'app' => $app, 'metodos' => $met]);
}

/* ----- 1.9.0: el bot de Telegram de la empresa toma su nombre y datos ----- */
case 'telegram_personalizar': { solo_post(); $a = solo_admin(); require_once __DIR__ . '/../lib/telegram.php'; $r0 = tg_personalizar(true); auditar('telegram_personalizado', $r0['ok'] ? 'ok' : 'con errores', $a['id']); responder($r0); }

/* ----- 1.9.44: Telegram con una cuenta normal (TelegramApiServer): conexión, chats, grupos y envío ----- */
case 'tgu_estado': case 'tgu_config': case 'tgu_login': case 'tgu_webhook_set': case 'tgu_sinc': case 'tgu_lista': case 'tgu_chat': case 'tgu_enviar': case 'tgu_nuevo': {
    $u = usuario_actual(); if (!in_array($u['rol'], ['admin', 'operador'], true)) err('Sin permiso.', 403);
    require_once __DIR__ . '/../lib/mensajeria.php'; require_once __DIR__ . '/../lib/tg_cuenta.php';
    if (!licencia_ok_funcion('telegram')) err('Telegram no está incluido en el plan contratado.', 403);
    try {
        if ($r === 'tgu_estado') { $c = tgu_cfg(); $o = ['cfg' => ['activo' => (bool) $c['activo'], 'url' => $c['url'], 'usuario' => $c['usuario'], 'sesion' => $c['sesion'], 'tope_nuevos' => (int) $c['tope_nuevos'], 'espera_nuevos' => (int) $c['espera_nuevos']], 'clave' => (bool) cfg('tgu_clave'), 'webhook' => $c['url'] !== '' && cfg('tgu_secreto') ? tgu_webhook_url() : ''];
            $o += $c['url'] !== '' ? tgu_estado() : ['estado' => 'sin_configurar']; $o['hoy_nuevos'] = (int) ajuste('tgu_nuevos:' . date('Y-m-d'), '0'); responder($o); }
        if ($r === 'tgu_lista') { $f = (string) ($_GET['f'] ?? 'todos'); if (!in_array($f, ['todos', 'personas', 'grupos', 'canales', 'no_leidos'], true)) $f = 'todos';
            responder(['listo' => tgu_listo(), 'chats' => tgu_lista($f, mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80)), 'sinc' => (int) ajuste('tgu_sinc', '0')]); }
        if ($r === 'tgu_chat') { $p = (string) ($_GET['peer'] ?? ''); if (!tgu_peer_ok($p)) err('Chat no válido.'); tgu_esquema(); $c = q1('SELECT * FROM tgu_chats WHERE peer=?', [$p]); if (!$c) err('Chat no encontrado.', 404);
            if (!empty($_GET['cargar']) && tgu_listo()) { try { tgu_historial($p, 50); } catch (RuntimeException $e) {} $c = q1('SELECT * FROM tgu_chats WHERE peer=?', [$p]); }
            $M = array_reverse(q('SELECT msg_id, dir, tipo, texto, t, de, autor FROM tgu_mensajes WHERE peer=? ORDER BY t DESC, msg_id DESC LIMIT 100', [$p])->fetchAll());
            $nom = []; foreach (q('SELECT id, nombre FROM usuarios')->fetchAll() as $x) $nom[$x['id']] = $x['nombre'];
            foreach ($M as &$m) { $m['msg_id'] = (int) $m['msg_id']; $m['t'] = (int) $m['t']; $m['autor_nombre'] = $nom[$m['autor']] ?? ''; unset($m['autor']); } unset($m);
            if ((int) $c['no_leidos']) q('UPDATE tgu_chats SET no_leidos=0 WHERE peer=?', [$p]);
            responder(['chat' => ['peer' => $c['peer'], 'tipo' => $c['tipo'], 'titulo' => (string) ($c['titulo'] ?: ($c['usuario'] ? '@' . $c['usuario'] : $c['peer'])), 'usuario' => (string) $c['usuario']], 'mensajes' => $M]); }
        solo_post(); $in = entrada();
        if ($r === 'tgu_config') { if ($u['rol'] !== 'admin') err('Solo el coordinador configura la cuenta de Telegram.', 403);
            $url = rtrim(trim((string) ($in['url'] ?? '')), '/'); if ($url !== '' && !owa_url_ok($url)) err('La dirección debe ser del mismo servidor (http://127.0.0.1:9503) o https con dominio público.');
            $ses = trim((string) ($in['sesion'] ?? '')); if (!tgu_sesion_ok($ses)) err('Nombre de sesión no válido (letras, números, guion y guion bajo).');
            $us = trim((string) ($in['usuario'] ?? '')); if ($us !== '' && !preg_match('/^[A-Za-z0-9._-]{1,60}$/', $us)) err('Usuario no válido.');
            if (($in['clave'] ?? '') !== '') { if (!preg_match('/^[\x21-\x7e]{6,200}$/', (string) $in['clave'])) err('La clave no es válida.'); if (!cfg_guardar(['tgu_clave' => (string) $in['clave']])) err('No se pudo guardar config.local.php (permiso de escritura).'); }
            $g = doc_get('config/general') ?: []; $g['mensajeria']['tgu'] = ['activo' => !empty($in['activo']), 'url' => $url, 'usuario' => $us, 'sesion' => $ses, 'tope_nuevos' => max(1, min(200, (int) ($in['tope_nuevos'] ?? 30))), 'espera_nuevos' => max(5, min(600, (int) ($in['espera_nuevos'] ?? 20)))];
            doc_put('config/general', $g, $u['id']); auditar('tgu_config', $url, $u['id']); responder(['ok' => true]); }
        if ($r === 'tgu_login') { if ($u['rol'] !== 'admin') err('Solo el coordinador conecta la cuenta de Telegram.', 403); limite('tgu_login:' . $u['id'], 10, 600);
            $o = tgu_login((string) ($in['paso'] ?? ''), (string) ($in['valor'] ?? '')); if (($o['estado'] ?? '') === 'conectado') { try { tgu_registrar_webhook(); $o['webhook'] = true; } catch (RuntimeException $e) { $o['aviso'] = $e->getMessage(); } auditar('tgu_conectado', $o['cuenta']['usuario'] ?? '', $u['id']); }
            responder($o); }
        if ($r === 'tgu_webhook_set') { if ($u['rol'] !== 'admin') err('Sin permiso.', 403); tgu_registrar_webhook(); responder(['ok' => true]); }
        if (!tgu_listo()) err('Active y configure la cuenta de Telegram en Integraciones.');
        if ($r === 'tgu_sinc') { limite('tgu_sinc:' . $u['id'], 6, 60); responder(tgu_sincronizar(80)); }
        limite('tgu_env:' . $u['id'], 30, 60);
        if ($r === 'tgu_enviar') { $o = tgu_enviar((string) ($in['peer'] ?? ''), (string) ($in['texto'] ?? ''), $u['id']); responder(['ok' => true] + $o); }
        if ($r === 'tgu_nuevo') { $o = tgu_nuevo_contacto((string) ($in['destino'] ?? ''), (string) ($in['texto'] ?? ''), $u['id'], mb_substr(trim((string) ($in['nombre'] ?? '')), 0, 60)); auditar('tgu_nuevo_contacto', mb_substr((string) ($in['destino'] ?? ''), 0, 40), $u['id']); responder(['ok' => true] + $o); }
    } catch (RuntimeException $e) { err($e->getMessage()); }
    err('Acción no válida.');
}

/* ----- 1.9.48: copia nocturna en Google Drive (solo coordinador) ----- */
case 'aprobar_convoy': {
    /* 1.9.59: la sala aprueba de una vez los reportes de un convoy (los envió el custodio con «Reporte para todo el convoy») */
    solo_post(); $u = usuario_actual(); if (!in_array($u['rol'], ['admin', 'operador'], true)) err('Solo la sala de control.', 403);
    $g = preg_replace('/[^A-Za-z0-9_-]/', '', (string) (entrada()['grupo'] ?? '')); if ($g === '') err('Falta el convoy.', 400); limite('aprconv:' . $u['id'], 30, 10);
    require_once __DIR__ . '/../lib/tg_sala.php'; require_once __DIR__ . '/../lib/tg_reporte.php';
    $pf = ctx_usuario($u)['perfil'] ?? []; $nom = trim((string) ($pf['nombre'] ?? $u['nombre'] ?? '')) ?: 'Sala de control';
    [$n, $e] = tgs_aprobar_convoy($g, ['uid' => $u['id'], 'nombre' => $nom], '');
    responder(['aprobados' => $n, 'errores' => $e]);
}
case 'cambio_operador': {
    /* 1.9.54: un operador asume el monitoreo de uno o varios servicios: queda como reporte de la sala (llega al cliente como
       cualquier reporte) y se avisa a los custodios y choferes del servicio por Telegram y WhatsApp */
    solo_post(); $u = usuario_actual(); if (!in_array($u['rol'], ['admin', 'operador'], true)) err('Solo la sala de control.', 403);
    $in = entrada(); $ids = array_slice(array_values(array_unique(array_filter(array_map(fn($x) => preg_replace('/[^A-Za-z0-9_-]/', '', (string) $x), (array) ($in['sids'] ?? []))))), 0, 60);
    if (!$ids) err('Elija al menos un servicio.', 400); limite('opcambio:' . $u['id'], 20, 10);
    require_once __DIR__ . '/../lib/tg_sala.php'; require_once __DIR__ . '/../lib/tg_reporte.php'; require_once __DIR__ . '/../lib/mensajeria.php';
    $pf = ctx_usuario($u)['perfil'] ?? []; $nom = trim((string) ($pf['nombre'] ?? $u['nombre'] ?? '')) ?: 'Operador de la sala'; $tel = trim((string) ($pf['tel'] ?? ''));
    $ok = 0; $avisos = 0; $txt = 'Desde ahora este servicio lo monitorea ' . $nom . ($tel !== '' ? ' (' . $tel . ')' : '') . ', de la sala de control.';
    foreach ($ids as $sid) {
        $sv = doc_get('servicios/' . $sid); if (!$sv || ($sv['estado'] ?? '') === 'entregado') continue;
        if ((string) ($sv['operador']['uid'] ?? '') === (string) $u['id']) continue;
        $rep = ['t' => gmdate('Y-m-d\TH:i:s.v\Z'), 'ubicacion' => (string) (($sv['ubicacion'] ?? '') ?: 'Sala de control'), 'coords' => (string) ($sv['coords'] ?? ''), 'estado' => (string) (($sv['estado'] ?? '') ?: 'programado'),
            'novedadTipo' => 'Cambio de operador de monitoreo', 'novedad' => $txt, 'porId' => $u['id'], 'porNombre' => $nom, 'fuente' => 'sala'];
        try { tgs_publicar($sid, $sv, $rep, $u['id']); } catch (Throwable $e) { error_log('[rcc] cambio operador: ' . $e->getMessage()); continue; }
        $s2 = doc_get('servicios/' . $sid) ?: $sv; $s2['operador'] = ['uid' => $u['id'], 'nombre' => $nom, 'tel' => $tel, 't' => $rep['t']]; doc_put('servicios/' . $sid, $s2, $u['id']); $ok++;
        $msg = 'Servicio ' . ($sv['numero'] ?? '') . ': ' . $txt;
        foreach ([['escoltas', $sv['escolta']['escId'] ?? ''], ['escoltas', $sv['escolta2']['escId'] ?? ''], ['conductores', $sv['conductor']['conId'] ?? ''], ['conductores', $sv['conductor2']['conId'] ?? '']] as [$col, $pid]) {
            if ($pid === '' || !($fi = doc_get($col . '/' . $pid))) continue;
            $tg = ltrim(strtolower(trim((string) ($fi['telegram'] ?? ''))), '@');
            if ($tg !== '') { $ch = q1('SELECT chat_id FROM telegram_chats WHERE LOWER(usuario)=?', [$tg]); if ($ch) { try { tgr_enviar($ch['chat_id'], '👤 <b>Cambio de operador</b>' . "\n" . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8')); $avisos++; } catch (Throwable $e) {} } }
            if (!empty($fi['tel'])) { try { if (msg_encolar('whatsapp', $fi['tel'], '👤 ' . $msg, ['clave' => 'opc:' . $sid . ':' . $u['id'] . ':' . $pid])) $avisos++; } catch (Throwable $e) {} }
        }
    }
    try { auditar('cambio_operador', $nom . ' · ' . $ok . ' servicios', $u['id']); } catch (Throwable $e) {}
    responder(['ok' => true, 'servicios' => $ok, 'avisos' => $avisos, 'nombre' => $nom]);
}
case 'correos_baja': {
    /* 1.9.107 (pedido del dueño): correos que se dieron de baja con el enlace del correo. GET: la lista; POST {accion:'reactivar', correo}: la sala
       lo vuelve a agregar a sabiendas (queda quién y cuándo) y deja de avisar. */
    $u = usuario_actual(); if (!in_array($u['rol'], ['admin', 'operador'], true)) err('Sin permiso.', 403);
    $B = json_decode((string) ajuste('correos_baja', '{}'), true) ?: [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') { $in = entrada(); $c = strtolower(trim((string) ($in['correo'] ?? '')));
        if (($in['accion'] ?? '') !== 'reactivar' || !isset($B[$c])) err('Correo no encontrado en las bajas.', 404);
        $B[$c]['reactivado'] = ['t' => gmdate('c'), 'por' => (string) ($u['nombre'] ?? '')]; ajuste_guardar('correos_baja', json_encode($B));
        auditar('baja_reactivada', substr($c, 0, 3) . '…', $u['id'], 'aviso'); responder(['ok' => true]); }
    $o = []; foreach ($B as $c => $x) $o[] = ['correo' => (string) $c, 't' => (string) ($x['t'] ?? ''), 'n' => (int) ($x['n'] ?? 0), 'reactivado' => $x['reactivado'] ?? null];
    usort($o, fn($a, $b) => strcmp($b['t'], $a['t'])); responder(['bajas' => $o]);
}
case 'enlace_servicio': {
    /* 1.9.106: enlace público del servicio (informe y cumplido) para quien puede ver el servicio. Si aún no tiene, se crea
       (antes solo lo creaba la sala al enviar el reporte, y el custodio o el visitante no podían descargar el cumplido). */
    solo_post(); $u = usuario_actual(); $in = entrada(); limite('enl:' . $u['id'], 60, 10);
    $sid = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($in['servicioId'] ?? '')); $sv = doc_get('servicios/' . $sid);
    $ctx = ctx_usuario($u); if (!$sv || !puede_leer($ctx, 'servicios/' . $sid, $sv)) err('Servicio no encontrado.', 404);
    $tk = (string) ($sv['tokenPublico'] ?? '');
    if ($tk === '') { $tk = bin2hex(random_bytes(12)); $sv['tokenPublico'] = $tk; doc_put('servicios/' . $sid, $sv, 'servidor'); auditar('enlace_creado', (string) ($sv['numero'] ?? $sid), $u['id']); }
    responder(['ok' => true, 'token' => $tk]);
}
case 'nav_ruta': {
    /* 1.9.51: ruta más corta hasta el destino para la navegación del custodio o chofer (o de la sala de control) */
    solo_post(); $u = usuario_actual(); $in = entrada(); limite('nav:' . $u['id'], 40, 10); require_once __DIR__ . '/../lib/navegar.php';
    $sv = doc_get('servicios/' . preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($in['servicioId'] ?? ''))) ?: [];
    if (!$sv) err('Servicio no encontrado.', 404);
    if (!in_array($u['rol'], ['admin', 'operador'], true)) {
        $pf = (ctx_usuario($u)['perfil'] ?? []); $eid = (string) ($pf['escoltaId'] ?? '');
        $asig = $u['rol'] === 'escolta' && $eid !== '' && in_array($eid, [(string) ($sv['escolta']['escId'] ?? ''), (string) ($sv['escolta2']['escId'] ?? ''), (string) ($sv['conductor']['conId'] ?? ''), (string) ($sv['conductor2']['conId'] ?? '')], true);
        if (!$asig) err('Sin permiso', 403);
    }
    $a = nav_coord($in['desde'] ?? null); $b = nav_coord($in['hasta'] ?? null);
    if (!$a || !$b) err('Faltan la ubicación actual o el destino.', 400);
    try { responder(nav_ruta($a, $b, !empty($in['alternativas']))); } catch (RuntimeException $e) { err($e->getMessage(), 502); }
}
case 'nav_cfg': {
    /* 1.9.51: servidor de rutas propio (OSRM). Vacío = el público de OSRM */
    solo_post(); solo_admin(); $in = entrada(); $url = trim((string) ($in['osrm'] ?? ''));
    if ($url !== '' && !preg_match('#^https?://[^\s]+$#i', $url)) err('Escriba la dirección completa, por ejemplo https://rutas.su-dominio.com', 400);
    ajuste_guardar('nav_osrm', $url); responder(['ok' => true, 'osrm' => $url]);
}
case 'nav_estado': { solo_admin(); responder(['osrm' => (string) ajuste('nav_osrm', '')]); }
case 'gdrive_estado': case 'gdrive_cfg': case 'gdrive_url': case 'gdrive_copiar': case 'gdrive_quitar': {
    $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el coordinador.', 403); require_once __DIR__ . '/../lib/gdrive.php';
    try {
        if ($r === 'gdrive_estado') { $o = gd_estado(); if ($o['conectado'] && !empty($_GET['cuenta'])) { try { $o['cuenta'] = gd_quien(); } catch (RuntimeException $e) { $o['error'] = $e->getMessage(); } } responder($o); }
        solo_post(); $in = entrada();
        if ($r === 'gdrive_cfg') {
            $cid = trim((string) ($in['cliente_id'] ?? '')); if ($cid !== '' && !preg_match('/^[0-9A-Za-z._-]{10,200}\.apps\.googleusercontent\.com$/', $cid)) err('El ID de cliente no parece de Google (termina en .apps.googleusercontent.com).');
            if (($in['secreto'] ?? '') !== '') { if (!preg_match('/^[\x21-\x7e]{10,200}$/', (string) $in['secreto'])) err('El secreto del cliente no es válido.'); if (!cfg_guardar(['gd_secreto' => (string) $in['secreto']])) err('No se pudo guardar config.local.php (permiso de escritura).'); }
            $g = doc_get('config/general') ?: []; $car = trim(preg_replace('/[\\\/:*?"<>|]+/', '-', (string) ($in['carpeta'] ?? 'Custodiapp'))) ?: 'Custodiapp';
            $g['gdrive'] = ['activo' => !empty($in['activo']), 'cliente_id' => $cid, 'carpeta' => mb_substr($car, 0, 60), 'liberar_dias' => max(0, min(3650, (int) ($in['liberar_dias'] ?? 0))), 'desde' => max(0, min(23, (int) ($in['desde'] ?? 1))), 'hasta' => max(0, min(24, (int) ($in['hasta'] ?? 5)))];
            doc_put('config/general', $g, $u['id']); auditar('gdrive_config', ($g['gdrive']['activo'] ? 'activa' : 'apagada') . ' · liberar ' . $g['gdrive']['liberar_dias'] . ' d', $u['id']); responder(['ok' => true] + gd_estado());
        }
        if ($r === 'gdrive_url') responder(['url' => gd_url_autorizar($u['id'])]);
        if ($r === 'gdrive_copiar') { limite('gdrive_copiar:' . $u['id'], 6, 600); $o = gd_copiar(40); responder($o + ['estado' => gd_estado()]); }
        if ($r === 'gdrive_quitar') { cfg_guardar(['gd_refresh' => '']); ajuste_guardar('gd_tok', ''); auditar('gdrive_desconectado', '', $u['id']); responder(['ok' => true] + gd_estado()); }
    } catch (RuntimeException $e) { err($e->getMessage()); }
}

/* ----- 1.9.2: CRM de WhatsApp (coordinador y operador) ----- */
case 'wa_crm_lista': case 'wa_crm_chat': case 'wa_crm_enviar': case 'wa_crm_plantilla': case 'wa_crm_contacto': {
    $u = usuario_actual(); if (!in_array($u['rol'], ['admin', 'operador'], true)) err('Sin permiso.', 403); require_once __DIR__ . '/../lib/wa_crm.php'; wa_crm_esquema();
    if ($r === 'wa_crm_lista') {
        $f = (string) ($_GET['f'] ?? 'abiertos'); if (!preg_match('/^(abiertos|todos|no_leidos|mios|cerrados|et:[^,]{1,40})$/u', $f)) $f = 'abiertos';
        $ops = []; foreach (q("SELECT id, nombre FROM usuarios WHERE rol IN ('admin','operador') AND activo=1 ORDER BY nombre")->fetchAll() as $x) $ops[] = ['id' => $x['id'], 'nombre' => $x['nombre']];
        $et = []; foreach (q("SELECT etiquetas FROM wa_contactos WHERE etiquetas IS NOT NULL AND etiquetas<>''")->fetchAll() as $x) foreach (explode(',', $x['etiquetas']) as $e) if ($e !== '') $et[$e] = 1;
        $w = wa_cfg(); $owa = ($w['proveedor'] ?? 'meta') !== 'meta'; $listo = $owa ? wa_activo() : (!empty($w['phoneId']) && cfg('wa_token') && cfg('wa_app_secreto'));
        responder(['proveedor' => $owa ? (string) $w['proveedor'] : 'meta', 'chats' => wa_crm_lista($f, mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80), $u['id']), 'operadores' => $ops, 'etiquetas' => array_keys($et), 'listo' => (bool) $listo, 'webhook' => url_base() . 'api/index.php?r=wa_webhook', 'yo' => $u['id']]);
    }
    if ($r === 'wa_crm_chat') {
        $tel = wa_crm_tel($_GET['tel'] ?? ''); $c = $tel ? q1('SELECT * FROM wa_contactos WHERE tel=?', [$tel]) : null; if (!$c) err('Conversación no encontrada.', 404);
        $antes = (int) ($_GET['antes'] ?? 0); $M = array_reverse(q('SELECT id, dir, tipo, texto, t, estado, autor FROM wa_mensajes WHERE tel=?' . ($antes ? ' AND id<?' : '') . ' ORDER BY id DESC LIMIT 80', $antes ? [$tel, $antes] : [$tel])->fetchAll());
        if (!$antes && (int) $c['no_leidos']) q('UPDATE wa_contactos SET no_leidos=0 WHERE tel=?', [$tel]);
        $nom = []; foreach (q('SELECT id, nombre FROM usuarios')->fetchAll() as $x) $nom[$x['id']] = $x['nombre'];
        foreach ($M as &$m) { $m['id'] = (int) $m['id']; $m['t'] = (int) $m['t']; $m['autor_nombre'] = $m['autor'] === 'bot' ? 'Bot' : ($nom[$m['autor']] ?? ''); unset($m['autor']); } unset($m);
        responder(['contacto' => wa_crm_fila($c, ahora_ms()), 'mensajes' => $M]);
    }
    solo_post(); $in = entrada(); $tel = wa_crm_tel($in['tel'] ?? '');
    if ($r === 'wa_crm_contacto') {
        if (!$tel) err('Número no válido.'); $ex = q1('SELECT tel FROM wa_contactos WHERE tel=?', [$tel]);
        if (!$ex) { if (empty($in['nuevo'])) err('Conversación no encontrada.', 404); q('INSERT INTO wa_contactos (tel, ultimo) VALUES (?,?)', [$tel, ahora_ms()]); }
        $set = []; $val = [];
        if (array_key_exists('nombre', $in)) { $set[] = 'nombre=?'; $val[] = mb_substr(trim(strip_tags((string) $in['nombre'])), 0, 120) ?: null; }
        if (array_key_exists('etiquetas', $in)) { $E = array_slice(array_values(array_unique(array_filter(array_map(fn($e) => mb_substr(trim(str_replace(',', ' ', strip_tags((string) $e))), 0, 40), (array) $in['etiquetas']), 'strlen'))), 0, 8); $set[] = 'etiquetas=?'; $val[] = implode(',', $E); }
        if (array_key_exists('asignado', $in)) { $as = (string) $in['asignado']; if ($as !== '' && !q1("SELECT id FROM usuarios WHERE id=? AND rol IN ('admin','operador')", [$as])) err('Ese usuario no puede atender chats.'); $set[] = 'asignado=?'; $val[] = $as ?: null; }
        if (array_key_exists('nota', $in)) { $set[] = 'nota=?'; $val[] = mb_substr(strip_tags((string) $in['nota']), 0, 2000); }
        if (array_key_exists('estado', $in)) { $set[] = 'estado=?'; $val[] = $in['estado'] === 'cerrado' ? 'cerrado' : 'abierto'; }
        if ($set) { $val[] = $tel; q('UPDATE wa_contactos SET ' . implode(', ', $set) . ' WHERE tel=?', $val); }
        responder(['ok' => true, 'contacto' => wa_crm_fila(q1('SELECT * FROM wa_contactos WHERE tel=?', [$tel]), ahora_ms())]);
    }
    limite('wa_crm:' . $u['id'], 40, 60);
    try {
        if ($r === 'wa_crm_enviar') { $id = wa_crm_enviar_texto($tel, $in['texto'] ?? '', $u['id']); auditar('wa_crm_enviado', substr($tel, 0, 4) . '…', $u['id']); responder(['ok' => true, 'id' => $id]); }
        $id = wa_crm_enviar_plantilla($tel, (string) ($in['plantilla'] ?? ''), (string) ($in['idioma'] ?? 'es'), (array) ($in['parametros'] ?? []), $u['id']);
        if (!empty($in['nuevo']) && !q1('SELECT tel FROM wa_contactos WHERE tel=? AND nombre IS NOT NULL', [$tel]) && trim((string) ($in['nombre'] ?? '')) !== '') q('UPDATE wa_contactos SET nombre=? WHERE tel=?', [mb_substr(trim(strip_tags((string) $in['nombre'])), 0, 120), $tel]);
        auditar('wa_crm_plantilla', substr($tel, 0, 4) . '… · ' . mb_substr((string) ($in['plantilla'] ?? ''), 0, 40), $u['id']); responder(['ok' => true, 'id' => $id]);
    } catch (RuntimeException $e) { err($e->getMessage()); }
}

/* ----- 1.8.1: Notificaciones push a custodios y choferes ----- */
case 'push_clave': { usuario_actual(); require_once __DIR__ . '/../lib/push.php'; push_esquema(); responder(['clave' => push_vapid()['pub']]); }
case 'push_suscribir': case 'push_baja': {
    solo_post(); $u = usuario_actual(); require_once __DIR__ . '/../lib/push.php'; push_esquema(); $in = entrada(); $ep = (string) ($in['endpoint'] ?? '');
    if ($r === 'push_baja') { q('DELETE FROM push_subs WHERE endpoint=? AND usuario_id=?', [$ep, $u['id']]); responder(['ok' => true]); }
    $k = (array) ($in['keys'] ?? []);
    if (strlen($ep) > 600 || !push_host_ok($ep)) err('Servicio de notificaciones no admitido.');
    if (strlen(b64u_dec($k['p256dh'] ?? '') ?: '') !== 65 || strlen(b64u_dec($k['auth'] ?? '') ?: '') < 16) err('Suscripción no válida.');
    q('DELETE FROM push_subs WHERE endpoint=?', [$ep]); // el mismo teléfono pudo ser de otra persona antes
    if ((int) q1('SELECT COUNT(*) n FROM push_subs WHERE usuario_id=?', [$u['id']])['n'] >= 10) q('DELETE FROM push_subs WHERE id=?', [(int) q1('SELECT MIN(id) m FROM push_subs WHERE usuario_id=?', [$u['id']])['m']]); // máx. 10 equipos por persona
    q('INSERT INTO push_subs (usuario_id, endpoint, p256dh, auth, agente, creado) VALUES (?,?,?,?,?,?)', [$u['id'], $ep, $k['p256dh'], $k['auth'], mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 160), ahora_ms()]);
    responder(['ok' => true]);
}
/* 1.9.7: Firebase Cloud Messaging para la app nativa de Android */
case 'push_fcm_cfg': {
    $a = solo_admin(); require_once __DIR__ . '/../lib/fcm.php'; require_once __DIR__ . '/../lib/push.php';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $in = entrada();
        if (!empty($in['quitar'])) { ajuste_guardar('fcm_app', ''); ajuste_guardar('fcm_tok', ''); if (!cfg_guardar(['fcm_cuenta' => ''])) err('No se pudo guardar config.local.php (permiso de escritura).'); auditar('push_fcm', 'quitado', $a['id']); }
        try {
            if (trim((string) ($in['google_services'] ?? '')) !== '') { $o = fcm_leer_google_services($in['google_services']); ajuste_guardar('fcm_app', json_encode($o)); }
            if (trim((string) ($in['cuenta'] ?? '')) !== '') { $c = fcm_leer_cuenta($in['cuenta']); if (!cfg_guardar(['fcm_cuenta' => json_encode($c)])) err('No se pudo guardar config.local.php (permiso de escritura).'); ajuste_guardar('fcm_tok', ''); }
            if (fcm_app() && fcm_cuenta() && fcm_cuenta()['project_id'] !== fcm_app()['projectId']) err('Los dos archivos son de proyectos distintos de Firebase (' . fcm_app()['projectId'] . ' y ' . fcm_cuenta()['project_id'] . ').');
            if (!empty($in['probar'])) { if (!fcm_listo()) err('Suba primero los dos archivos.'); fcm_acceso(true); }
        } catch (RuntimeException $e) { err($e->getMessage()); }
        if (empty($in['quitar'])) auditar('push_fcm', fcm_listo() ? 'listo' : 'parcial', $a['id']);
    }
    $ap = fcm_app(); $cu = fcm_cuenta(); push_esquema();
    responder(['app' => $ap ? ['projectId' => $ap['projectId'], 'appId' => $ap['appId']] : null, 'cuenta' => $cu ? ['correo' => $cu['client_email'], 'proyecto' => $cu['project_id']] : null, 'listo' => fcm_listo(), 'paquete' => FCM_PAQUETE,
        'telefonos' => (int) q1("SELECT COUNT(*) n FROM push_subs WHERE endpoint LIKE 'fcm:%'")['n']]);
}
case 'push_fcm_app': { usuario_actual(); require_once __DIR__ . '/../lib/fcm.php'; responder(fcm_listo() ? ['firebase' => fcm_app()] : ['firebase' => null]); }
case 'push_fcm_registrar': {
    solo_post(); $u = usuario_actual(); require_once __DIR__ . '/../lib/fcm.php'; require_once __DIR__ . '/../lib/push.php'; push_esquema(); $in = entrada(); $tk = (string) ($in['token'] ?? '');
    if (!fcm_token_ok($tk)) err('Identificador de notificaciones no válido.');
    $ep = 'fcm:' . $tk; q('DELETE FROM push_subs WHERE endpoint=?', [$ep]);
    if (!empty($in['anterior']) && fcm_token_ok((string) $in['anterior'])) q('DELETE FROM push_subs WHERE endpoint=? AND usuario_id=?', ['fcm:' . $in['anterior'], $u['id']]);
    if ((int) q1('SELECT COUNT(*) n FROM push_subs WHERE usuario_id=?', [$u['id']])['n'] >= 10) q('DELETE FROM push_subs WHERE id=?', [(int) q1('SELECT MIN(id) m FROM push_subs WHERE usuario_id=?', [$u['id']])['m']]);
    q('INSERT INTO push_subs (usuario_id, endpoint, p256dh, auth, agente, creado) VALUES (?,?,?,?,?,?)', [$u['id'], $ep, '', '', 'App Android (Firebase)', ahora_ms()]);
    responder(['ok' => true]);
}
case 'push_panel': {
    $u = usuario_actual(); if (!in_array($u['rol'], ['admin', 'operador'], true)) err('Sin permiso.', 403); require_once __DIR__ . '/../lib/push.php'; push_esquema();
    $S = []; foreach (q('SELECT usuario_id, COUNT(*) n, MAX(COALESCE(ultimo, creado)) t FROM push_subs GROUP BY usuario_id')->fetchAll() as $x) $S[$x['usuario_id']] = ['n' => (int) $x['n'], 't' => (int) $x['t']];
    $P = []; foreach (push_destinatarios('todos') as $id => $x) $P[] = ['id' => $id, 'nombre' => $x['nombre'], 'chofer' => $x['chofer'], 'equipos' => $S[$id]['n'] ?? 0];
    usort($P, fn($a, $b) => strcmp((string) $a['nombre'], (string) $b['nombre']));
    $LS = array_map(fn($x) => ['id' => $x['id'], 'nombre' => $x['nombre'], 'ids' => json_decode($x['ids'], true) ?: []], q('SELECT id, nombre, ids FROM push_listas ORDER BY nombre')->fetchAll());
    responder(['personas' => $P, 'listas' => $LS, 'historial' => q('SELECT t, grupo, titulo, texto, personas, ok, fallos FROM push_envios ORDER BY id DESC LIMIT 30')->fetchAll()]);
}
case 'push_lista_guardar': case 'push_lista_borrar': {
    // 1.9.0: listas propias de custodios y choferes para notificaciones push
    solo_post(); $u = usuario_actual(); if (!in_array($u['rol'], ['admin', 'operador'], true)) err('Sin permiso.', 403); require_once __DIR__ . '/../lib/push.php'; push_esquema(); $in = entrada();
    $id = preg_replace('/[^a-f0-9]/', '', (string) ($in['id'] ?? ''));
    if ($r === 'push_lista_borrar') { q('DELETE FROM push_listas WHERE id=?', [$id]); responder(['ok' => true]); }
    $n = mb_substr(trim(strip_tags((string) ($in['nombre'] ?? ''))), 0, 120); if ($n === '') err('Escriba el nombre de la lista.');
    $validos = array_keys(push_destinatarios('todos')); $ids = array_values(array_intersect(array_unique(array_map('strval', (array) ($in['ids'] ?? []))), $validos));
    if (!$ids) err('Elija al menos una persona.');
    if ($id && q1('SELECT id FROM push_listas WHERE id=?', [$id])) q('UPDATE push_listas SET nombre=?, ids=? WHERE id=?', [$n, json_encode($ids), $id]);
    else { $id = bin2hex(random_bytes(8)); q('INSERT INTO push_listas (id, nombre, ids, creado) VALUES (?,?,?,?)', [$id, $n, json_encode($ids), ahora_ms()]); }
    responder(['ok' => true, 'id' => $id, 'n' => count($ids)]);
}
case 'push_enviar': {
    solo_post(); $u = usuario_actual(); if (!in_array($u['rol'], ['admin', 'operador'], true)) err('Sin permiso.', 403); require_once __DIR__ . '/../lib/push.php'; push_esquema(); $in = entrada();
    $g = in_array($in['grupo'] ?? '', ['todos', 'custodios', 'choferes', 'personas', 'lista'], true) ? $in['grupo'] : 'todos'; $ids = array_values(array_filter(array_map('strval', (array) ($in['ids'] ?? []))));
    if ($g === 'lista') { $l = q1('SELECT ids FROM push_listas WHERE id=?', [preg_replace('/[^a-f0-9]/', '', (string) ($in['lista'] ?? ''))]); if (!$l) err('La lista no existe.'); $ids = json_decode($l['ids'], true) ?: []; $g = 'personas'; if (!$ids) err('La lista está vacía.'); }
    $t = trim(strip_tags((string) ($in['titulo'] ?? ''))); $x = trim(strip_tags((string) ($in['texto'] ?? '')));
    if ($t === '') err('Escriba el título.'); if ($g === 'personas' && !$ids) err('Elija al menos una persona.');
    limite('push:' . $u['id'], 30, 60);
    $res = push_enviar_grupo($g, $ids, $t, $x, $u['id']); auditar('push_enviado', $g . ' · ' . $res['ok'] . '/' . $res['personas'], $u['id']);
    responder($res);
}

/* ----- 1.8.0: Difusión por correo y Telegram (solo coordinador; la baja es pública con su enlace único) ----- */
case 'difusion_baja': {
    require_once __DIR__ . '/../lib/difusion.php'; dif_esquema(); $t = (string) ($_GET['t'] ?? '');
    $k = preg_match('/^[a-f0-9]{32}$/', $t) ? q1('SELECT id, correo FROM dif_contactos WHERE token=?', [$t]) : null;
    if ($k) { q('UPDATE dif_contactos SET baja=1 WHERE token=?', [$t]); auditar('difusion_baja', substr((string) $k['correo'], 0, 3) . '…'); }
    $L = strtolower(substr((string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? 'es'), 0, 2));
    $TT = ['es' => [$k ? 'Listo: no recibirá más mensajes de esta lista.' : 'El enlace no es válido o ya fue usado.', 'Puede cerrar esta ventana.'], 'en' => [$k ? 'Done: you will not receive more messages from this list.' : 'The link is not valid or was already used.', 'You can close this window.'], 'pt' => [$k ? 'Pronto: você não receberá mais mensagens desta lista.' : 'O link não é válido ou já foi usado.', 'Pode fechar esta janela.']]; $T = $TT[$L] ?? $TT['es'];
    header('Content-Type: text/html; charset=utf-8'); header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'");
    echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>' . htmlspecialchars($T[0]) . '</title></head><body style="font-family:Arial,sans-serif;background:#eef1f4;margin:0;padding:40px 16px"><div style="max-width:460px;margin:0 auto;background:#fff;border:1px solid #d5dce3;border-radius:12px;padding:24px"><h1 style="font-size:19px;margin:0 0 8px">' . htmlspecialchars($T[0]) . '</h1><p style="color:#5b6876;margin:0">' . htmlspecialchars($T[1]) . '</p></div></body></html>';
    exit;
}
case 'difusion_base': {
    // 1.8.2: contactos de la base de datos del sistema para elegirlos con casillas al armar una lista propia
    solo_admin(); require_once __DIR__ . '/../lib/difusion.php'; dif_esquema(); $o = []; $vis = [];
    foreach (['destinatarios', 'custodios', 'choferes', 'clientes'] as $tipo) foreach (dif_fuente($tipo) as [$n, $c, $t]) {
        $c = dif_correo_ok($c) ? strtolower(trim($c)) : ''; $t = dif_tg_norm($t); if ($c === '' && $t === '') continue;
        $k = $tipo . '|' . $c . '|' . strtolower($t); if (isset($vis[$k])) continue; $vis[$k] = 1; $o[] = ['tipo' => $tipo, 'nombre' => mb_substr(strip_tags($n), 0, 120), 'correo' => $c, 'telegram' => $t];
    }
    responder(['contactos' => $o]);
}
case 'difusion_datos': { solo_admin(); require_once __DIR__ . '/../lib/difusion.php'; dif_esquema(); responder(dif_resumen()); }
case 'difusion_contactos': {
    solo_admin(); require_once __DIR__ . '/../lib/difusion.php'; dif_esquema(); if (dif_es_auto((string) ($_GET['lista'] ?? ''))) dif_sync_auto();
    responder(['contactos' => array_map(fn($r) => ['id' => (int) $r['id'], 'nombre' => $r['nombre'], 'correo' => $r['correo'], 'telegram' => $r['telegram'], 'baja' => (int) $r['baja']], q('SELECT id, nombre, correo, telegram, baja FROM dif_contactos WHERE lista_id=? ORDER BY id DESC LIMIT 5000', [(string) ($_GET['lista'] ?? '')])->fetchAll())]);
}
case 'difusion_lista_guardar': case 'difusion_lista_borrar': case 'difusion_contactos_agregar': case 'difusion_contacto_borrar':
case 'difusion_campana_guardar': case 'difusion_campana_borrar': case 'difusion_vista': case 'difusion_prueba': case 'difusion_enviar': case 'difusion_procesar': {
    solo_post(); $a = solo_admin(); require_once __DIR__ . '/../lib/difusion.php'; dif_esquema(); $in = entrada();
    $id = preg_replace('/[^a-f0-9]/', '', (string) ($in['id'] ?? ''));
    $camp = function () use ($in) {
        $c = ['asunto' => mb_substr(trim((string) ($in['asunto'] ?? '')), 0, 200), 'titulo' => mb_substr(trim((string) ($in['titulo'] ?? '')), 0, 200), 'cuerpo' => mb_substr((string) ($in['cuerpo'] ?? ''), 0, 20000),
            'boton_txt' => mb_substr(trim((string) ($in['boton_txt'] ?? '')), 0, 80), 'boton_url' => mb_substr(trim((string) ($in['boton_url'] ?? '')), 0, 400), 'lista_id' => preg_replace('/[^a-f0-9]/', '', (string) ($in['lista_id'] ?? '')), 'canal' => in_array($in['canal'] ?? '', ['correo', 'telegram', 'ambos'], true) ? $in['canal'] : 'correo'];
        if ($c['boton_url'] !== '' && !preg_match('#^https?://#i', $c['boton_url'])) err('El enlace del botón debe empezar por https://');
        return $c;
    };
    switch ($r) {
    case 'difusion_lista_guardar': {
        $n = mb_substr(trim(strip_tags((string) ($in['nombre'] ?? ''))), 0, 120); if ($n === '') err('Escriba el nombre de la lista.');
        if ($id && q1('SELECT id FROM dif_listas WHERE id=?', [$id])) q('UPDATE dif_listas SET nombre=? WHERE id=?', [$n, $id]); else { $id = dif_id(); q('INSERT INTO dif_listas (id, nombre, creado) VALUES (?,?,?)', [$id, $n, ahora_ms()]); }
        responder(['ok' => true, 'id' => $id]);
    }
    case 'difusion_lista_borrar': {
        if (dif_es_auto($id)) err('Las listas automáticas no se borran: se llenan solas desde el sistema.');
        if (q1("SELECT id FROM dif_campanas WHERE lista_id=? AND estado='enviando'", [$id])) err('Hay una campaña enviándose a esta lista. Espere a que termine.');
        q('DELETE FROM dif_contactos WHERE lista_id=?', [$id]); q('DELETE FROM dif_listas WHERE id=?', [$id]); auditar('difusion_lista_borrada', $id, $a['id']); responder(['ok' => true]);
    }
    case 'difusion_contactos_agregar': {
        $l = preg_replace('/[^a-f0-9]/', '', (string) ($in['lista'] ?? '')); if (!q1('SELECT id FROM dif_listas WHERE id=?', [$l])) err('La lista no existe.');
        if (dif_es_auto($l)) err('Esta lista es automática: se llena sola con los registros del sistema.');
        $txt = (string) ($in['texto'] ?? '');
        // Importar del propio sistema: destinatarios de reportes (con su cliente) o personas que ya escribieron al bot de Telegram
        if (($in['importar'] ?? '') === 'destinatarios') { $g = doc_get('config/general') ?: []; $D = array_merge((array) ($g['destinatarios'] ?? []), (array) ((doc_get('directorio/destinatarios') ?: [])['lista'] ?? [])); $txt = implode("\n", array_map(fn($x) => str_replace([',', ';', "\n"], ' ', (string) ($x['nombre'] ?? '')) . ',' . ($x['correo'] ?? '') . ',' . ($x['telegram'] ?? ''), array_filter($D, 'is_array'))); }
        elseif (($in['importar'] ?? '') === 'telegram') { try { $txt = implode("\n", array_map(fn($x) => str_replace([',', ';'], ' ', trim(($x['nombre'] ?? '') ?: ($x['usuario'] ?? ''))) . ',' . $x['chat_id'], q('SELECT * FROM telegram_chats')->fetchAll())); } catch (Throwable $e) { $txt = ''; } }
        if (is_array($in['seleccion'] ?? null)) $txt = implode("\n", array_map(fn($x) => str_replace([',', ';', "\t", "\n"], ' ', (string) ($x['nombre'] ?? '')) . ',' . str_replace([',', ';'], '', (string) ($x['correo'] ?? '')) . ',' . str_replace([',', ';'], '', (string) ($x['telegram'] ?? '')), array_slice(array_filter($in['seleccion'], 'is_array'), 0, 5000)));
        if (trim($txt) === '') err('No hay contactos para agregar.');
        responder(dif_agregar_texto($l, $txt));
    }
    case 'difusion_contacto_borrar': { $k = q1('SELECT lista_id FROM dif_contactos WHERE id=?', [(int) ($in['id'] ?? 0)]); if ($k && dif_es_auto($k['lista_id'])) err('Esta lista es automática: quite a la persona desde su registro en el sistema.'); q('DELETE FROM dif_contactos WHERE id=?', [(int) ($in['id'] ?? 0)]); responder(['ok' => true]); }
    case 'difusion_campana_guardar': {
        $c = $camp(); if ($c['asunto'] === '') err('Escriba el asunto.');
        $x = $id ? q1('SELECT estado FROM dif_campanas WHERE id=?', [$id]) : null;
        if ($x && $x['estado'] !== 'borrador') err('Esta campaña ya se envió; duplíquela para cambiarla.');
        if ($x) q('UPDATE dif_campanas SET asunto=?, titulo=?, cuerpo=?, boton_txt=?, boton_url=?, lista_id=?, canal=? WHERE id=?', [$c['asunto'], $c['titulo'], $c['cuerpo'], $c['boton_txt'], $c['boton_url'], $c['lista_id'] ?: null, $c['canal'], $id]);
        else { $id = dif_id(); q('INSERT INTO dif_campanas (id, asunto, titulo, cuerpo, boton_txt, boton_url, lista_id, canal, estado, creado, autor) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [$id, $c['asunto'], $c['titulo'], $c['cuerpo'], $c['boton_txt'], $c['boton_url'], $c['lista_id'] ?: null, $c['canal'], 'borrador', ahora_ms(), $a['id']]); }
        responder(['ok' => true, 'id' => $id]);
    }
    case 'difusion_campana_borrar': {
        if (q1("SELECT id FROM dif_campanas WHERE id=? AND estado='enviando'", [$id])) err('No se puede borrar mientras se envía.');
        q('DELETE FROM dif_envios WHERE campana_id=?', [$id]); q('DELETE FROM dif_campanas WHERE id=?', [$id]); responder(['ok' => true]);
    }
    case 'difusion_vista': { $c = $camp(); responder(['html' => dif_html_correo($c, 'Ana Pérez', str_repeat('0', 32)), 'telegram' => dif_tg_cuerpo($c, 'Ana Pérez')]); }
    case 'difusion_prueba': {
        $c = $camp(); if ($c['asunto'] === '') err('Escriba el asunto.');
        $k = ['nombre' => trim((string) ($in['nombre'] ?? '')), 'correo' => trim((string) ($in['correo'] ?? '')), 'telegram' => dif_tg_norm($in['telegram'] ?? ''), 'token' => ''];
        limite('difprueba:' . $a['id'], 20, 60); $hecho = [];
        if ($k['correo'] !== '') { if (!dif_correo_ok($k['correo'])) err('El correo de prueba no es válido.'); dif_enviar_uno('correo', ['asunto' => '[Prueba] ' . $c['asunto']] + $c, $k); $hecho[] = 'correo'; }
        if ($k['telegram'] !== '') { dif_enviar_uno('telegram', $c, $k); $hecho[] = 'telegram'; }
        if (!$hecho) err('Escriba un correo o un Telegram para la prueba.');
        responder(['ok' => true, 'enviado' => $hecho]);
    }
    case 'difusion_enviar': { try { $n = dif_campana_enviar($id); } catch (RuntimeException $e) { err($e->getMessage()); } auditar('difusion_enviada', $id . ' · ' . $n . ' mensajes', $a['id']); dif_procesar(10, 15); responder(['ok' => true, 'total' => $n] + (q1('SELECT ok, fallos, estado FROM dif_campanas WHERE id=?', [$id]) ?: [])); }
    case 'difusion_procesar': { $h = dif_procesar(20, 20); $c = $id ? q1('SELECT ok, fallos, total, estado FROM dif_campanas WHERE id=?', [$id]) : null; responder(['hechos' => $h, 'campana' => $c]); }
    }
}

/* ----- 1.7.8: Centro de Seguridad y Estado del Sistema (solo coordinador) ----- */
case 'centro_seguridad': {
    solo_admin(); require_once __DIR__ . '/../lib/centro.php';
    responder(['salud' => centro_salud(), 'sospechosos' => centro_sospechosos(7), 'sesiones' => centro_sesiones(token_actual()), 'errores' => centro_errores(30)]);
}
case 'respaldo_probar': case 'respaldo_externo_ahora': {
    // 1.8.6: prueba de restauración (no toca la base) y copia del último respaldo al almacenamiento externo
    solo_post(); $a = solo_admin(); require_once __DIR__ . '/../lib/respaldo.php';
    if ($r === 'respaldo_probar') { $x = respaldo_probar(); auditar('respaldo_probado', ($x['ok'] ? 'OK ' : 'FALLA ') . $x['archivo'], $a['id']); responder($x); }
    if (!respaldo_externo_disponible()) err('Configure primero un almacenamiento externo compatible con S3 (Integraciones → Almacenamiento).');
    $L = respaldo_glob(); usort($L, fn($p, $q) => filemtime($q) <=> filemtime($p)); if (!$L) err('No hay respaldos todavía.');
    $x = respaldo_externo(basename($L[0])); if (!$x || !$x['ok']) err('No se pudo copiar: ' . ($x['error'] ?? 'error desconocido'));
    auditar('respaldo_externo', $x['archivo'], $a['id']); responder($x);
}
case 'fotos_diagnostico': {
    // 1.9.89: por qué una foto puede salir sin el mini mapa del sello: falta GD, cURL, no se descarga el mapa de OpenStreetMap o el nombre del lugar
    solo_post(); $a = solo_admin(); require_once __DIR__ . '/../lib/lugar.php';
    $o = ['gd' => function_exists('imagecreatetruecolor') && function_exists('imagettftext'), 'curl' => function_exists('curl_init'), 'mapa' => false, 'lugar' => false, 'detalle' => ''];
    if ($o['curl']) {
        $base = getenv('RCC_TILE_BASE') ?: 'https://tile.openstreetmap.org'; $ch = curl_init(rtrim($base, '/') . '/3/2/3.png');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_USERAGENT => 'Custodiapp/1.0 (sala de control)']);
        $b = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); $er = curl_error($ch); if (PHP_VERSION_ID < 80000) curl_close($ch);
        $o['mapa'] = $b && $code === 200 && @imagecreatefromstring($b); if (!$o['mapa']) $o['detalle'] = $er !== '' ? $er : ('respuesta ' . $code);
        try { $o['lugar'] = lugar_nombre(10.4806, -66.9036) !== ''; } catch (Throwable $e) {}
    }
    auditar('fotos_diagnostico', ($o['mapa'] ? 'mapa OK' : 'mapa FALLA') . ' · ' . ($o['lugar'] ? 'lugar OK' : 'lugar FALLA'), $a['id']);
    responder($o);
}
case 'centro_integridad': {
    solo_post(); $a = solo_admin(); require_once __DIR__ . '/../lib/centro.php';
    $r = centro_integridad(true); auditar('integridad_revisada', $r['ok'] ? 'Sin cambios (' . $r['revisados'] . ' archivos)' : 'Cambiados: ' . count($r['cambiados']) . ' · faltan: ' . count($r['faltan']) . ' · manifiesto: ' . $r['manifiesto'], $a['id'] ?? null, $r['ok'] ? 'info' : 'aviso');
    responder($r);
}
case 'centro_sesion_cerrar': {
    solo_post(); $a = solo_admin(); require_once __DIR__ . '/../lib/centro.php'; $in = entrada();
    $id = strtolower((string) ($in['id'] ?? '')); if (!preg_match('/^[a-f0-9]{12}$/', $id)) err('Sesión no válida.');
    $n = centro_sesion_cerrar($id); auditar('sesiones_cerradas', 'Sesión ' . $id . ' · ' . $n, $a['id'] ?? null, 'aviso');
    responder(['ok' => true, 'cerradas' => $n]);
}
case 'centro_sesiones_cerrar_otras': {
    solo_post(); $a = solo_admin(); require_once __DIR__ . '/../lib/centro.php';
    $n = centro_sesiones_cerrar_otras(token_actual()); auditar('sesiones_cerradas', 'Todas menos la del coordinador · ' . $n, $a['id'] ?? null, 'aviso');
    responder(['ok' => true, 'cerradas' => $n]);
}

/* ----- Bitácora de seguridad ----- */
case 'auditoria': {
    $a = solo_admin(); $niv = (string) ($_GET['nivel'] ?? '');
    $sql = 'SELECT a.t, a.accion, a.detalle, a.ip, a.nivel, a.rol, a.antes, a.despues, u.nombre, u.usuario FROM auditoria a LEFT JOIN usuarios u ON u.id=a.usuario_id';
    $p = []; if (in_array($niv, ['aviso', 'critico'], true)) { $sql .= ' WHERE a.nivel=?'; $p[] = $niv; }
    try { $ev = q($sql . ' ORDER BY a.id DESC LIMIT 300', $p)->fetchAll(); }
    catch (Throwable $e) { $ev = q(str_replace(', a.rol, a.antes, a.despues', '', $sql) . ' ORDER BY a.id DESC LIMIT 300', $p)->fetchAll(); }
    responder(['eventos' => $ev]);
}
case 'auditoria_verificar': {
    // 1.6.65: comprueba la cadena de sellos de la bitácora (detecta registros borrados o cambiados)
    $a = solo_admin(); if (!licencia_funcion('auditoria')) err('La auditoría verificable no está incluida en el plan contratado.', 402); $v = auditoria_verificar(); ajuste_guardar('aud_verif', json_encode($v + ['cuando' => time()]));
    if (!$v['ok']) auditar('bitacora_alterada', 'Registro ' . $v['roto'] . ': ' . $v['motivo'], $a['id'] ?? null, 'critico');
    responder($v);
}

/* ----- Protección de datos (Ley 1581 de Colombia / GDPR): consentimiento, portabilidad y supresión ----- */
case 'consentimiento': {
    solo_post(); $u = usuario_actual(); $v = (string) ((doc_get('config/general') ?: [])['privacidad']['version'] ?? '1');
    ajuste_guardar('consent:' . $u['id'], json_encode(['v' => $v, 't' => gmdate('c'), 'ip' => ip_cliente()]));
    auditar('consentimiento', 'v' . $v, $u['id']); responder(['ok' => true]);
}
case 'mis_datos': {
    // Portabilidad: el usuario descarga sus datos personales en JSON
    $u = usuario_actual(); $p = doc_get('perfiles/' . $u['id']) ?: [];
    $ses = q('SELECT creado, visto, agente, ip FROM sesiones WHERE usuario_id=?', [$u['id']])->fetchAll();
    $aud = q('SELECT t, accion, detalle, ip FROM auditoria WHERE usuario_id=? ORDER BY id DESC LIMIT 500', [$u['id']])->fetchAll();
    auditar('datos_exportados', '', $u['id']);
    responder(['usuario' => ['nombre' => $u['nombre'], 'usuario' => $u['usuario'], 'rol' => $u['rol'], 'cedula' => $u['cedula'] ?? null, 'creado' => $u['creado']], 'perfil' => $p, 'consentimiento' => json_decode((string) ajuste('consent:' . $u['id'], 'null'), true), 'sesiones' => $ses, 'actividad' => $aud]);
}
case 'suprimir_datos': {
    // Supresión de raíz: borra por completo al usuario / custodio / chofer (cuenta, perfil, invitación, 2FA, passkeys, chats). Los servicios históricos conservan solo el texto ya escrito en ellos.
    solo_post(); $a = solo_admin(); $in = entrada();
    confirmar_accion($a, $in, 'suprimir');
    $path = (string) ($in['path'] ?? '');
    if (!preg_match('#^(perfiles|escoltas|conductores)/[A-Za-z0-9_-]+$#', $path)) err('Registro no válido.');
    if (!doc_get($path)) err('No existe.', 404);
    if ($path === 'perfiles/' . $a['id']) err('No puede eliminarse a sí mismo.');
    purgar_persona($path, $a['id']);
    auditar('datos_suprimidos', $path, $a['id']); responder(['ok' => true]);
}

/* ----- Mensajería (SMS por celular Android / Twilio, WhatsApp API) ----- */
case 'mensajeria': {
    $a = solo_admin(); require_once __DIR__ . '/../lib/mensajeria.php';
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        $q = q("SELECT canal, estado, COUNT(*) n FROM mensajes_cola WHERE creado>? GROUP BY canal, estado", [ahora_ms() - 7 * 86400000])->fetchAll();
        $ult = []; foreach (['sms', 'whatsapp', 'telegram'] as $cn) foreach (q('SELECT canal, para, estado, error, creado, enviado FROM mensajes_cola WHERE canal=? ORDER BY id DESC LIMIT 10', [$cn])->fetchAll() as $x0) $ult[] = $x0;
        foreach ($ult as &$x) $x['para'] = substr($x['para'], 0, 4) . '•••' . substr($x['para'], -3); unset($x);
        require_once __DIR__ . '/../lib/pasarelas.php'; $gwP = gw_prov();
        responder(['owa_clave' => (bool) cfg('owa_clave'), 'wuz_clave' => (bool) cfg('wuz_clave'), 'evo_clave' => (bool) cfg('evo_clave'), 'bly_clave' => (bool) cfg('bly_clave'), 'owa_webhook' => url_base() . 'api/index.php?r=owa_webhook', 'gw_webhook' => in_array($gwP, ['wuzapi', 'evolution', 'baileys'], true) && cfg('gw_secreto') ? gw_webhook_url($gwP) : '', 'sms_hoy' => sms_hoy(), 'sms_tope' => sms_tope(), 'sms_agotado' => sms_agotado(), 'sms' => sms_cfg(), 'whatsapp' => wa_cfg(), 'sms_clave' => (bool) cfg('sms_clave') || (bool) cfg('sms_token'), 'wa_token' => (bool) cfg('wa_token'), 'resumen' => $q, 'ultimos' => $ult]);
    }
    $in = entrada(); $sec = [];
    if (($in['sms_clave'] ?? '') !== '') $sec['sms_clave'] = (string) $in['sms_clave'];
    if (($in['sms_token'] ?? '') !== '') $sec['sms_token'] = (string) $in['sms_token'];
    if (($in['wa_token'] ?? '') !== '') $sec['wa_token'] = (string) $in['wa_token'];
    if (($in['owa_clave'] ?? '') !== '') { if (!preg_match('/^[\x21-\x7e]{8,300}$/', (string) $in['owa_clave'])) err('La clave de API de OpenWA no es válida.'); $sec['owa_clave'] = (string) $in['owa_clave']; }
    foreach (['wuz_clave' => 'WuzAPI', 'evo_clave' => 'Evolution API', 'bly_clave' => 'Baileys API'] as $k0 => $n0) if (($in[$k0] ?? '') !== '') { if (!preg_match('/^[\x21-\x7e]{6,300}$/', (string) $in[$k0])) err("La clave de $n0 no es válida."); $sec[$k0] = (string) $in[$k0]; }
    if ($sec && !cfg_guardar($sec)) err('No se pudo guardar config.local.php (permiso de escritura).');
    if (!empty($in['prueba'])) {
        try { if (($in['canal'] ?? 'sms') === 'whatsapp') { $w = wa_cfg(); $p = $w['plantillas']['inicio'] ?? []; wa_enviar_plantilla($in['prueba'], $p['nombre'] ?? 'hello_world', $p['idioma'] ?? 'es', ['Prueba', '0000', 'Origen → Destino', date('h:i a')]); }
              else sms_enviar_ahora($in['prueba'], 'Prueba de la pasarela SMS. Si recibe esto, funciona.'); }
        catch (Throwable $e) { err('La prueba falló: ' . $e->getMessage()); }
        responder(['ok' => true, 'mensaje' => 'Prueba enviada.']);
    }
    auditar('mensajeria_config', implode(',', array_keys($sec)), $a['id']);
    responder(['ok' => true]);
}

/* ----- 1.9.9: WhatsApp por OpenWA (no oficial): conectar (sesión + webhook) y estado con el QR ----- */
case 'owa_estado': case 'owa_conectar': {
    // 1.9.39: el mismo «Conectar» y «Ver estado» sirven para OpenWA, WuzAPI, Evolution API y Baileys API
    $a = solo_admin(); require_once __DIR__ . '/../lib/mensajeria.php'; require_once __DIR__ . '/../lib/pasarelas.php';
    if (gw_prov() === '') err('Elija primero un proveedor no oficial (OpenWA, WuzAPI, Evolution API o Baileys API) y guarde.');
    try {
        if ($r === 'owa_conectar') { solo_post(); $o = gw_conectar(); auditar('wa_conectar', gw_prov() . ':' . ($o['estado'] ?? ''), $a['id']); responder($o); }
        responder(gw_estado());
    } catch (RuntimeException $e) { err($e->getMessage()); }
}

/* ----- Reenviar el último reporte por la API de WhatsApp (plantilla «reenvío») ----- */
case 'wa_reenviar': {
    solo_post(); $u = usuario_actual(); if (!in_array($u['rol'], ['admin', 'operador'], true)) err('Sin permiso', 403);
    require_once __DIR__ . '/../lib/mensajeria.php'; if (!wa_activo()) err('La API de WhatsApp no está activa.');
    $sid = preg_replace('/[^A-Za-z0-9_-]/', '', (string) (entrada()['servicioId'] ?? '')); $s = doc_get('servicios/' . $sid); if (!$s) err('Servicio no encontrado.', 404);
    $w = wa_cfg(); $pl = $w['plantillas']['reenvio'] ?? null; if (!$pl || empty($pl['activo'])) err('La plantilla de reenvío está desactivada.');
    $n = 0; $A = explode(' (', (string) ($s['origen'] ?? ''))[0]; $B = explode(' (', (string) ($s['destino'] ?? ''))[0];
    foreach ((array) ($s['correos'] ?? []) as $c) if (($c['activo'] ?? true) !== false && ($c['wa'] ?? true) !== false && !empty($c['tel'])) { if (msg_encolar('whatsapp', $c['tel'], '', ['clave' => $sid . ':re:' . time(), 'plantilla' => $pl['nombre'], 'idioma' => $pl['idioma'] ?? 'es', 'params' => [$c['nombre'] ?: 'cliente', $s['numero'] ?? '', "$A → $B", ($s['ubicacion'] ?? '') . ' · ' . hora_local(null, 'd/m h:i a')]])) $n++; }
    msg_procesar(3); responder(['ok' => true, 'enviados' => $n]);
}

case 'sms_reenviar': {
    solo_post(); $u = usuario_actual(); if (!in_array($u['rol'], ['admin', 'operador'], true)) err('Sin permiso', 403);
    require_once __DIR__ . '/../lib/mensajeria.php'; if (!sms_activo()) err('La pasarela de SMS no está activa (Integraciones → Mensajería).');
    if (sms_agotado()) err('Se alcanzó el tope diario de SMS.');
    $sid = preg_replace('/[^A-Za-z0-9_-]/', '', (string) (entrada()['servicioId'] ?? '')); $s = doc_get('servicios/' . $sid); if (!$s) err('Servicio no encontrado.', 404);
    $m = (doc_get('config/general') ?: [])['marca'] ?? []; $emp = trim((string) ($m['nombre'] ?? '')); if ($emp === '') $emp = (string) (licencia_estado()['empresa'] ?? 'Sala de control');
    $A = explode(' (', (string) ($s['origen'] ?? ''))[0]; $B = explode(' (', (string) ($s['destino'] ?? ''))[0];
    $est = ['programado' => 'Programado', 'cargue' => 'En cargue', 'ruta' => 'En ruta', 'detenido' => 'Detenido', 'novedad' => 'Con novedad', 'entregado' => 'Entregado'][$s['estado'] ?? ''] ?? '';
    $txt = mb_substr($emp, 0, 18) . ': guia ' . ($s['numero'] ?? '') . " $A-$B $est" . (!empty($s['ubicacion']) ? '. ' . $s['ubicacion'] : '') . ' ' . hora_local(null, 'd/m H:i');
    $txt = strtr($txt, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'ü' => 'u', 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ñ' => 'N']);
    $txt = trim(preg_replace('/\s+/', ' ', $txt)); if (mb_strlen($txt) > 150) $txt = mb_substr($txt, 0, 149) . '.';
    $n = 0;
    foreach ((array) ($s['correos'] ?? []) as $c) if (($c['activo'] ?? true) !== false && ($c['sms'] ?? true) !== false && !empty($c['tel'])) { if (msg_encolar('sms', $c['tel'], $txt, ['clave' => $sid . ':smsre:' . time()])) $n++; }
    if (!$n) err('Ningún destinatario seleccionado tiene celular con SMS activo. Márquelo en la pestaña Destinatarios.');
    msg_procesar(3); responder(['ok' => true, 'enviados' => $n, 'texto' => $txt]);
}

/* ----- Buscar actualización ahora (sin esperar los 5 minutos) ----- */
case 'buscar_actualizacion': {
    solo_admin(); $e = licencia_estado(true);
    responder(['version' => RCC_VERSION, 'actualizacion' => $e['actualizacion'] ?? null, 'estado' => $e['estado'] ?? null]);
}

default: err('Ruta desconocida.', 404);
}
