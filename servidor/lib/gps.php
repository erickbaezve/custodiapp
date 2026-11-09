<?php
/* GPS de marca blanca. Un solo punto de entrada para:
   - OwnTracks (modo HTTP): POST JSON {_type:"location", lat, lon, tst, vel (km/h)}, usuario/clave por HTTP Basic.
   - Traccar Client (protocolo OsmAnd): ?id=IDENTIFICADOR&lat=..&lon=..&timestamp=..&speed=(nudos)&k=CLAVE
   - Pasarelas para equipos Teltonika / Concox (Traccar servidor «forward», flespi, webhooks):
     JSON {imei, lat, lon, t, speed} o el formato de reenvío de Traccar {device:{uniqueId}, position:{...}}.
   Los receptores TCP/UDP nativos (Codec 8 de Teltonika, GT06 de Concox) necesitan un proceso permanente en un VPS:
   se recomienda Traccar servidor como receptor y reenviar aquí por HTTP (ver docs/GPS.md). */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/docs.php';
require_once __DIR__ . '/seguridad.php';

function gps_clave_ok($disp, $clave) { return $disp && !empty($disp['clave_hash']) && hash_equals($disp['clave_hash'], hash('sha256', 'gps:' . (string) $clave)); }

// Normaliza cualquiera de los formatos a [id, clave, lat, lon, t(ms), vel(km/h), rumbo, alt, evento]
function gps_leer() {
    $raw = file_get_contents('php://input'); $j = json_decode((string) $raw, true); $g = $_GET + $_POST;
    $user = $_SERVER['PHP_AUTH_USER'] ?? ''; $pass = $_SERVER['PHP_AUTH_PW'] ?? '';
    if (!$user && preg_match('/^Basic\s+(.+)$/i', $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '', $m)) { $p = explode(':', (string) base64_decode($m[1]), 2); $user = $p[0] ?? ''; $pass = $p[1] ?? ''; }
    if (is_array($j) && ($j['_type'] ?? '') !== '') { // OwnTracks
        if ($j['_type'] !== 'location') return ['ignorar' => true];
        return ['id' => $user ?: ($_SERVER['HTTP_X_LIMIT_D'] ?? ''), 'clave' => $pass ?: ($g['k'] ?? ''), 'lat' => $j['lat'] ?? null, 'lon' => $j['lon'] ?? null, 't' => isset($j['tst']) ? (int) $j['tst'] * 1000 : ahora_ms(), 'vel' => isset($j['vel']) ? (float) $j['vel'] : null, 'rumbo' => $j['cog'] ?? null, 'alt' => $j['alt'] ?? null, 'evento' => $j['t'] ?? null, 'fuente' => 'owntracks'];
    }
    if (is_array($j) && isset($j['position'])) { // Traccar servidor (forward)
        $p = $j['position']; $t = strtotime((string) ($p['fixTime'] ?? $p['deviceTime'] ?? 'now'));
        return ['id' => $j['device']['uniqueId'] ?? '', 'clave' => $g['k'] ?? $pass, 'lat' => $p['latitude'] ?? null, 'lon' => $p['longitude'] ?? null, 't' => $t ? $t * 1000 : ahora_ms(), 'vel' => isset($p['speed']) ? round($p['speed'] * 1.852, 1) : null, 'rumbo' => $p['course'] ?? null, 'alt' => $p['altitude'] ?? null, 'evento' => $j['event']['type'] ?? null, 'fuente' => 'traccar'];
    }
    if (is_array($j) && isset($j['imei'])) { // webhook genérico
        return ['id' => $j['imei'], 'clave' => $g['k'] ?? ($j['clave'] ?? $pass), 'lat' => $j['lat'] ?? null, 'lon' => $j['lon'] ?? null, 't' => isset($j['t']) ? (is_numeric($j['t']) ? (int) $j['t'] * ((int) $j['t'] < 1e11 ? 1000 : 1) : (strtotime($j['t']) ?: time()) * 1000) : ahora_ms(), 'vel' => $j['speed'] ?? $j['vel'] ?? $j['velocidad'] ?? null, 'rumbo' => $j['course'] ?? null, 'alt' => $j['alt'] ?? null, 'evento' => $j['evento'] ?? null, 'fuente' => 'webhook'];
    }
    // Traccar Client / OsmAnd (parámetros en la URL o formulario)
    if (isset($g['lat'], $g['lon']) || isset($g['location'])) {
        $lat = $g['lat'] ?? null; $lon = $g['lon'] ?? null;
        if (isset($g['location'])) { $ll = explode(',', (string) $g['location']); $lat = $ll[0] ?? null; $lon = $ll[1] ?? null; }
        $ts = $g['timestamp'] ?? ''; $t = is_numeric($ts) ? (int) $ts * ((int) $ts < 1e11 ? 1000 : 1) : ((strtotime((string) $ts) ?: time()) * 1000);
        return ['id' => $g['id'] ?? $g['deviceid'] ?? '', 'clave' => $g['k'] ?? $pass, 'lat' => $lat, 'lon' => $lon, 't' => $t, 'vel' => isset($g['kmh']) ? round((float) $g['kmh'], 1) : (isset($g['ms']) ? round((float) $g['ms'] * 3.6, 1) : (isset($g['speed']) ? round((float) $g['speed'] * 1.852, 1) : null)), 'rumbo' => $g['bearing'] ?? null, 'alt' => $g['altitude'] ?? null, 'evento' => $g['event'] ?? null, 'fuente' => 'traccar-client'];
    }
    return null;
}

function gps_recibir() {
    $p = gps_leer();
    if ($p === null) return [400, 'Formato no reconocido'];
    if (!empty($p['ignorar'])) return [200, '[]'];
    $id = preg_replace('/[^A-Za-z0-9_.:-]/', '', (string) $p['id']);
    $lat = (float) $p['lat']; $lon = (float) $p['lon'];
    if ($id === '' || !is_numeric($p['lat']) || !is_numeric($p['lon']) || abs($lat) > 90 || abs($lon) > 180 || ($lat == 0 && $lon == 0)) return [400, 'Datos incompletos'];
    $d = q1('SELECT * FROM gps_dispositivos WHERE imei=? AND activo=1', [$id]);
    if (!gps_clave_ok($d, $p['clave'])) { auditar('gps_rechazado', $id, null, 'aviso'); return [401, 'Dispositivo o clave no válidos']; }
    $t = min((int) $p['t'], ahora_ms() + 60000); $vel = $p['vel'] !== null ? round((float) $p['vel'], 1) : null;
    esquema_gps_asig(); $iv = max(1, min(60, (int) ($d['intervalo'] ?? 15) ?: 15)); $ult = (int) (q1('SELECT MAX(t) AS m FROM gps_posiciones WHERE imei=?', [$id])['m'] ?? 0);
    if ($ult && abs($t - $ult) < $iv * 48000 && empty($p['evento'])) { q('UPDATE gps_dispositivos SET ultimo=?, lat=?, lon=?, vel=? WHERE imei=?', [$t, $lat, $lon, $vel, $id]); return [200, '[]']; } // el recorrido guarda un punto por intervalo configurado (80 %)
    q('INSERT INTO gps_posiciones (imei, t, recibido, lat, lon, vel, rumbo, alt, evento, fuente) VALUES (?,?,?,?,?,?,?,?,?,?)', [$id, $t, ahora_ms(), $lat, $lon, $vel, $p['rumbo'], $p['alt'], $p['evento'] ? mb_substr((string) $p['evento'], 0, 40) : null, $p['fuente']]);
    q('UPDATE gps_dispositivos SET ultimo=?, lat=?, lon=?, vel=? WHERE imei=?', [$t, $lat, $lon, $vel, $id]);
    gps_actualizar_servicio($d, $lat, $lon, $vel, $t, $p['fuente']);
    return [200, '[]'];
}

// Refleja la posición en el servicio en curso del vehículo (como máximo cada 2 minutos, para no saturar la sincronización)
function gps_actualizar_servicio($d, $lat, $lon, $vel, $t, $fuente) {
    $sid = (string) ($d['servicio_id'] ?? ''); $s = $sid ? doc_get('servicios/' . $sid) : null;
    if ((!$s || ($s['estado'] ?? '') === 'entregado') && !empty($d['placa'])) {
        $s = null; $pl = strtoupper(preg_replace('/\s+/', '', (string) $d['placa']));
        foreach (q("SELECT path, data FROM docs WHERE coll='servicios' AND eliminado=0 AND data LIKE ?", ['%"placa":"' . $pl . '"%'])->fetchAll() as $r) {
            $x = json_decode($r['data'], true); if (($x['estado'] ?? '') !== 'entregado' && ($x['estado'] ?? '') !== 'programado') { $s = $x; $sid = substr($r['path'], 10); break; }
        }
    }
    // Equipo asignado a una persona: se busca el servicio activo de ese chofer (por cédula) o custodio
    if ((!$s || ($s['estado'] ?? '') === 'entregado') && !empty($d['asig_tipo']) && !empty($d['asig_id'])) {
        $s = null; $ced = '';
        if ($d['asig_tipo'] === 'chofer') { $c = doc_get('conductores/' . $d['asig_id']) ?: []; $ced = preg_replace('/\D/', '', (string) ($c['cedula'] ?? '')); }
        foreach (q("SELECT path, data FROM docs WHERE coll='servicios' AND eliminado=0")->fetchAll() as $r) {
            $x = json_decode($r['data'], true); $e = $x['estado'] ?? '';
            if ($e === 'entregado' || $e === 'programado') continue;
            $ok = $d['asig_tipo'] === 'custodio' ? (($x['escolta']['escId'] ?? '') === $d['asig_id']) : ($ced !== '' && preg_replace('/\D/', '', (string) ($x['conductor']['cedula'] ?? '')) === $ced);
            if ($ok) { $s = $x; $sid = substr($r['path'], 10); break; }
        }
    }
    if (!$s || !$sid) return;
    $prev = $s['gpsVivo']['ms'] ?? 0;
    if ($t - $prev < 840000) return; // la posición en vivo del servicio se renueva cada ~15 min (el recorrido completo queda en gps_posiciones)
    doc_put('servicios/' . $sid, merge_update(json_decode(json_encode($s)), ['gpsVivo' => ['coords' => round($lat, 6) . ',' . round($lon, 6), 'vel' => $vel, 'ms' => $t, 't' => gmdate('c', (int) ($t / 1000)), 'fuente' => $fuente, 'quien' => !empty($d['asig_tipo']) ? (($d['asig_tipo'] === 'chofer' ? 'Chofer ' : 'Custodio ') . ($d['asig_nombre'] ?? '')) : '', 'disp' => $d['nombre'] ?: $d['imei']]]), 'gps');
}

function esquema_gps_asig() { static $h = false; if ($h) return; $h = true; foreach (['asig_tipo VARCHAR(12)', 'asig_id VARCHAR(80)', 'asig_nombre VARCHAR(120)', 'plataforma VARCHAR(80)', 'url_externa VARCHAR(500)', 'intervalo INT'] as $c) { try { db()->exec('ALTER TABLE gps_dispositivos ADD COLUMN ' . $c . ' NULL'); } catch (Throwable $e) {} } }
