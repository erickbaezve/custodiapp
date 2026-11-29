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
const LIC_VERSION = '1.9.103';
const FUNCIONES = [
  'telegram' => 'Telegram', 'whatsapp' => 'WhatsApp (compartir y API)', 'correo' => 'Envío de correos', 'estadisticas' => 'Analítica',
  'excel' => 'Descarga de Excel', 'chat' => 'Chat con custodios', 'fotos' => 'Fotos', 'archivo' => 'Archivo mensual',
  'escoltas_app' => 'Panel de custodios', 'gps' => 'GPS (reportes y equipos OwnTracks/Traccar)', 'sms' => 'SMS automáticos',
  'monitoreo' => 'Monitoreo en Vivo (mapa de camiones)', 'mapa_gps' => 'Mapa de GPS (equipos y trazabilidad)', 'tv' => 'Modo TV (pantalla de la sala)',
  'enlace_publico' => 'Seguimiento público para el cliente (enlace y QR)', 'informes_pdf' => 'Informes PDF (servicio, GPS y cumplimiento)', 'minutas' => 'Minutas de turno y asistencia',
  'dashboard' => 'Dashboard de inicio (cifras, mapa y alertas)', 'carga_detalle' => 'Detalle de la carga (peso, peligrosa, cadena de frío)', 'entrega_pactada' => 'Entrega pactada, entrega parcial y OTIF', 'alertas_gps' => 'Alertas de GPS (velocidad y desvío de ruta)', 'cumplido' => 'Cumplido de entrega (comprobante PDF para custodio, chofer y operador)',
  // 1.6.61: funciones agregadas después (los clientes que ya tienen licencia las conservan hasta que se edite su ficha)
  'visitantes' => 'Panel de destinatarios (usuarios que ven sus servicios)', 'bot' => 'Bot de consultas por WhatsApp y Telegram',
  'api_externa' => 'API para clientes externos y webhooks',
  // 1.6.85
  'plantillas' => 'Plantilla de interfaz «Moderna»', 'auditoria' => 'Auditoría verificable (sellos encadenados contra alteraciones)',
  // 1.9.0: funciones nuevas que ahora también se activan o desactivan por cliente
  'push' => 'Notificaciones push a custodios y choferes', 'difusion' => 'Difusión por correo y Telegram (listas y campañas)', 'centro_seguridad' => 'Centro de seguridad (sesiones abiertas, integridad y alertas)',
  'wa_crm' => 'CRM de WhatsApp (bandeja de conversaciones, etiquetas y asignación)',
  // 1.9.67: funciones agregadas entre 1.9.51 y 1.9.66 (los clientes con licencia anterior las conservan hasta que se edite su ficha)
  'manifiesto' => 'Manifiesto de carga (artículos, cantidades y pesos)', 'escaner' => 'Escáner de guía y precinto con la cámara',
  'navegacion' => 'Navegación GPS para custodios y choferes (rutas alternas y mapa que gira)', 'convoy' => 'Convoy (un reporte para todos los camiones y aprobación de una vez)',
  'portal_cliente' => 'Portal del cliente (pedir servicios y descargar cumplidos)', 'geocercas' => 'Geocercas (zonas de riesgo y prohibidas con alertas)',
  'recorrido' => 'Reproducción del recorrido del servicio', 'flota' => 'Flota: mantenimiento y gastos de los camiones',
  'permisos' => 'Permisos por operador (qué puede hacer cada uno)', 'telemetria' => 'Telemetría de rastreadores (combustible, temperatura, puertas y odómetro)',
];
// Agrupación visual de las funciones (para planes, precios y fichas de cliente)
const FUNCIONES_GRUPOS = [
  'Operación' => ['escoltas_app', 'fotos', 'carga_detalle', 'manifiesto', 'escaner', 'cumplido', 'minutas', 'convoy', 'entrega_pactada', 'archivo', 'flota'],
  'Comunicación' => ['correo', 'telegram', 'whatsapp', 'sms', 'chat', 'push', 'difusion', 'wa_crm', 'bot'],
  'Rastreo y GPS' => ['navegacion', 'monitoreo', 'gps', 'mapa_gps', 'geocercas', 'recorrido', 'alertas_gps', 'telemetria'],
  'Análisis y reportes' => ['dashboard', 'estadisticas', 'excel', 'informes_pdf'],
  'Sala de control y cliente final' => ['tv', 'enlace_publico', 'visitantes', 'portal_cliente', 'api_externa'],
  'Marca y seguridad' => ['centro_seguridad', 'permisos', 'plantillas', 'auditoria'],
];
const MONEDAS = ['USD' => 'Dólar (USD)', 'COP' => 'Peso colombiano (COP)', 'VES' => 'Bolívar (VES)', 'EUR' => 'Euro (EUR)', 'MXN' => 'Peso mexicano (MXN)', 'PEN' => 'Sol (PEN)', 'CLP' => 'Peso chileno (CLP)', 'ARS' => 'Peso argentino (ARS)', 'BRL' => 'Real (BRL)', 'USDT' => 'USDT'];
// Planes de referencia (el superadministrador puede marcar o desmarcar funciones para armar uno a medida)
// 1.9.0: planes redistribuidos (pedido del dueño: Empresarial era casi igual a Total). Cada plan suma funciones al anterior.
// 1.9.67: se reparten las 10 funciones nuevas según a quién le sirven (y con eso se justifica el precio de cada plan):
//   Básico 11 (operar sin papel) · Profesional 24 (+13: sala de control en vivo) · Empresarial 34 (+10: GPS y flota) · Total 41 (+7: integraciones y auditoría).
const PLAN_BASICO = ['correo', 'fotos', 'escoltas_app', 'excel', 'dashboard', 'minutas', 'enlace_publico', 'cumplido', 'carga_detalle', 'manifiesto', 'escaner'];
const PLAN_PROFESIONAL = [...PLAN_BASICO, 'telegram', 'whatsapp', 'chat', 'push', 'estadisticas', 'informes_pdf', 'monitoreo', 'visitantes', 'archivo', 'centro_seguridad', 'navegacion', 'convoy', 'portal_cliente'];
const PLAN_EMPRESARIAL = [...PLAN_PROFESIONAL, 'gps', 'mapa_gps', 'sms', 'entrega_pactada', 'difusion', 'wa_crm', 'geocercas', 'recorrido', 'flota', 'permisos'];
const PLANES = [
  'Básico' => PLAN_BASICO,
  'Profesional' => PLAN_PROFESIONAL,
  'Empresarial' => PLAN_EMPRESARIAL,
  'Total' => ['*'], // además de Empresarial: Modo TV, plantilla «Moderna», alertas de GPS, telemetría, bot de consultas, API externa y auditoría verificable
];
// 1.9.67: para quién es cada plan y por qué cuesta lo que cuesta (se muestra en Planes y precios)
const PLANES_INFO = [
  'Básico' => ['Para empresas pequeñas que empiezan a dejar el papel y el WhatsApp suelto.', 'Custodios reportan con fotos, guía y precinto escaneados y manifiesto de carga; el cliente recibe el correo y el enlace de seguimiento, y el cumplido sale en PDF firmado. Reemplaza planillas y llamadas.'],
  'Profesional' => ['Para empresas con sala de control que atiende varios servicios a la vez.', 'Suma el monitoreo en vivo, el chat con custodios, Telegram y WhatsApp, avisos push, informes PDF y analítica, la navegación GPS con rutas alternas, el convoy y el portal donde el cliente pide servicios. Ahorra horas de operador por turno y le da al cliente una vista propia.'],
  'Empresarial' => ['Para empresas con flota propia y rastreadores GPS.', 'Suma los equipos GPS y su mapa, geocercas, reproducción del recorrido, entrega pactada y OTIF, SMS, difusión, CRM de WhatsApp, mantenimiento y gastos de la flota y permisos por operador. Controla el riesgo y el costo de cada camión.'],
  'Total' => ['Para operaciones grandes o que se integran con otros sistemas.', 'Todo lo anterior más la telemetría de los rastreadores, las alertas de velocidad y desvío, el Modo TV de la sala, el bot de consultas, la API y webhooks para sistemas externos, la auditoría verificable y la plantilla «Moderna».'],
];
function lic_dominio($d) { $d = strtolower(trim((string) $d)); $d = preg_replace('#^https?://#', '', $d); $d = preg_replace('#[/:].*$#', '', $d); return preg_replace('/^www\./', '', $d); }
// Bloqueo exclusivo durante toda la petición (lectura → modificación → escritura): evita que dos consultas simultáneas se pisen.
function lic_bloquear() {
  // 1.7.6 (auditoría externa): si no se puede bloquear, la operación se detiene (antes seguía sin bloqueo y dos escrituras podían pisarse)
  static $fh = null; if ($fh) return;
  if (!is_dir(dirname(LIC_DATOS))) @mkdir(dirname(LIC_DATOS), 0750, true);
  $fh = @fopen(LIC_DATOS . '.lock', 'c');
  if (!$fh) { http_response_code(503); header('Retry-After: 5'); exit('El panel no pudo bloquear sus datos (permiso de escritura en licencias/datos). Intente de nuevo.'); }
  for ($i = 0; $i < 100; $i++) { if (flock($fh, LOCK_EX | LOCK_NB)) return; usleep(50000); }
  if (!flock($fh, LOCK_EX)) { http_response_code(503); exit('El panel está ocupado. Intente de nuevo.'); }
}
/* 1.6.59: datos del desarrollador prellenados en el asistente. Edite licencias/desarrollador.json una vez y viajan en cada instalación del panel. */
function lic_desarrollador_def(): array {
  static $c = null; if ($c !== null) return $c;
  $c = ['nombre' => 'Erick Baez', 'sistema' => 'Custodiapp', 'lema' => 'Control en cada kilómetro'];
  $f = __DIR__ . '/desarrollador.json';
  if (is_file($f)) { $j = json_decode((string) file_get_contents($f), true); if (is_array($j)) foreach ($j as $k => $v) if (is_string($v) && trim($v) !== '' && preg_match('/^[a-z_]{2,20}$/', (string) $k)) $c[$k] = mb_substr(trim($v), 0, 300); }
  return $c;
}
function lic_leer() {
  lic_bloquear(); // 1.7.6: toda petición que lee los datos queda bloqueada hasta terminar (lectura → cambio → escritura sin pisarse)
  if (!is_file(LIC_DATOS)) return ['admin' => null, 'clientes' => [], 'intentos' => []];
  $raw = (string) file_get_contents(LIC_DATOS); if (str_starts_with($raw, LIC_PREF)) $raw = substr($raw, strlen(LIC_PREF));
  $j = json_decode($raw, true);
  $j = is_array($j) ? $j + ['admin' => null, 'clientes' => [], 'intentos' => []] : ['admin' => null, 'clientes' => [], 'intentos' => []];
  // 1.6.59: mientras no se termine el asistente, los datos del desarrollador vienen ya escritos (licencias/desarrollador.json); no pisa lo que ya se guardó
  if (empty($j['setup_hecho'])) foreach (lic_desarrollador_def() as $k => $v) if (!isset($j['proveedor'][$k]) || $j['proveedor'][$k] === '') $j['proveedor'][$k] = $v;
  return $j;
}
function lic_guardar($d) {
  // 1.7.6: escritura temporal comprobada; si falla no se toca el archivo bueno. Se deja una copia del anterior (.bak).
  lic_bloquear();
  $json = json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
  if ($json === false) throw new RuntimeException('No se pudieron preparar los datos del panel para guardar.');
  $tmp = substr(LIC_DATOS, 0, -4) . '.tmp-' . bin2hex(random_bytes(4)) . '.php'; /* terminan en .php con el prefijo de salida: aunque el servidor no lea .htaccess, no se pueden descargar */ $txt = LIC_PREF . $json;
  if (@file_put_contents($tmp, $txt, LOCK_EX) !== strlen($txt)) { @unlink($tmp); throw new RuntimeException('No se pudieron guardar los datos del panel (espacio o permisos en licencias/datos).'); }
  @chmod($tmp, 0600);
  $bak = substr(LIC_DATOS, 0, -4) . '.bak.php'; if (is_file(LIC_DATOS)) @copy(LIC_DATOS, $bak);
  if (!@rename($tmp, LIC_DATOS)) { @unlink($tmp); throw new RuntimeException('No se pudo reemplazar el archivo de datos del panel.'); }
  @chmod(LIC_DATOS, 0600); if (is_file($bak)) @chmod($bak, 0600);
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
function lic_contactos_guardar($L) { lic_bloquear(); /* 1.7.6 */ $f = dirname(LIC_DATOS) . '/contactos.php'; file_put_contents($f, LIC_PREF . json_encode(array_slice(array_values($L), 0, 1000), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX); @chmod($f, 0600); }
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
/* 1.9.19: escribe la clave pública de este panel en lib/licencia_pub.php dentro del ZIP de la actualización. Así cada instalación
   solo acepta licencias firmadas por este panel (la clave de licencia de un cliente ya no basta para fabricar una respuesta). */
function lic_zip_fijar_pub(string $bytes): string {
  $par = lic_par(); if (!$par || !class_exists('ZipArchive')) return $bytes;
  $tmp = tempnam(sys_get_temp_dir(), 'rccz'); file_put_contents($tmp, $bytes); $z = new ZipArchive(); $hecho = 0;
  if ($z->open($tmp) === true) {
    for ($i = 0; $i < $z->numFiles; $i++) { $n = (string) $z->getNameIndex($i);
      if (preg_match('#(^|/)lib/licencia_pub\.php$#', $n) && $z->locateName(substr($n, 0, -strlen('licencia_pub.php')) . 'licencia.php') !== false) { $nombres[] = $n; } }
    foreach ($nombres ?? [] as $n) { $z->addFromString($n, "<?php\n/* Clave pública del panel de licencias (la escribió el panel al publicar). */\nreturn '" . base64_encode($par['pk']) . "';\n"); $hecho++; }
    $z->close();
  }
  $o = $hecho ? (string) file_get_contents($tmp) : $bytes; @unlink($tmp); return $o;
}
/* 1.9.24: licencia vitalicia firmada (la verifica la instalación sin consultar el panel) */
function lic_b64u($s) { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function lic_vit_emitir(array $c): string {
  $par = lic_par(); if (!$par) return '';
  $off = []; foreach (FUNCIONES as $k => $_) if (isset($c['funciones'][$k]) && !$c['funciones'][$k]) $off[] = $k;
  $body = json_encode(['t' => 'vit', 'v' => 1, 'emp' => (string) ($c['nombre'] ?? ''), 'dom' => lic_dominio($c['dominio_fijo'] ?? ''), 'off' => $off, 'em' => date('Y-m-d'), 'n' => bin2hex(random_bytes(4))], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  return 'VIT-' . lic_b64u($body) . '.' . lic_b64u(sodium_crypto_sign_detached($body, $par['sk']));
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
  if (($c['tipo'] ?? '') === 'vitalicia') { $e['plan'] = 'Vitalicia'; $e['vence'] = ''; $e['dias'] = null; if (($c['estado'] ?? '') === 'suspendida') { $e['estado'] = 'suspendida'; } return $e; } // 1.9.24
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
if (function_exists('lic_datos_proteger')) lic_datos_proteger(); // 1.7.4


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
function lic_url_base(): string { $h = function_exists('lic_host') ? lic_host() : preg_replace('/[^a-z0-9.\-:]/i', '', $_SERVER['HTTP_HOST'] ?? 'localhost'); return ((function_exists('lic_https') ? lic_https() : (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')) ? 'https' : 'http') . '://' . $h . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/') . '/'; }
function lic_contraste_claro(string $hex): bool { $c = ltrim($hex, '#'); if (strlen($c) !== 6) return false; return (hexdec(substr($c, 0, 2)) * 299 + hexdec(substr($c, 2, 2)) * 587 + hexdec(substr($c, 4, 2)) * 114) / 1000 > 150; }
/* 1.9.79: mismo diseño que los correos del sistema: tarjeta blanca con franja del color del panel, ícono y etiqueta según el tono
   (info azul, ok verde, alerta rojo), título, datos en tarjetas de dos columnas que se apilan en el celular, código dígito por dígito
   y pie oscuro con el nombre del sistema. Modo claro y oscuro: lic_mail agrega las reglas del tema oscuro (lic_oscuro.php).
   $o: tono, etiqueta, filas [[dato, valor]…], codigo, vence (texto bajo el código). */
function lic_correo_html(array $d, string $titulo, string $cuerpo, string $pie = '', int $ancho = 560, array $o = []): string {
  $P = (array) ($d['proveedor'] ?? []) + ['sistema' => 'Custodiapp']; $pn = (array) ($P['panel'] ?? []);
  $bar = lic_hex($pn['bar'] ?? '', '#16202b'); $ac = lic_hex($pn['a'] ?? '', '#f5a524'); $tx = lic_tinta($bar); $e = fn($x) => htmlspecialchars((string) $x, ENT_QUOTES, 'UTF-8');
  $DS = (array) ($d['correosDis'] ?? []); $dis = in_array($DS['dis'] ?? '', ['tarjetas', 'franja', 'minimal'], true) ? $DS['dis'] : 'tarjetas'; $ac = lic_hex($DS['color'] ?? '', $ac); // 1.9.80: diseño y color («Correos»)
  $nm = $e($P['sistema']); $lema = $e($P['lema'] ?? '');
  $T = ['alerta' => ['#fbe4e2', '#b3261e', lic_t('AVISO IMPORTANTE'), '!'], 'ok' => ['#e3f3ea', '#1f7a4d', lic_t('LISTO'), '&#10003;'], 'info' => ['#e5eefa', '#1d5fa8', lic_t('NOTIFICACIÓN'), 'i']];
  [$cbg, $cfg, $etq, $ico] = $T[$o['tono'] ?? 'info'] ?? $T['info']; if (isset($o['etiqueta'])) $etq = (string) $o['etiqueta'];
  $logo = !empty($P['logo']) && ($P['modo'] ?? 'ambos') !== 'texto' ? '<td class="lgc" width="1" style="padding-right:12px;vertical-align:middle"><img class="lgm lg" src="' . $e(lic_url_base() . 'logo.php' . (!empty($P['logo_claro']) ? '?c=1' : '')) . '" alt="" style="max-height:40px;max-width:130px;display:block;border:0;background-color:#ffffff;border-radius:6px"></td>' : '';
  $nombre = ($P['modo'] ?? 'ambos') === 'logo' && $logo ? '' : '<td style="vertical-align:middle"><div style="font-size:17px;font-weight:bold;line-height:1.2;color:#16202b">' . $nm . '</div>' . ($lema !== '' ? '<div style="font-size:12px;color:#5b6876;margin-top:2px">' . $lema . '</div>' : '') . '</td>';
  $der = '<td align="right" style="vertical-align:middle;color:#5b6876;font-size:11px;white-space:nowrap">' . $e(lic_t('Panel de licencias')) . '</td>';
  $fu = ['alerta' => '#b3261e', 'ok' => '#1f7a4d', 'info' => '#1d5fa8'][$o['tono'] ?? 'info'] ?? '#1d5fa8';
  if ($dis === 'franja') $hero = '<tr><td style="padding:0"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse"><tr><td class="ep" style="background-color:' . $fu . ';padding:18px 24px"><div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:#ffffff">' . $e($etq) . '</div><div class="eh" style="font-size:22px;font-weight:bold;line-height:1.25;color:#ffffff;padding-top:3px">' . $e($titulo) . '</div></td></tr></table></td></tr><tr><td style="height:10px;font-size:0;line-height:0">&nbsp;</td></tr>';
  elseif ($dis === 'minimal') $hero = '<tr><td class="ep" style="padding:22px 24px 4px"><div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:' . $cfg . '">' . $e($etq) . '</div><div class="eh" style="font-size:22px;font-weight:bold;line-height:1.25;color:#16202b;padding-top:4px">' . $e($titulo) . '</div><div style="width:40px;height:3px;background-color:' . $ac . ';margin-top:10px;font-size:0;line-height:0">&nbsp;</div></td></tr>';
  else $hero = '<tr><td class="ep" style="padding:22px 24px 6px"><table role="presentation" cellpadding="0" cellspacing="0" style="border-collapse:collapse"><tr><td width="56" valign="middle" style="padding-right:14px"><table cellpadding="0" cellspacing="0" style="border-collapse:separate"><tr><td width="44" height="44" align="center" valign="middle" style="width:44px;height:44px;padding:0;vertical-align:middle;border-radius:22px;background-color:' . $cfg . ';color:#ffffff;text-align:center;font:bold 24px/1 Arial,Helvetica,sans-serif">' . $ico . '</td></tr></table></td>'
    . '<td valign="middle"><div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:' . $cfg . '">' . $e($etq) . '</div><div class="eh" style="font-size:22px;font-weight:bold;line-height:1.25;color:#16202b;padding-top:2px">' . $e($titulo) . '</div></td></tr></table></td></tr>';
  $cod = '';
  if (isset($o['codigo']) && (string) $o['codigo'] !== '') { $dg = '';
    foreach (preg_split('//u', (string) $o['codigo'], -1, PREG_SPLIT_NO_EMPTY) as $ix => $c) $dg .= ($ix ? '<td style="width:6px;font-size:0;line-height:0">&nbsp;</td>' : '') . '<td width="40" height="52" align="center" valign="middle" style="width:40px;height:52px;padding:0;border:2px solid #16202b;border-radius:10px;text-align:center;vertical-align:middle;font:bold 26px/1 Arial,Helvetica,sans-serif;color:#16202b;background-color:#ffffff">' . $e($c) . '</td>'; // 1.9.80: centrado en cualquier programa de correo
    $cod = '<div style="margin:16px 0 4px;background-color:#f3f5f8;border-radius:12px;padding:16px 8px;text-align:center"><div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:#5b6876;padding-bottom:10px">' . $e(lic_t('SU CÓDIGO')) . '</div><table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 auto;border-collapse:separate"><tr>' . $dg . '</tr></table><div style="padding-top:12px;font-size:12px;color:#5b6876">' . $e(lic_t('Para copiarlo, mantenga presionado el código:')) . '</div><div style="padding-top:4px;font:bold 22px/1.3 Consolas,Menlo,monospace;letter-spacing:3px;color:#16202b;-webkit-user-select:all;user-select:all">' . $e((string) $o['codigo']) . '</div>'
      . (!empty($o['vence']) ? '<div style="margin-top:12px"><span style="display:inline-block;background-color:#fdf0d6;color:#8a5a00;font-size:12px;font-weight:bold;padding:5px 12px;border-radius:999px">' . $e($o['vence']) . '</span></div>' : '') . '</div>'; }
  $tab = ''; if ($dis === 'minimal') foreach ((array) ($o['filas'] ?? []) as $f) $tab .= '<tr><td style="padding:9px 0;border-bottom:1px solid #e6eaef;font-size:13px;color:#5b6876;width:40%;vertical-align:top">' . $e($f[0]) . '</td><td style="padding:9px 0;border-bottom:1px solid #e6eaef;font-size:14px;font-weight:bold;color:#16202b;word-break:break-word">' . $e($f[1]) . '</td></tr>';
  else foreach (array_chunk((array) ($o['filas'] ?? []), 2) as $par) { $tab .= '<tr>'; foreach ($par as $f) $tab .= '<td class="ec" width="50%" valign="top" style="padding:4px"><div style="background-color:#f3f5f8;border-radius:10px;padding:10px 12px"><div style="font-size:11px;letter-spacing:.5px;color:#5b6876;text-transform:uppercase">' . $e($f[0]) . '</div><div style="font-size:15px;font-weight:bold;color:#16202b;padding-top:2px;word-break:break-word">' . $e($f[1]) . '</div></div></td>'; if (count($par) < 2) $tab .= '<td class="ec" width="50%"></td>'; $tab .= '</tr>'; }
  if ($tab !== '') $tab = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:14px;border-collapse:collapse;table-layout:fixed">' . $tab . '</table>';
  return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light dark"><meta name="supported-color-schemes" content="light dark"><style>@media only screen and (max-width:560px){.lgm{max-height:30px!important;max-width:80px!important}.cw{padding:10px 4px!important}.ep{padding-left:16px!important;padding-right:16px!important}.ec{display:block!important;width:100%!important;box-sizing:border-box}.eh{font-size:20px!important}}</style></head>'
    . '<body style="margin:0;background-color:#eef1f5;font-family:Arial,Helvetica,sans-serif"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#eef1f5"><tr><td class="cw" align="center" style="padding:20px 8px">'
    . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:' . max($ancho, 600) . 'px;background-color:#ffffff;border-radius:14px;overflow:hidden;border-collapse:separate;border-top:5px solid ' . $ac . '">'
    . '<tr><td class="ep" style="padding:14px 20px;border-bottom:4px solid ' . $ac . '"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>' . $logo . $nombre . $der . '</tr></table></td></tr>'
    . $hero
    . '<tr><td class="ep" style="padding:8px 24px 22px;font-size:15px;line-height:1.55;color:#16202b">' . $cuerpo . $cod . $tab . '</td></tr>'
    . '<tr><td class="ep" style="background-color:' . $bar . ';color:' . $tx . ';padding:16px 24px;font-size:12px;line-height:1.6"><b style="color:' . $tx . ';font-size:14px">' . $nm . '</b>' . ($pie !== '' ? '<div style="margin-top:6px;color:' . $tx . ';opacity:.85">' . $pie . '</div>' : '') . '</td></tr>'
    . '</table></td></tr></table></body></html>';
}

/* ---------- 1.9.80: correos editables del panel («Correos»): textos es/en/pt, activar/desactivar, copias y diseño ----------
   $d['correosTx'][clave] = {on, cc[], es:{asunto,etiqueta,titulo,texto}, en:{…}, pt:{…}}; $d['correosDis'] = {dis, color}.
   Solo texto (se escapa al armar el correo) con largo máximo. El código para ingresar no se apaga ni lleva copias. */
const LIC_CE_LARGO = ['asunto' => 150, 'etiqueta' => 40, 'titulo' => 120, 'texto' => 1500];
function lic_ce_cat(): array {
  $avi = fn($n) => ['nombre' => $n, 'apagar' => true, 'copias' => true, 'vars' => ['asunto', 'detalle', 'sistema'], 'asunto' => ['{asunto}', '{asunto}', '{asunto}'], 'etiqueta' => ['NOTIFICACIÓN', 'NOTIFICATION', 'NOTIFICAÇÃO'], 'titulo' => ['{asunto}', '{asunto}', '{asunto}'], 'texto' => ['{detalle}', '{detalle}', '{detalle}']];
  return [
    'codigo' => ['nombre' => ['Código para ingresar al panel', 'Code to sign in to the panel', 'Código para entrar no painel'], 'apagar' => false, 'copias' => false, 'vars' => ['codigo', 'fecha', 'ip', 'sistema'],
      'asunto' => ['Código para ingresar al panel de licencias', 'Code to sign in to the license panel', 'Código para entrar no painel de licenças'], 'etiqueta' => ['CÓDIGO DE SEGURIDAD', 'SECURITY CODE', 'CÓDIGO DE SEGURANÇA'],
      'titulo' => ['Código para ingresar al panel de licencias', 'Code to sign in to the license panel', 'Código para entrar no painel de licenças'], 'texto' => ['Hola. Este es su código para ingresar al panel de licencias:', 'Hello. This is your code to sign in to the license panel:', 'Olá. Este é seu código para entrar no painel de licenças:']],
    'ingreso' => ['nombre' => ['Ingreso al panel', 'Panel sign-in', 'Acesso ao painel'], 'apagar' => true, 'copias' => true, 'vars' => ['fecha', 'ip', 'equipo', 'sistema'],
      'asunto' => ['Ingreso al panel de licencias', 'Sign-in to the license panel', 'Acesso ao painel de licenças'], 'etiqueta' => ['AVISO DE SEGURIDAD', 'SECURITY NOTICE', 'AVISO DE SEGURANÇA'], 'titulo' => ['Ingreso al panel de licencias', 'Sign-in to the license panel', 'Acesso ao painel de licenças'],
      'texto' => ['Alguien ingresó a su panel de licencias. Si no fue usted, cambie su clave de inmediato.', 'Someone signed in to your license panel. If it was not you, change your password right away.', 'Alguém entrou no seu painel de licenças. Se não foi você, troque sua senha imediatamente.']],
    'aviso_vence' => $avi(['Aviso: cliente por vencer', 'Notice: client about to expire', 'Aviso: cliente perto de vencer']),
    'aviso_mora' => $avi(['Aviso: cliente sin pago o bloqueado', 'Notice: unpaid or blocked client', 'Aviso: cliente sem pagamento ou bloqueado']),
    'aviso_pago' => $avi(['Aviso: pago registrado', 'Notice: payment recorded', 'Aviso: pagamento registrado']),
    'aviso_reporte' => $avi(['Aviso: pago reportado por un cliente', 'Notice: payment reported by a client', 'Aviso: pagamento informado por um cliente']),
    'contacto' => ['nombre' => ['Solicitud de contacto', 'Contact request', 'Solicitação de contato'], 'apagar' => true, 'copias' => true, 'vars' => ['motivo', 'nombre', 'empresa', 'sistema'],
      'asunto' => ['Contacto: {motivo} · {empresa}', 'Contact: {motivo} · {empresa}', 'Contato: {motivo} · {empresa}'], 'etiqueta' => ['CONTACTO', 'CONTACT', 'CONTATO'], 'titulo' => ['Nueva solicitud de contacto · {sistema}', 'New contact request · {sistema}', 'Nova solicitação de contato · {sistema}'], 'texto' => ['', '', '']],
    'factura' => ['nombre' => ['Factura o proforma al cliente', 'Invoice or proforma to the client', 'Fatura ou proforma ao cliente'], 'apagar' => false, 'copias' => true, 'vars' => ['numero', 'cliente', 'sistema'],
      'asunto' => ['{numero} · {sistema}', '{numero} · {sistema}', '{numero} · {sistema}'], 'etiqueta' => ['DOCUMENTO', 'DOCUMENT', 'DOCUMENTO'], 'titulo' => ['{numero}', '{numero}', '{numero}'], 'texto' => ['', '', '']],
    'prueba' => ['nombre' => ['Prueba de correo del panel', 'Panel email test', 'Teste de e-mail do painel'], 'apagar' => false, 'copias' => false, 'vars' => ['sistema'],
      'asunto' => ['Prueba de correo · Panel de licencias', 'Email test · License panel', 'Teste de e-mail · Painel de licenças'], 'etiqueta' => ['LISTO', 'DONE', 'PRONTO'], 'titulo' => ['Prueba de correo', 'Email test', 'Teste de e-mail'],
      'texto' => ['Si usted lee esto, el correo de salida del panel funciona correctamente.', 'If you can read this, the panel outgoing email works correctly.', 'Se você está lendo isto, o e-mail de saída do painel funciona corretamente.']],
  ];
}
function lic_ce_ix(): int { return ['en' => 1, 'pt' => 2][lic_idioma()] ?? 0; }
function lic_ce_item(array $d, string $k): array { $x = $d['correosTx'][$k] ?? []; return is_array($x) ? $x : []; }
function lic_ce_on(array $d, string $k): bool { $C = lic_ce_cat(); if (isset($C[$k]) && empty($C[$k]['apagar'])) return true; return (lic_ce_item($d, $k)['on'] ?? true) !== false; }
function lic_ce_cc(array $d, string $k): array { $C = lic_ce_cat(); if (isset($C[$k]) && empty($C[$k]['copias'])) return []; $o = []; foreach ((array) (lic_ce_item($d, $k)['cc'] ?? []) as $m) { $m = strtolower(trim((string) $m)); if (filter_var($m, FILTER_VALIDATE_EMAIL) && !in_array($m, $o, true)) $o[] = $m; if (count($o) >= 5) break; } return $o; }
/* texto de un campo: el escrito por usted o el original (o $def si se da), con las variables reemplazadas */
function lic_ce(array $d, string $k, string $campo, array $vars = [], ?string $def = null): string {
  $C = lic_ce_cat(); $ix = lic_ce_ix(); $L = ['es', 'en', 'pt'][$ix]; $x = lic_ce_item($d, $k);
  $v = is_array($x[$L] ?? null) ? trim((string) ($x[$L][$campo] ?? '')) : '';
  $v = $v !== '' ? mb_substr(str_replace(["\r\n", "\r"], "\n", $v), 0, LIC_CE_LARGO[$campo] ?? 300) : ($def ?? (string) ($C[$k][$campo][$ix] ?? ''));
  if ($campo !== 'texto') $v = str_replace("\n", ' ', $v);
  $r = []; foreach ($vars as $a => $b) $r['{' . $a . '}'] = (string) $b; return strtr($v, $r);
}
function lic_ce_html(string $t): string { $o = ''; foreach (preg_split("/\n{2,}/", trim($t)) as $p) if (trim($p) !== '') $o .= '<p style="margin:0 0 8px">' . nl2br(htmlspecialchars(trim($p), ENT_QUOTES, 'UTF-8')) . '</p>'; return $o; }
/* envía si está activo y manda las copias aparte */
function lic_mail_ce(array $d, string $k, string $para, string $asunto, string $html, string $responder = '', string $nombre = ''): bool {
  if (!lic_ce_on($d, $k)) return false;
  lic_mail($d, $para, $asunto, $html, $responder, $nombre);
  foreach (lic_ce_cc($d, $k) as $cc) if (strcasecmp($cc, $para) !== 0) { try { lic_mail($d, $cc, $asunto, $html, $responder, $nombre); } catch (Throwable $e) { error_log('[licencias] copia: ' . $e->getMessage()); } }
  return true;
}

/* vista previa de un correo del panel con datos de ejemplo y los textos guardados */
function lic_ce_vista(array $d, string $k): string {
  $sis = (string) (($d['proveedor'] ?? [])['sistema'] ?? 'Custodiapp'); $v = ['codigo' => '481920', 'fecha' => date('d/m/Y h:i a'), 'ip' => '181.55.10.4', 'equipo' => 'Android · Chrome', 'sistema' => $sis, 'asunto' => lic_t('Por vencer: %s', 'Transportes Ejemplo'),
    'detalle' => lic_t("La membresía de %s vence el %s (%s).\nMonto mensual: %s.\nContacto: %s", 'Transportes Ejemplo', date('d/m/Y', time() + 3 * 86400), lic_t('en %d día(s)', 3), '50 USD', 'contacto@ejemplo.com'), 'motivo' => 'Cotización', 'nombre' => 'Ana Ejemplo', 'empresa' => 'Transportes Ejemplo', 'numero' => lic_t('Factura %s', 'F-0001'), 'cliente' => 'Transportes Ejemplo'];
  $tono = ['codigo' => 'info', 'ingreso' => 'alerta', 'aviso_mora' => 'alerta', 'aviso_pago' => 'ok', 'prueba' => 'ok'][$k] ?? 'info';
  $o = ['tono' => $tono]; $et = lic_ce($d, $k, 'etiqueta', $v); if ($et !== '') $o['etiqueta'] = $et;
  if ($k === 'codigo') $o += ['codigo' => '481920', 'vence' => lic_t('Vence en 5 minutos'), 'filas' => [[lic_t('Fecha y hora'), $v['fecha']], [lic_t('Dirección IP'), $v['ip']]]];
  elseif ($k === 'ingreso') $o['filas'] = [[lic_t('Fecha y hora'), $v['fecha']], [lic_t('Dirección IP'), $v['ip']], [lic_t('Equipo'), $v['equipo']]];
  elseif ($k === 'contacto') $o['filas'] = [[lic_t('Nombre'), $v['nombre']], [lic_t('Empresa'), $v['empresa']], [lic_t('Motivo'), $v['motivo']]];
  elseif ($k === 'factura') $o['filas'] = [[lic_t('Cliente'), $v['cliente']], [lic_t('Total'), '50,00 USD']];
  $tx = lic_ce($d, $k, 'texto', $v);
  $cu = strpos($k, 'aviso_') === 0 ? '<div style="white-space:pre-wrap">' . htmlspecialchars($tx) . '</div>' : lic_ce_html($tx);
  return lic_correo_html($d, lic_ce($d, $k, 'titulo', $v), $cu, '', 560, $o);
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
    $tono = ['mora' => 'alerta', 'pago' => 'ok'][$evento] ?? 'info';
    $ck = 'aviso_' . $evento; $vA = ['asunto' => $asunto, 'detalle' => $texto, 'sistema' => (string) $sis]; // 1.9.80: textos editables («Correos»)
    $asunto = lic_ce($d, $ck, 'asunto', $vA); $et = lic_ce($d, $ck, 'etiqueta', $vA);
    $html = lic_correo_html($d, lic_ce($d, $ck, 'titulo', $vA), '<div style="white-space:pre-wrap">' . htmlspecialchars(lic_ce($d, $ck, 'texto', $vA)) . '</div>', htmlspecialchars(lic_t('Aviso automático. Puede cambiar qué avisos recibe en el panel de licencias → Avisos.')), 560, ['tono' => $tono] + ($et !== '' ? ['etiqueta' => $et] : []));
    try { $ok = lic_mail_ce($d, $ck, $para, $asunto, $html); } catch (Throwable $e) { error_log('[licencias] ' . $e->getMessage()); }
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
/* 1.6.67: sesiones del panel (equipo, IP, inicio y última actividad) para poder cerrarlas desde Seguridad */
function lic_sesion_nueva(): void {
  $k = bin2hex(random_bytes(16)); $_SESSION['sid'] = $k; $d = lic_leer(); $S = $d['sesiones'] ?? [];
  $S = array_filter($S, fn($x) => time() - (int) ($x['v'] ?? 0) < 30 * 86400); // se olvidan las de más de 30 días sin uso
  $S[$k] = ['i' => time(), 'v' => time(), 'ip' => (string) ($_SERVER['REMOTE_ADDR'] ?? ''), 'ua' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 160)];
  if (count($S) > 20) { uasort($S, fn($a, $b) => ($b['v'] ?? 0) <=> ($a['v'] ?? 0)); $S = array_slice($S, 0, 20, true); }
  $d['sesiones'] = $S; lic_guardar($d);
}
function lic_equipo(string $ua): string {
  $n = preg_match('/Edg\//', $ua) ? 'Edge' : (preg_match('/OPR\//', $ua) ? 'Opera' : (preg_match('/Firefox\//', $ua) ? 'Firefox' : (preg_match('/Chrome\//', $ua) ? 'Chrome' : (preg_match('/Safari\//', $ua) ? 'Safari' : 'Navegador'))));
  $s = preg_match('/iPhone|iPad/', $ua) ? 'iPhone / iPad' : (preg_match('/Android/', $ua) ? 'Android' : (preg_match('/Windows/', $ua) ? 'Windows' : (preg_match('/Mac OS X|Macintosh/', $ua) ? 'Mac' : (preg_match('/Linux/', $ua) ? 'Linux' : ''))));
  return $n . ($s ? ' · ' . $s : '');
}
function lic_sesiones_html(array $d, callable $tk): string {
  $S = $d['sesiones'] ?? []; uasort($S, fn($a, $b) => ($b['v'] ?? 0) <=> ($a['v'] ?? 0)); $yo = (string) ($_SESSION['sid'] ?? ''); $tr = '';
  foreach ($S as $k => $x) { $esta = $k === $yo;
    $tr .= '<tr><td><b>' . h(lic_equipo((string) ($x['ua'] ?? ''))) . '</b>' . ($esta ? ' <span class="p activa">Este equipo</span>' : '') . '</td><td><code>' . h((string) ($x['ip'] ?? '')) . '</code></td><td>' . h(date('d/m/Y H:i', (int) ($x['i'] ?? 0))) . '</td><td>' . h(date('d/m/Y H:i', (int) ($x['v'] ?? 0))) . '</td><td>' . ($esta ? '' : '<form method="post" class="in">' . $tk('ses_cerrar') . '<input type="hidden" name="sid" value="' . h($k) . '"><button class="b sm rojo">Cerrar</button></form>') . '</td></tr>'; }
  return '<section class="card" style="margin-bottom:14px"><h2>Sesiones y dispositivos</h2><p class="m">Equipos con una sesión abierta en este panel. Si no reconoce alguno, ciérrelo y revise su verificación en dos pasos.</p>' .
    ($tr ? '<div class="t"><table><thead><tr><th>Equipo</th><th>IP</th><th>Inició</th><th>Última actividad</th><th></th></tr></thead><tbody>' . $tr . '</tbody></table></div>' : '<p class="m">Sin sesiones registradas.</p>') .
    (count($S) > 1 ? '<form method="post" class="in">' . $tk('ses_otras') . '<button class="b sm rojo">Cerrar todas las demás sesiones</button></form>' : '') . '</section>';
}
function lic_ingreso_fin(array $d, string $ip): void {
  lic_sesion_nueva(); $_SESSION['ult'] = time();
  if (empty($d['seg']['aviso_ingreso'])) { header('Location: ./'); exit; }
  $dest = $d['admin']['perfil']['correo'] ?? ($d['notif']['correo'] ?? '');
  if (!filter_var($dest, FILTER_VALIDATE_EMAIL)) { header('Location: ./'); exit; }
  $ua = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120);
  lic_diferir(function () use ($d, $dest, $ip, $ua) {
    $vI = ['fecha' => date('d/m/Y h:i a'), 'ip' => (string) $ip, 'equipo' => (string) $ua, 'sistema' => (string) (($d['proveedor'] ?? [])['sistema'] ?? 'Custodiapp')]; // 1.9.80: textos editables
    lic_mail_ce($d, 'ingreso', $dest, lic_ce($d, 'ingreso', 'asunto', $vI), lic_correo_html($d, lic_ce($d, 'ingreso', 'titulo', $vI), lic_ce_html(lic_ce($d, 'ingreso', 'texto', $vI)), '', 560,
      ['tono' => 'alerta', 'etiqueta' => lic_ce($d, 'ingreso', 'etiqueta', $vI), 'filas' => [[lic_t('Fecha y hora'), $vI['fecha']], [lic_t('Dirección IP'), (string) $ip], [lic_t('Equipo'), (string) $ua]]]));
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
  $vF = ['numero' => $prev ? lic_t('Proforma %s', $f['n']) : lic_t('Factura %s', $f['n']), 'cliente' => (string) ($c['nombre'] ?? ''), 'sistema' => (string) $P['sistema']]; // 1.9.80: textos editables y copias
  $tit = lic_ce($d, 'factura', 'asunto', $vF);
  $html = lic_correo_html($d, lic_ce($d, 'factura', 'titulo', $vF), (($tx0 = lic_ce($d, 'factura', 'texto', $vF)) !== '' ? lic_ce_html($tx0) : '') . lic_fac_cuerpo($d, $cid, $f), lic_t('Documento generado por el sistema de %s.', (string) ($P['nombre'] ?: $P['sistema'])), 640, ['etiqueta' => lic_ce($d, 'factura', 'etiqueta', $vF)]);
  try {
    lic_mail_ce($d, 'factura', $para, $tit, $html, (string) ($P['correo'] ?? ''));
    $c['facturas'][$idx]['enviada'] = date('c'); $c['facturas'][$idx]['a'] = $para; $c['facturas'][$idx]['err'] = '';
    $F = lic_fac_cfg($d); $cp = trim((string) (lic_notif_cfg($d)['correo'] ?? '')) ?: (string) ($P['correo'] ?? '');
    if (!empty($F['copia']) && filter_var($cp, FILTER_VALIDATE_EMAIL) && strcasecmp($cp, $para) !== 0) { try { lic_mail($d, $cp, lic_t('Copia') . ' · ' . $tit, $html); } catch (Throwable $e) {} }
    return true;
  } catch (Throwable $e) { $c['facturas'][$idx]['err'] = mb_substr($e->getMessage(), 0, 160); return false; }
}
/* Página de la factura con «Descargar PDF» (1.9.83: descarga el PDF; antes abría la impresión) */
function lic_fac_pagina(array $d, string $cid, array $f, string $nonce): string {
  $html = lic_correo_html($d, ($f['tipo'] === 'proforma' ? lic_t('Proforma %s', $f['n']) : lic_t('Factura %s', $f['n'])), lic_fac_cuerpo($d, $cid, $f), '', 720);
  $bar = '<style>@media print{.np{display:none!important}body{background:#fff!important}}</style><div class="np" style="position:sticky;top:0;background:#16202b;color:#fff;padding:10px 16px;display:flex;gap:10px;align-items:center;justify-content:space-between;font:14px system-ui"><span>' . h($f['n']) . '</span><span><button id="imp" style="padding:8px 16px;border:0;border-radius:8px;background:#f5a524;color:#111;font-weight:700;cursor:pointer">' . h(lic_t('Descargar PDF')) . '</button></span></div>'
    . '<script nonce="' . $nonce . '">' . str_replace('</', '<\\/', (string) @file_get_contents(__DIR__ . '/rcc-pdf.js')) . '</script>'
    . '<script nonce="' . $nonce . '">document.getElementById("imp").addEventListener("click",function(){var b=this,t=b.textContent;if(!window.rccPdf)return;b.disabled=true;b.textContent="…";var c=document.body.cloneNode(true);[].slice.call(c.querySelectorAll(".np,script,style[data-np]")).forEach(function(n){n.remove()});'
    . 'window.rccPdf.desdeHtml(c.innerHTML).then(function(x){window.rccPdf.descargar(x,' . json_encode(preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $f['n']) . '.pdf') . ')}).catch(function(){alert(' . json_encode(lic_t('No se pudo generar el PDF. Intente de nuevo.')) . ')}).then(function(){b.disabled=false;b.textContent=t})})</script>';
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

/* 1.6.62: selector de color con muestras, código y vista previa en el panel */
function lic_color_js(): string
{
    return <<<'JS'
/* 1.6.62: selector de color con muestras, código y vista previa (reemplaza la barra de color simple) */
(function(){var ACC=["#e08a00","#f59e0b","#ef4444","#db2777","#8b5cf6","#4f46e5","#2563eb","#0891b2","#0d9488","#16a34a","#65a30d","#475569"],BAR=["#0a0c10","#0f172a","#111827","#1e293b","#172554","#1c1917","#14532d","#3b0764","#ffffff","#f8fafc","#f1f5f9","#fef3c7"];
function prev(f){var a=f.querySelector("[name=pn_a]"),b=f.querySelector("[name=pn_bar]"),pv=f.querySelector(".cprev");if(!pv)return;var ca=a?a.value:"#e08a00",cb=b?b.value:"#0a0c10",cl=function(h){h=h.replace("#","");var r=parseInt(h.substr(0,2),16),g=parseInt(h.substr(2,2),16),bl=parseInt(h.substr(4,2),16);return (r*299+g*587+bl*114)/1000>150?"#111":"#fff"};pv.innerHTML='<div class="cpbar" style="background:'+cb+';color:'+cl(cb)+'"><span class="cpdot" style="background:'+ca+'"></span><b>Vista previa</b></div><div class="cpbody"><span class="cpbtn" style="background:'+ca+';color:'+cl(ca)+'">Botón principal</span><span class="cplink" style="color:'+ca+'">Enlace</span></div>'}
document.querySelectorAll('input[type=color]').forEach(function(inp){if(inp.dataset.cw)return;inp.dataset.cw=1;var oscuro=/bar|hi/.test(inp.name),P=oscuro?BAR:ACC,w=document.createElement("div");w.className="cw";
 w.innerHTML='<div class="cws">'+P.map(function(c){return '<button type="button" class="csw" data-c="'+c+'" style="background:'+c+'" title="'+c+'" aria-label="Color '+c+'"></button>'}).join("")+'<label class="csw cother" title="Otro color">+<span class="sr">Otro color</span></label></div><code class="chex"></code>';
 inp.parentNode.insertBefore(w,inp.nextSibling);w.querySelector(".cother").appendChild(inp);inp.classList.add("cinp");
 var marca=function(){var v=inp.value.toLowerCase();w.querySelector(".chex").textContent=v.toUpperCase();w.querySelectorAll(".csw[data-c]").forEach(function(b){b.classList.toggle("on",b.dataset.c.toLowerCase()===v)});var f=inp.form;if(f)prev(f)};
 w.addEventListener("click",function(e){var b=e.target.closest(".csw[data-c]");if(!b)return;inp.value=b.dataset.c;inp.dispatchEvent(new Event("input",{bubbles:true}));marca()});inp.addEventListener("input",marca);marca()});
document.querySelectorAll("form").forEach(function(f){if(f.querySelector("[name=pn_a]")&&!f.querySelector(".cprev")&&!/vista previa/i.test(f.textContent)){var d=document.createElement("div");d.className="cprev";var sb=f.querySelector("button:not([type=button])"),host=sb?(sb.parentNode===f?sb:sb.closest("form > *")):null;if(host&&host.parentNode===f)f.insertBefore(d,host);else f.appendChild(d);prev(f)}});})()
JS;
}

/* ---------- 1.8.0: Difusión por correo y Telegram a sus clientes (pedido del dueño) ----------
   Datos en datos/difusion.php (con el mismo prefijo que impide descargarlo). Lista automática «Todos los clientes»
   (contacto y correo de cada licencia) más listas propias. Formato ya definido: la plantilla de correo del panel. */
function lic_dif_leer(): array { $f = dirname(LIC_DATOS) . '/difusion.php'; if (!is_file($f)) return ['listas' => [], 'campanas' => []]; $r = (string) file_get_contents($f); if (str_starts_with($r, LIC_PREF)) $r = substr($r, strlen(LIC_PREF)); return (json_decode($r, true) ?: []) + ['listas' => [], 'campanas' => []]; }
function lic_dif_guardar(array $D): void { lic_bloquear(); $f = dirname(LIC_DATOS) . '/difusion.php'; $t = $f . '.tmp-' . bin2hex(random_bytes(4)) . '.php'; if (@file_put_contents($t, LIC_PREF . json_encode($D, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX) === false || !@rename($t, $f)) { @unlink($t); throw new RuntimeException('No se pudo guardar la difusión (permisos de la carpeta datos).'); } @chmod($f, 0600); }
function lic_dif_tg(string $t): string { $t = trim($t); if (preg_match('/^-?\d{5,}$/', $t)) return $t; if (preg_match('/^@?[A-Za-z][A-Za-z0-9_]{3,31}$/', $t)) return '@' . ltrim($t, '@'); return ''; }
// Contactos de una lista; «clientes» = todos los clientes con correo (lista automática, siempre al día)
function lic_dif_contactos(array $d, array $D, string $lista): array {
  if ($lista === 'clientes') { $o = []; foreach ((array) ($d['clientes'] ?? []) as $id => $c) if (filter_var($c['correo'] ?? '', FILTER_VALIDATE_EMAIL)) { $tk = 'c' . substr(hash('sha256', $id . ($c['clave'] ?? '')), 0, 31); $o[] = ['id' => 'c:' . $id, 'nombre' => (string) (($c['contacto'] ?? '') ?: ($c['nombre'] ?? '')), 'correo' => strtolower(trim($c['correo'])), 'tg' => '', 'baja' => in_array($tk, (array) ($D['bajas_clientes'] ?? []), true), 'token' => $tk]; } return $o; }
  return array_values((array) ($D['listas'][$lista]['contactos'] ?? []));
}
function lic_dif_agregar(array &$D, string $lista, string $texto): array {
  $L = &$D['listas'][$lista]['contactos']; $L = (array) ($L ?? []); $ex = []; foreach ($L as $k) { if ($k['correo']) $ex['c:' . $k['correo']] = 1; if ($k['tg']) $ex['t:' . strtolower($k['tg'])] = 1; }
  $n = 0; $om = 0;
  foreach (preg_split('/\r\n|\r|\n/', $texto) as $ln) {
    $ln = trim($ln); if ($ln === '') continue; $nom = ''; $cor = ''; $tg = '';
    foreach (array_map(fn($p) => trim($p, " \"'"), preg_split('/[,;\t]/', $ln)) as $p) { if ($p === '') continue; if (!$cor && filter_var($p, FILTER_VALIDATE_EMAIL)) $cor = strtolower($p); elseif (!$tg && ($p[0] === '@' || preg_match('/^-?\d{5,}$/', $p))) $tg = lic_dif_tg($p); elseif (!$nom && !preg_match('/^(nombre|correo|email|e-mail|telegram)$/i', $p)) $nom = mb_substr(strip_tags($p), 0, 120); }
    if (!$cor && !$tg) { if (!preg_match('/correo|e-?mail|telegram/i', $ln)) $om++; continue; }
    if (($cor && isset($ex['c:' . $cor])) || ($tg && isset($ex['t:' . strtolower($tg)]))) { $om++; continue; }
    $L[] = ['id' => bin2hex(random_bytes(6)), 'nombre' => $nom, 'correo' => $cor, 'tg' => $tg, 'baja' => false, 'token' => bin2hex(random_bytes(16))];
    if ($cor) $ex['c:' . $cor] = 1; if ($tg) $ex['t:' . strtolower($tg)] = 1; $n++;
    if (count($L) >= 5000) break;
  }
  return [$n, $om];
}
function lic_dif_cuerpo_html(string $txt, string $nombre): string {
  $e = htmlspecialchars(str_replace('{nombre}', $nombre, $txt), ENT_QUOTES, 'UTF-8'); $e = preg_replace('/\*\*(.+?)\*\*/s', '<b>$1</b>', $e);
  $e = preg_replace('#(https?://[^\s<]+[^\s<.,;:!?)])#', '<a href="$1" style="color:#1d5fa8">$1</a>', $e);
  return implode('', array_map(fn($p) => '<p style="margin:0 0 12px">' . nl2br(trim($p), false) . '</p>', preg_split('/\n\s*\n/', trim($e))));
}
function lic_dif_correo(array $d, array $c, string $nombre, string $token): string {
  $t = str_replace('{nombre}', $nombre, trim((string) ($c['titulo'] ?? '')) ?: (string) ($c['asunto'] ?? ''));
  $btn = (!empty($c['boton_url']) && preg_match('#^https?://#i', $c['boton_url'])) ? '<p style="margin:16px 0 4px"><a href="' . htmlspecialchars($c['boton_url']) . '" style="display:inline-block;background:' . lic_hex((($d['proveedor'] ?? [])['panel'] ?? [])['a'] ?? '', '#f5a524') . ';color:' . lic_tinta(lic_hex((($d['proveedor'] ?? [])['panel'] ?? [])['a'] ?? '', '#f5a524')) . ';text-decoration:none;font-weight:bold;padding:11px 18px;border-radius:6px">' . htmlspecialchars((string) (($c['boton_txt'] ?? '') ?: 'Abrir')) . '</a></p>' : '';
  $pie = $token !== '' ? htmlspecialchars(lic_t('Recibe este mensaje porque es cliente o contacto de %s.', (string) (($d['proveedor'] ?? [])['sistema'] ?? 'Custodiapp'))) . ' <a href="' . htmlspecialchars(lic_url_base() . '?baja=' . rawurlencode($token)) . '" style="color:#5b6876">' . htmlspecialchars(lic_t('No quiero recibir más mensajes')) . '</a>' : '';
  return lic_correo_html($d, $t, lic_dif_cuerpo_html((string) ($c['cuerpo'] ?? ''), $nombre) . $btn, $pie, 600);
}
function lic_dif_tg_texto(array $c, string $nombre): string {
  $e = htmlspecialchars(str_replace('{nombre}', $nombre, (string) ($c['cuerpo'] ?? '')), ENT_NOQUOTES, 'UTF-8'); $e = preg_replace('/\*\*(.+?)\*\*/s', '<b>$1</b>', $e);
  $t = str_replace('{nombre}', $nombre, trim((string) ($c['titulo'] ?? '')) ?: (string) ($c['asunto'] ?? ''));
  $o = '<b>' . htmlspecialchars($t, ENT_NOQUOTES, 'UTF-8') . "</b>\n\n" . trim($e);
  if (!empty($c['boton_url']) && preg_match('#^https?://#i', $c['boton_url'])) $o .= "\n\n" . '<a href="' . htmlspecialchars($c['boton_url'], ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars((string) (($c['boton_txt'] ?? '') ?: 'Abrir'), ENT_NOQUOTES, 'UTF-8') . '</a>';
  return mb_substr($o, 0, 4000);
}
function lic_dif_enviar_uno(array $d, string $canal, array $c, array $k): void {
  if ($canal === 'correo') { lic_mail($d, $k['correo'], str_replace('{nombre}', (string) $k['nombre'], (string) $c['asunto']), lic_dif_correo($d, $c, (string) $k['nombre'], (string) ($k['token'] ?? ''))); return; }
  $G = $d['msj']['tg'] ?? []; if (empty($G['token'])) throw new RuntimeException('Configure el bot de Telegram en Pasarelas.');
  [$cod, $out] = lic_post('https://api.telegram.org/bot' . lic_descifrar($G['token']) . '/sendMessage', http_build_query(['chat_id' => $k['tg'], 'text' => lic_dif_tg_texto($c, (string) $k['nombre']), 'parse_mode' => 'HTML', 'disable_web_page_preview' => 'true']), ['Content-Type: application/x-www-form-urlencoded']);
  $j = json_decode($out, true); if ($cod !== 200 || empty($j['ok'])) throw new RuntimeException('Telegram: ' . mb_substr((string) ($j['description'] ?? $cod), 0, 160));
}
// Envía hasta $max pendientes de una campaña (la pantalla se recarga sola hasta terminar)
function lic_dif_procesar(array $d, array &$D, string $id, int $max = 10): int {
  $c = &$D['campanas'][$id]; if (!$c || ($c['estado'] ?? '') !== 'enviando') return 0; $t0 = microtime(true); $n = 0;
  $K = []; foreach (lic_dif_contactos($d, $D, (string) $c['lista']) as $k) $K[$k['id']] = $k;
  foreach ($c['envios'] as $i => $e) {
    if ($e['e'] !== 'p') continue; if ($n >= $max || microtime(true) - $t0 > 20) break;
    $k = $K[$e['k']] ?? null;
    if (!$k || !empty($k['baja'])) { $c['envios'][$i]['e'] = 'o'; $n++; continue; }
    try { lic_dif_enviar_uno($d, $e['c'], $c, $k); $c['envios'][$i]['e'] = 'ok'; $c['ok']++; }
    catch (Throwable $x) { $c['envios'][$i]['e'] = 'f'; $c['envios'][$i]['m'] = mb_substr($x->getMessage(), 0, 200); $c['fallos']++; }
    $n++;
  }
  if (!array_filter($c['envios'], fn($e) => $e['e'] === 'p')) { $c['estado'] = 'enviada'; $c['fin'] = time(); }
  return $n;
}
