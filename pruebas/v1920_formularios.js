// 1.9.20: formularios ordenados para equivocarse menos. Reporte: un bloque «Reporte» abierto con ubicación, estado, evento y detalle;
// lo opcional cerrado. Entrega: primero quién recibe, luego firma y fotos. Nuevo servicio: orden de la salida real y destinatarios
// al final con resumen. Uso: P=<raíz del proyecto> node pruebas/v1920_formularios.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8075,'127.0.0.1',r));const b=await chromium.launch();
 try{const p=await b.newPage({viewport:{width:412,height:900}});const errs=[];p.on('pageerror',e=>errs.push(e.message));await p.goto('http://127.0.0.1:8075/');await p.waitForFunction(()=>typeof window.__ev==='function');
  const sec=()=>p.evaluate(()=>[...document.querySelectorAll('#f_ubi fieldset.fsa')].map(f=>({k:f.dataset.fk,abierto:f.classList.contains('open'),t:f.querySelector('.fsa-t').textContent,ids:[...f.querySelectorAll('[id]')].map(x=>x.id)})));
  const abrir=(modo)=>p.evaluate((modo)=>{const st=__ev('st');st.fsa={};const s={id:'s1',numero:'EJ-1',placa:'AA1',estado:'ruta',inicioRuta:new Date().toISOString(),cliente:'X',origen:'A',destino:'B',conductor:{nombre:'L'},correos:[]};st.servicios=[s];st.selId='s1';st.showUbi=true;
    st.d.ubi=modo==='entrega'?{sid:'s1',estado:'entregado',entrega:true,novedadTipo:'Llegada a destino'}:{sid:'s1'};__ev('render')()},modo);
  await abrir('normal');let S=await sec();
  T('reporte: bloques ('+S.map(x=>x.t).join(' / ')+')',S.length===4&&S[2].t==='Fotos (opcional)'&&S[3].t==='Cambio de precinto (solo si lo cambió)');
  T('1.9.22: el precinto va aparte de las fotos y explica que se deja en blanco si no cambió',S[3].ids.includes('u_prec')&&!S[2].ids.includes('u_prec')&&await p.evaluate(()=>/déjelo en blanco/.test(document.querySelector('[data-fk="rep_pr"]').textContent)));
  T('el primero, «Reporte», abierto, con ubicación, estado, GPS, evento y detalle juntos',S[0].t==='Reporte'&&S[0].abierto&&['u_ub','u_est','u_co','gpsBtn','u_tipo','u_nov'].every(i=>S[0].ids.includes(i)));
  T('lo opcional (más datos, fotos y precinto) queda cerrado',!S[1].abierto&&!S[2].abierto&&!S[3].abierto&&S[1].ids.includes('u_vel'));
  await abrir('entrega');S=await sec();
  T('entrega: primero «Quién recibe» y después «Firma y fotos» ('+S.map(x=>x.t).join(' / ')+')',S[0].t==='Quién recibe'&&S[0].ids.includes('u_rn')&&S[1].t==='Firma y fotos'&&S[1].ids.includes('firmaCv'));
  T('entrega: la ubicación y el evento quedan después, ya llenos',S[2].t==='Ubicación y evento'&&S[2].ids.includes('u_ub'));
  T('1.9.22: en la entrega no aparece el cambio de precinto',!S.some(x=>x.ids.includes('u_prec')));
  const L=await p.evaluate(()=>{const st=__ev('st');st.showUbi=false;st.d.srv={correos:[{correo:'a@x.com',activo:true},{correo:'b@x.com',telegram:'@b',activo:true}],precList:[]};st.modal='srv';__ev('render')();
   return [...document.querySelectorAll('fieldset.fsa')].map(f=>({t:f.querySelector('.fsa-t').textContent,s:f.querySelector('.fsa-s').textContent,abierto:f.classList.contains('open')}))});
  const orden=L.map(x=>x.t.split(' (')[0]);
  T('nuevo servicio: orden de la salida real ('+orden.join(' › ')+')',JSON.stringify(orden.slice(0,7))===JSON.stringify(['Servicio','Punto exacto de salida y de entrega','Carga y programación','Camión','Chofer','Custodio','Precintos']));
  const d=L[L.length-1];T('destinatarios al final, cerrados y con resumen («'+d.s+'»)',/^Destinatarios/.test(d.t)&&!d.abierto&&/2 destinatarios/.test(d.s));
  T('precintos marcados como pendiente si faltan',L.find(x=>x.t==='Precintos').s==='Pendiente');
  T('sin errores de JavaScript'+(errs[0]?' ('+errs[0]+')':''),errs.length===0);
 }finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})().catch(e=>{console.log('ERROR '+(e.stack||e));try{srv.close()}catch(x){}console.log(`\n${ok}/${n+1}`);process.exit(1)});
