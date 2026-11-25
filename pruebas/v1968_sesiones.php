<?php
/* 1.9.68 (auditoría AUTH-01/02/03): sesiones con tope absoluto, cierre por inactividad, rotación del token cada 7 días con período de
   gracia, revocación efectiva (también del token rotado) y lista de métodos de ingreso que no revela si el usuario existe.
   Levanta su propio servidor (puerto 8082) sobre la base de pruebas. Uso: php pruebas/v1968_sesiones.php <srv> */
ob_start(); $srv = realpath($argv[1]); chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$X = 's' . getmypid(); $sv = null; $uids = [];
$mk = function ($rol, $usr) use (&$uids) { $id = nuevo_id(); q('INSERT INTO usuarios (id, rol, usuario, clave_hash, nombre, creado, activo) VALUES (?,?,?,?,?,?,1)', [$id, $rol, $usr, '', 'Prueba ' . $usr, ahora_ms()]);
  doc_put('perfiles/' . $id, ['rol' => $rol, 'usuario' => $usr, 'nombre' => 'Prueba', 'correo' => $usr . '@x.com'], 't'); $uids[] = $id; return q1('SELECT * FROM usuarios WHERE id=?', [$id]); };
$get = function ($tok, $rota = true, $app = false) { $c = curl_init('http://127.0.0.1:8082/api/index.php?r=yo'); $hd = [];
  curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => array_merge(['Authorization: Bearer ' . $tok], $rota ? ['X-RCC-Rota: 1'] : [], $app ? ['X-RCC-App: 1'] : []),
    CURLOPT_HEADERFUNCTION => function ($c, $l) use (&$hd) { if (preg_match('/^X-RCC-Token:\s*([0-9a-f]{64})/i', $l, $m)) $hd['tok'] = $m[1]; return strlen($l); }]);
  curl_exec($c); return [curl_getinfo($c, CURLINFO_HTTP_CODE), $hd['tok'] ?? null]; };
$H = fn($t) => hash('sha256', $t); $dia = 86400000;
try {
  esquema_sesiones_rot();
  $sv = proc_open(['php', '-S', '127.0.0.1:8082', '-t', $srv], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pp, null, ['PHP_CLI_SERVER_WORKERS' => '2'] + getenv());
  for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', 8082); $i++) usleep(100000);
  $op = $mk('operador', 'op' . $X);
  // 1) sesión web: no rota antes de 7 días; a los 8 días entrega un token nuevo y el viejo sigue con gracia
  $t1 = crear_sesion($op);
  [$c, $nt] = $get($t1); $T('8.9 una sesión nueva funciona y no rota antes de 7 días', $c === 200 && $nt === null);
  q('UPDATE sesiones SET rotado=?, creado=? WHERE token_hash=?', [ahora_ms() - 8 * $dia, ahora_ms() - 8 * $dia, $H($t1)]);
  [$c, $nt] = $get($t1, false); $T('sin «X-RCC-Rota» (equipo que no sabe guardar el token) no se rota', $c === 200 && $nt === null);
  [$c, $nt] = $get($t1); $T('AUTH-02 a los 8 días el servidor entrega un token nuevo', $c === 200 && is_string($nt) && $nt !== $t1);
  $s1 = q1('SELECT * FROM sesiones WHERE token_hash=?', [$H($t1)]); $s2 = q1('SELECT * FROM sesiones WHERE token_hash=?', [$H($nt)]);
  $T('el token anterior queda con 3 días de gracia y apunta al nuevo', $s1 && $s1['sucesor'] === $H($nt) && (int) $s1['expira'] <= ahora_ms() + 3 * $dia + 5000);
  $T('el nuevo conserva el inicio de la sesión (para el tope absoluto)', $s2 && (int) $s2['origen'] === (int) ($s1['origen'] ?: $s1['creado']));
  [$c] = $get($t1); $T('durante la gracia el token anterior sigue sirviendo (peticiones en camino o en cola)', $c === 200);
  [$c, $nt2] = $get($nt); $T('el token nuevo funciona', $c === 200 && $nt2 === null);
  $T('al usarse el nuevo, el anterior queda solo 2 minutos', (int) q1('SELECT expira FROM sesiones WHERE token_hash=?', [$H($t1)])['expira'] <= ahora_ms() + 125000);
  q('UPDATE sesiones SET expira=? WHERE token_hash=?', [ahora_ms() - 1, $H($t1)]);
  [$c] = $get($t1); $T('pasada la gracia el token anterior ya no sirve (401)', $c === 401);
  // 2) revocación: borrar las sesiones del usuario invalida también la rotada
  q('DELETE FROM sesiones WHERE usuario_id=?', [$op['id']]);
  [$c] = $get($nt); $T('8.9 revocar las sesiones del usuario invalida también el token rotado', $c === 401);
  // 3) tope absoluto: web 90 días; app/custodio 180 días aunque se use todos los días
  $t3 = crear_sesion($op); q('UPDATE sesiones SET origen=?, creado=?, rotado=?, expira=? WHERE token_hash=?', [ahora_ms() - 91 * $dia, ahora_ms() - 91 * $dia, ahora_ms() - $dia, ahora_ms() + 20 * $dia, $H($t3)]);
  [$c] = $get($t3); $T('AUTH-02 una sesión de navegador con más de 90 días se cierra aunque se use', $c === 401 && !q1('SELECT 1 AS x FROM sesiones WHERE token_hash=?', [$H($t3)]));
  $T('…y queda en la auditoría', (bool) q1("SELECT 1 AS x FROM auditoria WHERE accion='sesion_caducada' AND usuario_id=?", [$op['id']]));
  $es = $mk('escolta', 'es' . $X); $_SERVER['HTTP_X_RCC_APP'] = '1'; $t4 = crear_sesion($es); unset($_SERVER['HTTP_X_RCC_APP']);
  $s4 = q1('SELECT * FROM sesiones WHERE token_hash=?', [$H($t4)]);
  $T('AUTH-02 la sesión del teléfono ya no es de 10 años: 180 días como máximo', (int) $s4['larga'] === 1 && (int) $s4['expira'] - ahora_ms() <= 180 * $dia + 5000 && (int) $s4['expira'] - ahora_ms() > 170 * $dia);
  q('UPDATE sesiones SET origen=?, creado=?, visto=?, rotado=? WHERE token_hash=?', [ahora_ms() - 100 * $dia, ahora_ms() - 100 * $dia, ahora_ms() - $dia, ahora_ms() - $dia, $H($t4)]);
  [$c] = $get($t4, true, true); $T('una sesión del teléfono de 100 días que se usa sigue valiendo (trabajo sin señal)', $c === 200);
  q('UPDATE sesiones SET visto=? WHERE token_hash=?', [ahora_ms() - 31 * $dia, $H($t4)]);
  [$c] = $get($t4, true, true); $T('…pero tras 30 días sin usarse se cierra', $c === 401);
  $t5 = crear_sesion($es); q('UPDATE sesiones SET origen=?, creado=?, visto=?, rotado=? WHERE token_hash=?', [ahora_ms() - 181 * $dia, ahora_ms() - 181 * $dia, ahora_ms() - 60000, ahora_ms() - $dia, $H($t5)]);
  [$c] = $get($t5, true, true); $T('…y a los 180 días se cierra aunque se use a diario (vuelve a ingresar con su código)', $c === 401);
  // sesión vieja de 10 años (de antes de 1.9.68): queda sujeta al tope
  $t6 = bin2hex(random_bytes(32)); q('INSERT INTO sesiones (token_hash, usuario_id, creado, expira, agente, visto, ip) VALUES (?,?,?,?,?,?,?)', [$H($t6), $es['id'], ahora_ms() - 200 * $dia, ahora_ms() + 3000 * $dia, 'x', ahora_ms() - 60000, '127.0.0.1']);
  [$c] = $get($t6, true, true); $T('una sesión de 10 años creada antes de 1.9.68 también cae en el tope de 180 días', $c === 401);
  // 4) la renovación deslizante nunca pasa del tope
  $t7 = crear_sesion($op); q('UPDATE sesiones SET origen=?, creado=?, rotado=?, expira=? WHERE token_hash=?', [ahora_ms() - 89 * $dia, ahora_ms() - 89 * $dia, ahora_ms() - $dia, ahora_ms() + 1000, $H($t7)]);
  $get($t7); $T('renovar no estira la sesión más allá del tope absoluto', (int) (q1('SELECT expira FROM sesiones WHERE token_hash=?', [$H($t7)])['expira'] ?? 0) <= ahora_ms() - 89 * $dia + 90 * $dia + 5000);
  // 5) AUTH-03: métodos de ingreso de un usuario que no existe
  $m1 = metodos_senuelo('noexiste' . $X); $m2 = metodos_senuelo('noexiste' . $X);
  $vari = []; for ($i = 0; $i < 40; $i++) $vari[json_encode(metodos_senuelo('x' . $i . $X))] = 1;
  $T('AUTH-03 un usuario inexistente recibe siempre la misma lista de métodos (no cambia entre intentos)', $m1 === $m2 && in_array('correo', $m1, true));
  $T('AUTH-03 …y la lista varía entre nombres como la de usuarios reales (no es siempre «solo correo»)', count($vari) >= 2);
  $src = file_get_contents($srv . '/api/index.php') . file_get_contents($srv . '/lib/seguridad.php');
  $T('AUTH-03 el paso 1 y el señuelo del paso 2 usan esa lista', strpos($src, "'metodos' => \$m ?: metodos_senuelo(\$un)") !== false && strpos($src, '$M = metodos_senuelo(usr_norm(') !== false);
  // AUTH-01: el cliente borra el token revocado y guarda el rotado
  $js = file_get_contents($srv . '/rcc-offline.js');
  $T('AUTH-01 la app guarda el token rotado y borra del equipo el revocado (conserva la cola para la misma persona)', strpos($js, 'h["X-RCC-Rota"] = "1"') !== false && strpos($js, 'res.headers.get("X-RCC-Token")') !== false && strpos($js, 'S.err = "sesion"; S.token = null; kvSet("token", null);') !== false);
} finally {
  if ($sv) { proc_terminate($sv); proc_close($sv); }
  foreach ($uids as $id) { q('DELETE FROM sesiones WHERE usuario_id=?', [$id]); q('DELETE FROM usuarios WHERE id=?', [$id]); doc_put('perfiles/' . $id, null, 't'); }
}
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
