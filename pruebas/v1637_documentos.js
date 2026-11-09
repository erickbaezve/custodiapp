// Pruebas de la 1.6.37: dos pasos obligatorios para custodios/choferes y fotos en carpetas.
// Uso: W=<carpeta del servidor de pruebas> node pruebas/v1637_documentos.js
// (el servidor se prepara con el script de pruebas: SQLite en 127.0.0.1:8095 y códigos capturados en $W/cap.txt)
const fs = require('fs'), { execSync } = require('child_process');
const W = process.env.W, PHP = process.env.PHP || 'php';
const B = 'http://localhost:8095/api/index.php', ORI = 'http://localhost:8095';
let ok = 0, bad = 0; const T = (n, c, x) => { if (c) { ok++; console.log('  ✓', n) } else { bad++; console.log('  ✗', n, x ? JSON.stringify(x).slice(0, 300) : '') } };
async function api(r, body, tok) {
  const h = { Origin: ORI }; if (tok) h.Authorization = 'Bearer ' + tok;
  let b; if (body instanceof FormData) b = body; else if (body) { h['Content-Type'] = 'application/json'; b = JSON.stringify(body) }
  const res = await fetch(B + '?r=' + r, { method: body ? 'POST' : 'GET', headers: h, body: b });
  const j = await res.json().catch(() => ({})); j._s = res.status; return j;
}
const cap = () => { try { return fs.readFileSync(W + '/cap.txt', 'utf8').trim().split('\n').pop().split(' ') } catch (e) { return [] } };
const rs = () => execSync(PHP + ' "' + W + '/srv/rs.php"');
const sql = q => execSync(PHP + ' -r ' + JSON.stringify("chdir('" + W + "/srv');require 'lib/auth.php';echo json_encode(q(\"" + q + "\")->fetchAll());")).toString();
// JPEG mínimo válido (1x1)
const JPG = Buffer.from('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=', 'base64');

(async () => {
  console.log('1) Ingreso del administrador (código por correo)');
  rs(); fs.writeFileSync(W + '/cap.txt', '');
  let p = await api('login_paso', { usuario: 'admin1' }); T('paso 1 responde', !!p.paso, p);
  let r = await api('login', { usuario: 'admin1', paso: p.paso, metodo: 'correo', sin_clave: 1 });
  T('pide código', r.requiere_codigo, r);
  let c = cap(); r = await api('login', { usuario: 'admin1', paso: p.paso, metodo: 'correo', sin_clave: 1, codigo: c[1] });
  T('entra con el código', !!r.token, r); const TK = r.token;

  console.log('2) Custodio sin ningún medio de verificación: ya no entra solo con el documento');
  r = await api('escolta_habilitar', { rol: 'escolta', escoltaId: 'e1', nombre: 'Custodio Sin Medio', documento: '11222333', docTipo: 'CC', tel: '3001112233', correo: '', verif: ['correo', 'telegram', 'whatsapp'] }, TK);
  T('acceso habilitado', r.ok || r.codigo || r._s === 200, r);
  rs(); r = await api('login_escolta', { cedula: '11222333', tipo: 'CC' });
  T('rechazado con 403 y mensaje claro', r._s === 403 && /medio para enviarle el código/.test(r.mensaje || r.error || ''), r);
  T('sin token', !r.token, r);

  console.log('3) Custodio con correo: pide código y entra');
  r = await api('escolta_habilitar', { rol: 'escolta', escoltaId: 'e2', nombre: 'Custodio Con Correo', documento: '44555666', docTipo: 'CC', tel: '3004445566', correo: 'c@x.com', verif: ['correo'] }, TK);
  rs(); fs.writeFileSync(W + '/cap.txt', '');
  r = await api('login_escolta', { cedula: '44555666', tipo: 'CC' });
  T('pide código por correo', r.requiere_codigo && r.metodo === 'correo', r);
  c = cap(); r = await api('login_escolta', { cedula: '44555666', tipo: 'CC', codigo: c[1], metodo: 'correo' });
  T('entra con el código', !!r.token, r);

  console.log('4) Fotos en carpetas');
  const sube = async (id, carpeta) => { const fd = new FormData(); fd.append('id', id); if (carpeta != null) fd.append('carpeta', carpeta); fd.append('archivo', new Blob([JPG], { type: 'image/jpeg' }), id + '.jpg'); return api('foto_subir', fd, TK) };
  const id1 = 'a'.repeat(31) + '1', id2 = 'b'.repeat(31) + '2', id3 = 'c'.repeat(31) + '3';
  r = await sube(id1, 'custodios'); T('sube a custodios', r.ok, r);
  r = await sube(id2, '../hack'); T('carpeta inválida se acepta como general', r.ok, r);
  r = await sube(id3, 'camiones'); T('sube a camiones', r.ok, r);
  const rows = JSON.parse(sql("SELECT id, carpeta, clave FROM fotos ORDER BY id"));
  const f = id => rows.find(x => x.id === id) || {};
  T('custodios: columna y ruta', f(id1).carpeta === 'custodios' && /^fotos\/custodios\/\d{4}\/\d{2}\//.test(f(id1).clave), f(id1));
  T('inválida → general', f(id2).carpeta === 'general' && /^fotos\/general\//.test(f(id2).clave), f(id2));
  T('archivo guardado en disco dentro de la carpeta', fs.existsSync(W + '/srv/datos/' + f(id1).clave));
  r = await api('fotos_lista', { carpeta: 'custodios' }, TK);
  T('lista filtrada por carpeta', r.assets && r.assets.length === 1 && r.assets[0].carpeta === 'custodios', r);
  T('conteo por carpeta', r.carpetas && r.carpetas.custodios === 1 && r.carpetas.general === 1 && r.carpetas.camiones === 1, r.carpetas);
  r = await api('fotos_lista', null, TK); T('sin filtro lista todas', r.assets && r.assets.length === 3, r);
  r = await api('optimizar', { tipo: 'fotos', carpeta: 'camiones' }, TK); T('comprimir por carpeta responde', r.ok, r);
  r = await api('foto', null, TK); // sin id
  const res = await fetch(B + '?r=foto&id=' + id1, { headers: { Authorization: 'Bearer ' + TK, Origin: ORI } });
  T('la foto se descarga desde su carpeta', res.status === 200 && (res.headers.get('content-type') || '').startsWith('image/'));

  console.log(`\n${ok} correctas, ${bad} fallidas`); process.exit(bad ? 1 : 0);
})();
