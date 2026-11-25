<?php
/* Mensajería automática: SMS y WhatsApp (API de Meta).
   Solo dos eventos por servicio: salida (inicio de ruta) y entrega. Cada canal y cada plantilla se activa
   o desactiva en Configuración → Mensajería (documento config/general → mensajeria).

   SMS con un celular Android como pasarela («SMS Gateway for Android», código abierto, sms-gate.app):
   - nube: https://api.sms-gate.app/3rdparty/v1/message  · local: http://IP-DEL-TELEFONO:8080/message
   Para que el operador no bloquee la línea: cola con espera variable entre envíos, tope por hora y por día,
   textos distintos y cortos, sin reintentos a números que fallan, y botón de pausa.
   También admite Twilio y una pasarela HTTP genérica. Los secretos van cifrados en config.local.php. */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/docs.php';
require_once __DIR__ . '/seguridad.php';

function msg_cfg() { $c = (doc_get('config/general') ?: [])['mensajeria'] ?? []; return is_array($c) ? $c : []; }
function sms_cfg() { $s = msg_cfg()['sms'] ?? []; return array_merge(['activo' => false, 'proveedor' => 'android', 'url' => 'https://api.sms-gate.app/3rdparty/v1/message', 'usuario' => '', 'desde' => '', 'porHora' => 30, 'porDia' => 150, 'minSeg' => 10, 'maxSeg' => 20, 'pausado' => false, 'eventos' => ['inicio' => true, 'entrega' => true]], is_array($s) ? $s : []); }
function wa_cfg() { $w = msg_cfg()['whatsapp'] ?? []; return array_merge(['activo' => false, 'proveedor' => 'meta', 'owa_url' => '', 'owa_sesion' => 'custodiapp', 'wuz_url' => '', 'evo_url' => '', 'evo_instancia' => 'custodiapp', 'bly_url' => '', 'bly_instancia' => 'custodiapp', 'phoneId' => '', 'plantillas' => ['inicio' => ['activo' => true, 'nombre' => 'inicio_servicio', 'idioma' => 'es'], 'entrega' => ['activo' => true, 'nombre' => 'entrega_servicio', 'idioma' => 'es'], 'reenvio' => ['activo' => false, 'nombre' => 'reporte_servicio', 'idioma' => 'es'], 'codigo' => ['activo' => false, 'nombre' => 'codigo_acceso', 'idioma' => 'es']]], is_array($w) ? $w : []); }
// Contador diario de SMS: se reinicia a las 12:00 a. m. (hora de la empresa). Al llegar al tope se bloquea el envío.
function medianoche_ms() { $z = (string) (((doc_get('config/general') ?: [])['marca']['tz']) ?? 'America/Caracas'); try { $d = new DateTime('today', new DateTimeZone($z ?: 'America/Caracas')); } catch (Throwable $e) { $d = new DateTime('today'); } return $d->getTimestamp() * 1000; }
function sms_hoy() { try { return (int) q1("SELECT COUNT(*) n FROM mensajes_cola WHERE canal='sms' AND estado='enviado' AND enviado>=?", [medianoche_ms()])['n']; } catch (Throwable $e) { return 0; } }
function sms_tope() { return max(1, (int) sms_cfg()['porDia']); }
function sms_agotado() { return sms_hoy() >= sms_tope(); }
// SMS para códigos de acceso: solo con una pasarela empresarial (Twilio o una pasarela HTTP contratada). Las pasarelas de teléfono (Android, Traccar, TextBee) son limitadas y no se usan para ingresar.
function sms_empresarial() { $s = sms_cfg(); return sms_activo() && in_array($s['proveedor'] ?? '', ['twilio', 'http'], true); }
function sms_activo() { $s = sms_cfg(); return !empty($s['activo']) && empty($s['pausado']) && licencia_ok_funcion('sms'); }
function wa_activo() { $w = wa_cfg();
    // 1.9.9: proveedor alterno OpenWA (no oficial): sin Phone Number ID ni token de Meta
    // 1.9.39: también WuzAPI, Evolution API y Baileys API (pasarelas.php)
    if (($w['proveedor'] ?? 'meta') !== 'meta') { require_once __DIR__ . '/pasarelas.php'; return !empty($w['activo']) && gw_listo() && licencia_ok_funcion('whatsapp'); }
    return !empty($w['activo']) && $w['phoneId'] !== '' && cfg('wa_token') && licencia_ok_funcion('whatsapp'); }
function licencia_ok_funcion($f) { if (!function_exists('licencia_funcion')) require_once __DIR__ . '/licencia.php'; try { return licencia_funcion($f); } catch (Throwable $e) { return true; } }

function num_intl($n, $cc = null) {
    $d = preg_replace('/\D/', '', (string) $n); if ($d === '') return '';
    if ($cc === null) $cc = (string) (((doc_get('config/general') ?: [])['marca']['cc']) ?? '58');
    if (strlen($d) <= 10 && $d[0] === '0') $d = $cc . substr($d, 1); elseif (strlen($d) <= 10) $d = $cc . $d;
    return '+' . $d;
}

/* ----- Envío directo (lo usa también la verificación en dos pasos) ----- */
function sms_enviar_ahora($tel, $texto, $registrar = true) {
    $s = sms_cfg(); $to = num_intl($tel); if (!$to) throw new RuntimeException('Número no válido');
    if (sms_agotado()) throw new RuntimeException('Se alcanzó el tope de ' . sms_tope() . ' SMS de hoy. Se reinicia a las 12:00 a. m.');
    $p = $s['proveedor'];
    if ($p === 'traccar') { // Traccar SMS Gateway (app gratis): URL que muestra la app + token
        $r = http_post($s['url'], json_encode(['to' => $to, 'message' => $texto], JSON_UNESCAPED_UNICODE), ['Content-Type: application/json', 'Authorization: ' . cfg('sms_clave')]);
    } elseif ($p === 'textbee') { // TextBee (código abierto): ID del dispositivo + API key
        $r = http_post('https://api.textbee.dev/api/v1/gateway/devices/' . rawurlencode($s['usuario']) . '/send-sms', json_encode(['recipients' => [$to], 'message' => $texto], JSON_UNESCAPED_UNICODE), ['Content-Type: application/json', 'x-api-key: ' . cfg('sms_clave')]);
    } elseif ($p === 'twilio') {
        $sid = $s['usuario']; $r = http_post("https://api.twilio.com/2010-04-01/Accounts/$sid/Messages.json", http_build_query(['To' => $to, 'From' => $s['desde'], 'Body' => $texto]), ['Content-Type: application/x-www-form-urlencoded'], $sid . ':' . cfg('sms_clave'));
    } elseif ($p === 'http') {
        $r = http_post($s['url'], json_encode(['to' => $to, 'message' => $texto], JSON_UNESCAPED_UNICODE), ['Content-Type: application/json', 'Authorization: Bearer ' . cfg('sms_token')]);
    } else { // android (SMS Gateway for Android: nube o red local)
        $r = http_post($s['url'], json_encode(['message' => $texto, 'phoneNumbers' => [$to]], JSON_UNESCAPED_UNICODE), ['Content-Type: application/json'], $s['usuario'] . ':' . cfg('sms_clave'));
    }
    if ($r[0] < 200 || $r[0] >= 300) throw new RuntimeException('Pasarela SMS respondió ' . $r[0] . ': ' . mb_substr($r[1], 0, 160));
    ajuste_guardar('sms_ult', (string) time());
    // Los envíos directos (código de acceso, prueba) también cuentan en el tope del día
    if ($registrar) q('INSERT INTO mensajes_cola (canal, para, texto, carga, clave, estado, intentos, creado, enviado) VALUES (?,?,?,?,?,?,?,?,?)', ['sms', $to, '[directo]', '{}', '', 'enviado', 1, ahora_ms(), ahora_ms()]);
    return true;
}
// Código de acceso por WhatsApp (plantilla de categoría «Autenticación» con botón de copiar código)
function wa_enviar_codigo($tel, $codigo) {
    $w = wa_cfg(); $pl = $w['plantillas']['codigo'] ?? null; if (!$pl || empty($pl['activo'])) throw new RuntimeException('Plantilla de código desactivada');
    if (($w['proveedor'] ?? 'meta') !== 'meta') { require_once __DIR__ . '/pasarelas.php'; $emp = (string) (((doc_get('config/general') ?: [])['marca']['nombre']) ?? 'Custodiapp');
        gw_texto($tel, "Su código de verificación de $emp es: $codigo\nVence en 10 minutos. No lo comparta con nadie."); return true; }
    $to = ltrim(num_intl($tel), '+');
    $body = ['messaging_product' => 'whatsapp', 'to' => $to, 'type' => 'template', 'template' => ['name' => $pl['nombre'], 'language' => ['code' => $pl['idioma'] ?? 'es'], 'components' => [
        ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $codigo]]], ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $codigo]]]]]];
    $r = http_post('https://graph.facebook.com/v20.0/' . rawurlencode($w['phoneId']) . '/messages', json_encode($body, JSON_UNESCAPED_UNICODE), ['Content-Type: application/json', 'Authorization: Bearer ' . cfg('wa_token')]);
    if ($r[0] < 200 || $r[0] >= 300) throw new RuntimeException('WhatsApp respondió ' . $r[0]);
    return true;
}
function wa_codigo_activo() { $w = wa_cfg(); return wa_activo() && !empty($w['plantillas']['codigo']['activo']); }
function wa_enviar_plantilla($tel, $plantilla, $idioma, array $params, array $extra = []) {
    $w = wa_cfg(); $to = ltrim(num_intl($tel), '+');
    if (($w['proveedor'] ?? 'meta') !== 'meta') { require_once __DIR__ . '/pasarelas.php'; gw_texto($to, owa_texto_plantilla($plantilla, $params)); // 1.9.9: OpenWA no usa plantillas
        // 1.9.38: con OpenWA el aviso va además con el pin de la ubicación y, en la entrega, las fotos del comprobante (selladas)
        try { $ll = preg_match('/^\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)\s*$/', (string) ($extra['coords'] ?? ''), $mm) ? [$mm[1], $mm[2]] : null;
            if ($ll) gw_ubicacion($to, $ll[0], $ll[1], (string) ($extra['lugar'] ?? ''));
            require_once __DIR__ . '/almacen.php';
            foreach (array_slice((array) ($extra['fotos'] ?? []), 0, 3) as $i => $fid) { $f = q1('SELECT * FROM fotos WHERE id=?', [preg_replace('/[^a-f0-9]/', '', (string) $fid)]); $b = $f ? almacen_leer($f['almacen'], $f['clave']) : null; if ($b) gw_imagen($to, $b, (string) $f['tipo'], $i === 0 ? (string) ($extra['pie'] ?? '') : ''); }
        } catch (Throwable $e) { error_log('[rcc] openwa extras: ' . $e->getMessage()); }
        return true; }
    $body = ['messaging_product' => 'whatsapp', 'to' => $to, 'type' => 'template', 'template' => ['name' => $plantilla, 'language' => ['code' => $idioma ?: 'es'],
        'components' => [['type' => 'body', 'parameters' => array_map(fn($v) => ['type' => 'text', 'text' => mb_substr((string) $v, 0, 200)], $params)]]]];
    $r = http_post('https://graph.facebook.com/v20.0/' . rawurlencode($w['phoneId']) . '/messages', json_encode($body, JSON_UNESCAPED_UNICODE), ['Content-Type: application/json', 'Authorization: Bearer ' . cfg('wa_token')]);
    if ($r[0] < 200 || $r[0] >= 300) throw new RuntimeException('WhatsApp respondió ' . $r[0] . ': ' . mb_substr($r[1], 0, 200));
    return true;
}
function http_post($url, $body, $headers = [], $basic = null) {
    $fija = preg_match('#^https?://#i', (string) $url) ? url_ip_fija($url) : null; if ($fija === null) throw new RuntimeException('URL de pasarela no válida');
    $ch = curl_init($url); if ($fija) curl_setopt($ch, CURLOPT_RESOLVE, $fija); // 1.7.5: conexión a la IP ya revisada
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS]);
    if ($basic) curl_setopt($ch, CURLOPT_USERPWD, $basic);
    $out = (string) curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); $e = curl_error($ch); if (PHP_VERSION_ID < 80000) curl_close($ch); /* 1.8.6: obsoleta en PHP 8.5, sin efecto desde PHP 8 */
    if ($code === 0) throw new RuntimeException('Sin conexión con la pasarela: ' . $e);
    return [$code, $out];
}

/* ----- Cola con ritmo seguro ----- */
function msg_encolar($canal, $para, $texto, $extra = []) {
    $para = num_intl($para); if (!$para) return false;
    if ((int) ajuste('msg_malo:' . $para, 0) >= 3) return false; // número que falló 3 veces: no se insiste
    $dup = q1("SELECT id FROM mensajes_cola WHERE canal=? AND para=? AND clave=?", [$canal, $para, $extra['clave'] ?? '']);
    if ($dup && ($extra['clave'] ?? '') !== '') return false; // mismo evento ya en cola o enviado
    // Tope diario alcanzado: no se encola (se registra como «omitido» para que se vea en el panel)
    $est = 'pendiente'; if ($canal === 'sms') { $pend = (int) q1("SELECT COUNT(*) n FROM mensajes_cola WHERE canal='sms' AND estado='pendiente'")['n']; if (sms_hoy() + $pend >= sms_tope()) $est = 'omitido'; }
    q('INSERT INTO mensajes_cola (canal, para, texto, carga, clave, estado, intentos, creado, error) VALUES (?,?,?,?,?,?,?,?,?)', [$canal, $para, mb_substr($texto, 0, 600), json_encode($extra, JSON_UNESCAPED_UNICODE), $extra['clave'] ?? '', $est, 0, ahora_ms(), $est === 'omitido' ? 'Tope diario de SMS alcanzado' : null]);
    return true;
}
// Envía como máximo $max mensajes respetando la espera y los topes. Se llama desde la sincronización y el cron.
function msg_procesar($max = 1) {
    try { $pend = q("SELECT * FROM mensajes_cola WHERE estado='pendiente' ORDER BY id LIMIT 20")->fetchAll(); } catch (Throwable $e) { return 0; }
    if (!$pend) return 0;
    $n = 0; $s = sms_cfg();
    foreach ($pend as $m) {
        if ($n >= $max) break;
        if ($m['canal'] === 'sms') {
            if (!sms_activo()) continue;
            $espera = (int) ajuste('sms_espera', 0); if (time() < $espera) continue;
            $h = (int) q1("SELECT COUNT(*) n FROM mensajes_cola WHERE canal='sms' AND estado='enviado' AND enviado>?", [ahora_ms() - 3600000])['n'];
            if (sms_agotado()) { q("UPDATE mensajes_cola SET estado='omitido', error='Tope diario de SMS alcanzado' WHERE id=?", [$m['id']]); continue; }
            if ($h >= max(1, (int) $s['porHora'])) continue; // tope por hora: espera en cola unos minutos
        } elseif ($m['canal'] === 'whatsapp' && !wa_activo()) continue;
        try {
            if ($m['canal'] === 'sms') { sms_enviar_ahora($m['para'], $m['texto']); ajuste_guardar('sms_espera', (string) (time() + random_int(max(5, (int) $s['minSeg']), max((int) $s['minSeg'] + 1, (int) $s['maxSeg'])))); }
            else { $c = json_decode($m['carga'], true) ?: []; wa_enviar_plantilla($m['para'], $c['plantilla'] ?? '', $c['idioma'] ?? 'es', $c['params'] ?? [], (array) ($c['extra'] ?? [])); }
            q("UPDATE mensajes_cola SET estado='enviado', enviado=?, intentos=intentos+1 WHERE id=?", [ahora_ms(), $m['id']]); $n++;
        } catch (Throwable $e) {
            $i = (int) $m['intentos'] + 1;
            q('UPDATE mensajes_cola SET intentos=?, error=?, estado=? WHERE id=?', [$i, mb_substr($e->getMessage(), 0, 250), $i >= 3 ? 'fallido' : 'pendiente', $m['id']]);
            if ($i >= 3) ajuste_guardar('msg_malo:' . $m['para'], (string) ((int) ajuste('msg_malo:' . $m['para'], 0) + 1));
            if ($m['canal'] === 'sms') ajuste_guardar('sms_espera', (string) (time() + 60)); // ante error, pausa 1 minuto
            $n++;
        }
    }
    return $n;
}

/* 1.9.38: lo que se agrega al aviso cuando WhatsApp va por OpenWA: ubicación del último reporte y, en la entrega, sus fotos */
function msg_extra_wa($srvId, $s, $tipo) {
    $o = ['coords' => str_replace(' ', '', (string) ($s['coords'] ?? '')), 'lugar' => (string) ($s['ubicacion'] ?? '')];
    if ($tipo === 'entrega') { $u = null; foreach (q("SELECT data FROM docs WHERE coll=? AND eliminado=0", ['servicios/' . $srvId . '/reportes'])->fetchAll() as $r) { $h = json_decode((string) $r['data'], true); if (is_array($h) && ($h['estado'] ?? '') === 'entregado' && (!$u || strcmp((string) ($h['t'] ?? ''), (string) ($u['t'] ?? '')) > 0)) $u = $h; }
        if ($u) { $o['fotos'] = array_values(array_slice((array) ($u['fotos'] ?? []), 0, 3)); $o['pie'] = 'Comprobante de entrega · Guía ' . ($s['numero'] ?? ''); } }
    return $o;
}
/* ----- Eventos de servicio: salida y entrega ----- */
function msg_evento_servicio($srvId, $tipo) {
    if (!in_array($tipo, ['inicio', 'entrega'], true)) return;
    $s = doc_get('servicios/' . $srvId); if (!$s) return;
    $m = (doc_get('config/general') ?: [])['marca'] ?? []; $emp = mb_substr((string) ($m['nombre'] ?? 'Sala de control'), 0, 30);
    $A = explode(' (', (string) ($s['origen'] ?? ''))[0]; $B = explode(' (', (string) ($s['destino'] ?? ''))[0];
    $hora = hora_local(null, 'd/m h:i a');
    $destinos = [];
    foreach ((array) ($s['correos'] ?? []) as $c) { if (($c['activo'] ?? true) !== false && !empty($c['tel'])) $destinos[] = $c; }
    $sc = sms_cfg(); $wc = wa_cfg();
    foreach ($destinos as $c) {
        if (!empty($sc['activo']) && !empty($sc['eventos'][$tipo]) && ($c['sms'] ?? true) !== false) {
            // Texto corto y distinto en cada envío (guía, ruta y hora) para no parecer envío masivo
            $txt = $tipo === 'inicio' ? "$emp: su carga guía " . ($s['numero'] ?? '') . " salió de $A hacia $B ($hora)." : "$emp: carga guía " . ($s['numero'] ?? '') . " entregada en $B ($hora). Gracias.";
            msg_encolar('sms', $c['tel'], $txt, ['clave' => $srvId . ':' . $tipo]);
        }
        $pl = $wc['plantillas'][$tipo] ?? null;
        if (!empty($wc['activo']) && $pl && !empty($pl['activo']) && ($c['wa'] ?? true) !== false)
            msg_encolar('whatsapp', $c['tel'], '', ['clave' => $srvId . ':' . $tipo, 'plantilla' => $pl['nombre'], 'idioma' => $pl['idioma'] ?? 'es', 'params' => [$c['nombre'] ?: 'cliente', $s['numero'] ?? '', "$A → $B", $hora], 'extra' => msg_extra_wa($srvId, $s, $tipo)]);
    }
}

/* ----- Código de verificación en dos pasos: canales disponibles y envío ----- */
function dos_canales($correo, $tel, $perfil = []) {
    $c = [];
    if (filter_var($correo, FILTER_VALIDATE_EMAIL)) $c[] = 'correo';
    if ($tel && sms_empresarial() && !sms_agotado()) $c[] = 'sms';
    if ($tel && wa_codigo_activo()) $c[] = 'whatsapp';
    try { require_once __DIR__ . '/telegram.php'; if (tg_token() && (($tel && tg_chat_de($tel)) || (!empty($perfil['telegram']) && tg_chat_de($perfil['telegram'])))) $c[] = 'telegram'; } catch (Throwable $e) {}
    return $c;
}
function dos_enviar($canal, $c, $correo, $tel, $perfil = [], $motivo = 'ingreso') {
    /* 1.9.77: cada código dice para qué es (ingresar, actualizar, restaurar…) en el idioma de la persona */
    require_once __DIR__ . '/correo.php'; require_once __DIR__ . '/avisos.php';
    $L = av_idioma($perfil); $M = cod_motivo($motivo, $L); $venc = ['es' => 'Vence en 10 min. No lo comparta.', 'en' => 'Expires in 10 min. Do not share it.', 'pt' => 'Vence em 10 min. Não compartilhe.'][$L];
    $corto = $M['titulo'] . ": $c. " . $venc;
    try {
        if ($canal === 'sms') return (bool) sms_enviar_ahora($tel, $corto);
        if ($canal === 'whatsapp') return (bool) wa_enviar_codigo($tel, $c);
        if ($canal === 'telegram') { require_once __DIR__ . '/telegram.php'; $ch = ($tel ? tg_chat_de($tel) : null) ?: (!empty($perfil['telegram']) ? tg_chat_de($perfil['telegram']) : null); if (!$ch) return false; tg_enviar([$ch], '🔐 <b>' . htmlspecialchars($M['titulo']) . "</b>\n<code>$c</code>\n" . htmlspecialchars($venc)); return true; }
        enviar_correo([$correo], $M['titulo'] . ': ' . $c, $M['texto'] . "\n\n" . $c . "\n\n" . $venc, correo_codigo_html($M['titulo'], $c, htmlspecialchars($M['texto']), ['tono' => $M['tono'], 'idioma' => $L, 'accion' => $M['titulo'], 'usuario' => (string) ($perfil['nombre'] ?? ''), 'equipo' => av_equipo(), 'ip' => function_exists('ip_cliente') ? ip_cliente() : '']));
        return true;
    } catch (Throwable $e) { error_log('[rcc] 2fa: ' . $e->getMessage()); return false; }
}

/* ----- Método de verificación en dos pasos de cada usuario ----- */
function dos_nombre($c) { return ['correo' => 'correo', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp', 'telegram' => 'Telegram', 'app' => 'la app de códigos', 'passkey' => 'passkey'][$c] ?? $c; }
function dos_destino($canal, $correo, $tel, $perfil = []) {
    if ($canal === 'correo') return preg_replace('/^(.).*(@.*)$/', '$1•••$2', $correo);
    if ($canal === 'telegram') return 'su Telegram';
    return '•••' . substr(preg_replace('/\D/', '', $tel), -3);
}
// Método elegido por el usuario (o el que le corresponde por lo que ya tenía) y canales por los que se enviaría el código
/* Métodos de verificación que la persona ya tiene a mano (todos pueden usarse al iniciar sesión, no solo el principal) */
/* Métodos que la persona PUEDE usar (están configurados y disponibles) */
function dos_validos($u, $perfil) {
    $l = [];
    if (!empty($u['totp'])) $l[] = 'app';
    if (passkeys_de($u['id'])) $l[] = 'passkey';
    foreach (dos_canales((string) ($perfil['correo'] ?? ''), (string) ($perfil['tel'] ?? ''), $perfil) as $c) $l[] = $c;
    return array_values(array_unique($l));
}
/* Métodos que la persona tiene ENCENDIDOS (pueden ser varios a la vez). Sin elección guardada: todos los válidos. */
function dos_activos($u, $perfil) {
    $v = dos_validos($u, $perfil); $l = json_decode((string) ajuste('2fa_activos:' . $u['id'], ''), true);
    if (!is_array($l)) return $v;
    $l = array_values(array_intersect($l, $v)); return $l ?: $v;
}
function dos_alternos($u, $perfil) { return dos_activos($u, $perfil); }
/* Por qué un canal no está disponible (para decirlo con exactitud en la pantalla) */
function dos_razones($correo, $tel, $perfil = []) {
    $r = [];
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) $r['correo'] = 'sin_correo';
    if (!$tel) { $r['sms'] = 'sin_tel'; $r['whatsapp'] = 'sin_tel'; }
    else { if (!sms_empresarial()) $r['sms'] = 'sms_off'; elseif (sms_agotado()) $r['sms'] = 'sms_agotado'; if (!wa_codigo_activo()) $r['whatsapp'] = 'wa_off'; }
    try { require_once __DIR__ . '/telegram.php'; if (!tg_token()) $r['telegram'] = 'tg_sin_bot'; elseif (!(($tel && tg_chat_de($tel)) || (!empty($perfil['telegram']) && tg_chat_de($perfil['telegram'])))) $r['telegram'] = 'tg_sin_chat'; } catch (Throwable $e) { $r['telegram'] = 'tg_sin_bot'; }
    return $r;
}
function dos_metodo($u, $perfil) {
    $disp = dos_canales((string) ($perfil['correo'] ?? ''), (string) ($perfil['tel'] ?? ''), $perfil);
    $m = (string) ajuste('2fa_metodo:' . $u['id'], ''); $act = dos_activos($u, $perfil);
    if ($act && ($m === '' || !in_array($m, $act, true))) { $m = $act[0]; foreach (['correo', 'app', 'passkey', 'sms', 'telegram', 'whatsapp'] as $x) if (in_array($x, $act, true)) { $m = $x; break; } } // orden por defecto: correo, app, passkey, SMS, Telegram, WhatsApp
    if ($m === '') { if (!empty($u['totp'])) $m = 'app'; else { $pref = (string) ajuste('2fa_canal:' . $u['id'], 'auto'); $m = in_array($pref, ['correo', 'sms', 'whatsapp', 'telegram'], true) ? $pref : 'auto'; } }
    if ($m === 'app' && empty($u['totp'])) $m = 'auto';
    if ($m === 'passkey' && !passkeys_de($u['id'])) $m = 'auto';
    if (in_array($m, ['app', 'passkey'], true)) return ['metodo' => $m, 'envio' => []];
    if (!in_array($m, $disp, true)) { // canal no disponible: se usa el primero que sí lo esté (correo primero)
        $m = ''; foreach (['correo', 'telegram', 'sms', 'whatsapp'] as $x) if (in_array($x, $disp, true)) { $m = $x; break; }
    }
    return ['metodo' => $m, 'envio' => $m ? [$m] : [], 'disponibles' => $disp];
}


/* ----- Confirmación de acciones delicadas (sin claves): código por el método de la persona o código de su app ----- */
function confirmar_accion($u, $in, $motivo = 'confirmar') {
    limite('conf:' . $u['id'], 12, 15);
    $cod = preg_replace('/\D/', '', (string) ($in['conf'] ?? ''));
    $pf = doc_get('perfiles/' . $u['id']) ?: []; $correo = (string) ($pf['correo'] ?? ''); $tel = (string) ($pf['tel'] ?? '');
    $act = dos_activos($u, $pf); $canales = array_values(array_filter(['correo', 'telegram', 'sms', 'whatsapp'], fn($c) => in_array($c, $act, true)));
    if ($cod === '') {
        if ($canales) {
            $c = (string) random_int(100000, 999999); ajuste_guardar('conf:' . $u['id'], json_encode(['h' => password_hash($c, PASSWORD_DEFAULT), 'e' => time() + 600, 'n' => 0]));
            if (dos_enviar($canales[0], $c, $correo, $tel, $pf, $motivo)) responder(['error' => 'confirmar', 'mensaje' => 'Para confirmar escriba el código que le enviamos por ' . dos_nombre($canales[0]) . ' (' . dos_destino($canales[0], $correo, $tel, $pf) . ').'], 403);
        }
        if (!empty($u['totp'])) responder(['error' => 'confirmar', 'mensaje' => 'Para confirmar escriba el código que muestra su app de códigos.'], 403);
        err('No se pudo enviar el código de confirmación. Configure un método de verificación en «Seguridad de mi cuenta».', 400);
    }
    if (!empty($u['totp']) && totp_verificar(descifrar($u['totp']), $cod, $u['id'])) return true;
    $g = json_decode((string) ajuste('conf:' . $u['id'], ''), true);
    if (!$g || ($g['e'] ?? 0) < time() || ($g['n'] ?? 0) >= 5) err('El código venció. Repita la acción para recibir uno nuevo.', 401);
    if (!password_verify($cod, $g['h'])) { $g['n'] = ($g['n'] ?? 0) + 1; ajuste_guardar('conf:' . $u['id'], json_encode($g)); err('Código incorrecto.', 401); }
    ajuste_guardar('conf:' . $u['id'], ''); return true;
}
