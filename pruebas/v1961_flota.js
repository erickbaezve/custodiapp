// 1.9.61: mantenimiento y gastos de la flota: registrar mantenimiento (con próximo) y gastos por camión, totales del mes y del año,
// kilometraje, aviso del próximo mantenimiento en la lista y en la barra de vencimientos. Uso: P=<proyecto> node pruebas/v1961_flota.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{s.writeHead(q.url==='/'?200:404,{'Content-Type':'text/html; charset=utf-8'});s.end(q.url==='/'?'<!doctype html>'+fuente:'')});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8064,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{const p=await b.newPage({viewport:{width:390,height:1000},hasTouch:true,isMobile:true});p.on('pageerror',e=>errs.push(e.message));await p.route(/cdnjs|tile/,r=>r.abort());await p.goto('http://127.0.0.1:8064/');await p.waitForFunction(()=>typeof window.__ev==='function');
  await p.evaluate(()=>{const st=__ev('st');st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u1';st.perfil={rol:'admin',nombre:'Coord'};st.isOwner=true;st.canEdit=true;st.srvOk=true;st.config={marca:{nombre:'E'}};st.servicios=[];
    const hoy=new Date().toISOString().slice(0,10),ant=new Date(Date.now()-400*864e5).toISOString().slice(0,10);window.__R={c1:[{id:'r0',tipo:'gasto',categoria:'Peaje',fecha:hoy,monto:20},{id:'rv',tipo:'gasto',categoria:'Combustible',fecha:ant,monto:999}]};window.__U=[];
    st.camiones=[{id:'c1',placa:'AA126BA',marca:'Ford',modelo:'Cargo',kmActual:100000}];
    st.db={collection:function(c){var id=c.split('/')[1];return{orderBy:function(){return{limit:function(){return{get:function(){return Promise.resolve({docs:(window.__R[id]||[]).map(function(x){return{id:x.id,data:function(){return x}}})})}}}}},doc:function(){return{set:function(d){d.id='n'+Date.now();(window.__R[id]=window.__R[id]||[]).unshift(d);return Promise.resolve()}}}}},
      doc:function(pth){return{update:function(u){window.__U.push([pth,u]);Object.assign(st.camiones[0],u);return Promise.resolve()},delete:function(){return Promise.resolve()}}}};
    st.view='camiones';__ev('render')(true)});
  await p.tap('[data-camman="c1"]');await p.waitForTimeout(200);
  let r=await p.evaluate(()=>({k:[...document.querySelectorAll('.mkpi .kpi b')].map(x=>x.textContent),hist:document.querySelectorAll('.mrow').length}));
  T('abre «Mantenimiento y gastos» con el total del mes (solo lo de este mes) y el kilometraje ('+r.k.join(' | ')+')',/20/.test(r.k[0])&&!/999/.test(r.k[0])&&/100000 km/.test(r.k[2])&&r.hist===2);
  const prox=new Date(Date.now()+3*864e5).toISOString().slice(0,10);
  await p.evaluate(p=>{const f=__ev('st').mant.f;Object.assign(f,{categoria:'Cambio de aceite',monto:'150,50',km:'101200',proxFecha:p,proxKm:'106200',nota:'Taller El Pino'})},prox);
  await p.tap('#f_mant button[type=submit]');await p.waitForTimeout(300);
  r=await p.evaluate(()=>{const st=__ev('st'),R=window.__R.c1[0];return{R:R,U:window.__U.slice(-1)[0],hist:document.querySelectorAll('.mrow').length,mes:document.querySelector('.mkpi .kpi b').textContent}});
  T('guarda el mantenimiento con monto, km y próximo ('+JSON.stringify([r.R.monto,r.R.km,r.R.proxKm])+')',r.R.tipo==='mantenimiento'&&r.R.monto===150.5&&r.R.km===101200&&r.R.proxKm===106200&&r.R.porNombre==='Coord');
  T('actualiza el kilometraje del camión y su próximo mantenimiento',r.U&&r.U[1].kmActual===101200&&r.U[1].mantProx&&r.U[1].mantProx.cat==='Cambio de aceite');
  T('el historial y el total del mes se actualizan ('+r.mes+')',r.hist===3&&/170/.test(r.mes));
  await p.tap('[data-manttipo="gasto"]');T('«Gasto» cambia las categorías (combustible, peaje…)',await p.evaluate(()=>[...document.querySelectorAll('#mt_cat option')].some(o=>o.textContent==='Combustible')&&!document.getElementById('mt_pf')));
  await p.evaluate(()=>{__ev('st').mant.f.monto=''});await p.tap('#f_mant button[type=submit]');await p.waitForTimeout(100);
  T('un gasto sin monto no se guarda y avisa',await p.evaluate(()=>/monto/.test(__ev('st').err)));
  r=await p.evaluate(()=>{const st=__ev('st');st.modal=null;st.view='camiones';__ev('render')(true);return{chip:(document.querySelector('.mchip')||{}).textContent||'',mal:!!document.querySelector('.mchip.mal'),venc:__ev('docsVencen')().some(x=>/mantenimiento/.test(x.doc))}});
  T('la lista de camiones avisa el próximo mantenimiento (en 3 días, en rojo) ('+r.chip+')',/Cambio de aceite/.test(r.chip)&&/en 3 d/.test(r.chip)&&r.mal);
  T('el mantenimiento próximo entra en la barra de vencimientos',r.venc);
  T('montos: «150,50», «150.50» y «1.500» se leen bien',await p.evaluate(()=>{const f=__ev('mantNum');return f('150,50')===150.5&&f('150.50')===150.5&&f('1.500')===1500&&f('1.500,25')===1500.25}));
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
