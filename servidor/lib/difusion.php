<?php
/* 1.8.0: Difusión por correo y Telegram (pedido del dueño: «panel de Email Service Provider y Telegram Service Provider»).
   Listas de contactos (nombre, correo, Telegram), campañas con formato ya definido (plantilla de la marca de la empresa),
   vista previa, envío de prueba, envío a la lista por tandas (cron o la pantalla mientras está abierta) y baja con un clic.
   Tablas propias (dif_*), creadas al primer uso. El correo sale por la misma configuración del sistema (enviar_correo)
   y Telegram por el bot del sistema (tg_api). Cada destinatario recibe su propio mensaje: nadie ve los correos de los demás. */
require_once __DIR__ . '/db.php';

function dif_esquema() {
    static $h = false; if ($h) return; $h = true;
    if (ajuste('dif_esq', '') === '1') return;
    $my = !es_sqlite(); $t = $my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $ai = $my ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT'; $ix = $my ? '' : 'IF NOT EXISTS ';
    foreach ([
        "CREATE TABLE IF NOT EXISTS dif_listas (id VARCHAR(24) PRIMARY KEY, nombre VARCHAR(120) NOT NULL, creado BIGINT NOT NULL)$t",
        "CREATE TABLE IF NOT EXISTS dif_contactos (id $ai, lista_id VARCHAR(24) NOT NULL, nombre VARCHAR(120) NULL, correo VARCHAR(190) NULL, telegram VARCHAR(80) NULL, baja INT NOT NULL DEFAULT 0, token VARCHAR(40) NOT NULL, creado BIGINT NOT NULL)$t",
        "CREATE INDEX {$ix}dif_contactos_lista ON dif_contactos (lista_id)",
        "CREATE TABLE IF NOT EXISTS dif_campanas (id VARCHAR(24) PRIMARY KEY, asunto VARCHAR(200) NOT NULL, titulo VARCHAR(200) NULL, cuerpo TEXT NULL, boton_txt VARCHAR(80) NULL, boton_url VARCHAR(400) NULL, lista_id VARCHAR(24) NULL, canal VARCHAR(10) NOT NULL DEFAULT 'correo', estado VARCHAR(12) NOT NULL DEFAULT 'borrador', creado BIGINT NOT NULL, enviado BIGINT NULL, total INT NOT NULL DEFAULT 0, ok INT NOT NULL DEFAULT 0, fallos INT NOT NULL DEFAULT 0, autor VARCHAR(40) NULL)$t",
        "CREATE TABLE IF NOT EXISTS dif_envios (id $ai, campana_id VARCHAR(24) NOT NULL, contacto_id BIGINT NOT NULL, canal VARCHAR(10) NOT NULL, estado VARCHAR(12) NOT NULL DEFAULT 'pendiente', error VARCHAR(250) NULL, t BIGINT NULL)$t",
        "CREATE INDEX {$ix}dif_envios_camp ON dif_envios (campana_id, estado)",
    ] as $sql) { try { db()->exec($sql); } catch (Throwable $e) { if (stripos($e->getMessage(), 'exist') === false && stripos($e->getMessage(), 'Duplicate') === false) throw $e; } }
    ajuste_guardar('dif_esq', '1');
}
function dif_id() { return bin2hex(random_bytes(8)); }
function dif_correo_ok($c) { return (bool) filter_var(trim((string) $c), FILTER_VALIDATE_EMAIL); }
function dif_tg_norm($t) { $t = trim((string) $t); if ($t === '') return ''; if (preg_match('/^-?\d{5,}$/', $t)) return $t; if (preg_match('/^@?[A-Za-z][A-Za-z0-9_]{3,31}$/', $t)) return '@' . ltrim($t, '@'); $n = preg_replace('/[^0-9+]/', '', $t); return strlen(preg_replace('/\D/', '', $n)) >= 7 ? $n : ''; }

/* Agrega contactos a una lista desde texto pegado: una persona por línea, «Nombre, correo, telegram» en cualquier orden
   (también acepta ; o tabulador, como sale de Excel). No repite correos ni Telegram ya presentes en la lista. */
function dif_agregar_texto($lista, $texto) {
    $ex = []; foreach (q('SELECT correo, telegram FROM dif_contactos WHERE lista_id=?', [$lista])->fetchAll() as $r) { if ($r['correo']) $ex['c:' . strtolower($r['correo'])] = 1; if ($r['telegram']) $ex['t:' . strtolower($r['telegram'])] = 1; }
    $n = 0; $omit = 0;
    foreach (preg_split('/\r\n|\r|\n/', (string) $texto) as $ln) {
        $ln = trim($ln); if ($ln === '') continue;
        $nom = ''; $cor = ''; $tg = '';
        foreach (array_map('trim', preg_split('/[,;\t]/', $ln)) as $p) {
            $p = trim($p, " \"'"); if ($p === '') continue;
            if (!$cor && dif_correo_ok($p)) $cor = strtolower($p);
            elseif (!$tg && ($p[0] === '@' || preg_match('/^[+\d][\d\s\-()]{6,}$/', $p) || preg_match('/^-?\d{5,}$/', $p))) $tg = dif_tg_norm($p);
            elseif (!$nom && !preg_match('/^(nombre|correo|email|e-mail|telegram)$/i', $p)) $nom = mb_substr(strip_tags($p), 0, 120);
        }
        if (!$cor && !$tg) { if (!preg_match('/correo|e-?mail|telegram/i', $ln)) $omit++; continue; } // la fila de títulos de Excel no cuenta como omitida
        if (($cor && isset($ex['c:' . $cor])) || ($tg && isset($ex['t:' . strtolower($tg)]))) { $omit++; continue; }
        q('INSERT INTO dif_contactos (lista_id, nombre, correo, telegram, baja, token, creado) VALUES (?,?,?,?,0,?,?)', [$lista, $nom, $cor ?: null, $tg ?: null, bin2hex(random_bytes(16)), ahora_ms()]);
        if ($cor) $ex['c:' . $cor] = 1; if ($tg) $ex['t:' . strtolower($tg)] = 1; $n++;
    }
    return ['agregados' => $n, 'omitidos' => $omit];
}

/* ---------- Formato ya definido ---------- */
// Texto del mensaje → HTML seguro: párrafos con línea en blanco, **negrita**, enlaces automáticos y {nombre}
function dif_html_cuerpo($txt, $nombre = '') {
    $txt = str_replace('{nombre}', $nombre !== '' ? $nombre : '', (string) $txt);
    $e = htmlspecialchars($txt, ENT_QUOTES, 'UTF-8');
    $e = preg_replace('/\*\*(.+?)\*\*/s', '<b>$1</b>', $e);
    $e = preg_replace('#(https?://[^\s<]+[^\s<.,;:!?)])#', '<a href="$1" style="color:#1d5fa8">$1</a>', $e);
    $P = preg_split('/\n\s*\n/', trim($e));
    return implode('', array_map(fn($p) => '<p style="margin:0 0 12px">' . nl2br(trim($p), false) . '</p>', $P));
}
function dif_tg_cuerpo($c, $nombre = '') {
    $txt = str_replace('{nombre}', $nombre, (string) ($c['cuerpo'] ?? ''));
    $e = htmlspecialchars($txt, ENT_NOQUOTES, 'UTF-8'); $e = preg_replace('/\*\*(.+?)\*\*/s', '<b>$1</b>', $e);
    $t = str_replace('{nombre}', (string) $nombre, trim((string) ($c['titulo'] ?? '')) ?: (string) ($c['asunto'] ?? ''));
    $o = '<b>' . htmlspecialchars($t, ENT_NOQUOTES, 'UTF-8') . '</b>' . "\n\n" . trim($e);
    if (!empty($c['boton_url']) && preg_match('#^https?://#', $c['boton_url'])) $o .= "\n\n" . '<a href="' . htmlspecialchars($c['boton_url'], ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars((string) ($c['boton_txt'] ?: 'Abrir'), ENT_NOQUOTES, 'UTF-8') . '</a>';
    return mb_substr($o, 0, 4000);
}
function dif_url_baja($token) { $b = rtrim((string) cfg('url_publica', ''), '/'); if ($b === '' && function_exists('host_peticion')) $b = 'https://' . preg_replace('/:\d+$/', '', host_peticion()); return $b . '/api/index.php?r=difusion_baja&t=' . rawurlencode($token); }
function dif_html_correo($c, $nombre = '', $token = '') {
    require_once __DIR__ . '/correo.php';
    $btn = (!empty($c['boton_url']) && preg_match('#^https?://#', $c['boton_url'])) ? [(string) ($c['boton_txt'] ?: 'Abrir'), (string) $c['boton_url']] : null;
    $t = str_replace('{nombre}', (string) $nombre, trim((string) ($c['titulo'] ?? '')) ?: (string) ($c['asunto'] ?? ''));
    $baja = $token !== '' ? '<p style="margin:18px 0 0;font-size:12px;color:#5b6876">Recibe este mensaje porque está en la lista de contactos de la empresa. <a href="' . htmlspecialchars(dif_url_baja($token)) . '" style="color:#5b6876">No quiero recibir más mensajes</a>.</p>' : '';
    return correo_documento(correo_plantilla($t, dif_html_cuerpo($c['cuerpo'] ?? '', $nombre) . $baja, 'info', [], $btn));
}
function dif_texto_correo($c, $nombre = '', $token = '') {
    $t = str_replace('{nombre}', $nombre, (string) ($c['cuerpo'] ?? '')); $t = preg_replace('/\*\*(.+?)\*\*/s', '$1', $t);
    return str_replace('{nombre}', (string) $nombre, trim((string) ($c['titulo'] ?? '')) ?: (string) ($c['asunto'] ?? '')) . "\n\n" . $t . (!empty($c['boton_url']) ? "\n\n" . ($c['boton_txt'] ?: 'Abrir') . ': ' . $c['boton_url'] : '') . ($token !== '' ? "\n\n" . 'Para no recibir más mensajes: ' . dif_url_baja($token) : '');
}

/* ---------- Envío ---------- */
function dif_enviar_uno($canal, $c, $k) {
    if ($canal === 'correo') {
        require_once __DIR__ . '/correo.php';
        enviar_correo([$k['correo']], str_replace('{nombre}', (string) $k['nombre'], (string) $c['asunto']), dif_texto_correo($c, (string) $k['nombre'], (string) $k['token']), dif_html_correo($c, (string) $k['nombre'], (string) $k['token']));
        return;
    }
    require_once __DIR__ . '/telegram.php';
    if (!tg_token()) throw new RuntimeException('No hay bot de Telegram configurado.');
    if (function_exists('licencia_funcion') && !licencia_funcion('telegram')) throw new RuntimeException('Telegram no está incluido en el plan.');
    $chat = preg_match('/^-?\d{5,}$/', (string) $k['telegram']) ? $k['telegram'] : tg_chat_de($k['telegram']);
    if (!$chat && ($k['telegram'][0] ?? '') === '@') $chat = $k['telegram']; // canales públicos: @canal (el bot debe ser coordinador)
    if (!$chat) throw new RuntimeException('Esa persona aún no ha escrito al bot (/start).');
    $r = tg_api('sendMessage', ['chat_id' => $chat, 'text' => dif_tg_cuerpo($c, (string) $k['nombre']), 'parse_mode' => 'HTML', 'disable_web_page_preview' => 'true']);
    if (empty($r['ok'])) throw new RuntimeException((string) ($r['description'] ?? 'Telegram rechazó el mensaje.'));
}
function dif_campana_enviar($id) {
    $c = q1('SELECT * FROM dif_campanas WHERE id=?', [$id]); if (!$c) throw new RuntimeException('La campaña no existe.');
    if (dif_es_auto((string) $c['lista_id'])) dif_sync_auto(); // la lista automática se pone al día justo antes de enviar
    if ($c['estado'] !== 'borrador') throw new RuntimeException('Esta campaña ya se envió.');
    if (!$c['lista_id'] || !q1('SELECT id FROM dif_listas WHERE id=?', [$c['lista_id']])) throw new RuntimeException('Elija la lista de destinatarios.');
    $n = 0; $canales = $c['canal'] === 'ambos' ? ['correo', 'telegram'] : [$c['canal']];
    foreach (q('SELECT id, correo, telegram FROM dif_contactos WHERE lista_id=? AND baja=0', [$c['lista_id']])->fetchAll() as $k)
        foreach ($canales as $cn) if (($cn === 'correo' && $k['correo']) || ($cn === 'telegram' && $k['telegram'])) { q('INSERT INTO dif_envios (campana_id, contacto_id, canal, estado) VALUES (?,?,?,?)', [$id, $k['id'], $cn, 'pendiente']); $n++; }
    if (!$n) throw new RuntimeException('La lista no tiene contactos para ese canal.');
    q("UPDATE dif_campanas SET estado='enviando', total=?, ok=0, fallos=0, enviado=? WHERE id=?", [$n, ahora_ms(), $id]);
    return $n;
}
// Envía hasta $max mensajes pendientes (de todas las campañas en curso). Lo llaman el cron y la pantalla mientras está abierta.
function dif_procesar($max = 20, $seg = 20) {
    $t0 = microtime(true); $hechos = 0; $C = [];
    foreach (q("SELECT * FROM dif_envios WHERE estado='pendiente' ORDER BY id LIMIT " . (int) $max)->fetchAll() as $e) {
        if (microtime(true) - $t0 > $seg) break;
        if (!q("UPDATE dif_envios SET estado='enviando', t=? WHERE id=? AND estado='pendiente'", [ahora_ms(), $e['id']])->rowCount()) continue; // otro proceso lo tomó
        $c = $C[$e['campana_id']] ??= q1('SELECT * FROM dif_campanas WHERE id=?', [$e['campana_id']]);
        $k = q1('SELECT * FROM dif_contactos WHERE id=?', [$e['contacto_id']]);
        try {
            if (!$c || !$k || (int) $k['baja']) { q("UPDATE dif_envios SET estado='omitido' WHERE id=?", [$e['id']]); }
            else { dif_enviar_uno($e['canal'], $c, $k); q("UPDATE dif_envios SET estado='enviado', t=? WHERE id=?", [ahora_ms(), $e['id']]); q('UPDATE dif_campanas SET ok=ok+1 WHERE id=?', [$e['campana_id']]); }
        } catch (Throwable $x) { q("UPDATE dif_envios SET estado='fallido', error=?, t=? WHERE id=?", [mb_substr($x->getMessage(), 0, 240), ahora_ms(), $e['id']]); q('UPDATE dif_campanas SET fallos=fallos+1 WHERE id=?', [$e['campana_id']]); }
        $hechos++;
    }
    // envíos que quedaron «enviando» más de 10 min (el proceso se cortó) vuelven a la cola
    q("UPDATE dif_envios SET estado='pendiente' WHERE estado='enviando' AND t < ?", [ahora_ms() - 600000]);
    foreach (q("SELECT id FROM dif_campanas WHERE estado='enviando'")->fetchAll() as $c)
        if (!q1("SELECT id FROM dif_envios WHERE campana_id=? AND estado IN ('pendiente','enviando') LIMIT 1", [$c['id']])) q("UPDATE dif_campanas SET estado='enviada' WHERE id=?", [$c['id']]);
    return $hechos;
}
function dif_resumen() {
    dif_sync_auto();
    $L = q('SELECT l.id, l.nombre, l.creado, (SELECT COUNT(*) FROM dif_contactos c WHERE c.lista_id=l.id) n, (SELECT COUNT(*) FROM dif_contactos c WHERE c.lista_id=l.id AND c.baja=1) bajas, (SELECT COUNT(*) FROM dif_contactos c WHERE c.lista_id=l.id AND c.baja=0 AND c.correo IS NOT NULL) nc, (SELECT COUNT(*) FROM dif_contactos c WHERE c.lista_id=l.id AND c.baja=0 AND c.telegram IS NOT NULL) nt FROM dif_listas l ORDER BY l.creado DESC')->fetchAll();
    $C = q('SELECT id, asunto, titulo, cuerpo, boton_txt, boton_url, lista_id, canal, estado, creado, enviado, total, ok, fallos FROM dif_campanas ORDER BY creado DESC LIMIT 100')->fetchAll();
    foreach ($L as &$x) { foreach (['n', 'bajas', 'nc', 'nt', 'creado'] as $k) $x[$k] = (int) $x[$k]; $x['auto'] = dif_es_auto($x['id']) ? DIF_AUTO[$x['id']][0] : ''; } unset($x);
    usort($L, fn($a, $b) => [$b['auto'] !== '', $b['creado']] <=> [$a['auto'] !== '', $a['creado']]); // primero las automáticas
    foreach ($C as &$x) foreach (['creado', 'enviado', 'total', 'ok', 'fallos'] as $k) $x[$k] = (int) $x[$k]; unset($x);
    require_once __DIR__ . '/telegram.php';
    return ['listas' => $L, 'campanas' => $C, 'telegram' => (bool) tg_token(), 'correo' => (bool) (cfg('smtp_host') || cfg('api_clave') || cfg('correo_modo') === 'mail')];
}

/* ---------- 1.8.1: listas automáticas (pedido del dueño: «deben ser de los mismos destinatarios, choferes, escoltas, clientes») ----------
   Se llenan solas con los registros del sistema cada vez que se abre Difusión o se envía una campaña: quien se agrega aparece,
   quien se borra o desactiva sale, y quien se dio de baja sigue de baja. No se editan a mano. */
const DIF_AUTO = ['a0000000000000d1' => ['destinatarios', 'Destinatarios de reportes'], 'a0000000000000d2' => ['custodios', 'Custodios'], 'a0000000000000d3' => ['choferes', 'Choferes'], 'a0000000000000d4' => ['clientes', 'Clientes']];
function dif_es_auto($id) { return isset(DIF_AUTO[$id]); }
function dif_coll($c) { $o = []; foreach (q('SELECT data FROM docs WHERE coll=? AND eliminado=0', [$c])->fetchAll() as $r) { $x = json_decode($r['data'], true); if (is_array($x)) $o[] = $x; } return $o; }
// Contactos de cada fuente: [nombre, correo, telegram]
function dif_fuente($tipo) {
    $o = [];
    if ($tipo === 'destinatarios') { $g = doc_get('config/general') ?: []; foreach (array_merge((array) ($g['destinatarios'] ?? []), (array) ((doc_get('directorio/destinatarios') ?: [])['lista'] ?? [])) as $x) if (is_array($x) && empty($x['baja'])) $o[] = [(string) ($x['nombre'] ?? ''), (string) ($x['correo'] ?? ''), (string) ($x['telegram'] ?? '')]; }
    if ($tipo === 'custodios' || $tipo === 'choferes') foreach (dif_coll($tipo === 'custodios' ? 'escoltas' : 'conductores') as $x) if (($x['activo'] ?? true) !== false && empty($x['ejemplo'])) $o[] = [(string) ($x['nombre'] ?? ''), (string) ($x['correo'] ?? ''), (string) ($x['telegram'] ?? '')];
    if ($tipo === 'clientes') {
        foreach ((array) ((doc_get('catalogo/general') ?: [])['clientes'] ?? []) as $x) if (is_array($x) && empty($x['ejemplo'])) $o[] = [(string) (($x['contacto'] ?? '') ?: ($x['nombre'] ?? '')), (string) ($x['correo'] ?? ''), ''];
        foreach ((array) ((doc_get('directorio/clientes') ?: [])['mapa'] ?? []) as $L) foreach ((array) $L as $x) if (is_array($x)) $o[] = [(string) ($x['nombre'] ?? ''), (string) ($x['correo'] ?? ''), (string) ($x['telegram'] ?? '')];
    }
    return $o;
}
function dif_sync_auto() {
    foreach (DIF_AUTO as $lid => [$tipo, $nom]) {
        if (!q1('SELECT id FROM dif_listas WHERE id=?', [$lid])) q('INSERT INTO dif_listas (id, nombre, creado) VALUES (?,?,?)', [$lid, $nom, 0]);
        $ex = []; foreach (q('SELECT id, correo, telegram, baja FROM dif_contactos WHERE lista_id=?', [$lid])->fetchAll() as $r) $ex[strtolower((string) $r['correo']) . '|' . strtolower((string) $r['telegram'])] = $r;
        $ver = [];
        foreach (dif_fuente($tipo) as [$n, $c, $t]) {
            $c = dif_correo_ok($c) ? strtolower(trim($c)) : ''; $t = dif_tg_norm($t); if ($c === '' && $t === '') continue;
            $k = $c . '|' . strtolower($t); if (isset($ver[$k])) continue; $ver[$k] = 1;
            if (isset($ex[$k])) { q('UPDATE dif_contactos SET nombre=? WHERE id=?', [mb_substr(strip_tags($n), 0, 120), $ex[$k]['id']]); continue; }
            q('INSERT INTO dif_contactos (lista_id, nombre, correo, telegram, baja, token, creado) VALUES (?,?,?,?,0,?,?)', [$lid, mb_substr(strip_tags($n), 0, 120), $c ?: null, $t ?: null, bin2hex(random_bytes(16)), ahora_ms()]);
        }
        // salen los que ya no están en el sistema (los dados de baja se conservan para no volver a escribirles si regresan)
        foreach ($ex as $k => $r) if (!isset($ver[$k]) && !(int) $r['baja']) q('DELETE FROM dif_contactos WHERE id=?', [$r['id']]);
    }
}
