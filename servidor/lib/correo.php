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
function correo_procesar_cola($max = 5) {
    $res = [];
    foreach (q("SELECT * FROM correos WHERE estado='pendiente' AND intentos < 6 ORDER BY id LIMIT " . (int)$max)->fetchAll() as $c) {
        $a = json_decode($c['carga'], true); $tg = null;
        if (!empty($a['telegram']) && empty($a['_tg'])) {
            try { $tg = tg_enviar((array)$a['telegram'], $a['body'] ?? '', $a['attachments'] ?? [], $a['telegramHtml'] ?? '', $a['coords'] ?? ''); } catch (Throwable $e) { $tg = 'Telegram: ' . $e->getMessage(); }
            $a['_tg'] = 1; q('UPDATE correos SET carga=? WHERE id=?', [json_encode($a, JSON_UNESCAPED_UNICODE), $c['id']]);
        }
        try {
            if (!$c['para']) { q("UPDATE correos SET estado='enviado', enviado=?, carga='{}' WHERE id=?", [ahora_ms(), $c['id']]); $res[$c['op_id']] = $tg ?: 'enviado'; continue; }
            /* 1.9.19: un reporte puede ir a 20 o más personas. Se limpia la lista (sin repetidos ni direcciones inválidas), se envía en
               grupos de hasta CORREO_GRUPO con copia oculta y se anota cada grupo enviado: si un grupo falla, el reintento solo manda los que
               faltan (nadie recibe el mismo reporte dos veces). */
            $L = correo_lista(explode(',', $c['para'])); $ya = array_flip((array) ($a['_ok'] ?? [])); $pend = array_values(array_filter($L, fn($x) => !isset($ya[strtolower($x)])));
            foreach (array_chunk($pend, CORREO_GRUPO) as $g) {
                enviar_correo($g, $a['subject'] ?? '', $a['body'] ?? '', $a['htmlBody'] ?? '', $a['attachments'] ?? [], count($L) > 1);
                $a['_ok'] = array_values(array_merge((array) ($a['_ok'] ?? []), array_map('strtolower', $g))); q('UPDATE correos SET carga=? WHERE id=?', [json_encode($a, JSON_UNESCAPED_UNICODE), $c['id']]);
            }
            q("UPDATE correos SET estado='enviado', enviado=?, carga='{}', intentos=intentos+1 WHERE id=?", [ahora_ms(), $c['id']]);
            $res[$c['op_id']] = 'enviado' . (count($L) > 1 ? ' (' . count($L) . ')' : '') . ($tg ? ' · ' . $tg : '');
        } catch (Throwable $e) {
            q('UPDATE correos SET intentos=intentos+1, error=?, estado=CASE WHEN intentos+1>=6 THEN \'fallido\' ELSE estado END WHERE id=?', [mb_substr($e->getMessage(), 0, 250), $c['id']]);
            $res[$c['op_id']] = 'error: ' . $e->getMessage();
        }
    }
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
        ? '<td style="vertical-align:middle;padding-right:12px"><img src="' . $e($lg) . '" alt="' . $e($nom) . '" style="display:block;border:0;height:auto;width:auto;max-height:' . $h . 'px;max-width:' . ($md === 'logo' ? 220 : 140) . 'px;background-color:#ffffff;border-radius:6px;padding:4px"></td>'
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
function correo_plantilla($titulo, $cuerpo, $tono = 'info', $filas = [], $boton = null, $despues = '') { // 1.9.30: $despues = HTML bajo la tabla (historial)
    $m = []; try { if (function_exists('doc_get')) $m = (doc_get('config/general') ?: [])['marca'] ?? []; } catch (Throwable $x) { $m = []; }
    if (!empty($GLOBALS['correo_marca']) && is_array($GLOBALS['correo_marca'])) $m = $GLOBALS['correo_marca'];
    $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    [$bc, $bar] = marca_paleta($m); $mod = ($m['plantilla'] ?? '') === 'moderna'; $barI = correo_tinta($bar); $bcI = correo_tinta($bc);
    $col = ['alerta' => '#b3261e', 'ok' => '#1f7a4d', 'info' => $bar][$tono] ?? $bar;
    $colI = $tono === 'info' ? $barI : '#ffffff';
    $nom = trim((string) ($m['nombre'] ?? '')); if ($nom === '') { try { require_once __DIR__ . '/licencia.php'; $nom = trim((string) (licencia_estado()['empresa'] ?? '')); } catch (Throwable $x) {} } if ($nom === '') $nom = 'Sala de control';
    $ini = strtoupper(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', trim($nom)), 0, 2))));
    $tab = '';
    foreach ($filas as $f) $tab .= '<tr><td style="padding:8px 0;color:#5b6876;width:36%;border-bottom:1px solid #e3e8ed;font-size:13px">' . $e($f[0]) . '</td><td style="padding:8px 0;border-bottom:1px solid #e3e8ed;font-size:14px;font-weight:bold">' . $e($f[1]) . '</td></tr>';
    return '<style>@media only screen and (max-width:620px){.ew{padding:0!important;background-color:#ffffff!important}.et{border-radius:0!important;max-width:100%!important}}</style><div class="ew" style="background-color:' . ($mod ? '#f4f5f9' : '#e9edf1') . ';padding:16px 6px;font-family:' . ($mod ? 'Inter,Segoe UI,' : '') . 'Arial,Helvetica,sans-serif;color:#16202b"><table class="et" width="100%" cellpadding="0" cellspacing="0" style="max-width:640px;margin:0 auto;background-color:#ffffff;border-radius:' . ($mod ? '14' : '10') . 'px;overflow:hidden;border-collapse:collapse' . ($mod ? ';border:1px solid #e5e7ef' : '') . '">'
        . correo_cabecera($m, $nom, $ini, $bc, $bar, $barI)
        . '<tr><td style="background-color:' . $col . ';color:' . $colI . ';padding:18px 20px;font-size:20px;font-weight:bold;letter-spacing:.3px">' . $e($titulo) . '</td></tr>'
        . '<tr><td style="padding:18px 20px;font-size:15px;line-height:1.55">' . $cuerpo . ($tab ? '<table width="100%" cellpadding="0" cellspacing="0" style="margin-top:12px;border-collapse:collapse">' . $tab . '</table>' : '') . $despues
        . ($boton ? '<div style="margin-top:16px"><a href="' . $e($boton[1]) . '" style="display:inline-block;background-color:' . ($tono === 'alerta' ? '#b3261e' : $bc) . ';color:' . ($tono === 'alerta' ? '#ffffff' : $bcI) . ';text-decoration:none;font-weight:bold;padding:11px 18px;border-radius:6px">' . $e($boton[0]) . '</a></div>' : '') . '</td></tr>'
        . '<tr><td style="background-color:' . $bar . ';color:' . $barI . ';padding:14px 20px;font-size:12px;line-height:1.6"><b style="color:' . $barI . '">' . $e($nom) . '</b>' . correo_pie_datos($m, $barI) . '<div style="margin-top:6px;color:' . $barI . ';font-size:11px">Mensaje automático de ' . $e($nom) . '. No responda a este correo.</div>' . (function_exists('credito_txt') && ($cr = credito_txt()) !== '' ? '<div style="margin-top:4px;color:' . $barI . ';font-size:10px">' . $e($cr) . '</div>' : '') . '</td></tr></table></div>';
}
function correo_codigo_html($titulo, $codigo, $texto) {
    return correo_plantilla($titulo, '<p style="margin:0 0 10px">' . $texto . '</p><div style="font:bold 30px Arial,Helvetica,sans-serif;letter-spacing:5px;background-color:#f3f6f9;border:1px dashed #9aa5b1;border-radius:8px;padding:14px;text-align:center">' . htmlspecialchars($codigo) . '</div><p style="font-size:13px;color:#5b6876;margin:12px 0 0">Si usted no lo pidió, ignore este correo y cambie su clave. Nunca comparta este código.</p>', 'info');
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

