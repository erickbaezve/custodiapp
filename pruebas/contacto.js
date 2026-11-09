const fs=require('fs'),{execSync}=require('child_process');
const B='http://localhost:8095/api/index.php';let ok=0,bad=0;const T=(n,c,x)=>{c?(ok++,console.log('  ✓',n)):(bad++,console.log('  ✗',n,x?JSON.stringify(x).slice(0,250):''))};
const rs=()=>execSync('php '+process.env.S+'/srv/rs.php');
async function api(r,body,tok){const h={'Content-Type':'application/json',Origin:'http://localhost:8095'};if(tok)h.Authorization='Bearer '+tok;const res=await fetch(B+'?r='+r,{method:body?'POST':'GET',headers:h,body:body?JSON.stringify(body):undefined});return Object.assign({_s:res.status},await res.json().catch(()=>({})))}
const cap=()=>fs.readFileSync('/tmp/cap.txt','utf8').trim().split('\n').pop().split(' ')[1];
async function entrar(u){fs.writeFileSync('/tmp/cap.txt','');rs();await api('login',{usuario:u,clave:'Clave12345x'});rs();return (await api('login',{usuario:u,clave:'Clave12345x',codigo:cap()})).token}
const perfil=async(tok,id)=>{const r=await api('sync',{cursor:0,ops:[]},tok);return r};
const doc=(p)=>JSON.parse(execSync(`php -r "chdir('${process.env.S}/srv');require 'lib/auth.php';echo json_encode(doc_get('${p}'));"`).toString());
(async()=>{
 const uid=JSON.parse(execSync(`php -r "chdir('${process.env.S}/srv');require 'lib/auth.php';echo json_encode(q1('SELECT id FROM usuarios WHERE usuario=?',['oper1']));"`).toString()).id;
 const O=await entrar('oper1');T('operador entra',!!O);
 // 1) por sync NO se puede cambiar el contacto
 let r=await api('sync',{cursor:0,ops:[{id:'c1',k:'update',path:'perfiles/'+uid,data:{correo:'atacante@evil.com',tel:'584140000000',telegram:'@atacante1',cargo:'Jefe'}}]},O);
 let p=doc('perfiles/'+uid);T('sync: correo/tel/telegram NO cambian',p.correo==='o@x.com'&&p.tel==='04247654321'&&p.telegram==='@operuno',p);
 T('sync: otros campos (cargo) sí cambian',p.cargo==='Jefe',p);
 // 2) endpoint con clave
 r=await api('contacto_cambiar',{clave:'mala',correo:'n@x.com',tel:'584141112233',telegram:'@nuevouno'},O);T('clave mala rechazada',r._s===401,r);
 r=await api('contacto_cambiar',{clave:'Clave12345x',correo:'malo',tel:'584141112233',telegram:'@nuevouno'},O);T('correo inválido rechazado',r._s===400,r);
 r=await api('contacto_cambiar',{clave:'Clave12345x',correo:'n@x.com',tel:'12',telegram:'@nuevouno'},O);T('teléfono inválido rechazado',r._s===400,r);
 r=await api('contacto_cambiar',{clave:'Clave12345x',correo:'n@x.com',tel:'584141112233',telegram:''},O);T('Telegram vacío rechazado',r._s===400,r);
 r=await api('contacto_cambiar',{clave:'Clave12345x',correo:'nuevo@x.com',tel:'584141112233',telegram:'nuevouno'},O);T('cambio con clave correcto',r.ok,r);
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
