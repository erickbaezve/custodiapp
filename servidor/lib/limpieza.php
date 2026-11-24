<?php
/* Limpieza de archivos y registros viejos (solo lo que ya no se necesita). Manual, cada mes o cada 90 días. */
require_once __DIR__ . '/almacen.php';

function limpieza_cfg() {
    $d = ['frec' => 'manual', 'fotos_meses' => 6, 'audios_dias' => 90, 'gps_dias' => 30, 'bitacora_meses' => 12, 'respaldos_n' => 10];
    $j = json_decode((string) ajuste('limpieza', ''), true);
    return is_array($j) ? array_merge($d, array_intersect_key($j, $d)) : $d;
}

function limpieza_guardar_cfg($in) {
    $c = limpieza_cfg();
    $f = (string) ($in['frec'] ?? $c['frec']); $c['frec'] = in_array($f, ['manual', 'mes', '90'], true) ? $f : 'manual';
    $lim = ['fotos_meses' => [1, 60], 'audios_dias' => [7, 730], 'gps_dias' => [7, 730], 'bitacora_meses' => [3, 60], 'respaldos_n' => [3, 60]];
    foreach ($lim as $k => $r) if (isset($in[$k])) $c[$k] = max($r[0], min($r[1], (int) $in[$k]));
    ajuste_guardar('limpieza', json_encode($c));
    if ($c['frec'] !== 'manual' && !(int) ajuste('limpieza_ultima', 0)) ajuste_guardar('limpieza_ultima', (string) time()); // la primera corrida es a un mes / 90 días de hoy
    return $c;
}

function limpieza_protegidos() {
    $P = [];
    $ex = function ($t) use (&$P) { if ($t && preg_match_all('/[a-f0-9]{32}/', (string) $t, $m)) foreach ($m[0] as $x) $P[$x] = 1; };
    foreach (q("SELECT data FROM docs WHERE eliminado=0 AND (coll LIKE 'config%' OR coll LIKE 'perfiles%' OR coll LIKE 'catalogo%' OR coll LIKE 'directorio%' OR coll LIKE 'invitaciones%')")->fetchAll() as $r) $ex($r['data']);
    foreach (q('SELECT valor FROM ajustes')->fetchAll() as $r) $ex($r['valor']);
    return $P;
}

function limpieza_borrar_foto($f) {
    try { if ($f['almacen'] === 's3') s3_req('DELETE', $f['clave']); else { $x = dir_datos() . '/' . $f['clave']; if (is_file($x)) @unlink($x); } } catch (Throwable $e) {}
    q('DELETE FROM fotos WHERE id=?', [$f['id']]);
}

/* $simular=true: solo cuenta lo que se borraría. */
function limpieza_ejecutar($simular, $uid = null) {
    @set_time_limit(300);
    $c = limpieza_cfg(); $ms = ahora_ms(); $R = [];
    $prot = limpieza_protegidos();
    $filas = function ($tipoSql, $limite) use ($prot) { $o = []; foreach (q("SELECT * FROM fotos WHERE tipo LIKE '$tipoSql' AND creado < ?", [$limite])->fetchAll() as $f) if (!isset($prot[$f['id']])) $o[] = $f; return $o; };
    foreach ([['fotos', 'Fotos y firmas de servicios', 'image/%', $ms - $c['fotos_meses'] * 30 * 86400000], ['audios', 'Notas de voz', 'audio/%', $ms - $c['audios_dias'] * 86400000]] as $k) {
        $L = $filas($k[2], $k[3]); $b = 0; foreach ($L as $f) { $b += (int) $f['bytes']; if (!$simular) limpieza_borrar_foto($f); }
        $R[] = ['k' => $k[0], 'n' => count($L), 'bytes' => $b];
    }
    $lim = $ms - $c['gps_dias'] * 86400000;
    $n = 0; try { $n = (int) q1('SELECT COUNT(*) n FROM gps_posiciones WHERE t < ?', [$lim])['n']; if (!$simular && $n) q('DELETE FROM gps_posiciones WHERE t < ?', [$lim]); } catch (Throwable $e) {}
    $R[] = ['k' => 'gps', 'n' => $n, 'bytes' => 0];
    $lim = $ms - $c['bitacora_meses'] * 30 * 86400000;
    $n = 0; try { $n = auditoria_purgar($lim, $simular); } catch (Throwable $e) {}
    $R[] = ['k' => 'bitacora', 'n' => $n, 'bytes' => 0];
    require_once __DIR__ . '/respaldo.php';
    [$nv, $b] = respaldo_podar($simular);
    $R[] = ['k' => 'respaldos', 'n' => $nv, 'bytes' => $b];
    if (!$simular) {
        try { q('DELETE FROM sesiones_revocadas WHERE t < ?', [$ms - 200 * 86400000]); } catch (Throwable $e) {} // 1.9.69: marcas de tokens revocados (más que el tope de 180 días)
        // 1.9.72 (GPS-09): marcas de paradas por servicio (última posición evaluada y aviso), de más de 60 días
        try { foreach (q("SELECT clave, valor FROM ajustes WHERE clave LIKE 'gpspar%'")->fetchAll() as $r) if (preg_match('/^gpsparav?:/', $r['clave']) && (int) $r['valor'] < $ms - 60 * 86400000) q('DELETE FROM ajustes WHERE clave=?', [$r['clave']]); } catch (Throwable $e) {}
        try { q('DELETE FROM ops WHERE t < ?', [$ms - 30 * 86400000]); q("DELETE FROM correos WHERE estado='enviado' AND creado < ?", [$ms - 60 * 86400000]); q('DELETE FROM sesiones WHERE expira < ?', [$ms]); } catch (Throwable $e) {}
        try { if (es_sqlite()) db()->exec('VACUUM'); } catch (Throwable $e) {}
        ajuste_guardar('limpieza_ultima', (string) time());
        ajuste_guardar('limpieza_resumen', json_encode(['t' => time(), 'r' => $R]));
        auditar('limpieza', json_encode(array_map(function ($x) { return $x['k'] . ':' . $x['n']; }, $R)), $uid);
    }
    return $R;
}

/* Corrida automática si toca (cada mes = 30 días, o cada 90 días). */
function limpieza_auto() {
    try {
        $c = limpieza_cfg(); if ($c['frec'] === 'manual') return null;
        $dias = $c['frec'] === '90' ? 90 : 30;
        if ((int) ajuste('limpieza_ultima', 0) > time() - $dias * 86400) return null;
        return limpieza_ejecutar(false, null);
    } catch (Throwable $e) { error_log('[rcc] limpieza: ' . $e->getMessage()); return null; }
}

/* Chat de la sala con custodios y choferes: el historial se borra a las 48 horas (se revisa como máximo cada 30 min). */
function chats_purgar_auto() {
    try {
        if ((int) ajuste('chats_purga_ultima', 0) > time() - 1800) return 0;
        ajuste_guardar('chats_purga_ultima', (string) time());
        $lim = ahora_ms() - 48 * 3600 * 1000; $n = 0;
        foreach (q("SELECT path, data FROM docs WHERE path LIKE 'chats/%/msgs/%' AND eliminado=0 AND actualizado < ? LIMIT 500", [$lim])->fetchAll() as $r) {
            $d = json_decode((string) $r['data'], true);
            if (is_array($d) && !empty($d['audio'])) { try { $f = q1('SELECT * FROM fotos WHERE id=?', [$d['audio']]); if ($f) limpieza_borrar_foto($f); } catch (Throwable $e) {} }
            doc_put($r['path'], null, null); $n++;
        }
        $liso = gmdate('c', (int) ($lim / 1000));
        foreach (q("SELECT path, data FROM docs WHERE coll='chats' AND eliminado=0")->fetchAll() as $r) {
            $d = json_decode((string) $r['data'], true);
            if (is_array($d) && !empty($d['ultimo']) && (string) $d['ultimo'] < $liso) { unset($d['ultimo'], $d['ultimoTexto'], $d['de']); $d['noLeidoSala'] = 0; $d['noLeidoEsc'] = 0; doc_put($r['path'], $d, null); }
        }
        return $n;
    } catch (Throwable $e) { error_log('[rcc] chats: ' . $e->getMessage()); return 0; }
}
