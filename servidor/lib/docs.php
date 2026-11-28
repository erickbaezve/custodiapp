<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/apiext.php';

function coll_de($path) { $p = explode('/', $path); array_pop($p); return implode('/', $p); }
function path_valido($p) {
    if (!is_string($p) || strlen($p) > 190 || !preg_match('#^[A-Za-z0-9_\-]+(/[A-Za-z0-9_\-]+)*$#', $p)) return false;
    return count(explode('/', $p)) % 2 === 0; // colección/doc[/colección/doc…]
}
function doc_get($path) {
    $r = q1('SELECT path, data, rev, eliminado FROM docs WHERE path=?', [$path]);
    if (!$r || $r['eliminado']) return null;
    return json_decode($r['data'], true);
}
// Versión objeto: conserva {} vacíos tal como los envió la app
function doc_get_obj($path) {
    $r = q1('SELECT data, eliminado FROM docs WHERE path=?', [$path]);
    if (!$r || $r['eliminado']) return null;
    return json_decode($r['data'], false);
}
function a_arr($x) { return $x === null ? null : json_decode(json_encode($x), true); }
function siguiente_rev() {
    q('UPDATE contador SET rev = rev + 1 WHERE id=1');
    return (int) q1('SELECT rev FROM contador WHERE id=1')['rev'];
}
// Guarda (o elimina con $data === null) y devuelve la revisión nueva. Debe ir dentro de transacción.
/* 1.6.65 (auditoría §6.3): los cambios en configuración, perfiles (roles, empresas), catálogo y destinatarios, y el borrado de servicios,
   quedan en la bitácora con el valor ANTES y DESPUÉS (solo los campos que cambiaron; claves, tokens y fotos se ocultan). */
// 1.6.65: diferencia campo por campo; en las listas (clientes, rutas, camiones…) solo el elemento que cambió, con su nombre
function doc_aud_nombre($x, $i) { if (!is_array($x)) return (string) $i; foreach (['nombre', 'razon', 'placa', 'usuario', 'titulo', 'id'] as $c) if (isset($x[$c]) && is_scalar($x[$c]) && $x[$c] !== '') return (string) $x[$c]; return '#' . ((int) $i + 1); }
function doc_aud_diff($a, $b, $pre, &$A, &$D, $oculta, $nivel) {
    if (count($D) + count($A) >= 60) return;
    $esLista = function ($v) { return is_array($v) && $v && array_keys($v) === range(0, count($v) - 1); };
    if (is_array($a) && is_array($b) && $nivel < 4) {
        if (($esLista($a) || !$a) && ($esLista($b) || !$b) && ($a || $b)) { // lista: se empareja por id (o por posición)
            $porId = function ($l) { $o = []; foreach ($l as $i => $x) $o[is_array($x) && isset($x['id']) && is_scalar($x['id']) ? 'id:' . $x['id'] : 'i:' . $i] = [$i, $x]; return $o; };
            $ma = $porId($a); $mb = $porId($b);
            if (!array_filter($a, 'is_array') && !array_filter($b, 'is_array')) { // lista simple de valores
                if (json_encode($a) !== json_encode($b)) { $k = $pre === '' ? '·' : $pre; $A[$k] = $oculta($k, implode(', ', array_map('strval', $a))); $D[$k] = $oculta($k, implode(', ', array_map('strval', $b))); }
                return;
            }
            foreach (array_unique(array_merge(array_keys($ma), array_keys($mb))) as $id) {
                $xa = $ma[$id][1] ?? null; $xb = $mb[$id][1] ?? null;
                if (json_encode($xa) === json_encode($xb)) continue;
                $et = ($pre === '' ? '' : $pre . ' › ') . doc_aud_nombre($xb ?? $xa, $mb[$id][0] ?? $ma[$id][0]);
                if ($xa === null) { $A[$et] = null; $D[$et] = '(nuevo)'; continue; }
                if ($xb === null) { $A[$et] = '(existía)'; $D[$et] = '(borrado)'; continue; }
                doc_aud_diff($xa, $xb, $et, $A, $D, $oculta, $nivel + 1);
            }
            return;
        }
        foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $k) {
            $va = $a[$k] ?? null; $vb = $b[$k] ?? null;
            if (json_encode($va) === json_encode($vb)) continue;
            $et = ($pre === '' ? '' : $pre . ' › ') . $k;
            if (preg_match('/clave|token|secret|hash|pin|totp|passkey|password/i', (string) $k)) { $A[$et] = $va === null ? null : '•••'; $D[$et] = $vb === null ? null : '•••'; continue; }
            if (is_array($va) || is_array($vb)) { doc_aud_diff(is_array($va) ? $va : [], is_array($vb) ? $vb : [], $et, $A, $D, $oculta, $nivel + 1); if (!is_array($va) && $va !== null) $A[$et] = $oculta($k, $va); if (!is_array($vb) && $vb !== null) $D[$et] = $oculta($k, $vb); continue; }
            $A[$et] = $oculta($k, $va); $D[$et] = $oculta($k, $vb);
        }
        return;
    }
    $k = $pre === '' ? '·' : $pre; $ult = preg_replace('/^.* › /', '', $k);
    $A[$k] = is_array($a) ? '{…}' : $oculta($ult, $a); $D[$k] = is_array($b) ? '{…}' : $oculta($ult, $b);
}
function doc_auditar_cambio($path, $data, $autor) {
    $c = explode('/', (string) $path)[0]; $vig = ['config', 'perfiles', 'catalogo', 'directorio'];
    $borraSrv = $c === 'servicios' && $data === null && substr_count((string) $path, '/') === 1;
    if (!in_array($c, $vig, true) && !$borraSrv) return;
    $r = q1('SELECT data, eliminado FROM docs WHERE path=?', [$path]); $old = $r && !(int) $r['eliminado'] ? (json_decode((string) $r['data'], true) ?: []) : null;
    if ($old === null && $data === null) return;
    $oculta = function ($k, $v) { if (preg_match('/clave|token|secret|hash|pin|totp|passkey|password/i', (string) $k)) return '•••'; if (is_string($v) && strncmp($v, 'data:', 5) === 0) return '[imagen]'; if (is_string($v) && mb_strlen($v) > 300) return mb_substr($v, 0, 300) . '…'; return $v; };
    $A = []; $D = []; $N = $data === null ? [] : (json_decode(json_encode($data), true) ?: []); // los cambios del app llegan como objetos
    $O = (array) $old; unset($O['_c'], $N['_c']); // 1.6.74: «_c» es interno (marca de cambios por campo)
    doc_aud_diff($O, $N, '', $A, $D, $oculta, 0);
    if (!$A && !$D) return;
    $uid = is_string($autor) && preg_match('/^[A-Za-z0-9_-]{8,40}$/', $autor) && q1('SELECT id FROM usuarios WHERE id=?', [$autor]) ? $autor : null;
    $acc = $borraSrv ? 'servicio_eliminado' : ($data === null ? 'borrado_' . $c : ($old === null ? 'nuevo_' . $c : 'cambio_' . $c));
    $niv = $borraSrv || ($c === 'perfiles' && (array_key_exists('rol', $D) || (bool) preg_grep('/^empresas( ›|$)/', array_keys($D)))) ? 'aviso' : null;
    auditar($acc, (string) $path, $uid, $niv, $A ?: null, $D ?: null);
}
function doc_put($path, $data, $autor = null) {
    if (function_exists('webhook_hook')) webhook_hook($path, $data);
    $rev = siguiente_rev(); $t = ahora_ms();
    $json = $data === null ? null : json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $del = $data === null ? 1 : 0;
    try { doc_auditar_cambio($path, $data, $autor); } catch (Throwable $e) {} // 1.6.65: valor antes / después en la bitácora
    if (q1('SELECT path FROM docs WHERE path=?', [$path])) {
        q('UPDATE docs SET data=?, rev=?, actualizado=?, eliminado=?, autor=? WHERE path=?', [$json, $rev, $t, $del, $autor, $path]);
    } else {
        q('INSERT INTO docs (path, coll, data, rev, actualizado, eliminado, autor) VALUES (?,?,?,?,?,?,?)', [$path, coll_de($path), $json, $rev, $t, $del, $autor]);
    }
    return $rev;
}
// update() con claves "a.b" igual que el prototipo (trabaja sobre objetos)
function merge_update($old, $patch) {
    $o = is_object($old) ? $old : new stdClass();
    foreach ((array)$patch as $k => $v) {
        $parts = explode('.', (string)$k); $ref = $o;
        foreach ($parts as $i => $p) {
            if ($i === count($parts) - 1) { $ref->$p = $v; }
            else { if (!isset($ref->$p) || !is_object($ref->$p)) $ref->$p = new stdClass(); $ref = $ref->$p; }
        }
    }
    return $o;
}

/* ---------- Reglas de acceso por rol ----------
   admin: todo. operador: todo menos configuración, usuarios e invitaciones.
   escolta: solo sus servicios asignados, sus reportes enviados y su perfil. */
function ctx_usuario($u) {
    $perfil = doc_get('perfiles/' . $u['id']) ?: [];
    return ['id' => $u['id'], 'rol' => $u['rol'], 'perfil' => $perfil, 'esc_srv' => null];
}
function servicios_de_escolta(&$ctx) {
    if ($ctx['esc_srv'] !== null) return $ctx['esc_srv'];
    $esc = $ctx['perfil']['escoltaId'] ?? ''; $ids = [];
    if ($esc) foreach (q("SELECT path, data FROM docs WHERE coll='servicios' AND eliminado=0") as $r) {
        $d = json_decode($r['data'], true);
        if (($d['escolta']['escId'] ?? '') === $esc || ($d['escolta2']['escId'] ?? '') === $esc || (!empty($ctx['perfil']['chofer']) && (($d['conductor']['conId'] ?? '') === $esc || ($d['conductor2']['conId'] ?? '') === $esc))) $ids[substr($r['path'], 10)] = 1; // 1.6.64: también el segundo custodio
    }
    return $ctx['esc_srv'] = $ids;
}
// Hilo «operador__administrador» (1.4) o hilo antiguo «operador»: el operador solo accede a los suyos
function cad_propio(&$ctx, $k) { $op = explode('__', (string) $k)[0]; return in_array($op, [$ctx['id'], $ctx['perfil']['invitado'] ?? '-'], true); }
function emp_norm($s) { return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $s)), 'UTF-8'); }
function visitante_empresa($ctx, $cliente) {
    $E = array_map('emp_norm', (array) ($ctx['perfil']['empresas'] ?? []));
    return $E && in_array(emp_norm($cliente), $E, true);
}
function emp_lista($v) { $o = []; foreach ((array) $v as $x) { $x = trim((string) $x); if ($x !== '' && mb_strlen($x) <= 160 && !in_array(emp_norm($x), array_map('emp_norm', $o), true)) $o[] = $x; } return array_slice($o, 0, 200); }
function puede_leer(&$ctx, $path, $data = null) {
    $p = explode('/', $path); $c = $p[0]; $rol = $ctx['rol']; $uid = $ctx['id'];
    if ($rol === 'admin') return true;
    if ($c === 'config' || $c === 'catalogo') return true;
    if ($c === 'perfiles') return ($p[1] ?? '') === $uid;
    if ($c === 'invitaciones') return ($p[1] ?? '') === ($ctx['perfil']['invitado'] ?? '-');
    if ($c === 'aprobaciones') return false;
    if ($c === 'chatsadm') return $rol === 'operador' && cad_propio($ctx, $p[1] ?? ''); // chat privado operador ↔ cada coordinador
    if ($rol === 'operador') return true;
    if ($rol === 'visitante') {
        // 1.6.40: solo servicios (y sus reportes) de las empresas asignadas al visitante
        // 1.9.61 (portal del cliente): sus solicitudes de servicio y los entregados de los últimos 120 días (para descargar el cumplido),
        // salvo que la empresa lo apague (marca.portalEntregados = false)
        if ($c === 'solicitudes') { if (count($p) !== 2) return false; if (!$data) return true; return (string) ($data['uid'] ?? '') === (string) $uid; }
        if ($c !== 'servicios') return false;
        if (count($p) === 2) { if (!$data) return true; if (!visitante_empresa($ctx, $data['cliente'] ?? '')) return false;
            if (($data['estado'] ?? '') !== 'entregado') return true;
            static $pe = null; if ($pe === null) $pe = ((doc_get('config/general') ?: [])['marca']['portalEntregados'] ?? true) !== false;
            $te = strtotime((string) (($data['entregadoEn'] ?? '') ?: ($data['actualizado'] ?? ''))); return $pe && $te && $te > time() - 120 * 86400; }
        $ctx['vis_srv'] = $ctx['vis_srv'] ?? [];
        if (!array_key_exists($p[1], $ctx['vis_srv'])) { $sd = doc_get('servicios/' . $p[1]); $ctx['vis_srv'][$p[1]] = $sd ? visitante_empresa($ctx, $sd['cliente'] ?? '') : false; }
        return $ctx['vis_srv'][$p[1]];
    }
    if ($rol === 'escolta') {
        if ($c === 'turno') return true;
        if ($c === 'chats') return in_array($p[1] ?? '', [$uid, $ctx['perfil']['escoltaId'] ?? '-'], true);
        if ($c === 'propuestas' || $c === 'bitacora') return ($p[1] ?? '') === $uid;
        if ($c === 'fichacambios') return ($p[1] ?? '') === $uid; // 1.9.94: su solicitud de cambio de datos
        if ($c === 'servicios') {
            $ids = servicios_de_escolta($ctx);
            if (count($p) === 2 && $data && ((($data['escolta']['escId'] ?? '') === ($ctx['perfil']['escoltaId'] ?? '-')) || (($data['escolta2']['escId'] ?? '') === ($ctx['perfil']['escoltaId'] ?? '-')) || (!empty($ctx['perfil']['chofer']) && (($data['conductor']['conId'] ?? '') === ($ctx['perfil']['escoltaId'] ?? '-') || ($data['conductor2']['conId'] ?? '') === ($ctx['perfil']['escoltaId'] ?? '-'))))) return true; /* 1.9.55: segundo chofer */
            return isset($ids[$p[1] ?? '']);
        }
    }
    return false;
}
/* 1.9.62: permisos por operador (perfil.permisos; lo que no está, se permite). El coordinador siempre puede todo. */
const PERMISOS_OP = ['crearSrv', 'eliminar', 'aprobar', 'registros', 'flota'];
function rcc_lic_fn($f) { if (!function_exists('licencia_funcion')) require_once __DIR__ . '/licencia.php'; try { return licencia_funcion($f); } catch (Throwable $e) { return true; } }
function permiso_op($ctx, $k) { if (($ctx['rol'] ?? '') !== 'operador') return true; if (!rcc_lic_fn('permisos')) return true; /* 1.9.67: sin la función del plan, el operador tiene todos los permisos (como antes de 1.9.62) */ return (($ctx['perfil']['permisos'][$k] ?? true) !== false); }
function puede_escribir(&$ctx, $path, $old, $new) {
    $p = explode('/', $path); $c = $p[0]; $rol = $ctx['rol']; $uid = $ctx['id'];
    if ($c === 'perfiles') {
        if ($rol === 'admin') return true;
        return ($p[1] ?? '') === $uid && $new !== null; // su propio perfil (campos protegidos se conservan aparte)
    }
    if ($rol === 'admin') return true;
    if (in_array($c, ['config', 'invitaciones', 'aprobaciones', 'fichacambios'], true)) return false; // 1.9.94: las solicitudes de ficha solo por r=ficha_*
    if ($c === 'chatsadm') return $rol === 'operador' && cad_propio($ctx, $p[1] ?? '');
    if ($c === 'directorio' && ($p[1] ?? '') === 'admins') return false; // lista de coordinadores: solo la escribe un coordinador
    if ($rol === 'operador') {
        $n = count($p);
        if ($c === 'servicios' && $n === 2) { if ($new === null && $old !== null && !permiso_op($ctx, 'eliminar')) return false; if ($old === null && $new !== null && !permiso_op($ctx, 'crearSrv')) return false; }
        if (in_array($c, ['escoltas', 'conductores', 'camiones', 'clientes'], true)) {
            if ($n === 4 && ($p[2] ?? '') === 'registros') return permiso_op($ctx, 'flota') && ($new !== null || permiso_op($ctx, 'eliminar'));
            if ($n === 2) { if ($new === null && !permiso_op($ctx, 'eliminar')) return false; if (!permiso_op($ctx, 'registros')) return false; }
        }
        if ($c === 'propuestas' && $n === 4 && !permiso_op($ctx, 'aprobar')) { $o = (array) json_decode(json_encode($old), true); $w = (array) json_decode(json_encode($new), true); if (($o['rev'] ?? '') !== ($w['rev'] ?? '')) return false; }
        return true;
    }
    if ($rol === 'escolta') return ($c === 'chats' && in_array($p[1] ?? '', [$uid, $ctx['perfil']['escoltaId'] ?? '-'], true)) || (in_array($c, ['propuestas', 'bitacora'], true) && ($p[1] ?? '') === $uid);
    /* 1.9.61: el cliente (visitante) solo crea solicitudes de servicio suyas, pendientes y de sus empresas; no las cambia después */
    if ($rol === 'visitante' && $c === 'solicitudes' && count($p) === 2 && $old === null && $new !== null) {
        if (!rcc_lic_fn('portal_cliente')) return false; // 1.9.67: el portal del cliente depende del plan
        $n = (array) json_decode(json_encode($new), true);
        return (string) ($n['uid'] ?? '') === (string) $uid && ($n['estado'] ?? '') === 'pendiente' && visitante_empresa($ctx, $n['cliente'] ?? '');
    }
    return false;
}
// Campos del perfil que solo el servidor/coordinador cambia
function proteger_perfil(&$ctx, $path, $old, $new) {
    if ($new === null) return $new;
    // Correo, teléfono y Telegram reciben los códigos de verificación en 2 pasos: solo se cambian con la clave (endpoint contacto_cambiar)
    $propio = ($path === 'perfiles/' . $ctx['id']);
    if ($ctx['rol'] === 'admin' && !$propio) return $new;
    $prot = ['rol', 'usuario', 'invitado', 'escoltaId', 'pinHash', 'horario', 'empresas', 'permisos']; // 1.6.40: el visitante no puede cambiarse sus empresas
    if ($propio && $ctx['rol'] !== 'escolta') $prot = array_merge($prot, ['correo', 'tel', 'telegram']);
    if ($ctx['rol'] === 'admin') $prot = array_diff($prot, ['rol', 'usuario', 'invitado', 'escoltaId', 'pinHash', 'horario', 'permisos']);
    foreach ($prot as $k) {
        if (is_object($old) && property_exists($old, $k)) $new->$k = $old->$k; else unset($new->$k);
    }
    return $new;
}

/* 1.9.18: cada custodio, chofer y camión tiene su id; al cambiar su ficha (nombre, documento, teléfono, vehículo, placa…) el cambio
   pasa a TODOS los servicios que lo llevan (en ruta, programados y entregados) y al nombre de su GPS. Solo se copian los campos que
   cambiaron en la ficha, para no pisar lo que se corrigió a mano en un servicio. Debe ir dentro de la transacción de la escritura. */
function fichas_propagar($path, $old, $new, $autor) {
    if (!preg_match('#^(escoltas|conductores|camiones)/([A-Za-z0-9_-]+)$#', (string) $path, $m) || $old === null || $new === null) return 0;
    $col = $m[1]; $id = $m[2]; $O = (array) a_arr($old); $N = (array) a_arr($new);
    $cambio = function ($k) use ($O, $N) { return json_encode($O[$k] ?? '') !== json_encode($N[$k] ?? ''); };
    $nPl = function ($p) { return strtoupper(preg_replace('/\s+/', '', (string) $p)); };
    // ficha → campos del servicio
    if ($col === 'camiones') {
        $mm = fn($x) => trim(implode(' ', array_filter([trim((string) ($x['marca'] ?? '')), trim((string) ($x['modelo'] ?? ''))])));
        $pl = $cambio('placa'); $mc = $mm($O) !== $mm($N); if (!$pl && !$mc) return 0;
        $placaVieja = $nPl($O['placa'] ?? '');
    } else {
        $C = $col === 'escoltas' ? ['nombre', 'cedula', 'docTipo', 'tel', 'vehiculo', 'tipoVeh', 'armado', 'foto'] : ['nombre', 'cedula', 'docTipo', 'tel', 'foto'];
        $C = array_values(array_filter($C, $cambio)); if (!$C) return 0;
    }
    $n = 0;
    foreach (q("SELECT path, data FROM docs WHERE coll='servicios' AND eliminado=0 AND data LIKE ?", ['%' . ($col === 'camiones' && !empty($placaVieja) ? '' : $id) . '%'])->fetchAll() as $r) {
        $s = json_decode((string) $r['data'], true); if (!is_array($s)) continue; $toca = false;
        if ($col === 'camiones') {
            $es = ($s['camId'] ?? '') === $id || (empty($s['camId']) && $placaVieja !== '' && $nPl($s['placa'] ?? '') === $placaVieja);
            if (!$es) continue;
            if ($pl && $nPl($s['placa'] ?? '') !== $nPl($N['placa'] ?? '')) { $s['placa'] = $nPl($N['placa'] ?? ''); $toca = true; }
            if ($mc && (string) ($s['marca'] ?? '') !== $mm($N)) { $s['marca'] = $mm($N); $toca = true; }
            if ($toca) $s['camId'] = $id;
        } else {
            $ranuras = $col === 'escoltas' ? [['escolta', 'escId'], ['escolta2', 'escId'], ['conductor', 'conId']] : [['conductor', 'conId']];
            foreach ($ranuras as [$k, $kid]) {
                if (!is_array($s[$k] ?? null) || (string) ($s[$k][$kid] ?? '') !== $id) continue;
                foreach ($C as $f) { if ($k === 'conductor' && !in_array($f, ['nombre', 'cedula', 'docTipo', 'tel', 'foto'], true)) continue;
                    if (!array_key_exists($f, $N) && !array_key_exists($f, $s[$k])) continue;
                    if (json_encode($s[$k][$f] ?? null) !== json_encode($N[$f] ?? '')) { $s[$k][$f] = $N[$f] ?? ''; $toca = true; } }
            }
        }
        if ($toca) { doc_put($r['path'], $s, 'servidor'); $n++; }
    }
    // nombre del GPS asignado y del chat con la sala
    if ($col !== 'camiones' && in_array('nombre', $C, true) && trim((string) ($N['nombre'] ?? '')) !== '') {
        try { q('UPDATE gps_dispositivos SET asig_nombre=? WHERE asig_id=?', [mb_substr((string) $N['nombre'], 0, 120), $id]); } catch (Throwable $e) {}
        $ch = doc_get('chats/' . $id); if (is_array($ch) && ($ch['nombre'] ?? '') !== $N['nombre']) { $ch['nombre'] = $N['nombre']; doc_put('chats/' . $id, $ch, 'servidor'); }
    }
    if ($n) auditar('ficha_propagada', $path . ' → ' . $n . ' servicio(s)', is_string($autor) ? $autor : null);
    return $n;
}

/* 1.9.18: documentos vencidos del personal y del camión de un servicio (licencia, SOAT, tecnomecánica, porte de arma, certificado médico).
   Con alguno vencido el servicio no puede iniciar la ruta. Devuelve textos como «SOAT del camión ABC123 (venció el 2026-10-01)». */
function fichas_vencidas($s, $idioma = 'es') {
    $hoy = date('Y-m-d'); $out = [];
    // 1.9.19: el detalle sale en el idioma de quien envía el reporte (también el teléfono del custodio)
    static $TR = ['Licencia' => ['Licence', 'Licença'], 'SOAT' => ['Mandatory insurance (SOAT)', 'Seguro obrigatório (SOAT)'], 'Tecnomecánica' => ['Technical inspection', 'Inspeção técnica'],
        'Porte de arma' => ['Weapon permit', 'Porte de arma'], 'Certificado médico' => ['Medical certificate', 'Atestado médico'], 'del custodio' => ['of escort', 'da escolta'], 'del custodio 2' => ['of escort 2', 'da escolta 2'],
        'del chofer' => ['of driver', 'do motorista'], 'del camión' => ['of truck', 'do caminhão'], 'venció el' => ['expired on', 'venceu em']];
    $t = function ($x) use ($idioma, $TR) { return $idioma === 'es' || !isset($TR[$x]) ? $x : $TR[$x][$idioma === 'en' ? 0 : 1]; };
    $rev = function ($f, $L, $quien) use ($hoy, &$out, $t) { if (!is_array($f)) return; [$rol, $nomP] = $quien; foreach ($L as [$k, $nom]) { $v = (string) ($f[$k] ?? ''); if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && $v < $hoy) $out[] = $t($nom) . ' ' . $t($rol) . ' ' . $nomP . ' (' . $t('venció el') . ' ' . date('d/m/Y', strtotime($v)) . ')'; } };
    foreach ([['escolta', 'del custodio'], ['escolta2', 'del custodio 2']] as [$k, $et]) { $id = (string) ($s[$k]['escId'] ?? ''); if ($id === '' || !empty($s['sinEscolta']) && $k === 'escolta') continue;
        $f = doc_get('escoltas/' . $id); if (!$f) continue; $q = [$et, (string) ($f['nombre'] ?? '')];
        $rev($f, array_merge([['licVence', 'Licencia'], ['soatVence', 'SOAT'], ['tecnoVence', 'Tecnomecánica']], !empty($f['armado']) ? [['permVence', 'Porte de arma']] : []), $q); }
    $cid = (string) ($s['conductor']['conId'] ?? ''); if ($cid !== '') { $f = doc_get('conductores/' . $cid) ?: doc_get('escoltas/' . $cid); if ($f) $rev($f, [['licVence', 'Licencia'], ['medVence', 'Certificado médico']], ['del chofer', (string) ($f['nombre'] ?? '')]); }
    $cam = !empty($s['camId']) ? doc_get('camiones/' . $s['camId']) : null; $pl = strtoupper(preg_replace('/\s+/', '', (string) ($s['placa'] ?? '')));
    if (!$cam && $pl !== '') foreach (q("SELECT data FROM docs WHERE coll='camiones' AND eliminado=0 AND data LIKE ?", ['%' . $pl . '%'])->fetchAll() as $r) { $x = json_decode((string) $r['data'], true); if (strtoupper(preg_replace('/\s+/', '', (string) ($x['placa'] ?? ''))) === $pl) { $cam = $x; break; } }
    if ($cam) $rev($cam, [['soatVence', 'SOAT'], ['tecnoVence', 'Tecnomecánica']], ['del camión', (string) ($cam['placa'] ?? '')]);
    return $out;
}

/* 1.9.94: ¿el chofer que se asigna ya tiene otro servicio sin entregar? Devuelve el mensaje o ''. Solo se revisa al asignar
   (cambia el chofer o se crea el servicio): un servicio que ya existía así no queda bloqueado. Se identifica por id o por cédula. */
function chofer_ocupado($path, $old, $new) {
    if (($new['estado'] ?? '') === 'entregado' || !empty($new['ejemplo'])) return '';
    $id = fn($c) => trim((string) ($c['conId'] ?? '')); $ced = fn($c) => preg_replace('/\D/', '', (string) ($c['cedula'] ?? ''));
    $nuevos = [];
    foreach (['conductor', 'conductor2'] as $k) { $c = (array) ($new[$k] ?? []); if ($id($c) === '' && strlen($ced($c)) < 5) continue;
        $antes = false; foreach (['conductor', 'conductor2'] as $k2) { $o = (array) ($old[$k2] ?? []); if (($id($c) !== '' && $id($o) === $id($c)) || (strlen($ced($c)) >= 5 && $ced($o) === $ced($c))) $antes = true; }
        if (!$antes) $nuevos[] = $c; }
    if (!$nuevos) return '';
    foreach (q("SELECT path, data FROM docs WHERE coll='servicios' AND eliminado=0 AND path<>?", [$path])->fetchAll() as $r) {
        $d = json_decode((string) $r['data'], true); if (!is_array($d) || ($d['estado'] ?? '') === 'entregado' || !empty($d['ejemplo']) || !empty($d['archivado'])) continue;
        foreach ($nuevos as $c) foreach (['conductor', 'conductor2'] as $k) { $o = (array) ($d[$k] ?? []);
            if (($id($c) !== '' && $id($o) === $id($c)) || (strlen($ced($c)) >= 5 && $ced($o) === $ced($c)))
                return 'El chofer ' . trim((string) ($c['nombre'] ?? $o['nombre'] ?? '')) . ' ya tiene el servicio ' . ($d['numero'] ?? '') . ' sin entregar. Un chofer no puede manejar dos camiones a la vez: entregue o cambie ese servicio primero.'; }
    }
    return '';
}

/* 1.9.95: logo (id de foto) de cada cliente, por nombre normalizado. Para que la app del custodio o chofer lo muestre en sus servicios. */
function clientes_logos() {
    static $L = null; if ($L !== null) return $L; $L = [];
    foreach (q("SELECT data FROM docs WHERE coll='clientes' AND eliminado=0")->fetchAll() as $r) { $d = json_decode((string) $r['data'], true);
        if (is_array($d) && !empty($d['foto']) && !empty($d['nombre'])) $L[emp_norm($d['nombre'])] = (string) $d['foto']; }
    return $L;
}
