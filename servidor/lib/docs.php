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
function doc_put($path, $data, $autor = null) {
    if (function_exists('webhook_hook')) webhook_hook($path, $data);
    $rev = siguiente_rev(); $t = ahora_ms();
    $json = $data === null ? null : json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $del = $data === null ? 1 : 0;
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
        if (($d['escolta']['escId'] ?? '') === $esc || (!empty($ctx['perfil']['chofer']) && ($d['conductor']['conId'] ?? '') === $esc)) $ids[substr($r['path'], 10)] = 1;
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
    if ($c === 'chatsadm') return $rol === 'operador' && cad_propio($ctx, $p[1] ?? ''); // chat privado operador ↔ cada administrador
    if ($rol === 'operador') return true;
    if ($rol === 'visitante') {
        // 1.6.40: solo servicios (y sus reportes) de las empresas asignadas al visitante; los entregados no se ven
        if ($c !== 'servicios') return false;
        if (count($p) === 2) { if (!$data) return true; return ($data['estado'] ?? '') !== 'entregado' && visitante_empresa($ctx, $data['cliente'] ?? ''); }
        $ctx['vis_srv'] = $ctx['vis_srv'] ?? [];
        if (!array_key_exists($p[1], $ctx['vis_srv'])) { $sd = doc_get('servicios/' . $p[1]); $ctx['vis_srv'][$p[1]] = $sd ? visitante_empresa($ctx, $sd['cliente'] ?? '') : false; }
        return $ctx['vis_srv'][$p[1]];
    }
    if ($rol === 'escolta') {
        if ($c === 'turno') return true;
        if ($c === 'chats') return in_array($p[1] ?? '', [$uid, $ctx['perfil']['escoltaId'] ?? '-'], true);
        if ($c === 'propuestas' || $c === 'bitacora') return ($p[1] ?? '') === $uid;
        if ($c === 'servicios') {
            $ids = servicios_de_escolta($ctx);
            if (count($p) === 2 && $data && ((($data['escolta']['escId'] ?? '') === ($ctx['perfil']['escoltaId'] ?? '-')) || (!empty($ctx['perfil']['chofer']) && ($data['conductor']['conId'] ?? '') === ($ctx['perfil']['escoltaId'] ?? '-')))) return true;
            return isset($ids[$p[1] ?? '']);
        }
    }
    return false;
}
function puede_escribir(&$ctx, $path, $old, $new) {
    $p = explode('/', $path); $c = $p[0]; $rol = $ctx['rol']; $uid = $ctx['id'];
    if ($c === 'perfiles') {
        if ($rol === 'admin') return true;
        return ($p[1] ?? '') === $uid && $new !== null; // su propio perfil (campos protegidos se conservan aparte)
    }
    if ($rol === 'admin') return true;
    if (in_array($c, ['config', 'invitaciones', 'aprobaciones'], true)) return false;
    if ($c === 'chatsadm') return $rol === 'operador' && cad_propio($ctx, $p[1] ?? '');
    if ($c === 'directorio' && ($p[1] ?? '') === 'admins') return false; // lista de administradores: solo la escribe un administrador
    if ($rol === 'operador') return true;
    if ($rol === 'escolta') return ($c === 'chats' && in_array($p[1] ?? '', [$uid, $ctx['perfil']['escoltaId'] ?? '-'], true)) || (in_array($c, ['propuestas', 'bitacora'], true) && ($p[1] ?? '') === $uid);
    return false;
}
// Campos del perfil que solo el servidor/administrador cambia
function proteger_perfil(&$ctx, $path, $old, $new) {
    if ($new === null) return $new;
    // Correo, teléfono y Telegram reciben los códigos de verificación en 2 pasos: solo se cambian con la clave (endpoint contacto_cambiar)
    $propio = ($path === 'perfiles/' . $ctx['id']);
    if ($ctx['rol'] === 'admin' && !$propio) return $new;
    $prot = ['rol', 'usuario', 'invitado', 'escoltaId', 'pinHash', 'horario', 'empresas']; // 1.6.40: el visitante no puede cambiarse sus empresas
    if ($propio && $ctx['rol'] !== 'escolta') $prot = array_merge($prot, ['correo', 'tel', 'telegram']);
    if ($ctx['rol'] === 'admin') $prot = array_diff($prot, ['rol', 'usuario', 'invitado', 'escoltaId', 'pinHash', 'horario']);
    foreach ($prot as $k) {
        if (is_object($old) && property_exists($old, $k)) $new->$k = $old->$k; else unset($new->$k);
    }
    return $new;
}
