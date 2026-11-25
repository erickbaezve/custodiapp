<?php
/* Verificación de licencia contra el servidor de licencias del proveedor.
   Configure licencia_url y licencia_clave (instalador, config.local.php o RCC_LICENCIA_URL / RCC_LICENCIA_CLAVE). */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/version.php';
/* Verifica la respuesta del servidor de licencias. La clave pública Ed25519 se fija en la primera respuesta válida (o se define
   con licencia_pub en config.local.php); desde entonces solo se acepta lo firmado con la clave privada del proveedor. */
function licencia_pub_incluida() { // 1.9.19: la que trae el paquete (lib/licencia_pub.php)
    $f = __DIR__ . '/licencia_pub.php'; if (!is_file($f)) return ''; $v = trim((string) (include $f));
    $b = base64_decode($v, true); return $b !== false && strlen($b) === 32 ? $v : '';
}
function licencia_firma_ok($j, $clave) {
    if (!isset($j['datos'], $j['firma']) || !is_string($j['datos'])) return false;
    $hmac = hash_equals(hash_hmac('sha256', $j['datos'], $clave), (string) $j['firma']);
    if (!function_exists('sodium_crypto_sign_verify_detached')) return $hmac;
    $fija = trim((string) cfg('licencia_pub', '')) ?: licencia_pub_incluida() ?: trim((string) ajuste('licencia_pub', ''));
    if ($fija !== '') {
        $pk = base64_decode($fija, true); $sig = base64_decode((string) ($j['firma2'] ?? ''), true);
        return $pk !== false && $sig !== false && strlen($pk) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES && strlen($sig) === SODIUM_CRYPTO_SIGN_BYTES && sodium_crypto_sign_verify_detached($sig, $j['datos'], $pk);
    }
    if (!$hmac) return false;
    $pub = (string) ($j['pub'] ?? ''); $pk = base64_decode($pub, true); $sig = base64_decode((string) ($j['firma2'] ?? ''), true);
    if ($pk !== false && $sig !== false && strlen($pk) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES && strlen($sig) === SODIUM_CRYPTO_SIGN_BYTES && sodium_crypto_sign_verify_detached($sig, $j['datos'], $pk)) ajuste_guardar('licencia_pub', $pub);
    return true;
}
/* 1.9.24: licencia vitalicia. La clave «VIT-<datos>.<firma>» la firma el panel con su llave privada (Ed25519) y lleva la empresa, el
   dominio autorizado y las funciones apagadas. Se comprueba aquí mismo, sin consultar el panel: sigue funcionando aunque el panel no
   exista. Solo vale en su dominio y con la clave pública del proveedor (la trae el paquete o config.local.php). */
function licencia_clave_cfg() { $k = trim((string) cfg('licencia_clave', '')); return str_starts_with(strtoupper($k), 'VIT-') ? 'VIT-' . substr($k, 4) : strtoupper($k); } // 1.9.24: la vitalicia distingue mayúsculas
function b64u_dec_lic($s) { return base64_decode(strtr((string) $s, '-_', '+/') . str_repeat('=', (4 - strlen((string) $s) % 4) % 4), true); }
function licencia_vitalicia($clave, $host = null) {
    $mal = function ($m) { return ['estado' => 'invalida', 'aviso' => $m, 'funciones' => null, 'vitalicia' => true, '_t' => time()]; };
    if (!preg_match('/^VIT-([A-Za-z0-9_-]+)\.([A-Za-z0-9_-]+)$/', $clave, $m)) return $mal('La clave vitalicia está incompleta. Cópiela de nuevo tal como la entregó su proveedor.');
    $pub = trim((string) cfg('licencia_pub', '')) ?: licencia_pub_incluida() ?: trim((string) ajuste('licencia_pub', ''));
    $pk = base64_decode($pub, true);
    if (!function_exists('sodium_crypto_sign_verify_detached') || $pk === false || strlen($pk) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) return $mal('Falta la clave pública del proveedor para comprobar la licencia vitalicia: instale el paquete que le entregó su proveedor.');
    $body = b64u_dec_lic($m[1]); $sig = b64u_dec_lic($m[2]);
    if ($body === false || $sig === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES || !sodium_crypto_sign_verify_detached($sig, $body, $pk)) return $mal('La clave vitalicia no es válida (la firma no coincide).');
    $d = json_decode($body, true); if (!is_array($d) || ($d['t'] ?? '') !== 'vit') return $mal('La clave vitalicia no es válida.');
    $h = strtolower(preg_replace('/:\d+$/', '', (string) ($host ?? ($_SERVER['HTTP_HOST'] ?? '')))); $h = preg_replace('/^www\./', '', $h); $dom = strtolower((string) ($d['dom'] ?? ''));
    if ($h !== '' && $dom !== '' && $h !== $dom && !str_ends_with($h, '.' . $dom) && !in_array($h, ['localhost', '127.0.0.1'], true)) return $mal('Esta licencia vitalicia es para ' . $dom . ' y no se puede usar en ' . $h . '.');
    $fun = null; if (!empty($d['off']) && is_array($d['off'])) { $fun = []; foreach ($d['off'] as $k) $fun[(string) $k] = false; }
    return ['estado' => 'activa', 'aviso' => '', 'funciones' => $fun, 'vitalicia' => true, 'empresa' => (string) ($d['emp'] ?? ''), 'plan' => 'Vitalicia', 'dominio' => $dom, 'emitida' => (string) ($d['em'] ?? ''), '_t' => time(), '_ok' => time()];
}
function licencia_estado($forzar = false) {
    $url = cfg('licencia_url'); $clave = licencia_clave_cfg();
    if (str_starts_with($clave, 'VIT-')) { $e = licencia_vitalicia($clave); ajuste_guardar('licencia_cache', json_encode($e, JSON_UNESCAPED_UNICODE)); return $e; }
    if (!$url) return ['estado' => 'sin_servidor', 'funciones' => null, 'aviso' => ''];
    if (!$clave) return ['estado' => 'invalida', 'aviso' => 'Falta la clave de licencia. Comuníquese con su proveedor.', 'funciones' => null];
    $cache = json_decode((string) ajuste('licencia_cache', ''), true);
    if (!$forzar && is_array($cache) && ($cache['_t'] ?? 0) > time() - 90) return $cache; // se revisa cada ~90 s: suspensiones y cambios de marca del panel se aplican casi de inmediato
    $dom = $_SERVER['HTTP_HOST'] ?? '';
    // 1.7.4 (auditoría externa): la clave viaja en el cuerpo POST y en un encabezado, no en la dirección (no queda en los registros de acceso)
    $u = $url . (str_contains($url, '?') ? '&' : '?') . http_build_query(['dominio' => $dom, 'v' => RCC_VERSION]);
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'timeout' => 6, 'ignore_errors' => true, 'header' => "Content-Type: application/x-www-form-urlencoded\r\nX-Licencia: " . $clave . "\r\n", 'content' => http_build_query(['clave' => $clave])], 'ssl' => ['verify_peer' => true]]);
    $raw = @file_get_contents($u, false, $ctx);
    $j = $raw ? json_decode($raw, true) : null;
    if (is_array($j) && licencia_firma_ok($j, $clave)) {
        $e = json_decode($j['datos'], true); $e['_t'] = time(); $e['_ok'] = time();
    } elseif (is_array($j) && ($j['estado'] ?? '') === 'invalida') {
        $e = ['estado' => 'invalida', 'aviso' => $j['aviso'] ?? 'Licencia no válida.', 'funciones' => null, '_t' => time()];
    } else {
        // Sin conexión con el servidor de licencias: se usa la última respuesta válida hasta 7 días.
        if (is_array($cache) && ($cache['_ok'] ?? 0) > time() - 7 * 86400) { $cache['_t'] = time() - 240; ajuste_guardar('licencia_cache', json_encode($cache)); return $cache; }
        $e = ['estado' => 'sin_verificar', 'aviso' => 'No se pudo verificar la licencia en los últimos 7 días. Revise la conexión a internet del servidor.', 'funciones' => null, '_t' => time() - 240];
    }
    ajuste_guardar('licencia_cache', json_encode($e, JSON_UNESCAPED_UNICODE));
    if (!$forzar && ajuste('pago_cola', '') !== '' && ajuste('pago_cola', '') !== '[]') { try { pagos_reenviar(); } catch (Throwable $x) {} }
    return $e;
}
// Marca del programa definida por el proveedor en el panel de licencias (nombre, lema, logo y cómo se muestra)
function marca_sistema() { $c = json_decode((string) ajuste('licencia_cache', ''), true); $P = is_array($c) ? ($c['proveedor'] ?? []) : []; if (!is_array($P)) $P = [];
    $logo = (string) ($P['logo'] ?? ''); if (!preg_match('#^data:image/(png|jpeg|webp);base64,[A-Za-z0-9+/=]+$#', $logo)) $logo = '';
    $logoC = (string) ($P['logo_claro'] ?? ''); if (!preg_match('#^data:image/(png|jpeg|webp);base64,[A-Za-z0-9+/=]+$#', $logoC)) $logoC = '';
    $lk = isset($P['pie_links']) && is_array($P['pie_links']) ? array_values(array_intersect(['ayuda', 'acerca', 'wa', 'contacto'], $P['pie_links'])) : ['ayuda', 'acerca', 'wa', 'contacto'];
    return ['dev' => mb_substr((string) ($P['nombre'] ?? ''), 0, 80), 'pie_on' => !isset($P['pie_on']) || !empty($P['pie_on']), 'pie_docs' => !isset($P['pie_docs']) || !empty($P['pie_docs']), 'pie_txt' => mb_substr((string) ($P['pie_txt'] ?? ''), 0, 200), 'pie_links' => $lk,
        'sistema' => mb_substr((string) ($P['sistema'] ?? ''), 0, 60), 'lema' => mb_substr((string) ($P['lema'] ?? ''), 0, 80), 'logo' => $logo, 'logo_claro' => $logoC, 'favicon' => (preg_match('#^data:image/(png|jpeg|webp);base64,[A-Za-z0-9+/=]+$#', (string) ($P['favicon'] ?? '')) && strlen((string) $P['favicon']) < 60000) ? (string) $P['favicon'] : '', 'modo' => in_array($P['modo'] ?? '', ['ambos', 'logo', 'texto'], true) ? $P['modo'] : 'ambos', 'fondo' => !empty($P['fondo'])]; }
// Crédito pequeño para informes, PDF, enlace público y correos ('' si el proveedor lo quitó)
function credito_txt() { $K = marca_sistema(); if (!$K['pie_docs']) return '';
    $t = $K['pie_txt'] !== '' ? $K['pie_txt'] : '© {año} ' . ($K['sistema'] ?: 'Custodiapp') . ($K['lema'] ? ' – ' . $K['lema'] : '') . ' · Desarrollado por ' . ($K['dev'] ?: 'Erick Baez');
    return str_replace('{año}', date('Y'), $t); }
function licencia_bloqueada($e = null) { $e = $e ?: licencia_estado(); return in_array($e['estado'] ?? '', ['vencida', 'suspendida', 'invalida'], true); }
function licencia_publica() { $e = licencia_estado(); $o = []; foreach (['estado', 'aviso', 'vence', 'dias', 'funciones', 'plan', 'monto', 'gracia', 'desde', 'pagos', 'empresa', 'actualizacion', 'proveedor', 'reportes', 'pago_online'] as $k) $o[$k] = $e[$k] ?? null; $o['version'] = RCC_VERSION; $o['verificado'] = isset($e['_ok']) ? gmdate('c', $e['_ok']) : null; return $o; }
/* ¿La función está incluida en el plan? (el superadministrador la puede apagar desde el panel de licencias) */
function licencia_funcion($f) { $e = licencia_estado(); return !is_array($e['funciones'] ?? null) || ($e['funciones'][$f] ?? true) !== false; }
function licencia_resumen() { $e = licencia_estado(); return ['estado' => $e['estado'] ?? '', 'aviso' => $e['aviso'] ?? '', 'funciones' => $e['funciones'] ?? null]; }
/* Actualizador: descarga la versión publicada en el servidor de licencias, verifica su huella SHA-256 y reemplaza los archivos.
   Nunca toca config.local.php ni la carpeta datos (base interna, fotos y respaldos). */
// Estado de la actualización en curso: la pantalla lo consulta cada pocos segundos para mostrar el avance
function act_estado_guardar($fase, $texto, $extra = []) { try { ajuste_guardar('act_estado', json_encode(['fase' => $fase, 'texto' => $texto, 't' => time()] + $extra, JSON_UNESCAPED_UNICODE)); } catch (Throwable $e) {} }
function actualizar_sistema() {
    @set_time_limit(900); @ignore_user_abort(true);
    try { $r = actualizar_sistema_0(); act_estado_guardar('listo', 'Actualización completada.', $r); return $r; }
    catch (Throwable $e) { act_estado_guardar('error', $e->getMessage()); throw new RuntimeException($e->getMessage()); }
}
/* 1.8.6: «Deshacer actualización». Antes de instalar se guarda en datos/versiones/ un zip con los archivos que se van a reemplazar
   (manifiesto.json: versión anterior, versión nueva, archivos nuevos). Deshacer los repone, borra los nuevos y vuelve a la versión anterior.
   Los datos no se tocan: la copia de la base «antesactualizar» queda en Respaldos por si hiciera falta. Se guardan los 2 últimos puntos. */
function act_dir() { $d = realpath(__DIR__ . '/..') . '/datos/versiones'; if (!is_dir($d)) @mkdir($d, 0750, true); return $d; }
function act_punto_crear(ZipArchive $z, $base, $verAnt, $verNueva) {
    $d = act_dir(); $f = $d . '/codigo-' . preg_replace('/[^0-9.]/', '', $verAnt) . '-' . gmdate('YmdHis') . '.zip'; $o = new ZipArchive();
    if ($o->open($f, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) return null;
    $nuevos = [];
    for ($i = 0; $i < $z->numFiles; $i++) {
        $name = str_replace('\\', '/', $z->getNameIndex($i));
        if ($name === '' || substr($name, -1) === '/' || strpos($name, '..') !== false || $name[0] === '/' || $name === 'config.local.php' || $name === 'lib/version.php' || strpos($name, 'datos/') === 0 || strpos($name, 'licencias/') === 0) continue;
        $src = $base . '/' . $name; if (is_file($src)) $o->addFile($src, 'f/' . $name); else $nuevos[] = $name;
    }
    if (is_file($base . '/lib/version.php')) $o->addFile($base . '/lib/version.php', 'f/lib/version.php');
    $o->addFromString('manifiesto.json', json_encode(['anterior' => $verAnt, 'nueva' => $verNueva, 'creado' => time(), 'nuevos' => $nuevos]));
    $o->close(); @chmod($f, 0600);
    $L = glob($d . '/codigo-*.zip') ?: []; usort($L, fn($a, $b) => filemtime($b) <=> filemtime($a)); foreach (array_slice($L, 2) as $x) @unlink($x);
    return $f;
}
function act_punto_info() {
    $L = glob(act_dir() . '/codigo-*.zip') ?: []; if (!$L) return null; usort($L, fn($a, $b) => filemtime($b) <=> filemtime($a));
    $z = new ZipArchive(); if ($z->open($L[0]) !== true) return null; $m = json_decode((string) $z->getFromName('manifiesto.json'), true); $z->close();
    return is_array($m) ? $m + ['archivo' => basename($L[0])] : null;
}
function act_deshacer($f = null, $borrarPunto = true) {
    if ($f === null) { $i = act_punto_info(); if (!$i) throw new RuntimeException('No hay una actualización para deshacer.'); $f = act_dir() . '/' . $i['archivo']; }
    $base = realpath(__DIR__ . '/..'); $z = new ZipArchive(); if ($z->open($f) !== true) throw new RuntimeException('La copia de la versión anterior está dañada.');
    $m = json_decode((string) $z->getFromName('manifiesto.json'), true) ?: []; $n = 0;
    for ($i = 0; $i < $z->numFiles; $i++) {
        $name = $z->getNameIndex($i); if (strpos($name, 'f/') !== 0) continue; $rel = substr($name, 2);
        if ($rel === '' || strpos($rel, '..') !== false || $rel[0] === '/') continue;
        $dest = $base . '/' . $rel; @mkdir(dirname($dest), 0755, true);
        if (@file_put_contents($dest, $z->getFromIndex($i)) === false) { $z->close(); throw new RuntimeException('No se pudo reponer ' . $rel . '. Revise los permisos de la carpeta.'); }
        $n++;
    }
    $z->close();
    foreach ((array) ($m['nuevos'] ?? []) as $rel) { if (is_string($rel) && strpos($rel, '..') === false && is_file($base . '/' . $rel)) @unlink($base . '/' . $rel); }
    if ($borrarPunto) @unlink($f);
    if (function_exists('opcache_reset')) @opcache_reset();
    ajuste_guardar('licencia_cache', '');
    return ['version' => (string) ($m['anterior'] ?? ''), 'desde' => (string) ($m['nueva'] ?? ''), 'archivos' => $n];
}
/* 1.9.43: candado. Un paquete del PANEL DE LICENCIAS (rastreo-licencias.zip) publicado por error como actualización del sistema
   reemplazaba .htaccess y dejaba index.php del panel: el sistema mostraba el ingreso del panel. Ahora solo se instala un paquete
   que es del sistema, y si quedaron archivos del panel en la carpeta del sistema, se quitan. */
const ACT_ARCHIVOS_PANEL = ['index.php', 'api.php', 'lib.php', 'mp.php', 'pago.php', 'contacto.php', 'descargar.php', 'logo.php', 'seguridad.php', 'geo.json', 'historial.json', 'desarrollador.json', 'i18n_correo.php'];
function act_zip_tipo(ZipArchive $z) {
    $h = fn($n) => $z->locateName($n) !== false;
    if ($h('lib.php') && $h('api.php') && ($h('mp.php') || $h('descargar.php') || $h('pago.php'))) return 'licencias';
    if ($h('api/index.php') && $h('lib/version.php') && $h('index.html')) return 'sistema';
    return 'otro';
}
// Archivos del panel que quedaron en la carpeta del sistema (instalados por error): solo si de verdad son del panel
function act_limpiar_panel($base = null) {
    $base = $base ?: realpath(__DIR__ . '/..'); $q = [];
    foreach (ACT_ARCHIVOS_PANEL as $n) { $f = $base . '/' . $n; if (!is_file($f)) continue; $c = (string) @file_get_contents($f, false, null, 0, 200000);
        $esPanel = str_ends_with($n, '.json') ? (str_contains($c, '"versiones"') || str_contains($c, '"nombre"') || str_contains($c, '"paises"') || $n === 'geo.json' || $n === 'historial.json' || $n === 'desarrollador.json') : (bool) preg_match('/LIC_VERSION|lic_[a-z_]+\(|LIC_ARCHIVOS|Panel de licencias|panel de licencias/', $c);
        if ($esPanel && @unlink($f)) $q[] = $n; }
    if ($q) { try { auditar('panel_en_sistema_quitado', implode(', ', $q), null, 'aviso'); } catch (Throwable $e) {} }
    return $q;
}
function actualizar_sistema_0() {
    act_estado_guardar('revisar', 'Verificando la versión publicada…');
    if (!class_exists('ZipArchive')) throw new RuntimeException('Su hosting no tiene la extensión ZIP de PHP. Actívela en cPanel → Seleccionar versión de PHP → Extensiones → zip.');
    $e = licencia_estado(true); $a = $e['actualizacion'] ?? null;
    if (!$a || empty($a['sha256'])) throw new RuntimeException('No hay una actualización publicada.');
    if (version_compare($a['version'], RCC_VERSION, '<=')) throw new RuntimeException('Ya tiene la versión más reciente (' . RCC_VERSION . ').');
    $base = preg_replace('#api\.php(\?.*)?$#', '', (string) cfg('licencia_url')) . 'descargar.php'; $kl = licencia_clave_cfg();
    $url = $base . '?clave=' . rawurlencode($kl); // respaldo para servidores de licencias antiguos
    act_estado_guardar('descargar', 'Descargando la versión ' . $a['version'] . '…', ['version' => $a['version']]);
    $zipBytes = false;
    if (function_exists('curl_init')) { // 1.º por POST (la clave no queda en registros); si el servidor es antiguo, 2.º por GET
        $ch = curl_init($base); curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['clave' => $kl]), CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_TIMEOUT => 300]); $zipBytes = curl_exec($ch); if (curl_getinfo($ch, CURLINFO_HTTP_CODE) !== 200) $zipBytes = false; if (PHP_VERSION_ID < 80000) curl_close($ch); /* 1.8.6: obsoleta en PHP 8.5, sin efecto desde PHP 8 */ }
    if (!$zipBytes && function_exists('curl_init')) { $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_TIMEOUT => 300]); $zipBytes = curl_exec($ch); if (curl_getinfo($ch, CURLINFO_HTTP_CODE) !== 200) $zipBytes = false; if (PHP_VERSION_ID < 80000) curl_close($ch); /* 1.8.6: obsoleta en PHP 8.5, sin efecto desde PHP 8 */ }
    if (!$zipBytes) $zipBytes = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 300]]));
    if (!$zipBytes) { // 1.9.27: el motivo que da el panel (licencia vencida, grupo piloto, archivo que falta…)
        $det = ''; if (function_exists('curl_init')) { $ch = curl_init($base); curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['clave' => $kl]), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20]); $rb = (string) curl_exec($ch); $hc = curl_getinfo($ch, CURLINFO_HTTP_CODE); $ce = curl_error($ch);
            $det = $hc ? ' El servidor de licencias respondió ' . $hc . (strlen($rb) < 300 && $rb !== '' ? ': ' . trim(strip_tags($rb)) : '') . '.' : ($ce ? ' (' . $ce . ')' : ''); }
        throw new RuntimeException('No se pudo descargar la actualización.' . $det); }
    if (!hash_equals($a['sha256'], hash('sha256', $zipBytes))) throw new RuntimeException('El archivo descargado no coincide con la huella publicada. Actualización cancelada.');
    act_estado_guardar('respaldo', 'Creando copia de seguridad…', ['version' => $a['version']]);
    require_once __DIR__ . '/respaldo.php'; respaldo_crear('antesactualizar');
    act_estado_guardar('instalar', 'Instalando archivos nuevos…', ['version' => $a['version']]);
    $base = realpath(__DIR__ . '/..'); $tmp = $base . '/datos/act-' . bin2hex(random_bytes(4)) . '.zip';
    file_put_contents($tmp, $zipBytes); $z = new ZipArchive();
    if ($z->open($tmp) !== true) { @unlink($tmp); throw new RuntimeException('El archivo de actualización está dañado.'); }
    $tipo = act_zip_tipo($z);
    if ($tipo !== 'sistema') { $z->close(); @unlink($tmp); throw new RuntimeException($tipo === 'licencias' ? 'La actualización publicada es la del PANEL DE LICENCIAS (rastreo-licencias.zip), no la del sistema. No se instaló nada: avise a su proveedor para que publique rastreo-instalador.zip.' : 'La actualización publicada no es un paquete del sistema Custodiapp. No se instaló nada: avise a su proveedor.'); }
    $n = 0;
    // 1.8.6: punto de regreso: copia de cada archivo que se va a reemplazar (y lista de los nuevos) para «Deshacer actualización»
    $punto = act_punto_crear($z, $base, RCC_VERSION, (string) $a['version']);
    for ($i = 0; $i < $z->numFiles; $i++) {
        $name = str_replace('\\', '/', $z->getNameIndex($i));
        if ($name === '' || substr($name, -1) === '/' || strpos($name, '..') !== false || $name[0] === '/') continue;
        if (in_array(basename($name), ['.user.ini', 'php.ini', '.user.ini.bak'], true)) continue; // los ajustes de PHP los administra el hosting
        if ($name === 'config.local.php' || $name === 'lib/version.php' || strpos($name, 'datos/') === 0 || strpos($name, 'licencias/') === 0) continue;
        // Si el coordinador borró el instalador o el ejemplo de configuración por seguridad, no se vuelven a crear
        if (in_array($name, ['instalar.php', 'config.ejemplo.php'], true) && !is_file($base . '/' . $name)) continue;
        $dest = $base . '/' . $name; @mkdir(dirname($dest), 0755, true);
        if (@file_put_contents($dest, $z->getFromIndex($i)) === false) {
            $z->close(); @unlink($tmp);
            // si falla a la mitad, se vuelve solo al estado anterior (no queda un sistema con archivos mezclados)
            try { if ($punto) act_deshacer($punto, false); } catch (Throwable $x) {}
            throw new RuntimeException('No se pudo escribir ' . $name . '. Revise los permisos de la carpeta. Se dejaron los archivos como estaban.');
        }
        $n++;
    }
    $z->close(); @unlink($tmp);
    act_limpiar_panel($base); // 1.9.43: archivos del panel instalados por error en versiones anteriores
    // La versión instalada es la publicada: así el sistema no vuelve a ofrecer la misma actualización aunque el paquete traiga otro número
    if (preg_match('/^\d+(\.\d+){1,3}$/', (string) $a['version'])) @file_put_contents($base . '/lib/version.php', "<?php\nconst RCC_VERSION = '" . $a['version'] . "';\n");
    if (function_exists('opcache_reset')) @opcache_reset();
    ajuste_guardar('licencia_cache', '');
    return ['archivos' => $n, 'version' => $a['version']];
}

/* ---------- Avisos de pago al proveedor: se guardan primero en esta instalación y se envían al panel de licencias (con reintentos) ---------- */
function pagos_cola() { $j = json_decode((string) ajuste('pago_cola', ''), true); return is_array($j) ? $j : []; }
function pagos_cola_guardar($L) { ajuste_guardar('pago_cola', json_encode(array_values($L), JSON_UNESCAPED_UNICODE)); }
function pagos_reenviar($forzar = false) {
    $L = pagos_cola(); if (!$L) return;
    $url = (string) cfg('licencia_url'); if (!$url) return;
    $dest = preg_replace('#api\.php(\?.*)?$#', '', $url) . 'pago.php'; $clave = (string) cfg('licencia_clave', ''); $ahora = time(); $cambio = false;
    foreach ($L as $i => &$it) {
        if (!$forzar && ($it['ult'] ?? 0) > $ahora - 60) continue;
        $it['ult'] = $ahora; $it['n'] = ($it['n'] ?? 0) + 1; $cambio = true;
        $body = json_encode(['clave' => $clave, 'datos' => $it['f'] + ['id' => $it['id']]], JSON_UNESCAPED_UNICODE); $r = null; $code = 0;
        if (function_exists('curl_init')) { $ch = curl_init($dest); curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_FOLLOWLOCATION => true]); $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); if (PHP_VERSION_ID < 80000) curl_close($ch); /* 1.8.6: obsoleta en PHP 8.5, sin efecto desde PHP 8 */ }
        else { $r = @file_get_contents($dest, false, stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/json\r\n", 'content' => $body, 'timeout' => 8, 'ignore_errors' => true]])); $code = $r && strpos($r, '"ok":true') !== false ? 200 : 0; }
        $j = $r ? json_decode((string) $r, true) : null;
        if ($code === 200 && !empty($j['ok'])) { unset($L[$i]); continue; }
        if (in_array($code, [400, 404, 429], true) && is_array($j) && !empty($j['error']) && $code !== 404) { unset($L[$i]); continue; } // rechazado por datos: no se reintenta
        if (empty($it['mail']) && ($it['n'] ?? 0) >= 2) { // respaldo: correo al proveedor con la cuenta de salida de esta instalación
            try { require_once __DIR__ . '/correo.php'; $e = licencia_estado(); $para = filter_var($e['proveedor']['correo'] ?? '', FILTER_VALIDATE_EMAIL) ?: 'erickbaezve@gmail.com'; $f = $it['f'];
                $txt = "Pago reportado desde " . ($_SERVER['HTTP_HOST'] ?? '') . " (" . (string) ($e['empresa'] ?? '') . ")\n\nMonto: {$f['monto']}\nReferencia: {$f['ref']}\nMétodo: {$f['metodo']}\nFecha: {$f['fecha']}\nMeses que cubre: {$f['meses']}\nNota: {$f['nota']}\n\nRegístrelo manualmente en el panel de licencias (Registrar pago).";
                enviar_correo($para, 'Pago reportado · ' . mb_substr((string) ($e['empresa'] ?? $_SERVER['HTTP_HOST'] ?? ''), 0, 60), $txt, correo_plantilla('Pago reportado', '<p style="margin:0">' . htmlspecialchars((string) ($e['empresa'] ?? '')) . ' (' . htmlspecialchars((string) ($_SERVER['HTTP_HOST'] ?? '')) . ') reportó un pago. Regístrelo manualmente en el panel de licencias (Registrar pago).</p>', 'ok', array_values(array_filter([['Monto', (string) $f['monto']], ['Referencia', (string) $f['ref']], ['Método', (string) $f['metodo']], ['Fecha', (string) $f['fecha']], ['Meses que cubre', (string) $f['meses']], ['Nota', (string) $f['nota']]], fn($x) => $x[1] !== '')), null, '', 'PAGO')); $it['mail'] = 1; } catch (Throwable $x) {}
        }
        if (($it['n'] ?? 0) > 60) unset($L[$i]);
    } unset($it);
    if ($cambio) pagos_cola_guardar($L);
}
