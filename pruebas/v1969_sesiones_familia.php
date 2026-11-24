<?php
/* 1.9.69 (auditoría AUTH-05): rotación de sesiones con peticiones SIMULTÁNEAS reales (curl_multi contra un servidor con 4 procesos):
   un solo sucesor, cadena coherente en rotaciones seguidas, familia común; cerrar sesión con cualquier token de la cadena revoca toda la
   familia; un token revocado no vuelve a servir y su reutilización queda registrada; «Sesiones» cierra la familia entera.
   Uso: php pruebas/v1969_sesiones_familia.php <srv> */
ob_start(); $srv = realpath($argv[1]); chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/centro.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$X = 'f' . getmypid(); $sv = null; $uids = []; $dia = 86400000; $H = fn($t) => hash('sha256', $t);
$mk = function ($rol, $usr) use (&$uids) { $id = nuevo_id(); q('INSERT INTO usuarios (id, rol, usuario, clave_hash, nombre, creado, activo) VALUES (?,?,?,?,?,?,1)', [$id, $rol, $usr, '', 'Prueba', ahora_ms()]);
  doc_put('perfiles/' . $id, ['rol' => $rol, 'usuario' => $usr, 'nombre' => 'Prueba'], 't'); $uids[] = $id; return q1('SELECT * FROM usuarios WHERE id=?', [$id]); };
$req = function ($tok, $r = 'yo', $post = false) { $c = curl_init('http://127.0.0.1:8083/api/index.php?r=' . $r); $hd = ['tok' => null];
  curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $tok, 'X-RCC-Rota: 1', 'Content-Type: application/json', 'Origin: http://127.0.0.1:8083'],
    CURLOPT_HEADERFUNCTION => function ($c, $l) use (&$hd) { if (preg_match('/^X-RCC-Token:\s*([0-9a-f]{64})/i', $l, $m)) $hd['tok'] = $m[1]; return strlen($l); }] + ($post ? [CURLOPT_POST => true, CURLOPT_POSTFIELDS => '{}'] : []));
  return [$c, &$hd]; };
$uno = function ($tok, $r = 'yo', $post = false) use ($req) { $x = $req($tok, $r, $post); curl_exec($x[0]); return [curl_getinfo($x[0], CURLINFO_HTTP_CODE), $x[1]['tok']]; };
$juntas = function ($tok, $k) use ($req) { $mh = curl_multi_init(); $L = []; for ($i = 0; $i < $k; $i++) { $L[$i] = $req($tok); curl_multi_add_handle($mh, $L[$i][0]); }
  do { curl_multi_exec($mh, $a); curl_multi_select($mh, 0.05); } while ($a); $o = []; foreach ($L as $x) { $o[] = [curl_getinfo($x[0], CURLINFO_HTTP_CODE), $x[1]['tok']]; curl_multi_remove_handle($mh, $x[0]); } curl_multi_close($mh); return $o; };
$envejecer = fn($tok) => q('UPDATE sesiones SET rotado=?, creado=? WHERE token_hash=?', [ahora_ms() - 8 * $dia, ahora_ms() - 8 * $dia, hash('sha256', $tok)]);
try {
  esquema_sesiones_rot();
  $sv = proc_open(['php', '-S', '127.0.0.1:8083', '-t', $srv], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pp, null, ['PHP_CLI_SERVER_WORKERS' => '4'] + getenv());
  for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', 8083); $i++) usleep(100000);
  $u = $mk('operador', 'fa' . $X);
  // 1) 10 peticiones simultáneas en el momento de rotar: un solo sucesor
  $t0 = crear_sesion($u); $envejecer($t0);
  $R = $juntas($t0, 10); $nuevos = array_values(array_unique(array_filter(array_column($R, 1))));
  $T('AUTH-05 10 peticiones simultáneas al rotar: todas responden 200', count(array_filter($R, fn($x) => $x[0] === 200)) === 10);
  $T('AUTH-05 …y se entrega UN solo token nuevo (' . count($nuevos) . ')', count($nuevos) === 1 && count(array_filter(array_column($R, 1))) === 1);
  $suc = q('SELECT token_hash FROM sesiones WHERE usuario_id=? AND token_hash<>?', [$u['id'], $H($t0)])->fetchAll();
  $T('AUTH-05 en la base hay un único sucesor y es el entregado', count($suc) === 1 && $suc[0]['token_hash'] === $H($nuevos[0]) && q1('SELECT sucesor FROM sesiones WHERE token_hash=?', [$H($t0)])['sucesor'] === $H($nuevos[0]));
  // 2) rotaciones consecutivas: cadena t0 → t1 → t2 con la misma familia
  $t1 = $nuevos[0]; $uno($t1); $envejecer($t1); $R2 = $juntas($t1, 6); $n2 = array_values(array_unique(array_filter(array_column($R2, 1))));
  $T('AUTH-05 segunda rotación, también simultánea: un solo sucesor', count($n2) === 1); $t2 = $n2[0] ?? '';
  $fam = q('SELECT DISTINCT familia FROM sesiones WHERE usuario_id=?', [$u['id']])->fetchAll();
  $T('AUTH-05 toda la cadena comparte la misma familia (la del primer token)', count($fam) === 1 && $fam[0]['familia'] === $H($t0));
  $T('sesion_familia() reconoce los 3 tokens de la cadena', count(sesion_familia($H($t2))) === 3 && count(sesion_familia($H($t0))) === 3);
  // 3) cerrar sesión con el token nuevo revoca también los anteriores (aunque estén en su gracia)
  q('UPDATE sesiones SET expira=? WHERE token_hash IN (?,?)', [ahora_ms() + 3 * $dia, $H($t0), $H($t1)]); // gracia larga: todos valen
  [$c0] = $uno($t0); $T('antes de cerrar, un token anterior en su gracia funciona', $c0 === 200);
  [$cl] = $uno($t2, 'logout', true);
  $T('AUTH-05 cerrar sesión con el último token: ninguno de la cadena sigue funcionando', $cl === 200 && $uno($t0)[0] === 401 && $uno($t1)[0] === 401 && $uno($t2)[0] === 401);
  $T('…y en la base no queda ningún token de esa familia', !q1('SELECT 1 AS x FROM sesiones WHERE familia=?', [$H($t0)]));
  $T('AUTH-05 quedan marcados como revocados (los 3)', (int) q1('SELECT COUNT(*) n FROM sesiones_revocadas WHERE familia=?', [$H($t0)])['n'] === 3);
  $T('AUTH-05 reutilizar un token revocado queda registrado en la auditoría', (bool) q1("SELECT 1 AS x FROM auditoria WHERE accion='sesion_revocada_reusada' AND usuario_id=?", [$u['id']]));
  // 4) cerrar sesión con el token MÁS VIEJO (en su gracia) revoca también el nuevo
  $a0 = crear_sesion($u); $envejecer($a0); [, $a1] = $uno($a0);
  [$cl2] = $uno($a0, 'logout', true); $T('AUTH-05 cerrar sesión con el token anterior revoca también el sucesor', is_string($a1) && $cl2 === 200 && $uno($a1)[0] === 401);
  // 5) «Sesiones» (Centro de seguridad): cerrar una sesión cierra su familia entera
  $b0 = crear_sesion($u); $envejecer($b0); [, $b1] = $uno($b0);
  $T('la lista de sesiones muestra la sesión una sola vez (sin el token reemplazado)', count(array_filter(centro_sesiones(), fn($s) => $s['uid'] === $u['id'])) === 1);
  centro_sesion_cerrar(substr($H($b1), 0, 12)); $T('cerrar desde «Sesiones» revoca también el token anterior', $uno($b0)[0] === 401 && $uno($b1)[0] === 401);
  // 6) desactivar o cambiar el contacto: revoca todo y deja marca
  $c0 = crear_sesion($u); sesion_revocar_usuario($u['id'], 'usuario');
  $T('revocar por usuario deja marca y el token no sirve', $uno($c0)[0] === 401 && (bool) q1('SELECT 1 AS x FROM sesiones_revocadas WHERE token_hash=?', [$H($c0)]));
  // 7) un token rotado usado después de su gracia queda registrado
  $d0 = crear_sesion($u); $envejecer($d0); [, $d1] = $uno($d0); q('UPDATE sesiones SET expira=? WHERE token_hash=?', [ahora_ms() - 1, $H($d0)]);
  $T('un token ya rotado usado tras su gracia: 401 y queda registrado', $uno($d0)[0] === 401 && (bool) q1("SELECT 1 AS x FROM auditoria WHERE accion='sesion_token_viejo' AND usuario_id=?", [$u['id']]) && $uno($d1)[0] === 200);
} finally {
  if ($sv) { proc_terminate($sv); proc_close($sv); }
  foreach ($uids as $id) { q('DELETE FROM sesiones WHERE usuario_id=?', [$id]); q('DELETE FROM sesiones_revocadas WHERE usuario_id=?', [$id]); q('DELETE FROM usuarios WHERE id=?', [$id]); doc_put('perfiles/' . $id, null, 't'); }
}
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
