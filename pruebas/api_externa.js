// API pública v1: claves, permisos, filtro por cliente, límites y webhooks (validación). Uso: S=<carpeta> node pruebas/api_externa.js
const fs=require('fs'),{execSync}=require('child_process');
const B='http://localhost:8095/api/index.php';let ok=0,bad=0;const T=(n,c,x)=>{c?(ok++,console.log('  ✓',n)):(bad++,console.log('  ✗',n,x?JSON.stringify(x).slice(0,250):''))};
const rs=()=>execSync('php '+process.env.S+'/srv/rs.php');
async function api(r,body,tok,extra=''){const h={'Content-Type':'application/json',Origin:'http://localhost:8095'};if(tok)h.Authorization='Bearer '+tok;const res=await fetch(B+'?r='+r+extra,{method:body?'POST':'GET',headers:h,body:body?JSON.stringify(body):undefined});const j=await res.json().catch(()=>({}));j._s=res.status;return j}
const cap=()=>fs.readFileSync('/tmp/cap.txt','utf8').trim().split('\n').pop().split(' ')[1];
async function entrar(u){fs.writeFileSync('/tmp/cap.txt','');rs();await api('login',{usuario:u,clave:'Clave12345x'});rs();return (await api('login',{usuario:u,clave:'Clave12345x',codigo:cap()})).token}
const php=(c)=>execSync(`php -r "chdir('${process.env.S}/srv');require 'lib/auth.php';${c}"`).toString();
(async()=>{
 php(`doc_put('servicios/s1',['numero'=>'N-1','cliente'=>'Acme C.A.','estado'=>'ruta','placa'=>'AA1','origen'=>'A','destino'=>'B','actualizado'=>'2026-01-02T00:00:00Z','conductor'=>['nombre'=>'Pepe','cedula'=>'V-99','tel'=>'0414'],'gpsVivo'=>['coords'=>'10.5,-66.9','vel'=>40,'t'=>'2026-01-02T00:00:00Z']],'t');doc_put('servicios/s1/reportes/r1',['t'=>'2026-01-02T00:00:00Z','ubicacion'=>'X','estado'=>'ruta','novedadTipo'=>'Sin novedad'],'t');doc_put('servicios/s2',['numero'=>'N-2','cliente'=>'Otro S.A.','estado'=>'entregado','entregadoEn'=>'2026-01-01T00:00:00Z','actualizado'=>'2026-01-01T00:00:00Z'],'t');`);
 const A=await entrar('admin1'),O=await entrar('oper1');
 let r=await api('api_claves',{accion:'crear',nombre:'X',alcances:['servicios']},O);T('operador no administra claves',r._s===403,r);
 r=await api('api_claves',{accion:'crear',nombre:'Todo',alcances:['servicios','reportes','ubicacion']},A);T('admin crea clave',r.ok&&/^rcc_[a-f0-9]{40}$/.test(r.clave.clave),r);const K=r.clave.clave,KID=r.clave.id;
 r=await api('api_claves',{accion:'listar'},A);T('listado sin hash ni clave',r.claves.length===1&&!JSON.stringify(r).includes(K)&&!JSON.stringify(r).includes('hash'),r);
 r=await api('v1',null,null,'&p=ping');T('sin clave 401',r._s===401,r);
 r=await api('v1',null,'rcc_'+'0'.repeat(40),'&p=ping');T('clave falsa 401',r._s===401,r);
 r=await api('v1',null,K,'&p=ping');T('ping ok',r.ok===true,r);
 r=await api('v1',null,K,'&p=servicios&estado=todos');T('lista todos',r.total>=2,r);
 r=await api('v1',null,K,'&p=servicios');T('activos solo en ruta',r.servicios.some(x=>x.numero==='N-1')&&r.servicios.every(x=>x.cliente==='Acme C.A.'),r);
 T('no filtra cédula ni teléfono',!JSON.stringify(r).includes('V-99')&&!JSON.stringify(r).includes('0414'));
 r=await api('v1',null,K,'&p=servicio&id=N-1');T('detalle por número con reportes',r.id==='s1'&&r.reportes.length===1&&r.gps.lat===10.5,r);
 r=await api('v1',null,K,'&p=ubicacion&id=s1');T('ubicación',r.gps&&r.gps.lon===-66.9,r);
 r=await api('v1',null,K,'&p=servicio&id=nada');T('inexistente 404',r._s===404,r);
 r=await api('api_claves',{accion:'crear',nombre:'Solo Acme',alcances:['servicios'],clientes:['ACME c.a.']},A);const K2=r.clave.clave;
 r=await api('v1',null,K2,'&p=servicios&estado=todos');T('filtro por cliente',r.servicios.some(x=>x.numero==='N-1')&&r.servicios.every(x=>x.cliente==='Acme C.A.'),r);
 r=await api('v1',null,K2,'&p=servicio&id=s2');T('otro cliente 404',r._s===404,r);
 r=await api('v1',null,K2,'&p=ubicacion&id=s1');T('sin permiso ubicación 403',r._s===403,r);
 r=await api('v1',null,K2,'&p=servicio&id=s1');T('sin permiso: sin gps ni reportes',r.gps===undefined&&r.reportes===undefined,r);
 r=await api('api_claves',{accion:'editar',id:KID,nombre:'Todo',webhook:{url:'http://127.0.0.1/x'}},A);T('webhook http/interno rechazado',r._s===400,r);
 r=await api('api_claves',{accion:'editar',id:KID,nombre:'Todo',webhook:{url:'https://localhost/x'}},A);T('webhook localhost rechazado',r._s===400,r);
 r=await api('api_claves',{accion:'editar',id:KID,nombre:'Todo',webhook:{url:'https://8.8.8.8/hook',eventos:['servicio.estado']}},A);T('webhook público aceptado con secreto',r.ok&&r.secreto,r);
 r=await api('api_claves',{accion:'crear',nombre:'Vencida',alcances:['servicios'],vence:'2020-01-01'},A);const K3=r.clave.clave;
 r=await api('v1',null,K3,'&p=ping');T('clave vencida 403',r._s===403,r);
 r=await api('api_claves',{accion:'revocar',id:KID},A);r=await api('v1',null,K,'&p=ping');T('clave revocada 403',r._s===403,r);
 r=await api('api_claves',{accion:'crear',nombre:'Escritor',alcances:['servicios','escritura'],clientes:['Acme C.A.']},A);const KW=r.clave.clave;
 const post=async(m,extra,body,tok)=>{const res=await fetch(B+'?r=v1'+extra,{method:m,headers:{'Content-Type':'application/json',Authorization:'Bearer '+tok},body:JSON.stringify(body)});const j=await res.json().catch(()=>({}));j._s=res.status;return j};
 r=await post('POST','&p=servicios',{cliente:'Acme C.A.',origen:'A',destino:'B',placa:'zz 99'},K2);T('sin permiso escritura 403',r._s===403,r);
 r=await post('POST','&p=servicios',{cliente:'Acme C.A.',origen:'A',destino:'B'},KW);T('falta placa 400',r._s===400,r);
 r=await post('POST','&p=servicios',{cliente:'Otro S.A.',origen:'A',destino:'B',placa:'ZZ99'},KW);T('cliente ajeno 403',r._s===403,r);
 r=await post('POST','&p=servicios',{cliente:'acme c.a.',origen:'Caracas',destino:'Valencia',placa:'zz 99',precintos:['P1','P2'],conductor:{nombre:'Luis'},numero:'API-T1'},KW);T('crea servicio 201',r._s===201&&r.estado==='programado',r);const NID=r.id;
 r=await post('POST','&p=servicios',{cliente:'Acme C.A.',origen:'A',destino:'B',placa:'ZZ99',numero:'API-T1'},KW);T('número duplicado 409',r._s===409,r);
 r=await api('v1',null,KW,'&p=servicio&id=API-T1');T('se ve por la lectura',r.placa==='ZZ99'&&r.precintos.length===2&&r.estado==='programado',r);
 r=await post('PUT','&p=servicio&id='+NID,{destino:'Maracay',precintos:['P9']},KW);T('edita programado',r.ok,r);
 r=await api('v1',null,KW,'&p=servicio&id=API-T1');T('cambio aplicado',r.destino==='Maracay'&&r.precintos[0]==='P9',r);
 r=await post('PUT','&p=servicio&id=s1',{destino:'X'},KW);T('en ruta no se edita 409',r._s===409,r);
 const g=await (await fetch(B+'?r=v1&p=openapi')).json();T('openapi público',g.openapi&&g.paths,g);
 let n429=0;for(let i=0;i<130;i++){const x=await api('v1',null,K2,'&p=ping');if(x._s===429)n429++}T('límite 120/min → 429',n429>0,n429);
 console.log('RESULTADO:',ok,'bien,',bad,'mal');
})();
