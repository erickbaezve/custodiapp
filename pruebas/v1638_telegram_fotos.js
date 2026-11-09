// Pruebas de la 1.6.38: Telegram del custodio/chofer en la verificación y compresión de toda foto.
// Uso: W=<carpeta del servidor de pruebas> PHP=php node pruebas/v1638_telegram_fotos.js
// (servidor preparado con pruebas/preparar_servidor_local.sh; necesita 'telegram_token' en config.local.php para simular el bot)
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
const php = code => require('child_process').execFileSync(PHP, ['-r', "chdir('" + W + "/srv');require 'lib/auth.php';" + code]).toString();

(async () => {
  rs(); fs.writeFileSync(W + '/cap.txt', '');
  let p = await api('login_paso', { usuario: 'admin1' });
  await api('login', { usuario: 'admin1', paso: p.paso, metodo: 'correo', sin_clave: 1 });
  let r = await api('login', { usuario: 'admin1', paso: p.paso, metodo: 'correo', sin_clave: 1, codigo: cap()[1] }); const TK = r.token;
  T('admin entra', !!TK, r);

  console.log('1) Custodio solo con Telegram (sin correo)');
  php("require 'lib/telegram.php'; tg_esquema(); q(\"REPLACE INTO telegram_chats (chat_id, usuario, telefono, nombre, actualizado) VALUES ('900001','custodio_tg','','Custodio TG',1)\");");
  r = await api('escolta_habilitar', { rol: 'escolta', escoltaId: 'e9', nombre: 'Custodio TG', documento: '77888999', docTipo: 'CC', tel: '3007778899', correo: '', telegram: '@custodio_tg', verif: ['telegram'] }, TK);
  T('acceso habilitado con Telegram', r._s === 200, r);
  const inv = JSON.parse(php("echo json_encode(doc_get('invitaciones/' . hash('sha256', 'esc:' . doc_norm('77888999', 'CC'))));"));
  T('la invitación guarda el Telegram', inv && inv.telegram === '@custodio_tg', inv);
  rs(); fs.writeFileSync(W + '/cap.txt', '');
  r = await api('login_escolta', { cedula: '77888999', tipo: 'CC' });
  T('pide código por Telegram', r.requiere_codigo && r.metodo === 'telegram', r);
  const c = cap(); T('código enviado por Telegram', c[0] === 'telegram', c);
  r = await api('login_escolta', { cedula: '77888999', tipo: 'CC', codigo: c[1], metodo: 'telegram' });
  T('entra con el código de Telegram', !!r.token, r);

  console.log('2) Compresión de toda foto');
  const png = W + '/grande.png';
  php("$im = imagecreatetruecolor(1800, 1200); for ($i = 0; $i < 25000; $i++) imagesetpixel($im, rand(0, 1799), rand(0, 1199), rand(0, 0xFFFFFF)); imagepng($im, '" + png + "', 9);");
  const orig = fs.statSync(png).size;
  const sube = async (id, carpeta) => { const fd = new FormData(); fd.append('id', id); fd.append('carpeta', carpeta); fd.append('archivo', new Blob([fs.readFileSync(png)], { type: 'image/png' }), 'x.png'); return api('foto_subir', fd, TK) };
  const id1 = 'e'.repeat(31) + '1', id2 = 'f'.repeat(31) + '2';
  r = await sube(id1, 'custodios'); T('sube foto PNG grande a custodios', r.ok, r);
  r = await sube(id2, 'logos'); T('sube el mismo PNG como logo', r.ok, r);
  const rows = JSON.parse(php("echo json_encode(q('SELECT id, tipo, bytes, carpeta FROM fotos')->fetchAll());"));
  const f = id => rows.find(x => x.id === id) || {};
  T(`foto: PNG ${Math.round(orig / 1024)} KB → JPEG ${Math.round(f(id1).bytes / 1024)} KB, máx. 1280 px`, f(id1).tipo === 'image/jpeg' && f(id1).bytes < orig, f(id1));
  T(`logo: sigue en PNG (transparencia), ${Math.round(f(id2).bytes / 1024)} KB`, f(id2).tipo === 'image/png', f(id2));
  const dims = php("require_once 'lib/almacen.php'; $f = q1('SELECT clave FROM fotos WHERE id=?', ['" + id1 + "']); [$w, $h] = getimagesize(dir_datos() . '/' . $f['clave']); echo $w . 'x' . $h;");
  T('foto reducida a 1280 px de lado mayor (' + dims + ')', dims === '1280x853', dims);

  console.log(`\n${ok} correctas, ${bad} fallidas`); process.exit(bad ? 1 : 0);
})();
