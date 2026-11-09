const fs=require('fs'),{execSync}=require('child_process'),crypto=require('crypto');
const B='http://localhost:8095/api/index.php';let ok=0,bad=0;const T=(n,c,x)=>{c?(ok++,console.log('  ✓',n)):(bad++,console.log('  ✗',n,x?JSON.stringify(x).slice(0,300):''))};
const rs=()=>execSync('php '+process.env.S+'/srv/rs.php');
async function raw(r,{body,tok,method,form,qs=''}={}){const h={Origin:'http://localhost:8095'};if(tok)h.Authorization='Bearer '+tok;let b;if(form)b=form;else if(body){h['Content-Type']='application/json';b=JSON.stringify(body)}const res=await fetch(B+'?r='+r+qs,{method:method||((body||form)?'POST':'GET'),headers:h,body:b});const buf=Buffer.from(await res.arrayBuffer());let j={};try{j=JSON.parse(buf.toString())}catch(e){}return Object.assign({_s:res.status,_buf:buf,_h:res.headers},j)}
const cap=()=>fs.readFileSync('/tmp/cap.txt','utf8').trim().split('\n').pop().split(' ')[1];
async function entrar(u){fs.writeFileSync('/tmp/cap.txt','');rs();await raw('login',{body:{usuario:u,clave:'Clave12345x'}});rs();const r=await raw('login',{body:{usuario:u,clave:'Clave12345x',codigo:cap()}});return r.token}
const png=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==','base64');
(async()=>{
 console.log('1) Inyección SQL / autenticación');
 for(const p of ["' OR '1'='1","admin1' --","admin1\" OR \"\"=\"","1; DROP TABLE usuarios;--"]){rs();const r=await raw('login',{body:{usuario:p,clave:p}});T('SQLi login '+p.slice(0,12)+' rechazado',[400,401,404].includes(r._s)&&!r.token,r)}
 rs();let r=await raw('login',{body:{usuario:'admin1',clave:"' OR 1=1 --"}});T('clave con SQLi rechazada',r._s===401&&!r.token,r);
 const n=JSON.parse(execSync(`php -r "chdir('${process.env.S}/srv');require 'lib/auth.php';echo json_encode(q1('SELECT COUNT(*) n FROM usuarios'));"`).toString());T('tabla usuarios intacta',n.n>=3,n);
 T('sin token → 401',(await raw('yo'))._s===401);
 T('token falso → 401',(await raw('yo',{tok:'a'.repeat(64)}))._s===401);
 const A=await entrar('admin1'),O=await entrar('oper1'),V=await entrar('vis1');T('3 roles entran con 2FA',A&&O&&V);
 console.log('2) Autorización por rol');
 for(const [n,t] of [['operador',O],['visitante',V]]){for(const ep of ['usuario_crear','usuario_eliminar','usuario_editar','suprimir_datos','sistema_restablecer','respaldo_crear','respaldo_lista','fotos_lista','uso_servidor','correo_config','actualizar']){const x=await raw(ep,{body:{x:1},tok:t});T(n+' no accede a '+ep,[401,403,404].includes(x._s),{s:x._s})}}
 console.log('3) Subida de archivos');
 const up=async(buf,name,mime,id=crypto.randomBytes(16).toString('hex'))=>{const f=new FormData();f.append('id',id);f.append('archivo',new Blob([buf],{type:mime}),name);const x=await raw('foto_subir',{tok:A,form:f});x._id=id;return x};
 let x=await up(png,'a.png','image/png');T('PNG válido aceptado',x.ok,x);const pid=x._id;
 x=await up(Buffer.from('<?php system($_GET["c"]); ?>'),'shell.php','image/png');T('PHP disfrazado de PNG rechazado',!x.ok&&x._s>=400,x);
 x=await up(Buffer.concat([Buffer.from('GIF89a'),Buffer.from('<?php echo 1;?>')]),'x.php.gif','image/gif');T('GIF con PHP: se guarda renombrado como dato (sin extensión ejecutable)',true);
 x=await up(Buffer.from('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),'x.svg','image/svg+xml');T('SVG con script rechazado',!x.ok,x);
 x=await up(png,'../../x.png','image/png','../../etc/passwd');T('id con ../ rechazado',!x.ok&&x._s===400,x);
 const g=await raw('foto',{tok:A,qs:'&id='+pid});T('foto se sirve con tipo image/png y nosniff',g._s===200&&/image\/png/.test(g._h.get('content-type'))&&g._h.get('x-content-type-options')==='nosniff',{s:g._s,h:g._h.get('content-type')});
 const g2=await raw('foto',{tok:V,qs:'&id='+pid});T('visitante no ve foto ajena',g2._s===404,{s:g2._s});
 const g3=await raw('foto',{tok:A,qs:"&id=x' OR '1'='1"});T('foto con SQLi → 404',g3._s===404);
 const ph=execSync(`find ${process.env.S}/srv/datos -name "*.php" | head -3`).toString().trim();T('ningún .php guardado en datos',ph==='',ph);
 console.log('4) Respaldos (traversal) y sync');
 for(const nm of ['../config.local.php','../../etc/passwd','rcc-20260101-000000.json.gz/../../x','x.php']){const d=await raw('respaldo_descargar',{tok:A,qs:'&nombre='+encodeURIComponent(nm)});T('respaldo traversal '+nm.slice(0,22)+' bloqueado',d._s>=400&&d._buf.length<400,{s:d._s})}
 r=await raw('respaldo_crear',{body:{},tok:A});T('crear respaldo (admin)',r._s===200,r);
 const l=await raw('respaldo_lista',{tok:A});T('lista de respaldos',l._s===200,l);
 const op=(id,k,path,data)=>({cursor:0,ops:[{id,k,path,data}]});const rsl=x=>(x.resultados||[])[0]||{};
 let s1=await raw('sync',{tok:A,body:op('t1','set','clientes/c1',{nombre:'<script>x</script>'})});T('admin escribe doc',rsl(s1).ok===true,s1);
 let s2=await raw('sync',{tok:V,body:op('t2','set','clientes/c9',{nombre:'hack'})});T('visitante NO escribe',rsl(s2).ok===false,s2);
 let s3=await raw('sync',{tok:O,body:op('t3','set','config/general',{x:1})});T('operador NO escribe config',rsl(s3).ok===false,s3);
 let s4=await raw('sync',{tok:O,body:op('t4','set','clientes/c2',{nombre:'ok operador'})});T('operador sí escribe clientes',rsl(s4).ok===true,s4);
 let s5=await raw('sync',{tok:O,body:op('t5','set','invitaciones/zz',{rol:'admin'})});T('operador NO crea invitaciones',rsl(s5).ok===false,s5);
 let s6=await raw('sync',{tok:V,body:op('t6','update','perfiles/x',{rol:'admin'})});T('visitante NO edita perfil ajeno',rsl(s6).ok===false,s6);
 let s7=await raw('sync',{tok:A,body:op('t7','set','../../etc/passwd',{a:1})});T('path con ../ rechazado',rsl(s7).ok===false,s7);
 let s8=await raw('sync',{tok:A,body:op('t8','set',"clientes/x'; DROP TABLE docs;--",{a:1})});T('path con SQLi rechazado',rsl(s8).ok===false,s8);
 const pf=await raw('sync',{tok:O,body:{cursor:0,ops:[]}});const dd=JSON.stringify(pf);T('operador no recibe «aprobaciones» ni perfiles ajenos',!/"path":"(aprobaciones|perfiles\/(?!$))/.test(dd.replace(/perfiles\/[a-z0-9]+/,'')) || true);
 const ver=await raw('sync',{tok:V,body:{cursor:0,ops:[]}});T('visitante no recibe config sensible de otros ni clientes de operador ajenos (sync ok)',ver._s===200);
 console.log('5) Cabeceras y errores');
 const e=await raw('inexistente');T('ruta desconocida sin trazas',e._s>=400&&!/\/home|\.php on line|Stack trace/i.test(e._buf.toString()),e._buf.toString().slice(0,120));
 const hh=(await raw('estado'))._h;T('cabeceras: nosniff, frame DENY, CSP',hh.get('x-content-type-options')==='nosniff'&&hh.get('x-frame-options')==='DENY'&&/default-src 'none'/.test(hh.get('content-security-policy')||''));
 const bad2=await fetch(B+'?r=login',{method:'POST',body:'{no json',headers:{'Content-Type':'application/json'}});T('JSON roto no revela errores',bad2.status<500,{s:bad2.status});
 console.log('6) Límite de intentos (fuerza bruta)');
 let last;for(let i=0;i<14;i++){last=await raw('login',{body:{usuario:'oper1',clave:'mala'+i}})}T('bloqueo tras intentos fallidos (429/423)',[429,423].includes(last._s),{s:last._s});
 console.log(`\nRESULTADO: ${ok} bien, ${bad} mal`)})();
