<?php
/* API de Custodiapp: ingreso, sincronización sin conexión, fotos y correo.
   Funciona igual en cPanel, Google Cloud, Amazon Web Services o cualquier servidor con PHP 8. */
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/almacen.php';
require_once __DIR__ . '/../lib/correo.php';
require_once __DIR__ . '/../lib/seguridad.php';
require_once __DIR__ . '/../lib/avisos.php';
require_once __DIR__ . '/../lib/licencia.php';

define('RCC_API', 1);
@ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
cabeceras_seguras();
$origen = $_SERVER['HTTP_ORIGIN'] ?? '';
$permitidos = array_filter(array_map('trim', explode(',', (string) cfg('origenes', ''))));
// Apps nativas (Android/iPhone con Capacitor, Windows/Mac con Electron): se autentican con token, sin cookies
$permitidos = array_merge($permitidos, ['capacitor://localhost', 'https://localhost', 'http://localhost', 'ionic://localhost', 'app://rastreo']);
if ($origen && in_array($origen, $permitidos, true)) {
    header("Access-Control-Allow-Origin: $origen"); header('Access-Control-Allow-Credentials: true');
    // 1.9.71: los encabezados propios de la app (sesión del teléfono, rotación del token, clave del GPS) y el token rotado en la respuesta
    header('Access-Control-Allow-Headers: Authorization, Content-Type, X-RCC-App, X-RCC-Rota, X-RCC-Clave'); header('Access-Control-Allow-Methods: GET, POST, OPTIONS'); header('Access-Control-Expose-Headers: X-RCC-Token, X-RCC-Cfg, X-RCC-Detener');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') exit;
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 30 * 1024 * 1024) { http_response_code(413); echo '{"error":"tamano","mensaje":"La solicitud es demasiado grande."}'; exit; }

function responder($x, $code = 200) { http_response_code($code); salida_json(json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); }
// Comprime el JSON con gzip cuando el navegador lo acepta (sincronización 5-10 veces más liviana en datos móviles)
function salida_json($s) {
    if (strlen($s) > 1400 && !headers_sent() && function_exists('gzencode') && !ini_get('zlib.output_compression')
        && stripos($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '', 'gzip') !== false) {
        $z = gzencode($s, 5);
        if ($z !== false) { header('Content-Encoding: gzip'); header('Vary: Accept-Encoding'); header('Content-Length: ' . strlen($z)); echo $z; exit; }
    }
    header('Content-Length: ' . strlen($s)); echo $s; exit;
}
function entrada() { static $j = null; if ($j === null) { $j = json_decode(file_get_contents('php://input'), true) ?: []; } return $j; }
function err($m, $code = 400) { responder(['error' => 'solicitud', 'mensaje' => $m], $code); }
function solo_post() { if ($_SERVER['REQUEST_METHOD'] !== 'POST') err('Método no permitido', 405); }

set_exception_handler(function ($e) {
    if ($e instanceof RccMantenimiento) { header('Retry-After: 120'); responder(['error' => 'mantenimiento', 'mensaje' => $e->getMessage()], 503); } // 1.9.72 (INF-05)
    // 1.7.8: cada error lleva un número de incidente (E-AAMMDD-XXXX) que ve el usuario y queda en la bitácora y en el log de PHP
    $inc = 'E-' . gmdate('ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
    error_log('[rcc] ' . $inc . ' ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
    if (function_exists('auditar')) { try { auditar('error_sistema', '[' . $inc . '] ' . get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 180), null, 'critico'); } catch (Throwable $x) {} }
    responder(['error' => 'servidor', 'mensaje' => cfg('depurar') ? $e->getMessage() : 'Error interno del servidor.', 'incidente' => $inc], 500);
});

$r = $_GET['r'] ?? '';
function colores_publicos($cfg) {
    // Solo colores (sin datos de la empresa): permiten pintar el ingreso con la marca elegida por el coordinador
    $c = (($cfg['marca'] ?? [])['colores'] ?? []); if (!is_array($c) || !preg_match('/^#[0-9a-f]{6}$/i', (string) ($c['accent'] ?? ''))) return null;
    $o = ['accent' => $c['accent'], 'bar' => correo_hex($c['bar'] ?? '', '#16202b')];
    foreach (['barInk', 'btnInk'] as $k) if (preg_match('/^#[0-9a-f]{6}$/i', (string) ($c[$k] ?? ''))) $o[$k] = $c[$k];
    return $o;
}
if ($r === 'estado') {
    header('Access-Control-Allow-Origin: *');
    $ok = true; $inst = false; $nombre = '';
    try { db(); $inst = instalado(); $m = $inst ? doc_get('config/general') : null; $nombre = $m['marca']['nombre'] ?? ''; } catch (Throwable $e) { $ok = false; }
    // 1.9.45: si quedaron archivos del panel de licencias en la carpeta del sistema (actualización equivocada), se quitan apenas alguien abre el sistema (como máximo una vez por hora)
    if ($inst) { try { if ((int) ajuste('panel_limpio_t', '0') < time() - 3600) { ajuste_guardar('panel_limpio_t', (string) time()); require_once __DIR__ . '/../lib/licencia.php'; act_limpiar_panel(); } } catch (Throwable $e) {} }
    // 1.7.4 (auditoría externa): «estado» es público y ya no modifica datos; la migración «sin claves» corre en el cron y al ingresar un coordinador
    responder(['ok' => $ok, 'instalado' => $inst, 'sinconf' => !$ok && !is_file(__DIR__ . '/../config.local.php') && getenv('RCC_DB_DSN') === false && getenv('RCC_DB_HOST') === false, 'nombre' => $nombre, 'hora' => ahora_ms(), 'version' => RCC_VERSION, 'recaptcha' => recaptcha_activo() ? cfg('recaptcha_sitio') : '', 'recaptcha_v' => recaptcha_version(), 'captcha_propio' => captcha_propio_activo(), 'tg' => (bool) cfg('telegram_token'), 'correo' => (bool) (cfg('smtp_host') || cfg('api_clave') || cfg('correo_modo') === 'mail'), 'licencia' => $inst ? licencia_resumen() : null, 'marca' => $inst ? marca_sistema() : null, 'colores' => $inst ? colores_publicos($m) : null, 'plantilla' => $inst && ((($m['marca'] ?? [])['plantilla'] ?? '') === 'moderna') ? 'moderna' : '', 'sin_invitacion' => $inst && !empty(($m['marca'] ?? [])['sinInvitacion'])]); // 1.6.95: plantilla de la empresa para la pantalla de ingreso
}
if (!instalado()) err('El sistema aún no está instalado. Abra instalar.php.', 503);
migrar();
if ($r === 'v1') { require_once __DIR__ . '/../lib/licencia.php'; if (!licencia_funcion('api_externa')) err('La API para clientes externos no está incluida en el plan contratado.', 402); require_once __DIR__ . '/../lib/apiext.php'; api_v1(); }
if ($r === 'pub_img') {
    // Imágenes públicas del correo (mapa de la ruta y QR de la entrega): solo las que el servicio marcó como públicas
    limite('img:' . ip_cliente(), 300, 5);
    $tk = preg_replace('/[^a-f0-9]/', '', (string) ($_GET['t'] ?? '')); $id = strtolower(preg_replace('/[^a-f0-9]/i', '', (string) ($_GET['id'] ?? '')));
    // 1.9.82: foto de un reporte enlazada desde el correo con firma del servidor (solo la conoce quien recibió el correo)
    if ($tk === '' && strlen($id) === 32 && isset($_GET['f'])) { require_once __DIR__ . '/../lib/correo.php'; require_once __DIR__ . '/../lib/almacen.php';
        if (!hash_equals(correo_foto_firma($id), strtolower((string) $_GET['f']))) { http_response_code(404); exit; }
        $f = q1('SELECT * FROM fotos WHERE id=?', [$id]); $b = $f ? almacen_leer($f['almacen'], $f['clave']) : null;
        if ($b === null || strpos($f['tipo'], 'image/') !== 0) { http_response_code(404); exit; }
        header('Content-Type: ' . $f['tipo']); header('Cache-Control: private, max-age=604800'); header('Cross-Origin-Resource-Policy: cross-origin'); /* 1.9.84: se ven en el correo web */ header('Content-Length: ' . strlen($b)); echo $b; exit; }
    if (strlen($tk) < 16 || strlen($id) !== 32) { http_response_code(404); exit; }
    $row = q1("SELECT data FROM docs WHERE coll='servicios' AND eliminado=0 AND data LIKE ?", ['%"tokenPublico":"' . $tk . '"%']);
    $sv = $row ? json_decode($row['data'], true) : null;
    if (!$sv || !in_array($id, (array) ($sv['pubImgs'] ?? []), true)) { http_response_code(404); exit; }
    $f = q1('SELECT * FROM fotos WHERE id=?', [$id]); $b = $f ? almacen_leer($f['almacen'], $f['clave']) : null;
    if ($b === null || strpos($f['tipo'], 'image/') !== 0) { http_response_code(404); exit; }
    header('Content-Type: ' . $f['tipo']); header('Cache-Control: public, max-age=604800'); header('Cross-Origin-Resource-Policy: cross-origin'); header('Content-Length: ' . strlen($b)); echo $b; exit;
}
if ($r === 'barras') {
    // 1.9.83: código de barras de la guía para los correos (PNG nítido a todo el ancho); solo con la firma del servidor
    limite('barras:' . ip_cliente(), 300, 5); require_once __DIR__ . '/../lib/correo.php'; require_once __DIR__ . '/../lib/correo_reporte.php';
    $c = (string) ($_GET['c'] ?? ''); if ($c === '' || !hash_equals(correo_foto_firma('barras:' . $c), strtolower((string) ($_GET['f'] ?? '')))) { http_response_code(404); exit; }
    $b = crep_barras_png($c); if ($b === null) { http_response_code(404); exit; }
    header('Content-Type: image/png'); header('Cache-Control: public, max-age=31536000, immutable'); header('Cross-Origin-Resource-Policy: cross-origin'); header('Content-Length: ' . strlen($b)); echo $b; exit;
}
if ($r === 'logo') {
    // Logo de la empresa para correos y la página pública: solo sirve el logo configurado en la marca (no otras fotos)
    limite('logo:' . ip_cliente(), 300, 5);
    $id = strtolower(preg_replace('/[^a-f0-9]/i', '', (string) ($_GET['v'] ?? '')));
    $mk = (doc_get('config/general')['marca'] ?? []); $lg = strtolower((string) ($mk['logo'] ?? ''));
    if (strlen($id) !== 32 || $id !== $lg) { http_response_code(404); exit; }
    $f = q1('SELECT * FROM fotos WHERE id=?', [$id]); $b = $f ? almacen_leer($f['almacen'], $f['clave']) : null;
    if ($b === null || strpos($f['tipo'], 'image/') !== 0) { http_response_code(404); exit; }
    header('Content-Type: ' . $f['tipo']); header('Cache-Control: public, max-age=86400'); header('Cross-Origin-Resource-Policy: cross-origin'); header('Content-Length: ' . strlen($b)); echo $b; exit;
}
function gps_publico($s, $m) {
    // La ubicación en vivo solo se muestra al cliente cuando el camión está a pocos km del destino (configurable en la empresa).
    if (!isset($s['gpsVivo']['coords']) || !empty($s['entregadoEn'])) return null;
    require_once __DIR__ . '/../lib/ciudades.php';
    $p = array_map('floatval', explode(',', (string) $s['gpsVivo']['coords'])); if (count($p) < 2) return null;
    $d = !empty($s['destCoords']) ? array_map('floatval', explode(',', (string) $s['destCoords'])) : coord_ciudad($s['destino'] ?? '');
    if (!$d || count($d) < 2) return null;
    $km = km_entre($p, $d); $lim = max(5, min(300, (float) ($m['gpsKm'] ?? 30)));
    if ($km > $lim) return null;
    return ['lat' => $p[0], 'lon' => $p[1], 'dest' => $d, 'km' => round($km, 1), 't' => $s['gpsVivo']['t'] ?? null, 'vel' => $s['gpsVivo']['vel'] ?? null];
}
if ($r === 'baja') {
    // Darse de baja de los correos: público. Desmarca el correo en todos los servicios y listas (no borra nombre, teléfono ni demás datos).
    limite('baja:' . ip_cliente(), 20, 10);
    $marca = ((doc_get('config/general') ?: [])['marca'] ?? []); $emp = htmlspecialchars((string) ($marca['nombre'] ?? 'la empresa'), ENT_QUOTES, 'UTF-8');
    // Colores y logo de la empresa (los mismos del sistema y de los correos), con texto de contraste garantizado
    [$bc, $bar] = marca_paleta($marca); $barI = correo_tinta($bar); $bcI = correo_tinta($bc);
    $lgId = strtolower((string) ($marca['logo'] ?? '')); $lgUrl = preg_match('/^[a-f0-9]{32}$/', $lgId) ? 'index.php?r=logo&v=' . $lgId : '';
    $pag = function ($titulo, $cuerpo) use ($emp, $bc, $bar, $barI, $bcI, $lgUrl) {
        header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
        // Esta página pública necesita estilos en línea e imagen propia; el resto de la API sigue con la política estricta
        header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'unsafe-inline'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        $css = ':root{--acc:' . $bc . ';--acc-ink:' . $bcI . ';--bar:' . $bar . ';--bar-ink:' . $barI . '}'
            . '*{box-sizing:border-box}body{margin:0;min-height:100vh;background:#e9edf1;font-family:system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:#16202b;-webkit-text-size-adjust:100%}'
            . '.top{background:var(--bar);color:var(--bar-ink);border-bottom:3px solid var(--acc);padding:12px 16px}.top-in{max-width:560px;margin:0 auto;display:flex;align-items:center;gap:10px;font-weight:700;font-size:18px}.top-in img{height:34px;max-width:140px;object-fit:contain;border-radius:6px}'
            . '.wrap{max-width:560px;margin:0 auto;padding:22px 16px}.card{background:#fff;border:1px solid #d5dce3;border-radius:14px;padding:22px 20px;box-shadow:0 2px 12px rgba(0,0,0,.06);line-height:1.55}'
            . 'h1{font-size:20px;margin:0 0 8px}p{margin:0 0 14px;color:#3d4956}.ok{color:#1f7a4d}.err{color:#b3261e;font-weight:600}'
            . 'input[type=email]{width:100%;padding:12px;font-size:16px;border:1px solid #c5ced7;border-radius:10px;margin-bottom:12px;font-family:inherit}input[type=email]:focus{outline:2px solid var(--acc);outline-offset:1px}'
            . 'button{width:100%;padding:13px;font-size:16px;font-weight:700;border:0;border-radius:10px;background:var(--acc);color:var(--acc-ink);cursor:pointer;font-family:inherit}button:hover{filter:brightness(.95)}'
            . '.pie{text-align:center;font-size:12px;color:#6b7683;margin-top:14px}';
        echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><meta name="theme-color" content="' . $bar . '"><title>' . $titulo . ' · ' . $emp . '</title><style>' . $css . '</style></head>'
           . '<body><div class="top"><div class="top-in">' . ($lgUrl ? '<img src="' . $lgUrl . '" alt="">' : '') . '<span>' . $emp . '</span></div></div>'
           . '<div class="wrap"><div class="card">' . $cuerpo . '</div><footer class="pie">Custodiapp · Control en cada kilómetro</footer></div><script src="' . rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/') . '/rcc-i18n.js"></script></body></html>';
        exit;
    };
    $form = function ($msg = '') use ($pag) {
        $pag('Darse de baja', '<h1>Darse de baja de los correos</h1><p>Escriba el correo donde recibe los reportes y dejaremos de enviarle correos de los servicios en los que aparece como destinatario. Sus datos no se borran.</p>' . $msg
            . '<form method="post" action=""><input type="email" name="correo" required autocomplete="email" placeholder="su@correo.com"><button type="submit">Darme de baja</button></form>');
    };
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $form();
    $mail = strtolower(trim((string) ($_POST['correo'] ?? '')));
    if (!filter_var($mail, FILTER_VALIDATE_EMAIL) || strlen($mail) > 120) $form('<p class="err">Escriba un correo válido.</p>');
    $marcar = function (&$x) use (&$marcar, $mail) {
        $n = 0;
        if (!is_array($x)) return 0;
        if (isset($x['correo']) && is_string($x['correo']) && strtolower(trim($x['correo'])) === $mail) {
            if (empty($x['baja']) || ($x['activo'] ?? null) !== false || ($x['auto'] ?? false)) $n++;
            if (array_key_exists('activo', $x) || !array_key_exists('auto', $x)) $x['activo'] = false;
            if (array_key_exists('auto', $x)) $x['auto'] = false;
            $x['baja'] = gmdate('c');
        }
        foreach ($x as $k => &$v) if (is_array($v)) $n += $marcar($v);
        return $n;
    };
    $tot = 0; $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $mail) . '%';
    db()->beginTransaction();
    try {
        foreach (q("SELECT path, data FROM docs WHERE eliminado=0 AND coll IN ('servicios','directorio','config') AND data LIKE ?", [$like])->fetchAll() as $row) {
            $d = json_decode($row['data'], true); if (!is_array($d)) continue;
            $n = $marcar($d); if ($n) { doc_put($row['path'], $d, 'baja'); $tot += $n; }
        }
        db()->commit();
    } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); $form('<p class="err">No se pudo completar la solicitud. Intente de nuevo en unos minutos.</p>'); }
    try { auditar('baja_correo', substr(hash('sha256', $mail), 0, 12) . ':' . $tot, 'publico'); } catch (Throwable $e) {}
    // 1.9.107: lista de correos dados de baja para que la sala la vea y reciba un aviso si vuelve a agregar uno
    try { $B = json_decode((string) ajuste('correos_baja', '{}'), true) ?: []; $B[$mail] = ['t' => gmdate('c'), 'n' => $tot]; if (count($B) > 5000) $B = array_slice($B, -5000, null, true); ajuste_guardar('correos_baja', json_encode($B)); } catch (Throwable $e) {}
    $pag('Listo', '<h1 class="ok">✓ Listo</h1><p>Si ese correo estaba registrado, dejará de recibir los reportes de ' . $emp . '. Si cambia de opinión, solicite a la empresa que lo vuelva a activar.</p>');
}
if ($r === 'captcha_img') {
    // 1.6.62: imagen del captcha propio del ingreso (cuando no hay reCAPTCHA de Google)
    limite('capimg:' . ip_cliente(), 60, 10);
    if (!captcha_propio_activo()) responder(['id' => '', 'img' => '']);
    responder(captcha_propio_nuevo());
}
if ($r === 'wa_webhook') {
    // 1.6.57: webhook de WhatsApp (Cloud API de Meta) para el bot de consultas. Verificación (GET) y mensajes entrantes (POST) firmados por Meta.
    require_once __DIR__ . '/../lib/bot.php'; require_once __DIR__ . '/../lib/mensajeria.php';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
        $vt = (string) bot_cfg()['wa_verify'];
        if (($_GET['hub_mode'] ?? '') === 'subscribe' && $vt !== '' && hash_equals($vt, (string) ($_GET['hub_verify_token'] ?? ''))) { header('Content-Type: text/plain'); exit((string) ($_GET['hub_challenge'] ?? '')); }
        http_response_code(403); exit('No autorizado');
    }
    $raw = (string) file_get_contents('php://input'); $sec = (string) cfg('wa_app_secreto', '');
    $fir = (string) ($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '');
    if ($sec === '' || !hash_equals('sha256=' . hash_hmac('sha256', $raw, $sec), $fir)) { http_response_code(403); exit('Firma no válida'); }
    if (!licencia_ok_funcion('whatsapp')) { http_response_code(200); exit('ok'); }
    // Meta exige responder rápido: se contesta 200 y el bot trabaja después
    http_response_code(200); header('Content-Type: text/plain'); echo 'ok'; @session_write_close(); if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    // 1.9.2: el CRM de WhatsApp guarda cada mensaje y estado (antes de que responda el bot, para que la conversación quede en orden)
    try { require_once __DIR__ . '/../lib/wa_crm.php'; wa_crm_registrar($raw); } catch (Throwable $e) { error_log('[rcc] wa crm: ' . $e->getMessage()); }
    try { bot_wa_webhook($raw); } catch (Throwable $e) { error_log('[rcc] bot wa: ' . $e->getMessage()); }
    exit;
}
if ($r === 'gdrive_cb') {
    // 1.9.48: vuelta de Google después de autorizar la copia en Drive (el «state» aleatorio de 15 min reemplaza a la sesión)
    require_once __DIR__ . '/../lib/gdrive.php'; header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
    $msg = ''; $ok = false;
    try { if (!empty($_GET['error'])) throw new RuntimeException('Google no dio el permiso (' . mb_substr(preg_replace('/[^a-z_]/', '', (string) $_GET['error']), 0, 40) . ').');
        $uid = gd_canjear((string) ($_GET['code'] ?? ''), (string) ($_GET['state'] ?? '')); $ok = true; $msg = 'Google Drive quedó conectado. Ya puede cerrar esta ventana y volver al sistema.'; try { auditar('gdrive_conectado', '', $uid ?: null); } catch (Throwable $e) {} }
    catch (Throwable $e) { $msg = $e->getMessage(); }
    exit('<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><title>Google Drive</title><body style="font:16px system-ui;padding:32px;max-width:520px;margin:auto"><h2>' . ($ok ? '✅' : '⚠️') . ' Google Drive</h2><p>' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '</p><p><a href="' . htmlspecialchars(url_base(), ENT_QUOTES, 'UTF-8') . '">Volver al sistema</a></p></body>');
}
if ($r === 'tgu_webhook') {
    // 1.9.44: avisos de TelegramApiServer (cuenta normal de Telegram). Clave secreta en la dirección, comparada en tiempo constante.
    require_once __DIR__ . '/../lib/mensajeria.php'; require_once __DIR__ . '/../lib/tg_cuenta.php';
    $raw = (string) file_get_contents('php://input');
    if (!tgu_secreto_ok((string) ($_GET['k'] ?? ''))) { http_response_code(403); exit('Clave no válida'); }
    if (!tgu_listo() || !licencia_ok_funcion('telegram')) { http_response_code(200); exit('ok'); }
    http_response_code(200); header('Content-Type: text/plain'); echo 'ok'; @session_write_close(); if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    try { tgu_procesar_webhook($raw); } catch (Throwable $e) { error_log('[rcc] tgu webhook: ' . $e->getMessage()); }
    exit;
}
if ($r === 'gw_webhook') {
    // 1.9.39: webhook de WuzAPI, Evolution API o Baileys API. Se autentica con el secreto de la dirección (k=…), comparado en tiempo constante.
    require_once __DIR__ . '/../lib/mensajeria.php'; require_once __DIR__ . '/../lib/pasarelas.php';
    $raw = (string) file_get_contents('php://input'); $p = (string) ($_GET['p'] ?? '');
    if (!in_array($p, ['wuzapi', 'evolution', 'baileys'], true) || !gw_secreto_ok((string) ($_GET['k'] ?? ''))) { http_response_code(403); exit('Clave no válida'); }
    if (gw_prov() !== $p || !licencia_ok_funcion('whatsapp')) { http_response_code(200); exit('ok'); }
    $form = $_POST; http_response_code(200); header('Content-Type: text/plain'); echo 'ok'; @session_write_close(); if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    foreach (gw_a_meta($p, $raw, $form) as $meta) { $mraw = json_encode($meta, JSON_UNESCAPED_UNICODE);
        try { require_once __DIR__ . '/../lib/wa_crm.php'; wa_crm_registrar($mraw); } catch (Throwable $e) { error_log('[rcc] gw crm: ' . $e->getMessage()); }
        try { require_once __DIR__ . '/../lib/bot.php'; bot_wa_webhook($mraw); } catch (Throwable $e) { error_log('[rcc] gw bot: ' . $e->getMessage()); } }
    exit;
}
if ($r === 'owa_webhook') {
    // 1.9.9: webhook de OpenWA (WhatsApp no oficial). Firma HMAC-SHA256 del cuerpo con el secreto registrado al «Conectar».
    require_once __DIR__ . '/../lib/mensajeria.php'; require_once __DIR__ . '/../lib/openwa.php';
    $raw = (string) file_get_contents('php://input');
    if (!owa_firma_ok($raw, $_SERVER['HTTP_X_OPENWA_SIGNATURE'] ?? '')) { http_response_code(403); exit('Firma no válida'); }
    if (!owa_es() || !licencia_ok_funcion('whatsapp')) { http_response_code(200); exit('ok'); }
    http_response_code(200); header('Content-Type: text/plain'); echo 'ok'; @session_write_close(); if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    $meta = owa_a_meta($raw);
    if ($meta) { $mraw = json_encode($meta, JSON_UNESCAPED_UNICODE);
        try { require_once __DIR__ . '/../lib/wa_crm.php'; wa_crm_registrar($mraw); } catch (Throwable $e) { error_log('[rcc] owa crm: ' . $e->getMessage()); }
        try { require_once __DIR__ . '/../lib/bot.php'; bot_wa_webhook($mraw); } catch (Throwable $e) { error_log('[rcc] owa bot: ' . $e->getMessage()); } }
    exit;
}
if ($r === 'seguimiento') {
    // Público y de solo lectura: datos mínimos del servicio para el cliente (sin teléfonos ni cédulas)
    header('Access-Control-Allow-Origin: *'); limite('seg:' . ip_cliente(), 60, 5);
    if (!licencia_funcion('enlace_publico')) err('El seguimiento público no está incluido en el plan contratado.', 403);
    $tk = preg_replace('/[^a-f0-9]/', '', (string) ($_GET['t'] ?? ''));
    if (strlen($tk) < 16) err('Enlace no válido.', 404);
    $row = q1("SELECT path, data FROM docs WHERE coll='servicios' AND eliminado=0 AND data LIKE ?", ['%"tokenPublico":"' . $tk . '"%']);
    if (!$row) err('Enlace no válido o vencido.', 404);
    $s = json_decode($row['data'], true);
    if (!empty($s['entregadoEn']) && strtotime($s['entregadoEn']) < time() - 7 * 86400) err('Este servicio ya fue entregado y el enlace venció.', 410);
    // KPI «apertura del enlace»: se cuenta una visita por IP y día (sin guardar la IP)
    $vk = 'vis:' . substr($row['path'], 10) . ':' . date('Ymd') . ':' . substr(hash('sha256', ip_cliente()), 0, 12);
    if (!ajuste($vk) && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { ajuste_guardar($vk, '1'); $s['visitas'] = (int) ($s['visitas'] ?? 0) + 1; $s['ultimaVisita'] = gmdate('c'); doc_put($row['path'], $s, 'cliente'); }
    // Encuesta de satisfacción del cliente (1 a 5 estrellas y comentario opcional), una vez entregado
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        limite('enc:' . ip_cliente(), 10, 60);
        if (empty($s['entregadoEn'])) err('La encuesta se habilita al entregar la carga.');
        if (!empty($s['encuesta']['estrellas'])) err('Ya recibimos su calificación. ¡Gracias!', 409);
        $in = entrada(); $n = (int) ($in['estrellas'] ?? 0); if ($n < 1 || $n > 5) err('Elija de 1 a 5 estrellas.');
        $s['encuesta'] = ['estrellas' => $n, 'comentario' => mb_substr(trim(strip_tags((string) ($in['comentario'] ?? ''))), 0, 500), 't' => gmdate('c')];
        doc_put($row['path'], $s, 'cliente'); responder(['ok' => true]);
    }
    $reps = []; $repsRaw = [];
    require_once __DIR__ . '/../lib/correo_reporte.php'; // 1.9.73: nivel de cada reporte, plantilla elegida y ruta planificada
    foreach (q("SELECT data FROM docs WHERE coll=? AND eliminado=0", [$row['path'] . '/reportes'])->fetchAll() as $x) { $d = json_decode($x['data'], true); if (($d['estado'] ?? '') === 'entregado' || !empty($d['firma']) || crep_es_fin($d)) { if (!isset($entR) || strcmp((string) ($d['t'] ?? ''), (string) ($entR['t'] ?? '')) > 0) $entR = $d; } $reps[] = ['t' => $d['t'] ?? '', 'ubicacion' => $d['ubicacion'] ?? '', 'estado' => $d['estado'] ?? '', 'novedad' => ($ESP = crep_espera($d, $s)) ? $ESP['tit'] : ($d['novedadTipo'] ?? ''), 'detalle' => mb_substr((string) ($ESP ? $ESP['det'] : ($d['novedad'] ?? '')), 0, 300), 'nivel' => crep_tag($d), 'fuente' => crep_fuente($d), 'quien' => crep_quien_corto($d)]; $repsRaw[] = $d; }
    usort($reps, fn($a, $b) => strcmp($b['t'], $a['t']));
    $m = (doc_get('config/general') ?: [])['marca'] ?? [];
    /* 1.9.74: llegada estimada, avance, km planificados y recorridos; firma y foto de la entrega (solo las ya publicadas para el enlace) */
    $rec = crep_doc_opc('rutas') ? (function () use ($row) { require_once __DIR__ . '/../lib/gps.php'; return gps_recorrido_servicio(substr($row['path'], 10), 300); })() : [];
    $rinf = crep_ruta_info($s); $etaT = crep_eta_ts($s); $iniT = strtotime((string) ($s['inicioRuta'] ?? '')) ?: 0;
    $avance = crep_avance($s);
    $pubI = (array) ($s['pubImgs'] ?? []); $uI = fn($id) => 'api/index.php?r=pub_img&t=' . $tk . '&id=' . $id; $fI = ''; $pI = '';
    if (!empty($s['entregadoEn']) && isset($entR)) { if (preg_match('/^[a-f0-9]{32}$/', (string) ($entR['firma'] ?? '')) && in_array($entR['firma'], $pubI, true)) $fI = $uI($entR['firma']); foreach ((array) ($entR['fotos'] ?? []) as $x) if (preg_match('/^[a-f0-9]{32}$/', (string) $x) && in_array($x, $pubI, true)) { $pI = $uI($x); break; } }
    $c = $s['conductor'] ?? []; $es = $s['escolta'] ?? []; $mostrar = ($s['contactoVisitante'] ?? ($m['contactoVisitante'] ?? true)) !== false;
    $lg = ''; if (!empty($m['logo']) && preg_match('/^[a-f0-9]{32}$/i', (string) $m['logo'])) { $fl = q1('SELECT * FROM fotos WHERE id=?', [strtolower($m['logo'])]); $bl = $fl ? almacen_leer($fl['almacen'], $fl['clave']) : null; if ($bl !== null && strlen($bl) < 400000 && preg_match('#^image/(png|jpeg|webp)$#', (string) $fl['tipo'])) $lg = 'data:' . $fl['tipo'] . ';base64,' . base64_encode($bl); }
    responder(['empresa' => (trim((string) ($m['nombre'] ?? '')) !== '' ? $m['nombre'] : (licencia_estado()['empresa'] ?? '')), 'logo' => $lg, 'eslogan' => (string) ($m['eslogan'] ?? ''), 'cabecera' => (in_array($m['cabecera'] ?? '', ['logo', 'nombre', 'completo'], true) ? $m['cabecera'] : 'ambos'), 'cabAlto' => max(28, min(96, (int) ($m['cabAlto'] ?? 46))), 'tz' => $m['tz'] ?? 'America/Caracas', 'sala' => $mostrar ? ['tel' => $m['tel'] ?? '', 'wa' => $m['wa'] ?? '', 'correo' => $m['correo'] ?? '', 'cc' => $m['cc'] ?? '58'] : null,
        'salaCargo' => crep_sala_nombres($repsRaw ?? []), // 1.9.83: operadores y coordinadores que atendieron el servicio
        'carga' => $s['carga'] ?? '', 'precintos' => array_values((array) ($s['precintos'] ?? [])), 'marca' => $s['marca'] ?? '', 'conductor' => $c['nombre'] ?? '', 'escolta' => empty($s['sinEscolta']) ? ($es['nombre'] ?? '') : '', 'escoltaVeh' => $es['tipoVeh'] ?? '', 'escolta2' => empty($s['sinEscolta']) ? (string) ($s['escolta2']['nombre'] ?? '') : '', 'escolta2Veh' => (string) ($s['escolta2']['tipoVeh'] ?? ''), // 1.9.33 'frecuencia' => (int) ($s['frecuencia'] ?? 0), 'novedad' => $s['ultimaNovedad'] ?? '', 'creado' => $s['creado'] ?? null,
        'color' => marca_paleta($m)[0], 'barra' => marca_paleta($m)[1], 'plantilla' => (($m['plantilla'] ?? '') === 'moderna' ? 'moderna' : ''), 'numero' => $s['numero'] ?? '', 'cliente' => $s['cliente'] ?? '', 'origen' => $s['origen'] ?? '', 'destino' => $s['destino'] ?? '', 'placa' => $s['placa'] ?? '', 'estado' => $s['estado'] ?? '', 'ubicacion' => $s['ubicacion'] ?? '', 'coords' => $s['coords'] ?? '', 'inicio' => $s['inicioRuta'] ?? null, 'entregado' => $s['entregadoEn'] ?? null, 'actualizado' => $s['actualizado'] ?? null, 'credito' => credito_txt(), 'sis' => array_intersect_key(marca_sistema(), array_flip(['sistema', 'lema', 'favicon'])), 'reportes' => array_slice($reps, 0, 30),
        'gps' => gps_publico($s, $m),
        'tpl' => crep_doc_tpl('pub'), 'opc' => ['rutas' => crep_doc_opc('rutas'), 'paradas' => crep_doc_opc('paradas')], // 1.9.73: link público nuevo
        'plan' => crep_doc_opc('rutas') ? crep_plan($s) : [], 'recorrido' => $rec,
        'eta' => $etaT ? gmdate('c', $etaT) : null, 'avance' => $avance, 'kmPlan' => $rinf['km'], 'kmReal' => crep_km_real($rec), 'escoltaArmado' => !empty($es['armado']), 'escolta2Armado' => !empty($s['escolta2']['armado']),
        'paradasEst' => crep_doc_opc('paradas') ? array_values(array_map(function ($p, $i) use ($s) { $e = (array) (($s['paradasEst'] ?? [])[$i] ?? []); $mm = !empty($e['llego']) ? (int) round(((int) ($e['salio'] ?? ahora_ms()) - (int) $e['llego']) / 60000) : null;
            return ['n' => (string) ($p['n'] ?? ''), 'llego' => isset($e['llego']) ? gmdate('c', (int) ($e['llego'] / 1000)) : null, 'salio' => isset($e['salio']) ? gmdate('c', (int) ($e['salio'] / 1000)) : null, 'min' => $mm, 'max' => (int) ($p['min'] ?? 0)]; }, array_values(array_filter((array) ($s['paradasP'] ?? []), 'is_array')), array_keys(array_values(array_filter((array) ($s['paradasP'] ?? []), 'is_array'))))) : [],
        'emp' => ['razon' => (string) ($m['razon'] ?? ''), 'rif' => (string) ($m['rif'] ?? ''), 'dir' => implode(', ', array_filter([$m['direccion'] ?? '', $m['ciudad'] ?? '', $m['estado'] ?? '', $m['pais'] ?? ''])), 'web' => (string) ($m['web'] ?? ''), 'tgu' => ltrim((string) ($m['tgu'] ?? ''), '@')],
        'paradas' => array_values((array) ($s['paradas'] ?? [])), 'encuesta' => isset($s['encuesta']['estrellas']) ? ['estrellas' => (int) $s['encuesta']['estrellas']] : null, 'pod' => !empty($s['entregadoEn']) ? ['recibe' => $s['recibe'] ?? ($entR['recibeNombre'] ?? ''), 'lugar' => (string) ($entR['ubicacion'] ?? ''), 'firma' => $fI, 'foto' => $pI] : null]);
}
/* 1.6.77: fondo del ícono de la app. Color elegido en el panel de licencias (Marca) o, si no hay y el logo es casi blanco, un fondo oscuro automático
   (antes un logo blanco con fondo transparente quedaba invisible en la pantalla de inicio). Devuelve [r,g,b] o null (transparente). */
function icono_fondo($im, $hex) {
    if (preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i', (string) $hex, $m)) return [hexdec($m[1]), hexdec($m[2]), hexdec($m[3])];
    $w = imagesx($im); $h = imagesy($im); $n = 0; $L = 0; $tr = 0; $paso = max(1, (int) ($w / 40));
    for ($x = 0; $x < $w; $x += $paso) for ($y = 0; $y < $h; $y += $paso) { $c = imagecolorat($im, $x, $y); $a = ($c >> 24) & 0x7F; if ($a > 100) { $tr++; continue; } $n++; $L += (0.2126 * (($c >> 16) & 255) + 0.7152 * (($c >> 8) & 255) + 0.0722 * ($c & 255)) / 255; }
    return ($tr > 0 && $n && $L / $n > 0.82) ? [22, 32, 43] : null; // logo claro sobre transparente: fondo oscuro
}
// 1.9.103: vínculo con la app Android para que pueda usar las passkeys de este dominio (/.well-known/assetlinks.json)
if ($r === 'assetlinks') { require_once __DIR__ . '/../lib/app_firma.php'; header('Content-Type: application/json'); header('Cache-Control: public, max-age=3600'); echo json_encode(app_assetlinks(), JSON_UNESCAPED_SLASHES); exit; }
if ($r === 'manifest' || $r === 'icono') {
    $c = json_decode((string) ajuste('licencia_cache', ''), true); $P = is_array($c) && is_array($c['proveedor'] ?? null) ? $c['proveedor'] : [];
    $ic = (string) ($P['app_icono'] ?? ''); $ok = (bool) preg_match('#^data:image/png;base64,[A-Za-z0-9+/=]+$#', $ic) && strlen($ic) < 450000;
    if ($r === 'icono') {
        $sz = (int) ($_GET['s'] ?? 192); if (!in_array($sz, [180, 192, 512], true)) $sz = 192; $bin = $ok ? base64_decode(substr($ic, 22), true) : false;
        if ($bin !== false && function_exists('imagecreatefromstring') && ($im = @imagecreatefromstring($bin))) {
            $o = imagecreatetruecolor($sz, $sz); $apple = $sz === 180; imagealphablending($o, false); imagesavealpha($o, true);
            $fb = icono_fondo($im, (string) ($P['app_icono_fondo'] ?? '')); if (!$fb && $apple) $fb = [255, 255, 255]; // iPhone no admite transparencia
            imagefill($o, 0, 0, $fb ? imagecolorallocate($o, $fb[0], $fb[1], $fb[2]) : imagecolorallocatealpha($o, 0, 0, 0, 127)); imagealphablending($o, true);
            // 1.8.2: «maskable» (&m=1): el ícono ocupa el 80 % central sobre el color de fondo, así Android no le corta los bordes al recortarlo en círculo
            if (!empty($_GET['m'])) { if (!$fb) { $fb = [255, 255, 255]; imagefill($o, 0, 0, imagecolorallocate($o, 255, 255, 255)); imagealphablending($o, true); } $pad = (int) round($sz * 0.1); imagecopyresampled($o, $im, $pad, $pad, 0, 0, $sz - 2 * $pad, $sz - 2 * $pad, imagesx($im), imagesy($im)); }
            else imagecopyresampled($o, $im, 0, 0, 0, 0, $sz, $sz, imagesx($im), imagesy($im));
            header('Content-Type: image/png'); header('Cache-Control: public, max-age=3600'); imagepng($o); exit;
        }
        // 1.8.2: sin ícono propio también se entrega el tamaño pedido (antes el de iPhone salía de 192 px y con fondo transparente, que iOS pinta de negro)
        $f = __DIR__ . '/../icons/icon-' . ($sz === 512 ? '512' : '192') . '.png';
        if (($sz === 180 || !empty($_GET['m'])) && function_exists('imagecreatefrompng') && ($im = @imagecreatefrompng($f))) {
            $o = imagecreatetruecolor($sz, $sz); imagefill($o, 0, 0, imagecolorallocate($o, 0x16, 0x20, 0x2b)); imagealphablending($o, true); $pad = !empty($_GET['m']) ? (int) round($sz * 0.1) : 0;
            imagecopyresampled($o, $im, $pad, $pad, 0, 0, $sz - 2 * $pad, $sz - 2 * $pad, imagesx($im), imagesy($im)); header('Content-Type: image/png'); header('Cache-Control: public, max-age=3600'); imagepng($o); exit;
        }
        header('Content-Type: image/png'); header('Cache-Control: public, max-age=3600'); readfile($f); exit;
    }
    $nom = mb_substr(trim((string) ($P['app_nombre'] ?? '')) ?: ((string) ($P['sistema'] ?? '') ?: 'Custodiapp'), 0, 30); $base = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/api/index.php')), '/') . '/'; /* 1.6.68: nombre de la app instalada (panel de licencias → Marca). 1.6.73: este comentario había anulado $base y el manifiesto salía sin start_url/scope/id */
    $ic2 = fn($z) => $base . ($ok ? 'api/index.php?r=icono&s=' . $z : 'icons/icon-' . $z . '.png'); $fbm = preg_match('/^#[0-9a-f]{6}$/i', (string) ($P['app_icono_fondo'] ?? '')) ? (string) $P['app_icono_fondo'] : null;
    $m = ['name' => $nom, 'short_name' => $nom, 'description' => 'Seguimiento de camiones con carga crítica: servicios, reportes, escoltas y precintos. Funciona sin internet.', 'lang' => 'es', 'start_url' => $base, 'scope' => $base, 'id' => $base, 'display' => 'standalone', 'display_override' => ['window-controls-overlay', 'standalone'], 'background_color' => ($fbm ?: '#eef1f4'), 'theme_color' => '#16202b', 'orientation' => 'any',
        'icons' => [['src' => $ic2(192), 'sizes' => '192x192', 'type' => 'image/png'], ['src' => $ic2(512), 'sizes' => '512x512', 'type' => 'image/png'], ['src' => $base . ($ok ? 'api/index.php?r=icono&s=512&m=1' : 'icons/icon-maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'], ['src' => $base . 'api/index.php?r=icono&s=180', 'sizes' => '180x180', 'type' => 'image/png']]];
    header('Content-Type: application/manifest+json; charset=utf-8'); header('Cache-Control: no-cache'); echo json_encode($m, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit;
}
if (in_array($r, ['login', 'login_paso', 'login_escolta', 'activar', 'sync', 'foto_subir'], true)) { $L = licencia_estado(); if (licencia_bloqueada($L)) responder(['error' => 'licencia', 'mensaje' => $L['aviso'] ?: 'Sistema bloqueado por licencia.', 'licencia' => licencia_publica()], 402); }

require_once __DIR__ . '/../lib/mensajeria.php';
function paso_valido($in) {
    $t = (string) ($in['paso'] ?? ''); if ($t === '') return false;
    $g = json_decode((string) ajuste('paso:' . substr(hash('sha256', $t), 0, 40), ''), true);
    return is_array($g) && ($g['e'] ?? 0) >= time() && ($g['u'] ?? '') === usr_norm($in['usuario'] ?? '');
}

if (!defined('RCC_CARPETAS_FOTOS')) define('RCC_CARPETAS_FOTOS', ['custodios', 'choferes', 'camiones', 'clientes', 'servicios', 'reportes', 'firmas', 'logos', 'chat', 'general']);

switch ($r) {

// 1.9.104: la app Android manda los cierres que guardó (versión, teléfono, error y pila) a la bitácora de auditoría
case 'app_fallo': {
    solo_post(); $u = usuario_actual(); limite('appfallo:' . $u['id'], 20, 60); $in = entrada();
    $l = fn($k, $n) => mb_substr(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', (string) ($in[$k] ?? '')), 0, $n);
    // resumen en «detalle» (255) y la pila completa en «despues» (hasta 4000)
    $det = 'v' . $l('version', 20) . ' · ' . $l('telefono', 60) . ' · Android ' . $l('android', 10) . ' · ' . $l('tipo', 20) . ' · ' . $l('mensaje', 150);
    auditar('app_fallo', $det, $u['id'], 'aviso', null, $l('t', 30) . "\n" . $l('mensaje', 300) . "\n" . $l('pila', 3500));
    responder(['ok' => true]);
}

case 'login_paso': {
    // Paso 1 del ingreso: usuario + captcha (una sola vez). Responde con los métodos que ese usuario puede usar en el paso 2.
    solo_post(); $in = entrada(); limite('lp:' . ip_cliente(), 30, 15);
    exigir_recaptcha($in['captcha'] ?? '', 'login');
    $un = usr_norm($in['usuario'] ?? ''); if ($un === '') err('Escriba su usuario.');
    $u = q1('SELECT * FROM usuarios WHERE usuario=? AND rol IN (\'admin\',\'operador\',\'visitante\')', [$un]);
    $tok = bin2hex(random_bytes(16)); ajuste_guardar('paso:' . substr(hash('sha256', $tok), 0, 40), json_encode(['u' => $un, 'e' => time() + 600]));
    $m = []; $clave = true;
    // 1.6.46: ingreso único. Si no es un usuario y es el documento de un custodio o chofer habilitado, el cliente sigue su ingreso con código.
    if (!$u) { foreach (['', 'PA'] as $tp) { $dn = doc_norm($in['usuario'] ?? '', $tp); if (strlen($dn) >= 5 && ($ie = doc_get('invitaciones/' . hash('sha256', 'esc:' . $dn))) && ($ie['rol'] ?? '') === 'escolta') responder(['paso' => $tok, 'escolta' => true, 'tipo' => '']); } // 1.9.66 (auditoría AUTH-03): misma respuesta que una cédula no registrada
        // 1.6.79: un número con forma de cédula sigue como custodio aunque no esté registrado (no se revela qué cédulas existen)
        if (preg_match('/^[A-Za-z]{0,2}[-\s.]?\d[\d.\s-]{4,}$/', trim((string) ($in['usuario'] ?? '')))) responder(['paso' => $tok, 'escolta' => true, 'tipo' => '']); }
    if ($u && $u['activo']) { require_once __DIR__ . '/../lib/mensajeria.php'; $perfil = doc_get('perfiles/' . $u['id']) ?: []; $m = dos_activos($u, $perfil); }
    responder(['paso' => $tok, 'clave' => false, 'metodos' => $m ?: metodos_senuelo($un)]); // 1.6.79 / 1.9.68 (AUTH-03): un usuario que no existe recibe una respuesta igual a la de uno real
}

case 'login': {
    solo_post(); $in = entrada();
    limite('login:' . ip_cliente(), 20, 15); limite('loginu:' . usr_norm($in['usuario'] ?? ''), 10, 15);
    // El segundo paso (código) no vuelve a pedir el captcha: ya se superó en el primero y los intentos están limitados
    $sinClave = true; // el sistema no usa claves: solo código de verificación o passkey if (trim((string) ($in['codigo'] ?? '')) === '' && empty($in['passkey']) && empty($in['metodo']) && empty($in['pk_directo']) && !paso_valido($in)) exigir_recaptcha($in['captcha'] ?? '', 'login');
    $u = q1('SELECT * FROM usuarios WHERE usuario=? AND rol IN (\'admin\',\'operador\',\'visitante\')', [usr_norm($in['usuario'] ?? '')]);
    if (bloqueado($u)) err('Acceso bloqueado por intentos fallidos. Intente en 5 minutos.', 429);
    // Ingreso directo con passkey: la passkey con huella/rostro/PIN ya son dos factores. Si falla, la persona vuelve al ingreso con código de verificación.
    if (!empty($in['pk_directo'])) {
        $L = ($u && $u['activo']) ? passkeys_de($u['id']) : [];
        if (!$L) { usleep(300000); err('Ese usuario no tiene una passkey registrada. Ingrese con un código de verificación.', 401); }
        if (!is_array($in['passkey'] ?? null)) {
            responder(['requiere_passkey' => true, 'opciones' => ['challenge' => wa_desafio($u['id'], 'ing'), 'rpId' => wa_host(), 'timeout' => 60000, 'userVerification' => 'required', 'allowCredentials' => array_map(fn($c) => ['type' => 'public-key', 'id' => $c['id']], $L)]]);
        }
        limite('2fa:' . $u['id'], 12, 15);
        try { wa_verificar($u['id'], $in['passkey'], $L, true); passkeys_guardar($u['id'], $L); }
        catch (Throwable $e) { fallo_ingreso($u); auditar('dos_pasos_fallido', 'passkey', $u['id']); err($e->getMessage(), 401); }
        q('UPDATE usuarios SET clave_hash=? WHERE id=?', ['', $u['id']]); // ya no usa clave
        sesion_unica($u); $perfil = doc_get('perfiles/' . $u['id']) ?: [];
        auditar('ingreso', $u['usuario'] . ' (passkey)', $u['id']); aviso_ingreso($u, $perfil);
        responder(info_sesion($u, crear_sesion($u)));
    }
    if (!paso_valido($in)) { fallo_ingreso($u); usleep(300000); err('Vuelva a escribir su usuario para continuar.', 401); }
    if (!$u || !$u['activo']) { fallo_ingreso($u); ingreso_senuelo('u:' . usr_norm($in['usuario'] ?? ''), $in); } // 1.6.79: igual que un usuario real
    sesion_unica($u);
    // Verificación en dos pasos: obligatoria para todos los usuarios con clave. Cada usuario tiene SU método (correo, SMS, WhatsApp,
    // Telegram, app de códigos o passkey / llave de seguridad), que elige en «Seguridad de mi cuenta».
    $nuevoDisp = null; $seg = (doc_get('config/general') ?: [])['seguridad'] ?? [];
    $perfil = doc_get('perfiles/' . $u['id']) ?: [];
    $correo = (string) ($perfil['correo'] ?? ''); $tel = (string) ($perfil['tel'] ?? '');
    $conf = json_decode((string) ajuste('2fa_disp:' . $u['id'], '[]'), true) ?: [];
    $disp = (string) ($in['dispositivo'] ?? '');
    $confiable = !$sinClave && $disp !== '' && in_array(hash('sha256', $disp), $conf, true) && empty($seg['dosPasosSiempre']);
    // 1.9.19: doble factor fuerte obligatorio para coordinadores: con el plazo de 7 días vencido y sin app ni passkey, no entra
    $fuerte = dos_fuerte_exigido($u) ? dos_fuerte_metodos($u) : null;
    // 1.9.19: con la exigencia, un equipo que se hizo «de confianza» con un código por correo o Telegram ya no se salta la app o passkey
    if ($fuerte && $confiable && !in_array(hash('sha256', $disp), json_decode((string) ajuste('2fa_dispF:' . $u['id'], '[]'), true) ?: [], true)) $confiable = false;
    if ($fuerte === [] && dos_fuerte_dias($u) < 0) { auditar('dos_pasos_fuerte_bloqueo', $u['usuario'], $u['id'], 'aviso'); err('Su empresa exige que los coordinadores entren con app de códigos o passkey, y venció el plazo para configurarla. Pida al coordinador principal que restablezca su verificación en Usuarios; tendrá 7 días más.', 403); }
    if (!$confiable) {
        require_once __DIR__ . '/../lib/mensajeria.php';
        $cod = preg_replace('/\D/', '', (string) ($in['codigo'] ?? '')); $pk = is_array($in['passkey'] ?? null) ? $in['passkey'] : null;
        limite('2fa:' . $u['id'], 12, 15);
        $M = dos_metodo($u, $perfil);
        // Varios métodos activos a la vez: el principal se usa primero y, si falla, la persona elige otro de los que ya tiene configurados
        $alt = dos_alternos($u, $perfil); $sol = (string) ($in['metodo'] ?? '');
        if ($fuerte) { $alt = array_values(array_intersect($alt, $fuerte)) ?: $fuerte; if (!in_array($M['metodo'], $fuerte, true)) $M = ['metodo' => $fuerte[0], 'envio' => []]; if ($sol !== '' && !in_array($sol, $fuerte, true)) $sol = ''; } // 1.9.19: solo app o passkey
        if ($sol !== '' && $sol !== $M['metodo'] && in_array($sol, $alt, true)) $M = in_array($sol, ['app', 'passkey'], true) ? ['metodo' => $sol, 'envio' => []] : ['metodo' => $sol, 'envio' => [$sol]];
        $m = $M['metodo']; $verificado = false; $otros = array_values(array_diff($alt, [$m]));
        if ($m === 'app') {
            if ($cod === '') responder(['requiere_codigo' => true, 'metodo' => 'app', 'correo' => 'su app de códigos', 'alternos' => $otros]);
            if (!totp_verificar(descifrar($u['totp']), $cod, $u['id'])) { auditar('dos_pasos_fallido', 'app', $u['id']); err('Código incorrecto o vencido. Use el código que muestra ahora su app (cambia cada 30 segundos).', 401); }
            $verificado = true;
        } elseif ($m === 'passkey') {
            $L = passkeys_de($u['id']);
            if (!$pk) {
                $op = ['challenge' => wa_desafio($u['id'], 'ing'), 'rpId' => wa_host(), 'timeout' => 60000, 'userVerification' => 'preferred', 'allowCredentials' => array_map(fn($c) => ['type' => 'public-key', 'id' => $c['id']], $L)];
                responder(['requiere_codigo' => true, 'metodo' => 'passkey', 'correo' => 'su passkey o llave de seguridad', 'opciones' => $op, 'alternos' => $otros]);
            }
            try { wa_verificar($u['id'], $pk, $L); passkeys_guardar($u['id'], $L); $verificado = true; }
            catch (Throwable $e) { auditar('dos_pasos_fallido', 'passkey', $u['id']); err($e->getMessage(), 401); }
        } elseif ($m !== '') {
            $envio = $M['envio']; $canal = $envio[0] ?? '';
            if ($cod === '') {
                envio_limite('u:' . $u['usuario']); // 1.6.79: máx. 3 códigos cada 15 min
                $c = (string) random_int(100000, 999999); $enviado = false;
                ajuste_guardar('2fa:' . $u['id'], json_encode(['h' => password_hash($c, PASSWORD_DEFAULT), 'e' => time() + 600, 'n' => 0]));
                foreach ($envio as $x) { if (dos_enviar($x, $c, $correo, $tel, $perfil)) $enviado = true; }
                if ($enviado) responder(['requiere_codigo' => true, 'metodo' => $canal, 'correo' => dest_generico($canal), 'alternos' => $otros]);
                auditar('dos_pasos_sin_envio', $u['usuario'], $u['id'], 'aviso');
                err('No se pudo enviar el código por ' . dos_nombre($canal) . '. Intente de nuevo o pida al coordinador que revise su método de verificación.', 503);
            }
            $g = json_decode((string) ajuste('2fa:' . $u['id'], ''), true);
            if (!$g || ($g['e'] ?? 0) < time() || ($g['n'] ?? 0) >= 5) err('El código venció. Vuelva a ingresar para recibir uno nuevo.', 401);
            if (!password_verify($cod, $g['h'])) { $g['n'] = ($g['n'] ?? 0) + 1; ajuste_guardar('2fa:' . $u['id'], json_encode($g)); auditar('dos_pasos_fallido', 'codigo', $u['id']); err('Código incorrecto. Revise el último código recibido.', 401); }
            ajuste_guardar('2fa:' . $u['id'], ''); $verificado = true;
        } else { if ($sinClave) err('No tiene un método de verificación disponible. Pida al coordinador que revise su correo y teléfono en Usuarios.', 401); auditar('dos_pasos_sin_metodo', $u['usuario'], $u['id'], 'aviso'); } // sin ningún contacto registrado: no se bloquea, queda en bitácora
        if ($sinClave && !$verificado) err('No se pudo verificar. Intente de nuevo.', 401);
        if ($verificado) { $nuevoDisp = bin2hex(random_bytes(16)); $conf[] = hash('sha256', $nuevoDisp); ajuste_guardar('2fa_disp:' . $u['id'], json_encode(array_slice($conf, -10)));
            if (in_array($m, ['app', 'passkey'], true)) { $cf = json_decode((string) ajuste('2fa_dispF:' . $u['id'], '[]'), true) ?: []; $cf[] = hash('sha256', $nuevoDisp); ajuste_guardar('2fa_dispF:' . $u['id'], json_encode(array_slice($cf, -10))); } } // 1.9.19: confianza ganada con app o passkey
    }
    if ($sinClave) q('UPDATE usuarios SET clave_hash=? WHERE id=?', ['', $u['id']]); // verificó con un método: se borra su clave
    auditar('ingreso', $u['usuario'], $u['id']);
    aviso_ingreso($u, $perfil);
    responder(info_sesion($u, crear_sesion($u)) + ($nuevoDisp ? ['dispositivo' => $nuevoDisp] : []));
}

case 'login_escolta': {
    // El custodio ingresa solo con su cédula, habilitada por el coordinador.
    solo_post(); if (!licencia_funcion('escoltas_app')) err('El panel de custodios no está incluido en el plan contratado.', 402); $ced = doc_norm(entrada()['cedula'] ?? '', entrada()['tipo'] ?? '');
    if (strlen($ced) < 5) err('Ingrese su número de documento.');
    limite('esc:' . ip_cliente(), 10, 15); limite('escc:' . $ced, 10, 15);
    $in = entrada();
    // 1.9.105: ingreso directo con passkey (huella, rostro o PIN del teléfono): no pide captcha ni código, como el de la sala
    $pkOkE = false;
    if (!empty($in['pk_directo'])) {
        $uE = q1("SELECT * FROM usuarios WHERE cedula=? AND rol='escolta'", [$ced]); $invE = doc_get('invitaciones/' . hash('sha256', 'esc:' . $ced));
        $L = ($uE && $invE && ($invE['rol'] ?? '') === 'escolta') ? passkeys_de($uE['id']) : [];
        if (!$L) { usleep(300000); err('Ese documento no tiene una passkey registrada. Ingrese con un código de verificación.', 401); }
        if (!is_array($in['passkey'] ?? null)) responder(['requiere_passkey' => true, 'opciones' => ['challenge' => wa_desafio($uE['id'], 'ing'), 'rpId' => wa_host(), 'timeout' => 60000, 'userVerification' => 'required', 'allowCredentials' => array_map(fn($c) => ['type' => 'public-key', 'id' => $c['id']], $L)]]);
        limite('2fa:' . $uE['id'], 12, 15);
        try { wa_verificar($uE['id'], $in['passkey'], $L, true); passkeys_guardar($uE['id'], $L); }
        catch (Throwable $e) { auditar('dos_pasos_fallido', 'passkey escolta ' . substr($ced, -3), $uE['id']); err($e->getMessage(), 401); }
        $pkOkE = true;
    }
    if (!$pkOkE && trim((string) ($in['codigo'] ?? '')) === '' && empty($in['metodo']) && !paso_valido($in)) exigir_recaptcha($in['captcha'] ?? '', 'escolta'); // 1.6.46: el captcha ya se resolvió en el ingreso único
    $h = hash('sha256', 'esc:' . $ced); $inv = doc_get('invitaciones/' . $h);
    if (!$inv || ($inv['rol'] ?? '') !== 'escolta') { auditar('escolta_rechazado', substr($ced, -3)); ingreso_senuelo('e:' . $ced, $in); } // 1.6.79: no revela si la cédula está registrada
    // Verificación de ingreso: código por WhatsApp, SMS o Telegram al teléfono registrado (los métodos los define la sala de control al registrar a la persona).
    require_once __DIR__ . '/../lib/mensajeria.php'; $nuevoDispE = null;
    $telE = (string) ($inv['tel'] ?? ''); $correoE = (string) ($inv['correo'] ?? ''); $perE = ['telegram' => (string) ($inv['telegram'] ?? '')]; $disponE = dos_canales($correoE, $telE, $perE);
    $candE = array_values(array_intersect(['correo', 'telegram', 'whatsapp', 'sms'], (array) ($inv['verif'] ?? []))) ?: ['correo', 'telegram', 'whatsapp', 'sms'];
    $canE = array_values(array_filter($candE, fn($c) => in_array($c, $disponE, true)));
    $kE = '2fae:' . substr(hash('sha256', $ced), 0, 40); $kDE = '2fae_d:' . substr(hash('sha256', $ced), 0, 36);
    if ($pkOkE) { /* 1.9.105: la passkey ya verificó a la persona */ }
    elseif ($canE) {
        $confE = json_decode((string) ajuste($kDE, '[]'), true) ?: []; $dispE = (string) ($in['dispositivo'] ?? '');
        $confiaE = false; // 1.6.66: custodios y choferes confirman el código en cada ingreso (antes el equipo quedaba como confiable y entraban sin código)
        if (!$confiaE) {
            limite('2fae:' . $ced, 12, 15);
            $mE = in_array((string) ($in['metodo'] ?? ''), $canE, true) ? (string) $in['metodo'] : $canE[0]; $codE = preg_replace('/\D/', '', (string) ($in['codigo'] ?? ''));
            if ($codE === '') {
                envio_limite('e:' . $ced); // 1.6.79: máx. 3 códigos cada 15 min
                $c = (string) random_int(100000, 999999);
                ajuste_guardar($kE, json_encode(['h' => password_hash($c, PASSWORD_DEFAULT), 'e' => time() + 600, 'n' => 0]));
                if (!dos_enviar($mE, $c, $correoE, $telE, $perE)) { auditar('dos_pasos_sin_envio', 'escolta ' . substr($ced, -3), '', 'aviso'); err('No se pudo enviar el código por ' . dos_nombre($mE) . '. Intente con otro método o pida ayuda a la sala de control.', 503); }
                responder(['requiere_codigo' => true, 'metodo' => $mE, 'correo' => dest_generico($mE), 'alternos' => array_values(array_diff($canE, [$mE]))]);
            }
            $g = json_decode((string) ajuste($kE, ''), true);
            if (!$g || ($g['e'] ?? 0) < time() || ($g['n'] ?? 0) >= 5) err('El código venció. Vuelva a ingresar para recibir uno nuevo.', 401);
            if (!password_verify($codE, $g['h'])) { $g['n'] = ($g['n'] ?? 0) + 1; ajuste_guardar($kE, json_encode($g)); auditar('dos_pasos_fallido', 'escolta ' . substr($ced, -3)); err('Código incorrecto. Revise el último código recibido.', 401); }
            ajuste_guardar($kE, ''); $nuevoDispE = bin2hex(random_bytes(16)); $confE[] = hash('sha256', $nuevoDispE); ajuste_guardar($kDE, json_encode(array_slice($confE, -5)));
        }
    } else {
        // 1.6.37: la verificación en dos pasos es obligatoria; antes se entraba solo con el documento
        auditar('dos_pasos_sin_metodo', 'escolta ' . substr($ced, -3), '', 'aviso');
        err('No hay un medio para enviarle el código de verificación. Pida a la sala de control que registre su correo o active WhatsApp o Telegram.', 403);
    }
    $u = q1("SELECT * FROM usuarios WHERE cedula=? AND rol='escolta'", [$ced]);
    if ($u && !$u['activo']) q('UPDATE usuarios SET activo=1 WHERE id=?', [$u['id']]);
    db()->beginTransaction();
    if (!$u) {
        $id = nuevo_id(); q('INSERT INTO usuarios (id, rol, cedula, nombre, creado) VALUES (?,?,?,?,?)', [$id, 'escolta', $ced, $inv['nombre'] ?? 'Custodio', ahora_ms()]);
        $u = q1('SELECT * FROM usuarios WHERE id=?', [$id]);
    }
    $p = doc_get('perfiles/' . $u['id']) ?: [];
    doc_put('perfiles/' . $u['id'], array_merge($p, ['rol' => 'escolta', 'nombre' => $inv['nombre'] ?? '', 'documento' => $inv['documento'] ?? $ced, 'escoltaId' => $inv['escoltaId'] ?? '', 'invitado' => $h, 'tel' => $inv['tel'] ?? '', 'empresa' => $inv['empresa'] ?? '', 'chofer' => !empty($inv['chofer']), 'cargo' => !empty($inv['chofer']) ? 'Chofer' : 'Custodio', 'creado' => $p['creado'] ?? gmdate('c')]), 'servidor');
    if (($inv['usadoPor'] ?? '') !== $u['id']) { $inv['usadoPor'] = $u['id']; doc_put('invitaciones/' . $h, $inv, 'servidor'); }
    db()->commit();
    sesion_unica($u); auditar('ingreso_escolta', substr($ced, -3) . ($pkOkE ? ' (passkey)' : ''), $u['id']);
    responder(info_sesion($u, crear_sesion($u)) + ($nuevoDispE ? ['dispositivo' => $nuevoDispE] : []));
}

case 'activar': {
    // Paso 1: {codigo} devuelve nombre y usuario. Paso 2: {codigo, clave} activa y abre sesión.
    solo_post(); $in = entrada(); $c = code_norm($in['codigo'] ?? '');
    if (strlen($c) < 6) err('Ingrese el código completo.');
    limite('act:' . ip_cliente(), 15, 15);
    if (empty($in['sin_clave'])) exigir_recaptcha($in['captcha'] ?? '', 'activar');
    $h = hash('sha256', 'inv:' . $c); $inv = doc_get('invitaciones/' . $h);
    if (!$inv || ($inv['rol'] ?? '') === 'escolta') { usleep(300000); err('Código no válido.', 401); }
    if (!empty($inv['usadoPor']) && empty($inv['reactivar'])) err('Este código ya fue utilizado.', 409);
    if (!empty($inv['expira']) && $inv['expira'] < ahora_ms()) { doc_put('invitaciones/' . $h, null, 'servidor'); err('El código venció. Solicite uno nuevo.', 410); }
    $usuario = usr_norm($inv['usuario'] ?? '');
    if (empty($in['sin_clave'])) responder(['nombre' => $inv['nombre'] ?? '', 'usuario' => $usuario, 'rol' => $inv['rol'] ?? 'operador']);
    // Sin clave: la cuenta se activa con el código de invitación; después ingresa con código (correo, SMS, Telegram, app) o passkey.
    $hashN = '';
    db()->beginTransaction();
    if (!empty($inv['reactivar'])) {
        $u = q1('SELECT * FROM usuarios WHERE id=?', [$inv['reactivar']]); if (!$u) err('Usuario no encontrado.', 404);
        q('UPDATE usuarios SET clave_hash=?, activo=1 WHERE id=?', [$hashN, $u['id']]);
        doc_put('invitaciones/' . $h, null, 'servidor');
    } else {
        if (!preg_match('/^[a-z0-9._-]{4,30}$/', $usuario)) err('La invitación no tiene un usuario válido. Solicite una nueva al coordinador.');
        if (q1('SELECT id FROM usuarios WHERE usuario=?', [$usuario])) err('Ese usuario ya existe. Solicite otro al coordinador.', 409);
        $id = nuevo_id(); $rol = ($inv['rol'] ?? '') === 'admin' ? 'admin' : 'operador';
        q('INSERT INTO usuarios (id, rol, usuario, clave_hash, nombre, creado) VALUES (?,?,?,?,?,?)', [$id, $rol, $usuario, $hashN, $inv['nombre'] ?? $usuario, ahora_ms()]);
        doc_put('perfiles/' . $id, ['rol' => $rol, 'usuario' => $usuario, 'nombre' => $inv['nombre'] ?? '', 'documento' => $inv['documento'] ?? '', 'empresa' => $inv['empresa'] ?? '', 'cargo' => $inv['cargo'] ?? '', 'tel' => $inv['tel'] ?? '', 'correo' => $inv['correo'] ?? '', 'invitado' => $h, 'creado' => gmdate('c')] + (($inv['rol'] ?? '') === 'visitante' ? ['empresas' => emp_lista($inv['empresas'] ?? [])] : []), 'servidor');
        $inv['usadoPor'] = $id; doc_put('invitaciones/' . $h, $inv, 'servidor');
        $u = q1('SELECT * FROM usuarios WHERE id=?', [$id]);
    }
    db()->commit();
    auditar('activacion', $u['usuario'], $u['id']);
    responder(info_sesion($u, crear_sesion($u)));
}

case 'logout': {
    // 1.9.69 (auditoría AUTH-05): cerrar sesión revoca la familia completa (tokens anteriores y posteriores de la rotación)
    $tok = token_actual(); if ($tok) sesion_revocar_familia(hash('sha256', $tok), 'logout');
    setcookie('rcc_tok', '', ['expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict', 'secure' => es_https()]);
    responder(['ok' => true]);
}

case 'licencia': { $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el coordinador puede ver la membresía.', 403); responder(licencia_publica()); }

case 'yo': { $u = usuario_actual(); responder(info_sesion($u, null)['usuario']); }

case 'pago_online': {
    // 1.6.98: el coordinador paga la licencia con Mercado Pago: el panel de licencias crea el cobro y devuelve el enlace
    solo_post(); $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el coordinador puede pagar la membresía.', 403); limite('pago_on:' . ip_cliente(), 10, 60); $in = entrada();
    $url = (string) cfg('licencia_url'); if ($url === '') err('Esta instalación no está conectada a un panel de licencias.');
    $dest = preg_replace('#api\.php(\?.*)?$#', '', $url) . 'mp.php?a=crear'; $meses = (int) ($in['meses'] ?? 1);
    $body = json_encode(['clave' => (string) cfg('licencia_clave', ''), 'meses' => $meses, 'volver' => url_base() . '#membresia'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $r = null; $code = 0;
    if (function_exists('curl_init')) { $ch = curl_init($dest); curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 6]); $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); }
    $j = $r ? json_decode((string) $r, true) : null;
    if (!is_array($j) || empty($j['url'])) err((is_array($j) && !empty($j['error'])) ? (string) $j['error'] : 'No se pudo conectar con el proveedor. Intente de nuevo en unos minutos.', 502);
    if (!preg_match('#^https://([a-z0-9-]+\.)*mercadopago\.[a-z.]+/#i', (string) $j['url'])) err('El enlace de pago no es de Mercado Pago.', 502);
    auditar('pago_online', $meses . ' mes(es)', $u['id'] ?? null);
    responder(['url' => $j['url'], 'total' => $j['total'] ?? null, 'moneda' => $j['moneda'] ?? '', 'meses' => $j['meses'] ?? $meses]);
}
case 'pago_reportar': {
    // El coordinador avisa un pago al proveedor. Se guarda primero aquí (nunca falla por la red) y se envía al panel de licencias con reintentos
    solo_post(); $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el coordinador puede registrar un pago.', 403); limite('pago_rep:' . ip_cliente(), 10, 60); $in = entrada();
    $f = is_array($in['datos'] ?? null) ? $in['datos'] : [];
    $f = ['monto' => mb_substr(trim((string) ($f['monto'] ?? '')), 0, 40), 'ref' => mb_substr(trim((string) ($f['ref'] ?? '')), 0, 80), 'metodo' => mb_substr(trim((string) ($f['metodo'] ?? '')), 0, 60), 'fecha' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($f['fecha'] ?? '')) ? $f['fecha'] : date('Y-m-d'), 'meses' => max(1, min(24, (int) ($f['meses'] ?? 1))), 'nota' => mb_substr(trim((string) ($f['nota'] ?? '')), 0, 500)];
    if ($f['monto'] === '' || $f['ref'] === '') err('Escriba el monto y la referencia del pago.');
    require_once __DIR__ . '/../lib/licencia.php';
    $cola = pagos_cola(); foreach ($cola as $c0) if (($c0['f']['ref'] ?? '') === $f['ref'] && ($c0['f']['monto'] ?? '') === $f['monto']) responder(['ok' => true, 'via' => 'cola']); // ya enviado
    if (count($cola) >= 10) err('Hay varios avisos de pago sin entregar al proveedor. Intente de nuevo en unos minutos.', 429);
    $cola[] = ['id' => bin2hex(random_bytes(5)), 't' => time(), 'f' => $f, 'n' => 0]; pagos_cola_guardar($cola);
    auditar('pago_reportado', mb_substr($f['ref'], 0, 60), $u['id'] ?? null);
    try { pagos_reenviar(true); } catch (Throwable $x) {} // primer intento ahora (máx. ~8 s); si falla queda en cola y se reintenta solo
    $falta = false; foreach (pagos_cola() as $c1) if (($c1['f']['ref'] ?? '') === $f['ref']) $falta = true;
    responder(['ok' => true, 'via' => $falta ? 'cola' : 'panel']);
}
case 'contacto': {
    // Formulario de contacto con el proveedor del sistema (abierto: también lo usan personas sin cuenta desde la pantalla de ingreso)
    solo_post(); limite('contacto:' . ip_cliente(), 5, 60); $in = entrada();
    if (!empty($in['web'])) responder(['ok' => true]); // campo trampa para robots
    $f = is_array($in['datos'] ?? null) ? $in['datos'] : [];
    if (trim((string) ($f['nombre'] ?? '')) === '' || trim((string) ($f['mensaje'] ?? '')) === '' || !filter_var($f['correo'] ?? '', FILTER_VALIDATE_EMAIL)) err('Complete nombre, correo válido y mensaje.');
    $u = usuario_actual(false); if ($u) $f['usuario'] = ($u['nombre'] ?? '') . ' (' . ($u['rol'] ?? '') . ')';
    $ok = false; $url = (string) cfg('licencia_url');
    if ($url) {
        $dest = preg_replace('#api\.php(\?.*)?$#', '', $url) . 'contacto.php';
        $body = json_encode(['clave' => (string) cfg('licencia_clave', ''), 'dominio' => $_SERVER['HTTP_HOST'] ?? '', 'version' => RCC_VERSION, 'datos' => $f], JSON_UNESCAPED_UNICODE);
        if (function_exists('curl_init')) { $ch = curl_init($dest); curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20]); $r = curl_exec($ch); $ok = curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200; if (PHP_VERSION_ID < 80000) curl_close($ch); /* 1.8.6: obsoleta en PHP 8.5, sin efecto desde PHP 8 */ }
        else { $r = @file_get_contents($dest, false, stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/json\r\n", 'content' => $body, 'timeout' => 20]])); $ok = $r && strpos($r, '"ok":true') !== false; }
    }
    if (!$ok) { // respaldo: correo directo al proveedor con la cuenta de salida de esta instalación
        require_once __DIR__ . '/../lib/correo.php'; $e = licencia_estado(); $para = filter_var($e['proveedor']['correo'] ?? '', FILTER_VALIDATE_EMAIL) ?: 'erickbaezve@gmail.com';
        $txt = "Solicitud de contacto desde " . ($_SERVER['HTTP_HOST'] ?? '') . "\n\n"; foreach ($f as $k => $v) if (is_scalar($v) && $v !== '') $txt .= ucfirst($k) . ': ' . mb_substr((string) $v, 0, 3000) . "\n";
        // 1.9.79: con el diseño de los correos del sistema (datos en tarjetas y el mensaje aparte)
        $filas = []; foreach ($f as $k => $v) if (is_scalar($v) && $v !== '' && $k !== 'mensaje') $filas[] = [ucfirst((string) $k), mb_substr((string) $v, 0, 300)];
        $msj = trim((string) ($f['mensaje'] ?? '')); $cue = '<p style="margin:0 0 6px">Llegó una solicitud de contacto desde <b>' . htmlspecialchars((string) ($_SERVER['HTTP_HOST'] ?? '')) . '</b>.</p>';
        $desp = $msj !== '' ? '<div style="margin-top:14px;background-color:#f3f5f8;border-radius:10px;padding:12px 14px"><div style="font-size:11px;letter-spacing:.5px;color:#5b6876;text-transform:uppercase">Mensaje</div><div style="font-size:15px;color:#16202b;padding-top:4px;white-space:pre-wrap">' . htmlspecialchars(mb_substr($msj, 0, 3000)) . '</div></div>' : '';
        try { enviar_correo($para, 'Contacto: ' . mb_substr((string) ($f['motivo'] ?? 'Solicitud'), 0, 60) . ' · ' . mb_substr((string) ($f['empresa'] ?? $f['nombre']), 0, 80), $txt, correo_plantilla('Nueva solicitud de contacto', $cue, 'info', $filas, null, $desp, 'CONTACTO')); $ok = true; } catch (Throwable $x) {}
    }
    auditar('contacto', mb_substr((string) ($f['correo'] ?? ''), 0, 80), $u['id'] ?? null);
    if (!$ok) err('No se pudo enviar ahora. Escríbanos por WhatsApp o al correo de contacto.', 502);
    responder(['ok' => true]);
}

case 'restablecer': {
    // El coordinador genera un código de un solo uso para que el usuario defina una clave nueva.
    solo_post(); $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el coordinador.', 403);
    $obj = q1('SELECT * FROM usuarios WHERE id=?', [entrada()['uid'] ?? '']); if (!$obj) err('Usuario no encontrado.', 404);
    if ($obj['rol'] === 'escolta') err('El custodio ingresa con su documento; no tiene clave.');
    $A = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; $c = ''; for ($i = 0; $i < 8; $i++) $c .= $A[random_int(0, 31)];
    $code = substr($c, 0, 4) . '-' . substr($c, 4);
    db()->beginTransaction();
    q('UPDATE usuarios SET clave_hash=NULL WHERE id=?', [$obj['id']]); sesion_revocar_usuario($obj['id'], 'usuario');
    doc_put('invitaciones/' . hash('sha256', 'inv:' . code_norm($code)), ['rol' => $obj['rol'], 'reactivar' => $obj['id'], 'usuario' => $obj['usuario'], 'nombre' => $obj['nombre'], 'fin' => substr($c, -2), 'creado' => gmdate('c'), 'expira' => ahora_ms() + 72 * 3600000, 'por' => $u['id']], $u['id']);
    db()->commit();
    auditar('restablecer_clave', $obj['usuario'], $u['id']);
    responder(['codigo' => $code, 'usuario' => $obj['usuario'], 'nombre' => $obj['nombre']]);
}

case 'espera': { // tiempo real: aguarda (hasta ~15 s) a que haya cambios nuevos y avisa al instante
    solo_post(); $u = usuario_actual(); $in = entrada(); $cur = (int)($in['cursor'] ?? 0);
    // 1.9.46: el tiempo real se puede apagar para todos o solo para custodios, choferes y visitantes (sincronizan cada 20 s):
    // cada pantalla en «espera» ocupa un proceso de PHP hasta 15 s. Apagado, se responde al instante (antes dormía 8 s ocupando el proceso).
    if (ajuste('tiempo_real', '1') === '0' || (in_array($u['rol'], ['escolta', 'visitante'], true) && ajuste('tiempo_real_campo', '1') === '0')) responder(['cambio' => false, 'off' => true]);
    if (function_exists('session_write_close')) @session_write_close();
    @set_time_limit(30); $fin = microtime(true) + 15; $cambio = false;
    while (microtime(true) < $fin) {
        $m = rev_max_cache(); // 1.9.46: una consulta por segundo para todo el servidor, no una por pantalla
        if ($m > $cur) { $cambio = true; break; }
        if (connection_aborted()) break;
        usleep(700000);
    }
    responder(['cambio' => $cambio]);
}
case 'sync': {
    solo_post(); $u = usuario_actual();
    // 1.6.57: sin webhook, el bot de Telegram lee los mensajes nuevos mientras alguien usa el sistema (como máximo cada 20 s, después de responder)
    if (cfg('telegram_token') && (int) ajuste('bot_tg_lect', 0) < time() - 20) { $bc = json_decode((string) ajuste('bot_cfg', ''), true); if (!empty($bc['tg'])) { ajuste_guardar('bot_tg_lect', (string) time()); register_shutdown_function(function () { try { require_once __DIR__ . '/../lib/telegram.php'; tg_actualizar(); } catch (Throwable $e) {} }); } } require_once __DIR__ . '/../lib/limpieza.php'; chats_purgar_auto(); if (gmdate('Ymd', (int) ajuste('respaldo_ultimo', 0) - 5 * 3600) !== gmdate('Ymd', time() - 5 * 3600)) { require_once __DIR__ . '/../lib/respaldo.php';
        // El respaldo diario y la limpieza NUNCA frenan la respuesta: se hacen después de enviarla (o, sin esa opción, sin enviar el correo)
        register_shutdown_function(function () { ignore_user_abort(true); @set_time_limit(180); $fin = function_exists('fastcgi_finish_request'); if ($fin) @fastcgi_finish_request(); try { respaldo_auto($fin); require_once __DIR__ . '/../lib/limpieza.php'; limpieza_auto(); require_once __DIR__ . '/../lib/monitor.php'; monitor_revisar(); gps_purgar_auto(); } catch (Throwable $e) { error_log('[rcc] diario: ' . $e->getMessage()); } }); } $in = entrada(); $ctx = ctx_usuario($u);
    $raw = json_decode(file_get_contents('php://input'), false); // objetos: conserva {} vacíos
    $resultados = []; $eventos = []; $avisosTg = []; $alertasTg = []; $revTg = []; $opsCorreo = [];
    foreach (array_slice((array)($raw->ops ?? []), 0, 500) as $op) {
        $id = substr((string)($op->id ?? ''), 0, 64); $k = $op->k ?? ''; $path = $op->path ?? '';
        if (!$id) continue;
        if (q1('SELECT op_id FROM ops WHERE op_id=?', [$id])) { $resultados[] = ['id' => $id, 'ok' => true, 'dup' => true]; continue; }
        if ($k === 'correo') {
            if (!licencia_funcion('correo')) { $resultados[] = ['id' => $id, 'ok' => false, 'error' => 'el envío de correos no está incluido en su plan']; continue; }
            if ($u['rol'] === 'escolta') { $resultados[] = ['id' => $id, 'ok' => false, 'error' => 'sin permiso']; continue; }
            $n = (int) q1('SELECT COUNT(*) n FROM correos WHERE autor=? AND creado>?', [$u['id'], ahora_ms() - 3600000])['n'];
            if ($n >= (int) cfg('correos_por_hora', 300)) { $resultados[] = ['id' => $id, 'ok' => false, 'error' => 'límite de correos por hora alcanzado']; continue; }
            // 1.9.19: primero se reserva la operación (clave única) y solo quien la gana encola el correo. Antes se encolaba y después se
            // registraba: con 8 envíos simultáneos del mismo correo a veces quedaban 2 en la cola.
            try { q('INSERT INTO ops (op_id, usuario_id, t, resultado) VALUES (?,?,?,?)', [$id, $u['id'], ahora_ms(), 'ok']); }
            catch (PDOException $e2) { $resultados[] = ['id' => $id, 'ok' => true, 'dup' => true]; continue; }
            /* 1.9.58: un solo modelo de correo. La app manda los datos del reporte («plantilla») y el servidor arma el correo
               con correo_reporte.php, el mismo que usa la sala por Telegram. */
            $cdata = (array)a_arr($op->data ?? []);
            if (is_array($cdata['plantilla'] ?? null)) {
                require_once __DIR__ . '/../lib/correo_reporte.php';
                $pl = $cdata['plantilla']; $psid = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($pl['sid'] ?? '')); $psv = $psid !== '' ? doc_get('servicios/' . $psid) : null;
                if (!$psv || !is_array($pl['rep'] ?? null)) { $resultados[] = ['id' => $id, 'ok' => false, 'error' => 'servicio no encontrado']; continue; }
                $pim = null; if (is_array($pl['IM'] ?? null)) { $pim = ['tk' => preg_match('/^[a-f0-9]{8,64}$/', (string) ($pl['IM']['tk'] ?? '')) ? $pl['IM']['tk'] : ''];
                    foreach (['mapa', 'qr', 'firma', 'foto'] as $kk) { $vv = (string) ($pl['IM'][$kk] ?? ''); $pim[$kk] = preg_match('#^https?://[^\s"<>]+/api/index\.php\?r=pub_img&t=[a-f0-9]{8,64}&id=[a-f0-9]{32}$#', $vv) ? $vv : ''; } }
                $arm = crep_armar($psid, $psv, (array) $pl['rep'], ['reenvio' => mb_substr(trim((string) ($pl['reenvio'] ?? '')), 0, 80), 'IM' => $pim, 'att' => array_values(array_filter((array) ($cdata['attachments'] ?? []), 'is_array'))]);
                unset($cdata['plantilla']); $cdata = array_merge($cdata, ['subject' => $arm['subject'], 'body' => $arm['body'], 'htmlBody' => $arm['htmlBody'], 'attachments' => $arm['attachments'], 'tgAdjuntos' => $arm['tgAdjuntos'] ?? $arm['attachments'], 'clave' => $arm['clave'], 'cc' => $arm['cc']]);
            }
            try { $e = correo_encolar($id, $cdata, $u['id']); }
            catch (Throwable $e3) { try { q('DELETE FROM ops WHERE op_id=?', [$id]); } catch (Throwable $e4) {} error_log('[rcc] correo ' . $id . ': ' . $e3->getMessage()); $resultados[] = ['id' => $id, 'ok' => false, 'retry' => true, 'error' => 'servidor ocupado; se reintentará']; continue; } // se libera para que el reintento lo encole
            if ($e) q('UPDATE ops SET resultado=? WHERE op_id=?', ['error', $id]); else $opsCorreo[] = $id;
            $resultados[] = ['id' => $id, 'ok' => !$e, 'error' => $e]; continue;
        }
        if (strpos($path, 'chats/') === 0 && !licencia_funcion('chat')) { $resultados[] = ['id' => $id, 'ok' => false, 'error' => 'el chat no está incluido en su plan']; continue; }
        if (!path_valido($path) || !in_array($k, ['set', 'update', 'delete'], true)) { $resultados[] = ['id' => $id, 'ok' => false, 'error' => 'operación no válida']; continue; }
        if (isset($op->data) && strlen(json_encode($op->data)) > 2 * 1024 * 1024) { $resultados[] = ['id' => $id, 'ok' => false, 'error' => 'registro demasiado grande']; continue; }
        // 1.9.15: ante un bloqueo momentáneo de la base (muchas escrituras a la vez) se reintenta hasta 2 veces; si sigue, se responde
        // «reintentar» y el teléfono conserva el cambio en su cola. Antes se marcaba como rechazado para siempre y el reporte se perdía.
        for ($intento = 0; $intento < 3; $intento++) { $nEv = count($eventos);
        db()->beginTransaction();
        try {
            $old = doc_get_obj($path);
            if ($k === 'set') $new = is_object($op->data ?? null) ? $op->data : new stdClass();
            elseif ($k === 'update') $new = $old === null ? null : merge_update(json_decode(json_encode($old)), $op->data ?? []); // copia profunda: merge_update modifica el objeto recibido y $old debe conservar los valores previos (campos protegidos del perfil)
            else $new = null;
            if ($k === 'update' && $old === null) throw new DomainException('el registro ya no existe');
            // Aviso de conflicto: otra persona cambió el mismo campo después de que este dispositivo creó la operación (se aplica igual: gana el último)
            $conflicto = []; $mt = null; $confAud = null;
            if ($k === 'update' && $old !== null && isset($op->t) && is_numeric($op->t)) {
                $mt = q1('SELECT actualizado, autor FROM docs WHERE path=?', [$path]);
                if ($mt && (int) $mt['actualizado'] > (int) $op->t && (string) $mt['autor'] !== (string) $u['id'] && $mt['autor'] !== 'servidor') {
                    foreach ((array) ($op->data ?? []) as $fk => $fv) { $c0 = explode('.', (string) $fk)[0]; if (isset($old->$c0) && json_encode($old->$c0) !== json_encode($fv) && strpos((string) $fk, '.') === false) $conflicto[] = $c0; }
                }
            }
            // 1.6.74 (auditoría §4): sin sobrescritura silenciosa. Cada registro guarda en «_c» cuándo y quién cambió cada campo por última vez;
            // si otra persona cambió ESE MISMO campo después de que este equipo hizo su cambio, no se aplica y se devuelve la versión vigente.
            $c0 = explode('/', (string) $path)[0]; $vig = in_array($c0, ['servicios', 'catalogo', 'conductores', 'escoltas', 'camiones', 'config', 'invitaciones'], true) && substr_count((string) $path, '/') === 1;
            if ($vig && $new !== null && is_object($new)) unset($new->_c); // el «_c» lo lleva solo el servidor
            if ($vig && $old !== null && isset($op->t) && is_numeric($op->t)) {
                $C = isset($old->_c) ? (array) json_decode(json_encode($old->_c), true) : []; $tOp = (int) $op->t + 2000; $ch = [];
                $ajeno = function ($f) use ($C, $tOp, $u) { $x = $C[$f] ?? null; return is_array($x) && (int) ($x[0] ?? 0) > $tOp && (string) ($x[1] ?? '') !== (string) $u['id']; };
                if ($k === 'delete') { foreach (array_keys($C) as $f) if ($ajeno($f)) $ch[] = $f; }
                else { $NA = (array) json_decode(json_encode($new), true); $OA = (array) json_decode(json_encode($old), true); unset($OA['_c']);
                    $campos = $k === 'update' ? array_unique(array_map(fn($fk) => explode('.', (string) $fk)[0], array_keys((array) ($op->data ?? [])))) : array_unique(array_merge(array_keys($NA), array_keys($OA)));
                    foreach ($campos as $f) if ($ajeno($f) && json_encode($NA[$f] ?? null) !== json_encode($OA[$f] ?? null)) $ch[] = $f; }
                // Campos de resumen que actualizan los reportes: el dato viejo no se aplica, sin error (el reporte sí se guarda)
                $RES = ['ubicacion', 'coords', 'estado', 'ultimaNovedad', 'ultimoNivel', 'actualizado', 'ultimoRep', 'ultimoEnvio', 'gpsVivo', 'detenidoDesde', 'detenidoEn', 'entregadoEn', 'inicioRuta', 'panico', 'paradasEst']; // 1.9.72 (GPS-09): paradasEst lo escribe el GPS
                if ($ch && $k !== 'delete' && !array_diff($ch, $RES)) { foreach ($ch as $f) { if (property_exists($old, $f)) $new->$f = $old->$f; else unset($new->$f); } $ch = []; }
                if ($ch) { $confAud = [$k . ' ' . $path . ' (' . implode(', ', $ch) . ')', $u['id']];
                    throw new DomainException(str_replace('%', implode(', ', $ch), 'conflicto: otra persona cambió «%» mientras usted lo editaba. Se conservó la versión más reciente; revísela y vuelva a guardar')); }
            }
            if ($vig && $new !== null && is_object($new)) { // anota los campos que cambian en esta operación
                $C = $old !== null && isset($old->_c) ? (array) json_decode(json_encode($old->_c), true) : []; $NA = (array) json_decode(json_encode($new), true); $OA = $old !== null ? (array) json_decode(json_encode($old), true) : []; unset($OA['_c']); $ahora = ahora_ms();
                foreach (array_unique(array_merge(array_keys($NA), array_keys($OA))) as $f) if (json_encode($NA[$f] ?? null) !== json_encode($OA[$f] ?? null)) $C[$f] = [$ahora, (string) $u['id']];
                if ($C) $new->_c = (object) $C;
            }
            if (!puede_escribir($ctx, $path, a_arr($old), a_arr($new))) throw new DomainException('sin permiso');
            if ($k === 'delete' && strpos($path, 'invitaciones/') === 0 && ((a_arr($old)['rol'] ?? '') === 'admin') && $u['id'] !== primer_admin_id()) throw new DomainException('solo el primer coordinador puede quitar coordinadores');
            if (strpos($path, 'perfiles/') === 0) $new = proteger_perfil($ctx, $path, $old, $new);
            // 1.9.94: un chofer maneja un solo camión: no se le asigna un servicio si ya tiene otro sin entregar (el custodio sí puede llevar dos)
            if ($new !== null && preg_match('#^servicios/[A-Za-z0-9_-]+$#', $path) && ($chM = chofer_ocupado($path, a_arr($old), a_arr($new)))) throw new DomainException($chM);
            // 1.9.38: la cédula de un custodio no se repite entre custodios, ni la de un chofer entre choferes (sí puede ser custodio y chofer)
            if ($new !== null && preg_match('#^(escoltas|conductores)/([A-Za-z0-9_-]+)$#', $path, $mC)) {
                $cedC = preg_replace('/\D/', '', (string) (a_arr($new)['cedula'] ?? '')); $cedV = preg_replace('/\D/', '', (string) (a_arr($old)['cedula'] ?? ''));
                if (strlen($cedC) >= 5 && $cedC !== $cedV) foreach (q("SELECT path, data FROM docs WHERE coll=? AND eliminado=0 AND path<>?", [$mC[1], $path])->fetchAll() as $rC) {
                    $dC = json_decode((string) $rC['data'], true); if (is_array($dC) && preg_replace('/\D/', '', (string) ($dC['cedula'] ?? '')) === $cedC)
                        throw new DomainException(($mC[1] === 'escoltas' ? 'Ya existe un custodio con la cédula ' : 'Ya existe un chofer con la cédula ') . ($dC['cedula'] ?? $cedC) . ': ' . ($dC['nombre'] ?? '') . '.');
                }
            }
            // 1.9.18: con documentos vencidos (del custodio, del chofer o del camión) el servicio no puede iniciar la ruta
            if ($old === null && $new !== null && preg_match('#^servicios/([A-Za-z0-9_-]+)/reportes/[A-Za-z0-9_-]+$#', $path, $mi) && ((a_arr($new)['novedadTipo'] ?? '') === 'Inicio de ruta')) {
                $sv = doc_get('servicios/' . $mi[1]); $idi = strtolower(substr((string) ($ctx['perfil']['idioma'] ?? ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? 'es')), 0, 2)); $idi = in_array($idi, ['en', 'pt'], true) ? $idi : 'es';
                $MSG = ['es' => ['No se puede iniciar el servicio: documentos vencidos — ', '. Actualice la ficha antes de salir.'], 'en' => ['The trip cannot start: expired documents — ', '. Update the record before leaving.'], 'pt' => ['O serviço não pode iniciar: documentos vencidos — ', '. Atualize o cadastro antes de sair.']][$idi];
                if ($sv && empty($sv['inicioRuta']) && ($ven = fichas_vencidas($sv, $idi))) throw new DomainException($MSG[0] . implode('; ', $ven) . $MSG[1]); // 1.9.19: en el idioma de quien envía
            }
            // 1.9.107: un reporte se revisa una sola vez: lo ya aprobado o no enviado no cambia de estado, y si otra persona tiene el turno, espera
            $rvSoltar = false;
            if ($old !== null && $new !== null && preg_match('#^propuestas/[A-Za-z0-9_-]+/items/[A-Za-z0-9_-]+$#', $path)) {
                $rO = (string) (a_arr($old)['rev'] ?? ''); $rN = (string) (a_arr($new)['rev'] ?? '');
                if ($rO !== $rN && in_array($rO, ['aprobado', 'rechazado'], true)) throw new DomainException('Ese reporte ya fue revisado' . (!empty(a_arr($old)['revisadoNombre']) ? ' por ' . a_arr($old)['revisadoNombre'] : '') . '.');
                if ($rO === 'pendiente' && in_array($rN, ['aprobado', 'rechazado'], true)) { require_once __DIR__ . '/../lib/tg_sala.php'; $tu = tgs_turno($path);
                    if ($tu && $tu[1] !== '' && $tu[1] !== $u['id'] && time() - $tu[0] <= 120) throw new DomainException('Ese reporte lo está revisando otra persona.'); $rvSoltar = true; }
            }
            // 1.9.107: llegada o salida de parada una sola vez: si ya quedó registrada o la envió otro y espera aprobación, se avisa que espere
            $parPend = null;
            if ($old === null && $new !== null && preg_match('#^propuestas/[A-Za-z0-9_-]+/items/[A-Za-z0-9_-]+$#', $path) && is_array(a_arr($new)['parada'] ?? null) && (int) (a_arr($new)['parada']['i'] ?? -1) >= 0) {
                require_once __DIR__ . '/../lib/tg_sala.php'; $nP = a_arr($new); $svP = doc_get('servicios/' . preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($nP['servicioId'] ?? '')));
                $acc = ($nP['parada']['a'] ?? '') === 'salio' ? 'la salida (reanudar marcha)' : 'la llegada';
                if ($svP && ($q = parada_ya_hecha($svP, $nP['parada']))) throw new DomainException('Ya se registró ' . $acc . ' de esa parada (' . $q . '). No hace falta enviarlo otra vez.');
                if ($svP && ($q = parada_pend_otro($svP, $nP['parada'], $path))) throw new DomainException('Ya hay un reporte de ' . $acc . ' de esa parada esperando aprobación (lo envió ' . $q . '). Espere a que la sala lo apruebe.');
                if ($svP) $parPend = [preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($nP['servicioId'] ?? '')), ['i' => (int) $nP['parada']['i'], 'a' => (string) $nP['parada']['a'], 'por' => (string) ($nP['porNombre'] ?? ''), 't' => (string) ($nP['t'] ?? ''), 'path' => $path]];
            }
            // 1.9.107: reporte o propuesta nueva con la ubicación en coordenadas: se le pone el nombre del lugar (desde la web o la app sin red)
            if ($old === null && $new !== null && preg_match('#^(servicios/[A-Za-z0-9_-]+/reportes|propuestas/[A-Za-z0-9_-]+/items)/[A-Za-z0-9_-]+$#', $path)) { require_once __DIR__ . '/../lib/lugar.php';
                $nA = a_arr($new); if (lugar_es_generico($nA['ubicacion'] ?? '')) { $nC = lugar_corregir($nA); if (($nC['ubicacion'] ?? '') !== ($nA['ubicacion'] ?? '')) { $new->ubicacion = $nC['ubicacion']; if (!empty($nC['coords']) && empty($new->coords)) $new->coords = $nC['coords']; } } }
            if (!($k === 'delete' && $old === null)) doc_put($path, $new, $u['id']);
            if ($rvSoltar) { tgs_soltar($path); parada_pend_limpiar($path, a_arr($new)); }
            if ($parPend) { $svQ = doc_get('servicios/' . $parPend[0]); if ($svQ) { $svQ['paradaPend'] = $parPend[1]; doc_put('servicios/' . $parPend[0], $svQ, 'servidor'); } }
            // 1.9.107: «En el punto de salida» que manda el custodio o el chofer queda en el servicio, para que el otro (y la sala) vean lo mismo:
            // el botón principal es igual para todos los del servicio («Iniciar ruta»), no solo para quien mandó el reporte
            if ($old === null && $new !== null && preg_match('#^propuestas/[A-Za-z0-9_-]+/items/[A-Za-z0-9_-]+$#', $path) && (a_arr($new)['novedadTipo'] ?? '') === 'En el punto de salida, esperando la carga') {
                $sidS = preg_replace('/[^A-Za-z0-9_-]/', '', (string) (a_arr($new)['servicioId'] ?? '')); $svS = $sidS !== '' ? doc_get('servicios/' . $sidS) : null;
                if ($svS && empty($svS['inicioRuta']) && empty($svS['enSalida'])) { $svS['enSalida'] = ['t' => (string) (a_arr($new)['t'] ?? gmdate('c')), 'por' => (string) (a_arr($new)['porNombre'] ?? ''), 'uid' => (string) $u['id']]; doc_put('servicios/' . $sidS, $svS, 'servidor'); }
            }
            // 1.9.28: al eliminar la ficha de un custodio o chofer también se eliminan su usuario, su acceso y su invitación (mismo id interno)
            if ($k === 'delete' && $old !== null && in_array($u['rol'], ['admin', 'operador'], true) && preg_match('#^(escoltas|conductores)/[A-Za-z0-9_-]+$#', $path)) purgar_persona($path, $u['id']);
            if ($old !== null && $new !== null && preg_match('#^propuestas/[A-Za-z0-9_-]+/items/[A-Za-z0-9_-]+$#', $path) && ((a_arr($old)['rev'] ?? '') === 'pendiente') && in_array(a_arr($new)['rev'] ?? '', ['aprobado', 'rechazado'], true)) $revTg[] = $path; // 1.9.35
            if ($old === null && $new !== null && preg_match('#^servicios/([A-Za-z0-9_-]+)/reportes/[A-Za-z0-9_-]+$#', $path, $mN) && ((a_arr($new)['estado'] ?? '') === 'novedad')) $alertasTg[] = [$mN[1], a_arr($new)]; // 1.9.30
            if ($old === null && $new !== null && preg_match('#^propuestas/[A-Za-z0-9_-]+/items/[A-Za-z0-9_-]+$#', $path) && ((a_arr($new)['rev'] ?? '') === 'pendiente')) $avisosTg[] = [$path, a_arr($new)]; // 1.9.29: aviso a la sala por Telegram
            if ($k !== 'delete' && $old !== null) fichas_propagar($path, $old, $new, $u['id']); // 1.9.18: el cambio de la ficha llega a todos sus servicios y al GPS
            // Avisos automáticos (SMS / WhatsApp) en la salida y en la entrega
            if ($old === null && $new !== null && preg_match('#^servicios/([A-Za-z0-9_-]+)/reportes/#', $path, $mm)) { $nn = a_arr($new); $ev = ($nn['estado'] ?? '') === 'entregado' ? 'entrega' : ((($nn['novedadTipo'] ?? '') === 'Inicio de ruta') ? 'inicio' : ''); if ($ev) $eventos[] = [$mm[1], $ev]; }
            // Quitar acceso: al borrar una invitación se desactiva su usuario
            if ($k === 'delete' && strpos($path, 'invitaciones/') === 0 && $u['rol'] === 'admin') {
                foreach (q("SELECT path, data FROM docs WHERE coll='perfiles' AND eliminado=0")->fetchAll() as $pr) {
                    $pd = json_decode($pr['data'], true);
                    if (($pd['invitado'] ?? '') === substr($path, 13)) { $pid = substr($pr['path'], 9); if ($pid !== $u['id']) { q('UPDATE usuarios SET activo=0 WHERE id=?', [$pid]); sesion_revocar_usuario($pid, 'usuario'); } }
                }
            }
            q('INSERT INTO ops (op_id, usuario_id, t, resultado) VALUES (?,?,?,?)', [$id, $u['id'], ahora_ms(), 'ok']);
            db()->commit();
            $resultados[] = ['id' => $id, 'ok' => true] + ($conflicto ? ['conflicto' => array_values(array_unique($conflicto))] : []);
            break;
        } catch (Throwable $e) {
            if (db()->inTransaction()) db()->rollBack();
            array_splice($eventos, $nEv); // los avisos (SMS / WhatsApp) del intento deshecho no salen
            // 1.9.15: el mismo cambio llegó dos veces a la vez (el teléfono reintenta con mala señal) y la otra petición ya lo guardó:
            // es un duplicado, no una falla. Antes se avisaba como error crítico a los coordinadores y la sincronización respondía con error.
            if (q1('SELECT op_id FROM ops WHERE op_id=?', [$id])) { $resultados[] = ['id' => $id, 'ok' => true, 'dup' => true]; continue 2; }
            if (sync_error_temporal($e)) {
                if ($intento < 2) { usleep(150000 * ($intento + 1)); continue; }
                error_log('[rcc] op ' . $path . ' (se reintentará): ' . $e->getMessage());
                $resultados[] = ['id' => $id, 'ok' => false, 'retry' => true, 'error' => 'servidor ocupado; se reintentará']; continue 2;
            }
            if (!empty($confAud)) auditar('conflicto_sync', $confAud[0], $confAud[1], 'aviso'); // fuera de la transacción deshecha
            if (!($e instanceof DomainException)) { error_log('[rcc] op ' . $path . ': ' . $e->getMessage()); auditar('error_sistema', 'sync ' . $k . ' ' . $path . ': ' . mb_substr($e->getMessage(), 0, 150), null, 'critico'); $e = new DomainException('error interno al guardar'); }
            try { q('INSERT INTO ops (op_id, usuario_id, t, resultado) VALUES (?,?,?,?)', [$id, $u['id'], ahora_ms(), 'rechazado']); } catch (PDOException $e2) { /* ya registrado por otra petición */ }
            $cur = doc_get_obj($path);
            $resultados[] = ['id' => $id, 'ok' => false, 'error' => $e->getMessage(), 'doc' => ['p' => $path, 'd' => puede_leer($ctx, $path, a_arr($cur)) ? $cur : null]];
            break;
        }
        }
    }
    if ($u['rol'] === 'admin' && (string) ajuste('av_crit_pend', '') !== '') { try { aviso_critico_pendiente(); } catch (Throwable $e) {} } // 1.9.79: aviso de actualización con el código nuevo
    // 1.9.90: los correos de esta sincronización salen primero; Telegram se envía después de responder al teléfono
    $correos = $u['rol'] !== 'escolta' ? correo_procesar_cola(min(10, max(3, count($opsCorreo))), true, $opsCorreo) : [];
    if (!empty($revTg)) { try { require_once __DIR__ . '/../lib/tg_mas.php'; foreach (array_unique($revTg) as $rp) { $dv = doc_get($rp); if ($dv && in_array($dv['rev'] ?? '', ['aprobado', 'rechazado'], true)) tgm_avisar_revision($dv); } } catch (Throwable $e) { error_log('[rcc] tg revision: ' . $e->getMessage()); } } // 1.9.35: el custodio o chofer recibe si se aprobó o no
    if (!empty($alertasTg)) { try { require_once __DIR__ . '/../lib/tg_sala.php'; foreach ($alertasTg as $al) { $sv = doc_get('servicios/' . $al[0]); if ($sv) tgs_alerta_novedad($al[0], $sv, $al[1]); } } catch (Throwable $e) { error_log('[rcc] tg sala: ' . $e->getMessage()); } } // 1.9.30
    if (!empty($avisosTg)) { try { require_once __DIR__ . '/../lib/tg_sala.php'; foreach ($avisosTg as $av) { $dv = doc_get($av[0]); if ($dv) tgs_avisar_pendiente($av[0], $dv); } } catch (Throwable $e) { error_log('[rcc] tg sala: ' . $e->getMessage()); } }
    try { require_once __DIR__ . '/../lib/mensajeria.php'; foreach ($eventos as $ev) msg_evento_servicio($ev[0], $ev[1]); msg_procesar(1); } catch (Throwable $e) { error_log('[rcc] mensajeria: ' . $e->getMessage()); }
    foreach ($resultados as &$rr) if (isset($correos[$rr['id']])) $rr['correo'] = $correos[$rr['id']];
    unset($rr);
    // Estado de los avisos por SMS / WhatsApp de los servicios tocados en esta sincronización (para el aviso pequeño del cliente)
    $canales = [];
    try { foreach ($eventos as $ev) foreach (q("SELECT canal, estado, COUNT(*) n FROM mensajes_cola WHERE clave LIKE ? GROUP BY canal, estado", [$ev[0] . ':%'])->fetchAll() as $cr) $canales[] = ['c' => $cr['canal'], 'e' => $cr['estado'], 'n' => (int) $cr['n']]; } catch (Throwable $e) {}

    // Descarga de cambios desde la última revisión conocida
    $ctx['esc_srv'] = null; $docs = []; $cursor = (int)($in['cursor'] ?? 0); $mas = false; $completo = false;
    if ($u['rol'] === 'escolta') {
        // El custodio recibe siempre su conjunto completo (es pequeño y cambia con las asignaciones)
        $actual = (int) q1('SELECT rev FROM contador WHERE id=1')['rev'];
        // Si nada cambió desde la última sincronización, no se reenvía nada (respuesta mínima cada 20 s)
        if ($cursor > 0 && $cursor >= $actual && !$resultados) { $cursor = $actual; }
        else {
            $completo = true; $cursor = $actual;
            // Solo sus servicios asignados y los reportes de esos servicios (no todo el archivo)
            $colls = ['config', 'catalogo', 'perfiles', 'invitaciones', 'servicios'];
            foreach (array_keys(servicios_de_escolta($ctx)) as $sid) $colls[] = 'servicios/' . $sid . '/reportes';
            // Su chat con la sala (índice y mensajes): sin esto el envío completo borraba los mensajes del celular
            $colls[] = 'chats';
            foreach (array_unique(array_filter([$u['id'], (string) ($ctx['perfil']['escoltaId'] ?? '')])) as $cid) $colls[] = 'chats/' . $cid . '/msgs';
            $marcas = implode(',', array_fill(0, count($colls), '?'));
            foreach (q("SELECT path, data FROM docs WHERE eliminado=0 AND (coll IN ($marcas) OR path LIKE ? OR path = ?)", array_merge($colls, ['propuestas/' . $u['id'] . '/%', 'fichacambios/' . $u['id']])) as $d) {
                $data = json_decode($d['data'], false);
                if (puede_leer($ctx, $d['path'], a_arr($data))) $docs[] = ['p' => $d['path'], 'd' => $data];
            }
            // 1.9.95: el logo del cliente viaja en sus servicios (solo el id de la foto; la ficha del cliente, con sus contactos, no)
            $logosCli = clientes_logos();
            foreach ($docs as &$dl) if (preg_match('#^servicios/[^/]+$#', $dl['p']) && is_object($dl['d'])) { $cl = emp_norm($dl['d']->cliente ?? ''); if ($cl !== '' && isset($logosCli[$cl])) $dl['d']->clienteLogo = $logosCli[$cl]; }
            unset($dl);
        }
    } else {
        $lim = 800;
        // 1.6.82: los reportes de más de 60 días no viajan en la sincronización (un equipo nuevo con un año de historial bajaba ~117 MB);
        // se traen del servidor al abrir ese servicio (r=reportes_servicio). Si se editan, su fecha cambia y vuelven a viajar.
        $rows = q("SELECT path, data, rev, eliminado FROM docs WHERE rev > ? AND NOT (coll LIKE 'servicios/%/reportes' AND actualizado < ?) ORDER BY rev LIMIT $lim", [$cursor, ahora_ms() - 60 * 86400000])->fetchAll();
        if ($u['rol'] === 'admin') {
            // El coordinador lee todo: el JSON guardado se envía tal cual, sin decodificar y volver a codificar
            $partes = [];
            foreach ($rows as $d) {
                $cursor = (int) $d['rev']; $pj = json_encode($d['path'], JSON_UNESCAPED_SLASHES);
                $partes[] = $d['eliminado'] || $d['data'] === null || $d['data'] === '' ? '{"p":' . $pj . ',"del":1}' : '{"p":' . $pj . ',"d":' . $d['data'] . '}';
            }
            $mas = count($rows) === $lim; http_response_code(200);
            salida_json('{"resultados":' . json_encode($resultados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ',"docs":[' . implode(',', $partes) . '],"cursor":' . $cursor . ',"mas":' . ($mas ? 'true' : 'false') . ',"completo":false,"hora":' . ahora_ms()
                . ',"usuario":' . json_encode(['id' => $u['id'], 'rol' => $u['rol'], 'nombre' => $u['nombre'], 'usuario' => $u['usuario']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '}');
        }
        foreach ($rows as $d) {
            $cursor = (int)$d['rev'];
            $data = $d['eliminado'] ? null : json_decode($d['data'], false);
            if (!puede_leer($ctx, $d['path'], a_arr($data))) continue;
            $docs[] = $d['eliminado'] ? ['p' => $d['path'], 'del' => 1] : ['p' => $d['path'], 'd' => $data];
        }
        $mas = count($rows) === $lim;
    }
    responder(['resultados' => $resultados, 'canales' => $canales, 'docs' => $docs, 'cursor' => $cursor, 'mas' => $mas, 'completo' => $completo, 'hora' => ahora_ms(),
               'usuario' => ['id' => $u['id'], 'rol' => $u['rol'], 'nombre' => $u['nombre'], 'usuario' => $u['usuario']]]);
}

case 'foto_subir': {
    solo_post(); $u = usuario_actual(); limite('fsub:' . $u['id'], 240, 10); // evita llenar el disco con subidas masivas
    $id = strtolower($_POST['id'] ?? ''); if (!preg_match('/^[a-f0-9]{32}$/', $id)) err('Identificador de foto no válido.');
    if (q1('SELECT id FROM fotos WHERE id=?', [$id])) responder(['id' => $id, 'ok' => true, 'dup' => true]);
    $f = $_FILES['archivo'] ?? null; if ($f && in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) err('La foto supera el límite de subida del hosting (' . ini_get('upload_max_filesize') . '). Suba upload_max_filesize y post_max_size a 16M en cPanel → Seleccionar versión de PHP → Opciones.');
    if (!$f || $f['error'] !== UPLOAD_ERR_OK) err('No se recibió la foto.');
    if ($f['size'] > 12 * 1024 * 1024) err('La foto supera 12 MB.');
    $bytes = file_get_contents($f['tmp_name']);
    // Imágenes (fotos, firmas) o notas de voz del chat. El tipo se detecta por el contenido, no por el nombre.
    $info = @getimagesizefromstring($bytes); $tipo = $info['mime'] ?? '';
    if ($tipo && !in_array($tipo, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) err('Formato de imagen no permitido.');
    if (!$tipo) {
        $h = substr($bytes, 0, 12);
        if (strncmp($h, "\x1A\x45\xDF\xA3", 4) === 0) $tipo = 'audio/webm';
        elseif (strncmp($h, 'OggS', 4) === 0) $tipo = 'audio/ogg';
        elseif (substr($h, 4, 4) === 'ftyp') $tipo = 'audio/mp4';
        elseif (strncmp($h, 'ID3', 3) === 0 || (ord($h[0]) === 0xFF && (ord($h[1]) & 0xE0) === 0xE0)) $tipo = 'audio/mpeg';
        elseif (strncmp($h, 'RIFF', 4) === 0 && substr($h, 8, 4) === 'WAVE') $tipo = 'audio/wav';
        if (!$tipo) err('El archivo no es una imagen ni una nota de voz.');
        if (strlen($bytes) > 6 * 1024 * 1024) err('La nota de voz es demasiado larga.');
        if (!licencia_funcion('chat')) err('El chat no está incluido en el plan contratado.', 402);
    } elseif (!licencia_funcion('fotos')) err('Las fotos no están incluidas en el plan contratado.', 402);
    // Compresión automática en el servidor (por si el equipo envía la foto sin comprimir: app vieja, API, iPhone antiguo)
    $carpPre = strtolower(trim((string) ($_POST['carpeta'] ?? '')));
    /* 1.9.87: los datos ocultos de la foto (EXIF/XMP: ubicación GPS del teléfono, modelo, fecha) se quitan siempre, también en fotos pequeñas */
    $meta = strpos($tipo, 'image/') === 0 && (strpos($bytes, 'Exif') !== false || strpos($bytes, 'http://ns.adobe.com/xap') !== false || strpos($bytes, 'eXIf') !== false || strpos($bytes, 'iTXt') !== false || strpos($bytes, 'tEXt') !== false);
    if (strpos($tipo, 'image/') === 0 && $tipo !== 'image/gif' && (strlen($bytes) > 100 * 1024 || $meta) && function_exists('imagecreatefromstring')) {
        require_once __DIR__ . '/../lib/lugar.php'; $Q = foto_calidad(); // 1.9.91: una sola tabla de calidad (también la usa el sello)
        $im = @imagecreatefromstring($bytes);
        if ($im) {
            /* 1.9.87: al quitar los datos ocultos se pierde la orientación: se aplica antes para que la foto no quede girada */
            if ($meta && $tipo === 'image/jpeg' && function_exists('exif_read_data')) { $ex = @exif_read_data('data://image/jpeg;base64,' . base64_encode($bytes)); $or = (int) ($ex['Orientation'] ?? 1);
                $rot = [3 => 180, 6 => -90, 8 => 90][$or] ?? 0; if ($rot) { $r2 = imagerotate($im, $rot, 0); if ($r2) { img_libera($im); $im = $r2; } } }
            $w = imagesx($im); $h = imagesy($im); $k = min(1, $Q[0] / max($w, $h));
            if ($k < 1) { $nw = (int) round($w * $k); $nh = (int) round($h * $k); $r = imagecreatetruecolor($nw, $nh); imagealphablending($r, false); imagesavealpha($r, true); imagecopyresampled($r, $im, 0, 0, 0, 0, $nw, $nh, $w, $h); img_libera($im); $im = $r; }
            $png = $tipo === 'image/png' && in_array($carpPre, ['logos', 'firmas'], true);
            if (!$png && $tipo !== 'image/jpeg') { $bg = imagecreatetruecolor(imagesx($im), imagesy($im)); imagefill($bg, 0, 0, imagecolorallocate($bg, 255, 255, 255)); imagecopy($bg, $im, 0, 0, 0, 0, imagesx($im), imagesy($im)); img_libera($im); $im = $bg; }
            ob_start(); if ($png) { imagesavealpha($im, true); imagepng($im, null, 9); $nt = 'image/png'; } else { imagejpeg($im, null, $Q[1]); $nt = 'image/jpeg'; } $nb = ob_get_clean(); img_libera($im);
            if ($nb !== '' && ($meta || strlen($nb) < strlen($bytes) * 0.95)) { $bytes = $nb; $tipo = $nt; }
        }
    }
    // 1.6.37: cada foto va a la carpeta de la sección donde se subió (custodios, choferes, camiones, reportes…)
    $carp = strtolower(trim((string) ($_POST['carpeta'] ?? '')));
    if (!in_array($carp, RCC_CARPETAS_FOTOS, true)) $carp = strpos($tipo, 'audio/') === 0 ? 'chat' : 'general';
    // 1.9.36: las fotos de reportes y de servicios llevan el sello (quién, usuario, servicio, lugar, hora, mini mapa), igual en la app, la web y Telegram
    if (in_array($carp, ['reportes', 'servicios'], true) && in_array($tipo, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        try { require_once __DIR__ . '/../lib/lugar.php'; $sb = foto_sello($bytes, foto_datos_subida($u, (string) ($_POST['sello'] ?? ''))); if ($sb !== $bytes) { $bytes = $sb; $tipo = 'image/jpeg'; } } catch (Throwable $e) { error_log('[rcc] sello: ' . $e->getMessage()); }
    }
    $clave = (strpos($tipo, 'audio/') === 0 ? 'audios/' : 'fotos/' . $carp . '/') . gmdate('Y/m') . '/' . $id;
    almacen_guardar($clave, $bytes, $tipo);
    q('INSERT INTO fotos (id, almacen, clave, tipo, bytes, autor, creado, carpeta) VALUES (?,?,?,?,?,?,?,?)', [$id, almacen_tipo(), $clave, $tipo, strlen($bytes), $u['id'], ahora_ms(), $carp]);
    responder(['id' => $id, 'ok' => true]);
}

case 'foto': {
    $u = usuario_actual();
    $f = q1('SELECT * FROM fotos WHERE id=?', [strtolower($_GET['id'] ?? '')]);
    // Permiso por foto: coordinadores y operadores ven todas; los demás solo las que subieron o las que aparecen en documentos que pueden leer
    if ($f && !in_array($u['rol'], ['admin', 'operador'], true) && ($f['autor'] ?? '') !== $u['id']) {
        $ctxF = ctx_usuario($u); $okF = false;
        foreach (q("SELECT path, data FROM docs WHERE eliminado=0 AND data LIKE ? LIMIT 40", ['%' . $f['id'] . '%'])->fetchAll() as $dF) {
            $dd = json_decode($dF['data'], true); if (is_array($dd) && puede_leer($ctxF, $dF['path'], $dd)) { $okF = true; break; }
        }
        if (!$okF) $okF = (bool) q1("SELECT 1 FROM ajustes WHERE valor LIKE ? LIMIT 1", ['%' . $f['id'] . '%']); // logos y marca
        if (!$okF && $u['rol'] === 'escolta') { $cliOk = array_search($f['id'], clientes_logos(), true); if ($cliOk !== false) foreach (array_keys(servicios_de_escolta($ctxF)) as $sidF) { $sF = doc_get('servicios/' . $sidF); if ($sF && emp_norm($sF['cliente'] ?? '') === $cliOk) { $okF = true; break; } } } // 1.9.95: logo del cliente de sus servicios
        if (!$okF && $u['rol'] === 'escolta') { require_once __DIR__ . '/../lib/ficha_cambio.php'; $fm = ficha_de_usuario($ctxF); $okF = $fm && in_array($f['id'], array_values(array_filter($fm[2], 'is_string')), true); } // 1.9.94: las fotos de su propia ficha
        if (!$okF) { http_response_code(404); header('Content-Type: text/plain'); echo 'no'; exit; }
    }
    $bytes = $f ? almacen_leer($f['almacen'], $f['clave']) : null;
    if ($bytes === null) { http_response_code(404); header('Content-Type: text/plain'); echo 'no'; exit; }
    header('Content-Type: ' . $f['tipo']); header('Cache-Control: private, max-age=31536000, immutable'); header('Accept-Ranges: bytes');
    // Rangos de bytes: el iPhone (Safari) los exige para reproducir las notas de voz
    $len = strlen($bytes);
    if (preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'] ?? '', $m) && ($m[1] !== '' || $m[2] !== '')) {
        $ini = $m[1] === '' ? max(0, $len - (int) $m[2]) : (int) $m[1]; $fin = ($m[1] !== '' && $m[2] !== '') ? min((int) $m[2], $len - 1) : $len - 1;
        if ($ini > $fin || $ini >= $len) { http_response_code(416); header("Content-Range: bytes */$len"); exit; }
        http_response_code(206); header("Content-Range: bytes $ini-$fin/$len"); header('Content-Length: ' . ($fin - $ini + 1)); echo substr($bytes, $ini, $fin - $ini + 1); exit;
    }
    header('Content-Length: ' . $len); echo $bytes; exit;
}

case 'telegram': {
    // Webhook opcional del bot (si no se configura, el servidor lee los mensajes al enviar)
    $sec = cfg('telegram_secreto');
    if (!$sec || !hash_equals($sec, $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '')) { require_once __DIR__ . '/../lib/telegram.php'; tg_wh_rechazo_anotar($sec ? 'clave' : 'sin_clave'); err('No autorizado', 403); } // 1.9.18: se anota para repararlo
    tg_esquema(); tg_registrar_update(entrada()); responder(['ok' => true]);
}

case 'telegram_prueba': {
    $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el coordinador.', 403);
    require_once __DIR__ . '/../lib/telegram.php'; require_once __DIR__ . '/../lib/docs.php';
    $in = entrada();
    if (!empty($in['quitar_webhook'])) { tg_api('deleteWebhook'); ajuste_guardar('tg_wh_off', '1'); auditar('bot_tg_webhook', 'off (usar sin webhook)', $u['id']); } // 1.9.18: antes se volvía a activar solo
    if (isset($in['token'])) {
        $t = trim((string) $in['token']);
        if ($t !== '' && !preg_match('/^\d{5,}:[A-Za-z0-9_-]{30,}$/', $t)) err('El token no tiene el formato de Telegram (números:letras).');
        $f = __DIR__ . '/../config.local.php';
        if (getenv('RCC_TELEGRAM_TOKEN')) err('El token está definido en una variable de entorno de su nube; cámbielo allí.');
        if (!is_file($f) || !is_writable($f)) err('No se puede escribir config.local.php. Dé permiso de escritura (644) al archivo.');
        if (!cfg_guardar(['telegram_token' => $t])) err('No se pudo guardar config.local.php.');
        auditar('telegram_config', 'token', $u['id'] ?? null);
        $pz = $t !== '' ? tg_personalizar(true) : null; // 1.9.0: el bot toma el nombre y los datos de la empresa
        responder(['ok' => true, 'mensaje' => 'Token guardado.' . ($pz && $pz['ok'] ? ' ' . $pz['mensaje'] : '') . ' Pulse «Probar conexión».', 'personalizado' => $pz]);
    }
    responder(tg_diagnostico(trim((string) ($in['destino'] ?? ''))));
}

case 'api_claves': {
    // Claves de la API pública y webhooks: solo el coordinador
    $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el coordinador.', 403);
    require_once __DIR__ . '/../lib/apiext.php'; solo_post(); api_claves_admin(entrada(), $u);
}

case 'captcha_cfg': {
    // Claves de reCAPTCHA (v2 casilla) editables desde el sistema; solo el coordinador. Se guardan en config.local.php, cifradas.
    $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el coordinador.', 403);
    $in = entrada(); $f = __DIR__ . '/../config.local.php';
    $sitio = trim((string) ($in['sitio'] ?? '')); $sec = trim((string) ($in['secreto'] ?? ''));
    if (array_key_exists('sitio', $in) || !empty($in['quitar'])) {
        if (getenv('RCC_RECAPTCHA_SITIO') || getenv('RCC_RECAPTCHA_SECRETO')) err('Las claves están definidas en variables de entorno de su nube; cámbielas allí.');
        if (!is_file($f) || !is_writable($f)) err('No se puede escribir config.local.php. Dé permiso de escritura (644) al archivo.');
        if (!empty($in['quitar'])) { cfg_guardar(['recaptcha_sitio' => '', 'recaptcha_secreto' => '']); auditar('captcha_config', 'quitado', $u['id'] ?? null); }
        else {
            if ($sitio !== '' && !preg_match('/^[A-Za-z0-9_-]{20,80}$/', $sitio)) err('La clave del sitio no parece válida.');
            if ($sec !== '' && !preg_match('/^[A-Za-z0-9_-]{20,80}$/', $sec)) err('La clave secreta no parece válida.');
            $c = ['recaptcha_sitio' => $sitio]; if ($sec !== '') $c['recaptcha_secreto'] = $sec;
            if (!cfg_guardar($c)) err('No se pudo guardar config.local.php.');
            auditar('captcha_config', 'claves', $u['id'] ?? null);
        }
        cfg_archivo(true);
    }
    $msg = '';
    if (!empty($in['probar'])) {
        if (!cfg('recaptcha_secreto')) err('Primero guarde la clave secreta.');
        try { $r = http_post('https://www.google.com/recaptcha/api/siteverify', http_build_query(['secret' => cfg('recaptcha_secreto'), 'response' => 'prueba']), ['Content-Type: application/x-www-form-urlencoded']); } catch (Throwable $e) { $r = [0, '']; }
        $j = json_decode((string) ($r[1] ?? ''), true); $e = (array) ($j['error-codes'] ?? []);
        if (in_array('invalid-input-secret', $e, true)) $msg = 'La clave secreta no es válida. Revísela en google.com/recaptcha/admin.';
        elseif (!$j) $msg = 'No se pudo contactar a Google desde este servidor.';
        else $msg = 'La clave secreta es válida. Compruebe el widget cerrando sesión y viendo la casilla en el ingreso.';
    }
    responder(['ok' => true, 'activo' => (bool) (cfg('recaptcha_sitio') && cfg('recaptcha_secreto')), 'sitio' => (string) cfg('recaptcha_sitio', ''), 'secreto' => (bool) cfg('recaptcha_secreto'), 'mensaje' => $msg]);
}

case 'usuario_crear': {
    solo_post(); $a = usuario_actual(); if ($a['rol'] !== 'admin') err('Solo el coordinador crea usuarios.', 403);
    $in = entrada(); $rol = in_array($in['rol'] ?? '', ['admin', 'operador', 'visitante'], true) ? $in['rol'] : 'operador';
    $usuario = usr_norm($in['usuario'] ?? ''); $nombre = trim((string) ($in['nombre'] ?? ''));
    if ($nombre === '') err('Ingrese el nombre.');
    if (!preg_match('/^[a-z0-9._-]{4,30}$/', $usuario)) err('Usuario no válido: 4 a 30 caracteres (letras, números, punto o guion).');
    if ($e = contacto_invalido($in)) err($e);
    if (q1('SELECT id FROM usuarios WHERE usuario=?', [$usuario])) err('Ese usuario ya existe.', 409);
    db()->beginTransaction();
    $id = nuevo_id();
    q('INSERT INTO usuarios (id, rol, usuario, clave_hash, nombre, creado) VALUES (?,?,?,?,?,?)', [$id, $rol, $usuario, '', $nombre, ahora_ms()]);
    $perf = ['rol' => $rol, 'usuario' => $usuario, 'nombre' => $nombre, 'creado' => gmdate('c'), 'por' => $a['id']];
    foreach (['documento', 'cargo', 'tel', 'correo', 'empresa', 'foto'] as $k) $perf[$k] = trim((string) ($in[$k] ?? ''));
    $perf['telegram'] = tg_norm($in['telegram'] ?? '');
    if ($rol === 'visitante') { if (!licencia_funcion('visitantes')) err('El panel de visitantes no está incluido en el plan contratado.', 402); $perf['empresas'] = emp_lista($in['empresas'] ?? []); }
    $perf['docTipo'] = preg_replace('/[^A-Z]/', '', strtoupper((string) ($in['docTipo'] ?? ''))) ?: 'V';
    $hh = fn($v) => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $v) ? $v : null;
    if ($rol === 'operador' && is_array($in['horario'] ?? null)) $perf['horario'] = ['ini' => $hh($in['horario']['ini'] ?? '') ?? '07:00', 'fin' => $hh($in['horario']['fin'] ?? '') ?? '19:00'];
    doc_put('perfiles/' . $id, $perf, $a['id']);
    db()->commit(); auditar('usuario_creado', $usuario, $a['id']);
    responder(['ok' => true, 'id' => $id]);
}
case 'reportes_servicio': {
    // 1.6.82: reportes de un servicio (los de más de 60 días no viajan en la sincronización). Respeta los permisos de lectura.
    $u = usuario_actual(); $in = entrada(); $sid = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($in['id'] ?? $_GET['id'] ?? '')); if ($sid === '') err('Falta el servicio.');
    $ctx = ctx_usuario($u); $sv = doc_get('servicios/' . $sid); if (!$sv || !puede_leer($ctx, 'servicios/' . $sid, (array) json_decode(json_encode($sv), true))) err('Sin acceso.', 403);
    $o = []; foreach (q('SELECT path, data FROM docs WHERE coll=? AND eliminado=0 LIMIT 2000', ['servicios/' . $sid . '/reportes']) as $d) { $x = json_decode($d['data'], false); if (puede_leer($ctx, $d['path'], a_arr($x))) $o[] = ['p' => $d['path'], 'd' => $x]; }
    responder(['docs' => $o]);
}
case 'contacto_cambiar': {
    // Cambiar correo, teléfono o Telegram propios: exige la clave (reciben los códigos de 2 pasos; una sesión robada no debe poder desviarlos)
    solo_post(); $u = usuario_actual(); if ($u['rol'] === 'escolta') err('No aplica al custodio.', 400);
    $in = entrada(); limite('contacto:' . $u['id'], 8, 15);
    confirmar_accion($u, $in, 'contacto');
    if ($e = contacto_invalido($in)) err($e);
    $pf = doc_get('perfiles/' . $u['id']) ?: [];
    $n = ['correo' => trim((string) $in['correo']), 'tel' => trim((string) $in['tel']), 'telegram' => tg_norm($in['telegram'] ?? '')];
    db()->beginTransaction(); doc_put('perfiles/' . $u['id'], array_merge($pf, $n), $u['id']); db()->commit();
    ajuste_guardar('2fa_cfg:' . $u['id'], ''); // un código de prueba pendiente ya no vale
    // 1.9.66 (auditoría AUTH-04): al cambiar un medio que recibe los códigos de 2 pasos se cierran las demás sesiones del usuario
    $tkA = token_actual(); sesion_revocar_usuario($u['id'], 'contacto', hash('sha256', (string) $tkA)); // 1.9.69: con marca de revocado
    auditar('contacto_cambiado', implode(',', array_keys(array_filter(['correo' => ($pf['correo'] ?? '') !== $n['correo'], 'tel' => ($pf['tel'] ?? '') !== $n['tel'], 'telegram' => ($pf['telegram'] ?? '') !== $n['telegram']]))), $u['id'], 'aviso');
    responder(['ok' => true]);
}
case 'usuario_editar': {
    // El coordinador corrige los datos de un operador, visitante, custodio o chofer (perfil, cuenta, registro de la base y acceso).
    solo_post(); $a = usuario_actual(); if ($a['rol'] !== 'admin') err('Solo el coordinador.', 403);
    $in = entrada(); $uid = (string) ($in['uid'] ?? ''); $iid = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($in['inv'] ?? ''));
    $pf = $uid !== '' ? doc_get('perfiles/' . $uid) : null; $iv = $iid !== '' ? doc_get('invitaciones/' . $iid) : null;
    if (!$pf && $iv && !empty($iv['usadoPor'])) { $uid = (string) $iv['usadoPor']; $pf = doc_get('perfiles/' . $uid); }
    if (!$pf && !$iv) err('No existe.', 404);
    $rol = (string) ($pf['rol'] ?? $iv['rol'] ?? ''); $esc = $rol === 'escolta';
    if ($rol === 'admin' && $a['id'] !== primer_admin_id() && $uid !== $a['id']) err('Solo el primer coordinador edita a otros coordinadores.', 403);
    $nombre = trim((string) ($in['nombre'] ?? '')); if ($nombre === '') err('Ingrese el nombre.');
    $docTipo = preg_replace('/[^A-Z]/', '', strtoupper((string) ($in['docTipo'] ?? ''))) ?: 'V';
    $doc = trim((string) ($in['documento'] ?? ''));
    if ($e = contacto_invalido($in, $esc)) err($e);
    if ($esc && strlen(doc_norm($doc, $docTipo)) < 5) err('El documento del custodio / chofer es obligatorio.');
    $cam = ['nombre' => $nombre, 'tel' => trim((string) ($in['tel'] ?? '')), 'correo' => trim((string) ($in['correo'] ?? '')), 'telegram' => tg_norm($in['telegram'] ?? ''), 'documento' => $doc, 'docTipo' => $docTipo, 'cargo' => trim((string) ($in['cargo'] ?? ($pf['cargo'] ?? ($iv['cargo'] ?? ''))))];
    if (array_key_exists('empresa', $in)) $cam['empresa'] = trim((string) $in['empresa']);
    if ($rol === 'visitante' && array_key_exists('empresas', $in)) $cam['empresas'] = emp_lista($in['empresas']);
    if (array_key_exists('foto', $in)) $cam['foto'] = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $in['foto']);
    $hh = fn($v) => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $v) ? $v : null;
    if ($rol === 'operador' && is_array($in['horario'] ?? null)) $cam['horario'] = ['ini' => $hh($in['horario']['ini'] ?? '') ?? '07:00', 'fin' => $hh($in['horario']['fin'] ?? '') ?? '19:00'];
    if ($rol === 'operador' && is_array($in['permisos'] ?? null)) { $PP = []; foreach (PERMISOS_OP as $pk) $PP[$pk] = ($in['permisos'][$pk] ?? true) !== false; $cam['permisos'] = $PP; } // 1.9.62
    $ced = $esc ? doc_norm($doc, $docTipo) : null;
    // Cambio de nombre de usuario (no aplica a custodio/chofer, que entran con su cédula)
    $nuevoU = null;
    if (!$esc && array_key_exists('usuario', $in)) {
        $nu = usr_norm($in['usuario'] ?? ''); $actual = (string) ($pf['usuario'] ?? ($iv['usuario'] ?? ''));
        if ($nu !== '' && $nu !== $actual) {
            if (!preg_match('/^[a-z0-9._-]{4,30}$/', $nu)) err('Usuario no válido: 4 a 30 caracteres (letras, números, punto o guion).');
            $ex = q1('SELECT id FROM usuarios WHERE usuario=?', [$nu]);
            if ($ex && $ex['id'] !== $uid) err('Ese usuario ya existe.', 409);
            foreach (q("SELECT path, data FROM docs WHERE coll='invitaciones' AND eliminado=0") as $oi) { $od = json_decode($oi['data'], true); if (($od['usuario'] ?? '') === $nu && basename($oi['path']) !== $iid) err('Ese usuario ya está reservado en otra invitación.', 409); }
            $nuevoU = $nu; $cam['usuario'] = $nu;
        }
    }
    db()->beginTransaction();
    if ($nuevoU !== null && $pf && $uid !== '') { q('UPDATE usuarios SET usuario=? WHERE id=?', [$nuevoU, $uid]); if ($uid !== $a['id']) sesion_revocar_usuario($uid, 'usuario'); }
    if ($pf) { doc_put('perfiles/' . $uid, array_merge($pf, $cam), $a['id']); q('UPDATE usuarios SET nombre=?' . ($esc ? ', cedula=?' : '') . ' WHERE id=?', $esc ? [$nombre, $ced, $uid] : [$nombre, $uid]); }
    if ($iv) { $ni = array_merge($iv, $cam); if ($esc) $ni['fin'] = substr($ced, -3); doc_put('invitaciones/' . $iid, $ni, $a['id']); }
    $eid = (string) ($pf['escoltaId'] ?? ($iv['escoltaId'] ?? ''));
    if ($esc && $eid !== '') {
        $ch = !empty($pf['chofer']) || !empty($iv['chofer']); $rp = ($ch ? 'conductores/' : 'escoltas/') . $eid; $rd = doc_get($rp);
        if ($rd) { $nd = array_merge($rd, ['nombre' => $nombre, 'cedula' => $doc, 'docTipo' => $docTipo, 'tel' => $cam['tel'], 'correo' => $cam['correo'], 'telegram' => $cam['telegram']]); doc_put($rp, $nd, $a['id']);
            fichas_propagar($rp, $rd, $nd, $a['id']); } // 1.9.28: el cambio hecho en Usuarios llega también a sus servicios y a su GPS
    }
    db()->commit(); auditar('usuario_editado', $uid !== '' ? $uid : $iid, $a['id']);
    responder(['ok' => true]);
}
case 'primer_admin': { $u = usuario_actual(); if (!in_array($u['rol'], ['admin', 'operador'], true)) err('Sin permiso.', 403); responder(['id' => primer_admin_id()]); } // 1.9.87: antes respondía a cualquier usuario con sesión
case 'usuario_desactivar': {
    solo_post(); $a = usuario_actual(); if ($a['rol'] !== 'admin') err('Solo el coordinador.', 403);
    $uid = (string) (entrada()['uid'] ?? ''); if ($uid === $a['id']) err('No puede quitarse el acceso a sí mismo.');
    $tx = q1('SELECT rol FROM usuarios WHERE id=?', [$uid]);
    if ($tx && $tx['rol'] === 'admin' && $a['id'] !== primer_admin_id()) err('Solo el primer coordinador puede quitar el acceso a otros coordinadores.', 403);
    q('UPDATE usuarios SET activo=0 WHERE id=?', [$uid]); sesion_revocar_usuario($uid, 'usuario');
    $p = doc_get('perfiles/' . $uid); if ($p) { $p['desactivado'] = gmdate('c'); doc_put('perfiles/' . $uid, $p, $a['id']); }
    auditar('usuario_desactivado', $uid, $a['id']); responder(['ok' => true]);
}
case 'usuario_eliminar': {
    // Elimina por completo a un operador, visitante o custodio (usuario, perfil, invitación y sesiones). Los coordinadores no se eliminan por aquí.
    solo_post(); $a = usuario_actual(); if ($a['rol'] !== 'admin') err('Solo el coordinador.', 403);
    $in = entrada(); $uid = (string) ($in['uid'] ?? ''); $iid = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($in['inv'] ?? ''));
    if ($uid === $a['id']) err('No puede eliminarse a sí mismo.');
    $t = $uid !== '' ? q1('SELECT id, rol FROM usuarios WHERE id=?', [$uid]) : null;
    if ($t && $t['rol'] === 'admin' && $a['id'] !== primer_admin_id()) err('Solo el primer coordinador puede eliminar a otros coordinadores.', 403);
    if ($t) {
        $p = doc_get('perfiles/' . $uid); if ($p && !empty($p['invitado']) && $iid === '') $iid = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $p['invitado']);
        purgar_persona('perfiles/' . $uid, $a['id']);
    }
    if ($iid !== '') { $iv = doc_get('invitaciones/' . $iid); if ($iv && ($iv['rol'] ?? '') === 'admin' && $a['id'] !== primer_admin_id()) err('Solo el primer coordinador puede eliminar a otros coordinadores.', 403); if ($iv) { if (!empty($iv['escoltaId']) && ($iv['rol'] ?? '') === 'escolta') purgar_persona((!empty($iv['chofer']) ? 'conductores/' : 'escoltas/') . $iv['escoltaId'], $a['id']); doc_put('invitaciones/' . $iid, null, $a['id']); } }
    auditar('usuario_eliminado', $uid !== '' ? $uid : $iid, $a['id'], 'aviso'); responder(['ok' => true]);
}
/* 1.9.94: el custodio o chofer pide cambios en su ficha; la sala (coordinador u operador con permiso de registros) los aprueba */
case 'ficha_mia': { solo_post(); $u = usuario_actual(); if ($u['rol'] !== 'escolta') err('Sin permiso.', 403); require_once __DIR__ . '/../lib/ficha_cambio.php';
    responder(ficha_mia(ctx_usuario($u))); }
case 'ficha_solicitar': { solo_post(); $u = usuario_actual(); if ($u['rol'] !== 'escolta') err('Sin permiso.', 403); require_once __DIR__ . '/../lib/ficha_cambio.php';
    try { $s = ficha_solicitar(ctx_usuario($u), entrada()); } catch (DomainException $e) { err($e->getMessage()); }
    responder(['ok' => true, 'solicitud' => $s]); }
case 'ficha_resolver': { solo_post(); $u = usuario_actual(); if (!in_array($u['rol'], ['admin', 'operador'], true)) err('Sin permiso.', 403);
    $ctx = ctx_usuario($u); if (!permiso_op($ctx, 'registros')) err('Sin permiso para cambiar registros.', 403); require_once __DIR__ . '/../lib/ficha_cambio.php';
    try { $s = ficha_resolver($ctx, entrada()); } catch (DomainException $e) { err($e->getMessage()); }
    responder(['ok' => true, 'solicitud' => $s]); }
case 'reporte_sala': { // 1.9.98 (app 1.5.0): reporte de la sala desde la app, directo al cliente
    solo_post(); $u = usuario_actual(); if (!in_array($u['rol'], ['admin', 'operador'], true)) err('Sin permiso.', 403); limite('rsala:' . $u['id'], 60, 15);
    require_once __DIR__ . '/../lib/propuesta.php';
    try { responder(reporte_sala(ctx_usuario($u) + ['nombre' => $u['nombre']], entrada())); } catch (DomainException $e) { err($e->getMessage()); } }
case 'servicio_cerrar': { // 1.9.101 (app 1.5.17): suspender o cancelar el servicio con el último reporte al cliente
    solo_post(); $u = usuario_actual(); if (!in_array($u['rol'], ['admin', 'operador'], true)) err('Sin permiso.', 403); limite('prop:' . $u['id'], 120, 15);
    require_once __DIR__ . '/../lib/propuesta.php';
    try { responder(servicio_cerrar(ctx_usuario($u) + ['nombre' => $u['nombre']], entrada())); } catch (DomainException $e) { err($e->getMessage()); } }
case 'propuesta_editar': { // 1.9.99 (app 1.5.8): corregir un reporte pendiente (custodio el suyo; sala cualquiera)
    solo_post(); $u = usuario_actual(); if (!in_array($u['rol'], ['admin', 'operador', 'escolta'], true)) err('Sin permiso.', 403); limite('prop:' . $u['id'], 120, 15);
    require_once __DIR__ . '/../lib/propuesta.php';
    try { responder(propuesta_editar(ctx_usuario($u) + ['nombre' => $u['nombre']], entrada())); } catch (DomainException $e) { err($e->getMessage()); } }
case 'propuesta_tomar': {
    /* 1.9.107: la web toma el turno antes de aprobar o «no enviar» un reporte; así no lo revisan dos personas (web, app o Telegram) */
    solo_post(); $u = usuario_actual(); if (!in_array($u['rol'], ['admin', 'operador'], true)) err('Sin permiso.', 403);
    $ctx = ctx_usuario($u); if (!permiso_op($ctx, 'aprobar')) err('No tiene permiso para aprobar reportes.', 403);
    $path = (string) (entrada()['path'] ?? ''); if (!preg_match('#^propuestas/[A-Za-z0-9_-]{1,80}/items/[A-Za-z0-9_-]{1,80}$#', $path)) err('Reporte no válido.');
    $d = doc_get($path); if (!$d) err('El reporte ya no existe.', 404);
    if (($d['rev'] ?? '') !== 'pendiente') err('Ese reporte ya fue revisado' . (!empty($d['revisadoNombre']) ? ' por ' . $d['revisadoNombre'] : '') . '.', 409);
    require_once __DIR__ . '/../lib/tg_sala.php';
    if (!tgs_reclamar($path, $u['id'], true)) err('Ese reporte lo está revisando otra persona. Intente en un momento.', 409);
    if (is_array($d['parada'] ?? null) && ($svT = doc_get('servicios/' . ($d['servicioId'] ?? ''))) && ($qT = parada_ya_hecha($svT, $d['parada']))) {
        tgs_soltar($path); tgs_rechazar($path, $d, ['uid' => $u['id'], 'nombre' => (string) ($u['nombre'] ?? '')], 'Ya lo había registrado ' . $qT . '.', 'web');
        err('Esa parada ya la había registrado ' . $qT . ': el reporte se cerró sin enviarlo otra vez.', 409); }
    responder(['ok' => true]);
}
case 'propuesta_resolver': { // 1.9.96 (app 1.4.0): la sala aprueba o no envía desde la app un reporte del custodio (mismo camino que Telegram)
    solo_post(); $u = usuario_actual(); if (!in_array($u['rol'], ['admin', 'operador'], true)) err('Sin permiso.', 403); limite('prop:' . $u['id'], 120, 15);
    require_once __DIR__ . '/../lib/propuesta.php';
    try { responder(propuesta_resolver(ctx_usuario($u) + ['nombre' => $u['nombre']], entrada())); } catch (DomainException $e) { err($e->getMessage()); } }
case 'escolta_habilitar': {
    solo_post(); $a = usuario_actual(); if (!in_array($a['rol'], ['admin', 'operador'], true)) err('Sin permiso.', 403);
    $in = entrada(); $ced = doc_norm($in['documento'] ?? '', $in['docTipo'] ?? '');
    if (strlen($ced) < 5) err('El custodio debe tener un documento válido registrado en la base de Custodios.');
    if (strlen(preg_replace('/\D/', '', (string) ($in['tel'] ?? ''))) < 7) err('El teléfono del custodio / chofer es obligatorio: complételo en su registro.');
    $h = hash('sha256', 'esc:' . $ced); $old = doc_get('invitaciones/' . $h) ?: [];
    $inv = array_merge($old, ['rol' => 'escolta', 'nombre' => trim((string) ($in['nombre'] ?? 'Custodio')), 'documento' => (string) ($in['documento'] ?? ''), 'escoltaId' => (string) ($in['escoltaId'] ?? ''), 'telegram' => trim((string) ($in['telegram'] ?? '')), 'tel' => (string) ($in['tel'] ?? ''), 'correo' => trim((string) ($in['correo'] ?? '')), 'verif' => array_values(array_intersect((array) ($in['verif'] ?? []), ['correo', 'telegram', 'whatsapp', 'sms'])), 'empresa' => (string) ($in['empresa'] ?? ''), 'cargo' => !empty($in['chofer']) ? 'Chofer' : 'Custodio', 'chofer' => !empty($in['chofer']), 'fin' => substr($ced, -3), 'creado' => $old['creado'] ?? gmdate('c'), 'por' => $a['id']]);
    db()->beginTransaction(); doc_put('invitaciones/' . $h, $inv, $a['id']);
    /* 1.9.28: un solo registro por persona (id interno): lo escrito al habilitar también queda en su ficha de Custodios o Choferes y en sus servicios */
    $eid = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($inv['escoltaId'] ?? ''));
    if ($eid !== '') foreach (['escoltas/', 'conductores/'] as $col) { $rd = doc_get($col . $eid); if (!$rd) continue;
        $nd = $rd; foreach (['nombre' => 'nombre', 'cedula' => 'documento', 'docTipo' => 'docTipo', 'tel' => 'tel', 'correo' => 'correo', 'telegram' => 'telegram'] as $kf => $ki) { $v = trim((string) ($inv[$ki] ?? '')); if ($v !== '') $nd[$kf] = $v; }
        if ($nd != $rd) { doc_put($col . $eid, $nd, $a['id']); fichas_propagar($col . $eid, $rd, $nd, $a['id']); } break; }
    db()->commit();
    // Si el custodio cambió de cédula se reemplaza su acceso anterior (no se duplica en Usuarios)
    if (!empty($inv['escoltaId'])) foreach (q("SELECT path, data FROM docs WHERE coll='invitaciones' AND eliminado=0 AND path<>?", ['invitaciones/' . $h])->fetchAll() as $o) {
        $od = json_decode($o['data'], true); if (($od['rol'] ?? '') !== 'escolta' || ($od['escoltaId'] ?? '') !== $inv['escoltaId']) continue;
        if (!empty($od['usadoPor'])) q('UPDATE usuarios SET cedula=? WHERE id=?', [$ced, $od['usadoPor']]);
        doc_put($o['path'], null, $a['id']);
    }
    $u = q1("SELECT id FROM usuarios WHERE cedula=? AND rol='escolta'", [$ced]); if ($u) q('UPDATE usuarios SET activo=1 WHERE id=?', [$u['id']]);
    responder(['ok' => true, 'id' => $h]);
}

case 'sistema_restablecer': {
    solo_post(); $a = usuario_actual(); if ($a['rol'] !== 'admin') err('Solo un coordinador puede restablecer el sistema.', 403);
    $in = entrada(); limite('reset:' . $a['id'], 5, 30);
    if (($in['confirmar'] ?? '') !== 'RESTABLECER') err('Escriba RESTABLECER para confirmar.');
    confirmar_accion($a, $in, 'restablecer');
    $todo = ($in['alcance'] ?? '') === 'todo';
    $pref = ['servicios', 'propuestas', 'chats', 'bitacora', 'archivo'];
    if ($todo) $pref = array_merge($pref, ['escoltas', 'conductores', 'camiones', 'catalogo', 'invitaciones', 'directorio']);
    db()->beginTransaction(); $n = 0;
    foreach ($pref as $c) foreach (q("SELECT path FROM docs WHERE eliminado=0 AND (path=? OR path LIKE ?)", [$c, $c . '/%'])->fetchAll() as $r) { doc_put($r['path'], null, $a['id']); $n++; }
    if ($todo) {
        foreach (q("SELECT id FROM usuarios WHERE rol<>'admin'")->fetchAll() as $u) { sesion_revocar_usuario($u['id'], 'usuario'); if (doc_get('perfiles/' . $u['id'])) { doc_put('perfiles/' . $u['id'], null, $a['id']); $n++; } }
        q("DELETE FROM usuarios WHERE rol<>'admin'");
        $cfg = doc_get('config/general'); if ($cfg) { $cfg['destinatarios'] = []; $cfg['correos'] = []; doc_put('config/general', $cfg, $a['id']); }
    }
    db()->commit();
    auditar('sistema_restablecido', ($todo ? 'todo' : 'operativo') . ':' . $n, $a['id']);
    responder(['ok' => true, 'eliminados' => $n]);
}

case 'telegram_reenviar': {
    // Reenvía por el bot el último reporte de un servicio a sus destinatarios con Telegram
    solo_post(); $u = usuario_actual(); if (!in_array($u['rol'], ['admin', 'operador'], true)) err('Sin permiso.', 403); if (!licencia_funcion('telegram')) err('Telegram no está incluido en el plan contratado.', 402);
    require_once __DIR__ . '/../lib/telegram.php'; $in = entrada();
    if (!tg_token()) err('El bot de Telegram no está configurado. Vaya a Configuración → Telegram.');
    $dest = array_values(array_filter(array_map('strval', (array) ($in['destinos'] ?? []))));
    if (!$dest) err('Ningún destinatario activo del servicio tiene Telegram registrado.');
    // fotos del último reporte: se leen del almacén y el bot las envía después del mensaje y la ubicación
    $adj = [];
    $fot = array_slice((array) ($in['fotos'] ?? []), 0, 6); if (preg_match('/^[a-f0-9]{32}$/i', (string) ($in['firma'] ?? ''))) $fot[] = $in['firma']; // 1.9.85: y la firma de quien recibe
    foreach ($fot as $fid) {
        $f = q1('SELECT * FROM fotos WHERE id=?', [strtolower((string) $fid)]); $b = $f ? almacen_leer($f['almacen'], $f['clave']) : null;
        if ($b !== null) $adj[] = ['content' => base64_encode($b), 'mimeType' => $f['tipo'] ?: 'image/jpeg', 'filename' => 'foto' . (count($adj) + 1) . '.jpg'];
    }
    $r = tg_enviar($dest, (string) ($in['texto'] ?? ''), $adj, (string) ($in['html'] ?? ''), (string) ($in['coords'] ?? ''));
    responder(['ok' => true, 'resultado' => $r]);
}

case 'correo_config': {
    // Ver / cambiar el correo de salida desde Configuración (solo coordinador). Se prueba antes de guardar.
    $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el coordinador.', 403);
    $f = __DIR__ . '/../config.local.php'; $env = getenv('RCC_SMTP_HOST') !== false || getenv('RCC_CORREO_MODO') !== false;
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') responder(['modo' => cfg('correo_modo', cfg('smtp_host') ? 'smtp' : 'mail'), 'host' => cfg('smtp_host', ''), 'puerto' => (string) cfg('smtp_puerto', '465'), 'seg' => cfg('smtp_seguridad', 'ssl'), 'usuario' => cfg('smtp_usuario', ''), 'clave' => cfg('smtp_clave') ? 1 : 0, 'api_proveedor' => cfg('api_proveedor', 'brevo'), 'api_clave' => cfg('api_clave') ? 1 : 0, 'remitente' => cfg('correo_remitente', ''), 'nombre' => cfg('nombre_remitente', ''), 'entorno' => $env, 'escribible' => is_writable($f) || (!is_file($f) && is_writable(dirname($f)))]);
    $in = entrada(); $modo = in_array($in['modo'] ?? '', ['smtp', 'api', 'mail'], true) ? $in['modo'] : 'smtp';
    $o = ['host' => trim((string) ($in['host'] ?? '')), 'puerto' => (int) ($in['puerto'] ?? 465), 'seg' => in_array($in['seg'] ?? '', ['ssl', 'tls', 'ninguna'], true) ? $in['seg'] : 'ssl', 'usuario' => trim((string) ($in['usuario'] ?? '')), 'clave' => (string) ($in['clave'] ?? ''), 'api_proveedor' => ($in['api_proveedor'] ?? '') === 'resend' ? 'resend' : 'brevo', 'api_clave' => trim((string) ($in['api_clave'] ?? ''))];
    if ($o['clave'] === '') $o['clave'] = (string) cfg('smtp_clave', ''); if ($o['api_clave'] === '') $o['api_clave'] = (string) cfg('api_clave', '');
    $de = trim((string) ($in['remitente'] ?? '')) ?: $o['usuario']; $nom = trim((string) ($in['nombre'] ?? '')) ?: (string) cfg('nombre_remitente', 'Sala de control');
    $para = trim((string) ($in['prueba'] ?? '')); if (!filter_var($para, FILTER_VALIDATE_EMAIL)) err('Escriba un correo válido para enviar la prueba.');
    if (!filter_var($de, FILTER_VALIDATE_EMAIL)) err('Escriba el correo remitente.');
    require_once __DIR__ . '/../lib/correo.php';
    try { require_once __DIR__ . '/../lib/correos_editables.php'; $Lp = av_idioma(doc_get('perfiles/' . $u['id']) ?: []); $CK = ce_catalogo()['prueba_salida']; $ix = ['es' => 0, 'en' => 1, 'pt' => 2][$Lp]; $vS = ['remitente' => $de, 'fecha' => hora_local(), 'empresa' => ce_empresa()]; $tS = ce_txt('prueba_salida', 'texto', $Lp, $CK['texto'][$ix], $vS); // 1.9.80: textos editables
        correo_transporte($modo, $o, $de, $nom, [$para], ce_txt('prueba_salida', 'asunto', $Lp, $CK['asunto'][$ix], $vS), $tS . "\n\nRemitente: $de", correo_plantilla(ce_txt('prueba_salida', 'titulo', $Lp, $CK['titulo'][$ix], $vS), ce_html($tS), 'ok', [['Remitente', $de], ['Fecha', hora_local()]], null, '', ce_txt('prueba_salida', 'etiqueta', $Lp, $CK['etiqueta'][$ix], $vS))); }
    catch (Throwable $e) { err('No se pudo enviar la prueba: ' . $e->getMessage() . ' — No se guardó ningún cambio.'); }
    if (!cfg_guardar(['correo_modo' => $modo, 'smtp_host' => $o['host'], 'smtp_puerto' => (string) $o['puerto'], 'smtp_seguridad' => $o['seg'], 'smtp_usuario' => $o['usuario'], 'smtp_clave' => $o['clave'],
        'api_proveedor' => $o['api_proveedor'], 'api_clave' => $o['api_clave'], 'correo_remitente' => $de, 'nombre_remitente' => $nom])) err('La prueba funcionó, pero no se pudo guardar config.local.php (sin permiso de escritura).');
    auditar('correo_config', $de, $u['id']);
    responder(['ok' => true, 'mensaje' => 'Prueba enviada a ' . $para . ' y configuración guardada.' . ($env ? ' Atención: este servidor usa variables de entorno (RCC_SMTP_…), que tienen prioridad sobre este archivo.' : '')]);
}
case 'optimizar': {
    // Liberar espacio (solo coordinador): tipo=fotos comprime las fotos guardadas; tipo=bd limpia registros técnicos y compacta la base
    $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el coordinador.', 403); solo_post();
    $in = entrada(); $tipo = $in['tipo'] ?? ''; @set_time_limit(300);
    if ($tipo === 'fotos') {
        if (!function_exists('imagecreatefromstring')) err('El hosting no tiene la extensión GD de PHP. Actívela en cPanel → Seleccionar versión de PHP → Extensiones → gd.');
        $max = max(800, min(2400, (int) ($in['max'] ?? 1280))); $cal = max(40, min(90, (int) ($in['calidad'] ?? 70)));
        $antes = 0; $despues = 0; $n = 0; $desde = (int) ($in['desde'] ?? 0); $fin = true; $t0 = microtime(true);
        $cf = strtolower(trim((string) ($in['carpeta'] ?? ''))); $wf = ''; $pf = [$desde];
        if ($cf === 'anteriores') $wf = " AND (carpeta IS NULL OR carpeta = '')"; elseif (in_array($cf, RCC_CARPETAS_FOTOS, true)) { $wf = ' AND carpeta = ?'; $pf[] = $cf; }
        $wf .= " AND (carpeta IS NULL OR carpeta NOT IN ('logos', 'firmas'))";
        foreach (q("SELECT * FROM fotos WHERE bytes > 200000 AND tipo LIKE 'image/%' AND creado > ?$wf ORDER BY creado LIMIT 400", $pf)->fetchAll() as $f) {
            if (microtime(true) - $t0 > 40) { $fin = false; break; } // por tandas: el navegador vuelve a llamar
            $desde = (int) $f['creado'];
            $b = almacen_leer($f['almacen'], $f['clave']); if ($b === null) continue;
            $im = @imagecreatefromstring($b); if (!$im) continue;
            $w = imagesx($im); $h = imagesy($im); $k = min(1, $max / max($w, $h));
            if ($k < 1) { $nw = (int) round($w * $k); $nh = (int) round($h * $k); $r = imagecreatetruecolor($nw, $nh); imagecopyresampled($r, $im, 0, 0, 0, 0, $nw, $nh, $w, $h); img_libera($im); $im = $r; }
            if ($f['tipo'] !== 'image/jpeg') { $bg = imagecreatetruecolor(imagesx($im), imagesy($im)); imagefill($bg, 0, 0, imagecolorallocate($bg, 255, 255, 255)); imagecopy($bg, $im, 0, 0, 0, 0, imagesx($im), imagesy($im)); img_libera($im); $im = $bg; }
            ob_start(); imagejpeg($im, null, $cal); $nb = ob_get_clean(); img_libera($im);
            if (strlen($nb) >= strlen($b) * 0.9) continue; // no vale la pena
            if ($f['almacen'] === 'local') { $ruta = dir_datos() . '/' . $f['clave']; if (@file_put_contents($ruta, $nb) === false) continue; }
            elseif ($f['almacen'] === 's3') { try { s3_req('PUT', $f['clave'], $nb, 'image/jpeg'); } catch (Throwable $e) { continue; } }
            else continue;
            q('UPDATE fotos SET bytes=?, tipo=? WHERE id=?', [strlen($nb), 'image/jpeg', $f['id']]);
            $antes += strlen($b); $despues += strlen($nb); $n++;
        }
        auditar('optimizar_fotos', "$n fotos", $u['id']);
        responder(['ok' => true, 'fotos' => $n, 'liberado' => $antes - $despues, 'fin' => $fin, 'desde' => $desde]);
    }
    if ($tipo === 'bd') {
        $ms = ahora_ms(); $lib = [];
        $lib['ops'] = q('DELETE FROM ops WHERE t < ?', [$ms - 30 * 86400000])->rowCount();
        $lib['correos'] = q("DELETE FROM correos WHERE estado='enviado' AND creado < ?", [$ms - 60 * 86400000])->rowCount();
        $lib['sesiones'] = q('DELETE FROM sesiones WHERE expira < ?', [$ms])->rowCount();
        $lib['auditoria'] = auditoria_purgar($ms - 365 * 86400000);
        q("UPDATE docs SET data=NULL WHERE eliminado=1 AND data IS NOT NULL"); // los borrados solo conservan la marca (necesaria para sincronizar)
        try {
            if (es_sqlite()) { db()->exec('VACUUM'); try { db()->exec('PRAGMA wal_checkpoint(TRUNCATE)'); } catch (Throwable $e) {} }
            else foreach (['docs', 'ops', 'correos', 'sesiones', 'auditoria', 'fotos', 'ajustes'] as $t) q("OPTIMIZE TABLE $t")->fetchAll();
        } catch (Throwable $e) { error_log('[rcc] optimizar: ' . $e->getMessage()); }
        auditar('optimizar_bd', json_encode($lib), $u['id']);
        responder(['ok' => true, 'limpiado' => $lib]);
    }
    err('Tipo no válido.');
}
case 'tiempo_real_cfg': {
    // 1.9.46: tiempo real para todos / solo para la sala (coordinador)
    $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el coordinador.', 403);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') { $in = entrada(); ajuste_guardar('tiempo_real', !empty($in['todos']) ? '1' : '0'); ajuste_guardar('tiempo_real_campo', !empty($in['campo']) ? '1' : '0'); auditar('tiempo_real_cfg', (!empty($in['todos']) ? 'todos' : 'apagado') . '/' . (!empty($in['campo']) ? 'campo' : 'sin campo'), $u['id']); }
    responder(['todos' => ajuste('tiempo_real', '1') !== '0', 'campo' => ajuste('tiempo_real_campo', '1') !== '0', 'apcu' => function_exists('apcu_fetch') && filter_var(ini_get('apc.enabled'), FILTER_VALIDATE_BOOLEAN)]);
}
case 'uso_servidor': {
    // Uso de almacenamiento del sistema (solo coordinador)
    $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el coordinador.', 403);
    $base = realpath(__DIR__ . '/..'); $tam = function ($d) { $t = 0; $n = 0; if (!is_dir($d)) return [0, 0]; foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS)) as $x) { if ($x->isFile()) { $t += $x->getSize(); $n++; } } return [$t, $n]; };
    $bd = 0; $motor = db()->getAttribute(PDO::ATTR_DRIVER_NAME);
    try { if ($motor === 'mysql') $bd = (int) q1('SELECT SUM(data_length + index_length) n FROM information_schema.tables WHERE table_schema = DATABASE()')['n']; else { $p = preg_replace('/^sqlite:/', '', (string) cfg('db_dsn', '')); foreach ([$p, $p . '-wal'] as $x) if ($x && is_file($x)) $bd += filesize($x); } } catch (Throwable $e) {}
    [$fo, $fn] = $tam($base . '/datos/fotos'); [$re, $rn] = $tam($base . '/datos/respaldos'); [$da, $dn] = $tam($base . '/datos'); [$ap, $an] = $tam($base);
    $cols = []; foreach (q('SELECT coll, COUNT(*) n FROM docs WHERE eliminado=0 GROUP BY coll')->fetchAll() as $r) { $k = explode('/', $r['coll'])[0]; $cols[$k] = ($cols[$k] ?? 0) + (int) $r['n']; }
    $correos = 0; try { $correos = (int) q1('SELECT COUNT(*) n FROM correos WHERE creado>?', [ahora_ms() - 30 * 86400000])['n']; } catch (Throwable $e) {}

    $ext = function ($f) { try { return (int) (q1($f)['n'] ?? 0); } catch (Throwable $e) { return null; } };
    [$au, $aun] = $tam($base . '/datos/audios');
    $det = ['audios' => $au, 'audios_n' => $aun, 'sesiones' => $ext('SELECT COUNT(*) n FROM sesiones'), 'usuarios' => $ext('SELECT COUNT(*) n FROM usuarios'), 'gps_posiciones' => $ext('SELECT COUNT(*) n FROM gps_posiciones'), 'auditoria' => $ext('SELECT COUNT(*) n FROM auditoria'),
        'respaldo_ultimo' => (int) ajuste('respaldo_ultimo', 0) * 1000, 'post_max' => ini_get('post_max_size'), 'tiempo_max' => ini_get('max_execution_time'), 'zona' => date_default_timezone_get(), 'servidor_web' => $_SERVER['SERVER_SOFTWARE'] ?? '',
        'extensiones' => array_values(array_filter(['gd', 'curl', 'zip', 'mbstring', 'openssl', 'pdo_mysql', 'pdo_sqlite', 'intl'], 'extension_loaded')), 'bd_version' => (string) (db()->getAttribute(PDO::ATTR_SERVER_VERSION) ?? '')];
    // 1.6.70: volumen de servicios y tiempo real de lectura, para saber si el servidor alcanza (prueba de carga: 3000/mes y 36.000/año)
    $ms = ahora_ms(); $vol = ['s30' => $ext("SELECT COUNT(*) n FROM docs WHERE coll='servicios' AND eliminado=0 AND actualizado > " . ($ms - 30 * 86400000)), 's365' => $ext("SELECT COUNT(*) n FROM docs WHERE coll='servicios' AND eliminado=0 AND actualizado > " . ($ms - 365 * 86400000)),
        'stot' => $ext("SELECT COUNT(*) n FROM docs WHERE coll='servicios' AND eliminado=0"), 'docs' => $ext('SELECT COUNT(*) n FROM docs WHERE eliminado=0'), 'docs_bytes' => $ext('SELECT SUM(LENGTH(data)) n FROM docs WHERE eliminado=0')];
    $t0 = microtime(true); foreach (q("SELECT data FROM docs WHERE coll='servicios' AND eliminado=0") as $x) json_decode($x['data'], true); $vol['lectura_ms'] = (int) round((microtime(true) - $t0) * 1000);
    require_once __DIR__ . '/../lib/monitor.php'; $mon = monitor_revisar(!empty($_GET['revisar']));
    responder(['det' => $det, 'vol' => $vol, 'mon' => $mon, 'motor' => $motor, 'bd' => $bd, 'fotos' => $fo, 'fotos_n' => $fn, 'respaldos' => $re, 'respaldos_n' => $rn, 'datos' => $da, 'app' => max(0, $ap - $da), 'disco_libre' => @disk_free_space($base) ?: null, 'disco_total' => @disk_total_space($base) ?: null,
        'sistema' => recursos_servidor(), 'docs' => $cols, 'correos_30d' => $correos, 'php' => PHP_VERSION, 'memoria' => ini_get('memory_limit'), 'subida' => ini_get('upload_max_filesize'), 'almacen' => cfg('almacen', 'local'), 'version' => RCC_VERSION]);
}
case 'fotos_lista': {
    $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el coordinador.', 403);
    // 1.6.37: filtro por carpeta ('anteriores' = fotos subidas antes de que existieran las carpetas)
    $c = strtolower(trim((string) (entrada()['carpeta'] ?? $_GET['carpeta'] ?? '')));
    $w = "tipo LIKE 'image/%'"; $p = [];
    if ($c === 'anteriores') $w .= " AND (carpeta IS NULL OR carpeta = '')";
    elseif (in_array($c, RCC_CARPETAS_FOTOS, true)) { $w .= ' AND carpeta = ?'; $p[] = $c; }
    $L = []; foreach (q("SELECT id, tipo, bytes, creado, carpeta FROM fotos WHERE $w ORDER BY creado DESC LIMIT 600", $p)->fetchAll() as $r) $L[] = ['id' => $r['id'], 'contentType' => $r['tipo'], 'sizeBytes' => (int) $r['bytes'], 'createdAt' => gmdate('c', (int) ((int) $r['creado'] / 1000)), 'carpeta' => (string) ($r['carpeta'] ?? '')];
    $t = q1("SELECT COUNT(*) n, COALESCE(SUM(bytes),0) b FROM fotos WHERE $w", $p);
    $C = []; foreach (q("SELECT COALESCE(carpeta, '') c, COUNT(*) n FROM fotos WHERE tipo LIKE 'image/%' GROUP BY COALESCE(carpeta, '')")->fetchAll() as $r) { $k = $r['c'] === '' ? 'anteriores' : $r['c']; $C[$k] = ($C[$k] ?? 0) + (int) $r['n']; }
    responder(['assets' => $L, 'usage' => ['count' => (int) $t['n'], 'bytes' => (int) $t['b']], 'carpetas' => $C]);
}
case 'foto_borrar': {
    solo_post(); $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el coordinador.', 403);
    $id = strtolower((string) (entrada()['id'] ?? '')); if (!preg_match('/^[a-f0-9]{32}$/', $id)) err('Identificador no válido.');
    $f = q1('SELECT * FROM fotos WHERE id=?', [$id]); if (!$f) responder(['ok' => true]);
    try { if ($f['almacen'] === 's3') s3_req('DELETE', $f['clave']); else { $x = dir_datos() . '/' . $f['clave']; if (is_file($x)) @unlink($x); } } catch (Throwable $e) {}
    q('DELETE FROM fotos WHERE id=?', [$id]); auditar('foto_borrada', $id, $u['id']);
    responder(['ok' => true]);
}
case 'fotos_borrar': {
    // 1.6.53: borrar varias fotos a la vez (Almacenamiento → «Seleccionar todas»). Pide código de confirmación: es definitivo.
    solo_post(); $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el coordinador.', 403);
    $in = entrada(); $ids = array_values(array_unique(array_filter(array_map(fn($x) => strtolower((string) $x), (array) ($in['ids'] ?? [])), fn($x) => preg_match('/^[a-f0-9]{32}$/', $x))));
    if (!$ids) err('No hay fotos seleccionadas.'); if (count($ids) > 600) err('Máximo 600 fotos por vez.');
    confirmar_accion($u, $in, 'borrar_fotos');
    $n = 0;
    foreach ($ids as $id) {
        $f = q1('SELECT * FROM fotos WHERE id=?', [$id]); if (!$f) continue;
        try { if ($f['almacen'] === 's3') s3_req('DELETE', $f['clave']); else { $x = dir_datos() . '/' . $f['clave']; if (is_file($x)) @unlink($x); } } catch (Throwable $e) {}
        q('DELETE FROM fotos WHERE id=?', [$id]); $n++;
    }
    auditar('fotos_borradas', (string) $n, $u['id']);
    responder(['ok' => true, 'borradas' => $n]);
}
case 'respaldo_lista': {
    $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el coordinador.', 403);
    require_once __DIR__ . '/../lib/respaldo.php'; respaldo_auto();
    responder(['externo_estado' => respaldo_ext_estados(), 'externo_disponible' => (bool) respaldo_externo_disponible(), 'restauracion' => json_decode((string) ajuste('respaldo_restauracion', ''), true), 'archivos' => array_map(fn($f) => ['nombre' => basename($f), 'bytes' => filesize($f), 't' => gmdate('c', filemtime($f))], array_reverse(respaldo_arc_glob())), 'archivos_ultimo' => json_decode((string) ajuste('respaldo_arc_ultimo', ''), true), 'huella' => respaldo_huella(), 'respaldos' => respaldo_listar(), 'ultimo' => (int) ajuste('respaldo_ultimo', 0) * 1000, 'envio' => respaldo_envio_modo(), 'para' => trim((string) ajuste('respaldo_para', '')), 'para_efectivo' => respaldo_envio_para(), 'mail_ultimo' => (int) ajuste('respaldo_mail_ultimo', 0) * 1000, 'mail_error' => (string) ajuste('respaldo_mail_error', '')]);
}
case 'respaldo_envio': {
    solo_post(); $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el coordinador.', 403);
    require_once __DIR__ . '/../lib/respaldo.php'; $d = entrada();
    $m = (string) ($d['envio'] ?? ''); if (!in_array($m, ['semanal', 'mensual', 'apagado'], true)) err('Frecuencia no válida.');
    $para = trim((string) ($d['para'] ?? '')); if ($para !== '' && !filter_var($para, FILTER_VALIDATE_EMAIL)) err('Correo no válido.');
    ajuste_guardar('respaldo_envio', $m); ajuste_guardar('respaldo_para', $para); auditar('respaldo_envio', $m, $u['id']);
    if (!empty($d['ahora'])) {
        if (!respaldo_envio_para()) err('Falta un correo de destino.');
        $n = respaldo_crear('manual'); $antes = (int) ajuste('respaldo_mail_ultimo', 0);
        $o = $m; if ($m === 'apagado') ajuste_guardar('respaldo_envio', 'semanal');
        $er = respaldo_enviar_semanal($n, true); if ($m === 'apagado') ajuste_guardar('respaldo_envio', 'apagado');
        if ($er !== '') err('Se guardó, pero no se pudo enviar: ' . ($er === '-' ? 'el envío está apagado.' : $er));
    }
    responder(['ok' => true]);
}
case 'respaldo_crear': {
    solo_post(); $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el coordinador.', 403);
    require_once __DIR__ . '/../lib/respaldo.php'; $n = respaldo_crear('manual');
    $ext = null; try { $ext = respaldo_externo($n); } catch (Throwable $e) { $ext = ['ok' => false, 'estado' => 'fallido', 'error' => $e->getMessage()]; }
    auditar('respaldo_creado', $n . ' · externo: ' . ($ext ? $ext['estado'] : 'sin configurar'), $u['id']);
    responder(['ok' => true, 'nombre' => $n, 'local' => 'completado', 'externo' => $ext]);
}
case 'respaldo_descargar': {
    $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el coordinador.', 403);
    require_once __DIR__ . '/../lib/respaldo.php'; $n = (string) ($_GET['nombre'] ?? '');
    if (!(respaldo_nombre_ok($n) || respaldo_arc_nombre_ok($n)) || !is_file(respaldo_dir() . '/' . $n)) err('Respaldo no encontrado.', 404);
    header_remove('Content-Type'); header('Content-Type: ' . (substr($n, -7) === '.rccenc' || substr($n, -7) === '.rccarc' ? 'application/octet-stream' : 'application/gzip')); header('Content-Disposition: attachment; filename="' . $n . '"');
    readfile(respaldo_dir() . '/' . $n); exit;
}
/* 1.9.68 (auditoría BAK-02): respaldo de archivos (fotos, audios y documentos) y su restauración, con huella SHA-256 de cada archivo */
case 'respaldo_archivos_crear': {
    solo_post(); $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el coordinador.', 403); limite('resparc:' . $u['id'], 4, 60);
    require_once __DIR__ . '/../lib/respaldo.php'; $x = respaldo_archivos_crear();
    // 1.9.69 (BAK-03): el resultado real de la copia externa va aparte del local (local completado ≠ copia externa completada)
    $ext = null; try { $ext = respaldo_externo($x['archivo']); } catch (Throwable $e) { $ext = ['ok' => false, 'estado' => 'fallido', 'error' => $e->getMessage()]; }
    auditar('respaldo_archivos_creado', $x['archivo'] . ' · ' . $x['n'] . ' archivos · externo: ' . ($ext ? $ext['estado'] : 'sin configurar'), $u['id']);
    responder(['ok' => true, 'local' => 'completado', 'externo' => $ext] + array_diff_key($x, ['faltan' => 1]) + ['faltan' => count($x['faltan'])]);
}
case 'respaldo_archivos_restaurar': {
    solo_post(); $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el coordinador.', 403);
    require_once __DIR__ . '/../lib/respaldo.php'; limite('restaurar:' . $u['id'], 5, 30); confirmar_accion($u, array_merge(entrada(), $_POST), 'restaurar_archivos');
    try { responder(['ok' => true] + respaldo_archivos_restaurar((string) (entrada()['nombre'] ?? $_POST['nombre'] ?? ''), $u['id'])); } catch (RuntimeException $e) { err($e->getMessage(), 400); }
}
case 'respaldo_restaurar': {
    solo_post(); $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el coordinador.', 403);
    require_once __DIR__ . '/../lib/respaldo.php'; limite('restaurar:' . $u['id'], 5, 30);
    confirmar_accion($u, array_merge(entrada(), $_POST), 'restaurar');
    if (!empty($_FILES['archivo']['tmp_name'])) $ruta = $_FILES['archivo']['tmp_name'];
    else { $n = (string) ($_POST['nombre'] ?? entrada()['nombre'] ?? ''); if (!respaldo_nombre_ok($n) || !is_file(respaldo_dir() . '/' . $n)) err('Respaldo no encontrado.', 404); $ruta = respaldo_dir() . '/' . $n; }
    // 1.9.70 (BAK-04): el formato por bloques se restaura por partes desde el archivo; los anteriores, como siempre
    try { $n2 = respaldo2_es($ruta) ? respaldo2_restaurar($ruta, $u['id']) : respaldo_restaurar(respaldo_leer_gz(file_get_contents($ruta)), $u['id']); } catch (Throwable $e) { respaldo_restauracion_marcar($n ?? 'archivo subido', false, $e->getMessage()); err('No se pudo restaurar: ' . $e->getMessage(), 400); }
    respaldo_restauracion_marcar($n ?? 'archivo subido', true, '', ['cambios' => $n2]); auditar('respaldo_restaurado', (string) $n2, $u['id']);
    responder(['ok' => true, 'cambios' => $n2]);
}

case 'actualizar': {
    solo_post(); $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el coordinador.', 403);
    confirmar_accion($u, entrada(), 'actualizar');
    act_estado_guardar('inicio', 'Iniciando actualización…');
    // Si el servidor lo permite, se responde de inmediato y la instalación sigue en segundo plano (evita cortes por tiempo de espera del proxy)
    if (!empty(entrada()['fondo']) && function_exists('fastcgi_finish_request')) {
        $s = json_encode(['ok' => true, 'enCurso' => true]); http_response_code(200); header('Content-Type: application/json; charset=utf-8'); header('Content-Length: ' . strlen($s)); echo $s; @session_write_close(); fastcgi_finish_request();
        try { $r = actualizar_sistema(); auditar('actualizacion', $r['version'], $u['id']); } catch (Throwable $e) { auditar('actualizacion_fallida', mb_substr($e->getMessage(), 0, 200), $u['id']); }
        exit;
    }
    try { $r = actualizar_sistema(); } catch (Throwable $e) { err($e->getMessage(), 500); }
    auditar('actualizacion', $r['version'], $u['id']); responder(['ok' => true] + $r);
}

case 'act_estado': {
    $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el coordinador.', 403);
    $e = json_decode((string) ajuste('act_estado', ''), true) ?: null; $pt = null; try { $pi = act_punto_info(); if ($pi) $pt = ['anterior' => $pi['anterior'], 'nueva' => $pi['nueva'], 'creado' => $pi['creado']]; } catch (Throwable $x) {}
    responder(['version' => RCC_VERSION, 'estado' => $e, 'punto' => $pt]);
}
case 'actualizacion_deshacer': {
    // 1.8.6: vuelve a la versión anterior con los archivos guardados antes de actualizar (los datos no se tocan)
    solo_post(); $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el coordinador.', 403);
    confirmar_accion($u, entrada(), 'deshacer');
    try { $r = act_deshacer(); } catch (Throwable $e) { err($e->getMessage(), 500); }
    auditar('actualizacion_deshecha', $r['desde'] . ' → ' . $r['version'] . ' (' . $r['archivos'] . ' archivos)', $u['id'], 'critico');
    responder(['ok' => true] + $r);
}

case 'panico': {
    // Botón de pánico del custodio: aviso inmediato por Telegram y correo a la sala de control (destinatarios marcados para todos los servicios)
    solo_post(); $u = usuario_actual(); $in = entrada(); limite('panico:' . $u['id'], 6, 10);
    require_once __DIR__ . '/../lib/telegram.php'; require_once __DIR__ . '/../lib/correo.php';
    $sv = doc_get('servicios/' . preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($in['servicioId'] ?? ''))) ?: [];
    // 1.7.5: solo el custodio o chofer asignado a ese servicio (o la sala de control) puede activar el pánico; el nombre sale de su perfil
    if (!$sv) err('Servicio no encontrado.', 404);
    if (!in_array($u['rol'], ['admin', 'operador'], true)) {
        $pfP = (ctx_usuario($u)['perfil'] ?? []); $eidP = (string) ($pfP['escoltaId'] ?? '');
        $asig = $u['rol'] === 'escolta' && $eidP !== '' && in_array($eidP, [(string) ($sv['escolta']['escId'] ?? ''), (string) ($sv['escolta2']['escId'] ?? ''), (string) ($sv['conductor']['conId'] ?? ''), (string) ($sv['conductor2']['conId'] ?? '')], true);
        if (!$asig) err('Sin permiso', 403);
        $in['nombre'] = (string) ($pfP['nombre'] ?? $u['nombre'] ?? '');
    }
    $sid = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($in['servicioId'] ?? ''));
    $co = preg_match('/^-?\d+(\.\d+)?,-?\d+(\.\d+)?$/', (string) ($in['coords'] ?? '')) ? $in['coords'] : '';
    require_once __DIR__ . '/../lib/panico.php'; [$r1, $r2] = panico_alertar($sv, $sid, (string) ($in['nombre'] ?? $u['nombre']), $co, $u['id']); // 1.9.30
    responder(['ok' => true, 'telegram' => $r1, 'correo' => $r2]);
}

case 'bot_config': {
    // 1.6.57: configuración del bot de consultas (Telegram y WhatsApp). Solo el coordinador.
    $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el coordinador.', 403);
    if (!licencia_funcion('bot')) err('El bot de consultas no está incluido en el plan contratado.', 402);
    require_once __DIR__ . '/../lib/bot.php'; require_once __DIR__ . '/../lib/telegram.php'; require_once __DIR__ . '/../lib/mensajeria.php';
    $in = entrada(); $c = bot_cfg();
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && !empty($in['guardar'])) {
        foreach (['tg', 'wa', 'enlace'] as $k) if (array_key_exists($k, $in)) $c[$k] = !empty($in[$k]);
        if (isset($in['quien'])) $c['quien'] = $in['quien'] === 'destinatarios' ? 'destinatarios' : 'visitantes';
        foreach (['bienvenida' => 500, 'pie' => 300] as $k => $mx) if (isset($in[$k])) $c[$k] = mb_substr(trim((string) $in[$k]), 0, $mx);
        if ($c['wa'] && $c['wa_verify'] === '') $c['wa_verify'] = bin2hex(random_bytes(12));
        ajuste_guardar('bot_cfg', json_encode($c, JSON_UNESCAPED_UNICODE));
        if (isset($in['wa_app_secreto']) && trim((string) $in['wa_app_secreto']) !== '') { if (!cfg_guardar(['wa_app_secreto' => trim((string) $in['wa_app_secreto'])])) err('No se pudo guardar config.local.php (permiso de escritura).'); }
        auditar('bot_config', ($c['tg'] ? 'tg ' : '') . ($c['wa'] ? 'wa' : ''), $u['id']);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($in['tg_webhook'])) {
        if (!cfg('telegram_token')) err('Primero configure el bot de Telegram (token).');
        if (!empty($in['tg_webhook'])) {
            if (!es_https()) err('El webhook de Telegram necesita HTTPS (candado). Sin HTTPS el bot responde cuando corre la tarea programada (cron) o alguien usa el sistema.');
            $sec = (string) cfg('telegram_secreto', ''); if ($sec === '') { $sec = bin2hex(random_bytes(16)); if (!cfg_guardar(['telegram_secreto' => $sec])) err('No se pudo guardar config.local.php.'); }
            $r2 = tg_api('setWebhook', ['url' => url_base() . 'api/index.php?r=telegram', 'secret_token' => $sec, 'allowed_updates' => json_encode(['message', 'edited_message', 'callback_query'])]);
            if (empty($r2['ok'])) err('Telegram no aceptó el webhook: ' . ($r2['description'] ?? 'sin respuesta'));
        } else { tg_api('deleteWebhook'); ajuste_guardar('tg_wh_off', '1'); }
        if (!empty($in['tg_webhook'])) ajuste_guardar('tg_wh_off', '');
        auditar('bot_tg_webhook', !empty($in['tg_webhook']) ? 'on' : 'off', $u['id']);
    }
    $wh = cfg('telegram_token') ? tg_api('getWebhookInfo') : [];
    $W = wa_cfg(); $waMot = '';
    if (($W['proveedor'] ?? 'meta') !== 'meta') { if (!wa_activo()) { require_once __DIR__ . '/../lib/pasarelas.php'; $waMot = 'WhatsApp por ' . (GW_NOMBRE[$W['proveedor']] ?? 'OpenWA') . ' no está conectado o está apagado: revise «WhatsApp API» (Conectar y escanear el QR).'; } }
    elseif (($W['phoneId'] ?? '') === '' || !cfg('wa_token')) $waMot = 'Falta el ID del número o el token de Meta en «WhatsApp API».';
    elseif (empty($W['activo'])) $waMot = 'WhatsApp API está configurada pero apagada: actívela en «WhatsApp API».';
    elseif (!licencia_ok_funcion('whatsapp')) $waMot = 'Su plan no incluye WhatsApp. Pida a su proveedor que lo active.';
    responder(['cfg' => array_diff_key($c, ['wa_verify' => 1]), 'wa_verify' => $c['wa_verify'], 'wa_url' => url_base() . 'api/index.php?r=wa_webhook', 'wa_secreto' => (bool) cfg('wa_app_secreto'), 'wa_listo' => wa_activo(), 'wa_motivo' => $waMot,
        'tg_listo' => (bool) cfg('telegram_token'), 'tg_webhook' => !empty($wh['result']['url']), 'tg_usuario' => (string) (cfg('telegram_token') ? ((tg_api('getMe')['result']['username'] ?? '')) : ''), 'https' => es_https()]);
}
case 'telegram_estado': {
    $u = usuario_actual(); if (!in_array($u['rol'], ['admin', 'operador'], true)) err('Sin permiso', 403); // 1.9.87: visitantes y clientes no ven el bot ni cuántos contactos tiene
    if (!tg_token()) responder(['activo' => false]);
    $me = tg_api('getMe'); tg_actualizar();
    responder(['activo' => !empty($me['ok']), 'bot' => $me['result']['username'] ?? '', 'contactos' => (int) q1('SELECT COUNT(*) n FROM telegram_chats')['n']]);
}

/* 1.9.29: sala de control por Telegram. «tg_sala» dice si el Telegram del usuario está vinculado; con accion=codigo genera un código de
   un solo uso (10 min) y el enlace al bot; con accion=quitar lo desvincula. Solo coordinadores y operadores. */
case 'tg_sala': {
    $u = usuario_actual(); if (!in_array($u['rol'], ['admin', 'operador'], true)) err('Solo coordinadores y operadores.', 403);
    require_once __DIR__ . '/../lib/tg_sala.php'; $in = entrada(); $acc = (string) ($in['accion'] ?? '');
    if (!tg_token()) responder(['bot' => '', 'vinculado' => false, 'sinBot' => true]);
    if ($acc === 'quitar') { solo_post(); tgs_desvincular($u['id']); auditar('tg_sala_desvinculado', $u['id'], $u['id']); }
    $me = tg_api('getMe'); $bot = (string) ($me['result']['username'] ?? '');
    $o = ['bot' => $bot, 'vinculado' => ((string) ajuste('tgsu:' . $u['id'], '')) !== ''];
    if ($acc === 'codigo') { solo_post(); $c = tgs_codigo($u['id']); $o['codigo'] = $c; $o['enlace'] = $bot !== '' ? 'https://t.me/' . $bot . '?start=v' . $c : ''; }
    responder($o);
}

default: require __DIR__ . '/extra.php';
}
