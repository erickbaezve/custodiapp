// 1.9.57: cada uno ve a sus compañeros, no a sí mismo (chofer: otro chofer y custodios; custodio: choferes y otro custodio),
// con el título según lo que se ve; y el estado del servicio va en la línea de las ciudades (tarjeta del custodio y detalle en el celular).
// Uso: P=<proyecto> node pruebas/v1957_equipo.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{s.writeHead(q.url==='/'?200:404,{'Content-Type':'text/html; charset=utf-8'});s.end(q.url==='/'?'<!doctype html>'+fuente:'')});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8057,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{const p=await b.newPage({viewport:{width:390,height:1200}});p.on('pageerror',e=>errs.push(e.message));await p.route(/cdnjs|tile|nominatim|osrm/,r=>r.abort());
  await p.goto('http://127.0.0.1:8057/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  const ver=(perfil,srv)=>p.evaluate(([perfil,srv])=>{const st=__ev('st');st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u9';st.perfil=Object.assign({rol:'escolta',invitado:'h',documento:'1'},perfil);st.myInv={rol:'escolta'};st.srvOk=true;st.config={};
    st.servicios=[Object.assign({id:'s1',numero:'G1',estado:'ruta',inicioRuta:new Date().toISOString(),cliente:'Cli',origen:'Caracas',destino:'Valencia',placa:'AA1',precintos:['P1']},srv)];st.view='esc';st.eacc={s1:true};__ev('render')(true);
    const c=document.querySelector('.ecard');if(!c)return{no:1};const R=e=>e.getBoundingClientRect(),pl=c.querySelector('.ecab .pill'),nm=c.querySelector('.ecn .small');
    return{tit:c.querySelector('.ecrew>.lbl').textContent,nombres:[...c.querySelectorAll('.ecrew .fcont b')].map(e=>e.textContent),rot:[...c.querySelectorAll('.ecrew .fcont .lbl')].map(e=>e.textContent),
      estFila:pl&&nm?Math.abs((R(pl).top+R(pl).bottom)/2-(R(nm).top+R(nm).bottom)/2):99}},[perfil,srv]);
  const C1={nombre:'Chofer Uno',conId:'c1',tel:'1'},C2={nombre:'Chofer Dos',conId:'c2',tel:'2'},E1={nombre:'Cust Uno',escId:'e1',tel:'3'},E2={nombre:'Cust Dos',escId:'e2',tel:'4'};
  let r=await ver({escoltaId:'e1'},{conductor:C1,escolta:E1,escolta2:E2});
  T('custodio 1 (2 custodios, 1 chofer): ve al chofer y al custodio 2, no a sí mismo · «'+r.tit+'» '+r.nombres,r.nombres.join()==='Chofer Uno,Cust Dos'&&r.tit==='Chofer y otro custodio');
  r=await ver({escoltaId:'e2'},{conductor:C1,escolta:E1,escolta2:E2});T('custodio 2: ve al chofer y al custodio 1 · '+r.nombres,r.nombres.join()==='Chofer Uno,Cust Uno');
  r=await ver({escoltaId:'e1'},{conductor:C1,conductor2:C2,escolta:E1});T('custodio solo con 2 choferes: ve los 2 choferes · «'+r.tit+'» '+r.rot,r.nombres.join()==='Chofer Uno,Chofer Dos'&&r.tit==='Choferes'&&r.rot.join()==='Chofer 1,Chofer 2');
  r=await ver({escoltaId:'c1',chofer:true},{conductor:C1,escolta:E1,escolta2:E2});T('chofer con 2 custodios: ve los 2 custodios, no a sí mismo · «'+r.tit+'» '+r.nombres,r.nombres.join()==='Cust Uno,Cust Dos'&&r.tit==='Custodios');
  r=await ver({escoltaId:'c2',chofer:true},{conductor:C1,conductor2:C2,escolta:E1,escolta2:E2});T('chofer 2 (2 choferes, 2 custodios): ve al chofer 1 y los 2 custodios · «'+r.tit+'» '+r.nombres,r.nombres.join()==='Chofer Uno,Cust Uno,Cust Dos'&&r.tit==='Otro chofer y custodios');
  T('el estado va en la línea de las ciudades ('+r.estFila.toFixed(1)+')',r.estFila<10);
  // detalle en el celular: el estado en la línea de las ciudades, sin fila propia
  const d=await p.evaluate(()=>{const st=__ev('st');st.perfil={rol:'admin'};st.isOwner=true;st.myInv=null;st.selId='s1';st.selRep=[];st.view='detalle';__ev('render')(true);
    const R=e=>e.getBoundingClientRect(),vis=[...document.querySelectorAll('.dhead .pill')].filter(e=>e.offsetParent),nm=document.querySelector('.dhead .dh-names>span');
    return{n:vis.length,fila:vis[0]&&nm?Math.abs((R(vis[0]).top+R(vis[0]).bottom)/2-(R(nm).top+R(nm).bottom)/2):99,arriba:vis[0]?R(vis[0]).top<R(document.querySelector('.dhead .iata')||vis[0]).top-4:true}});
  T('detalle 390px: un solo estado visible, en la línea de las ciudades ('+d.n+', '+d.fila.toFixed(1)+')',d.n===1&&d.fila<10&&!d.arriba);
  await p.setViewportSize({width:1280,height:900});const w=await p.evaluate(()=>{__ev('render')(true);return[...document.querySelectorAll('.dhead .pill')].filter(e=>e.offsetParent).length});T('detalle en computador: un solo estado visible ('+w+')',w===1);
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
