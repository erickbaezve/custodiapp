<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/telegram.php';
require_once __DIR__ . '/seguridad.php';
/* Envío de correo: SMTP de la cuenta de la empresa (cPanel, Google Workspace, Microsoft 365,
   Zoho, Amazon SES, SendGrid…) o, si no hay SMTP configurado, mail() del hosting. */

function mime_hdr($s) { return preg_match('/[^\x20-\x7E]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s; }

/* 1.8.7 (auditoría interna): el nombre del remitente va entre comillas (RFC 5322) y sin comillas, barras ni <> internos */
function correo_nombre_hdr($n) { $n = trim(str_replace(['"', '\\', '<', '>'], '', sin_saltos((string) $n))); return preg_match('/[^\x20-\x7E]/', $n) ? mime_hdr($n) : '"' . $n . '"'; }
function armar_mensaje($de, $deNombre, $para, $asunto, $texto, $html, $adjuntos, $responder = null) {
    $asunto = sin_saltos($asunto); $deNombre = sin_saltos($deNombre); $de = sin_saltos($de); $responder = $responder ? sin_saltos($responder) : null;
    $para = array_values(array_filter(array_map('sin_saltos', $para), fn($x) => filter_var($x, FILTER_VALIDATE_EMAIL)));
    $b1 = 'b1_' . bin2hex(random_bytes(8)); $b2 = 'b2_' . bin2hex(random_bytes(8));
    $dom = substr(strrchr($de, '@'), 1) ?: 'localhost';
    $h = [
        'From: ' . correo_nombre_hdr($deNombre ?: $de) . " <$de>",
        'To: ' . implode(', ', $para),
        'Subject: ' . mime_hdr($asunto),
        'Date: ' . date('r'),
        'Message-ID: <' . bin2hex(random_bytes(12)) . "@$dom>",
        'MIME-Version: 1.0',
    ];
    if ($responder) $h[] = "Reply-To: $responder";
    // Imágenes del correo (recorrido, QR) incrustadas en el mensaje: se ven aunque el servidor tenga IP o certificado propio
    $inline = []; if ($html) $html = correo_incrustar($html, $inline);
    if ($html && !$texto) $texto = trim(preg_replace('/[ \t]*\n\s*\n+/', "\n\n", html_entity_decode(strip_tags(preg_replace(['#<style\b[^>]*>.*?</style>#is', '#<br\s*/?>|</(p|div|tr|h\d)>#i'], ['', "\n"], $html)), ENT_QUOTES, 'UTF-8')));
    if ($html) $html = correo_documento($html);
    $alt = "--$b2\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($texto)) .
           ($html ? "--$b2\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) : '') . "--$b2--\r\n";
    $tipoAlt = 'multipart/alternative; boundary="' . $b2 . '"';
    if ($inline) {
        $b3 = 'b3_' . bin2hex(random_bytes(8));
        $rel = "--$b3\r\nContent-Type: $tipoAlt\r\n\r\n$alt";
        foreach ($inline as $cid => $im) $rel .= "--$b3\r\nContent-Type: {$im['tipo']}\r\nContent-Transfer-Encoding: base64\r\nContent-ID: <$cid>\r\nContent-Disposition: inline; filename=\"{$im['nombre']}\"\r\n\r\n" . chunk_split(base64_encode($im['bytes']));
        $alt = $rel . "--$b3--\r\n"; $tipoAlt = 'multipart/related; boundary="' . $b3 . '"';
    }
    if ($adjuntos) {
        $h[] = "Content-Type: multipart/mixed; boundary=\"$b1\"";
        $cuerpo = "--$b1\r\nContent-Type: $tipoAlt\r\n\r\n$alt";
        foreach ($adjuntos as $a) {
            $n = preg_replace('/[^A-Za-z0-9._-]/', '_', $a['filename'] ?? 'adjunto');
            $mt = preg_match('#^[a-z]+/[a-z0-9.+-]+$#i', (string)($a['mimeType'] ?? '')) ? $a['mimeType'] : 'application/octet-stream';
            $cuerpo .= "--$b1\r\nContent-Type: " . $mt . "; name=\"$n\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"$n\"\r\n\r\n" . chunk_split(preg_replace('/\s+/', '', $a['content'] ?? '')) ;
        }
        $cuerpo .= "--$b1--\r\n";
    } else {
        $h[] = "Content-Type: $tipoAlt";
        $cuerpo = $alt;
    }
    return [$h, $cuerpo];
}

function enviar_correo($para, $asunto, $texto, $html, $adjuntos = [], $oculto = false) {
    $modo = cfg('correo_modo', cfg('smtp_host') ? 'smtp' : 'mail');
    $de = cfg('correo_remitente', cfg('smtp_usuario', 'no-responder@' . (function_exists('host_peticion') ? preg_replace('/:\d+$/', '', host_peticion()) : 'localhost')));
    correo_transporte($modo, ['host' => cfg('smtp_host'), 'puerto' => (int) cfg('smtp_puerto', 465), 'seg' => cfg('smtp_seguridad', 'ssl'), 'usuario' => cfg('smtp_usuario'), 'clave' => cfg('smtp_clave'),
        'api_proveedor' => cfg('api_proveedor', 'brevo'), 'api_clave' => cfg('api_clave')], $de, cfg('nombre_remitente', 'Sala de control'), $para, $asunto, $texto, $html, $adjuntos, cfg('responder_a'), $oculto);
}
/* Modos: smtp (puertos 465/587/25/2525), api (Brevo o Resend por HTTPS 443: funciona aunque el hosting bloquee SMTP), mail (función mail() del hosting) */
/* 1.9.19: $oculto = copia oculta: cada destinatario recibe el correo sin ver las direcciones de los demás (el «Para» muestra al
   remitente). Se usa en los reportes, que pueden ir a 20 o más personas de distintas áreas o empresas. */
function correo_transporte($modo, $o, $de, $deNombre, $para, $asunto, $texto, $html, $adjuntos = [], $responder = null, $oculto = false) {
    // 1.9.78: todo correo con HTML sale preparado para el tema claro y el oscuro del teléfono o del programa de correo
    if (is_string($html) && $html !== '') { require_once __DIR__ . '/correo_oscuro.php'; $html = correo_modo_oscuro($html);
        /* 1.9.83: los programas de correo (y el proxy de imágenes de Gmail) guardan los iconos por su dirección: con la versión en la
           dirección, un icono cambiado (p. ej. el de WhatsApp, antes una burbuja) se vuelve a descargar */
        require_once __DIR__ . '/version.php'; $html = preg_replace('#(icons/correo/[a-z]+-[wk]\.png)"#', '$1?v=' . RCC_VERSION . '"', $html); }
    if ($modo === 'api') return correo_api($o['api_proveedor'] ?? 'brevo', $o['api_clave'] ?? '', $de, $deNombre, $para, $asunto, $texto, $html, $adjuntos, $responder, $oculto);
    [$h, $cuerpo] = armar_mensaje($de, $deNombre, $para, $asunto, $texto, $html, $adjuntos, $responder);
    if ($oculto) { foreach ($h as &$x) if (stripos($x, 'To:') === 0) $x = 'To: ' . correo_nombre_hdr($deNombre ?: $de) . ' <' . sin_saltos($de) . '>'; unset($x); }
    if ($modo === 'mail' || empty($o['host'])) {
        $hh = array_values(array_filter($h, fn($x) => stripos($x, 'To:') !== 0 && stripos($x, 'Subject:') !== 0));
        if ($oculto) $hh[] = 'Bcc: ' . implode(', ', array_map('sin_saltos', $para));
        if (!@mail($oculto ? sin_saltos($de) : implode(', ', $para), mime_hdr($asunto), $cuerpo, implode("\r\n", $hh), '-f' . $de)) throw new RuntimeException('El servidor no pudo enviar el correo (mail).');
        return;
    }
    smtp_enviar($o['host'], (int) $o['puerto'], $o['seg'], $o['usuario'], $o['clave'], $de, $para, implode("\r\n", $h) . "\r\n\r\n" . $cuerpo);
}
function correo_api($prov, $clave, $de, $deNombre, $para, $asunto, $texto, $html, $adjuntos, $responder, $oculto = false) {
    if (!$clave) throw new RuntimeException('Falta la clave API del servicio de correo.');
    $att = array_map(fn($a) => ['name' => $a['filename'] ?? 'adjunto', 'content' => preg_replace('/\s+/', '', $a['content'] ?? '')], $adjuntos ?: []);
    if ($prov === 'resend') {
        $url = 'https://api.resend.com/emails'; $hdr = ['Authorization: Bearer ' . $clave];
        $body = ['from' => ($deNombre ? "$deNombre <$de>" : $de), 'to' => array_values($para), 'subject' => $asunto, 'html' => $html ?: nl2br(htmlspecialchars($texto)), 'text' => $texto ?: strip_tags($html)];
        if ($att) $body['attachments'] = array_map(fn($a) => ['filename' => $a['name'], 'content' => $a['content']], $att);
        // 1.9.82: imágenes incrustadas (fotos del reporte, firma, mapa, logo) como adjuntos en línea con content_id
        $inl = []; $body['html'] = correo_incrustar($body['html'], $inl);
        foreach ($inl as $cid => $x) $body['attachments'][] = ['filename' => $x['nombre'], 'content' => base64_encode($x['bytes']), 'content_id' => $cid];
        if ($responder) $body['reply_to'] = $responder;
        if ($oculto) { $body['to'] = [$de]; $body['bcc'] = array_values($para); }
    } else {
        $url = 'https://api.brevo.com/v3/smtp/email'; $hdr = ['api-key: ' . $clave, 'accept: application/json'];
        $body = ['sender' => ['email' => $de, 'name' => $deNombre ?: $de], 'to' => array_map(fn($x) => ['email' => $x], array_values($para)), 'subject' => $asunto, 'htmlContent' => $html ?: nl2br(htmlspecialchars($texto)), 'textContent' => $texto ?: strip_tags($html)];
        if ($att) $body['attachment'] = $att;
        if ($responder) $body['replyTo'] = ['email' => $responder];
        if ($oculto) { $body['to'] = [['email' => $de]]; $body['bcc'] = array_map(fn($x) => ['email' => $x], array_values($para)); }
    }
    $json = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'timeout' => 25, 'ignore_errors' => true, 'header' => implode("\r\n", array_merge($hdr, ['Content-Type: application/json'])), 'content' => $json]]);
    $r = @file_get_contents($url, false, $ctx); $code = 0;
    foreach (($http_response_header ?? []) as $l) if (preg_match('#^HTTP/\S+ (\d{3})#', $l, $m)) $code = (int) $m[1];
    if ($code < 200 || $code >= 300) { $j = json_decode((string) $r, true); throw new RuntimeException('Servicio de correo ' . ucfirst($prov) . ' respondió ' . ($code ?: 'sin conexión') . ': ' . ($j['message'] ?? substr((string) $r, 0, 160))); }
}

function smtp_enviar($host, $puerto, $seg, $usr, $clave, $de, $para, $data) {
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
    $dest = ($seg === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $puerto;
    $s = @stream_socket_client($dest, $en, $es, 20, STREAM_CLIENT_CONNECT, $ctx);
    if (!$s) { $le = error_get_last(); $det = trim($es . ' ' . preg_replace('/^stream_socket_client\(\): /', '', (string) ($le['message'] ?? ''))); throw new RuntimeException('No se pudo conectar al servidor de correo (' . $det . ')' . (stripos($det, 'certificate') !== false || stripos($det, 'peer') !== false ? ' · el certificado del servidor no coincide con «' . $host . '»: use como servidor SMTP el nombre que figura en el certificado de su hosting (en cPanel, el que muestra «Conectar dispositivos») o el modo API' : '')); }
    stream_set_timeout($s, 30);
    $leer = function () use ($s) { $r = ''; while (($l = fgets($s, 1024)) !== false) { $r .= $l; if (strlen($l) < 4 || $l[3] === ' ') break; } return $r; };
    $cmd = function ($c, $ok) use ($s, $leer) { if ($c !== null) fwrite($s, $c . "\r\n"); $r = $leer(); if (!in_array((int)substr($r, 0, 3), (array)$ok, true)) throw new RuntimeException('SMTP: ' . trim($r)); return $r; };
    $yo = gethostname() ?: 'localhost';
    $cmd(null, 220); $cmd("EHLO $yo", 250);
    if ($seg === 'tls') {
        $cmd('STARTTLS', 220);
        if (!stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLS_CLIENT | (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT') ? STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT : 0))) throw new RuntimeException('No se pudo cifrar la conexión SMTP');
        $cmd("EHLO $yo", 250);
    }
    if ($usr) { $cmd('AUTH LOGIN', 334); $cmd(base64_encode($usr), 334); $cmd(base64_encode($clave), 235); }
    $cmd("MAIL FROM:<$de>", 250);
    $aceptados = 0; $ultimoErr = null;
    foreach ($para as $p) { try { $cmd("RCPT TO:<$p>", [250, 251]); $aceptados++; } catch (Throwable $e) { $ultimoErr = $e; } } // un destinatario rechazado no impide enviar a los demás
    if (!$aceptados) throw $ultimoErr ?: new RuntimeException('Ningún destinatario fue aceptado.');
    $cmd('DATA', 354);
    $data = preg_replace('/^\./m', '..', str_replace(["\r\n", "\n"], ["\n", "\r\n"], $data));
    $cmd($data . "\r\n.", 250); $cmd('QUIT', 221);
    fclose($s);
}

// Cola: se intenta de inmediato y se reintenta en las sincronizaciones siguientes
function correo_encolar($opId, $args, $autor) {
    $para = array_values(array_filter(array_map('trim', is_array($args['to'] ?? null) ? $args['to'] : explode(',', (string)($args['to'] ?? ''))), fn($x) => filter_var($x, FILTER_VALIDATE_EMAIL)));
    if (!$para && empty($args['telegram'])) return 'sin destinatarios';
    q('INSERT INTO correos (op_id, para, asunto, carga, estado, autor, creado) VALUES (?,?,?,?,?,?,?)',
      [$opId, implode(',', $para), mb_substr((string)($args['subject'] ?? ''), 0, 250), json_encode($args, JSON_UNESCAPED_UNICODE), 'pendiente', $autor, ahora_ms()]);
    return null;
}
const CORREO_GRUPO = 40; // destinatarios por envío (Resend admite 50, Brevo 99, Gmail 100, Microsoft 365 500)
const CORREO_MAX = 200;  // tope de destinatarios por reporte
function correo_lista($L) { $o = []; foreach ($L as $x) { $x = trim(sin_saltos((string) $x)); if ($x !== '' && filter_var($x, FILTER_VALIDATE_EMAIL)) $o[strtolower($x)] = $x; } return array_slice(array_values($o), 0, CORREO_MAX); }
/* 1.9.90: orden de envío. Antes salía primero Telegram (una llamada por destinatario y otra por cada foto) y el correo esperaba detrás.
   Ahora sale primero el correo (una sola llamada aunque sean 20 o 40 destinatarios: van en copia oculta) y Telegram después.
   Con $tgDespues (la sincronización de la app) Telegram se envía cuando el teléfono ya recibió la respuesta (fastcgi_finish_request):
   el reporte por correo no espera a Telegram. Mientras Telegram está en curso el correo queda «pendiente» con todos sus destinatarios
   anotados (_ok) y un turno (_tgl): si el proceso se corta, el cron termina solo lo de Telegram, sin repetir el correo. */
/* 1.9.90: entrega ya la respuesta al teléfono y sigue trabajando (PHP-FPM, LiteSpeed; en Apache con mod_php vacía la salida, que ya lleva Content-Length) */
function correo_soltar_respuesta() {
    if (function_exists('fastcgi_finish_request')) { @fastcgi_finish_request(); return; }
    if (function_exists('litespeed_finish_request')) { @litespeed_finish_request(); return; }
    if (PHP_SAPI !== 'cli') { while (ob_get_level() > 0) @ob_end_flush(); @flush(); }
}
/* 1.9.90: $ops = correos de esta misma sincronización: salen primero, aunque haya correos viejos con error en la cola (antes un
   correo que fallaba ocupaba el turno y, en cada sincronización, hacía esperar al reporte nuevo hasta agotar el tiempo del servidor).
   Un correo que falla espera cada vez más antes del siguiente intento (_prox: 1, 2, 4, 8... minutos). */
function correo_procesar_cola($max = 5, $tgDespues = false, $ops = []) {
    $res = []; $tgCola = []; $hechos = 0;
    $ops = array_values(array_filter(array_map('strval', (array) $ops), fn($x) => $x !== '')); $pri = $ops ? 'CASE WHEN op_id IN (' . implode(',', array_fill(0, count($ops), '?')) . ') THEN 0 ELSE 1 END, ' : '';
    foreach (q("SELECT * FROM correos WHERE estado='pendiente' AND intentos < 6 ORDER BY " . $pri . "id LIMIT " . ((int) $max + 20), $ops)->fetchAll() as $c) {
        if ($hechos >= (int) $max) break;
        $a = json_decode($c['carga'], true) ?: []; $tgPend = !empty($a['telegram']) && empty($a['_tg']);
        if ($tgPend && (int) ($a['_tgl'] ?? 0) > time() - 120) continue; // otro proceso está enviando su Telegram
        if ((int) ($a['_prox'] ?? 0) > time() && !in_array((string) $c['op_id'], $ops, true)) continue; // aún no le toca el reintento
        $hechos++;
        $txt = '';
        try {
            $desact = false;
            if ($c['para'] && in_array($a['clave'] ?? '', ['reporte', 'cumplido'], true)) { require_once __DIR__ . '/correos_editables.php'; $desact = !ce_activo((string) $a['clave']); }
            if (!$c['para']) $txt = '';
            elseif ($desact) $txt = 'correo desactivado'; // 1.9.80: reporte o cumplido desactivado en «Correos del sistema» (Telegram sí sale)
            else {
                /* 1.9.19: un reporte puede ir a 20 o más personas. Se limpia la lista (sin repetidos ni direcciones inválidas), se envía en
                   grupos de hasta CORREO_GRUPO con copia oculta y se anota cada grupo enviado: si un grupo falla, el reintento solo manda los que
                   faltan (nadie recibe el mismo reporte dos veces). */
                $L = correo_lista(array_merge(explode(',', $c['para']), in_array($a['clave'] ?? '', ['reporte', 'cumplido'], true) ? ce_copias((string) $a['clave']) : [])); $ya = array_flip((array) ($a['_ok'] ?? [])); $pend = array_values(array_filter($L, fn($x) => !isset($ya[strtolower($x)])));
                foreach (array_chunk($pend, CORREO_GRUPO) as $g) {
                    enviar_correo($g, $a['subject'] ?? '', $a['body'] ?? '', $a['htmlBody'] ?? '', $a['attachments'] ?? [], count($L) > 1);
                    $a['_ok'] = array_values(array_merge((array) ($a['_ok'] ?? []), array_map('strtolower', $g))); q('UPDATE correos SET carga=? WHERE id=?', [json_encode($a, JSON_UNESCAPED_UNICODE), $c['id']]);
                }
                $txt = 'enviado' . (count($L) > 1 ? ' (' . count($L) . ')' : '');
            }
        } catch (Throwable $e) {
            $a['_prox'] = time() + 60 * (2 ** min(6, (int) $c['intentos']));
            q('UPDATE correos SET intentos=intentos+1, error=?, carga=?, estado=CASE WHEN intentos+1>=6 THEN \'fallido\' ELSE estado END WHERE id=?', [mb_substr($e->getMessage(), 0, 250), json_encode($a, JSON_UNESCAPED_UNICODE), $c['id']]);
            $res[$c['op_id']] = 'error: ' . $e->getMessage();
            if (!$tgPend) continue;
            $txt = null; // el correo se reintenta luego; Telegram sale igual (como antes)
        }
        if ($tgPend) {
            $a['_tgl'] = time(); q('UPDATE correos SET carga=? WHERE id=?', [json_encode($a, JSON_UNESCAPED_UNICODE), $c['id']]);
            $tgCola[] = [$c, $a, $txt];
            if ($txt !== null) $res[$c['op_id']] = ($txt !== '' ? $txt . ' · ' : '') . ($tgDespues ? 'Telegram en camino' : '');
        } elseif ($txt !== null) {
            q("UPDATE correos SET estado='enviado', enviado=?, carga='{}', intentos=intentos+1 WHERE id=?", [ahora_ms(), $c['id']]);
            $res[$c['op_id']] = $txt !== '' ? $txt : 'enviado';
        }
    }
    $tgFn = function () use ($tgCola, &$res) {
        foreach ($tgCola as [$c, $a, $txt]) {
            try { $tg = tg_enviar((array) $a['telegram'], $a['body'] ?? '', $a['tgAdjuntos'] ?? ($a['attachments'] ?? []), $a['telegramHtml'] ?? '', $a['coords'] ?? ''); } catch (Throwable $e) { $tg = 'Telegram: ' . $e->getMessage(); }
            if ($txt === null) { $a['_tg'] = 1; unset($a['_tgl']); q('UPDATE correos SET carga=? WHERE id=?', [json_encode($a, JSON_UNESCAPED_UNICODE), $c['id']]); $res[$c['op_id']] .= $tg ? ' · ' . $tg : ''; continue; }
            q("UPDATE correos SET estado='enviado', enviado=?, carga='{}', intentos=intentos+1 WHERE id=?", [ahora_ms(), $c['id']]);
            $res[$c['op_id']] = ($txt !== '' ? $txt : '') . ($tg ? ($txt !== '' ? ' · ' : '') . $tg : '') ?: 'enviado';
        }
    };
    if ($tgCola && $tgDespues) register_shutdown_function(function () use ($tgFn) { ignore_user_abort(true); @set_time_limit(120); correo_soltar_respuesta(); try { $tgFn(); } catch (Throwable $e) { error_log('[rcc] telegram: ' . $e->getMessage()); } });
    elseif ($tgCola) $tgFn();
    return $res;
}

/* Plantilla corporativa para los correos que envía el servidor (código de acceso, clave, pánico, pruebas).
   Mismo diseño que los reportes: encabezado con la marca, franja de color según el tipo y pie de la empresa. */
/* Colores de la empresa (Personalización) y texto que siempre contrasta con cada fondo */
function correo_hex($v, $d) { return is_string($v) && preg_match('/^#[0-9a-f]{6}$/i', $v) ? $v : $d; }
function correo_lum($h) { $c = array_map(function ($x) { $x = hexdec($x) / 255; return $x <= 0.03928 ? $x / 12.92 : pow(($x + 0.055) / 1.055, 2.4); }, [substr($h, 1, 2), substr($h, 3, 2), substr($h, 5, 2)]); return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2]; }
function correo_tinta($bg) { $l = correo_lum($bg); return (1.05 / ($l + 0.05)) >= (($l + 0.05) / (correo_lum('#16202b') + 0.05)) ? '#ffffff' : '#16202b'; }
/* Datos de la empresa en el pie de los correos: los mismos que se escriben en el instalador y en Más → Mi empresa */
function correo_pie_datos($m, $ink) {
    $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); $L = [];
    $leg = trim(implode(' · ', array_filter([trim((string) ($m['razon'] ?? '')), !empty($m['rif']) ? 'RIF ' . trim((string) $m['rif']) : '']))); if ($leg !== '') $L[] = $e($leg);
    $dir = implode(', ', array_filter(array_map(fn($k) => trim((string) ($m[$k] ?? '')), ['direccion', 'ciudad', 'estado', 'pais']))); if ($dir !== '') $L[] = $e($dir);
    $tel = trim((string) ($m['tel'] ?? '')); if ($tel !== '') $L[] = 'Sala de control 24 h: ' . $e($tel);
    $wa = trim((string) ($m['wa'] ?? '')); if ($wa !== '') $L[] = 'WhatsApp: <a href="https://wa.me/' . $e(preg_replace('/\D/', '', $wa)) . '" style="color:' . $ink . '">' . $e($wa) . '</a>';
    $tg = ltrim(trim((string) ($m['tgu'] ?? '')), '@'); if ($tg !== '') $L[] = 'Telegram: ' . ($tg[0] === '+' || ctype_digit($tg) ? $e($tg) : '<a href="https://t.me/' . $e($tg) . '" style="color:' . $ink . '">@' . $e($tg) . '</a>');
    $c = array_filter([trim((string) ($m['correo'] ?? '')), trim((string) ($m['web'] ?? ''))]); if ($c) $L[] = $e(implode(' · ', $c));
    return $L ? '<br>' . implode('<br>', $L) : '';
}
/* Encabezado de marca de los correos del sistema: logo de la empresa (ruta pública api/index.php?r=logo) y/o nombre y eslogan según marca.cabecera */
function correo_cabecera($m, $nom, $ini, $bc, $bar, $barI) {
    $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $md = in_array($m['cabecera'] ?? '', ['logo', 'nombre', 'completo'], true) ? $m['cabecera'] : 'ambos';
    $h = (int) ($m['cabAlto'] ?? 46); if ($h < 28 || $h > 96) $h = 46;
    $lg = ''; $id = strtolower((string) ($m['logo'] ?? ''));
    if ($md !== 'nombre' && preg_match('/^[a-f0-9]{32}$/', $id)) { try { require_once __DIR__ . '/seguridad.php'; $lg = url_base() . 'api/index.php?r=logo&v=' . $id; } catch (Throwable $x) { $lg = ''; } }
    $img = $lg !== ''
        ? '<td style="vertical-align:middle;padding-right:12px"><img class="lg" src="' . $e($lg) . '" alt="' . $e($nom) . '" style="display:block;border:0;height:auto;width:auto;max-height:' . $h . 'px;max-width:' . ($md === 'logo' ? 220 : 140) . 'px;background-color:#ffffff;border-radius:6px;padding:4px"></td>'
        : ($md === 'nombre' ? '' : '<td style="vertical-align:middle;padding-right:12px"><div style="width:' . $h . 'px;height:' . $h . 'px;line-height:' . $h . 'px;text-align:center;border-radius:8px;background-color:' . $bar . ';color:' . $barI . ';font-weight:bold">' . $e($ini) . '</div></td>');
    $txt = ($md === 'logo' && $lg !== '') ? '' : '<td style="vertical-align:middle"><div style="font-size:17px;font-weight:bold;line-height:1.2">' . $e($nom) . '</div><div style="font-size:12px;color:#5b6876;margin-top:2px">' . ($md === 'completo' && !empty($m['eslogan']) ? $e($m['eslogan']) : 'Sala de control 24 h' . (!empty($m['tel']) ? ' · ' . $e($m['tel']) : '')) . '</div></td>';
    return '<tr><td style="padding:14px 20px;border-bottom:4px solid ' . $bc . '"><table cellpadding="0" cellspacing="0" style="border-collapse:collapse"><tr>' . $img . $txt . '</tr></table></td></tr>';
}
// 1.6.95: colores de la marca según la plantilla de la empresa (Moderna: acento índigo y barra índigo oscura si no hay colores propios)
function marca_paleta($m) {
    $mod = (($m['plantilla'] ?? '') === 'moderna'); $col = is_array($m['colores'] ?? null) ? $m['colores'] : [];
    $acc = correo_hex($col['accent'] ?? '', $mod ? '#4f46e5' : correo_hex($m['color'] ?? '', '#e08a00'));
    return [$acc, correo_hex($col['bar'] ?? '', $mod ? '#1f1d4e' : '#16202b')];
}
/* 1.9.77: diseño de los correos del sistema (códigos, avisos de seguridad, respaldos, prueba de correo…): tarjeta blanca con la franja del
   color de la marca, etiqueta y título con el color según el tono (info azul, ok verde, alerta rojo), datos en dos columnas que se apilan en el
   celular, botón y pie oscuro con los datos de la empresa. $etiqueta: texto corto sobre el título (por omisión según el tono). */
function correo_plantilla($titulo, $cuerpo, $tono = 'info', $filas = [], $boton = null, $despues = '', $etiqueta = null) {
    $m = []; try { if (function_exists('doc_get')) $m = (doc_get('config/general') ?: [])['marca'] ?? []; } catch (Throwable $x) { $m = []; }
    if (!empty($GLOBALS['correo_marca']) && is_array($GLOBALS['correo_marca'])) $m = $GLOBALS['correo_marca'];
    $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    [$bc, $bar] = marca_paleta($m);
    // 1.9.80: diseño de los correos del sistema (Tarjetas, Franja de color, Minimalista) y color de acento propio («Correos del sistema»)
    $dis = 'tarjetas'; try { require_once __DIR__ . '/correos_editables.php'; $dis = ce_dis(); if (($cc = ce_color()) !== '') $bc = $cc; } catch (Throwable $x) {}
    $barI = correo_tinta($bar); $bcI = correo_tinta($bc);
    $T = ['alerta' => ['#fbe4e2', '#b3261e', 'AVISO IMPORTANTE', '!'], 'ok' => ['#e3f3ea', '#1f7a4d', 'LISTO', '&#10003;'], 'info' => ['#e5eefa', '#1d5fa8', 'NOTIFICACIÓN', 'i']][$tono] ?? ['#e5eefa', '#1d5fa8', 'NOTIFICACIÓN', 'i'];
    [$cbg, $cfg, $etq0, $ico] = $T; $etq = $etiqueta ?? $etq0;
    $nom = trim((string) ($m['nombre'] ?? '')); if ($nom === '') { try { require_once __DIR__ . '/licencia.php'; $nom = trim((string) (licencia_estado()['empresa'] ?? '')); } catch (Throwable $x) {} } if ($nom === '') $nom = 'Sala de control';
    $ini = strtoupper(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', trim($nom)), 0, 2))));
    if ($dis === 'minimal') { // datos en líneas, sin tarjetas
        $tab = ''; foreach ($filas as $f) $tab .= '<tr><td style="padding:9px 0;border-bottom:1px solid #e6eaef;font-size:13px;color:#5b6876;width:40%;vertical-align:top">' . $e($f[0]) . '</td><td style="padding:9px 0;border-bottom:1px solid #e6eaef;font-size:14px;font-weight:bold;color:#16202b;word-break:break-word">' . $e($f[1]) . '</td></tr>';
    } else {
    $tab = ''; foreach (array_chunk($filas, 2) as $par) { $tab .= '<tr>'; foreach ($par as $f) $tab .= '<td class="ec" width="50%" valign="top" style="padding:4px"><div style="background-color:#f3f5f8;border-radius:10px;padding:10px 12px"><div style="font-size:11px;letter-spacing:.5px;color:#5b6876;text-transform:uppercase">' . $e($f[0]) . '</div><div style="font-size:15px;font-weight:bold;color:#16202b;padding-top:2px;word-break:break-word">' . $e($f[1]) . '</div></div></td>'; if (count($par) < 2) $tab .= '<td class="ec" width="50%"></td>'; $tab .= '</tr>'; }
    }
    $fuerte = ['alerta' => '#b3261e', 'ok' => '#1f7a4d', 'info' => '#1d5fa8'][$tono] ?? '#1d5fa8';
    if ($dis === 'franja') $hero = '<tr><td style="padding:0"><table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse"><tr><td class="ep" style="background-color:' . $fuerte . ';padding:18px 24px"><div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:#ffffff">' . $e($etq) . '</div><div class="eh" style="font-size:22px;font-weight:bold;line-height:1.25;color:#ffffff;padding-top:3px">' . $e($titulo) . '</div></td></tr></table></td></tr><tr><td style="height:10px;font-size:0;line-height:0">&nbsp;</td></tr>';
    elseif ($dis === 'minimal') $hero = '<tr><td class="ep" style="padding:22px 24px 4px"><div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:' . $cfg . '">' . $e($etq) . '</div><div class="eh" style="font-size:22px;font-weight:bold;line-height:1.25;color:#16202b;padding-top:4px">' . $e($titulo) . '</div><div style="width:40px;height:3px;background-color:' . $bc . ';margin-top:10px;font-size:0;line-height:0">&nbsp;</div></td></tr>';
    else $hero = '<tr><td style="padding:22px 24px 6px"><table cellpadding="0" cellspacing="0" style="border-collapse:collapse"><tr><td width="56" valign="middle" style="padding-right:14px"><table cellpadding="0" cellspacing="0" style="border-collapse:separate"><tr><td width="44" height="44" align="center" valign="middle" style="width:44px;height:44px;padding:0;vertical-align:middle;border-radius:22px;background-color:' . $cfg . ';color:#ffffff;text-align:center;font:bold 24px/1 Arial,Helvetica,sans-serif">' . $ico . '</td></tr></table></td>'
        . '<td valign="middle"><div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:' . $cfg . '">' . $e($etq) . '</div><div class="eh" style="font-size:22px;font-weight:bold;line-height:1.25;color:#16202b;padding-top:2px">' . $e($titulo) . '</div></td></tr></table></td></tr>';
    $btn = $boton ? '<div style="margin-top:18px"><a href="' . $e($boton[1]) . '" style="display:inline-block;background-color:' . ($tono === 'alerta' ? '#b3261e' : $bc) . ';color:' . ($tono === 'alerta' ? '#ffffff' : $bcI) . ';text-decoration:none;font-weight:bold;font-size:15px;padding:13px 22px;border-radius:10px">' . $e($boton[0]) . '</a></div>' : '';
    return '<meta name="color-scheme" content="light only"><meta name="supported-color-schemes" content="light only"><style>:root{color-scheme:light only;supported-color-schemes:light only}@media only screen and (max-width:620px){.ew{padding:8px 4px!important}.ec{display:block!important;width:100%!important;box-sizing:border-box}.ep{padding-left:16px!important;padding-right:16px!important}.eh{font-size:20px!important}}</style>'
        . '<div class="ew" style="background-color:#eef1f5;padding:20px 8px;font-family:Arial,Helvetica,sans-serif;color:#16202b"><table class="et" width="100%" cellpadding="0" cellspacing="0" style="max-width:620px;margin:0 auto;background-color:#ffffff;border-radius:14px;overflow:hidden;border-collapse:separate;border-top:5px solid ' . $bc . '">'
        . correo_cabecera($m, $nom, $ini, $bc, $bar, $barI)
        . $hero
        . '<tr><td class="ep" style="padding:8px 24px 22px;font-size:15px;line-height:1.55;color:#16202b">' . $cuerpo . ($tab ? '<table width="100%" cellpadding="0" cellspacing="0" style="margin-top:14px;border-collapse:collapse;table-layout:fixed">' . $tab . '</table>' : '') . $despues . $btn . '</td></tr>'
        . '<tr><td class="ep" style="background-color:' . $bar . ';color:' . $barI . ';padding:18px 24px;font-size:12px;line-height:1.6"><b style="color:' . $barI . ';font-size:14px">' . $e($nom) . '</b>' . correo_pie_datos($m, $barI) . '<div style="margin-top:8px;padding-top:8px;border-top:1px solid ' . ($barI === '#ffffff' ? '#2b3746' : '#c4ccd6') . ';color:' . $barI . ';font-size:11px;opacity:.85">Mensaje automático de ' . $e($nom) . '. No responda a este correo.</div>' . (function_exists('credito_txt') && ($cr = credito_txt()) !== '' ? '<div style="margin-top:4px;color:' . $barI . ';font-size:10px;opacity:.75">' . $e($cr) . '</div>' : '') . '</td></tr></table></div>';
}
/* 1.9.77: cada código dice para qué es. Motivos (es · en · pt): asunto/título, qué pidió la persona y tono (alerta = acción que borra o reemplaza datos). */
function cod_motivo($motivo, $idioma = 'es') {
    static $M = [
        'ingreso' => ['info', ['Código para ingresar', 'Sign-in code', 'Código para entrar'], ['Use este código para terminar de ingresar al sistema.', 'Use this code to finish signing in.', 'Use este código para concluir a entrada no sistema.']],
        'metodo' => ['info', ['Código para activar su método de verificación', 'Code to activate your verification method', 'Código para ativar seu método de verificação'], ['Escriba este código en «Seguridad de mi cuenta» para confirmar que este canal recibe sus códigos.', 'Enter this code in «My account security» to confirm this channel receives your codes.', 'Digite este código em «Segurança da minha conta» para confirmar que este canal recebe seus códigos.']],
        'actualizar' => ['info', ['Código para actualizar el sistema', 'Code to update the system', 'Código para atualizar o sistema'], ['Se pidió instalar la actualización del sistema con su usuario. Escriba este código para confirmarla; antes de actualizar se crea una copia de seguridad.', 'A system update was requested with your user. Enter this code to confirm it; a backup is created before updating.', 'Foi solicitada a atualização do sistema com seu usuário. Digite este código para confirmá-la; antes de atualizar é criada uma cópia de segurança.']],
        'deshacer' => ['alerta', ['Código para deshacer la actualización', 'Code to undo the update', 'Código para desfazer a atualização'], ['Se pidió volver a la versión anterior del sistema con su usuario. Escriba este código para confirmarlo.', 'A rollback to the previous system version was requested with your user. Enter this code to confirm it.', 'Foi solicitado voltar à versão anterior do sistema com seu usuário. Digite este código para confirmar.']],
        'restaurar' => ['alerta', ['Código para restaurar una copia de seguridad', 'Code to restore a backup', 'Código para restaurar uma cópia de segurança'], ['Se pidió restaurar una copia de seguridad con su usuario. Los datos actuales se reemplazan por los de la copia. Escriba este código solo si usted lo pidió.', 'A backup restore was requested with your user. Current data will be replaced by the backup. Enter this code only if you requested it.', 'Foi solicitada a restauração de uma cópia de segurança com seu usuário. Os dados atuais serão substituídos. Digite este código só se você pediu.']],
        'restaurar_archivos' => ['alerta', ['Código para restaurar fotos y archivos', 'Code to restore photos and files', 'Código para restaurar fotos e arquivos'], ['Se pidió restaurar las fotos y archivos desde una copia de seguridad con su usuario. Escriba este código para confirmarlo.', 'A restore of photos and files from a backup was requested with your user. Enter this code to confirm it.', 'Foi solicitada a restauração de fotos e arquivos a partir de uma cópia com seu usuário. Digite este código para confirmar.']],
        'borrar_fotos' => ['alerta', ['Código para borrar fotos', 'Code to delete photos', 'Código para apagar fotos'], ['Se pidió borrar fotos del almacenamiento con su usuario. Esto no se puede deshacer. Escriba este código solo si usted lo pidió.', 'A photo deletion was requested with your user. This cannot be undone. Enter this code only if you requested it.', 'Foi solicitado apagar fotos com seu usuário. Isso não pode ser desfeito. Digite este código só se você pediu.']],
        'restablecer' => ['alerta', ['Código para restablecer el sistema', 'Code to reset the system', 'Código para redefinir o sistema'], ['Se pidió restablecer el sistema con su usuario: se borran los datos de operación. Esto no se puede deshacer. Escriba este código solo si usted lo pidió.', 'A system reset was requested with your user: operation data will be deleted. This cannot be undone. Enter this code only if you requested it.', 'Foi solicitado redefinir o sistema com seu usuário: os dados de operação serão apagados. Isso não pode ser desfeito. Digite este código só se você pediu.']],
        'contacto' => ['info', ['Código para cambiar su correo o teléfono', 'Code to change your email or phone', 'Código para alterar seu e-mail ou telefone'], ['Se pidió cambiar el correo o el teléfono de su cuenta. Escriba este código para confirmarlo.', 'A change of your account email or phone was requested. Enter this code to confirm it.', 'Foi solicitado alterar o e-mail ou telefone da sua conta. Digite este código para confirmar.']],
        'dos_pasos' => ['info', ['Código para cambiar la verificación en dos pasos', 'Code to change two-step verification', 'Código para alterar a verificação em duas etapas'], ['Se pidió cambiar cómo verifica su ingreso (app de códigos o llave). Escriba este código para confirmarlo.', 'A change to how you verify your sign-in (code app or passkey) was requested. Enter this code to confirm it.', 'Foi solicitado alterar como você verifica sua entrada (app de códigos ou chave). Digite este código para confirmar.']],
        'suprimir' => ['alerta', ['Código para eliminar datos personales', 'Code to delete personal data', 'Código para excluir dados pessoais'], ['Se pidió eliminar datos personales con su usuario. Esto no se puede deshacer. Escriba este código solo si usted lo pidió.', 'A deletion of personal data was requested with your user. This cannot be undone. Enter this code only if you requested it.', 'Foi solicitado excluir dados pessoais com seu usuário. Isso não pode ser desfeito. Digite este código só se você pediu.']],
        'telegram' => ['info', ['Código para vincular Telegram', 'Code to link Telegram', 'Código para vincular o Telegram'], ['Escriba este código en el chat del bot para vincular su Telegram con la sala de control.', 'Enter this code in the bot chat to link your Telegram with the control room.', 'Digite este código no chat do bot para vincular seu Telegram à sala de controle.']],
        'confirmar' => ['info', ['Código de confirmación', 'Confirmation code', 'Código de confirmação'], ['Escriba este código para confirmar la acción que pidió.', 'Enter this code to confirm the action you requested.', 'Digite este código para confirmar a ação solicitada.']],
    ];
    $x = $M[$motivo] ?? $M['confirmar']; $k = ['es' => 0, 'en' => 1, 'pt' => 2][$idioma] ?? 0;
    return ['tono' => $x[0], 'titulo' => $x[1][$k], 'texto' => $x[2][$k], 'clave' => isset($M[$motivo]) ? $motivo : 'confirmar'];
}
function cod_t($es, $i) { static $D = ['Vence en' => ['Expires in', 'Vence em'], '10 minutos' => ['10 minutes', '10 minutos'], 'Su código' => ['Your code', 'Seu código'], 'Acción' => ['Action', 'Ação'], 'Usuario' => ['User', 'Usuário'], 'Fecha y hora' => ['Date and time', 'Data e hora'], 'Equipo' => ['Device', 'Dispositivo'], 'Dirección IP' => ['IP address', 'Endereço IP'],
    'Si usted no lo pidió, no escriba el código, cambie su acceso y avise al coordinador. Nadie de la empresa le pedirá este código.' => ['If you did not request it, do not enter the code, change your access and tell your administrator. Nobody from the company will ask you for this code.', 'Se você não pediu, não digite o código, altere seu acesso e avise o coordenador. Ninguém da empresa vai pedir este código.'],
    'CÓDIGO DE SEGURIDAD' => ['SECURITY CODE', 'CÓDIGO DE SEGURANÇA'], 'Para copiarlo, mantenga presionado el código:' => ['To copy it, press and hold the code:', 'Para copiá-lo, mantenha pressionado o código:'], 'CONFIRME UNA ACCIÓN DELICADA' => ['CONFIRM A SENSITIVE ACTION', 'CONFIRME UMA AÇÃO SENSÍVEL']];
    if ($i === 'es' || !isset($D[$es])) return $es; return $D[$es][$i === 'en' ? 0 : 1]; }
/* 1.9.82: enlace firmado a una foto de un reporte para mostrarla dentro del correo (en SMTP y Resend se incrusta; con Brevo se carga
   desde el servidor con la firma). Solo quien tiene el correo conoce el enlace; la firma depende de la clave maestra del servidor. */
function correo_foto_firma($id) { return substr(hash_hmac('sha256', 'foto-correo|' . strtolower((string) $id), (string) clave_maestra()), 0, 24); }
function correo_foto_url($id) { $id = strtolower(preg_replace('/[^a-f0-9]/i', '', (string) $id)); return strlen($id) === 32 ? url_base() . 'api/index.php?r=pub_img&id=' . $id . '&f=' . correo_foto_firma($id) : ''; }
/* 1.9.80: asunto, texto plano y HTML del correo de un código, con los textos editables («Correos del sistema» → Códigos) */
function cod_correo($motivo, $codigo, $L = 'es', $o = []) {
    require_once __DIR__ . '/correos_editables.php'; $M = cod_motivo($motivo, $L); $k = 'cod_' . $M['clave'];
    $v = ['codigo' => (string) $codigo, 'nombre' => (string) ($o['usuario'] ?? ''), 'fecha' => function_exists('hora_local') ? hora_local() : date('d/m/Y h:i a'), 'ip' => (string) ($o['ip'] ?? ''), 'equipo' => (string) ($o['equipo'] ?? ''), 'empresa' => ce_empresa()];
    $tit = ce_txt($k, 'titulo', $L, $M['titulo'], $v); $tx = ce_txt($k, 'texto', $L, $M['texto'], $v);
    $et = ce_txt($k, 'etiqueta', $L, '', $v);
    $html = correo_codigo_html($tit, $codigo, nl2br(htmlspecialchars($tx)), $o + ['tono' => $M['tono'], 'idioma' => $L, 'accion' => $M['titulo'], 'etiqueta' => $et !== '' ? $et : null]);
    return [ce_txt($k, 'asunto', $L, $M['titulo'] . ': ' . $codigo, $v), $tx . "\n\n" . $codigo, $html];
}
/* correo del código: título según el motivo, el código en grande (dígito por dígito), vencimiento, datos de la solicitud y aviso de seguridad */
function correo_codigo_html($titulo, $codigo, $texto, $o = []) {
    $L = $o['idioma'] ?? 'es'; $t = fn($x) => cod_t($x, $L); $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); $tono = $o['tono'] ?? 'info';
    // 1.9.80: cada dígito en su propia celda centrada (vertical y horizontal en cualquier programa de correo) y el código completo debajo, para copiarlo
    $cd = preg_replace('/\s+/', '', (string) $codigo); $dig = ''; foreach (str_split($cd) as $ix => $d) $dig .= ($ix ? '<td style="width:6px;font-size:0;line-height:0">&nbsp;</td>' : '') . '<td width="42" height="54" align="center" valign="middle" style="width:42px;height:54px;padding:0;border:2px solid #16202b;border-radius:10px;background-color:#ffffff;text-align:center;vertical-align:middle;font:bold 28px/1 Arial,Helvetica,sans-serif;color:#16202b">' . $e($d) . '</td>';
    $cuerpo = '<p style="margin:0 0 14px">' . $texto . '</p>'
        . '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:separate;background-color:#f3f5f8;border-radius:12px"><tr><td align="center" style="padding:18px 10px 14px"><div style="font-size:11px;font-weight:bold;letter-spacing:1.2px;color:#5b6876;padding-bottom:10px">' . $e(mb_strtoupper($t('Su código'))) . '</div>'
        . '<table cellpadding="0" cellspacing="0" style="border-collapse:separate;margin:0 auto"><tr>' . $dig . '</tr></table>'
        . '<div style="padding-top:12px;font-size:12px;color:#5b6876">' . $e($t('Para copiarlo, mantenga presionado el código:')) . '</div><div style="padding-top:4px;font:bold 22px/1.3 Consolas,Menlo,\'Courier New\',monospace;letter-spacing:3px;color:#16202b;-webkit-user-select:all;user-select:all">' . $e($cd) . '</div>'
        . '<div style="padding-top:12px"><span style="display:inline-block;background-color:#fdf0d6;color:#8a5a00;font-size:12px;font-weight:bold;padding:5px 12px;border-radius:999px">' . $e($t('Vence en')) . ' ' . $e($t('10 minutos')) . '</span></div></td></tr></table>';
    $filas = array_values(array_filter([isset($o['accion']) ? [$t('Acción'), $o['accion']] : null, !empty($o['usuario']) ? [$t('Usuario'), $o['usuario']] : null, [$t('Fecha y hora'), function_exists('hora_local') ? hora_local() : date('d/m/Y h:i a')], !empty($o['equipo']) ? [$t('Equipo'), $o['equipo']] : null, !empty($o['ip']) ? [$t('Dirección IP'), $o['ip']] : null]));
    $aviso = '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:separate;margin-top:14px;background-color:' . ($tono === 'alerta' ? '#fbe4e2' : '#fdf0d6') . ';border-radius:10px"><tr><td style="padding:12px 14px;border-left:4px solid ' . ($tono === 'alerta' ? '#b3261e' : '#8a5a00') . ';font-size:13px;color:' . ($tono === 'alerta' ? '#8c1d17' : '#6b4600') . '">' . $e($t('Si usted no lo pidió, no escriba el código, cambie su acceso y avise al coordinador. Nadie de la empresa le pedirá este código.')) . '</td></tr></table>';
    return correo_plantilla($titulo, $cuerpo, $tono, $filas, null, $aviso, $o['etiqueta'] ?? ($tono === 'alerta' ? $t('CONFIRME UNA ACCIÓN DELICADA') : $t('CÓDIGO DE SEGURIDAD')));
}

/* Documento HTML completo: los estilos van en <head> (Gmail y Apple Mail los respetan ahí) y el celular no reescala el correo */
function correo_documento($html) {
    if (stripos($html, '<html') !== false) return $html;
    $css = '';
    $html = preg_replace_callback('#<style\b[^>]*>(.*?)</style>#is', function ($m) use (&$css) { $css .= $m[1]; return ''; }, $html);
    return '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="x-apple-disable-message-reformatting"><meta name="format-detection" content="telephone=no,date=no,address=no">'
        . ($css !== '' ? '<style>' . $css . '</style>' : '') . '</head><body style="margin:0;padding:0;background:#e9edf1">' . $html . '</body></html>';
}

/* Cambia los enlaces a imágenes públicas del sistema (pub_img) por imágenes incrustadas (cid:) */
function correo_incrustar($html, &$inline) {
    // El logo de la empresa (api/index.php?r=logo&v=<id>) también va incrustado: Gmail no puede abrir imágenes de un servidor con IP o certificado propio
    $html = preg_replace_callback('#https?://[^"\'\s>]*?api/index\.php\?r=logo(?:&|&amp;)v=([a-f0-9]{32})#i', function ($m) use (&$inline) {
        try {
            require_once __DIR__ . '/almacen.php';
            $f = q1('SELECT * FROM fotos WHERE id=?', [strtolower($m[1])]); $b = $f ? almacen_leer($f['almacen'], $f['clave']) : null;
            if (!$b || strlen($b) > 3 * 1024 * 1024) return $m[0];
            $tipo = preg_match('#^image/(png|jpeg|gif|webp)$#', (string) ($f['tipo'] ?? '')) ? $f['tipo'] : 'image/png';
            $cid = 'logo' . strtolower($m[1]) . '@custodiapp';
            $inline[$cid] = ['bytes' => $b, 'tipo' => $tipo, 'nombre' => 'logo' . ($tipo === 'image/jpeg' ? '.jpg' : '.png')];
            return 'cid:' . $cid;
        } catch (Throwable $e) { return $m[0]; }
    }, $html);
    // 1.9.83: el código de barras de la guía (imagen) también va incrustado
    $html = preg_replace_callback('#https?://[^"\'\s>]*?api/index\.php\?r=barras(?:&|&amp;)c=([^"\'\s>&]+)(?:&|&amp;)f=([a-f0-9]{24})#i', function ($m) use (&$inline) {
        try { $c = rawurldecode($m[1]); if (!hash_equals(correo_foto_firma('barras:' . $c), strtolower($m[2]))) return $m[0];
            require_once __DIR__ . '/correo_reporte.php'; $b = crep_barras_png($c); if ($b === null) return $m[0];
            $cid = 'barras' . substr(sha1($c), 0, 16) . '@custodiapp'; $inline[$cid] = ['bytes' => $b, 'tipo' => 'image/png', 'nombre' => 'guia.png']; return 'cid:' . $cid;
        } catch (Throwable $e) { return $m[0]; }
    }, $html);
    // 1.9.82: también las fotos de los reportes (enlace firmado pub_img&id=…&f=…)
    $html = preg_replace_callback('#https?://[^"\'\s>]*?api/index\.php\?r=pub_img(?:&|&amp;)id=([a-f0-9]{32})(?:&|&amp;)f=([a-f0-9]{24})#i', function ($m) use (&$inline) {
        try {
            if (!hash_equals(correo_foto_firma($m[1]), strtolower($m[2]))) return $m[0];
            require_once __DIR__ . '/almacen.php';
            $f = q1('SELECT * FROM fotos WHERE id=?', [strtolower($m[1])]); $b = $f ? almacen_leer($f['almacen'], $f['clave']) : null;
            if (!$b || strlen($b) > 4 * 1024 * 1024 || strpos((string) $f['tipo'], 'image/') !== 0) return $m[0];
            $cid = 'foto' . strtolower($m[1]) . '@custodiapp';
            $inline[$cid] = ['bytes' => $b, 'tipo' => $f['tipo'], 'nombre' => strtolower($m[1]) . ($f['tipo'] === 'image/png' ? '.png' : '.jpg')];
            return 'cid:' . $cid;
        } catch (Throwable $e) { return $m[0]; }
    }, $html);
    return preg_replace_callback('#https?://[^"\'\s>]*?api/index\.php\?r=pub_img(?:&|&amp;)t=[a-f0-9]+(?:&|&amp;)id=([a-f0-9]{32})#i', function ($m) use (&$inline) {
        try {
            require_once __DIR__ . '/almacen.php';
            $f = q1('SELECT * FROM fotos WHERE id=?', [strtolower($m[1])]); $b = $f ? almacen_leer($f['almacen'], $f['clave']) : null;
            if (!$b || strlen($b) > 3 * 1024 * 1024) return $m[0];
            $tipo = preg_match('#^image/(png|jpeg|gif|webp)$#', (string) ($f['tipo'] ?? '')) ? $f['tipo'] : 'image/png';
            $cid = 'img' . strtolower($m[1]) . '@custodiapp';
            $inline[$cid] = ['bytes' => $b, 'tipo' => $tipo, 'nombre' => strtolower($m[1]) . ($tipo === 'image/jpeg' ? '.jpg' : '.png')];
            return 'cid:' . $cid;
        } catch (Throwable $e) { return $m[0]; }
    }, $html);
}

