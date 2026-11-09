<?php
/* Acciones agregadas en 1.4.0 (se incluye desde api/index.php; no se abre directo). */
if (!defined('RCC_API')) { http_response_code(403); exit; }

function solo_admin() { $u = usuario_actual(); if ($u['rol'] !== 'admin') err('Solo el administrador.', 403); return $u; }

switch ($r) {

case 'seguridad_prueba': {
    // Revisión de seguridad (solo administrador): comprueba desde el propio servidor que los archivos privados NO se pueden descargar.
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
        $ch = curl_init($base . $t[0]); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_FOLLOWLOCATION => false, CURLOPT_RANGE => '0-399', CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0, CURLOPT_USERAGENT => 'rcc-autoprueba']);
        $b = curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); $er = curl_errno($ch); curl_close($ch);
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
    limite('gps:' . ip_cliente(), 20000, 10); if ($idg !== '') limite('gpsd:' . $idg, 300, 10);
    if (!licencia_funcion('gps')) err('El rastreo GPS no está incluido en el plan contratado.', 402);
    [$code, $msg] = gps_recibir();
    if ($code !== 200) err($msg, $code);
    echo '[]'; exit; // OwnTracks espera un arreglo JSON
}
case 'gps_dispositivos': {
    require_once __DIR__ . '/../lib/gps.php';
    $u = usuario_actual(); if (!in_array($u['rol'], ['admin', 'operador'], true)) err('Sin permiso', 403);
    if (!licencia_funcion('gps')) responder(['dispositivos' => [], 'plan' => false]);
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        esquema_gps_asig();
        $L = q('SELECT id, imei, nombre, protocolo, placa, servicio_id, activo, ultimo, lat, lon, vel, asig_tipo, asig_id, asig_nombre, plataforma, url_externa, intervalo FROM gps_dispositivos ORDER BY nombre')->fetchAll();
        responder(['dispositivos' => $L, 'url' => url_base() . 'api/index.php?r=gps']);
    }
    if ($u['rol'] !== 'admin') err('Solo el administrador.', 403);
    $in = entrada(); $imei = preg_replace('/[^A-Za-z0-9_.:-]/', '', (string) ($in['imei'] ?? ''));
    if (!empty($in['borrar'])) { q('DELETE FROM gps_dispositivos WHERE imei=?', [$imei]); auditar('gps_borrar', $imei, $u['id']); responder(['ok' => true]); }
    if (strlen($imei) < 3) err('Escriba el identificador del equipo (IMEI o el ID que muestra la app).');
    $prot = in_array($in['protocolo'] ?? '', ['owntracks', 'traccar-client', 'gpslogger', 'traccar-servidor', 'teltonika', 'concox', 'webhook', 'externa'], true) ? $in['protocolo'] : 'webhook';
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
case 'gps_ruta': {
    $u = usuario_actual(); if ($u['rol'] === 'escolta') err('Sin permiso', 403);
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
    solo_post(); $a = usuario_actual(); if ($a['rol'] !== 'admin') err('Solo el administrador.', 403);
    $in = entrada(); $u = q1('SELECT * FROM usuarios WHERE id=?', [(string) ($in['uid'] ?? '')]);
    if (!$u || $u['rol'] === 'escolta') err('Usuario no encontrado.', 404);
    if ($u['rol'] === 'admin' && $u['id'] !== $a['id'] && $a['id'] !== primer_admin_id()) err('Solo el administrador principal puede restablecer a otro administrador.', 403);
    foreach (['2fa:', '2fa_disp:', '2fa_canal:', 'totp_p:', '2fa_metodo:', '2fa_cfg:', 'passkeys:'] as $k) { try { ajuste_guardar($k . $u['id'], ''); } catch (Throwable $e) {} }
    q('UPDATE usuarios SET totp=NULL, intentos=0, bloqueado_hasta=0 WHERE id=?', [$u['id']]); q('DELETE FROM sesiones WHERE usuario_id=?', [$u['id']]);
    auditar('dos_pasos_restablecido', $u['usuario'], $a['id'], 'aviso'); responder(['ok' => true]);
}
case 'dos_pasos': {
    $u = usuario_actual(); if ($u['rol'] === 'escolta') err('No aplica al custodio.', 400);
    require_once __DIR__ . '/../lib/mensajeria.php';
    $in = $_SERVER['REQUEST_METHOD'] === 'POST' ? entrada() : []; $acc = (string) ($in['accion'] ?? '');
    $pf = doc_get('perfiles/' . $u['id']) ?: []; $correo = (string) ($pf['correo'] ?? ''); $tel = (string) ($pf['tel'] ?? '');
    $conf_clave = function () use ($u, $in) { confirmar_accion($u, $in); };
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
        if (!dos_enviar($cn, $c, $correo, $tel, $pf)) err('No se pudo enviar el código por ' . dos_nombre($cn) . '. Revise la configuración de ese canal.', 503);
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
    if ($acc === 'quitar') {
        $conf_clave(); q('UPDATE usuarios SET totp=NULL WHERE id=?', [$u['id']]);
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
        passkeys_guardar($u['id'], $PK); $agregarAct('passkey'); if (count($PK) === 1) ajuste_guardar('2fa_metodo:' . $u['id'], 'passkey');
        auditar('dos_pasos_passkey', 'registrada', $u['id'], 'aviso'); responder(['ok' => true]);
    }
    if ($acc === 'passkey_quitar') {
        $conf_clave(); $id = (string) ($in['id'] ?? ''); $PK = array_values(array_filter(passkeys_de($u['id']), fn($c) => $c['id'] !== $id)); passkeys_guardar($u['id'], $PK);
        if (!$PK && (string) ajuste('2fa_metodo:' . $u['id'], '') === 'passkey') $fallback();
        auditar('dos_pasos_passkey', 'quitada', $u['id'], 'aviso'); responder(['ok' => true]);
    }
    err('Acción no válida.');
}

/* ----- Sesiones: el administrador cierra las sesiones de un usuario (p. ej. perdió el teléfono) ----- */
case 'sesiones_cerrar': {
    solo_post(); $a = solo_admin(); $uid = (string) (entrada()['uid'] ?? '');
    $n = q('DELETE FROM sesiones WHERE usuario_id=?', [$uid])->rowCount();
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

/* ----- Bitácora de seguridad ----- */
case 'auditoria': {
    $a = solo_admin(); $niv = (string) ($_GET['nivel'] ?? '');
    $sql = 'SELECT a.t, a.accion, a.detalle, a.ip, a.nivel, u.nombre, u.usuario FROM auditoria a LEFT JOIN usuarios u ON u.id=a.usuario_id';
    $p = []; if (in_array($niv, ['aviso', 'critico'], true)) { $sql .= ' WHERE a.nivel=?'; $p[] = $niv; }
    responder(['eventos' => q($sql . ' ORDER BY a.id DESC LIMIT 300', $p)->fetchAll()]);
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
    confirmar_accion($a, $in);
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
        responder(['sms_hoy' => sms_hoy(), 'sms_tope' => sms_tope(), 'sms_agotado' => sms_agotado(), 'sms' => sms_cfg(), 'whatsapp' => wa_cfg(), 'sms_clave' => (bool) cfg('sms_clave') || (bool) cfg('sms_token'), 'wa_token' => (bool) cfg('wa_token'), 'resumen' => $q, 'ultimos' => $ult]);
    }
    $in = entrada(); $sec = [];
    if (($in['sms_clave'] ?? '') !== '') $sec['sms_clave'] = (string) $in['sms_clave'];
    if (($in['sms_token'] ?? '') !== '') $sec['sms_token'] = (string) $in['sms_token'];
    if (($in['wa_token'] ?? '') !== '') $sec['wa_token'] = (string) $in['wa_token'];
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
