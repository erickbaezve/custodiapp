<?php
require_once __DIR__ . '/docs.php';
require_once __DIR__ . '/seguridad.php';

// 1.9.15: el coordinador la elige en Mi empresa → Seguridad (1 a 90 días); si no, la del archivo de configuración (30)
function sesion_dias() { static $d = null; if ($d !== null) return $d; $v = (int) ((doc_get('config/general') ?: [])['seguridad']['sesionDias'] ?? 0); $d = $v >= 1 && $v <= 365 ? $v : (int) cfg('sesion_dias', 30); return $d; } // larga: la app trabaja sin internet
// 1.6.91: en la app de Android/iPhone la sesión no caduca (10 años; solo se cierra al salir, desde «Sesiones» o si se desactiva el usuario)
function sesion_app() { return ($_SERVER['HTTP_X_RCC_APP'] ?? '') === '1'; }
// 1.9.2: custodios y choferes (rol escolta) tampoco caducan en el navegador (web app en Android, iPhone, Windows y Mac):
// en carretera sin datos no podrían volver a ingresar. Solo se cierra al salir, desde Sesiones, al desactivar el usuario o tras 90 días sin uso.
/* 1.9.68 (auditoría AUTH-01/AUTH-02): ninguna sesión vive para siempre.
   · Teléfono (app) y custodios/choferes: sesión larga para trabajar sin señal, pero con TOPE ABSOLUTO de 180 días desde el ingreso
     (antes 10 años) y se cierra tras 30 días sin usarse (antes 90). Coordinadores, operadores y visitantes en el navegador: los días
     elegidos en Seguridad (1 a 90, deslizante) y un tope absoluto de 90 días.
   · Rotación: cada 7 días el servidor entrega un token nuevo (encabezado X-RCC-Token) a la app que lo pide (X-RCC-Rota: 1). El token
     anterior sigue valiendo 3 días (por las peticiones que ya iban en camino o en la cola sin señal) y 2 minutos después de que se usa
     el nuevo. Un token robado deja de servir a la semana aunque nadie lo revoque; revocar (Sesiones, desactivar usuario, cambiar el
     contacto, restaurar un respaldo) borra la sesión y su sucesora. */
const SES_LARGA_TOPE_DIAS = 180; const SES_LARGA_INACTIVA_DIAS = 30; const SES_WEB_TOPE_DIAS = 90; const SES_ROTA_DIAS = 7; const SES_GRACIA_MS = 3 * 86400000;
function sesion_larga($rol = null) { return sesion_app() || $rol === 'escolta'; }
function sesion_ms($rol = null) { return (sesion_larga($rol) ? SES_LARGA_TOPE_DIAS : sesion_dias()) * 86400000; }
function esquema_sesiones_rot() { static $h = false; if ($h) return; $h = true; if (ajuste('esq_ses_rot3', '') === '1') return;
    foreach (['origen BIGINT NULL', 'rotado BIGINT NULL', 'sucesor VARCHAR(64) NULL', 'larga INT NULL', 'familia VARCHAR(64) NULL'] as $c) { try { db()->exec('ALTER TABLE sesiones ADD COLUMN ' . $c); } catch (Throwable $e) {} }
    // 1.9.69 (auditoría AUTH-05): marcas de tokens revocados (solo la huella), para rechazar y registrar si alguien vuelve a usarlos
    try { db()->exec('CREATE TABLE IF NOT EXISTS sesiones_revocadas (token_hash CHAR(64) PRIMARY KEY, familia VARCHAR(64) NULL, usuario_id VARCHAR(40) NULL, t BIGINT NOT NULL, motivo VARCHAR(40) NULL)' . (es_sqlite() ? '' : ' DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci')); } catch (Throwable $e) {}
    foreach (['sesiones_familia ON sesiones (familia)', 'sesiones_sucesor ON sesiones (sucesor)', 'sesrev_t ON sesiones_revocadas (t)'] as $ix) { try { db()->exec('CREATE INDEX ' . (es_sqlite() ? 'IF NOT EXISTS ' : '') . $ix); } catch (Throwable $e) {} }
    ajuste_guardar('esq_ses_rot3', '1'); }
/* 1.9.69 (auditoría AUTH-05): familia de una sesión = todos los tokens de la misma cadena de rotación (antecesores y sucesores).
   Se reconoce por la columna «familia» y, para sesiones rotadas en 1.9.68 (sin familia), siguiendo los enlaces «sucesor». */
function sesion_familia($th, $bloquear = false) {
    esquema_sesiones_rot(); $fu = $bloquear && !es_sqlite() ? ' FOR UPDATE' : '';
    $r = q1('SELECT familia FROM sesiones WHERE token_hash=?' . $fu, [$th]); $vis = [$th => 1]; $pend = [$th];
    if ($r && $r['familia']) foreach (q('SELECT token_hash FROM sesiones WHERE familia=?' . $fu, [$r['familia']])->fetchAll() as $x) { if (!isset($vis[$x['token_hash']])) { $vis[$x['token_hash']] = 1; $pend[] = $x['token_hash']; } }
    while ($pend) { $h = array_pop($pend);
        foreach (array_merge(q('SELECT token_hash FROM sesiones WHERE sucesor=?' . $fu, [$h])->fetchAll(), q('SELECT sucesor AS token_hash FROM sesiones WHERE token_hash=? AND sucesor IS NOT NULL' . $fu, [$h])->fetchAll()) as $x) { $k = (string) $x['token_hash']; if ($k !== '' && !isset($vis[$k])) { $vis[$k] = 1; $pend[] = $k; } } }
    return array_keys($vis);
}
/* Revoca la familia completa (cerrar sesión, «Sesiones», topes): borra todos sus tokens y deja la marca de revocado de cada uno.
   1.9.71 (auditoría AUTH-06): la familia se busca y se BLOQUEA dentro de la misma transacción que la revoca (SQLite: BEGIN IMMEDIATE;
   MySQL: FOR UPDATE sobre sus filas). Una rotación simultánea espera: si termina antes, su sucesor ya es parte de la familia y se revoca;
   si llega después, su «UPDATE … WHERE sucesor IS NULL» no encuentra la fila y no crea ningún sucesor. Con reintento ante interbloqueo. */
function sesion_revocar_familia($th, $motivo = 'cierre') {
    esquema_sesiones_rot();
    [$n, $uid] = db_reintentar(function () use ($th, $motivo) {
        $tx = tx_ini();
        try {
            $r = q1('SELECT familia, usuario_id FROM sesiones WHERE token_hash=?' . (es_sqlite() ? '' : ' FOR UPDATE'), [$th]);
            $uid = (string) ($r['usuario_id'] ?? ''); $fam = (string) ($r['familia'] ?? '');
            $L = sesion_familia($th, true);
            foreach ($L as $h) { q((es_sqlite() ? 'INSERT OR IGNORE' : 'INSERT IGNORE') . ' INTO sesiones_revocadas (token_hash, familia, usuario_id, t, motivo) VALUES (?,?,?,?,?)', [$h, $fam ?: null, $uid ?: null, ahora_ms(), mb_substr($motivo, 0, 40)]); q('DELETE FROM sesiones WHERE token_hash=?', [$h]); }
            if ($fam !== '') q('DELETE FROM sesiones WHERE familia=?', [$fam]); // por si quedó alguna fila de la familia sin enlace
            if ($tx) tx_ok(); return [count($L), $uid];
        } catch (Throwable $e) { if ($tx) tx_mal(); throw $e; }
    });
    try { auditar('sesion_revocada', $motivo . ' · ' . $n . ' token(s) de la familia', $uid ?: null); } catch (Throwable $e) {}
    return $n;
}
/* 1.9.69: revoca TODAS las sesiones de un usuario (desactivarlo, cambiar el contacto, restablecer la verificación…), con marca de revocado. */
function sesion_revocar_usuario($uid, $motivo = 'usuario', $excepto = null) {
    esquema_sesiones_rot(); $n = 0; $t = ahora_ms();
    foreach (q('SELECT token_hash, familia FROM sesiones WHERE usuario_id=?', [(string) $uid])->fetchAll() as $r) { if ($excepto !== null && $r['token_hash'] === $excepto) continue;
        q((es_sqlite() ? 'INSERT OR IGNORE' : 'INSERT IGNORE') . ' INTO sesiones_revocadas (token_hash, familia, usuario_id, t, motivo) VALUES (?,?,?,?,?)', [$r['token_hash'], $r['familia'], (string) $uid, $t, mb_substr($motivo, 0, 40)]);
        $n += q('DELETE FROM sesiones WHERE token_hash=?', [$r['token_hash']])->rowCount(); }
    return $n;
}
function crear_sesion($u) {
    if (($u['rol'] ?? '') === 'admin') migrar_sin_claves(); // 1.7.4
    $tok = bin2hex(random_bytes(32)); $t = ahora_ms();
    // Sesión única: al entrar se cierran las sesiones viejas (las activas se rechazan antes en sesion_unica)
    if (sesion_unica_activa()) sesion_revocar_usuario($u['id'], 'nuevo_ingreso');
    esquema_sesiones_rot();
    q('INSERT INTO sesiones (token_hash, usuario_id, creado, expira, agente, visto, ip, origen, rotado, larga, familia) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
      [hash('sha256', $tok), $u['id'], $t, $t + sesion_ms($u['rol'] ?? null), mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 200), $t, ip_cliente(), $t, $t, sesion_larga($u['rol'] ?? null) ? 1 : 0, hash('sha256', $tok)]);
    q('UPDATE usuarios SET intentos=0, bloqueado_hasta=0, ultimo_ingreso=? WHERE id=?', [$t, $u['id']]);
    $secure = function_exists('es_https') ? es_https() : (($_SERVER['HTTPS'] ?? '') && $_SERVER['HTTPS'] !== 'off');
    // Solo sirve para mostrar fotos en <img>; HttpOnly, Secure (con HTTPS) y SameSite=Strict
    setcookie('rcc_tok', $tok, ['expires' => time() + sesion_dias() * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict', 'secure' => $secure]);
    return $tok;
}
function token_actual() {
    $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (!$h && function_exists('getallheaders')) { foreach (getallheaders() as $k => $v) if (strtolower($k) === 'authorization') $h = $v; }
    if (stripos($h, 'Bearer ') === 0) return trim(substr($h, 7));
    if (!empty($_SERVER['HTTP_X_RCC_TOKEN'])) return $_SERVER['HTTP_X_RCC_TOKEN'];
    // La cookie solo sirve para mostrar fotos (<img>); el resto exige el encabezado (protege contra CSRF)
    return (($_GET['r'] ?? '') === 'foto') ? ($_COOKIE['rcc_tok'] ?? '') : '';
}
function usuario_actual($obligatorio = true) {
    $tok = token_actual();
    if ($tok) {
        esquema_sesiones_rot(); $th = hash('sha256', $tok);
        $s = q1('SELECT * FROM sesiones WHERE token_hash=?', [$th]);
        if ($s) { $orig = (int) ($s['origen'] ?? 0) ?: (int) $s['creado']; $larga = isset($s['larga']) && $s['larga'] !== null ? (int) $s['larga'] === 1 : ((int) $s['expira'] - ahora_ms() > 400 * 86400000);
            $tope = ($larga ? SES_LARGA_TOPE_DIAS : SES_WEB_TOPE_DIAS) * 86400000; $vis = (int) ($s['visto'] ?? 0) ?: (int) $s['creado'];
            $mot = ahora_ms() - $orig > $tope ? 'tope de ' . ($larga ? SES_LARGA_TOPE_DIAS : SES_WEB_TOPE_DIAS) . ' días' : ($larga && $vis < ahora_ms() - SES_LARGA_INACTIVA_DIAS * 86400000 ? SES_LARGA_INACTIVA_DIAS . ' días sin uso' : '');
            if ($mot !== '') { sesion_revocar_familia($th, 'caducada');
                try { auditar('sesion_caducada', $mot, (string) $s['usuario_id']); } catch (Throwable $e) {} $s = null; } }
        // 1.9.69 (AUTH-05): un token revocado que vuelve a usarse se rechaza y queda registrado (una vez por hora por familia)
        elseif ($rv = q1('SELECT familia, usuario_id, motivo FROM sesiones_revocadas WHERE token_hash=?', [$th])) {
            $kk = 'sesreu:' . substr(hash('sha256', (string) ($rv['familia'] ?: $th)), 0, 20);
            if (ahora_ms() - (int) ajuste($kk, 0) > 3600000) { ajuste_guardar($kk, (string) ahora_ms()); try { auditar('sesion_revocada_reusada', 'token revocado (' . $rv['motivo'] . ') usado otra vez desde ' . ip_cliente(), $rv['usuario_id'], 'aviso'); } catch (Throwable $e) {} } }
        // un token reemplazado por rotación cuyo plazo de gracia terminó: se rechaza y queda registrado (posible copia del token viejo)
        if ($s && $s['expira'] <= ahora_ms() && !empty($s['sucesor'])) { $kk = 'sesvie:' . substr($th, 0, 20);
            if (ahora_ms() - (int) ajuste($kk, 0) > 3600000) { ajuste_guardar($kk, (string) ahora_ms()); try { auditar('sesion_token_viejo', 'token ya rotado usado tras su plazo de gracia desde ' . ip_cliente(), (string) $s['usuario_id'], 'aviso'); } catch (Throwable $e) {} } }
        if ($s && $s['expira'] > ahora_ms()) {
            if ((int) ($s['visto'] ?? 0) < ahora_ms() - 60000) q('UPDATE sesiones SET visto=?, ip=? WHERE token_hash=?', [ahora_ms(), ip_cliente(), hash('sha256', $tok)]);
            $u = q1('SELECT * FROM usuarios WHERE id=? AND activo=1', [$s['usuario_id']]);
            if ($u) {
                // renovación deslizante (nunca más allá del tope absoluto; una sesión ya reemplazada por rotación no se renueva)
                $orig = (int) ($s['origen'] ?? 0) ?: (int) $s['creado']; $lg = sesion_larga($u['rol']) || (int) ($s['larga'] ?? 0) === 1;
                $max = $orig + ($lg ? SES_LARGA_TOPE_DIAS : SES_WEB_TOPE_DIAS) * 86400000;
                if (empty($s['sucesor']) && $s['expira'] - ahora_ms() < sesion_ms($u['rol']) / 2)
                    q('UPDATE sesiones SET expira=? WHERE token_hash=?', [min($max, ahora_ms() + sesion_ms($u['rol'])), $th]);
                // el token nuevo ya se está usando: el anterior vale solo 2 minutos más
                q('UPDATE sesiones SET expira=? WHERE sucesor=? AND expira>?', [ahora_ms() + 120000, $th, ahora_ms() + 120000]);
                // rotación cada 7 días (solo si la app sabe guardar el token nuevo)
                /* 1.9.69 (auditoría AUTH-05): rotación ATÓMICA. El «UPDATE … WHERE sucesor IS NULL» toma el bloqueo de escritura y solo una
                   petición lo logra (rowCount = 1): esa crea el único sucesor, en la misma transacción. Las demás peticiones simultáneas
                   siguen con el token actual (que conserva su gracia) y no generan otro. */
                if (empty($s['sucesor']) && ($_SERVER['HTTP_X_RCC_ROTA'] ?? '') === '1' && ahora_ms() - ((int) ($s['rotado'] ?? 0) ?: (int) $s['creado']) > SES_ROTA_DIAS * 86400000 && !headers_sent()) {
                    $nt = bin2hex(random_bytes(32)); $nh = hash('sha256', $nt); $gano = false;
                    $tx = tx_ini();
                    try {
                        $gano = q('UPDATE sesiones SET sucesor=?, expira=? WHERE token_hash=? AND sucesor IS NULL AND expira>?', [$nh, min((int) $s['expira'], ahora_ms() + SES_GRACIA_MS), $th, ahora_ms()])->rowCount() === 1;
                        if ($gano) q('INSERT INTO sesiones (token_hash, usuario_id, creado, expira, agente, visto, ip, origen, rotado, larga, familia) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [$nh, $s['usuario_id'], ahora_ms(), $s['expira'], $s['agente'] ?? '', ahora_ms(), ip_cliente(), $orig, ahora_ms(), $lg ? 1 : 0, ($s['familia'] ?? '') ?: $th]);
                        if ($tx) tx_ok();
                    } catch (Throwable $e) { if ($tx) tx_mal(); $gano = false; error_log('[rcc] rotación de sesión: ' . $e->getMessage()); }
                    if ($gano) { header('X-RCC-Token: ' . $nt); $tok = $nt; }
                }
                // Autorreparación: si el navegador no tiene la cookie de fotos (sesión anterior a la actualización, cookie borrada), se vuelve a poner
                if (($_COOKIE['rcc_tok'] ?? '') !== $tok && !headers_sent()) {
                    $secure = function_exists('es_https') ? es_https() : (($_SERVER['HTTPS'] ?? '') && $_SERVER['HTTPS'] !== 'off');
                    setcookie('rcc_tok', $tok, ['expires' => time() + sesion_dias() * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict', 'secure' => $secure]);
                }
                return $u;
            }
        }
    }
    if ($obligatorio) responder(['error' => 'sesion', 'mensaje' => 'Sesión vencida. Ingrese de nuevo.'], 401);
    return null;
}
/* Sesión única por usuario (Configuración → Seguridad, activa por defecto).
   Si el usuario tiene una sesión usada en los últimos N minutos en otro equipo, debe cerrarla allí primero
   (o pedir al coordinador «Cerrar sesiones» en Usuarios). Las sesiones sin uso se cierran solas. */
function sesion_unica_activa() { $s = (doc_get('config/general') ?: [])['seguridad'] ?? []; return ($s['sesionUnica'] ?? true) !== false; }
function sesion_unica($u) {
    if (!sesion_unica_activa()) return;
    // Una sesión sin uso se libera a los 10 minutos (configurable: 10 min a 8 horas)
    $S = (doc_get('config/general') ?: [])['seguridad'] ?? [];
    $min = max(5, min(480, (int) ($S['sesionMin'] ?? 10)));
    $o = q1('SELECT agente, visto, creado FROM sesiones WHERE usuario_id=? AND expira>? AND (visto>? OR (visto IS NULL AND creado>?)) ORDER BY creado DESC LIMIT 1', [$u['id'], ahora_ms(), ahora_ms() - $min * 60000, ahora_ms() - $min * 60000]);
    if (!$o) return;
    $ag = (string) ($o['agente'] ?? ''); $eq = preg_match('/Android/i', $ag) ? 'un Android' : (preg_match('/iPhone|iPad/i', $ag) ? 'un iPhone' : (preg_match('/Windows/i', $ag) ? 'un computador Windows' : (preg_match('/Mac OS/i', $ag) ? 'una Mac' : 'otro equipo')));
    auditar('sesion_rechazada', 'sesión abierta en ' . $eq, $u['id'], 'aviso');
    responder(['error' => 'sesion_activa', 'mensaje' => "Este usuario ya tiene una sesión abierta en $eq (último uso: " . hora_local((int) ($o['visto'] ?: $o['creado'])) . "). Cierre sesión en ese equipo primero, o pida al coordinador «Cerrar sesiones» en Usuarios. Si no lo usa, se libera sola en $min minutos."], 409);
}
function bloqueado($u) { return $u && $u['bloqueado_hasta'] > ahora_ms(); }
function fallo_ingreso($u) {
    if (!$u) return;
    $n = $u['intentos'] + 1; $hasta = $n >= 5 ? ahora_ms() + 5 * 60000 : 0;
    q('UPDATE usuarios SET intentos=?, bloqueado_hasta=? WHERE id=?', [$n >= 5 ? 0 : $n, $hasta, $u['id']]);
    if ($n >= 5 && function_exists('aviso_ataque')) aviso_ataque('Cuenta bloqueada por 5 intentos fallidos', (string) ($u['usuario'] ?? ''));
}
function usr_norm($u) { return strtolower(trim((string)$u)); }
function ced_norm($c) { return preg_replace('/[^0-9]/', '', (string)$c); }
// Pasaporte u otro documento con letras: se conservan letras y números
function doc_norm($c, $t = '') { return in_array(strtoupper((string) $t), ['PA', 'OT'], true) ? strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $c)) : ced_norm($c); }
function code_norm($c) { return preg_replace('/[^A-Z0-9]/', '', strtoupper((string)$c)); }

function info_sesion($u, $tok) {
    $o = ['token' => $tok, 'usuario' => ['id' => $u['id'], 'rol' => $u['rol'], 'nombre' => $u['nombre'], 'usuario' => $u['usuario']]];
    if (($d = dos_fuerte_dias($u)) !== null) $o['usuario']['fuerte_dias'] = $d; // 1.9.19: días que le quedan para configurar app de códigos o passkey
    return $o;
}
/* 1.9.19: doble factor fuerte obligatorio para coordinadores (Configuración → Seguridad). Con la opción encendida, el coordinador
   solo entra con app de códigos o passkey / llave de seguridad (no con un código por correo, SMS, WhatsApp o Telegram, que puede
   recibir quien tome su correo o su Telegram). Quien aún no tiene ninguno dispone de 7 días; después no puede entrar hasta que el
   coordinador principal le restablezca la verificación (le da otros 7 días). Emergencia: 'dos_fuerte_off' => true en config.local.php. */
function dos_fuerte_exigido($u) {
    if (($u['rol'] ?? '') !== 'admin' || cfg('dos_fuerte_off')) return false;
    return !empty(((doc_get('config/general') ?: [])['seguridad']['adminFuerte'] ?? false));
}
function dos_fuerte_metodos($u) { $l = []; if (!empty($u['totp'])) $l[] = 'app'; if (function_exists('passkeys_de') && passkeys_de($u['id'])) $l[] = 'passkey'; return $l; }
function dos_fuerte_dias($u) { // null: no aplica o ya cumple; 0 o más: días que le quedan; negativo: plazo vencido
    if (!dos_fuerte_exigido($u) || dos_fuerte_metodos($u)) return null;
    $pl = (int) ajuste('fuerte_plazo:' . $u['id'], 0); if (!$pl) { $pl = time() + 7 * 86400; ajuste_guardar('fuerte_plazo:' . $u['id'], (string) $pl); }
    return (int) floor(($pl - time()) / 86400);
}

/* El primer coordinador (el más antiguo) es el de mayor jerarquía: solo él quita o elimina a otros coordinadores. */
function primer_admin_id() {
    $r = q1("SELECT id FROM usuarios WHERE rol='admin' ORDER BY creado ASC, id ASC LIMIT 1");
    return $r ? (string) $r['id'] : '';
}

/* Eliminación de raíz de una persona: usuario, sesiones, perfil, invitación, registro de custodio/chofer, 2FA, passkeys y chats. */
function purgar_usuario($uid, $actor) {
    if (!$uid) return;
    sesion_revocar_usuario($uid, 'usuario'); q('DELETE FROM usuarios WHERE id=?', [$uid]);
    doc_put('perfiles/' . $uid, null, $actor);
    foreach (['2fa:', '2fa_disp:', '2fa_canal:', 'totp_p:', '2fa_metodo:', '2fa_cfg:', 'passkeys:', '2fa_dispF:', 'fuerte_plazo:', 'av_eq:'] as $k) { try { ajuste_guardar($k . $uid, ''); } catch (Throwable $e) {} }
    try { foreach (q("SELECT path FROM docs WHERE path LIKE ? AND eliminado=0", ['chats/' . $uid . '/%'])->fetchAll() as $r) doc_put($r['path'], null, $actor); } catch (Throwable $e) {}
}
function purgar_persona($path, $actor) {
    if (!preg_match('#^(perfiles|escoltas|conductores)/([A-Za-z0-9_-]+)$#', $path, $m)) return false;
    $col = $m[1]; $id = $m[2];
    if ($col === 'perfiles') {
        $pf = doc_get($path) ?: []; purgar_usuario($id, $actor);
        if (!empty($pf['invitado'])) { $iv = doc_get('invitaciones/' . $pf['invitado']); if ($iv) { doc_put('invitaciones/' . $pf['invitado'], null, $actor); } }
        if (!empty($pf['escoltaId'])) doc_put(($pf['chofer'] ?? false ? 'conductores/' : 'escoltas/') . $pf['escoltaId'], null, $actor);
        return true;
    }
    doc_put($path, null, $actor);
    foreach (q("SELECT path, data FROM docs WHERE coll='invitaciones' AND eliminado=0")->fetchAll() as $o) {
        $od = json_decode($o['data'], true); if (!$od || ($od['escoltaId'] ?? '') !== $id) continue;
        if (($col === 'conductores') !== !empty($od['chofer'])) continue;
        if (!empty($od['usadoPor'])) purgar_usuario($od['usadoPor'], $actor);
        doc_put($o['path'], null, $actor);
    }
    foreach (q("SELECT path, data FROM docs WHERE coll='perfiles' AND eliminado=0")->fetchAll() as $o) {
        $pd = json_decode($o['data'], true); if (!$pd || ($pd['escoltaId'] ?? '') !== $id || (($col === 'conductores') !== !empty($pd['chofer']))) continue;
        purgar_usuario(substr($o['path'], 9), $actor);
    }
    return true;
}

/* Telegram: @usuario (5-32 letras/números/guion bajo) o número de teléfono con código de país */
function tg_norm($v) { $v = trim((string) $v); if ($v === '') return ''; if (preg_match('/^\+?[\d\s().-]{7,20}$/', $v)) return preg_replace('/[^\d+]/', '', $v); return '@' . ltrim($v, '@'); }
function tg_valido($v) { $v = tg_norm($v); return $v !== '' && (preg_match('/^@[A-Za-z0-9_]{5,32}$/', $v) || preg_match('/^\+?\d{7,15}$/', $v)); }
/* Datos de contacto obligatorios. Usuarios con clave: correo, teléfono y Telegram. Custodio/chofer: cédula y teléfono (correo y Telegram, si se escriben, válidos). */
function contacto_invalido($in, $persona = false) {
    $c = trim((string) ($in['correo'] ?? '')); $t = preg_replace('/\D/', '', (string) ($in['tel'] ?? '')); $g = (string) ($in['telegram'] ?? '');
    if (strlen($t) < 7) return 'El teléfono es obligatorio (con código de país, ej. 584141234567).';
    if ($persona) { if ($c !== '' && !filter_var($c, FILTER_VALIDATE_EMAIL)) return 'Correo no válido.'; if (trim($g) !== '' && !tg_valido($g)) return 'Telegram no válido: use @usuario o el número con código de país.'; return ''; }
    if (!filter_var($c, FILTER_VALIDATE_EMAIL)) return 'El correo es obligatorio y debe ser válido.';
    if (!tg_valido($g)) return 'El usuario de Telegram (@usuario) o el número con código de país es obligatorio.';
    return '';
}
/* 1.7.4: migración única a «sin claves» (antes corría en el endpoint público «estado»). La llaman cron.php y el ingreso de un coordinador. */
function migrar_sin_claves() {
    try {
        if (ajuste('migr_sin_claves', '') === '2') return;
        require_once __DIR__ . '/mensajeria.php'; $pend = 0;
        foreach (q("SELECT * FROM usuarios WHERE rol IN ('admin','operador','visitante') AND clave_hash IS NOT NULL AND clave_hash<>''")->fetchAll() as $uu) {
            $pf = doc_get('perfiles/' . $uu['id']) ?: [];
            if (dos_validos($uu, $pf)) q('UPDATE usuarios SET clave_hash=? WHERE id=?', ['', $uu['id']]); else $pend++;
        }
        if (!$pend) ajuste_guardar('migr_sin_claves', '2');
    } catch (Throwable $e) {}
}
