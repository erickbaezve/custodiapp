// Prueba de la 1.6.40: el visitante solo recibe (y por lo tanto solo ve y busca) los servicios en ruta de sus empresas.
// Uso: W=<carpeta del servidor de pruebas> PHP=php node pruebas/v1640_visitantes.js   (servidor limpio: pruebas/preparar_servidor_local.sh)
const fs = require('fs'), { execFileSync } = require('child_process');
const W = process.env.W, PHP = process.env.PHP || 'php';
const B = 'http://localhost:8095/api/index.php', ORI = 'http://localhost:8095';
let ok = 0, bad = 0; const T = (n, c, x) => { if (c) { ok++; console.log('  ✓', n) } else { bad++; console.log('  ✗', n, x ? JSON.stringify(x).slice(0, 300) : '') } };
async function api(r, body, tok) { const h = { Origin: ORI, 'Content-Type': 'application/json' }; if (tok) h.Authorization = 'Bearer ' + tok; const res = await fetch(B + '?r=' + r, { method: body ? 'POST' : 'GET', headers: h, body: body ? JSON.stringify(body) : undefined }); const j = await res.json().catch(() => ({})); j._s = res.status; return j }
const php = code => execFileSync(PHP, ['-r', "chdir('" + W + "/srv');require 'lib/auth.php';" + code]).toString();
const cap = () => { try { return fs.readFileSync(W + '/cap.txt', 'utf8').trim().split('\n').pop().split(' ') } catch (e) { return [] } };
const entrar = async u => { php("q(\"DELETE FROM ajustes WHERE clave LIKE 'lim:%'\");"); fs.writeFileSync(W + '/cap.txt', ''); const p = await api('login_paso', { usuario: u }); const r = await api('login', { usuario: u, paso: p.paso, sin_clave: 1 }); if (r.token) return r; return api('login', { usuario: u, paso: p.paso, sin_clave: 1, metodo: r.metodo, codigo: cap()[1] }) };
const todos = async tok => { let cur = 0, out = []; for (let i = 0; i < 20; i++) { const r = await api('sync', { cursor: cur, ops: [] }, tok); out = out.concat(r.docs || []); cur = r.cursor; if (!r.mas) break } return out.map(d => d.p) };

(async () => {
  // Servicios de dos empresas (uno entregado) y un reporte en cada uno
  php("doc_put('servicios/sa1', ['numero'=>'A-1','cliente'=>'Empresa Andina','estado'=>'ruta','actualizado'=>gmdate('c')], 't');"
    + "doc_put('servicios/sa2', ['numero'=>'A-2','cliente'=>'empresa  andina','estado'=>'entregado','actualizado'=>gmdate('c')], 't');"
    + "doc_put('servicios/sb1', ['numero'=>'B-1','cliente'=>'Bravo Cargo','estado'=>'ruta','actualizado'=>gmdate('c')], 't');"
    + "doc_put('servicios/sa1/reportes/r1', ['t'=>gmdate('c'),'ubicacion'=>'x'], 't'); doc_put('servicios/sb1/reportes/r2', ['t'=>gmdate('c'),'ubicacion'=>'y'], 't');");
  const A = await entrar('admin1'); T('admin entra', !!A.token, A);
  let r = await api('usuario_crear', { rol: 'visitante', usuario: 'visita.andina', nombre: 'Visita Andina', tel: '+573001112233', correo: 'v@andina.com', telegram: '@visitandina', empresas: ['Empresa Andina'] }, A.token);
  T('el administrador crea el visitante con su empresa', r._s === 200, r);
  const V = await entrar('visita.andina'); T('el visitante entra', !!V.token, V);
  let P = await todos(V.token);
  T('recibe el servicio en ruta de su empresa', P.includes('servicios/sa1'), P);
  T('recibe el reporte de su servicio', P.includes('servicios/sa1/reportes/r1'), P);
  T('NO recibe servicios de otra empresa', !P.includes('servicios/sb1'), P);
  T('NO recibe reportes de otra empresa', !P.includes('servicios/sb1/reportes/r2'), P);
  T('NO recibe los entregados (aunque el nombre tenga otras mayúsculas/espacios)', !P.includes('servicios/sa2'), P);
  // El visitante intenta agregarse otra empresa en su perfil
  const vid = JSON.parse(php("echo json_encode(q1(\"SELECT id FROM usuarios WHERE usuario='visita.andina'\")['id']);"));
  r = await api('sync', { cursor: 0, ops: [{ id: 'op-hack-1', k: 'update', path: 'perfiles/' + vid, data: { empresas: ['Empresa Andina', 'Bravo Cargo'] } }] }, V.token);
  const emp = JSON.parse(php("echo json_encode(doc_get('perfiles/" + vid + "')['empresas']);"));
  T('no puede agregarse empresas a sí mismo', emp.length === 1 && emp[0] === 'Empresa Andina', emp);
  // El administrador le cambia la empresa
  const inv = JSON.parse(php("echo json_encode(doc_get('perfiles/" + vid + "')['invitado'] ?? '');"));
  r = await api('usuario_editar', { uid: vid, inv, nombre: 'Visita Andina', tel: '+573001112233', correo: 'v@andina.com', telegram: '@visitandina', documento: '', docTipo: 'CC', empresas: ['Bravo Cargo'] }, A.token);
  T('el administrador edita sus empresas', r._s === 200, r);
  P = await todos(V.token);
  T('ahora ve solo la nueva empresa', P.includes('servicios/sb1') && !P.includes('servicios/sa1'), P);
  // Un operador sigue viendo todo
  const O = await entrar('oper1'); P = await todos(O.token);
  T('el operador sigue viendo todas las empresas', P.includes('servicios/sa1') && P.includes('servicios/sb1') && P.includes('servicios/sa2'), P);
  console.log(`\n${ok} correctas, ${bad} fallidas`); process.exit(bad ? 1 : 0);
})();
