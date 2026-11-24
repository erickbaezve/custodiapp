<?php
/* 1.9.2: CRM de WhatsApp (pedido del dueño). Bandeja de conversaciones del número de WhatsApp Business de la empresa,
   con la API oficial de Meta (Cloud API) que el sistema ya usa: el mismo webhook firmado (?r=wa_webhook) guarda cada
   mensaje que entra y cada estado (enviado, entregado, leído); el coordinador o el operador responde desde el panel.
   Reglas de Meta: texto libre solo dentro de las 24 h desde el último mensaje del contacto; fuera de esa ventana,
   solo plantillas aprobadas. No usa WhatsApp Web ni vincula un teléfono personal (riesgo de bloqueo del número). */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/docs.php';
require_once __DIR__ . '/mensajeria.php';

const WA_VENTANA_MS = 24 * 3600 * 1000;

function wa_crm_esquema() {
    static $h = false; if ($h) return; $h = true; if (ajuste('wa_crm_esq', '') === '1') return;
    $my = !es_sqlite(); $t = $my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''; $ai = $my ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    foreach (["CREATE TABLE IF NOT EXISTS wa_contactos (tel VARCHAR(20) PRIMARY KEY, nombre VARCHAR(120) NULL, perfil VARCHAR(120) NULL, etiquetas VARCHAR(300) NULL, asignado VARCHAR(40) NULL, nota TEXT NULL, estado VARCHAR(12) NOT NULL DEFAULT 'abierto', ultimo BIGINT NOT NULL DEFAULT 0, ultimo_in BIGINT NOT NULL DEFAULT 0, no_leidos INT NOT NULL DEFAULT 0, resumen VARCHAR(200) NULL)$t",
              "CREATE TABLE IF NOT EXISTS wa_mensajes (id $ai, tel VARCHAR(20) NOT NULL, dir VARCHAR(3) NOT NULL, tipo VARCHAR(20) NOT NULL, texto TEXT NULL, t BIGINT NOT NULL, wamid VARCHAR(160) NULL, estado VARCHAR(12) NULL, autor VARCHAR(40) NULL)$t",
              "CREATE INDEX IF NOT EXISTS wa_msg_tel ON wa_mensajes (tel, id)", "CREATE INDEX IF NOT EXISTS wa_msg_wamid ON wa_mensajes (wamid)"] as $sql) {
        if ($my && str_starts_with($sql, 'CREATE INDEX')) { $sql = str_replace('IF NOT EXISTS ', '', $sql); try { db()->exec($sql); } catch (Throwable $e) {} continue; }
        db()->exec($sql);
    }
    ajuste_guardar('wa_crm_esq', '1');
}
// 1.9.9: con OpenWA no hay ventana de 24 h ni plantillas (se escribe texto libre a cualquier número)
function wa_sin_ventana() { return (wa_cfg()['proveedor'] ?? 'meta') !== 'meta'; } // 1.9.39: igual con WuzAPI, Evolution y Baileys
function wa_crm_tel($t) { $t = preg_replace('/\D/', '', (string) $t); return (strlen($t) >= 7 && strlen($t) <= 15) ? $t : ''; }
// Graph API de Meta. RCC_WA_BASE solo se usa en pruebas (un Meta simulado en la misma máquina).
function wa_graph($ruta, array $body) {
    $w = wa_cfg();
    if (($w['proveedor'] ?? 'meta') !== 'meta') { require_once __DIR__ . '/pasarelas.php'; return gw_desde_meta($body); } // 1.9.9: OpenWA if (empty($w['phoneId']) || !cfg('wa_token')) throw new RuntimeException('Configure primero WhatsApp API en Integraciones (identificador del número y token).');
    $base = getenv('RCC_WA_BASE'); $url = rtrim($base ?: 'https://graph.facebook.com/v20.0', '/') . '/' . rawurlencode($w['phoneId']) . '/' . $ruta;
    $hdr = ['Content-Type: application/json', 'Authorization: Bearer ' . cfg('wa_token')]; $json = json_encode($body, JSON_UNESCAPED_UNICODE);
    if (!$base) return http_post($url, $json, $hdr);
    $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $json, CURLOPT_HTTPHEADER => $hdr, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
    $o = (string) curl_exec($ch); return [(int) curl_getinfo($ch, CURLINFO_HTTP_CODE), $o];
}
// Texto legible de un mensaje entrante (texto, botones, ubicación, contacto o archivo)
function wa_crm_texto_in(array $m) {
    $ty = (string) ($m['type'] ?? '');
    switch ($ty) {
        case 'text': return [$ty, (string) ($m['text']['body'] ?? '')];
        case 'interactive': return [$ty, (string) ($m['interactive']['button_reply']['title'] ?? $m['interactive']['list_reply']['title'] ?? '')];
        case 'button': return [$ty, (string) ($m['button']['text'] ?? '')];
        case 'location': return [$ty, '📍 ' . ($m['location']['name'] ?? 'Ubicación') . ' · ' . round((float) ($m['location']['latitude'] ?? 0), 5) . ', ' . round((float) ($m['location']['longitude'] ?? 0), 5)];
        case 'contacts': return [$ty, '👤 ' . (string) ($m['contacts'][0]['name']['formatted_name'] ?? 'Contacto')];
        case 'image': case 'video': case 'audio': case 'document': case 'sticker':
            $ic = ['image' => '🖼 Foto', 'video' => '🎬 Video', 'audio' => '🎤 Audio', 'document' => '📄 Documento', 'sticker' => '🙂 Sticker'][$ty];
            $cap = trim((string) ($m[$ty]['caption'] ?? $m[$ty]['filename'] ?? '')); return [$ty, $ic . ($cap !== '' ? ': ' . $cap : '')];
        case 'reaction': return [$ty, (string) ($m['reaction']['emoji'] ?? '')];
    }
    return [$ty ?: 'otro', '(mensaje no compatible)'];
}
// Lo llama el webhook (ya verificada la firma de Meta): guarda mensajes entrantes y estados de los enviados
function wa_crm_registrar($raw) {
    if (!licencia_ok_funcion('wa_crm')) return 0;
    $j = json_decode((string) $raw, true); if (!is_array($j)) return 0; wa_crm_esquema(); $n = 0;
    foreach ((array) ($j['entry'] ?? []) as $en) foreach ((array) ($en['changes'] ?? []) as $ch) {
        $v = (array) ($ch['value'] ?? []); $perf = [];
        foreach ((array) ($v['contacts'] ?? []) as $c) { $tl = wa_crm_tel($c['wa_id'] ?? ''); if ($tl) $perf[$tl] = mb_substr(strip_tags((string) ($c['profile']['name'] ?? '')), 0, 120); }
        foreach ((array) ($v['messages'] ?? []) as $m) {
            $tel = wa_crm_tel($m['from'] ?? ''); if ($tel === '') continue;
            $wamid = mb_substr((string) ($m['id'] ?? ''), 0, 160); if ($wamid !== '' && q1('SELECT id FROM wa_mensajes WHERE wamid=?', [$wamid])) continue; // Meta reintenta: sin duplicados
            [$ty, $tx] = wa_crm_texto_in($m); $tx = mb_substr($tx, 0, 4000); $t = ((int) ($m['timestamp'] ?? 0) * 1000) ?: ahora_ms();
            q('INSERT INTO wa_mensajes (tel, dir, tipo, texto, t, wamid, estado) VALUES (?,?,?,?,?,?,?)', [$tel, 'in', $ty, $tx, $t, $wamid, 'recibido']);
            $ex = q1('SELECT tel FROM wa_contactos WHERE tel=?', [$tel]);
            if ($ex) q("UPDATE wa_contactos SET perfil=COALESCE(?, perfil), ultimo=?, ultimo_in=?, no_leidos=no_leidos+1, resumen=?, estado='abierto' WHERE tel=?", [$perf[$tel] ?? null, $t, $t, mb_substr($tx, 0, 200), $tel]);
            else q('INSERT INTO wa_contactos (tel, perfil, ultimo, ultimo_in, no_leidos, resumen) VALUES (?,?,?,?,1,?)', [$tel, $perf[$tel] ?? null, $t, $t, mb_substr($tx, 0, 200)]);
            $n++;
        }
        foreach ((array) ($v['statuses'] ?? []) as $s) {
            $e = (string) ($s['status'] ?? ''); if (!in_array($e, ['sent', 'delivered', 'read', 'failed'], true)) continue;
            $map = ['sent' => 'enviado', 'delivered' => 'entregado', 'read' => 'leido', 'failed' => 'fallido']; $orden = ['enviado' => 1, 'entregado' => 2, 'leido' => 3, 'fallido' => 9];
            $x = q1('SELECT id, estado FROM wa_mensajes WHERE wamid=?', [mb_substr((string) ($s['id'] ?? ''), 0, 160)]);
            if ($x && ($orden[$map[$e]] ?? 0) > ($orden[$x['estado']] ?? 0)) q('UPDATE wa_mensajes SET estado=? WHERE id=?', [$map[$e], $x['id']]);
        }
    }
    return $n;
}
// Guarda un mensaje que salió (también las respuestas del bot) para que la conversación quede completa
function wa_crm_saliente($tel, $tipo, $texto, $wamid, $autor, $estado = 'enviado') {
    if (!licencia_ok_funcion('wa_crm')) return; wa_crm_esquema(); $tel = wa_crm_tel($tel); if ($tel === '') return; $t = ahora_ms();
    q('INSERT INTO wa_mensajes (tel, dir, tipo, texto, t, wamid, estado, autor) VALUES (?,?,?,?,?,?,?,?)', [$tel, 'out', $tipo, mb_substr((string) $texto, 0, 4000), $t, $wamid ?: null, $estado, $autor]);
    if (q1('SELECT tel FROM wa_contactos WHERE tel=?', [$tel])) q('UPDATE wa_contactos SET ultimo=?, resumen=? WHERE tel=?', [$t, mb_substr('↪ ' . $texto, 0, 200), $tel]);
    else q('INSERT INTO wa_contactos (tel, ultimo, resumen) VALUES (?,?,?)', [$tel, $t, mb_substr('↪ ' . $texto, 0, 200)]);
}
// Nombre conocido del número en la base del sistema (custodio, chofer, usuario, destinatario o cliente)
function wa_crm_conocidos() {
    static $M = null; if ($M !== null) return $M; $M = [];
    $add = function ($tel, $nombre, $tipo) use (&$M) { $d = preg_replace('/\D/', '', (string) $tel); if (strlen($d) < 7 || !$nombre) return; $M[substr($d, -9)] = ['nombre' => mb_substr((string) $nombre, 0, 120), 'tipo' => $tipo]; };
    foreach ((array) ((doc_get('config/general') ?: [])['destinatarios'] ?? []) as $x) $add($x['tel'] ?? '', $x['nombre'] ?? '', 'Destinatario');
    foreach ((array) ((doc_get('catalogo/general') ?: [])['clientes'] ?? []) as $x) $add($x['tel'] ?? '', $x['nombre'] ?? '', 'Cliente');
    foreach (q("SELECT path, data FROM docs WHERE eliminado=0 AND (coll='escoltas' OR coll='conductores' OR coll='perfiles')")->fetchAll() as $r) {
        $d = json_decode($r['data'], true) ?: []; $c = strtok($r['path'], '/');
        $add($d['tel'] ?? '', $d['nombre'] ?? '', $c === 'escoltas' ? 'Custodio' : ($c === 'conductores' ? 'Chofer' : ['admin' => 'Coordinador', 'operador' => 'Operador', 'visitante' => 'Visitante', 'escolta' => 'Custodio'][$d['rol'] ?? ''] ?? 'Usuario'));
    }
    return $M;
}
function wa_crm_fila(array $c, $ahora) {
    $k = wa_crm_conocidos()[substr($c['tel'], -9)] ?? null;
    return ['tel' => $c['tel'], 'nombre' => $c['nombre'] ?: ($k['nombre'] ?? '') ?: ($c['perfil'] ?: ''), 'perfil' => (string) $c['perfil'], 'conocido' => $k['tipo'] ?? '',
        'etiquetas' => array_values(array_filter(explode(',', (string) $c['etiquetas']))), 'asignado' => (string) $c['asignado'], 'nota' => (string) $c['nota'], 'estado' => $c['estado'],
        'ultimo' => (int) $c['ultimo'], 'no_leidos' => (int) $c['no_leidos'], 'resumen' => (string) $c['resumen'], 'ventana' => wa_sin_ventana() || ((int) $c['ultimo_in'] > 0 && $ahora - (int) $c['ultimo_in'] < WA_VENTANA_MS), 'proveedor' => wa_sin_ventana() ? (string) wa_cfg()['proveedor'] : 'meta', 'ventana_hasta' => (int) $c['ultimo_in'] ? (int) $c['ultimo_in'] + WA_VENTANA_MS : 0];
}
function wa_crm_lista($filtro, $q, $uid) {
    wa_crm_esquema(); $ahora = ahora_ms(); $o = [];
    foreach (q('SELECT * FROM wa_contactos ORDER BY ultimo DESC LIMIT 500')->fetchAll() as $c) {
        $f = wa_crm_fila($c, $ahora);
        if ($filtro === 'no_leidos' && !$f['no_leidos']) continue;
        if ($filtro === 'mios' && $f['asignado'] !== $uid) continue;
        if ($filtro === 'cerrados' ? $f['estado'] !== 'cerrado' : ($filtro !== 'todos' && $f['estado'] === 'cerrado')) continue;
        if (str_starts_with($filtro, 'et:') && !in_array(substr($filtro, 3), $f['etiquetas'], true)) continue;
        if ($q !== '' && mb_stripos($f['nombre'] . ' ' . $f['tel'] . ' ' . $f['resumen'] . ' ' . implode(' ', $f['etiquetas']), $q) === false) continue;
        $o[] = $f; if (count($o) >= 200) break;
    }
    return $o;
}
function wa_crm_enviar_texto($tel, $texto, $autor) {
    wa_crm_esquema(); $tel = wa_crm_tel($tel); if ($tel === '') throw new RuntimeException('Número no válido.');
    $texto = trim((string) $texto); if ($texto === '') throw new RuntimeException('Escriba el mensaje.'); if (mb_strlen($texto) > 4000) throw new RuntimeException('El mensaje es muy largo (máximo 4000 caracteres).');
    $c = q1('SELECT ultimo_in FROM wa_contactos WHERE tel=?', [$tel]);
    if (!wa_sin_ventana() && (!$c || ahora_ms() - (int) $c['ultimo_in'] >= WA_VENTANA_MS)) throw new RuntimeException('Pasaron más de 24 horas desde el último mensaje de este contacto: WhatsApp solo permite enviarle una plantilla aprobada.');
    [$code, $out] = wa_graph('messages', ['messaging_product' => 'whatsapp', 'to' => $tel, 'type' => 'text', 'text' => ['body' => $texto, 'preview_url' => true]]);
    if ($code < 200 || $code >= 300) throw new RuntimeException('WhatsApp rechazó el mensaje (' . $code . '): ' . mb_substr((string) (json_decode($out, true)['error']['message'] ?? $out), 0, 160));
    $id = (string) (json_decode($out, true)['messages'][0]['id'] ?? ''); wa_crm_saliente($tel, 'text', $texto, $id, $autor); return $id;
}
function wa_crm_enviar_plantilla($tel, $nombre, $idioma, array $params, $autor) {
    wa_crm_esquema(); $tel = wa_crm_tel($tel); if ($tel === '') throw new RuntimeException('Número no válido.');
    if (!preg_match('/^[a-z0-9_]{1,512}$/', (string) $nombre)) throw new RuntimeException('Nombre de plantilla no válido (minúsculas, números y guion bajo, como en Meta).');
    $idioma = preg_match('/^[a-z]{2}(_[A-Z]{2})?$/', (string) $idioma) ? $idioma : 'es'; $params = array_slice(array_values(array_filter(array_map(fn($v) => mb_substr(trim((string) $v), 0, 200), $params), 'strlen')), 0, 10);
    $tpl = ['name' => $nombre, 'language' => ['code' => $idioma]]; if ($params) $tpl['components'] = [['type' => 'body', 'parameters' => array_map(fn($v) => ['type' => 'text', 'text' => $v], $params)]];
    [$code, $out] = wa_graph('messages', ['messaging_product' => 'whatsapp', 'to' => $tel, 'type' => 'template', 'template' => $tpl]);
    if ($code < 200 || $code >= 300) throw new RuntimeException('WhatsApp rechazó la plantilla (' . $code . '): ' . mb_substr((string) (json_decode($out, true)['error']['message'] ?? $out), 0, 160));
    $id = (string) (json_decode($out, true)['messages'][0]['id'] ?? ''); wa_crm_saliente($tel, 'template', '📋 Plantilla «' . $nombre . '»' . ($params ? ': ' . implode(' · ', $params) : ''), $id, $autor); return $id;
}
