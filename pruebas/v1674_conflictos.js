// 1.6.74 (auditoría §4): conflictos de sincronización sin sobrescritura silenciosa. Uso: W=<carpeta de trabajo del servidor de pruebas> node pruebas/v1674_conflictos.js
const fs=require('fs'),{execFileSync}=require('child_process');const W=process.env.W,B='http://localhost:8095/api/index.php',O='http://localhost:8095';let ok=0,mal=0;
const T=(n,c,x)=>{c?(ok++,console.log('  ✓',n)):(mal++,console.log('  ✗',n,x===undefined?'':JSON.stringify(x).slice(0,300)))};
const php=c=>execFileSync('php',['-r',"chdir('"+W+"/srv');require 'lib/auth.php';"+c]).toString();
async function api(r,body,tok){const h={'Content-Type':'application/json',Origin:O};if(tok)h.Authorization='Bearer '+tok;const res=await fetch(B+'?r='+r,{method:'POST',headers:h,body:JSON.stringify(body)});const j=await res.json().catch(()=>({}));j._s=res.status;return j}
async function entrar(u){php("q(\"DELETE FROM ajustes WHERE clave LIKE 'lim:%'\");");fs.writeFileSync(W+'/cap.txt','');const p=await api('login_paso',{usuario:u});let r=await api('login',{usuario:u,paso:p.paso,sin_clave:1});if(r.token)return r.token;const c=fs.readFileSync(W+'/cap.txt','utf8').trim().split('\n').pop().split(' ')[1];return (await api('login',{usuario:u,paso:p.paso,sin_clave:1,metodo:r.metodo,codigo:c})).token}
const op=(k,path,data,t)=>({id:'op'+Math.random().toString(36).slice(2),k,path,data,t});
(async()=>{const A=await entrar('admin1'),Op=await entrar('oper1');const z=ms=>new Promise(r=>setTimeout(r,ms));let t0;
 let r=await api('sync',{ops:[op('set','servicios/cf1',{numero:'CF-1',cliente:'Acme',origen:'A',destino:'B',placa:'AAA111',estado:'programado',notas:'v1'},Date.now())],cursor:0},A);T('crea el servicio',r.resultados[0].ok,r.resultados);
 await z(2500);t0=Date.now();await z(2500); // el operador edita sin conexión en t0; el administrador cambia después
 // el operador edita «notas» con un cambio hecho ANTES (sin conexión) del cambio del administrador
 r=await api('sync',{ops:[op('update','servicios/cf1',{notas:'del administrador'},Date.now())],cursor:0},A);T('el administrador cambia notas',r.resultados[0].ok);
 r=await api('sync',{ops:[op('update','servicios/cf1',{notas:'del operador (viejo)'},t0)],cursor:0},Op);const x=r.resultados[0];
 T('el cambio viejo del mismo campo se rechaza',x.ok===false&&/conflicto/.test(x.error),x);T('devuelve la versión vigente',x.doc&&x.doc.d&&x.doc.d.notas==='del administrador',x.doc);
 T('el servidor conserva el dato más reciente',JSON.parse(php("echo json_encode(doc_get('servicios/cf1'));")).notas==='del administrador');
 r=await api('sync',{ops:[op('update','servicios/cf1',{placa:'BBB222'},t0)],cursor:0},Op);T('un campo distinto se aplica aunque sea viejo',r.resultados[0].ok,r.resultados[0]);
 r=await api('sync',{ops:[op('set','servicios/cf1',{numero:'CF-1',cliente:'Otro',origen:'A',destino:'B',placa:'ZZZ',estado:'programado'},t0)],cursor:0},Op);T('reemplazo completo viejo se rechaza',r.resultados[0].ok===false&&/conflicto/.test(r.resultados[0].error),r.resultados[0]);
 r=await api('sync',{ops:[op('update','servicios/cf1',{notas:'nuevo del operador'},Date.now())],cursor:0},Op);T('un cambio nuevo del mismo campo sí se aplica',r.resultados[0].ok,r.resultados[0]);
 r=await api('sync',{ops:[op('update','servicios/cf1',{notas:'otra vez'},t0)],cursor:0},Op);T('sus propios cambios no chocan consigo mismos',r.resultados[0].ok,r.resultados[0]);
 r=await api('sync',{ops:[op('update','servicios/cf1',{ubicacion:'Peaje nuevo',actualizado:new Date().toISOString()},Date.now())],cursor:0},A);
 r=await api('sync',{ops:[op('update','servicios/cf1',{ubicacion:'Peaje viejo',actualizado:'2000-01-01T00:00:00Z',notas2:'x'},t0)],cursor:0},Op);let sv=JSON.parse(php("echo json_encode(doc_get('servicios/cf1'));"));
 T('reporte viejo: sin error y sin pisar la ubicación nueva',r.resultados[0].ok&&sv.ubicacion==='Peaje nuevo'&&sv.notas2==='x',[r.resultados[0],sv.ubicacion]);
 r=await api('sync',{ops:[op('delete','servicios/cf1',null,t0)],cursor:0},A);T('borrar con versión vieja se rechaza',r.resultados[0].ok===false,r.resultados[0]);
 T('queda en la bitácora',+php("echo q1(\"SELECT COUNT(*) n FROM auditoria WHERE accion='conflicto_sync'\")['n'];")>=3);
 r=await api('sync',{ops:[op('set','servicios/cf1/reportes/r1',{t:new Date().toISOString(),ubicacion:'X',estado:'ruta',novedadTipo:'Sin novedad'},t0)],cursor:0},Op);T('los registros nuevos (reportes) no se afectan',r.resultados[0].ok,r.resultados[0]);
 console.log(`\n${ok} correctas, ${mal} fallidas`);process.exit(mal?1:0)})();
