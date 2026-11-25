// 1.9.76: revisión de diseño. En celular (375), tableta (768) y laptop (1366): ninguna vista principal se sale de la pantalla,
// la fecha de la barra sale una sola vez (corta en el celular), el aviso «Reportar …» no corta el texto, «ENTREGADO» no tapa al cliente,
// las rutas sin abreviatura muestran la ciudad y no aparece «→ ~—». Uso: P=<proyecto> node pruebas/v1976_diseno.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{s.writeHead(q.url==='/'?200:404,{'Content-Type':'text/html; charset=utf-8'});s.end(q.url==='/'?'<!doctype html>'+fuente:'')});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(0,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{for(const w of [375,768,1366]){const p=await b.newPage({viewport:{width:w,height:900},locale:'es-ES'});p.on('pageerror',e=>errs.push(e.message));await p.route(/cdnjs|tile|openstreetmap|osrm|google/,r=>r.abort());
  await p.goto('http://127.0.0.1:'+srv.address().port+'/');await p.waitForFunction(()=>typeof window.__ev==='function');
  const r=await p.evaluate(()=>{const st=__ev('st'),H=h=>new Date(Date.now()-h*36e5).toISOString();st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u1';st.srvOk=true;st.perfil={rol:'admin',nombre:'Coord'};st.isOwner=true;st.canEdit=true;st.config={marca:{nombre:'Empresa C.A'}};
   st.servicios=[['ruta','Aceites del Valle',H(30)],['detenido','Distribuidora Nacional',H(3)],['entregado','Cliente Entregado Con Nombre Muy Largo de Empresa',H(30)]].map((x,i)=>({id:'s'+i,numero:'ADV-26112'+i+'-00'+i,estado:x[0],cliente:x[1],origen:'Ciudad Sin Abreviatura Uno (Estado)',destino:'Ciudad Sin Abreviatura Dos (Estado)',placa:'P'+i,inicioRuta:H(20),actualizado:x[2],ubicacion:'Calle 1',entregadoEn:x[0]==='entregado'?H(1):undefined,frecuencia:60,conductor:{nombre:'Chofer'}}));
   st.db={doc:()=>({set:()=>Promise.resolve(),get:()=>Promise.resolve({exists:false,data:()=>({})}),onSnapshot:()=>()=>{}}),collection:()=>{const q={where:()=>q,orderBy:()=>q,limit:()=>q,get:()=>Promise.resolve({docs:[]}),onSnapshot:()=>()=>{}};return q}};
   const out={};for(const v of ['dashboard','servicios','entregados','escoltas','config','documentos','usuarios']){st.view=v;__ev('render')(true);out[v]=document.documentElement.scrollWidth-innerWidth}
   st.view='servicios';__ev('render')(true);const vis=e=>e&&getComputedStyle(e).display!=='none';
   const fechas=[...document.querySelectorAll('.rj-dl,.rj-dc')].filter(vis).length,botones=[...document.querySelectorAll('.notif .vbtns .btn')].map(x=>x.scrollWidth<=x.clientWidth+1),txt=document.body.innerText;
   st.view='entregados';__ev('render')(true);const cli=document.querySelector('.srows.ent .srow .scli'),row=cli&&cli.closest('.srow'),rr=row&&row.getBoundingClientRect(),cr=cli&&cli.getBoundingClientRect();
   st.view='dashboard';__ev('render')(true);const dash=document.body.innerText;
   return{out,fechas,botones,flecha:/→ ~—/.test(txt),tapa:cr&&rr?rr.right-cr.right>=90:false,ciudad:/Ciudad Sin Abreviatura Uno → Ciudad Sin Abreviatura Dos/.test(dash)||/Ciudad Sin Abreviatura Uno/.test(dash)}});
  T(w+' px: ninguna vista principal se sale de la pantalla ('+JSON.stringify(r.out)+')',Object.values(r.out).every(x=>x<=1));
  T(w+' px: la fecha de la barra sale una sola vez',r.fechas===1);
  T(w+' px: los botones «Reportar …» del aviso no cortan el texto',r.botones.length>0&&r.botones.every(Boolean));
  T(w+' px: «ENTREGADO» no tapa el nombre del cliente',r.tapa);
  T(w+' px: rutas sin abreviatura muestran la ciudad y no aparece «→ ~—»',r.ciudad&&!r.flecha);
  await p.close()}
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
