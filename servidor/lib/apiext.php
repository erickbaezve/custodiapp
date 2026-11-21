<?php
require_once __DIR__ . '/seguridad.php'; // 1.7.5: url_ip_fija()
/* API pública (solo lectura) para clientes externos + webhooks.
   Claves: se guardan solo como hash (sha256) en ajustes['api_claves']. Uso: GET index.php?r=v1&p=<recurso> con el encabezado
   Authorization: Bearer rcc_xxxxxxxx. */
const API_ALCANCES = ['servicios', 'reportes', 'ubicacion', 'escritura'];
const API_EVENTOS = ['servicio.estado', 'reporte.nuevo', 'servicio.entregado'];

function api_claves_leer(): array { $j = json_decode((string) ajuste('api_claves', '[]'), true); return is_array($j) ? $j : []; }
function api_claves_guardar(array $L): void { ajuste_guardar('api_claves', json_encode(array_values($L), JSON_UNESCAPED_UNICODE)); }
function api_norm(string $s): string { return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s)); }
// Dirección de webhook segura: solo https y nunca hacia redes internas
function api_url_segura(string $u): bool {
    $p = parse_url($u); if (!$p || strtolower($p['scheme'] ?? '') !== 'https' || empty($p['host']) || isset($p['user'])) return false;
    $h = $p['host']; $ips = filter_var($h, FILTER_VALIDATE_IP) ? [$h] : (gethostbynamel($h) ?: []);
    if (!$ips) return false;
    foreach ($ips as $ip) if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
    return true;
}
function api_publica(array $k): array {
    return ['id' => $k['id'], 'nombre' => $k['nombre'], 'prefijo' => $k['prefijo'], 'alcances' => $k['alcances'], 'clientes' => $k['clientes'] ?? [], 'vence' => $k['vence'] ?? '',
        'activo' => !empty($k['activo']), 'creado' => $k['creado'], 'ultimo' => $k['ultimo'] ?? '', 'usos' => (int) ($k['usos'] ?? 0),
        'webhook' => ['url' => $k['webhook']['url'] ?? '', 'eventos' => $k['webhook']['eventos'] ?? [], 'activo' => !empty($k['webhook']['url']), 'ultimoEstado' => $k['webhook']['ultimoEstado'] ?? '']];
}
// Administración (solo superadministrador): listar, crear, editar, revocar, probar webhook
function api_claves_admin(array $in, array $u): void {
    $L = api_claves_leer(); $a = (string) ($in['accion'] ?? 'listar');
    $buscar = function ($id) use (&$L) { foreach ($L as $i => $k) if ($k['id'] === $id) return $i; return -1; };
    $limpiar = function ($in, &$k) {
        $k['nombre'] = mb_substr(trim(strip_tags((string) ($in['nombre'] ?? $k['nombre'] ?? ''))), 0, 60);
        if ($k['nombre'] === '') err('Escriba un nombre para la clave.');
        $al = array_values(array_intersect(API_ALCANCES, (array) ($in['alcances'] ?? $k['alcances'] ?? ['servicios']))); if (!$al) err('Elija al menos un permiso.');
        $k['alcances'] = $al;
        $cl = []; foreach ((array) ($in['clientes'] ?? $k['clientes'] ?? []) as $c) { $c = mb_substr(trim((string) $c), 0, 120); if ($c !== '') $cl[] = $c; } $k['clientes'] = array_slice($cl, 0, 50);
        $v = trim((string) ($in['vence'] ?? $k['vence'] ?? '')); if ($v !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) err('Fecha de vencimiento no válida.'); $k['vence'] = $v;
        if (isset($in['webhook'])) {
            $w = (array) $in['webhook']; $url = trim((string) ($w['url'] ?? ''));
            if ($url === '') $k['webhook'] = [];
            else {
                if (!api_url_segura($url)) err('La dirección del webhook debe ser https y pública (no se admiten redes internas).');
                $old = $k['webhook'] ?? [];
                $k['webhook'] = ['url' => $url, 'eventos' => array_values(array_intersect(API_EVENTOS, (array) ($w['eventos'] ?? API_EVENTOS))) ?: API_EVENTOS, 'secreto' => $old['secreto'] ?? bin2hex(random_bytes(20)), 'ultimoEstado' => $old['ultimoEstado'] ?? ''];
            }
        }
    };
    if ($a === 'listar') responder(['claves' => array_map('api_publica', $L), 'eventos' => API_EVENTOS, 'alcances' => API_ALCANCES]);
    if ($a === 'crear') {
        if (count($L) >= 50) err('Máximo 50 claves.');
        $tok = 'rcc_' . bin2hex(random_bytes(20)); $k = ['id' => nuevo_id(10), 'hash' => hash('sha256', $tok), 'prefijo' => substr($tok, 0, 8), 'creado' => gmdate('c'), 'activo' => true, 'usos' => 0];
        $limpiar($in, $k); $L[] = $k; api_claves_guardar($L); auditar('api_clave_creada', $k['nombre'], $u['id'] ?? null);
        $r = api_publica($k); $r['clave'] = $tok; if (!empty($k['webhook']['secreto'])) $r['secreto'] = $k['webhook']['secreto'];
        responder(['ok' => true, 'clave' => $r]);
    }
    $i = $buscar((string) ($in['id'] ?? '')); if ($i < 0) err('Clave no encontrada.', 404);
    if ($a === 'editar') {
        $habia = !empty($L[$i]['webhook']['url']); $limpiar($in, $L[$i]); api_claves_guardar($L); auditar('api_clave_editada', $L[$i]['nombre'], $u['id'] ?? null);
        $r = ['ok' => true, 'clave' => api_publica($L[$i])]; if (!$habia && !empty($L[$i]['webhook']['secreto'])) $r['secreto'] = $L[$i]['webhook']['secreto']; responder($r);
    }
    if ($a === 'revocar') { $L[$i]['activo'] = false; api_claves_guardar($L); auditar('api_clave_revocada', $L[$i]['nombre'], $u['id'] ?? null); responder(['ok' => true]); }
    if ($a === 'activar') { $L[$i]['activo'] = true; api_claves_guardar($L); responder(['ok' => true]); }
    if ($a === 'borrar') { auditar('api_clave_borrada', $L[$i]['nombre'], $u['id'] ?? null); array_splice($L, $i, 1); api_claves_guardar($L); responder(['ok' => true]); }
    if ($a === 'secreto') { $r = $L[$i]['webhook']['secreto'] ?? ''; if ($r === '') err('Esta clave no tiene webhook.'); responder(['secreto' => $r]); }
    if ($a === 'probar') {
        if (empty($L[$i]['webhook']['url'])) err('Esta clave no tiene webhook.');
        [$ok, $cod] = webhook_enviar($L[$i], 'prueba', ['mensaje' => 'Prueba de webhook de Custodiapp']);
        $L[$i]['webhook']['ultimoEstado'] = ($ok ? 'OK ' : 'Error ') . $cod . ' · ' . gmdate('c'); api_claves_guardar($L);
        responder(['ok' => $ok, 'codigo' => $cod]);
    }
    err('Acción no válida.');
}

/* ---------------- Lectura ---------------- */
function api_srv_salida(array $s, string $id, array $k, bool $detalle = false): array {
    $o = ['id' => $id, 'numero' => $s['numero'] ?? '', 'cliente' => $s['cliente'] ?? '', 'estado' => !empty($s['entregadoEn']) ? 'entregado' : ($s['estado'] ?? ''), 'origen' => $s['origen'] ?? '', 'destino' => $s['destino'] ?? '',
        'placa' => $s['placa'] ?? '', 'carga' => $s['carga'] ?? '', 'precintos' => array_values((array) ($s['precintos'] ?? [])), 'conductor' => ($s['conductor']['nombre'] ?? ''), 'custodio' => empty($s['sinEscolta']) ? ($s['escolta']['nombre'] ?? '') : '', 'custodio2' => empty($s['sinEscolta']) ? (string) ($s['escolta2']['nombre'] ?? '') : '', // 1.9.33
        'inicioRuta' => $s['inicioRuta'] ?? null, 'entregadoEn' => $s['entregadoEn'] ?? null, 'actualizado' => $s['actualizado'] ?? null, 'ubicacion' => $s['ubicacion'] ?? '', 'ultimaNovedad' => $s['ultimaNovedad'] ?? ''];
    if (in_array('ubicacion', $k['alcances'], true) && isset($s['gpsVivo']['coords'])) {
        $p = explode(',', (string) $s['gpsVivo']['coords']); $o['gps'] = ['lat' => (float) ($p[0] ?? 0), 'lon' => (float) ($p[1] ?? 0), 'velocidad' => $s['gpsVivo']['vel'] ?? null, 'fecha' => $s['gpsVivo']['t'] ?? null];
    } elseif (in_array('ubicacion', $k['alcances'], true)) $o['gps'] = null;
    return $o;
}
function api_srv_permitido(array $s, array $k): bool {
    if (empty($k['clientes'])) return true;
    $c = api_norm((string) ($s['cliente'] ?? '')); foreach ($k['clientes'] as $x) if ($c !== '' && api_norm($x) === $c) return true; return false;
}
function api_srv_buscar(string $id, array $k): ?array {
    $r = q1("SELECT path, data FROM docs WHERE path=? AND coll='servicios' AND eliminado=0", ['servicios/' . $id]);
    if (!$r) { $r = q1("SELECT path, data FROM docs WHERE coll='servicios' AND eliminado=0 AND data LIKE ?", ['%"numero":' . json_encode($id) . '%']); }
    if (!$r) return null; $s = json_decode($r['data'], true); if (!is_array($s) || !api_srv_permitido($s, $k)) return null;
    return [basename($r['path']), $s];
}
function api_reportes(string $id, int $lim = 100): array {
    $o = []; foreach (q("SELECT data FROM docs WHERE coll=? AND eliminado=0", ['servicios/' . $id . '/reportes'])->fetchAll() as $x) {
        $d = json_decode($x['data'], true); if (!is_array($d)) continue;
        $c = null; if (!empty($d['coords'])) { $p = explode(',', (string) $d['coords']); if (count($p) >= 2) $c = ['lat' => (float) $p[0], 'lon' => (float) $p[1]]; }
        $o[] = ['fecha' => $d['t'] ?? '', 'ubicacion' => $d['ubicacion'] ?? '', 'estado' => $d['estado'] ?? '', 'novedad' => $d['novedadTipo'] ?? '', 'detalle' => $d['novedad'] ?? '', 'coordenadas' => $c];
    }
    usort($o, fn($a, $b) => strcmp($b['fecha'], $a['fecha'])); return array_slice($o, 0, $lim);
}
function api_openapi(): array {
    $sec = [['bearer' => []]]; $id = [['name' => 'id', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string'], 'description' => 'Id o número del servicio']];
    return ['openapi' => '3.0.3', 'info' => ['title' => 'Custodiapp API', 'version' => '1.0', 'description' => 'Lectura de servicios, reportes y ubicación; creación y edición de servicios programados solo con el permiso escritura. Autenticación: Authorization: Bearer <clave>. Límite: 120 peticiones por minuto por clave.'],
        'servers' => [['url' => url_base() . 'api/index.php']],
        'components' => ['securitySchemes' => ['bearer' => ['type' => 'http', 'scheme' => 'bearer']]],
        'paths' => ['?r=v1&p=ping' => ['get' => ['summary' => 'Comprobar la clave', 'security' => $sec]],
            '?r=v1&p=resumen' => ['get' => ['summary' => 'Conteos: en ruta, detenidos, con novedad, programados y entregados (hoy y 7 días)', 'security' => $sec]],
            '?r=v1&p=servicios' => ['get' => ['summary' => 'Listar servicios', 'security' => $sec, 'parameters' => [['name' => 'estado', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['activos', 'programados', 'entregados', 'todos']]], ['name' => 'desde', 'in' => 'query', 'schema' => ['type' => 'string', 'format' => 'date-time']], ['name' => 'limite', 'in' => 'query', 'schema' => ['type' => 'integer', 'maximum' => 200]], ['name' => 'pagina', 'in' => 'query', 'schema' => ['type' => 'integer']]]]],
            '?r=v1&p=servicio' => ['get' => ['summary' => 'Detalle de un servicio (con reportes si la clave lo permite)', 'security' => $sec, 'parameters' => $id]],
            '?r=v1&p=servicios (POST)' => ['post' => ['summary' => 'Crear un servicio programado (permiso escritura). Campos: cliente, origen, destino, placa (obligatorios), carga, precintos[], conductor{nombre,tel,cedula}, frecuencia, numero', 'security' => $sec]],
            '?r=v1&p=servicio (PUT)' => ['put' => ['summary' => 'Editar un servicio mientras esté programado (permiso escritura)', 'security' => $sec, 'parameters' => $id]],
            '?r=v1&p=reportes' => ['get' => ['summary' => 'Reportes de un servicio', 'security' => $sec, 'parameters' => $id]],
            '?r=v1&p=ubicacion' => ['get' => ['summary' => 'Última ubicación GPS de un servicio', 'security' => $sec, 'parameters' => $id]]]];
}
function api_v1(): void {
    header('Access-Control-Allow-Origin: *'); header('Access-Control-Allow-Headers: Authorization, X-Api-Key, Content-Type'); header('Cache-Control: no-store');
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }
    $p = (string) ($_GET['p'] ?? 'ping');
    if ($p === 'openapi') responder(api_openapi());
    $mt = $_SERVER['REQUEST_METHOD'] ?? ''; if (!in_array($mt, ['GET', 'POST', 'PUT', 'PATCH'], true)) err('Método no permitido.', 405);
    $h = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if ($h === '' && function_exists('getallheaders')) foreach (getallheaders() as $n => $v) if (strtolower($n) === 'authorization') $h = $v;
    $tok = preg_match('/^Bearer\s+(\S+)$/i', $h, $m) ? $m[1] : trim((string) ($_SERVER['HTTP_X_API_KEY'] ?? ''));
    $ip = ip_cliente(); $fallo = function ($msg, $cod = 401) use ($ip) { auditar('api_rechazada', mb_substr($msg . ' · ' . $ip, 0, 200), null, 'aviso'); header('WWW-Authenticate: Bearer'); responder(['error' => 'no_autorizado', 'mensaje' => $msg], $cod); };
    limite_api('ip:' . $ip, 60 * 5, 1);
    if (!preg_match('/^rcc_[a-f0-9]{40}$/', $tok)) $fallo('Falta la clave de API (Authorization: Bearer ...).');
    $L = api_claves_leer(); $hs = hash('sha256', $tok); $k = null; $ix = -1;
    foreach ($L as $i => $c) if (hash_equals((string) $c['hash'], $hs)) { $k = $c; $ix = $i; break; }
    if (!$k) { limite_api('mal:' . $ip, 20, 10); $fallo('Clave de API no válida.'); }
    if (empty($k['activo'])) $fallo('Clave revocada.', 403);
    if (!empty($k['vence']) && $k['vence'] < gmdate('Y-m-d')) $fallo('Clave vencida.', 403);
    limite_api('k:' . $k['id'], 120, 1);
    $ult = strtotime($k['ultimo'] ?? '') ?: 0; $L[$ix]['usos'] = (int) ($k['usos'] ?? 0) + 1;
    if (time() - $ult > 60) { $L[$ix]['ultimo'] = gmdate('c'); api_claves_guardar($L); }
    $al = $k['alcances']; $need = function ($a) use ($al) { if (!in_array($a, $al, true)) responder(['error' => 'permiso', 'mensaje' => 'La clave no tiene el permiso «' . $a . '».'], 403); };
    if ($mt !== 'GET') {
        if (!in_array('escritura', $al, true)) responder(['error' => 'permiso', 'mensaje' => 'La clave no tiene el permiso «escritura».'], 403);
        $need('servicios'); api_escribir($mt, $p, $k); 
    }
    if ($p === 'ping') responder(['ok' => true, 'clave' => $k['nombre'], 'permisos' => $al, 'hora' => gmdate('c'), 'version' => 'v1']);
    $need('servicios');
    if ($p === 'resumen') { // 1.6.70: conteos para el tablero del cliente (solo sus servicios)
        $c = ['en_ruta' => 0, 'detenidos' => 0, 'con_novedad' => 0, 'programados' => 0, 'entregados_hoy' => 0, 'entregados_7d' => 0]; $hoy = gmdate('Y-m-d', time() - 4 * 3600); $l7 = gmdate('c', time() - 7 * 86400);
        foreach (q("SELECT data FROM docs WHERE coll='servicios' AND eliminado=0") as $r) { $s = json_decode($r['data'], true); if (!is_array($s) || !api_srv_permitido($s, $k)) continue; $e = $s['estado'] ?? '';
            if (!empty($s['entregadoEn'])) { if (substr((string) $s['entregadoEn'], 0, 10) >= $hoy) $c['entregados_hoy']++; if ((string) $s['entregadoEn'] >= $l7) $c['entregados_7d']++; continue; }
            if ($e === 'programado') $c['programados']++; elseif ($e === 'detenido') { $c['detenidos']++; $c['en_ruta']++; } elseif ($e === 'novedad') { $c['con_novedad']++; $c['en_ruta']++; } elseif ($e === 'ruta' || !empty($s['inicioRuta'])) $c['en_ruta']++; }
        responder($c + ['hora' => gmdate('c')]);
    }
    if ($p === 'servicios') {
        $est = (string) ($_GET['estado'] ?? 'activos'); $des = (string) ($_GET['desde'] ?? ''); $lim = max(1, min(200, (int) ($_GET['limite'] ?? 50))); $pag = max(1, (int) ($_GET['pagina'] ?? 1));
        $o = []; foreach (q("SELECT path, data FROM docs WHERE coll='servicios' AND eliminado=0") as $r) {
            $s = json_decode($r['data'], true); if (!is_array($s) || !api_srv_permitido($s, $k)) continue;
            $ent = !empty($s['entregadoEn']); $prog = ($s['estado'] ?? '') === 'programado';
            if ($est === 'activos' && ($ent || $prog)) continue; if ($est === 'entregados' && !$ent) continue; if ($est === 'programados' && !$prog) continue;
            if ($des !== '' && strcmp((string) ($s['actualizado'] ?? ''), $des) < 0) continue;
            $o[] = api_srv_salida($s, basename($r['path']), $k);
        }
        usort($o, fn($a, $b) => strcmp((string) $b['actualizado'], (string) $a['actualizado']));
        responder(['total' => count($o), 'pagina' => $pag, 'limite' => $lim, 'servicios' => array_slice($o, ($pag - 1) * $lim, $lim)]);
    }
    $id = trim((string) ($_GET['id'] ?? '')); if ($id === '' || strlen($id) > 120) err('Indique el parámetro id.');
    $f = api_srv_buscar($id, $k); if (!$f) responder(['error' => 'no_encontrado', 'mensaje' => 'Servicio no encontrado.'], 404);
    [$sid, $s] = $f;
    if ($p === 'servicio') { $o = api_srv_salida($s, $sid, $k, true); if (in_array('reportes', $al, true)) $o['reportes'] = api_reportes($sid, 50); responder($o); }
    if ($p === 'reportes') { $need('reportes'); responder(['servicio' => $sid, 'reportes' => api_reportes($sid, 200)]); }
    if ($p === 'ubicacion') { $need('ubicacion'); $o = api_srv_salida($s, $sid, $k); responder(['servicio' => $sid, 'numero' => $o['numero'], 'placa' => $o['placa'], 'estado' => $o['estado'], 'gps' => $o['gps'] ?? null]); }
    err('Recurso no encontrado. Recursos: ping, servicios, servicio, reportes, ubicacion, openapi.', 404);
}

/* Escritura: crear servicios programados y editarlos mientras sigan programados. El sistema de sala los ve de inmediato. */
function api_escribir(string $mt, string $p, array $k): void {
    $in = entrada(); $T = gmdate('c');
    $t = function ($v, $n = 120) { return mb_substr(trim(strip_tags((string) $v)), 0, $n); };
    $campos = function (array $in) use ($t) {
        $o = [];
        foreach (['cliente' => 120, 'origen' => 120, 'destino' => 120, 'carga' => 200, 'placa' => 12, 'marca' => 60, 'numero' => 40] as $c => $n) if (array_key_exists($c, $in)) $o[$c] = $t($in[$c], $n);
        if (isset($o['placa'])) $o['placa'] = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $o['placa']));
        if (array_key_exists('precintos', $in)) { $pr = []; foreach ((array) $in['precintos'] as $x) { $x = $t($x, 30); if ($x !== '') $pr[] = $x; } $o['precintos'] = array_slice($pr, 0, 30); $o['precintosN'] = $o['precintos']; }
        if (isset($in['frecuencia'])) $o['frecuencia'] = max(5, min(240, (int) $in['frecuencia']));
        if (isset($in['conductor']) && is_array($in['conductor'])) $o['conductor'] = ['nombre' => $t($in['conductor']['nombre'] ?? '', 80), 'tel' => $t($in['conductor']['tel'] ?? '', 30), 'cedula' => $t($in['conductor']['cedula'] ?? '', 20)];
        return $o;
    };
    $permitido = function (string $cli) use ($k) { if (empty($k['clientes'])) return true; foreach ($k['clientes'] as $x) if ($cli !== '' && api_norm($x) === api_norm($cli)) return true; return false; };
    if ($mt === 'POST' && $p === 'servicios') {
        $o = $campos($in);
        foreach (['cliente', 'origen', 'destino', 'placa'] as $c) if (empty($o[$c])) err('Falta el campo «' . $c . '».');
        if (!$permitido($o['cliente'])) responder(['error' => 'permiso', 'mensaje' => 'La clave no puede crear servicios para ese cliente.'], 403);
        limite_api('esc:' . $k['id'], 60, 60);
        $id = nuevo_id(); $num = $o['numero'] ?? '';
        if ($num === '') $num = 'API-' . gmdate('ymd') . '-' . strtoupper(substr($id, 0, 4));
        $dup = q1("SELECT path FROM docs WHERE coll='servicios' AND eliminado=0 AND data LIKE ?", ['%"numero":' . json_encode($num, JSON_UNESCAPED_UNICODE) . '%']);
        if ($dup) responder(['error' => 'duplicado', 'mensaje' => 'Ya existe un servicio con ese número.'], 409);
        $s = $o + ['carga' => '', 'precintos' => [], 'precintosN' => [], 'frecuencia' => 30, 'conductor' => new stdClass()];
        $s += ['numero' => $num, 'estado' => 'programado', 'ubicacion' => '', 'escolta' => new stdClass(), 'sinEscolta' => true, 'correos' => [], 'creado' => $T, 'actualizado' => $T, 'creadoNombre' => 'API: ' . $k['nombre'], 'origenApi' => $k['id']];
        db()->beginTransaction();
        try { doc_put('servicios/' . $id, $s, 'api:' . $k['id']); db()->commit(); } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); throw $e; }
        auditar('api_servicio_creado', $num . ' · ' . $k['nombre'], null);
        responder(['ok' => true, 'id' => $id, 'numero' => $num, 'estado' => 'programado'], 201);
    }
    if (in_array($mt, ['PUT', 'PATCH', 'POST'], true) && $p === 'servicio') {
        $id = trim((string) ($_GET['id'] ?? '')); if ($id === '') err('Indique el parámetro id.');
        $f = api_srv_buscar($id, $k); if (!$f) responder(['error' => 'no_encontrado', 'mensaje' => 'Servicio no encontrado.'], 404);
        [$sid, $s] = $f;
        if (($s['estado'] ?? '') !== 'programado' || !empty($s['entregadoEn'])) responder(['error' => 'conflicto', 'mensaje' => 'Solo se pueden editar servicios programados (aún sin iniciar ruta).'], 409);
        $o = $campos($in); unset($o['numero']); if (!$o) err('No hay campos para cambiar.');
        if (isset($o['cliente']) && !$permitido($o['cliente'])) responder(['error' => 'permiso', 'mensaje' => 'La clave no puede asignar ese cliente.'], 403);
        foreach (['cliente', 'origen', 'destino', 'placa'] as $c) if (isset($o[$c]) && $o[$c] === '') err('El campo «' . $c . '» no puede quedar vacío.');
        $s = array_merge($s, $o); $s['actualizado'] = $T;
        db()->beginTransaction();
        try { doc_put('servicios/' . $sid, $s, 'api:' . $k['id']); db()->commit(); } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); throw $e; }
        auditar('api_servicio_editado', ($s['numero'] ?? $sid) . ' · ' . $k['nombre'], null);
        responder(['ok' => true, 'id' => $sid, 'numero' => $s['numero'] ?? '']);
    }
    err('Recurso no encontrado para escribir. Use POST servicios o PUT servicio&id=.', 404);
}
function limite_api(string $clave, int $max, int $min): void {
    $k = 'lim:' . substr(hash('sha256', 'api:' . $clave), 0, 36); $t = ahora_ms(); $v = $min * 60000;
    $r = ajuste($k); $d = $r ? json_decode($r, true) : null; if (!$d || $t - $d['desde'] > $v) $d = ['desde' => $t, 'n' => 0];
    $d['n']++; ajuste_guardar($k, json_encode($d));
    if ($d['n'] > $max) { $f = max(1, (int) ceil(($v - ($t - $d['desde'])) / 1000)); header('Retry-After: ' . $f); responder(['error' => 'limite', 'mensaje' => "Demasiadas peticiones. Reintente en $f s."], 429); }
}

/* ---------------- Webhooks ---------------- */
function webhook_enviar(array $k, string $evento, array $datos): array {
    $w = $k['webhook'] ?? []; if (empty($w['url']) || !function_exists('curl_init')) return [false, 0];
    // 1.7.5: se vuelve a revisar al enviar (no solo al guardar) y curl usa la IP revisada
    $fija = (strtolower((string) parse_url((string) $w['url'], PHP_URL_SCHEME)) === 'https') ? url_ip_fija($w['url'], true) : null; if ($fija === null) return [false, 0];
    $body = json_encode(['evento' => $evento, 't' => gmdate('c'), 'datos' => $datos], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $firma = 'sha256=' . hash_hmac('sha256', $body, (string) ($w['secreto'] ?? ''));
    $ch = curl_init($w['url']);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'User-Agent: Custodiapp-Webhook/1', 'X-Custodiapp-Evento: ' . $evento, 'X-Custodiapp-Firma: ' . $firma]]);
    if (defined('CURLOPT_PROTOCOLS')) curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
    if ($fija) curl_setopt($ch, CURLOPT_RESOLVE, $fija);
    curl_exec($ch); $cod = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); if (PHP_VERSION_ID < 80000) curl_close($ch); /* 1.8.6: obsoleta en PHP 8.5, sin efecto desde PHP 8 */
    return [$cod >= 200 && $cod < 300, $cod];
}
$GLOBALS['__wh_cola'] = [];
// Se llama desde doc_put: detecta cambios de estado, reportes nuevos y entregas de servicios
function webhook_hook(string $path, $data): void {
    if ($data === null || !preg_match('#^servicios/([A-Za-z0-9_\-]+)(?:/reportes/([A-Za-z0-9_\-]+))?$#', $path, $m)) return;
    static $L = null; if ($L === null) { try { $L = array_values(array_filter(api_claves_leer(), fn($k) => !empty($k['activo']) && !empty($k['webhook']['url']))); } catch (Throwable $e) { $L = []; } }
    if (!$L) return;
    try {
        if (isset($m[2])) {
            if (q1('SELECT path FROM docs WHERE path=? AND eliminado=0', [$path])) return; // solo reportes nuevos
            $s = doc_get('servicios/' . $m[1]); if (!is_array($s)) return;
            $ev = 'reporte.nuevo'; $dat = ['servicio' => $m[1], 'numero' => $s['numero'] ?? '', 'reporte' => ['fecha' => $data['t'] ?? '', 'ubicacion' => $data['ubicacion'] ?? '', 'estado' => $data['estado'] ?? '', 'novedad' => $data['novedadTipo'] ?? '', 'detalle' => $data['novedad'] ?? '']];
            webhook_encolar($L, $ev, $dat, $s);
        } else {
            $old = doc_get($path); if (!is_array($old) || !is_array($data)) return;
            $e0 = !empty($old['entregadoEn']) ? 'entregado' : ($old['estado'] ?? ''); $e1 = !empty($data['entregadoEn']) ? 'entregado' : ($data['estado'] ?? '');
            if ($e0 === $e1) return;
            $dat = ['servicio' => $m[1], 'numero' => $data['numero'] ?? '', 'cliente' => $data['cliente'] ?? '', 'placa' => $data['placa'] ?? '', 'estadoAnterior' => $e0, 'estado' => $e1, 'ubicacion' => $data['ubicacion'] ?? ''];
            webhook_encolar($L, 'servicio.estado', $dat, $data);
            if ($e1 === 'entregado') webhook_encolar($L, 'servicio.entregado', $dat, $data);
        }
    } catch (Throwable $e) {}
}
function webhook_encolar(array $L, string $ev, array $dat, array $s): void {
    foreach ($L as $k) {
        if (!in_array($ev, $k['webhook']['eventos'] ?? API_EVENTOS, true) || !api_srv_permitido($s, $k)) continue;
        $GLOBALS['__wh_cola'][] = [$k['id'], $ev, $dat];
    }
    static $reg = false; if ($reg || !$GLOBALS['__wh_cola']) return; $reg = true;
    register_shutdown_function(function () {
        if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
        try {
            $L = []; foreach (api_claves_leer() as $k) $L[$k['id']] = $k; $est = [];
            foreach ($GLOBALS['__wh_cola'] as [$kid, $ev, $dat]) { if (!isset($L[$kid])) continue; [$ok, $cod] = webhook_enviar($L[$kid], $ev, $dat); $est[$kid] = ($ok ? 'OK ' : 'Error ') . $cod . ' · ' . gmdate('c'); }
            if ($est) { $T = api_claves_leer(); foreach ($T as &$k) if (isset($est[$k['id']])) $k['webhook']['ultimoEstado'] = $est[$k['id']]; unset($k); api_claves_guardar($T); }
        } catch (Throwable $e) {}
    });
}
