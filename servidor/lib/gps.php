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
/* 1.9.63: telemetría de los rastreadores (cuando se instalen): encendido, combustible, temperatura, puerta, batería, odómetro y alarma.
   Se leen los nombres habituales de Traccar (attributes), OsmAnd/Traccar Client y de un webhook genérico («telemetria» o campos sueltos). */
/* Rangos por sensor: [mínimo, máximo] y unidad. Combustible y batería en %, temperatura de un termógrafo de carga en °C, odómetro en km. */
const GPS_RANGOS = ['comb' => [0, 100, '%'], 'temp' => [-50, 90, '°C'], 'bat' => [0, 100, '%'], 'odo' => [0, 3000000, 'km']];
function gps_rangos() { static $c = null; if ($c !== null) return $c; $c = []; $aj = [];
    try { $aj = json_decode((string) ajuste('gps_rangos', ''), true) ?: []; } catch (Throwable $e) {}
    foreach (GPS_RANGOS as $k => $d) { $x = $aj[$k] ?? null; $c[$k] = is_array($x) && is_numeric($x[0] ?? null) && is_numeric($x[1] ?? null) && $x[0] < $x[1] ? [(float) $x[0], (float) $x[1]] : [$d[0], $d[1]]; }
    return $c; }
function gps_telem($a) {
    if (!is_array($a)) return null; $o = []; $b = fn($v) => in_array(strtolower((string) $v), ['1', 'true', 'on', 'si', 'sí', 'yes', 'abierta', 'open'], true);
    foreach (['ignition', 'ign', 'encendido', 'motor'] as $k) if (isset($a[$k]) && $a[$k] !== '') { $o['ign'] = $b($a[$k]); break; }
    foreach (['fuel', 'fuelLevel', 'combustible', 'fuel1'] as $k) if (isset($a[$k]) && is_numeric($a[$k])) { $o['comb'] = round((float) $a[$k], 1); break; }
    foreach (['temp1', 'temperature', 'temp', 'temperatura', 'deviceTemp'] as $k) if (isset($a[$k]) && is_numeric($a[$k])) { $o['temp'] = round((float) $a[$k], 1); break; }
    foreach (['door', 'door1', 'puerta'] as $k) if (isset($a[$k]) && $a[$k] !== '') { $o['puerta'] = $b($a[$k]); break; }
    foreach (['batteryLevel', 'batt', 'bateria'] as $k) if (isset($a[$k]) && is_numeric($a[$k])) { $v = (float) $a[$k]; $o['bat'] = $v <= 1 && $k !== 'batteryLevel' ? round($v * 100) : round($v); break; }
    foreach (['totalDistance', 'odometer', 'odometro', 'odo'] as $k) if (isset($a[$k]) && is_numeric($a[$k])) { $v = (float) $a[$k]; $o['odo'] = (int) round($k === 'totalDistance' || $v > 5e6 ? $v / 1000 : $v); break; }
    foreach (['alarm', 'alarma'] as $k) if (!empty($a[$k]) && is_scalar($a[$k])) { $o['alarma'] = mb_substr((string) $a[$k], 0, 40); break; }
    /* 1.9.66 (auditoría GPS-03): valores físicamente imposibles se descartan (no se guardan ni avisan).
       1.9.68 (auditoría 6.1): rangos por tipo de sensor, ajustables por instalación (ajuste «gps_rangos») cuando cambie el hardware;
       la unidad se revisa: combustible y batería en %, temperatura en °C, odómetro en km. Lo descartado queda en $desc para la auditoría. */
    $desc = [];
    foreach (gps_rangos() as $k => [$mn, $mx]) if (isset($o[$k]) && (!is_finite((float) $o[$k]) || $o[$k] < $mn || $o[$k] > $mx)) { $desc[$k] = $o[$k]; unset($o[$k]); }
    if ($desc) $o['_desc'] = $desc;
    return $o ?: null;
}
/* 1.9.66 (auditoría GPS-03): ¿la nueva lectura del odómetro es creíble frente a la última aceptada? No puede retroceder ni subir más de
   lo que un camión recorre a 150 km/h en el tiempo transcurrido (más 5 km de margen). Devuelve [aceptada, motivo] */
/* 1.9.68 (auditoría 6.1): el tiempo es el de la MEDICIÓN del equipo (no el de llegada al servidor) y una desconexión larga no abre la
   puerta a cualquier salto: hasta 10 h se admite 150 km/h; después, 62,5 km/h de promedio (1.500 km por día, dos choferes turnándose). */
function gps_odo_max_km($h) { $h = max(0, (float) $h); return 5 + ($h <= 10 ? 150 * $h : 1500 + 62.5 * ($h - 10)); }
function gps_odo_creible($ant, $odo, $msAnt, $msNuevo) {
    if ($ant === null || $ant === '' || !$msAnt) return [true, ''];
    $ant = (float) $ant; if ($odo < $ant) return [false, 'retroceso del odómetro (' . $ant . ' → ' . $odo . ' km)'];
    $h = max(0, ($msNuevo - (int) $msAnt) / 3600000); $max = gps_odo_max_km($h);
    return ($odo - $ant) <= $max ? [true, ''] : [false, 'salto imposible del odómetro (+' . round($odo - $ant) . ' km en ' . round($h, 1) . ' h)'];
}
function gps_leer() {
    $raw = file_get_contents('php://input'); $j = json_decode((string) $raw, true); $g = $_GET + $_POST;
    $user = $_SERVER['PHP_AUTH_USER'] ?? ''; $pass = $_SERVER['PHP_AUTH_PW'] ?? '';
    if (!$user && preg_match('/^Basic\s+(.+)$/i', $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '', $m)) { $p = explode(':', (string) base64_decode($m[1]), 2); $user = $p[0] ?? ''; $pass = $p[1] ?? ''; }
    if (is_array($j) && ($j['_type'] ?? '') !== '') { // OwnTracks
        if ($j['_type'] !== 'location') return ['ignorar' => true];
        return ['id' => $user ?: ($_SERVER['HTTP_X_LIMIT_D'] ?? ''), 'clave' => $pass ?: ($g['k'] ?? ''), 'lat' => $j['lat'] ?? null, 'lon' => $j['lon'] ?? null, 't' => isset($j['tst']) ? (int) $j['tst'] * 1000 : ahora_ms(), 'vel' => isset($j['vel']) ? (float) $j['vel'] : null, 'rumbo' => $j['cog'] ?? null, 'alt' => $j['alt'] ?? null, 'evento' => $j['t'] ?? null, 'fuente' => 'owntracks', 'tel' => gps_telem(['batt' => $j['batt'] ?? null])];
    }
    if (is_array($j) && isset($j['position'])) { // Traccar servidor (forward)
        $p = $j['position']; $t = strtotime((string) ($p['fixTime'] ?? $p['deviceTime'] ?? 'now'));
        return ['id' => $j['device']['uniqueId'] ?? '', 'clave' => $g['k'] ?? $pass, 'lat' => $p['latitude'] ?? null, 'lon' => $p['longitude'] ?? null, 't' => $t ? $t * 1000 : ahora_ms(), 'vel' => isset($p['speed']) ? round($p['speed'] * 1.852, 1) : null, 'rumbo' => $p['course'] ?? null, 'alt' => $p['altitude'] ?? null, 'evento' => $j['event']['type'] ?? null, 'fuente' => 'traccar', 'tel' => gps_telem((array) ($p['attributes'] ?? []))];
    }
    if (is_array($j) && isset($j['imei'])) { // webhook genérico
        return ['id' => $j['imei'], 'clave' => $g['k'] ?? ($j['clave'] ?? $pass), 'lat' => $j['lat'] ?? null, 'lon' => $j['lon'] ?? null, 't' => isset($j['t']) ? (is_numeric($j['t']) ? (int) $j['t'] * ((int) $j['t'] < 1e11 ? 1000 : 1) : (strtotime($j['t']) ?: time()) * 1000) : ahora_ms(), 'vel' => $j['speed'] ?? $j['vel'] ?? $j['velocidad'] ?? null, 'rumbo' => $j['course'] ?? null, 'alt' => $j['alt'] ?? null, 'evento' => $j['evento'] ?? null, 'fuente' => 'webhook', 'tel' => gps_telem(is_array($j['telemetria'] ?? null) ? $j['telemetria'] : $j)];
    }
    // Traccar Client / OsmAnd (parámetros en la URL o formulario)
    if (isset($g['lat'], $g['lon']) || isset($g['location'])) {
        $lat = $g['lat'] ?? null; $lon = $g['lon'] ?? null;
        if (isset($g['location'])) { $ll = explode(',', (string) $g['location']); $lat = $ll[0] ?? null; $lon = $ll[1] ?? null; }
        $ts = $g['timestamp'] ?? ''; $t = is_numeric($ts) ? (int) $ts * ((int) $ts < 1e11 ? 1000 : 1) : ((strtotime((string) $ts) ?: time()) * 1000);
        return ['id' => $g['id'] ?? $g['deviceid'] ?? '', 'clave' => $g['k'] ?? $pass, 'lat' => $lat, 'lon' => $lon, 't' => $t, 'vel' => isset($g['kmh']) ? round((float) $g['kmh'], 1) : (isset($g['ms']) ? round((float) $g['ms'] * 3.6, 1) : (isset($g['speed']) ? round((float) $g['speed'] * 1.852, 1) : null)), 'rumbo' => $g['bearing'] ?? null, 'alt' => $g['altitude'] ?? null, 'evento' => $g['event'] ?? null, 'fuente' => 'traccar-client', 'tel' => gps_telem($g)];
    }
    return null;
}

/* 1.9.68 (auditoría GPS-04): la clave del equipo puede ir en el encabezado «X-RCC-Clave» o con usuario y clave (Basic), que no quedan en
   los registros de acceso del servidor ni en el historial. «k=» en la dirección se mantiene solo por compatibilidad (Traccar Client y
   OsmAnd no permiten encabezados): cada uso queda anotado por equipo y el coordinador puede apagarlo (ajuste gps_k_url = «no»). */
function gps_clave_encabezado() { $h = (string) ($_SERVER['HTTP_X_RCC_CLAVE'] ?? ''); if ($h !== '') return $h; return (string) ($_SERVER['PHP_AUTH_PW'] ?? (preg_match('/^Basic\s+(.+)$/i', $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '', $m) ? (explode(':', (string) base64_decode($m[1]), 2)[1] ?? '') : '')); }
function gps_recibir() {
    $p = gps_leer();
    if (is_array($p) && empty($p['ignorar'])) { $hc = gps_clave_encabezado(); $ku = isset($_GET['k']) && (string) $_GET['k'] !== '';
        if ($hc !== '') { $p['clave'] = $hc; $ku = false; }
        if ($ku) { if (ajuste('gps_k_url', 'si') === 'no') return [401, 'La clave en la dirección (k=) está desactivada: envíela en el encabezado X-RCC-Clave o con usuario y clave'];
            $kid = preg_replace('/[^A-Za-z0-9_.:-]/', '', (string) ($p['id'] ?? '')); if ($kid !== '') { $kk = 'gpsk:' . substr($kid, 0, 60); if (ahora_ms() - (int) ajuste($kk, 0) > 3600000) ajuste_guardar($kk, (string) ahora_ms()); } } }
    if ($p === null) return [400, 'Formato no reconocido'];
    if (!empty($p['ignorar'])) return [200, '[]'];
    $id = preg_replace('/[^A-Za-z0-9_.:-]/', '', (string) $p['id']);
    $lat = (float) $p['lat']; $lon = (float) $p['lon'];
    if ($id === '' || !is_numeric($p['lat']) || !is_numeric($p['lon']) || abs($lat) > 90 || abs($lon) > 180 || ($lat == 0 && $lon == 0)) return [400, 'Datos incompletos'];
    $d = q1('SELECT * FROM gps_dispositivos WHERE imei=? AND activo=1', [$id]);
    if (!gps_clave_ok($d, $p['clave'])) { auditar('gps_rechazado', $id, null, 'aviso'); return [401, 'Dispositivo o clave no válidos']; }
    return gps_punto($d, $id, $lat, $lon, $p);
}
// 1.6.87: guarda un punto ya verificado (lo usan el receptor HTTP y el de SMS)
function gps_punto($d, $id, $lat, $lon, $p) {
    $t = min((int) $p['t'], ahora_ms() + 60000); $vel = ($p['vel'] ?? null) !== null ? round((float) $p['vel'], 1) : null; $p += ['rumbo' => null, 'alt' => null, 'evento' => null, 'fuente' => 'webhook'];
    esquema_gps_asig(); $iv = max(1, min(60, (int) ($d['intervalo'] ?? 15) ?: 15)); $ult = (int) (q1('SELECT MAX(t) AS m FROM gps_posiciones WHERE imei=?', [$id])['m'] ?? 0);
    /* 1.9.66 (auditoría GPS-02): la posición actual solo avanza en el tiempo. Un punto atrasado (el equipo vuelve a tener señal y manda lo
       pendiente) se guarda en el recorrido, pero no hace retroceder la ubicación del equipo ni la del servicio. */
    /* 1.9.68 (auditoría 2.2): la decisión de avanzar se toma en la propia sentencia UPDATE (atómica), no con lo leído antes: dos
       peticiones simultáneas ya no pueden dejar la posición vieja encima de la nueva. Empate de hora: gana la primera que llegó
       (la otra queda en el recorrido). Telemetría y servicio solo se tocan si la base aceptó este punto como el más reciente. */
    $avanza = fn() => q('UPDATE gps_dispositivos SET ultimo=?, lat=?, lon=?, vel=? WHERE imei=? AND (ultimo IS NULL OR ultimo < ?)', [$t, $lat, $lon, $vel, $id, $t])->rowCount() > 0;
    if ($ult && abs($t - $ult) < $iv * 48000 && empty($p['evento']) && empty($p['tel']['alarma'])) { if ($avanza()) gps_telem_guardar($d, $id, $p['tel'] ?? null, $t); return [200, '[]']; } // el recorrido guarda un punto por intervalo configurado (80 %)
    q('INSERT INTO gps_posiciones (imei, t, recibido, lat, lon, vel, rumbo, alt, evento, fuente) VALUES (?,?,?,?,?,?,?,?,?,?)', [$id, $t, ahora_ms(), $lat, $lon, $vel, $p['rumbo'], $p['alt'], $p['evento'] ? mb_substr((string) $p['evento'], 0, 40) : null, $p['fuente']]);
    if (!$avanza()) return [200, '[]']; // punto histórico o empate: queda en el recorrido y nada más
    $d['_tel'] = gps_telem_guardar($d, $id, $p['tel'] ?? null, $t);
    gps_actualizar_servicio($d, $lat, $lon, $vel, $t, $p['fuente']);
    return [200, '[]'];
}

// Refleja la posición en el servicio en curso del vehículo (como máximo cada 2 minutos, para no saturar la sincronización)
/* 1.9.63: guarda la última telemetría del equipo, pasa el odómetro al kilometraje del camión (módulo de flota) y devuelve la telemetría */
function gps_telem_guardar($d, $id, $tel, $tMed = null) {
    if (!$tel) return null; esquema_gps_asig(); esquema_gps_odo();
    /* 1.9.69 (auditoría GPS-05): leer, calcular y escribir la telemetría es UNA transacción con bloqueo (SQLite: BEGIN IMMEDIATE; MySQL:
       FOR UPDATE). Así una lectura GPS que llega mientras el coordinador aprueba un odómetro espera, y después parte de lo aprobado. */
    /* 1.9.71 (auditoría GPS-07/GPS-08): orden ÚNICO de bloqueos en todo el módulo: equipo → anomalías → camión. La auditoría se escribe
       después del commit (no se toma su bloqueo dentro). Si otra petición ya dejó una posición más nueva, la telemetría no se acepta y
       se deshace todo (anomalías y kilometraje incluidos). Reintento limitado ante interbloqueo. */
    $GLOBALS['gps_aud'] = [];
    try {
        $r = db_reintentar(function () use ($d, $id, $tel, $tMed) { $GLOBALS['gps_aud'] = []; $tx = tx_ini();
            try { $r = gps_telem_guardar_tx($d, $id, $tel, $tMed); if ($tx) tx_ok(); return $r; }
            catch (GpsNoAceptada $e) { if ($tx) tx_mal(); $GLOBALS['gps_aud'] = []; return null; } // dentro de una transacción ajena: no se toca el kilometraje
            catch (Throwable $e) { if ($tx) tx_mal(); throw $e; } });
    } finally { foreach ($GLOBALS['gps_aud'] as [$ac, $det]) { try { auditar($ac, $det, null, 'aviso'); } catch (Throwable $e) {} } $GLOBALS['gps_aud'] = []; }
    return $r;
}
class GpsNoAceptada extends RuntimeException {}
function gps_telem_guardar_tx($d, $id, $tel, $tMed) {
    $ahora = ahora_ms(); $tMed = $tMed ? (int) $tMed : $ahora;
    $desc = $tel['_desc'] ?? null; unset($tel['_desc']);
    // se relee la telemetría guardada dentro de la transacción (no la que se leyó al inicio de la petición: otra pudo cambiarla)
    $ant = json_decode((string) (q1('SELECT telem FROM gps_dispositivos WHERE imei=?' . (es_sqlite() ? '' : ' FOR UPDATE'), [$id])['telem'] ?? ''), true) ?: [];
    if ($desc) gps_anomalia_sensor($id, $desc);
    $pl = !empty($d['placa']) ? strtoupper(preg_replace('/\s+/', '', (string) $d['placa'])) : ''; $cam = $pl !== '' ? gps_camion($pl) : null;
    /* 1.9.68 (auditoría 2.1): el odómetro tiene dos valores separados: «odo» es la última lectura VALIDADA (la única que cuenta para el
       kilometraje del camión) y «odoPend» la última recibida que no pasó la validación. Una lectura sospechosa nunca pasa a ser la
       referencia: la siguiente se compara otra vez contra la validada, así que 250.000 y luego 250.001 siguen pendientes hasta que un
       coordinador las apruebe o las rechace (Flota → Lecturas de odómetro por revisar). Cada episodio queda en gps_odo_anomalias. */
    if (isset($tel['odo'])) {
        $odo = (float) $tel['odo']; unset($tel['odo']); $mot = ''; $tVal = (int) ($ant['odoT'] ?? $ant['odoMs'] ?? 0);
        // 1.9.71 (GPS-07): una lectura MEDIDA antes que la validada llega tarde: no cambia nada ni abre una anomalía; queda registrada
        if (isset($ant['odo']) && $ant['odo'] !== '' && $tMed < $tVal) { $GLOBALS['gps_aud'][] = ['gps_odometro_fuera_de_orden', $id . ': ' . (int) $odo . ' km medido ' . round(($tVal - $tMed) / 60000) . ' min antes de la lectura validada (' . (int) $ant['odo'] . ' km); se ignora']; $odo = null; }
        if ($odo === null) {}
        elseif (isset($ant['odo']) && $ant['odo'] !== '') [, $mot] = gps_odo_creible($ant['odo'], $odo, $tVal, $tMed);
        elseif ($cam && ($km0 = (int) ($cam[1]['kmActual'] ?? 0)) > 0) {
            if ($odo - $km0 > 2000) $mot = 'primera lectura muy distinta al kilometraje del camión (' . $km0 . ' → ' . $odo . ' km)';
            elseif ($km0 - $odo > 50) $mot = 'primera lectura menor que el kilometraje del camión (' . $km0 . ' → ' . $odo . ' km)';
        }
        if ($odo === null) {}
        elseif ($mot === '') { $tel['odo'] = (int) round($odo); $tel['odoT'] = $tMed; $tel['odoMs'] = $ahora; $ant = array_diff_key($ant, ['odoPend' => 1]);
            q("UPDATE gps_odo_anomalias SET estado='superada', resuelto_ms=? WHERE imei=? AND estado='pendiente'", [$ahora, $id]); }
        else { $tel['odoPend'] = ['v' => (int) round($odo), 't' => $tMed, 'motivo' => $mot]; gps_odo_pendiente($id, $pl, $ant['odo'] ?? ($cam[1]['kmActual'] ?? null), (int) round($odo), $tMed, $mot);
            $GLOBALS['gps_aud'][] = ['gps_odometro_rechazado', $id . ': ' . $mot]; }
    }
    $nv = array_merge($ant, $tel, ['ms' => $ahora]); if (!isset($tel['alarma'])) unset($nv['alarma']);
    // solo se escribe si este punto sigue siendo la posición actual del equipo (una petición más nueva no se pisa)
    // 1.9.71 (GPS-07): el kilometraje solo cambia si la base ACEPTÓ esta telemetría (rowCount); si no, se deshace todo lo de esta lectura
    $acep = q('UPDATE gps_dispositivos SET telem=? WHERE imei=? AND (ultimo IS NULL OR ultimo <= ?)', [json_encode($nv), $id, $tMed])->rowCount() === 1;
    if (!$acep) throw new GpsNoAceptada('posición más nueva ya registrada');
    if (isset($tel['odo']) && $cam && $tel['odo'] > (int) ($cam[1]['kmActual'] ?? 0)) { $c = $cam[1]; $c['kmActual'] = (int) $tel['odo']; doc_put($cam[0], $c, 'gps'); }
    return $nv;
}
function gps_camion($pl) {
    foreach (q("SELECT path, data FROM docs WHERE coll='camiones' AND eliminado=0")->fetchAll() as $r) { $c = json_decode((string) $r['data'], true);
        if (is_array($c) && strtoupper(preg_replace('/\s+/', '', (string) ($c['placa'] ?? ''))) === $pl) return [$r['path'], $c]; }
    return null;
}
function esquema_gps_odo() { static $h = false; if ($h) return; $h = true; $ai = es_sqlite() ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'BIGINT AUTO_INCREMENT PRIMARY KEY';
    try { db()->exec("CREATE TABLE IF NOT EXISTS gps_odo_anomalias (id $ai, imei VARCHAR(32) NOT NULL, placa VARCHAR(20) NULL, anterior DOUBLE NULL, recibido DOUBLE NOT NULL, ultimo_valor DOUBLE NOT NULL, t_medicion BIGINT NOT NULL, t_ultimo BIGINT NOT NULL, creado BIGINT NOT NULL, n INT NOT NULL DEFAULT 1, motivo VARCHAR(200) NOT NULL, estado VARCHAR(12) NOT NULL DEFAULT 'pendiente', resuelto_por VARCHAR(40) NULL, resuelto_ms BIGINT NULL, nota VARCHAR(200) NULL)" . (es_sqlite() ? '' : ' DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci')); } catch (Throwable $e) {}
    try { db()->exec('CREATE INDEX ' . (es_sqlite() ? 'IF NOT EXISTS ' : '') . 'gps_odo_imei ON gps_odo_anomalias (imei, estado)'); } catch (Throwable $e) {}
    if (ajuste('esq_odo2', '') !== '1') { try { db()->exec('ALTER TABLE gps_odo_anomalias ADD COLUMN valor_aprobado DOUBLE NULL'); } catch (Throwable $e) {} ajuste_guardar('esq_odo2', '1'); } }
/* Un episodio por equipo: mientras siga pendiente, las lecturas siguientes suman al mismo registro (cuántas y la última). */
function gps_odo_pendiente($imei, $placa, $anterior, $v, $tMed, $mot) {
    $p = q1("SELECT id FROM gps_odo_anomalias WHERE imei=? AND estado='pendiente' ORDER BY id DESC LIMIT 1", [$imei]);
    if ($p) q('UPDATE gps_odo_anomalias SET n=n+1, ultimo_valor=?, t_ultimo=?, motivo=? WHERE id=?', [$v, $tMed, mb_substr($mot, 0, 200), $p['id']]);
    else q("INSERT INTO gps_odo_anomalias (imei, placa, anterior, recibido, ultimo_valor, t_medicion, t_ultimo, creado, motivo) VALUES (?,?,?,?,?,?,?,?,?)", [$imei, $placa ?: null, $anterior === null || $anterior === '' ? null : (float) $anterior, $v, $v, $tMed, $tMed, ahora_ms(), mb_substr($mot, 0, 200)]);
}
function gps_odo_lista($todas = false) { esquema_gps_odo();
    return q('SELECT a.*, d.nombre FROM gps_odo_anomalias a LEFT JOIN gps_dispositivos d ON d.imei=a.imei' . ($todas ? '' : " WHERE a.estado='pendiente'") . ' ORDER BY a.id DESC LIMIT 200')->fetchAll(); }
/* El coordinador aprueba (la lectura pasa a ser la validada y al kilometraje del camión) o rechaza (se descarta). Queda quién y cuándo. */
function gps_odo_resolver($id, $aprobar, $uid, $nota = '') { esquema_gps_odo(); esquema_gps_asig();
    /* 1.9.69 (auditoría GPS-05): todo en UNA transacción con bloqueo: se vuelve a leer la anomalía y la telemetría ya bloqueadas, el
       cambio de estado es condicional (solo si sigue «pendiente»: dos coordinadores a la vez → uno gana, el otro recibe el aviso), no se
       aprueba si llegó después una lectura VALIDADA más reciente, y la telemetría se escribe comparando con la leída (no pisa otra). */
    // 1.9.71 (GPS-08): mismo orden de bloqueos que las lecturas GPS: primero el EQUIPO, después la anomalía, al final el camión
    $fu = es_sqlite() ? '' : ' FOR UPDATE'; $im0 = (string) (q1('SELECT imei FROM gps_odo_anomalias WHERE id=?', [(int) $id])['imei'] ?? '');
    if ($im0 === '') throw new RuntimeException('Esa lectura ya no está pendiente.');
    return db_reintentar(function () use ($id, $aprobar, $uid, $nota, $fu, $im0) { $km = null; $tx = tx_ini();
    try {
        $d = q1('SELECT * FROM gps_dispositivos WHERE imei=?' . $fu, [$im0]); $raw = $d['telem'] ?? null; $tl = json_decode((string) $raw, true) ?: [];
        $a = q1('SELECT * FROM gps_odo_anomalias WHERE id=?' . $fu, [(int) $id]);
        if (!$a || $a['estado'] !== 'pendiente') throw new RuntimeException('Esa lectura ya no está pendiente.');
        if ($aprobar && isset($tl['odo']) && (int) ($tl['odoT'] ?? $tl['odoMs'] ?? 0) > (int) $a['t_ultimo'])
            throw new RuntimeException('Llegó una lectura validada más reciente (' . (int) $tl['odo'] . ' km): esta ya no se puede aprobar.');
        $n = q("UPDATE gps_odo_anomalias SET estado=?, resuelto_por=?, resuelto_ms=?, nota=?, valor_aprobado=? WHERE id=? AND estado='pendiente'", [$aprobar ? 'aprobada' : 'rechazada', (string) $uid, ahora_ms(), mb_substr((string) $nota, 0, 200) ?: null, $aprobar ? (float) $a['ultimo_valor'] : null, (int) $id])->rowCount();
        if ($n !== 1) throw new RuntimeException('Esa lectura ya no está pendiente.');
        if (isset($tl['odoPend']) && (int) ($tl['odoPend']['t'] ?? 0) <= (int) $a['t_ultimo']) unset($tl['odoPend']);
        if ($aprobar) { $tl['odo'] = (int) $a['ultimo_valor']; $tl['odoT'] = (int) $a['t_ultimo']; $tl['odoMs'] = ahora_ms(); }
        $w = q('UPDATE gps_dispositivos SET telem=? WHERE imei=? AND ' . ($raw === null ? 'telem IS NULL' : 'telem=?'), array_merge([json_encode($tl), $a['imei']], $raw === null ? [] : [$raw]))->rowCount();
        if ($w !== 1) throw new RuntimeException('La telemetría del equipo cambió mientras se aprobaba: vuelva a intentarlo.');
        if ($aprobar) { $pl = !empty($d['placa']) ? strtoupper(preg_replace('/\s+/', '', (string) $d['placa'])) : ''; $cam = $pl !== '' ? gps_camion($pl) : null;
            if ($cam && $tl['odo'] > (int) ($cam[1]['kmActual'] ?? 0)) { $c = $cam[1]; $km = [(int) ($c['kmActual'] ?? 0), $tl['odo']]; $c['kmActual'] = $tl['odo']; doc_put($cam[0], $c, (string) $uid); } }
        if ($tx) tx_ok();
    } catch (Throwable $e) { if ($tx) tx_mal(); throw $e; }
    try { auditar($aprobar ? 'gps_odometro_aprobado' : 'gps_odometro_descartado', $a['imei'] . ': ' . (int) $a['ultimo_valor'] . ' km (antes ' . ($a['anterior'] === null ? '—' : (int) $a['anterior']) . ')' . ($km ? ' · camión ' . $km[0] . ' → ' . $km[1] . ' km' : ''), (string) $uid, 'aviso'); } catch (Throwable $e) {}
    return $a; });
}
/* Sensores con valores imposibles: a la auditoría, como máximo una vez por hora por equipo y sensor (sin tocar los datos válidos). */
function gps_anomalia_sensor($imei, array $desc) {
    foreach ($desc as $k => $v) { $kk = 'gpsan:' . substr(hash('sha256', $imei . '|' . $k), 0, 20); if (ahora_ms() - (int) ajuste($kk, 0) < 3600000) continue; ajuste_guardar($kk, (string) ahora_ms());
        $R = gps_rangos()[$k] ?? [null, null]; $GLOBALS['gps_aud'][] = ['gps_sensor_fuera_de_rango', $imei . ': ' . $k . '=' . (is_scalar($v) ? $v : '?') . ' (permitido ' . $R[0] . ' a ' . $R[1] . ' ' . (GPS_RANGOS[$k][2] ?? '') . ')']; }
}
/* 1.9.63: avisos a la sala por la telemetría: temperatura fuera del rango en un servicio con cadena de frío y alarmas del equipo
   (pánico, corte de energía, remolque…). Una vez por hora por servicio y tipo. */
function gps_telem_alertas($sid, $s, $tel) {
    if (!$tel || !$sid) return []; if (!function_exists('licencia_funcion')) require_once __DIR__ . '/licencia.php'; if (!licencia_funcion('telemetria')) return []; /* 1.9.67: alertas de telemetría según el plan */ $m = (doc_get('config/general') ?: [])['marca'] ?? []; $o = [];
    if (!empty($s['frio']) && isset($tel['temp'])) { $mn = is_numeric($m['tempMin'] ?? null) ? (float) $m['tempMin'] : 2; $mx = is_numeric($m['tempMax'] ?? null) ? (float) $m['tempMax'] : 8;
        if ($tel['temp'] < $mn || $tel['temp'] > $mx) $o['temp'] = '🌡 Temperatura fuera de rango: ' . $tel['temp'] . ' °C (permitido ' . $mn . ' a ' . $mx . ' °C)'; }
    if (!empty($tel['alarma'])) $o['alarma'] = '🚨 Alarma del equipo GPS: ' . $tel['alarma'];
    $env = [];
    foreach ($o as $k => $txt) { $kk = 'telav:' . substr(hash('sha256', $sid . '|' . $k), 0, 24); if (ahora_ms() - (int) ajuste($kk, 0) < 3600000) continue; ajuste_guardar($kk, (string) ahora_ms()); $env[] = $txt;
        try { require_once __DIR__ . '/tg_sala.php'; require_once __DIR__ . '/tg_reporte.php'; foreach (array_keys(tgs_chats()) as $c) tgr_enviar($c, '<b>' . htmlspecialchars((string) ($s['numero'] ?? ''), ENT_QUOTES, 'UTF-8') . ' · ' . htmlspecialchars((string) ($s['placa'] ?? ''), ENT_QUOTES, 'UTF-8') . '</b>' . "\n" . htmlspecialchars($txt, ENT_QUOTES, 'UTF-8')); } catch (Throwable $e) {} }
    return $env;
}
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
        $s = null; $sid = '';
        if ($h = gps_servicio_persona($d)) { $s = $h[1]; $sid = $h[0]; }
    }
    if (!$s || !$sid) return;
    $tel = $d['_tel'] ?? null; if ($tel) { try { gps_telem_alertas($sid, $s, $tel); } catch (Throwable $e) {} }
    try { $s = gps_paradas($sid, $s, $lat, $lon, $t); } catch (Throwable $e) {} // 1.9.25: paradas programadas cumplidas con el GPS
    $prev = $s['gpsVivo']['ms'] ?? 0;
    // la posición en vivo del servicio se renueva cada ~15 min (el recorrido completo queda en gps_posiciones);
    // 1.9.10: la de un teléfono de custodio o chofer, al ritmo que configuró el panel (p. ej. cada 5 min)
    $umbral = in_array($d['protocolo'] ?? '', ['app', 'telegram'], true) ? max(50000, gps_min_gps($d['intervalo'] ?? 5) * 48000) : 840000;
    if ($t <= $prev) return; // 1.9.68: otra petición ya dejó una posición más nueva en el servicio
    $u = (int) (q1('SELECT ultimo FROM gps_dispositivos WHERE imei=?', [$d['imei']])['ultimo'] ?? 0); if ($u > $t) return; // y en el equipo
    $vivo = ['coords' => round($lat, 6) . ',' . round($lon, 6), 'vel' => $vel, 'ms' => $t, 't' => gmdate('c', (int) ($t / 1000)), 'fuente' => $fuente, 'quien' => !empty($d['asig_tipo']) ? (($d['asig_tipo'] === 'chofer' ? 'Chofer ' : 'Custodio ') . ($d['asig_nombre'] ?? '')) : '', 'disp' => $d['nombre'] ?: $d['imei']] + ($tel ? ['tel' => array_diff_key($tel, ['ms' => 1])] : []);
    /* 1.9.72 (GPS-09): se decide y se escribe sobre el servicio releído con bloqueo, y solo se cambia «gpsVivo». Antes se escribía el
       servicio ENTERO leído al principio: una petición simultánea (otro equipo del servicio o un cambio del coordinador) se perdía. */
    gps_servicio_tx($sid, function ($x) use ($t, $umbral, $tel, $vivo) {
        $prev = (int) ($x['gpsVivo']['ms'] ?? 0); if ($t <= $prev) return null;
        if ($t - $prev < $umbral && !($tel && (!empty($tel['alarma']) || json_encode($tel['temp'] ?? null) !== json_encode($x['gpsVivo']['tel']['temp'] ?? null) && !empty($x['frio'])))) return null;
        $x['gpsVivo'] = $vivo; gps_marcar_c($x, 'gpsVivo'); return $x;
    });
}
/* 1.9.72 (GPS-09): lee el servicio con bloqueo dentro de una transacción, le aplica $f (que devuelve el servicio cambiado o null si no
   hay nada que cambiar) y lo guarda. Con reintento ante interbloqueo. Devuelve el servicio como quedó. */
function gps_servicio_tx($sid, callable $f) {
    return db_reintentar(function () use ($sid, $f) {
        $tx = tx_ini();
        try {
            $r = q1('SELECT data, eliminado FROM docs WHERE path=?' . (es_sqlite() ? '' : ' FOR UPDATE'), ['servicios/' . $sid]);
            $s = $r && !$r['eliminado'] ? json_decode((string) $r['data'], true) : null;
            $n = is_array($s) ? $f($s) : null;
            if (is_array($n)) doc_put('servicios/' . $sid, $n, 'gps');
            if ($tx) tx_ok();
            return is_array($n) ? $n : $s;
        } catch (Throwable $e) { if ($tx) tx_mal(); throw $e; }
    });
}
/* Marca el campo como escrito por el GPS en el registro de cambios por campo («_c»): si una app guarda después el servicio con datos
   leídos antes (p. ej. al volver la señal), la API conserva el valor del GPS en vez de pisarlo (ver $RES en api/index.php). */
function gps_marcar_c(array &$s, $campo) { $c = is_array($s['_c'] ?? null) ? $s['_c'] : []; $c[$campo] = [ahora_ms(), 'gps']; $s['_c'] = $c; }

/* 1.9.73: recorrido real de un servicio para el mapa del correo, el PDF y el link público. Posiciones de TODOS sus equipos GPS (asignado al
   servicio, el del camión por placa y los teléfonos del chofer y los custodios) entre la salida y la entrega; si no hay GPS, los
   reportes que traen coordenadas. Se reduce a $max puntos repartidos en el tiempo. Devuelve [[lat, lon], …] en orden. */
function gps_recorrido_servicio($sid, $max = 400) {
    $s = doc_get('servicios/' . $sid); if (!is_array($s)) return [];
    $ms = fn($iso) => ($t = strtotime((string) $iso)) ? $t * 1000 : 0;
    $ini = $ms($s['inicioRuta'] ?? '') ?: ($ms($s['creado'] ?? '') ?: ahora_ms() - 3 * 86400000); $fin = $ms($s['entregadoEn'] ?? '') ?: ahora_ms();
    $pl = strtoupper(preg_replace('/\s+/', '', (string) ($s['placa'] ?? '')));
    $per = array_filter([['chofer', (string) (($s['conductor'] ?? [])['conId'] ?? '')], ['chofer', (string) (($s['conductor2'] ?? [])['conId'] ?? '')], ['escolta', (string) (($s['escolta'] ?? [])['escId'] ?? '')], ['escolta', (string) (($s['escolta2'] ?? [])['escId'] ?? '')]], fn($x) => $x[1] !== '');
    $pts = [];
    try {
        esquema_gps_asig(); // columnas de asignación a una persona (si la base es anterior)
        foreach (q('SELECT imei, servicio_id, placa, asig_tipo, asig_id FROM gps_dispositivos')->fetchAll() as $d) {
            $mio = (string) ($d['servicio_id'] ?? '') === (string) $sid || ($pl !== '' && strtoupper(preg_replace('/\s+/', '', (string) ($d['placa'] ?? ''))) === $pl);
            foreach ($per as [$tp, $id]) if (!$mio && (string) ($d['asig_id'] ?? '') === $id && in_array((string) ($d['asig_tipo'] ?? ''), $tp === 'chofer' ? ['chofer'] : ['escolta', 'custodio'], true)) $mio = true;
            if (!$mio) continue;
            foreach (q('SELECT t, lat, lon FROM gps_posiciones WHERE imei=? AND t>=? AND t<=? ORDER BY t LIMIT 20000', [$d['imei'], $ini, $fin])->fetchAll() as $p) $pts[] = [(int) $p['t'], (float) $p['lat'], (float) $p['lon']];
        }
    } catch (Throwable $e) {}
    if (!$pts) foreach (q("SELECT data FROM docs WHERE coll=? AND eliminado=0", ['servicios/' . $sid . '/reportes'])->fetchAll() as $r) {
        $x = json_decode((string) $r['data'], true); $c = array_map('floatval', explode(',', str_replace(' ', '', (string) ($x['coords'] ?? ''))));
        if (count($c) === 2 && ($c[0] || $c[1])) $pts[] = [$ms($x['t'] ?? ''), $c[0], $c[1]]; }
    usort($pts, fn($a, $b) => $a[0] <=> $b[0]);
    $n = count($pts); if ($n > $max) { $o = []; for ($i = 0; $i < $max; $i++) $o[] = $pts[(int) round($i * ($n - 1) / ($max - 1))]; $pts = $o; }
    return array_map(fn($p) => [round($p[1], 5), round($p[2], 5)], $pts);
}
/* 1.9.25: paradas programadas. Si el GPS pasa a menos de 300 m de una parada con coordenadas, se anota la hora de llegada; al
   alejarse más de 500 m, la de salida. La app muestra «✓ 13:42», el tiempo que estuvo y si pasó del permitido. */
function gps_dist_m($a1, $o1, $a2, $o2) { $r = 6371000; $p = M_PI / 180; $x = sin(($a2 - $a1) * $p / 2) ** 2 + cos($a1 * $p) * cos($a2 * $p) * sin(($o2 - $o1) * $p / 2) ** 2; return 2 * $r * asin(min(1, sqrt($x))); }
/* 1.9.72 (GPS-09): solo cuentan posiciones posteriores a la última que ya se evaluó para las paradas de ESE servicio (marca
   «gpspar:<servicio>», común a todos sus equipos: camión, custodio y chofer) y posteriores al inicio de la ruta. Antes, un punto
   atrasado de otro equipo o guardado de antes del servicio podía anotar «llegó» con una hora vieja, o «salió» antes de «llegó»
   (tiempo negativo). La salida además tiene que ser posterior a la llegada. Todo se decide sobre el servicio releído con bloqueo. */
function gps_paradas_coords($s) { foreach ((array) ($s['paradasP'] ?? []) as $p) { $c = explode(',', (string) ($p['coords'] ?? '')); if (count($c) === 2 && ((float) $c[0] || (float) $c[1])) return true; } return false; }
function gps_paradas_aplicar(array $s, $lat, $lon, $t) {
    $P = $s['paradasP'] ?? null; if (!is_array($P) || !$P || ($s['estado'] ?? '') === 'entregado') return null;
    $E = is_array($s['paradasEst'] ?? null) ? $s['paradasEst'] : []; $cambio = false;
    foreach ($P as $i => $p) {
        $c = array_map('floatval', explode(',', (string) ($p['coords'] ?? ''))); if (count($c) !== 2 || (!$c[0] && !$c[1])) continue;
        $d = gps_dist_m($lat, $lon, $c[0], $c[1]); $e = is_array($E[$i] ?? null) ? $E[$i] : [];
        if ($d <= 300 && empty($e['llego'])) { $e['llego'] = (int) $t; $cambio = true; }
        elseif ($d > 500 && !empty($e['llego']) && empty($e['salio']) && (int) $t > (int) $e['llego']) { $e['salio'] = (int) $t; $cambio = true; }
        $E[$i] = $e;
    }
    if (!$cambio) return null;
    $s['paradasEst'] = $E; gps_marcar_c($s, 'paradasEst'); return $s;
}
function gps_paradas($sid, $s, $lat, $lon, $t) {
    if (($s['estado'] ?? '') === 'entregado' || !gps_paradas_coords($s)) return $s;
    $ini = !empty($s['inicioRuta']) ? (int) strtotime((string) $s['inicioRuta']) * 1000 : 0;
    if ($ini > 0 && $t < $ini - 60000) { $ka = 'gpsparav:' . $sid; if (ahora_ms() - (int) ajuste($ka, 0) > 3600000) { ajuste_guardar($ka, (string) ahora_ms()); try { auditar('gps_parada_ignorada', $sid . ': posición de ' . gmdate('c', (int) ($t / 1000)) . ', anterior al inicio de la ruta', null, 'aviso'); } catch (Throwable $e) {} } return $s; }
    $n = gps_servicio_tx($sid, function ($x) use ($sid, $lat, $lon, $t) {
        $k = 'gpspar:' . $sid; if ($t <= (int) ajuste($k, 0)) return null; // atrasada frente a otra ya evaluada
        ajuste_guardar($k, (string) (int) $t);
        return gps_paradas_aplicar($x, $lat, $lon, $t);
    });
    return is_array($n) ? $n : $s;
}
// 1.9.4: ¿la persona dueña del teléfono (equipo «app-…») tiene un servicio en curso? Si no, la app de Android apaga su GPS y los SMS.
function gps_persona_activa($imei) {
    $d = q1('SELECT * FROM gps_dispositivos WHERE imei=?', [$imei]); if (!$d || empty($d['asig_tipo']) || empty($d['asig_id'])) return true; // sin dueño conocido: no se corta
    return gps_servicio_persona($d) !== null;
}
/* 1.9.15: servicio en curso del custodio o chofer dueño del equipo, sin leer todos los servicios en cada posición.
   Antes, cada punto de un teléfono decodificaba TODOS los servicios guardados dos veces (¿sigue activo? y ¿en cuál va?).
   Ahora se recuerda el servicio (srv_cache) y se comprueba solo ese (una lectura por su clave); si terminó o no hay, se busca de nuevo
   con las mismas reglas de antes. No se recuerda «sin servicio»: un servicio recién asignado se ve en el
   siguiente punto (si no, el teléfono recibiría «detener» por error). Devuelve [id, datos] o null. */
function gps_servicio_persona($d) {
    esquema_gps_asig(); $imei = (string) ($d['imei'] ?? ''); $ahora = ahora_ms();
    $vale = function ($x) use ($d) {
        $e = $x['estado'] ?? ''; if (!$x || $e === 'entregado' || $e === 'programado') return false; // mismas reglas que antes de 1.9.15
        if ($d['asig_tipo'] === 'custodio') return ($x['escolta']['escId'] ?? '') === $d['asig_id'] || ($x['escolta2']['escId'] ?? '') === $d['asig_id']; // 1.9.18: también el custodio 2
        if (($x['conductor']['conId'] ?? '') !== '' && ($x['conductor']['conId'] ?? '') === $d['asig_id']) return true;
        if (($x['conductor2']['conId'] ?? '') !== '' && ($x['conductor2']['conId'] ?? '') === $d['asig_id']) return true; // 1.9.55: segundo chofer // 1.9.18: chofer por su id
        static $ceds = []; $k = (string) $d['asig_id'];
        if (!isset($ceds[$k])) { $c = doc_get('conductores/' . $k) ?: []; $ceds[$k] = preg_replace('/\D/', '', (string) ($c['cedula'] ?? '')); }
        return $ceds[$k] !== '' && preg_replace('/\D/', '', (string) ($x['conductor']['cedula'] ?? '')) === $ceds[$k];
    };
    $sc = (string) ($d['srv_cache'] ?? '');
    if ($sc !== '') { $x = doc_get('servicios/' . $sc); if ($x && $vale($x)) return [$sc, $x]; }
    $hall = null;
    foreach (q("SELECT path, data FROM docs WHERE coll='servicios' AND eliminado=0")->fetchAll() as $r) {
        $x = json_decode($r['data'], true); if ($vale($x)) { $hall = [substr($r['path'], 10), $x]; break; }
    }
    if ($imei !== '') q('UPDATE gps_dispositivos SET srv_cache=?, srv_cache_t=? WHERE imei=?', [$hall ? $hall[0] : '', $ahora, $imei]);
    return $hall;
}
function esquema_gps_asig() { static $h = false; if ($h) return; $h = true; foreach (['asig_tipo VARCHAR(12)', 'asig_id VARCHAR(80)', 'asig_nombre VARCHAR(120)', 'plataforma VARCHAR(80)', 'url_externa VARCHAR(500)', 'intervalo INT', 'sms_min INT', 'srv_cache VARCHAR(80)', 'srv_cache_t BIGINT', 'telem TEXT'] as $c) { try { db()->exec('ALTER TABLE gps_dispositivos ADD COLUMN ' . $c . ' NULL'); } catch (Throwable $e) {} } }

/* ----- 1.6.87: ubicación por SMS cuando el custodio o chofer no tiene internet -----
   Formato del mensaje (lo arma la app): «Custodiapp ubicación CU1 <id> <lat> <lon> <hora base36> <firma>»
   firma = primeros 10 hex de HMAC-SHA256(clave SMS de la persona, "id|lat|lon|hora"). La hora debe ser posterior al último SMS aceptado (sin repeticiones). */
function gps_sms_clave($eid) { $k = 'smsk:' . $eid; $v = (string) ajuste($k, ''); if (!preg_match('/^[0-9a-f]{32}$/', $v)) { $v = bin2hex(random_bytes(16)); ajuste_guardar($k, $v); } return $v; }
function gps_sms_token() { $v = (string) ajuste('gps_sms_token', ''); if (strlen($v) < 20) { $v = bin2hex(random_bytes(16)); ajuste_guardar('gps_sms_token', $v); } return $v; }
// Asegura el equipo «app-<id>» de la persona sin cambiar su clave (si ya existe)
/* 1.9.38: chofer o custodio según su ficha (no solo la marca del perfil): un chofer con GPS sigue siendo chofer en el mapa */
function gps_es_chofer($eid, $marca) {
    if (doc_get('conductores/' . $eid) && !doc_get('escoltas/' . $eid)) return true;
    if (doc_get('escoltas/' . $eid) && !doc_get('conductores/' . $eid)) return false;
    return (bool) $marca;
}
function gps_app_equipo($eid, $chofer, $nom, $clave_hash = null) {
    esquema_gps_asig(); $imei = 'app-' . $eid; $chofer = gps_es_chofer($eid, $chofer);
    if (q1('SELECT id FROM gps_dispositivos WHERE imei=?', [$imei])) { if ($clave_hash) q('UPDATE gps_dispositivos SET clave_hash=?, activo=1, protocolo=?, nombre=? WHERE imei=?', [$clave_hash, 'app', 'Teléfono · ' . $nom, $imei]); }
    else {
        // 1.7.7: el teléfono puede registrarse dos veces a la vez (GPS y clave de SMS): si el otro registro ganó, se actualiza en vez de fallar
        try { q('INSERT INTO gps_dispositivos (id, imei, nombre, protocolo, placa, servicio_id, activo, creado, clave_hash) VALUES (?,?,?,?,?,?,1,?,?)', [nuevo_id(), $imei, 'Teléfono · ' . $nom, 'app', '', '', ahora_ms(), $clave_hash ?: hash('sha256', 'gps:' . bin2hex(random_bytes(12)))]); }
        catch (PDOException $e) { if ($e->getCode() !== '23000') throw $e; if ($clave_hash) q('UPDATE gps_dispositivos SET clave_hash=?, activo=1, protocolo=?, nombre=? WHERE imei=?', [$clave_hash, 'app', 'Teléfono · ' . $nom, $imei]); }
    }
    // 1.9.10: la frecuencia del teléfono la decide el panel (Mapa de GPS). Un teléfono que aún no la tiene (sms_min vacío) toma
    // la de la empresa (5 min el GPS y 30 min el SMS); antes se forzaba 1 min en cada registro.
    [$di, $ds] = gps_app_def();
    q('UPDATE gps_dispositivos SET asig_tipo=?, asig_id=?, asig_nombre=?, intervalo=CASE WHEN sms_min IS NULL THEN ? ELSE intervalo END, sms_min=COALESCE(sms_min, ?) WHERE imei=?', [$chofer ? 'chofer' : 'custodio', $eid, $nom, $di, $ds, $imei]);
    return $imei;
}
/* 1.9.10: frecuencia de los teléfonos de custodios y choferes (app nativa). GPS en minutos (1–60) y SMS sin señal en minutos (10–240). */
function gps_app_def() { $a = json_decode((string) ajuste('gps_app_def', ''), true) ?: []; return [gps_min_gps($a['gps'] ?? 5), gps_min_sms($a['sms'] ?? 30)]; }
function gps_min_gps($v) { $v = (int) $v; return $v >= 1 && $v <= 60 ? $v : 5; }
function gps_min_sms($v) { $v = (int) $v; return $v >= 10 && $v <= 240 ? $v : 30; }
// Lo que se le dice al teléfono en cada respuesta («X-RCC-Cfg»): segundos entre posiciones y minutos entre SMS
function gps_app_cfg($d) { [$di, $ds] = gps_app_def(); return ['seg' => gps_min_gps($d['intervalo'] ?? $di) * 60, 'sms' => gps_min_sms($d['sms_min'] ?? $ds)]; }
// Procesa el texto de un SMS. Devuelve [aceptado(bool), motivo]
function gps_sms_procesar($txt, $de = '') {
    if (!preg_match('/CU1\s+([A-Za-z0-9_-]{1,40})\s+(-?\d{1,3}\.\d{3,7})\s+(-?\d{1,3}\.\d{3,7})\s+([0-9a-z]{5,8})\s+([0-9a-f]{10})/i', (string) $txt, $m)) return [false, 'formato'];
    [, $eid, $la, $lo, $t36, $sig] = $m; $lat = (float) $la; $lon = (float) $lo;
    if (abs($lat) > 90 || abs($lon) > 180 || ($lat == 0 && $lon == 0)) return [false, 'coordenadas'];
    $k = (string) ajuste('smsk:' . $eid, ''); if ($k === '') return [false, 'persona'];
    if (!hash_equals(substr(hash_hmac('sha256', $eid . '|' . $la . '|' . $lo . '|' . strtolower($t36), $k), 0, 10), strtolower($sig))) { auditar('gps_sms_rechazado', $eid . ' ' . substr(preg_replace('/[^0-9+]/', '', $de), -4), null, 'aviso'); return [false, 'firma']; }
    $t = (int) base_convert(strtolower($t36), 36, 10); $ahora = (int) (ahora_ms() / 1000);
    if ($t > $ahora + 600 || $t < $ahora - 7 * 86400) return [false, 'hora'];
    if ($t <= (int) ajuste('smst:' . $eid, 0)) return [false, 'repetido'];
    ajuste_guardar('smst:' . $eid, (string) $t);
    $d = q1('SELECT * FROM gps_dispositivos WHERE imei=?', ['app-' . $eid]); if (!$d) return [false, 'equipo'];
    gps_punto($d, 'app-' . $eid, $lat, $lon, ['t' => $t * 1000, 'vel' => null, 'evento' => 'sms', 'fuente' => 'sms']);
    return [true, 'ok'];
}
