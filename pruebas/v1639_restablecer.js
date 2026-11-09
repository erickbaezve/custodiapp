// Prueba de la 1.6.39: «Restablecer verificación» (usuario_dos_reset) de verdad borra la verificación del usuario.
// Uso: W=<carpeta del servidor de pruebas> PHP=php node pruebas/v1639_restablecer.js   (servidor limpio: pruebas/preparar_servidor_local.sh)
const fs = require('fs'), { execFileSync } = require('child_process');
const W = process.env.W, PHP = process.env.PHP || 'php';
const B = 'http://localhost:8095/api/index.php', ORI = 'http://localhost:8095';
let ok = 0, bad = 0; const T = (n, c, x) => { if (c) { ok++; console.log('  ✓', n) } else { bad++; console.log('  ✗', n, x ? JSON.stringify(x).slice(0, 300) : '') } };
async function api(r, body, tok) { const h = { Origin: ORI, 'Content-Type': 'application/json' }; if (tok) h.Authorization = 'Bearer ' + tok; const res = await fetch(B + '?r=' + r, { method: body ? 'POST' : 'GET', headers: h, body: body ? JSON.stringify(body) : undefined }); const j = await res.json().catch(() => ({})); j._s = res.status; return j }
const php = code => execFileSync(PHP, ['-r', "chdir('" + W + "/srv');require 'lib/auth.php';" + code]).toString();
const cap = () => { try { return fs.readFileSync(W + '/cap.txt', 'utf8').trim().split('\n').pop().split(' ') } catch (e) { return [] } };
const entrar = async (u, extra) => { php("q(\"DELETE FROM ajustes WHERE clave LIKE 'lim:%'\");"); fs.writeFileSync(W + '/cap.txt', ''); const p = await api('login_paso', { usuario: u }); let r = await api('login', Object.assign({ usuario: u, paso: p.paso, sin_clave: 1 }, extra || {})); if (r.token) return r; const c = cap(); return api('login', Object.assign({ usuario: u, paso: p.paso, sin_clave: 1, metodo: r.metodo, codigo: c[1] }, extra || {})) };

(async () => {
  const A = await entrar('admin1'); T('admin entra', !!A.token, A);
  // El operador entra y su equipo queda como confiable
  const O = await entrar('oper1'); T('operador entra con código', !!O.token, O);
  const uid = JSON.parse(php("echo json_encode(q1(\"SELECT id FROM usuarios WHERE usuario='oper1'\")['id']);"));
  if (O.dispositivo) { const r2 = await entrar('oper1', { dispositivo: O.dispositivo }); T('con el equipo confiable entra sin pedir código', !!r2.token && !r2.requiere_codigo, r2) }
  const ses0 = +php("echo q1('SELECT COUNT(*) n FROM sesiones WHERE usuario_id=?', ['" + uid + "'])['n'];");
  T('el operador tiene sesiones abiertas', ses0 > 0, ses0);
  // Restablecer
  let r = await api('usuario_dos_reset', { uid }, A.token); T('restablecer responde ok', r.ok, r);
  const ses1 = +php("echo q1('SELECT COUNT(*) n FROM sesiones WHERE usuario_id=?', ['" + uid + "'])['n'];");
  T('se cierran todas sus sesiones', ses1 === 0, ses1);
  const quedan = php("echo q1('SELECT COUNT(*) n FROM ajustes WHERE (clave LIKE ? OR clave LIKE ?) AND valor<>\"\"', ['2fa_disp:" + uid + "', '2fa_metodo:" + uid + "'])['n'];");
  T('se borran sus equipos de confianza y su método', +quedan === 0, quedan);
  r = await api('yo', null, O.token); T('su token anterior ya no sirve', r._s === 401, r);
  if (O.dispositivo) { php("q(\"DELETE FROM ajustes WHERE clave LIKE 'lim:%'\");"); fs.writeFileSync(W + '/cap.txt', ''); const p = await api('login_paso', { usuario: 'oper1' }); r = await api('login', { usuario: 'oper1', paso: p.paso, sin_clave: 1, dispositivo: O.dispositivo }); T('el equipo que era confiable vuelve a pedir código', !r.token && r.requiere_codigo, r) }
  const r3 = await entrar('oper1'); T('vuelve a entrar con un código nuevo', !!r3.token, r3);
  r = await api('usuario_dos_reset', { uid }, O.token && r3.token); T('un operador no puede restablecer a nadie', r._s === 403, r);
  console.log(`\n${ok} correctas, ${bad} fallidas`); process.exit(bad ? 1 : 0);
})();
