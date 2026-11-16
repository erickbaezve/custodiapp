// 1.6.80 (auditoría §7): acceso a datos ajenos (IDOR) y concurrencia. Uso: S=<carpeta de trabajo del servidor de pruebas> node pruebas/v1680_idor_concurrencia.js
const fs=require('fs'),{execFileSync}=require('child_process');const {rs,cap,entrarCon,S}=require('./_entrar');
const B='http://localhost:8095/api/index.php',H={'Content-Type':'application/json',Origin:'http://localhost:8095'};let ok=0,mal=0;
const T=(n,c,x)=>{c?(ok++,console.log('  ✓',n)):(mal++,console.log('  ✗',n,x===undefined?'':JSON.stringify(x).slice(0,300)))};
const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';"+c]).toString();
async function api(r,b,t){const h=Object.assign({},H);if(t)h.Authorization='Bearer '+t;const res=await fetch(B+'?r='+r,{method:b?'POST':'GET',headers:h,body:b?JSON.stringify(b):undefined});const j=await res.json().catch(()=>({}));j._s=res.status;return j}
const op=(k,path,data)=>({id:'o'+Math.random().toString(36).slice(2),k,path,data,t:Date.now()});
const docs=async(t)=>{let cur=0,all=[];for(let i=0;i<50;i++){const r=await api('sync',{ops:[],cursor:cur},t);all=all.concat(r.docs||[]);cur=r.cursor;if(!r.mas)break}return all};
(async()=>{
 // datos: dos empresas, dos custodios con un servicio cada uno
 php(`foreach (['10100' => 'e1', '20200' => 'e2'] as $c => $e) doc_put('invitaciones/' . hash('sha256', 'esc:' . doc_norm($c, 'V')), ['rol' => 'escolta', 'nombre' => 'Custodio ' . $e, 'correo' => $e . '@x.com', 'verif' => ['correo'], 'escoltaId' => $e, 'docTipo' => 'V'], 't');
   doc_put('servicios/sA', ['numero' => 'A-1', 'cliente' => 'Acme', 'origen' => 'A', 'destino' => 'B', 'estado' => 'ruta', 'escolta' => ['escId' => 'e1', 'nombre' => 'C1']], 't');
   doc_put('servicios/sB', ['numero' => 'B-1', 'cliente' => 'Otra', 'origen' => 'A', 'destino' => 'B', 'estado' => 'ruta', 'escolta' => ['escId' => 'e2', 'nombre' => 'C2']], 't');
   $v = q1('SELECT id FROM usuarios WHERE usuario=?', ['vis1']); $p = doc_get('perfiles/' . $v['id']); $p['empresas'] = ['Acme']; doc_put('perfiles/' . $v['id'], $p, 't');`);
 const esc=async c=>{fs.writeFileSync(S+'/cap.txt','');rs();const p=await api('login_paso',{usuario:c});const r=await api('login_escolta',{cedula:c,tipo:'V',paso:p.paso});rs();return (await api('login_escolta',{cedula:c,tipo:'V',paso:p.paso,codigo:cap(),metodo:r.metodo})).token};
 const E1=await esc('10100'),V=await entrarCon('vis1'),O=await entrarCon('oper1'),A=await entrarCon('admin1');T('entran custodio, destinatario, operador y administrador',!!(E1&&V&&O&&A));
 console.log('1) Acceso a datos ajenos (IDOR)');
 let d=await docs(E1);T('custodio: solo ve su servicio',d.some(x=>x.p==='servicios/sA')&&!d.some(x=>x.p==='servicios/sB'),d.map(x=>x.p).filter(p=>p.startsWith('servicios')));
 let r=await api('sync',{ops:[op('update','servicios/sB',{estado:'entregado'})],cursor:0},E1);T('custodio: no cambia el servicio de otro',r.resultados[0].ok===false&&JSON.parse(php("echo json_encode(doc_get('servicios/sB'));")).estado==='ruta',r.resultados[0]);
 r=await api('sync',{ops:[op('set','servicios/sB/reportes/x',{t:new Date().toISOString(),ubicacion:'falso'})],cursor:0},E1);T('custodio: no agrega reportes a un servicio ajeno',r.resultados[0].ok===false,r.resultados[0]);
 d=await docs(V);T('destinatario: solo servicios de su empresa',d.some(x=>x.p==='servicios/sA')&&!d.some(x=>x.p==='servicios/sB'),d.map(x=>x.p).filter(p=>p.startsWith('servicios')));
 r=await api('sync',{ops:[op('update','servicios/sA',{estado:'entregado'})],cursor:0},V);T('destinatario: no escribe',r.resultados[0].ok===false,r.resultados[0]);
 const aid=JSON.parse(php("echo json_encode(q1('SELECT id FROM usuarios WHERE usuario=?',['admin1']));")).id;
 r=await api('sync',{ops:[op('update','perfiles/'+aid,{nombre:'Hackeado',rol:'operador'})],cursor:0},O);T('operador: no edita el perfil del administrador',r.resultados[0].ok===false&&JSON.parse(php("echo json_encode(doc_get('perfiles/"+aid+"'));")).rol==='admin',r.resultados[0]);
 r=await api('usuario_editar',{uid:aid,nombre:'X'},O);T('operador: sin acceso a usuario_editar',r._s===403,r);
 r=await api('auditoria',null,O);T('operador: sin acceso a la bitácora de seguridad',r._s===403,r);
 r=await api('auditoria',null,E1);T('custodio: sin acceso a la bitácora de seguridad',r._s===403,r);
 r=await api('respaldos',null,O);T('operador: sin acceso a respaldos',r._s===403||r._s===404,r);
 console.log('2) Concurrencia');
 const tareas=[];for(let i=0;i<40;i++)tareas.push(api('sync',{ops:[op('update','servicios/sA',{nota:'n'+i})],cursor:0},i%2?A:O));
 const rr=await Promise.all(tareas);T('40 cambios a la vez: todos responden sin error del servidor',rr.every(x=>x._s===200&&x.resultados&&x.resultados[0]),rr.filter(x=>x._s!==200).slice(0,2));
 const fin=JSON.parse(php("echo json_encode(doc_get('servicios/sA'));"));T('el servicio queda con uno de los valores y sin dañarse',/^n\d+$/.test(fin.nota||'')&&fin.numero==='A-1',fin);
 const dup=op('set','servicios/sA/reportes/dup1',{t:new Date().toISOString(),ubicacion:'Peaje',estado:'ruta',novedadTipo:'Sin novedad'});
 await Promise.all(Array.from({length:10},()=>api('sync',{ops:[dup],cursor:0},O)));
 T('la misma operación 10 veces a la vez se registra una sola vez',+php("echo q1('SELECT COUNT(*) n FROM ops WHERE op_id=?',['"+dup.id+"'])['n'];")===1);
 await Promise.all(Array.from({length:30},(_,i)=>api('sync',{ops:[op('update','catalogo/general',{['k'+i]:i})],cursor:0},A)));
 T('bitácora íntegra tras 30 escrituras en paralelo',JSON.parse(php("echo json_encode(auditoria_verificar());")).ok===true,php("echo json_encode(auditoria_verificar());"));
 rs();const p=await api('login_paso',{usuario:'oper1'});await api('login',{usuario:'oper1',paso:p.paso,sin_clave:1,metodo:'correo'});
 const malos=await Promise.all(Array.from({length:20},()=>api('login',{usuario:'oper1',paso:p.paso,sin_clave:1,metodo:'correo',codigo:'000000'})));
 T('20 códigos malos a la vez: ninguno entra y se aplica el límite',malos.every(x=>!x.token)&&malos.some(x=>x._s===429),malos.map(x=>x._s).join(','));
 console.log(`\n${ok} correctas, ${mal} fallidas`);process.exit(mal?1:0)})();
