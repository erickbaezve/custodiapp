<?php
/* 1.9.96 (app 1.4.0): la sala aprueba o no envía, desde la app, un reporte por aprobar del custodio o chofer.
   Usa el mismo camino del servidor que Telegram (tgs_aprobar / tgs_rechazar): copia el reporte al servicio, manda el correo,
   avisa al custodio y deja la auditoría. Solo coordinador u operador con permiso «aprobar»; el visitante no. */
require_once __DIR__ . '/tg_sala.php';

function propuesta_resolver($ctx, $in) {
    if (!in_array($ctx['rol'] ?? '', ['admin', 'operador'], true)) throw new DomainException('Sin permiso.');
    if (($ctx['rol'] ?? '') === 'operador' && (($ctx['perfil']['permisos']['aprobar'] ?? true) === false)) throw new DomainException('No tiene permiso para aprobar reportes.');
    $path = (string) ($in['path'] ?? '');
    if (!preg_match('#^propuestas/[A-Za-z0-9_-]{1,80}/items/[A-Za-z0-9_-]{1,80}$#', $path)) throw new DomainException('Reporte no válido.');
    $d = doc_get($path); if (!$d) throw new DomainException('El reporte ya no existe.');
    if (($d['rev'] ?? '') !== 'pendiente') throw new DomainException('Ese reporte ya fue revisado.');
    $u = ['uid' => $ctx['id'], 'nombre' => (string) (($ctx['perfil']['nombre'] ?? '') ?: ($ctx['nombre'] ?? 'Sala'))];
    if (!empty($in['aprobar']) && is_array($in['cambios'] ?? null) && $in['cambios']) $d = propuesta_aplicar($path, $d, $in['cambios'], $ctx); // 1.9.99: la sala corrige antes de aprobar
    if (!empty($in['aprobar'])) {
        [$ok, $msg] = tgs_aprobar($path, $d, $u, 'app');
        if (!$ok) throw new DomainException($msg);
        return ['ok' => true, 'rev' => 'aprobado', 'correo' => $msg];
    }
    $mot = trim((string) ($in['motivo'] ?? ''));
    if ($mot === '') throw new DomainException('Indique el motivo por el que no se envía.');
    $rr = tgs_rechazar($path, $d, $u, mb_substr($mot, 0, 500), 'app'); if ($rr === false) throw new DomainException('No tiene permiso para aprobar reportes.'); if ($rr === null) throw new DomainException('Ese reporte ya fue revisado.');
    return ['ok' => true, 'rev' => 'rechazado'];
}

/* 1.9.98 (app 1.5.0): reporte de la sala desde la app (coordinador u operador con permiso «crear y editar servicios»): sale directo
   al cliente por el mismo camino que el reporte de la sala por Telegram (tgs_publicar: guarda, actualiza el servicio, correo, avisos). */
function reporte_sala($ctx, $in) {
    if (!in_array($ctx['rol'] ?? '', ['admin', 'operador'], true)) throw new DomainException('Sin permiso.');
    if (!permiso_op($ctx, 'crearSrv')) throw new DomainException('No tiene permiso para reportar servicios.');
    $sid = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($in['servicioId'] ?? '')); $s = $sid !== '' ? doc_get('servicios/' . $sid) : null;
    if (!$s) throw new DomainException('El servicio ya no existe.');
    $ub = trim((string) ($in['ubicacion'] ?? '')); $nov = trim((string) ($in['novedadTipo'] ?? ''));
    if ($ub === '') throw new DomainException('Ingrese la ubicación.');
    if ($nov === '') throw new DomainException('Seleccione la novedad.');
    $est = (string) ($in['estado'] ?? ''); if (!in_array($est, ['cargue', 'ruta', 'detenido', 'novedad', 'entregado'], true)) $est = (string) ($s['estado'] ?? 'ruta');
    $co = preg_match('/^-?\d+(\.\d+)?,-?\d+(\.\d+)?$/', str_replace(' ', '', (string) ($in['coords'] ?? ''))) ? str_replace(' ', '', (string) $in['coords']) : '';
    $rep = ['t' => gmdate('Y-m-d\TH:i:s.v\Z'), 'ubicacion' => mb_substr($ub, 0, 200), 'coords' => $co, 'estado' => $est, 'novedadTipo' => mb_substr($nov, 0, 120),
        'novedad' => mb_substr(trim((string) ($in['novedad'] ?? '')), 0, 1000), 'porId' => $ctx['id'], 'porNombre' => (string) (($ctx['perfil']['nombre'] ?? '') ?: ($ctx['nombre'] ?? 'Sala')), 'fotos' => array_values(array_slice(array_filter(array_map('strval', (array) ($in['fotos'] ?? [])), fn($f) => preg_match('/^[A-Za-z0-9_-]{8,64}$/', $f)), 0, 8)), 'fuente' => 'app']; // 1.9.99: fotos ya subidas por la app
    // 1.9.99: la sala marca la llegada o la salida de una parada (mismo formato que el reporte del custodio; lo aplica tgs_parada_marcar)
    $pa = $in['parada'] ?? null;
    if (is_array($pa) && in_array($pa['a'] ?? '', ['llego', 'salio'], true)) $rep['parada'] = ['a' => $pa['a'], 'i' => (int) ($pa['i'] ?? -1), 'n' => mb_substr(trim((string) ($pa['n'] ?? '')), 0, 120)];
    // 1.9.98: la sala registra la entrega desde la app: quién recibe (sin firma en el teléfono)
    $rn = trim((string) ($in['recibeNombre'] ?? '')); if ($rn !== '') { $rep['recibeNombre'] = mb_substr($rn, 0, 120); $rep['recibe'] = $rep['recibeNombre']; $rep['recibeDoc'] = mb_substr(trim((string) ($in['recibeDoc'] ?? '')), 0, 40); $rep['entregaTipo'] = 'completa'; }
    [$rid, $correo] = tgs_publicar($sid, $s, $rep, $ctx['id']);
    try { auditar('reporte_sala_app', ($s['numero'] ?? '') . ' · ' . $nov, $ctx['id']); } catch (Throwable $e) {}
    return ['ok' => true, 'reporteId' => $rid, 'correo' => $correo];
}


/** 1.9.99: campos que se pueden corregir de un reporte pendiente (el custodio el suyo; la sala cualquiera). */
const PROPUESTA_EDITABLE = ['ubicacion' => 300, 'coords' => 60, 'novedadTipo' => 120, 'novedad' => 2000, 'estado' => 20, 'recibeNombre' => 120, 'recibeDoc' => 40];
function propuesta_aplicar($path, $d, $cambios, $ctx) {
    $n = 0;
    foreach (PROPUESTA_EDITABLE as $k => $max) {
        if (!array_key_exists($k, $cambios)) continue;
        $v = mb_substr(trim((string) $cambios[$k]), 0, $max);
        if ($k === 'estado' && !in_array($v, ['cargue', 'ruta', 'detenido', 'novedad', 'entregado', 'programado'], true)) throw new DomainException('Estado no válido.');
        if ($k === 'coords' && $v !== '' && !preg_match('/^-?\d{1,2}(\.\d+)?,\s?-?\d{1,3}(\.\d+)?$/', $v)) throw new DomainException('Coordenadas no válidas.');
        if (($d[$k] ?? '') !== $v) { $d[$k] = $v; $n++; }
    }
    // 1.9.101: también se pueden agregar fotos (ids ya subidos; máx. 12)
    if (array_key_exists('fotos', $cambios) && is_array($cambios['fotos'])) {
        $F = array_values(array_slice(array_unique(array_filter(array_map('strval', $cambios['fotos']), fn($f) => preg_match('/^[A-Za-z0-9_-]{8,64}$/', $f))), 0, 12));
        if ($F !== array_values((array) ($d['fotos'] ?? []))) { $d['fotos'] = $F; $n++; }
    }
    if ($n) {
        $d['editado'] = gmdate('Y-m-d\TH:i:s.v\Z'); $d['editadoPor'] = (string) (($ctx['perfil']['nombre'] ?? '') ?: ($ctx['nombre'] ?? ''));
        db()->beginTransaction(); doc_put($path, $d, $ctx['id']); db()->commit();
    }
    return $d;
}
/** 1.9.99 (app 1.5.8): corregir un reporte que sigue pendiente. El custodio o chofer solo los suyos; coordinador y operador cualquiera. */
function propuesta_editar($ctx, $in) {
    $path = (string) ($in['path'] ?? '');
    if (!preg_match('#^propuestas/([A-Za-z0-9_-]{1,80})/items/[A-Za-z0-9_-]{1,80}$#', $path, $m)) throw new DomainException('Reporte no válido.');
    $rol = $ctx['rol'] ?? '';
    if ($rol === 'escolta') { if ($m[1] !== $ctx['id']) throw new DomainException('Sin permiso.'); }
    elseif (!in_array($rol, ['admin', 'operador'], true)) throw new DomainException('Sin permiso.');
    $d = doc_get($path); if (!$d) throw new DomainException('El reporte ya no existe.');
    if (($d['rev'] ?? '') !== 'pendiente') throw new DomainException('Ese reporte ya fue revisado: no se puede cambiar.');
    if (!is_array($in['cambios'] ?? null)) throw new DomainException('Nada que cambiar.');
    $d = propuesta_aplicar($path, $d, $in['cambios'], $ctx);
    return ['ok' => true];
}

/**
 * 1.9.101 (app 1.5.17): «Suspender o cancelar» el servicio. Sale un último reporte al cliente por todos los medios (el camino normal
 * de la sala, como novedad, para que no se envíe el aviso de entrega) con el motivo, y el servicio pasa al historial marcado
 * como suspendido o cancelado (estado entregado + cierre).
 */
function servicio_cerrar($ctx, $in) {
    if (!in_array($ctx['rol'] ?? '', ['admin', 'operador'], true)) throw new DomainException('Sin permiso.');
    $tipo = (string) ($in['tipo'] ?? ''); if (!in_array($tipo, ['suspendido', 'cancelado'], true)) throw new DomainException('Indique si el servicio se suspende o se cancela.');
    $mot = trim((string) ($in['motivo'] ?? '')); if ($mot === '') throw new DomainException('Indique el motivo.');
    $sid = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($in['servicioId'] ?? '')); $s = $sid !== '' ? doc_get('servicios/' . $sid) : null;
    if (!$s) throw new DomainException('El servicio ya no existe.');
    if (($s['estado'] ?? '') === 'entregado') throw new DomainException('El servicio ya está cerrado.');
    $r = reporte_sala($ctx, ['servicioId' => $sid, 'ubicacion' => trim((string) ($in['ubicacion'] ?? '')) ?: (($s['ubicacion'] ?? '') ?: ($s['origen'] ?? '—')), 'coords' => $in['coords'] ?? ($s['coords'] ?? ''),
        'estado' => 'novedad', 'novedadTipo' => $tipo === 'suspendido' ? 'Servicio suspendido' : 'Servicio cancelado', 'novedad' => mb_substr($mot, 0, 1000)]);
    $s = doc_get('servicios/' . $sid) ?: $s; $t = gmdate('Y-m-d\TH:i:s.v\Z');
    db()->beginTransaction();
    doc_put('servicios/' . $sid, array_merge($s, ['estado' => 'entregado', 'cierre' => $tipo, 'cierreMotivo' => mb_substr($mot, 0, 500), 'cierreEn' => $t,
        'cierrePor' => (string) (($ctx['perfil']['nombre'] ?? '') ?: ($ctx['nombre'] ?? 'Sala')), 'entregadoEn' => $t, 'actualizado' => $t]), $ctx['id']);
    db()->commit();
    return ['ok' => true, 'cierre' => $tipo, 'reporteId' => $r['reporteId'] ?? null];
}
