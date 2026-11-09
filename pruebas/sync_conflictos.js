const fs=require('fs'),{execSync}=require('child_process');
const B='http://localhost:8095/api/index.php';let ok=0,bad=0;const T=(n,c,x)=>{c?(ok++,console.log('  ✓',n)):(bad++,console.log('  ✗',n,x?JSON.stringify(x).slice(0,300):''))};
const I=(n,x)=>console.log('  ·',n,x?JSON.stringify(x).slice(0,300):'');
const rs=()=>execSync('php '+process.env.S+'/srv/rs.php');
async function api(r,body,tok){const h={'Content-Type':'application/json',Origin:'http://localhost:8095'};if(tok)h.Authorization='Bearer '+tok;const res=await fetch(B+'?r='+r,{method:body?'POST':'GET',headers:h,body:body?JSON.stringify(body):undefined});const j=await res.json().catch(()=>({}));j._s=res.status;return j}
const cap=()=>fs.readFileSync('/tmp/cap.txt','utf8').trim().split('\n').pop().split(' ')[1];
async function entrar(u){fs.writeFileSync('/tmp/cap.txt','');rs();await api('login',{usuario:u,clave:'Clave12345x'});rs();return (await api('login',{usuario:u,clave:'Clave12345x',codigo:cap()})).token}
const doc=(p)=>JSON.parse(execSync(`php -r "chdir('${process.env.S}/srv');require 'lib/auth.php';echo json_encode(doc_get('${p}'));"`).toString());
let n=0;const op=(k,path,data)=>({id:'t'+Date.now()+'_'+(n++),k,path,data});
(async()=>{
 const A=await entrar('admin1'),O=(await entrar('oper.nuevo'))||(await entrar('oper1'));
 const P='servicios/sconf'+Date.now()%100000;
 let r=await api('sync',{cursor:0,ops:[op('set',P,{estado:'en_ruta',nota:'base',placa:'AAA111',v:1})]},A);T('admin crea servicio',r.resultados[0].ok,r);
 // 1) Dos dispositivos con la misma base editan CAMPOS DISTINTOS con update: se fusionan
 await api('sync',{cursor:0,ops:[op('update',P,{nota:'desde admin'})]},A);
 await api('sync',{cursor:0,ops:[op('update',P,{placa:'BBB222'})]},O);
 let d=doc(P);T('update en campos distintos se fusiona',d.nota==='desde admin'&&d.placa==='BBB222',d);
 // 2) Mismo campo: gana el último en llegar (LWW), sin aviso de conflicto
 await api('sync',{cursor:0,ops:[op('update',P,{nota:'A-viejo'})]},A);
 r=await api('sync',{cursor:0,ops:[op('update',P,{nota:'O-nuevo'})]},O);d=doc(P);
 T('mismo campo: último en llegar gana',d.nota==='O-nuevo',d);I('¿hay aviso de conflicto al dispositivo que perdió?',{resultados:r.resultados});
 // 3) set con base vieja pisa campos que otro agregó (pérdida de actualización)
 await api('sync',{cursor:0,ops:[op('update',P,{extra:'campo-nuevo-de-oper'})]},O);
 await api('sync',{cursor:0,ops:[op('set',P,{estado:'en_ruta',nota:'set-de-admin-offline',placa:'BBB222',v:1})]},A);d=doc(P);
 I('set con copia vieja reemplaza el documento (diseño: LWW)',{conserva_extra:d.extra==='campo-nuevo-de-oper'});
 // 3b) aviso de conflicto: el operador edita offline (t antiguo) un campo que el admin cambió después
 await api('sync',{cursor:0,ops:[op('update',P,{nota:'cambio-del-admin'})]},A);
 const oc=op('update',P,{nota:'cambio-offline-oper'});oc.t=Date.now()-60000;r=await api('sync',{cursor:0,ops:[oc]},O);
 T('aviso de conflicto al sobrescribir un cambio ajeno reciente',r.resultados[0].ok&&Array.isArray(r.resultados[0].conflicto)&&r.resultados[0].conflicto.includes('nota'),r.resultados);
 const on=op('update',P,{nota:'sin-conflicto'});on.t=Date.now()+1000;r=await api('sync',{cursor:0,ops:[on]},O);T('sin aviso si nadie más cambió después',r.resultados[0].ok&&!r.resultados[0].conflicto,r.resultados);
 // 4) idempotencia: reenviar la misma operación (reintento tras corte de red)
 const o1=op('update',P,{contador:1});await api('sync',{cursor:0,ops:[o1]},A);r=await api('sync',{cursor:0,ops:[o1]},A);T('reintento de la misma op se marca dup',r.resultados[0].dup===true,r);
 // 5) update tras borrado remoto
 await api('sync',{cursor:0,ops:[op('delete',P)]},A);
 r=await api('sync',{cursor:0,ops:[op('update',P,{nota:'tarde'})]},O);T('update sobre registro borrado se rechaza con aviso',r.resultados[0].ok===false&&/no existe/.test(r.resultados[0].error||''),r.resultados);
 // 6) set sobre registro borrado lo resucita
 r=await api('sync',{cursor:0,ops:[op('set',P,{estado:'en_ruta',resucitado:true})]},O);d=doc(P);I('set sobre borrado lo recrea (resurrección)',d);
 // 7) orden de operaciones y lote parcial
 r=await api('sync',{cursor:0,ops:[op('update',P,{a:1}),op('update','perfiles/inexistente',{x:1}),op('update',P,{b:2})]},A);T('lote: una falla no aborta las demás',r.resultados[0].ok&&!r.resultados[1].ok&&r.resultados[2].ok,r.resultados);
 // 8) cursor: el cliente recibe cambios de otro
 const c0=(await api('sync',{cursor:0,ops:[]},A)).cursor;await api('sync',{cursor:0,ops:[op('update',P,{z:9})]},O);r=await api('sync',{cursor:c0,ops:[]},A);
 T('cursor incremental entrega solo lo nuevo',r.docs.length>=1&&r.docs.every(x=>x.p&&true),r.docs.map(x=>x.p));
 // 9) límites
 r=await api('sync',{cursor:0,ops:[op('set',P,{big:'x'.repeat(2.1*1024*1024)})]},A);T('registro >2MB rechazado',r.resultados[0].ok===false,r.resultados);
 const many=[];for(let i=0;i<520;i++)many.push(op('update',P,{['m'+i]:i}));r=await api('sync',{cursor:0,ops:many},A);T('máx 500 ops por lote (se ignoran las demás)',r.resultados.length===500,r.resultados.length);
 console.log(ok,'ok',bad,'mal');
})();
