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
    if (!empty($in['aprobar'])) {
        [$ok, $msg] = tgs_aprobar($path, $d, $u, 'app');
        if (!$ok) throw new DomainException($msg);
        return ['ok' => true, 'rev' => 'aprobado', 'correo' => $msg];
    }
    $mot = trim((string) ($in['motivo'] ?? ''));
    if ($mot === '') throw new DomainException('Indique el motivo por el que no se envía.');
    if (tgs_rechazar($path, $d, $u, mb_substr($mot, 0, 500), 'app') === false) throw new DomainException('No tiene permiso para aprobar reportes.');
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
        'novedad' => mb_substr(trim((string) ($in['novedad'] ?? '')), 0, 1000), 'porId' => $ctx['id'], 'porNombre' => (string) (($ctx['perfil']['nombre'] ?? '') ?: ($ctx['nombre'] ?? 'Sala')), 'fotos' => [], 'fuente' => 'app'];
    // 1.9.98: la sala registra la entrega desde la app: quién recibe (sin firma en el teléfono)
    $rn = trim((string) ($in['recibeNombre'] ?? '')); if ($rn !== '') { $rep['recibeNombre'] = mb_substr($rn, 0, 120); $rep['recibe'] = $rep['recibeNombre']; $rep['recibeDoc'] = mb_substr(trim((string) ($in['recibeDoc'] ?? '')), 0, 40); $rep['entregaTipo'] = 'completa'; }
    [$rid, $correo] = tgs_publicar($sid, $s, $rep, $ctx['id']);
    try { auditar('reporte_sala_app', ($s['numero'] ?? '') . ' · ' . $nov, $ctx['id']); } catch (Throwable $e) {}
    return ['ok' => true, 'reporteId' => $rid, 'correo' => $correo];
}

