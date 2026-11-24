const fs=require('fs'),{execSync}=require('child_process');
const B='http://localhost:8095/api/index.php';let ok=0,bad=0;const T=(n,c,x)=>{c?(ok++,console.log('  ✓',n)):(bad++,console.log('  ✗',n,x?JSON.stringify(x).slice(0,250):''))};
const {rs,entrarCon}=require('./_entrar'); // 1.6.78: ingreso sin clave
async function api(r,body,tok){const h={'Content-Type':'application/json',Origin:'http://localhost:8095'};if(tok)h.Authorization='Bearer '+tok;const res=await fetch(B+'?r='+r,{method:body?'POST':'GET',headers:h,body:body?JSON.stringify(body):undefined});return Object.assign({_s:res.status},await res.json().catch(()=>({})))}

async function entrar(u){return entrarCon(u)}
const perfil=async(tok,id)=>{const r=await api('sync',{cursor:0,ops:[]},tok);return r};
const doc=(p)=>JSON.parse(execSync(`php -r "chdir('${process.env.S}/srv');require 'lib/auth.php';echo json_encode(doc_get('${p}'));"`).toString());
(async()=>{
 const uid=JSON.parse(execSync(`php -r "chdir('${process.env.S}/srv');require 'lib/auth.php';echo json_encode(q1('SELECT id FROM usuarios WHERE usuario=?',['oper1']));"`).toString()).id;
 const O=await entrar('oper1');T('operador entra',!!O);
 // 1) por sync NO se puede cambiar el contacto
 let r=await api('sync',{cursor:0,ops:[{id:'c1',k:'update',path:'perfiles/'+uid,data:{correo:'atacante@evil.com',tel:'584140000000',telegram:'@atacante1',cargo:'Jefe'}}]},O);
 let p=doc('perfiles/'+uid);T('sync: correo/tel/telegram NO cambian',p.correo==='o@x.com'&&p.tel==='04247654321'&&p.telegram!=='@atacante1',p);
 T('sync: otros campos (cargo) sí cambian',p.cargo==='Jefe',p);
 // 2) endpoint con clave
 // 2) cambio con confirmación por código (1.6.78: el sistema ya no usa clave; se confirma con el código que llega al usuario)
 const {cap}=require('./_entrar');const conCodigo=async d=>{require('./_entrar').rs();fs.writeFileSync(process.env.S+'/cap.txt','');let x=await api('contacto_cambiar',d,O);if(x._s!==403||x.error!=='confirmar')return x;return api('contacto_cambiar',Object.assign({conf:cap()},d),O)};
 r=await api('contacto_cambiar',{correo:'n@x.com',tel:'584141112233',telegram:'@nuevouno'},O);T('sin código: pide confirmar y envía código',r._s===403&&r.error==='confirmar',r);
 r=await api('contacto_cambiar',{conf:'000000',correo:'n@x.com',tel:'584141112233',telegram:'@nuevouno'},O);T('código malo rechazado',r._s===401||r._s===403,r);
 r=await conCodigo({correo:'malo',tel:'584141112233',telegram:'@nuevouno'});T('correo inválido rechazado',r._s===400,r);
 r=await conCodigo({correo:'n@x.com',tel:'12',telegram:'@nuevouno'});T('teléfono inválido rechazado',r._s===400,r);
 r=await conCodigo({correo:'n@x.com',tel:'584141112233',telegram:''});T('Telegram vacío rechazado',r._s===400,r);
 execSync(`php -r "chdir('${process.env.S}/srv');require 'lib/auth.php';q('INSERT INTO sesiones (token_hash, usuario_id, creado, expira, agente, visto, ip) VALUES (?,?,?,?,?,?,?)',[hash('sha256','otro-equipo-1966'),'${uid}',ahora_ms(),ahora_ms()+86400000,'otro',ahora_ms(),'1.2.3.4']);"`);
 r=await conCodigo({correo:'nuevo@x.com',tel:'584141112233',telegram:'nuevouno'});T('cambio con código correcto',r.ok,r);
 const otra=execSync(`php -r "chdir('${process.env.S}/srv');require 'lib/auth.php';echo q1('SELECT COUNT(*) n FROM sesiones WHERE token_hash=?',[hash('sha256','otro-equipo-1966')])['n'];"`).toString().trim();
 r=await api('sync',{cursor:0,ops:[]},O);T('1.9.66 (AUTH-04): cambiar el contacto cierra las sesiones de los otros equipos y conserva la actual',otra==='0'&&r._s===200,{otra,s:r._s});
 p=doc('perfiles/'+uid);T('perfil actualizado y @ normalizado',p.correo==='nuevo@x.com'&&p.tel==='584141112233'&&p.telegram==='@nuevouno',p);
 r=await api('contacto_cambiar',{clave:'x'});T('sin sesión → 401',r._s===401);
 await api('sync',{cursor:0,ops:[{id:'c9',k:'update',path:'perfiles/'+uid,data:{rol:'admin',invitado:'zzz',escoltaId:'otro','horario.ini':'00:00'}}]},O);p=doc('perfiles/'+uid);T('escalada: rol/invitado/escoltaId del perfil NO cambian por update',p.rol==='operador'&&p.invitado!=='zzz'&&p.escoltaId!=='otro',p);
 // admin propio perfil también protegido; admin editando a otro (usuario_editar) sigue funcionando
 const A=await entrar('admin1');const aid=JSON.parse(execSync(`php -r "chdir('${process.env.S}/srv');require 'lib/auth.php';echo json_encode(q1('SELECT id FROM usuarios WHERE usuario=?',['admin1']));"`).toString()).id;
 await api('sync',{cursor:0,ops:[{id:'c2',k:'update',path:'perfiles/'+aid,data:{correo:'robo@evil.com'}}]},A);T('admin: su propio correo no cambia por sync',doc('perfiles/'+aid).correo==='a@x.com',doc('perfiles/'+aid));
 r=await api('usuario_editar',{uid,nombre:'Op',tel:'584149990000',correo:'adm@x.com',telegram:'@viaadmin1'},A);T('admin sí edita a otros (usuario_editar)',r.ok&&doc('perfiles/'+uid).correo==='adm@x.com',r);
 // 3) descarga de actualización: POST, encabezado y GET legado
 fs.writeFileSync('/tmp/lic_t.php','');
 console.log(`\nRESULTADO: ${ok} bien, ${bad} mal`)})();
