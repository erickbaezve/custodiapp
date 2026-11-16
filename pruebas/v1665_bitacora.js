// Prueba de la 1.6.65 (auditoría §6.3): bitácora de seguridad a prueba de alteraciones.
// Sello SHA-256 encadenado, rol, valores antes/después, detección de cambios y borrados, limpieza con ancla y permisos.
// Uso: W=<carpeta del servidor de pruebas> PHP=php node pruebas/v1665_bitacora.js   (servidor limpio: pruebas/preparar_servidor_local.sh)
const fs = require('fs'), { execFileSync } = require('child_process');
const W = process.env.W, PHP = process.env.PHP || 'php';
const B = 'http://localhost:8095/api/index.php', ORI = 'http://localhost:8095';
let ok = 0, bad = 0; const T = (n, c, x) => { if (c) { ok++; console.log('  ✓', n) } else { bad++; console.log('  ✗', n, x !== undefined ? JSON.stringify(x).slice(0, 300) : '') } };
const php = code => execFileSync(PHP, ['-r', "chdir('" + W + "/srv');require 'lib/auth.php';" + code]).toString();
const J = code => JSON.parse(php(code));
async function api(r, body, tok) { const h = { Origin: ORI, 'Content-Type': 'application/json' }; if (tok) h.Authorization = 'Bearer ' + tok; const res = await fetch(B + '?r=' + r, { method: body ? 'POST' : 'GET', headers: h, body: body ? JSON.stringify(body) : undefined }); const j = await res.json().catch(() => ({})); j._s = res.status; return j }
const cap = () => { try { return fs.readFileSync(W + '/cap.txt', 'utf8').trim().split('\n').pop().split(' ') } catch (e) { return [] } };
const entrar = async u => { php("q(\"DELETE FROM ajustes WHERE clave LIKE 'lim:%'\");"); fs.writeFileSync(W + '/cap.txt', ''); const p = await api('login_paso', { usuario: u }); let r = await api('login', { usuario: u, paso: p.paso, sin_clave: 1 }); if (r.token) return r; const c = cap(); return api('login', { usuario: u, paso: p.paso, sin_clave: 1, metodo: r.metodo, codigo: c[1] }) };

(async () => {
  // El servidor de pruebas no tiene captcha
  php("@touch('datos/sin_captcha.txt');");
  console.log('1) Registros sellados, con rol y con antes/después');
  const admin = J("echo json_encode(q1(\"SELECT id FROM usuarios WHERE usuario='admin1'\"));").id;
  php("auditar('prueba_a', 'uno', '" + admin + "'); auditar('prueba_b', 'dos', null);");
  php("doc_put('config/general', array_merge(doc_get('config/general') ?: [], ['marca' => ['nombre' => 'Empresa Prueba']]), '" + admin + "');");
  const ult = J("echo json_encode(q('SELECT id, accion, rol, hash, antes, despues FROM auditoria ORDER BY id DESC LIMIT 3')->fetchAll());");
  T('todos llevan sello', ult.every(r => /^[a-f0-9]{64}$/.test(r.hash || '')), ult);
  const pa = J("echo json_encode(q1(\"SELECT rol FROM auditoria WHERE accion='prueba_a'\"));");
  T('guarda el rol de quien lo hizo', pa.rol === 'admin', pa);
  const cg = ult.find(r => r.accion === 'cambio_config');
  T('cambio de configuración con antes/después', cg && /Empresa Prueba/.test(cg.despues || ''), cg);
  php("doc_put('perfiles/zz1', ['rol' => 'operador', 'usuario' => 'zz1', 'clave_hash' => 'secreto123'], 'test'); doc_put('perfiles/zz1', ['rol' => 'admin', 'usuario' => 'zz1', 'clave_hash' => 'otro'], 'test');");
  const rp = J("echo json_encode(q1(\"SELECT nivel, antes, despues FROM auditoria WHERE accion='cambio_perfiles' ORDER BY id DESC\"));");
  T('cambio de rol queda como aviso con antes y después', rp && rp.nivel === 'aviso' && /operador/.test(rp.antes) && /admin/.test(rp.despues), rp);
  T('las claves se ocultan en la bitácora', rp && !/secreto123|otro/.test((rp.antes || '') + (rp.despues || '')), rp);

  console.log('2) Verificación de la cadena');
  let v = J("echo json_encode(auditoria_verificar());");
  T('la cadena está íntegra', v.ok === true && v.n > 3, v);

  console.log('3) Detecta un registro modificado');
  const mid = J("echo json_encode(q1(\"SELECT id, detalle FROM auditoria WHERE accion='prueba_a'\"));");
  php("q('UPDATE auditoria SET detalle=? WHERE id=?', ['cambiado', " + mid.id + "]);");
  v = J("echo json_encode(auditoria_verificar());");
  T('señala el registro alterado', v.ok === false && v.roto === mid.id, v);
  php("q('UPDATE auditoria SET detalle=? WHERE id=?', ['" + mid.detalle + "', " + mid.id + "]);");
  T('al devolverlo, vuelve a estar íntegra', J("echo json_encode(auditoria_verificar());").ok === true);

  console.log('4) Detecta un registro borrado');
  php("ajuste_guardar('tmp_fila', json_encode(q1('SELECT * FROM auditoria WHERE id=?', [" + mid.id + "]))); q('DELETE FROM auditoria WHERE id=?', [" + mid.id + "]);");
  v = J("echo json_encode(auditoria_verificar());");
  T('detecta el hueco en la cadena', v.ok === false && v.roto > mid.id, v);
  php("$f = json_decode(ajuste('tmp_fila'), true); q('INSERT INTO auditoria (' . implode(',', array_keys($f)) . ') VALUES (' . implode(',', array_fill(0, count($f), '?')) . ')', array_values($f));");
  T('restaurado el registro, íntegra otra vez', J("echo json_encode(auditoria_verificar());").ok === true);

  console.log('5) Un registro insertado por fuera (sin sello)');
  php("q(\"INSERT INTO auditoria (t, accion, detalle) VALUES (1, 'falso', 'x')\");");
  v = J("echo json_encode(auditoria_verificar());");
  T('se detecta', v.ok === false && /sin sello/.test(v.motivo), v);
  php("q(\"DELETE FROM auditoria WHERE accion='falso'\");");

  console.log('6) Limpieza programada con ancla');
  // los dos primeros registros pasan a ser «viejos» cambiando solo su fecha en la cadena de forma legítima: se vuelven a sellar todos
  php("q(\"UPDATE auditoria SET t=1000 WHERE id IN (SELECT id FROM (SELECT id FROM auditoria ORDER BY id LIMIT 2) x)\"); q('UPDATE auditoria SET hash=NULL'); ajuste_guardar('aud_ancla',''); auditoria_sellar_previos();");
  T('resellada', J("echo json_encode(auditoria_verificar());").ok === true);
  const borrados = +php("echo auditoria_purgar(2000);");
  v = J("echo json_encode(auditoria_verificar());");
  T('borró los registros viejos', borrados === 2, borrados);
  T('la cadena sigue íntegra gracias al ancla', v.ok === true, v);

  console.log('7) Registros de antes de la actualización se sellan');
  php("q(\"INSERT INTO auditoria (t, accion, detalle) VALUES (9999999999999, 'antiguo', 'sin sello')\"); auditoria_sellar_previos();");
  T('quedan sellados y la cadena íntegra', J("echo json_encode(auditoria_verificar());").ok === true);

  console.log('8) Permisos de la verificación');
  const A = await entrar('admin1'); const O = await entrar('oper1');
  let r = await api('auditoria_verificar', null, A.token); T('el administrador la puede verificar', r._s === 200 && r.ok === true, r);
  r = await api('auditoria_verificar', null, O.token); T('un operador no', r._s === 403, r);
  r = await api('auditoria', null, A.token); T('la lista trae rol y antes/después', Array.isArray(r.eventos) && r.eventos.some(e => 'rol' in e && 'despues' in e), (r.eventos || [])[0]);

  console.log(`\n${ok} correctas, ${bad} fallidas`); process.exit(bad ? 1 : 0);
})();
