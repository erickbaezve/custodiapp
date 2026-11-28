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
