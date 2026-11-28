<?php
/* 1.9.94: el custodio o el chofer pide cambios en su propia ficha (vehículo, placa, armado, licencia, vencimientos, fotos…) y la sala
   los aprueba o los rechaza. La solicitud vive en «fichacambios/<usuario>» (una sola pendiente por persona); al aprobarla, el servidor
   copia solo los campos permitidos a «escoltas/<id>» o «conductores/<id>», los propaga a sus servicios y, si cambió el teléfono, el
   correo o el Telegram, también a su acceso (invitación). Nombre y documento no se cambian desde aquí: son la identidad de ingreso. */

const FICHA_FOTOS_ESC = ['licF', 'licT', 'vehF', 'vehA', 'vehI', 'vehD', 'tarjF', 'tarjT', 'soatF', 'tecnoF'];
const FICHA_FOTOS_CON = ['licF', 'licT'];

/* Campos que cada uno puede pedir cambiar: tipo de valor */
function ficha_campos($tipo) {
    $base = ['tel' => 'tel', 'correo' => 'correo', 'telegram' => 'txt', 'empresa' => 'txt', 'foto' => 'foto', 'licVence' => 'fecha'];
    if ($tipo === 'custodio') return $base + ['vehiculo' => 'placa', 'vehModelo' => 'txt', 'tipoVeh' => 'tipoVeh', 'armado' => 'bool',
        'permVence' => 'fecha', 'soatVence' => 'fecha', 'tecnoVence' => 'fecha'] + array_fill_keys(FICHA_FOTOS_ESC, 'foto');
    return $base + ['licencia' => 'txt', 'medVence' => 'fecha'] + array_fill_keys(FICHA_FOTOS_CON, 'foto');
}

/* Ficha de quien pregunta: [ruta, tipo, datos] o null si su usuario no está ligado a una ficha */
function ficha_de_usuario($ctx) {
    $eid = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($ctx['perfil']['escoltaId'] ?? ''));
    if ($eid === '') return null;
    $orden = !empty($ctx['perfil']['chofer']) ? ['conductores', 'escoltas'] : ['escoltas', 'conductores'];
    foreach ($orden as $col) { $d = doc_get($col . '/' . $eid); if ($d) return [$col . '/' . $eid, $col === 'escoltas' ? 'custodio' : 'chofer', $d]; }
    return null;
}

/* Normaliza un valor según su tipo; null = no válido */
function ficha_valor($t, $v) {
    if ($t === 'bool') return (bool) $v;
    $s = trim((string) (is_scalar($v) ? $v : ''));
    if (mb_strlen($s) > 160) return null;
    switch ($t) {
        case 'fecha': return $s === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) ? $s : null;
        case 'tel': return $s === '' || preg_match('/^[0-9+() .-]{7,24}$/', $s) ? $s : null;
        case 'correo': return $s === '' || filter_var($s, FILTER_VALIDATE_EMAIL) ? $s : null;
        case 'placa': $p = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', $s)); return strlen($p) <= 12 ? $p : null;
        case 'tipoVeh': return in_array($s, ['moto', 'carro'], true) ? $s : null;
        case 'foto': return $s === '' || preg_match('/^[A-Za-z0-9_.-]{1,80}$/', $s) ? $s : null;
        default: return preg_replace('/[\x00-\x1F\x7F]/u', '', $s);
    }
}

/* Lo que ve el custodio o chofer: sus datos actuales (solo los campos permitidos) y su última solicitud */
function ficha_mia($ctx) {
    $f = ficha_de_usuario($ctx); if (!$f) return ['ok' => false, 'mensaje' => 'Su usuario no está ligado a una ficha de custodio o chofer.'];
    [$path, $tipo, $d] = $f; $C = ficha_campos($tipo); $act = [];
    foreach ($C as $k => $t) $act[$k] = $t === 'bool' ? !empty($d[$k]) : (string) ($d[$k] ?? ($k === 'tipoVeh' ? 'moto' : ''));
    return ['ok' => true, 'tipo' => $tipo, 'nombre' => (string) ($d['nombre'] ?? ''), 'cedula' => (string) ($d['cedula'] ?? ''), 'campos' => $act,
        'solicitud' => doc_get('fichacambios/' . $ctx['id'])];
}

/* Guarda la solicitud (reemplaza la pendiente anterior). Solo quedan los campos que de verdad cambian. */
function ficha_solicitar($ctx, $in) {
    $f = ficha_de_usuario($ctx); if (!$f) throw new DomainException('Su usuario no está ligado a una ficha de custodio o chofer.');
    [$path, $tipo, $d] = $f; $C = ficha_campos($tipo); $cambios = [];
    foreach ((array) ($in['campos'] ?? []) as $k => $v) {
        if (!isset($C[$k])) continue;
        $n = ficha_valor($C[$k], $v); if ($n === null) throw new DomainException('Revise el dato: ' . $k);
        $a = $C[$k] === 'bool' ? !empty($d[$k]) : (string) ($d[$k] ?? ($k === 'tipoVeh' ? 'moto' : ''));
        if ($a !== $n) $cambios[$k] = ['antes' => $a, 'despues' => $n];
    }
    if (!$cambios) throw new DomainException('No hay cambios para enviar.');
    if (isset($cambios['tel']) && strlen(preg_replace('/\D/', '', (string) $cambios['tel']['despues'])) < 7) throw new DomainException('El teléfono es obligatorio.');
    $nota = mb_substr(trim((string) ($in['nota'] ?? '')), 0, 400);
    $s = ['uid' => $ctx['id'], 'ficha' => $path, 'tipo' => $tipo, 'nombre' => (string) ($d['nombre'] ?? ''), 'cedula' => (string) ($d['cedula'] ?? ''),
        'cambios' => $cambios, 'nota' => $nota, 'estado' => 'pendiente', 't' => gmdate('c')];
    doc_put('fichacambios/' . $ctx['id'], $s, $ctx['id']);
    return $s;
}

/* La sala aprueba (copia los cambios a la ficha) o rechaza (con motivo) */
function ficha_resolver($ctx, $in) {
    $uid = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($in['uid'] ?? ''));
    $s = $uid !== '' ? doc_get('fichacambios/' . $uid) : null;
    if (!$s) throw new DomainException('No se encontró la solicitud.');
    if (($s['estado'] ?? '') !== 'pendiente') throw new DomainException('Esta solicitud ya fue resuelta.');
    $aprobar = !empty($in['aprobar']); $motivo = mb_substr(trim((string) ($in['motivo'] ?? '')), 0, 400);
    if (!$aprobar && $motivo === '') throw new DomainException('Escriba el motivo del rechazo.');
    $path = (string) ($s['ficha'] ?? ''); if (!preg_match('#^(escoltas|conductores)/[A-Za-z0-9_-]+$#', $path)) throw new DomainException('Ficha no válida.');
    db()->beginTransaction();
    try {
        if ($aprobar) {
            $old = doc_get($path); if (!$old) throw new DomainException('La ficha ya no existe.');
            $C = ficha_campos(($s['tipo'] ?? '') === 'chofer' ? 'chofer' : 'custodio'); $new = $old;
            foreach ((array) ($s['cambios'] ?? []) as $k => $c) { if (!isset($C[$k])) continue; $v = ficha_valor($C[$k], $c['despues'] ?? ''); if ($v !== null) $new[$k] = $v; }
            $new['actualizado'] = gmdate('c');
            doc_put($path, $new, $ctx['id']); fichas_propagar($path, $old, $new, $ctx['id']);
            // teléfono, correo o Telegram nuevos: también en su acceso, para que el código de ingreso le llegue al medio correcto
            $eid = explode('/', $path)[1]; $acc = array_intersect_key(array_map(fn($c) => $c['despues'] ?? '', (array) $s['cambios']), ['tel' => 1, 'correo' => 1, 'telegram' => 1]);
            if ($acc) foreach (q("SELECT path, data FROM docs WHERE coll='invitaciones' AND eliminado=0")->fetchAll() as $r) {
                $iv = json_decode((string) $r['data'], true); if (($iv['rol'] ?? '') !== 'escolta' || ($iv['escoltaId'] ?? '') !== $eid) continue;
                doc_put($r['path'], array_merge($iv, $acc), $ctx['id']);
            }
        }
        $s['estado'] = $aprobar ? 'aprobado' : 'rechazado'; $s['motivo'] = $motivo; $s['resuelto'] = gmdate('c'); $s['resueltoPor'] = $ctx['id'];
        $s['resueltoNombre'] = (string) ($ctx['perfil']['nombre'] ?? '');
        doc_put('fichacambios/' . $uid, $s, $ctx['id']);
        db()->commit();
    } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); throw $e; }
    return $s;
}
