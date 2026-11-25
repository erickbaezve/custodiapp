// 1.9.85: el formulario abierto con el botón de paradas solo pregunta qué parada (arriba), sin «Ubicación actual», «Estado» ni «Tipo de
// evento» (se llenan solos); la ubicación aparece solo para «otra parada». El botón dice «Registrar parada» o «Reanudar marcha» según
// el momento, igual que el botón de enviar. Nombres de botones concretos. Uso: P=<proyecto> node pruebas/v1985_paradas_form.js [captura.png]
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const srv=http.createServer((q,s)=>{if(q.url.split('?')[0]==='/app/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end('<!doctype html>'+fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={'));return}s.writeHead(404);s.end('')});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(0,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{const p=await b.newPage({viewport:{width:390,height:1400},deviceScaleFactor:1,locale:'es-ES'});p.on('pageerror',e=>errs.push(e.message));await p.route(/cdnjs|tile|openstreetmap|osrm|google|unpkg/,r=>r.abort());
  await p.goto('http://127.0.0.1:'+srv.address().port+'/app/');await p.waitForFunction(()=>typeof window.__ev==='function');
  const ini=()=>p.evaluate(()=>{const st=__ev('st');st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u1';st.srvOk=true;st.perfil={rol:'admin',nombre:'Coord'};st.isOwner=true;st.canEdit=true;st.config={marca:{nombre:'E'}};
    st.db={doc:()=>({set:()=>Promise.resolve(),update:()=>Promise.resolve(),get:()=>Promise.resolve({exists:false,data:()=>({})}),onSnapshot:()=>()=>{}}),collection:()=>{const q={where:()=>q,orderBy:()=>q,limit:()=>q,doc:()=>({set:()=>Promise.resolve()}),get:()=>Promise.resolve({docs:[]}),onSnapshot:()=>()=>{}};return q}};
    st.servicios=[{id:'s1',numero:'ADV-1',cliente:'Aceites',origen:'Villa Del Rosario',destino:'San Antonio',placa:'AA1',estado:'ruta',inicioRuta:new Date().toISOString(),creado:new Date().toISOString(),paradasP:[{n:'Templo Historico'},{n:'La Parada'}],paradasEst:[]}];st.view='servicios';__ev('render')(true);__ev('openSel')('s1')});
  await ini();await p.waitForTimeout(250);
  const b1=await p.evaluate(()=>{const x=document.querySelector('[data-spar]');return x&&x.textContent});
  T('sin estar en una parada el botón dice «Registrar parada»',b1==='🅿 Registrar parada');
  const nom=await p.evaluate(()=>[...document.querySelectorAll('.dact button')].map(x=>x.textContent.trim()));
  T('botones con nombre concreto: Nuevo reporte, Editar servicio, Duplicar servicio, Descargar informe',['Nuevo reporte','Editar servicio','⧉ Duplicar servicio','📄 Descargar informe'].every(t=>nom.includes(t)));
  await p.click('[data-spar]');await p.waitForTimeout(250);
  const f=await p.evaluate(()=>{const fm=document.getElementById('f_ubi');const prim=fm&&fm.querySelector('input,select,textarea');const sb=fm&&fm.querySelector('button[type=submit]');
    return{hay:!!fm,prim:prim&&prim.id,ub:!!document.getElementById('u_ub'),est:!!document.getElementById('u_est'),tipo:!!document.getElementById('u_tipo'),co:!!document.getElementById('u_co'),sb:sb&&sb.textContent,h2:fm&&fm.querySelector('h2').textContent}});
  T('el formulario empieza con «¿Qué parada marca?» ('+f.prim+')',f.hay&&f.prim==='u_parm');
  T('sin «Ubicación actual», «Estado» ni «Tipo de evento»; sigue la ubicación GPS',!f.ub&&!f.est&&!f.tipo&&f.co);
  T('título y botón de enviar dicen «Registrar parada»',f.h2==='🅿 Registrar parada'&&f.sb==='🅿 Registrar parada');
  if(process.argv[2])await (await p.$('#f_ubi')).screenshot({path:process.argv[2]});
  await p.selectOption('#u_parm','llego|-1');await p.waitForTimeout(200);
  const g=await p.evaluate(()=>{const l=document.querySelector('label[for=u_ub]');return{ub:!!document.getElementById('u_ub'),lab:l&&l.textContent}});
  T('«otra parada (no programada)» pide el nombre o lugar de la parada',g.ub&&/Nombre o lugar de la parada/.test(g.lab));
  // ya llegaron a la parada 1: el botón dice «Reanudar marcha» y el formulario también
  await p.evaluate(()=>{const st=__ev('st');st.showUbi=false;st.d.ubi={};st.servicios[0].paradasEst=[{llego:Date.now()-600000}];__ev('render')(true)});await p.waitForTimeout(200);
  const b2=await p.evaluate(()=>{const x=document.querySelector('[data-spar]');return x&&x.textContent});
  T('en una parada (llegaron y no salieron) el botón dice «Reanudar marcha»',b2==='▶ Reanudar marcha');
  await p.click('[data-spar]');await p.waitForTimeout(250);
  const r=await p.evaluate(()=>{const st=__ev('st'),sb=document.querySelector('#f_ubi button[type=submit]');return{sb:sb&&sb.textContent,t:st.d.ubi.novedadTipo,e:st.d.ubi.estado,ub:st.d.ubi.ubicacion}});
  T('el formulario de reanudar: botón «Reanudar marcha», tipo y estado listos ('+JSON.stringify(r)+')',r.sb==='▶ Reanudar marcha'&&r.t==='Reanuda la marcha tras parada'&&r.e==='ruta'&&r.ub==='Templo Historico');
  const h=fs.readFileSync(P+'/app/rastreo.html','utf8');
  T('custodio y chofer: «Escanear precinto» y el mismo botón de paradas; cumplido «Descargar cumplido»',h.includes('>Escanear precinto</button>')&&(h.match(/🧾 Descargar cumplido<\/button>/g)||[]).length===2&&!h.includes('Cumplido PDF</button>'));
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
