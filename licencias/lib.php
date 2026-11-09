<?php
// Compatibilidad con PHP 7.4 (algunos hostings aún lo usan)
if (!function_exists('str_starts_with')) { function str_starts_with($h, $n) { return $n === '' || strncmp($h, $n, strlen($n)) === 0; } }
if (!function_exists('str_ends_with')) { function str_ends_with($h, $n) { return $n === '' || substr($h, -strlen($n)) === $n; } }
if (!function_exists('str_contains')) { function str_contains($h, $n) { return $n === '' || strpos($h, $n) !== false; } }
/* Servidor de licencias de Custodiapp (solo para el dueño del sistema).
   Guarda los datos en datos/licencias.json. Sin base de datos: súbalo a cualquier hosting con PHP 8. */
date_default_timezone_set(getenv('LIC_ZONA') ?: 'America/Caracas');
const LIC_DATOS = __DIR__ . '/datos/licencias.php'; // con prefijo <?php exit: no se puede descargar aunque el servidor no lea .htaccess
const LIC_PREF = "<?php exit; ?>\n";
const LIC_VERSION = '1.6.0';
const FUNCIONES = [
  'telegram' => 'Telegram', 'whatsapp' => 'WhatsApp (compartir y API)', 'correo' => 'Envío de correos', 'estadisticas' => 'Analítica',
  'excel' => 'Descarga de Excel', 'chat' => 'Chat con custodios', 'fotos' => 'Fotos', 'archivo' => 'Archivo mensual',
  'escoltas_app' => 'Panel de custodios', 'gps' => 'GPS (reportes y equipos OwnTracks/Traccar)', 'sms' => 'SMS automáticos',
  'monitoreo' => 'Monitoreo en Vivo (mapa de camiones)', 'mapa_gps' => 'Mapa de GPS (equipos y trazabilidad)', 'tv' => 'Modo TV (pantalla de la sala)',
  'enlace_publico' => 'Seguimiento público para el cliente (enlace y QR)', 'informes_pdf' => 'Informes PDF (servicio, GPS y cumplimiento)', 'minutas' => 'Minutas de turno y asistencia',
  'dashboard' => 'Dashboard de inicio (cifras, mapa y alertas)', 'carga_detalle' => 'Detalle de la carga (peso, peligrosa, cadena de frío)', 'entrega_pactada' => 'Entrega pactada, entrega parcial y OTIF', 'alertas_gps' => 'Alertas de GPS (velocidad y desvío de ruta)', 'cumplido' => 'Cumplido de entrega (comprobante PDF para custodio, chofer y operador)',
];
// Agrupación visual de las funciones (para planes, precios y fichas de cliente)
const FUNCIONES_GRUPOS = [
  'Operación' => ['escoltas_app', 'fotos', 'carga_detalle', 'entrega_pactada', 'minutas', 'archivo', 'cumplido'],
  'Comunicación' => ['correo', 'telegram', 'whatsapp', 'sms', 'chat'],
  'Rastreo y GPS' => ['gps', 'monitoreo', 'mapa_gps', 'alertas_gps'],
  'Análisis y reportes' => ['dashboard', 'estadisticas', 'excel', 'informes_pdf'],
  'Sala de control y cliente final' => ['tv', 'enlace_publico'],
];
const MONEDAS = ['USD' => 'Dólar (USD)', 'COP' => 'Peso colombiano (COP)', 'VES' => 'Bolívar (VES)', 'EUR' => 'Euro (EUR)', 'MXN' => 'Peso mexicano (MXN)', 'PEN' => 'Sol (PEN)', 'CLP' => 'Peso chileno (CLP)', 'ARS' => 'Peso argentino (ARS)', 'BRL' => 'Real (BRL)', 'USDT' => 'USDT'];
// Planes de referencia (el superadministrador puede marcar o desmarcar funciones para armar uno a medida)
const PLANES = ['Básico' => ['correo', 'fotos', 'escoltas_app'], 'Profesional' => ['correo', 'fotos', 'escoltas_app', 'telegram', 'whatsapp', 'estadisticas', 'excel', 'chat', 'monitoreo', 'enlace_publico', 'informes_pdf', 'minutas', 'dashboard', 'carga_detalle', 'cumplido'], 'Empresarial' => ['correo', 'fotos', 'escoltas_app', 'telegram', 'whatsapp', 'estadisticas', 'excel', 'chat', 'monitoreo', 'enlace_publico', 'informes_pdf', 'minutas', 'dashboard', 'carga_detalle', 'gps', 'mapa_gps', 'alertas_gps', 'tv', 'archivo', 'entrega_pactada', 'cumplido', 'sms'], 'Total' => ['*']];
function lic_dominio($d) { $d = strtolower(trim((string) $d)); $d = preg_replace('#^https?://#', '', $d); $d = preg_replace('#[/:].*$#', '', $d); return preg_replace('/^www\./', '', $d); }
// Bloqueo exclusivo durante toda la petición (lectura → modificación → escritura): evita que dos consultas simultáneas se pisen.
function lic_bloquear() {
  static $fh = null; if ($fh) return;
  $fh = @fopen(LIC_DATOS . '.lock', 'c'); if (!$fh) return;
  for ($i = 0; $i < 100; $i++) { if (flock($fh, LOCK_EX | LOCK_NB)) return; usleep(50000); }
  flock($fh, LOCK_EX);
}
function lic_leer() {
  if (!is_file(LIC_DATOS)) return ['admin' => null, 'clientes' => [], 'intentos' => []];
  $raw = (string) file_get_contents(LIC_DATOS); if (str_starts_with($raw, LIC_PREF)) $raw = substr($raw, strlen(LIC_PREF));
  $j = json_decode($raw, true);
  return is_array($j) ? $j + ['admin' => null, 'clientes' => [], 'intentos' => []] : ['admin' => null, 'clientes' => [], 'intentos' => []];
}
function lic_guardar($d) {
  $tmp = LIC_DATOS . '.tmp';
  file_put_contents($tmp, LIC_PREF . json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
  rename($tmp, LIC_DATOS); @chmod(LIC_DATOS, 0600);
}
// Logo del programa: se reduce a 96 px de alto y se guarda como imagen incrustada (no se aceptan SVG por seguridad)
function lic_logo(string $tmp) {
  $info = @getimagesize($tmp); if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) return ['Use una imagen PNG, JPG o WEBP.'];
  if (filesize($tmp) > 2 * 1024 * 1024) return ['La imagen pesa más de 2 MB.'];
  $mime = image_type_to_mime_type($info[2]); $bytes = (string) file_get_contents($tmp);
  if (function_exists('imagecreatefromstring') && $info[1] > 96) {
    $src = @imagecreatefromstring($bytes);
    if ($src) { $h = 96; $w = max(1, (int) round($info[0] * $h / $info[1])); $dst = imagecreatetruecolor($w, $h); imagealphablending($dst, false); imagesavealpha($dst, true); imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127)); imagecopyresampled($dst, $src, 0, 0, 0, 0, $w, $h, $info[0], $info[1]); ob_start(); imagepng($dst, null, 9); $bytes = (string) ob_get_clean(); $mime = 'image/png'; }
  }
  if (strlen($bytes) > 200 * 1024) return ['El logo sigue siendo muy pesado (más de 200 KB). Use una imagen más pequeña.'];
  return 'data:' . $mime . ';base64,' . base64_encode($bytes);
}
// Favicon: imagen cuadrada de 64 px (PNG con transparencia), máx. 40 KB
function lic_favicon(string $tmp) {
  $info = @getimagesize($tmp); if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) return ['Use una imagen PNG, JPG o WEBP.'];
  if (filesize($tmp) > 2 * 1024 * 1024) return ['La imagen pesa más de 2 MB.'];
  $bytes = (string) file_get_contents($tmp);
  if (function_exists('imagecreatefromstring')) {
    $src = @imagecreatefromstring($bytes);
    if ($src) { $w = imagesx($src); $h = imagesy($src); $s = max($w, $h); $dw = max(1, (int) round($w * 64 / $s)); $dh = max(1, (int) round($h * 64 / $s)); $dst = imagecreatetruecolor(64, 64); imagealphablending($dst, false); imagesavealpha($dst, true); imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127)); imagecopyresampled($dst, $src, (int) ((64 - $dw) / 2), (int) ((64 - $dh) / 2), 0, 0, $dw, $dh, $w, $h); ob_start(); imagepng($dst); $bytes = (string) ob_get_clean(); $mime = 'image/png'; }
  }
  if (!isset($mime)) $mime = image_type_to_mime_type($info[2]);
  if (strlen($bytes) > 40 * 1024) return ['El favicon pesa más de 40 KB. Use una imagen más pequeña y sencilla.'];
  return 'data:' . $mime . ';base64,' . base64_encode($bytes);
}
// Mensajes del formulario de contacto (archivo aparte con el mismo prefijo protector)
function lic_contactos() { $f = dirname(LIC_DATOS) . '/contactos.php'; if (!is_file($f)) return []; $r = (string) file_get_contents($f); if (str_starts_with($r, LIC_PREF)) $r = substr($r, strlen(LIC_PREF)); return json_decode($r, true) ?: []; }
function lic_contactos_guardar($L) { $f = dirname(LIC_DATOS) . '/contactos.php'; file_put_contents($f, LIC_PREF . json_encode(array_slice(array_values($L), 0, 1000), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX); @chmod($f, 0600); }
/* Firma asimétrica (Ed25519): solo este servidor guarda la clave privada; las instalaciones solo verifican con la pública.
   Así ni siquiera quien conoce su clave de licencia puede fabricar respuestas de licencia falsas. */
const LIC_FIRMA = __DIR__ . '/datos/firma.php';
function lic_par() {
  if (!function_exists('sodium_crypto_sign_keypair')) return null;
  static $par = null; if ($par) return $par;
  if (is_file(LIC_FIRMA)) { $raw = trim(substr((string) file_get_contents(LIC_FIRMA), strlen(LIC_PREF))); $sk = base64_decode($raw, true);
    if ($sk !== false && strlen($sk) === SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) return $par = ['sk' => $sk, 'pk' => sodium_crypto_sign_publickey_from_secretkey($sk)]; }
  $kp = sodium_crypto_sign_keypair(); $sk = sodium_crypto_sign_secretkey($kp);
  @file_put_contents(LIC_FIRMA, LIC_PREF . base64_encode($sk), LOCK_EX); @chmod(LIC_FIRMA, 0600);
  return $par = ['sk' => $sk, 'pk' => sodium_crypto_sign_publickey($kp)];
}
// Sobre firmado que se entrega a la instalación: firma antigua (HMAC con su clave) por compatibilidad + firma Ed25519 y clave pública
function lic_sobre($body, $clave) {
  $o = ['datos' => $body, 'firma' => hash_hmac('sha256', $body, $clave)]; $par = lic_par();
  if ($par) { $o['firma2'] = base64_encode(sodium_crypto_sign_detached($body, $par['sk'])); $o['pub'] = base64_encode($par['pk']); }
  return json_encode($o, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
function lic_clave_nueva() { $a = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; $o = ''; for ($i = 0; $i < 20; $i++) { $o .= $a[random_int(0, 31)]; if ($i % 5 == 4 && $i < 19) $o .= '-'; } return $o; }
/* Estado calculado de una licencia */
function lic_estado($c) {
  $hoy = new DateTimeImmutable('today');
  $vence = !empty($c['vence']) ? new DateTimeImmutable($c['vence']) : null;
  $dias = $vence ? (int) $hoy->diff($vence)->format('%r%a') : null;
  $gracia = (int) ($c['gracia'] ?? 3);
  $fun = [];
  foreach (FUNCIONES as $k => $_) $fun[$k] = !isset($c['funciones'][$k]) || (bool) $c['funciones'][$k];
  $e = ['estado' => 'activa', 'vence' => $c['vence'] ?? '', 'dias' => $dias, 'funciones' => $fun, 'aviso' => trim($c['aviso'] ?? ''), 'empresa' => $c['nombre'] ?? '', 'plan' => $c['plan'] ?? '', 'monto' => trim(($c['monto'] ?? '') . ' ' . ($c['moneda'] ?? '')), 'gracia' => (int) ($c['gracia'] ?? 3), 'desde' => $c['creado'] ?? '',
    'pagos' => array_map(fn($p) => ['t' => $p['t'], 'meses' => $p['meses'], 'monto' => $p['monto'] ?? '', 'ref' => $p['ref'] ?? ''], array_slice(array_reverse($c['pagos'] ?? []), 0, 12)), 'contacto_proveedor' => '', 'reportes' => array_map(fn($r) => ['fecha' => $r['fecha'] ?? '', 'monto' => $r['monto'] ?? '', 'ref' => $r['ref'] ?? '', 'estado' => $r['estado'] ?? 'pendiente', 'motivo' => $r['motivo'] ?? ''], array_slice(array_reverse($c['reportes'] ?? []), 0, 8))];
  if (($c['estado'] ?? 'activa') === 'suspendida') { $e['estado'] = 'suspendida'; $e['aviso'] = $e['aviso'] ?: 'El servicio está suspendido. Comuníquese con su proveedor.'; }
  elseif ($dias !== null && $dias < -$gracia && ($c['liberado'] ?? '') !== ($c['vence'] ?? '')) { $e['estado'] = 'vencida'; $e['aviso'] = $e['aviso'] ?: 'Su suscripción venció el ' . $vence->format('d/m/Y') . '. Realice el pago para reactivar el sistema.'; }
  elseif ($dias !== null && $dias < 0 && $dias >= -$gracia) { $e['estado'] = 'aviso'; $e['aviso'] = $e['aviso'] ?: 'Pago pendiente: su suscripción venció el ' . $vence->format('d/m/Y') . '. El sistema se bloqueará en ' . ($gracia + $dias + 1) . ' día(s).'; }
  elseif ($dias !== null && $dias >= 0 && $dias <= 7) { $e['estado'] = 'aviso'; $e['aviso'] = $e['aviso'] ?: 'Su suscripción vence el ' . $vence->format('d/m/Y') . ' (' . ($dias ? "en $dias día(s)" : 'hoy') . '). Recuerde realizar el pago.'; }
  elseif ($e['aviso'] !== '') $e['estado'] = 'aviso';
  return $e;
}
const SIMBOLOS = ['USD' => '$', 'COP' => '$', 'VES' => 'Bs', 'EUR' => '€', 'MXN' => '$', 'PEN' => 'S/', 'CLP' => '$', 'ARS' => '$', 'BRL' => 'R$', 'USDT' => '₮'];
function lic_sim(string $m): string { return SIMBOLOS[$m] ?? $m; }
/* Monto con el símbolo de la moneda: «50» → «$ 50»; «50 USD» → «$ 50»; texto libre se deja igual */
function lic_din($v, string $m = 'USD'): string {
  $s = trim((string) $v); if ($s === '') return '';
  if (preg_match('/^([0-9][0-9.,]*)\s*([A-Za-z]{3,4})?$/', $s, $x)) return lic_sim(!empty($x[2]) && isset(SIMBOLOS[strtoupper($x[2])]) ? strtoupper($x[2]) : $m) . ' ' . $x[1];
  return $s;
}
/* Campo de precio con el símbolo de la moneda a la izquierda (se actualiza al cambiar la moneda) */
function lic_pre(string $moneda, string $input): string { return '<span class="pre"><b class="sy">' . htmlspecialchars(lic_sim($moneda)) . '</b>' . $input . '</span>'; }
/* Paginación del panel: devuelve [elementos de la página, barra de navegación]. Conserva los filtros de la URL. */
function lic_pag(array $L, string $k, int $n = 15): array {
  $tot = count($L); $pages = max(1, (int) ceil($tot / $n)); $p = min(max(1, (int) ($_GET['p_' . $k] ?? 1)), $pages);
  $items = array_slice($L, ($p - 1) * $n, $n, true);
  if ($pages < 2) return [$items, ''];
  $q = $_GET; unset($q['p_' . $k]);
  $lk = fn($pp, $t, $on) => $on ? '<a class="b sm g" href="?' . h(http_build_query($q + ['p_' . $k => $pp])) . '">' . $t . '</a>' : '<span class="b sm g" style="opacity:.45">' . $t . '</span>';
  $nav = '<nav class="pgn" aria-label="' . h(lic_t('Paginación')) . '" style="display:flex;gap:10px;align-items:center;justify-content:center;margin:12px 0;flex-wrap:wrap">' . $lk($p - 1, '‹ ' . h(lic_t('Anterior')), $p > 1) . '<span class="m">' . h(lic_t('Página')) . ' ' . $p . ' ' . h(lic_t('de')) . ' ' . $pages . ' · ' . $tot . '</span>' . $lk($p + 1, h(lic_t('Siguiente')) . ' ›', $p < $pages) . '</nav>';
  return [$items, $nav];
}
function h($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
// El panel 1.5 necesita seguridad.php (verificación en dos pasos, cifrado y actualizador)
if (!is_file(__DIR__ . '/seguridad.php')) {
  http_response_code(500); header('Content-Type: text/html; charset=utf-8');
  exit('<!doctype html><meta charset="utf-8"><body style="font:16px system-ui;padding:30px;max-width:640px"><h2>Falta el archivo seguridad.php</h2><p>La actualización quedó incompleta. Suba el archivo <b>seguridad.php</b> de <b>rastreo-licencias.zip</b> a esta misma carpeta (junto a index.php) y recargue. No toque la carpeta <b>datos/</b>.</p></body>');
}
require_once __DIR__ . '/seguridad.php';


/* ---------- Idioma de los correos y avisos (el del panel: cookie rcc_lang; si no hay, el último que usó el dueño) ---------- */
function lic_idioma(): string {
  static $l = null; if ($l !== null) return $l;
  $c = (string) ($_COOKIE['rcc_lang'] ?? '');
  if (!in_array($c, ['es', 'en', 'pt'], true)) { $x = (string) (lic_leer()['idioma'] ?? 'es'); $c = in_array($x, ['es', 'en', 'pt'], true) ? $x : 'es'; }
  return $l = $c;
}
function lic_t(string $es, ...$a): string {
  static $T = null; if ($T === null) { $f = __DIR__ . '/i18n_correo.php'; $T = is_file($f) ? (array) include $f : []; }
  $l = lic_idioma(); $r = $es;
  if ($l !== 'es' && isset($T[$es])) $r = $T[$es][$l === 'en' ? 0 : 1];
  return $a ? vsprintf($r, $a) : $r;
}
/* Correo con la marca del dueño (logo, nombre y colores del panel), en una sola línea de encabezado también en el móvil */
function lic_url_base(): string { $h = preg_replace('/[^a-z0-9.\-:]/i', '', $_SERVER['HTTP_HOST'] ?? 'localhost'); return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . $h . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/') . '/'; }
function lic_correo_html(array $d, string $titulo, string $cuerpo, string $pie = '', int $ancho = 560): string {
  $P = (array) ($d['proveedor'] ?? []) + ['sistema' => 'Custodiapp']; $pn = (array) ($P['panel'] ?? []);
  $bar = lic_hex($pn['bar'] ?? '', '#16202b'); $ac = lic_hex($pn['a'] ?? '', '#f5a524'); $tx = lic_tinta($bar);
  $nm = htmlspecialchars((string) $P['sistema']); $lema = htmlspecialchars((string) ($P['lema'] ?? ''));
  $logo = !empty($P['logo']) && ($P['modo'] ?? 'ambos') !== 'texto' ? '<td class="lgc" width="1" style="padding-right:10px;vertical-align:middle"><img class="lgm" src="' . htmlspecialchars(lic_url_base() . 'logo.php') . '" alt="" style="max-height:38px;max-width:120px;display:block;border:0' . (!empty($P['fondo']) ? ';background:#fff;border-radius:6px;padding:3px 6px' : '') . '"></td>' : '';
  $nombre = ($P['modo'] ?? 'ambos') === 'logo' && $logo ? '' : '<td style="vertical-align:middle;color:' . $tx . ';font-weight:700;font-size:16px;line-height:1.2">' . $nm . ($lema !== '' ? '<div style="font-size:11px;font-weight:400;opacity:.8">' . $lema . '</div>' : '') . '</td>';
  $der = '<td align="right" style="vertical-align:middle;color:' . $tx . ';font-size:11px;opacity:.85;white-space:nowrap">' . htmlspecialchars(lic_t('Panel de licencias')) . '</td>';
  return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>@media only screen and (max-width:520px){.lgm{max-height:30px!important;max-width:72px!important}.cw{padding:12px 8px!important}.cb{padding:16px 14px!important}.hd td{font-size:13px!important}}</style></head>'
    . '<body style="margin:0;background:#eef1f4;font-family:Segoe UI,Roboto,Arial,sans-serif"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td class="cw" align="center" style="padding:24px 12px">'
    . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:' . $ancho . 'px;background:#fff;border-radius:12px;overflow:hidden;border:1px solid #d5dce3">'
    . '<tr><td style="background:' . $bar . ';padding:14px 20px;border-bottom:4px solid ' . $ac . '"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" class="hd"><tr>' . $logo . $nombre . $der . '</tr></table></td></tr>'
    . '<tr><td class="cb" style="padding:20px 22px;color:#16202b;font-size:15px;line-height:1.5"><h2 style="margin:0 0 12px;font-size:18px;line-height:1.3">' . htmlspecialchars($titulo) . '</h2>' . $cuerpo . '</td></tr>'
    . ($pie !== '' ? '<tr><td style="padding:12px 22px;background:#f4f6f8;color:#5b6876;font-size:12px">' . $pie . '</td></tr>' : '')
    . '</table></td></tr></table></body></html>';
}

/* ---------- Avisos al superadministrador (correo y Telegram) ---------- */
function lic_notif_cfg($d) { return ($d['notif'] ?? []) + ['correo_on' => true, 'tg_on' => true, 'correo' => '', 'dias' => 7, 'e_vence' => true, 'e_mora' => true, 'e_pago' => true, 'e_reporte' => true]; }
/* Redirige al instante y ejecuta $fn después de cerrar la conexión con el navegador (el envío de correos nunca bloquea la pantalla) */
function lic_diferir(callable $fn, string $url): void {
  if (function_exists('session_write_close')) @session_write_close();
  ignore_user_abort(true); header('Location: ' . $url); header('Connection: close'); header('Content-Length: 0');
  if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); } else { while (ob_get_level()) { @ob_end_flush(); } flush(); }
  @set_time_limit(60); try { $fn(); } catch (Throwable $e) {}
  exit;
}
function lic_aviso(array $d, string $evento, string $asunto, string $texto): bool {
  $N = lic_notif_cfg($d); if (empty($N['e_' . $evento])) return false;
  $P = $d['proveedor'] ?? []; $ok = false;
  $para = filter_var($N['correo'], FILTER_VALIDATE_EMAIL) ?: (filter_var($P['correo'] ?? '', FILTER_VALIDATE_EMAIL) ?: '');
  $sis = ($P['sistema'] ?? 'Custodiapp');
  if (!empty($N['correo_on']) && $para !== '') {
    $html = lic_correo_html($d, $asunto, '<div style="white-space:pre-wrap">' . htmlspecialchars($texto) . '</div>', htmlspecialchars(lic_t('Aviso automático. Puede cambiar qué avisos recibe en el panel de licencias → Avisos.')));
    try { lic_mail($d, $para, $asunto, $html); $ok = true; } catch (Throwable $e) { error_log('[licencias] ' . $e->getMessage()); }
  }
  $G = $d['msj']['tg'] ?? [];
  if (!empty($N['tg_on']) && !empty($G['token']) && !empty($G['chat']) && function_exists('lic_post')) {
    try { lic_post('https://api.telegram.org/bot' . lic_descifrar($G['token']) . '/sendMessage', http_build_query(['chat_id' => $G['chat'], 'text' => $asunto . "\n\n" . $texto]), ['Content-Type: application/x-www-form-urlencoded']); $ok = true; } catch (Throwable $e) {}
  }
  return $ok;
}
/* Recordatorios automáticos: se revisan como máximo una vez por hora cuando alguna instalación consulta la licencia o se abre el panel (no necesita cron). */
function lic_recordatorios(array &$d): bool {
  $N = lic_notif_cfg($d); if (($d['notif']['ult'] ?? 0) > time() - 3600) return false;
  $d['notif'] = ($d['notif'] ?? []) + []; $d['notif']['ult'] = time(); $cambio = true; $env = 0;
  $dias = max(1, min(30, (int) $N['dias'])); $hoy = new DateTimeImmutable('today');
  foreach ($d['clientes'] as $id => &$c) {
    if (($c['estado'] ?? 'activa') === 'suspendida' || empty($c['vence'])) continue;
    $dd = (int) $hoy->diff(new DateTimeImmutable($c['vence']))->format('%r%a'); $gr = (int) ($c['gracia'] ?? 3); $v = $c['vence']; $nom = $c['nombre'] ?? 'Cliente';
    $fv = date('d/m/Y', strtotime($v)); $monto = trim(($c['monto'] ?? '') . ' ' . ($c['moneda'] ?? ''));
    $c['avisos'] = array_slice($c['avisos'] ?? [], -40, null, true);
    if ($env >= 6) break;
    $FC = lic_fac_cfg($d);
    if (!empty($FC['auto_previa']) && $dd >= 0 && $dd <= max(1, (int) $FC['dias_previa']) && lic_fac_num_texto($c['monto'] ?? '') > 0 && filter_var($c['correo'] ?? '', FILTER_VALIDATE_EMAIL) && empty($c['avisos']['pf|' . $v])) {
      $c['avisos']['pf|' . $v] = date('c'); $fx = lic_fac_emitir($d, (string) $id, 'proforma'); if ($fx) lic_fac_enviar($d, (string) $id, $fx['n']); $env++;
    }
    if ($dd >= 0 && $dd <= $dias) {
      $k = 'pv|' . $v . '|' . ($dd <= 1 ? $dd : ($dd <= 3 ? 3 : $dias));
      if (empty($c['avisos'][$k])) {
        if (lic_aviso($d, 'vence', lic_t('Por vencer: %s', $nom), lic_t('La membresía de %s vence el %s (%s).\nMonto mensual: %s.\nContacto: %s', $nom, $fv, $dd === 0 ? lic_t('hoy') : lic_t('en %d día(s)', $dd), $monto ?: lic_t('sin definir'), trim(($c['contacto'] ?? '') . ' ' . ($c['telefono'] ?? '') . ' ' . ($c['correo'] ?? ''))))) { $c['avisos'][$k] = date('c'); $env++; } }
    } elseif ($dd < 0) {
      $k = 'mo|' . $v;
      if (empty($c['avisos'][$k])) {
        if (lic_aviso($d, 'mora', lic_t('Sin pago: %s', $nom), lic_t('%s no ha pagado: su membresía venció el %s (hace %d día(s)).\nSe bloqueará después de %d día(s) de gracia.\nMonto mensual: %s.\nContacto: %s', $nom, $fv, -$dd, $gr, $monto ?: lic_t('sin definir'), trim(($c['contacto'] ?? '') . ' ' . ($c['telefono'] ?? '') . ' ' . ($c['correo'] ?? ''))))) { $c['avisos'][$k] = date('c'); $env++; } }
      $k = 'bl|' . $v;
      if ($dd < -$gr && ($c['liberado'] ?? '') !== ($c['vence'] ?? '') && empty($c['avisos'][$k])) {
        if (lic_aviso($d, 'mora', lic_t('Sistema bloqueado: %s', $nom), lic_t('El sistema de %s quedó BLOQUEADO por falta de pago (venció el %s y pasaron los %d día(s) de gracia).', $nom, $fv, $gr))) { $c['avisos'][$k] = date('c'); $env++; } }
    }
  } unset($c);
  return $cambio;
}
/* Registra un pago y extiende el vencimiento (lo usan «Registrar pago» y la aprobación de pagos reportados por el cliente) */
function lic_registrar_pago(array &$c, int $meses, string $monto, string $ref, string $metodo, string $nota): string {
  $meses = max(1, $meses);
  $base = (!empty($c['vence']) && $c['vence'] > date('Y-m-d')) ? new DateTime($c['vence']) : new DateTime('today');
  $base->modify("+$meses month"); $c['vence'] = $base->format('Y-m-d'); $c['estado'] = 'activa'; $c['aviso'] = ''; unset($c['liberado']);
  $c['pagos'][] = ['t' => date('c'), 'meses' => $meses, 'monto' => $monto, 'ref' => $ref, 'metodo' => $metodo, 'nota' => $nota, 'hasta' => $base->format('Y-m-d')];
  return $base->format('Y-m-d');
}


/* Colores del panel (solo para este panel): color principal, barra superior y texto con contraste garantizado */
function lic_hex($v, $d) { return is_string($v) && preg_match('/^#[0-9a-f]{6}$/i', $v) ? strtolower($v) : $d; }
function lic_lum($h) { $c = array_map(function ($x) { $x = hexdec($x) / 255; return $x <= 0.03928 ? $x / 12.92 : pow(($x + 0.055) / 1.055, 2.4); }, [substr($h, 1, 2), substr($h, 3, 2), substr($h, 5, 2)]); return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2]; }
function lic_cr($a, $b) { $x = lic_lum($a) + 0.05; $y = lic_lum($b) + 0.05; return max($x, $y) / min($x, $y); }
function lic_tinta($bg) { return lic_cr($bg, '#111111') >= lic_cr($bg, '#ffffff') ? '#111111' : '#ffffff'; }
function lic_tinta_ok($ink, $bg) { return is_string($ink) && preg_match('/^#[0-9a-f]{6}$/i', $ink) && lic_cr($ink, $bg) >= 4.5; }
function lic_panel_css($Pv) {
  $c = (array) ($Pv['panel'] ?? []); if (empty($c['a'])) return '';
  $a = lic_hex($c['a'], '#f5a524'); $bar = lic_hex($c['bar'] ?? '', '#0a0c10');
  $ai = lic_tinta_ok($c['ai'] ?? '', $a) ? strtolower($c['ai']) : lic_tinta($a);
  $hi = lic_tinta_ok($c['hi'] ?? '', $bar) ? strtolower($c['hi']) : lic_tinta($bar);
  // acento legible como texto/enlace sobre el fondo oscuro del panel (#0f1218)
  $al = $a; for ($i = 0; $i < 12 && lic_cr($al, '#0f1218') < 4.5; $i++) { $al = sprintf('#%02x%02x%02x', min(255, hexdec(substr($al, 1, 2)) + 22), min(255, hexdec(substr($al, 3, 2)) + 22), min(255, hexdec(substr($al, 5, 2)) + 22)); }
  return ':root{--a:' . $a . ';--ai:' . $ai . ';--hb:' . $bar . ';--hi:' . $hi . ';--al:' . $al . '}';
}

/* Tema del panel: oscuro (por defecto), claro o automático según el dispositivo */
function lic_tema_css($Pv) {
  $m = $Pv['tema'] ?? 'oscuro'; if ($m === 'oscuro') return '';
  $L = ':root{--bg:#f3f5f8;--bg2:#ffffff;--hov:#e6ebf2;--chip:#e3e8ef;--p:#ffffff;--l:#d5dce6;--i:#16202b;--m:#586474;--w:#9a6b00;--ok:#1f8a54;--bad:#c62828}.p.activa{background:#dff3e8}.p.aviso{background:#fdf0d5}.p.vencida,.p.suspendida{background:#fbe3e3}.e{background:#fde8e8;color:#8a1c1c}.ok{background:#e1f5ea;color:#14663b}.aviso{background:#fdf0d5;color:#6b4a00}code,.cod{background:#eef1f5}nav.sbn a.salir{color:#b3261e}.k b,.k2 b{color:var(--i)}';
  return $m === 'claro' ? $L : '@media(prefers-color-scheme:light){' . $L . '}';
}
/* Termina un ingreso correcto: si el dueño activó «avisarme cada ingreso», envía el correo sin hacer esperar la entrada al panel */
function lic_ingreso_fin(array $d, string $ip): void {
  $_SESSION['ult'] = time();
  if (empty($d['seg']['aviso_ingreso'])) { header('Location: ./'); exit; }
  $dest = $d['admin']['perfil']['correo'] ?? ($d['notif']['correo'] ?? '');
  if (!filter_var($dest, FILTER_VALIDATE_EMAIL)) { header('Location: ./'); exit; }
  $ua = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120);
  lic_diferir(function () use ($d, $dest, $ip, $ua) {
    lic_mail($d, $dest, lic_t('Ingreso al panel de licencias'), lic_correo_html($d, lic_t('Ingreso al panel de licencias'), '<p style="margin:0 0 8px">' . htmlspecialchars(lic_t('Alguien ingresó a su panel de licencias.')) . '</p><p style="margin:0;font-size:13px;color:#555">' . htmlspecialchars(date('Y-m-d H:i') . ' · IP ' . $ip . ' · ' . $ua) . '</p><p style="margin:12px 0 0">' . htmlspecialchars(lic_t('Si no fue usted, cambie su clave de inmediato.')) . '</p>'));
  }, './');
}


/* ---------- Facturas: comprobante por cada pago (factura) y aviso previo al cobro (proforma) ---------- */
function lic_fac_cfg(array $d): array { return ((array) ($d['factura'] ?? [])) + ['auto_pago' => true, 'auto_previa' => true, 'dias_previa' => 7, 'prefijo' => 'F', 'prefijo_p' => 'P', 'sig' => 1, 'sig_p' => 1, 'imp_nombre' => 'IVA', 'imp' => 0, 'copia' => true, 'pie' => '']; }
function lic_fac_num_texto($v): float { return (float) str_replace(',', '.', preg_replace('/[^0-9.,]/', '', (string) $v)); }
/* Siguiente número consecutivo (F-000001 para facturas, P-000001 para proformas) */
function lic_fac_numero(array &$d, bool $previa): string {
  $F = lic_fac_cfg($d); $k = $previa ? 'sig_p' : 'sig'; $n = max(1, (int) $F[$k]); $pre = preg_replace('/[^A-Za-z0-9]/', '', (string) ($previa ? $F['prefijo_p'] : $F['prefijo'])) ?: ($previa ? 'P' : 'F');
  $F[$k] = $n + 1; $d['factura'] = $F; return $pre . '-' . str_pad((string) $n, 6, '0', STR_PAD_LEFT);
}
/* Crea y guarda (dentro de $d) el documento. $pago = el pago registrado (factura) o null (proforma del próximo período). */
function lic_fac_emitir(array &$d, string $cid, string $tipo, ?array $pago = null): ?array {
  if (!isset($d['clientes'][$cid])) return null; $c = &$d['clientes'][$cid]; $F = lic_fac_cfg($d);
  $prev = $tipo === 'proforma'; $mon = (string) ($c['moneda'] ?? 'USD');
  if ($prev) { $meses = 1; $total = lic_fac_num_texto($c['monto'] ?? ''); $desde = (string) ($c['vence'] ?? date('Y-m-d')); $x = new DateTime($desde); $x->modify('+1 month'); $hasta = $x->format('Y-m-d'); $ref = ''; $met = ''; }
  else { if (!$pago) return null; $meses = max(1, (int) ($pago['meses'] ?? 1)); $total = lic_fac_num_texto($pago['monto'] ?? ''); $hasta = (string) ($pago['hasta'] ?? ''); $x = new DateTime($hasta ?: 'today'); $x->modify("-$meses month"); $desde = $x->format('Y-m-d'); $ref = (string) ($pago['ref'] ?? ''); $met = (string) ($pago['metodo'] ?? ''); }
  $f = ['n' => lic_fac_numero($d, $prev), 'tipo' => $tipo, 't' => date('c'), 'pid' => $prev ? '' : (string) ($pago['t'] ?? ''), 'total' => round($total, 2), 'moneda' => $mon, 'meses' => $meses, 'desde' => $desde, 'hasta' => $hasta, 'ref' => $ref, 'metodo' => $met, 'plan' => (string) ($c['plan'] ?? ''), 'imp_nombre' => (string) $F['imp_nombre'], 'imp' => (float) $F['imp'], 'enviada' => '', 'a' => '', 'err' => ''];
  $c['facturas'] = array_slice(array_merge((array) ($c['facturas'] ?? []), [$f]), -200); return $f;
}
function lic_fac_buscar(array $d, string $cid, string $n): ?array { foreach ((array) ($d['clientes'][$cid]['facturas'] ?? []) as $f) if (($f['n'] ?? '') === $n) return $f; return null; }
function lic_fac_cuerpo(array $d, string $cid, array $f): string {
  $P = (array) ($d['proveedor'] ?? []) + ['nombre' => '', 'sistema' => 'Custodiapp']; $c = (array) ($d['clientes'][$cid] ?? []); $F = lic_fac_cfg($d); $prev = ($f['tipo'] ?? '') === 'proforma';
  $sim = lic_sim((string) $f['moneda']); $fm = fn($x) => h($sim . ' ' . number_format((float) $x, 2, '.', ',')); $dm = fn($s) => $s ? date('d/m/Y', strtotime((string) $s)) : '—';
  $emi = '<b style="font-size:15px">' . h(($P['razon'] ?? '') ?: ($P['nombre'] ?: $P['sistema'])) . '</b>' . (!empty($P['ident_num']) ? '<br>' . h(trim(($P['ident_tipo'] ?? '') . ' ' . $P['ident_num'])) : '') . (!empty($P['direccion']) ? '<br>' . h($P['direccion']) : '') . '<br>' . h(trim(($P['correo'] ?? '') . (!empty($P['tel']) ? ' · ' . $P['tel'] : '')));
  $cli = '<b style="font-size:15px">' . h($c['nombre'] ?? '') . '</b>' . (!empty($c['contacto']) ? '<br>' . h($c['contacto']) : '') . (!empty($c['correo']) ? '<br>' . h($c['correo']) : '') . (!empty($c['telefono']) ? '<br>' . h($c['telefono']) : '');
  $chip = $prev ? '<span style="display:inline-block;background:#fff3cd;color:#8a5a00;border-radius:99px;padding:3px 12px;font-size:12px;font-weight:700">' . h(lic_t('PENDIENTE DE PAGO')) . '</span>' : '<span style="display:inline-block;background:#d9f3e4;color:#17683f;border-radius:99px;padding:3px 12px;font-size:12px;font-weight:700">' . h(lic_t('PAGADA')) . '</span>';
  $tot = (float) $f['total']; $imp = (float) ($f['imp'] ?? 0); $base = $imp > 0 ? $tot / (1 + $imp / 100) : $tot;
  $concepto = h(lic_t('Membresía de %s', (string) $P['sistema'])) . ($f['plan'] !== '' ? ' · ' . h(lic_t('Plan %s', (string) $f['plan'])) : '') . '<br><span style="color:#5b6876;font-size:12px">' . h(lic_t('%d mes(es)', (int) $f['meses'])) . ' · ' . $dm($f['desde']) . ' → ' . $dm($f['hasta']) . '</span>';
  $th = 'style="text-align:left;padding:8px 10px;background:#f4f6f8;color:#5b6876;font-size:11px;text-transform:uppercase;letter-spacing:.04em"'; $td = 'style="padding:10px;border-bottom:1px solid #e3e8ee;vertical-align:top"';
  $filas = ($imp > 0 ? '<tr><td style="padding:4px 10px;color:#5b6876">' . h(lic_t('Subtotal')) . '</td><td align="right" style="padding:4px 10px">' . $fm($base) . '</td></tr><tr><td style="padding:4px 10px;color:#5b6876">' . h($f['imp_nombre'] . ' (' . rtrim(rtrim(number_format($imp, 2, '.', ''), '0'), '.') . '%)') . '</td><td align="right" style="padding:4px 10px">' . $fm($tot - $base) . '</td></tr>' : '')
    . '<tr><td style="padding:8px 10px;font-size:16px;font-weight:700">' . h(lic_t('Total')) . '</td><td align="right" style="padding:8px 10px;font-size:16px;font-weight:700">' . $fm($tot) . '</td></tr>';
  if ($prev) {
    $ins = trim((string) ($d['cobro']['instrucciones'] ?? ''));
    $pie = '<div style="margin-top:16px;padding:12px 14px;background:#fff8e6;border-radius:8px;font-size:13px"><b>' . h(lic_t('Fecha límite de pago: %s', $dm($f['desde']))) . '</b>' . ($ins !== '' ? '<br>' . nl2br(h($ins)) : '') . '<br><span style="color:#5b6876">' . h(lic_t('Este documento es una proforma (aviso previo al cobro). Al registrar su pago recibirá la factura.')) . '</span></div>';
  } else {
    $pie = '<div style="margin-top:16px;padding:12px 14px;background:#f4f6f8;border-radius:8px;font-size:13px">' . ($f['ref'] !== '' ? '<b>' . h(lic_t('Referencia')) . ':</b> ' . h($f['ref']) : '') . ($f['metodo'] !== '' ? ' · <b>' . h(lic_t('Método')) . ':</b> ' . h($f['metodo']) : '') . '<br><b>' . h(lic_t('Pagado el')) . ':</b> ' . $dm($f['t']) . ' · <b>' . h(lic_t('Membresía vigente hasta')) . ':</b> ' . $dm($f['hasta']) . '<br><span style="color:#5b6876">' . h(lic_t('Gracias por su pago.')) . '</span></div>';
  }
  if (trim((string) $F['pie']) !== '') $pie .= '<p style="font-size:12px;color:#5b6876;margin:12px 0 0">' . nl2br(h($F['pie'])) . '</p>';
  return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;line-height:1.5"><tr><td valign="top" style="padding-bottom:16px"><div style="font-size:11px;color:#5b6876;text-transform:uppercase;letter-spacing:.04em">' . h(lic_t('Emisor')) . '</div>' . $emi . '</td>'
    . '<td valign="top" align="right" style="padding-bottom:16px"><div style="font-size:22px;font-weight:700;line-height:1.2">' . h($prev ? lic_t('PROFORMA') : lic_t('FACTURA')) . '</div>' . h(lic_t('N.º')) . ' <b>' . h($f['n']) . '</b><br>' . h(lic_t('Fecha')) . ': ' . $dm($f['t']) . '<br>' . $chip . '</td></tr>'
    . '<tr><td colspan="2" style="padding:12px 0;border-top:1px solid #e3e8ee"><div style="font-size:11px;color:#5b6876;text-transform:uppercase;letter-spacing:.04em">' . h(lic_t('Facturado a')) . '</div>' . $cli . '</td></tr></table>'
    . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:14px;margin-top:6px"><tr><th ' . $th . '>' . h(lic_t('Concepto')) . '</th><th ' . $th . ' align="right">' . h(lic_t('Importe')) . '</th></tr><tr><td ' . $td . '>' . $concepto . '</td><td ' . $td . ' align="right">' . $fm($base) . '</td></tr></table>'
    . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:8px"><tr><td width="55%"></td><td><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px">' . $filas . '</table></td></tr></table>' . $pie;
}
/* Envía el documento al correo del contacto registrado del cliente. Devuelve true si salió. Marca el resultado en el registro. */
function lic_fac_enviar(array &$d, string $cid, string $n): bool {
  if (!isset($d['clientes'][$cid])) return false; $c = &$d['clientes'][$cid]; $idx = null;
  foreach ((array) ($c['facturas'] ?? []) as $i => $f) if (($f['n'] ?? '') === $n) { $idx = $i; break; }
  if ($idx === null) return false; $f = $c['facturas'][$idx]; $para = trim((string) ($c['correo'] ?? ''));
  if (!filter_var($para, FILTER_VALIDATE_EMAIL)) { $c['facturas'][$idx]['err'] = 'Este cliente no tiene un correo válido registrado.'; return false; }
  $P = (array) ($d['proveedor'] ?? []) + ['sistema' => 'Custodiapp']; $prev = $f['tipo'] === 'proforma';
  $tit = ($prev ? lic_t('Proforma %s', $f['n']) : lic_t('Factura %s', $f['n'])) . ' · ' . $P['sistema'];
  $html = lic_correo_html($d, $prev ? lic_t('Proforma %s', $f['n']) : lic_t('Factura %s', $f['n']), lic_fac_cuerpo($d, $cid, $f), lic_t('Documento generado por el sistema de %s.', (string) ($P['nombre'] ?: $P['sistema'])), 640);
  try {
    lic_mail($d, $para, $tit, $html, (string) ($P['correo'] ?? ''));
    $c['facturas'][$idx]['enviada'] = date('c'); $c['facturas'][$idx]['a'] = $para; $c['facturas'][$idx]['err'] = '';
    $F = lic_fac_cfg($d); $cp = trim((string) (lic_notif_cfg($d)['correo'] ?? '')) ?: (string) ($P['correo'] ?? '');
    if (!empty($F['copia']) && filter_var($cp, FILTER_VALIDATE_EMAIL) && strcasecmp($cp, $para) !== 0) { try { lic_mail($d, $cp, lic_t('Copia') . ' · ' . $tit, $html); } catch (Throwable $e) {} }
    return true;
  } catch (Throwable $e) { $c['facturas'][$idx]['err'] = mb_substr($e->getMessage(), 0, 160); return false; }
}
/* Página imprimible (Guardar como PDF desde el navegador) */
function lic_fac_pagina(array $d, string $cid, array $f, string $nonce): string {
  $html = lic_correo_html($d, ($f['tipo'] === 'proforma' ? lic_t('Proforma %s', $f['n']) : lic_t('Factura %s', $f['n'])), lic_fac_cuerpo($d, $cid, $f), '', 720);
  $bar = '<style>@media print{.np{display:none!important}body{background:#fff!important}}</style><div class="np" style="position:sticky;top:0;background:#16202b;color:#fff;padding:10px 16px;display:flex;gap:10px;align-items:center;justify-content:space-between;font:14px system-ui"><span>' . h($f['n']) . '</span><span><button id="imp" style="padding:8px 16px;border:0;border-radius:8px;background:#f5a524;color:#111;font-weight:700;cursor:pointer">' . h(lic_t('Imprimir / Guardar PDF')) . '</button></span></div><script nonce="' . $nonce . '">document.getElementById("imp").addEventListener("click",function(){window.print()})</script>';
  return preg_replace('/(<body[^>]*>)/', '$1' . str_replace('$', '\\$', $bar), $html, 1);
}

/* Ícono de la app (pantalla de inicio del celular): PNG cuadrado de 512 px, máx. 300 KB */
function lic_app_icono(string $tmp) {
  $info = @getimagesize($tmp); if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) return ['Use una imagen PNG, JPG o WEBP.'];
  if (filesize($tmp) > 4 * 1024 * 1024) return ['La imagen pesa más de 4 MB.'];
  if (!function_exists('imagecreatefromstring')) return ['Este servidor no puede procesar imágenes (falta la extensión GD).'];
  $src = @imagecreatefromstring((string) file_get_contents($tmp)); if (!$src) return ['No se pudo leer la imagen.'];
  $w = imagesx($src); $h = imagesy($src); $s = max($w, $h); $dw = max(1, (int) round($w * 512 / $s)); $dh = max(1, (int) round($h * 512 / $s));
  $dst = imagecreatetruecolor(512, 512); imagealphablending($dst, false); imagesavealpha($dst, true); imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127)); imagealphablending($dst, true);
  imagecopyresampled($dst, $src, (int) ((512 - $dw) / 2), (int) ((512 - $dh) / 2), 0, 0, $dw, $dh, $w, $h);
  ob_start(); imagepng($dst, null, 9); $b = (string) ob_get_clean();
  if (strlen($b) > 300 * 1024) return ['El ícono pesa más de 300 KB. Use una imagen más sencilla.'];
  return 'data:image/png;base64,' . base64_encode($b);
}
