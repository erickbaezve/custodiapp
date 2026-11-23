// 1.9.54: diseño unificado (enlace público, correo, informe/cumplido), mapa con los puntos exactos, «en el punto de salida
// esperando la carga» (custodio/chofer y sala) y «asumir el monitoreo». Uso: P=<proyecto> node pruebas/v1954_diseno.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const SV=P+'/servidor',srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end('<!doctype html>'+fuente);return}
  const f=path.join(SV,path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(SV)&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200,{'Content-Type':/\.css$/.test(f)?'text/css':/\.js$/.test(f)?'application/javascript':'text/html; charset=utf-8'});s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8051,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{
  // 1) enlace público
  for(const w of [390,1280]){const p=await b.newPage({viewport:{width:w,height:900},locale:'es-ES'});p.on('pageerror',e=>errs.push(e.message));
   await p.route('**/api/index.php?r=seguimiento*',r=>r.fulfill({contentType:'application/json',body:JSON.stringify({empresa:'Segtrans',numero:'ADV-261123-001',cliente:'Cliente X',origen:'Villa Del Rosario (Norte de Santander)',destino:'San Antonio del Tachira (Tachira)',estado:'ruta',inicio:new Date().toISOString(),actualizado:new Date().toISOString(),reportes:[],precintos:['P1'],color:'#8cc63f',tz:'America/Caracas'})}));
   await p.route(/cdnjs|tile/,r=>r.abort());await p.goto('http://127.0.0.1:8051/seguimiento.html?t=x');await p.waitForSelector('.trk2');
   const r=await p.evaluate(()=>{const c=[...document.querySelectorAll('.trk2 u')].map(e=>e.getBoundingClientRect()),t=[...document.querySelectorAll('.trk2 span')].map(e=>e.getBoundingClientRect()),g=document.querySelector('.gbl').getBoundingClientRect(),cd=document.querySelector('.card').getBoundingClientRect();
     return{sep:c.every((x,i)=>x.bottom<=t[i].top+1),cur:getComputedStyle(document.querySelector('.trk2 li.cur u')).boxShadow,bar:document.querySelectorAll('.gbl svg rect').length,der:g.right>cd.right-40&&g.left>cd.left+cd.width/2,abr:document.querySelector('.rt2').textContent,h:getComputedStyle(document.getElementById('h')).backgroundColor,desb:document.documentElement.scrollWidth>innerWidth+1}});
   T(w+'px enlace público: pasos con el círculo arriba del texto (no montados)',r.sep&&(r.cur==='none'||!r.cur));
   T(w+'px enlace público: guía con código de barras'+(w>700?' a la derecha':''),r.bar>20&&(w<700||r.der));
   T(w+'px enlace público: ruta con las mismas siglas de la app ('+r.abr.replace(/\s+/g,' ').trim()+')',/VRO/.test(r.abr)&&/SAT/.test(r.abr));
   T(w+'px enlace público: cabecera blanca, sin desborde',r.h==='rgb(255, 255, 255)'&&!r.desb);await p.close()}
  // 2) app: correo, documentos, botones
  const p=await b.newPage({viewport:{width:1280,height:900}});p.on('pageerror',e=>errs.push(e.message));await p.route(/cdnjs|tile|nominatim|osrm/,r=>r.abort());
  await p.goto('http://127.0.0.1:8051/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  const m=await p.evaluate(()=>{const st=__ev('st');st.config={marca:{nombre:'Segtrans',color:'#8cc63f'}};const h=__ev('cabEmailHtml')(st.config.marca,'#8cc63f','#16202b','#fff','#fff','ADV-1',3);return{celdas:(h.match(/<td width=/g)||[]).length,der:/class="egc"[^>]*text-align:right/.test(h),caja:/background:#ffffff;border-radius:6px;padding:4px/.test(h),svg:/<svg/.test(h)}});
  T('correo: guía con código de barras hecho con tabla (sin SVG), a la derecha en computador',m.celdas>30&&m.der&&!m.svg);
  T('correo: el logo ya no va en un recuadro blanco',!m.caja);
  const d=await p.evaluate(()=>{const st=__ev('st'),s={id:'s1',numero:'ADV-1',estado:'ruta',cliente:'C',origen:'Caracas',destino:'Valencia',inicioRuta:new Date().toISOString()};const x=document.createElement('div');x.innerHTML=__ev('informeHtml')(s,[]);document.body.appendChild(x);
    const h=x.querySelector('.ihead'),cur=x.querySelector('.itrack .tk.cur i');const o={bg:getComputedStyle(h).backgroundColor,sh:cur?getComputedStyle(cur).boxShadow:'none',rot:!!x.querySelector('.ihead .irot svg')};x.remove();return o});
  T('informe/cumplido: cabecera blanca con la guía como rótulo con código de barras',d.bg==='rgb(255, 255, 255)'&&d.rot);
  T('informe: el paso actual sin el halo que salía cortado en el PDF',d.sh==='none');
  // mapa con los puntos exactos
  const mp=await p.evaluate(()=>{const s={origen:'Caracas',destino:'Valencia',origenCoords:'10.47,-66.91',destCoords:'10.19,-67.97',destExacto:true},s2={origen:'Caracas',destino:'Valencia'};return{o:__ev('srvO')(s),d:__ev('srvD')(s),c:__ev('srvD')(s2),cv:__ev('cityCoord')('Valencia')}});
  T('«Ver en el mapa»: la línea va entre los puntos exactos (y entre ciudades si no hay)',mp.o[0]===10.47&&mp.d[1]===-67.97&&mp.c[0]===mp.cv[0]);
  // custodio: «ya estoy en el punto de salida»
  const e=await p.evaluate(()=>{const st=__ev('st');st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u9';st.perfil={rol:'escolta',invitado:'h',escoltaId:'e1',documento:'1',nombre:'Cust'};st.myInv={rol:'escolta'};st.srvOk=true;st.modal=null;
    st.servicios=[{id:'p1',numero:'PR-1',estado:'programado',cliente:'C',origen:'Caracas',destino:'Valencia',escolta:{escId:'e1'},operador:{uid:'o1',nombre:'Oper Dos',tel:'0414'}},{id:'r1',numero:'RU-1',estado:'ruta',inicioRuta:new Date().toISOString(),cliente:'C',origen:'Caracas',destino:'Valencia',escolta:{escId:'e1'}}];st.view='esc';st.eacc={p1:true,r1:true};__ev('render')(true);
    const b1=document.querySelector('[data-eespera="p1"]'),b2=document.querySelector('[data-eespera="r1"]'),mon=(document.querySelector('[data-eacc="p1"] .dopm')||{}).textContent||'';window.pedirGPS=function(){};if(b1)b1.click();return{b1:!!b1,b2:!!b2,mon:mon,ubi:st.d.ubi}});
  T('custodio: «Ya estoy en el punto de salida» solo en el servicio que no ha salido',e.b1&&!e.b2);
  T('custodio: abre el reporte «En el punto de salida, esperando la carga» (en cargue)',e.ubi&&e.ubi.novedadTipo==='En el punto de salida, esperando la carga'&&e.ubi.estado==='cargue');
  T('custodio: ve quién lo monitorea ('+e.mon.trim()+')',/Oper Dos/.test(e.mon));
  // sala: botones en el detalle
  const s=await p.evaluate(()=>{const st=__ev('st');st.perfil={rol:'admin',nombre:'Coord'};st.isOwner=true;st.myInv=null;st.uid='u1';st.showUbi=false;st.selRep=[];st.selId='p1';st.view='detalle';__ev('render')(true);
    const o={esp:!!document.querySelector('[data-respera="p1"]'),asu:!!document.querySelector('[data-asumir="p1"]'),mon:(document.querySelector('.dopm')||{}).textContent||''};st.selId='r1';__ev('render')(true);o.esp2=!!document.querySelector('[data-respera="r1"]');
    st.view='mapa';__ev('render')(true);o.todos=!!document.getElementById('asumirTodos');
    /* 1.9.55: el operador asume el monitoreo al marcar la entrada del turno (sin botón) */
    st.perfil={rol:'operador',nombre:'Oper Uno'};st.isOwner=false;st.uid='u7';st.aprob=st.aprob||{};st.aprob.u7=true;window.__api=[];__ev('llamarAPI=function(a,d){window.__api.push([a,d]);return Promise.resolve({servicios:(d.sids||[]).length,avisos:0})}');
    o.oper=__ev('isOper()')&&!__ev('isAdmin()');try{localStorage.removeItem(__ev('turnoKey()'))}catch(e){}__ev('autoMonitoreo')(true);o.sinTurno=window.__api.length;
    localStorage.setItem(__ev('turnoKey()'),new Date().toISOString());st._autoMon={};__ev('autoMonitoreo')(true);o.alEntrar=JSON.stringify(window.__api);window.__api=[];
    st.servicios.forEach(function(x){if(x.id==='r1')x.operador={uid:'u8',nombre:'Otro'}});st._autoMon={};__ev('autoMonitoreo')(false);o.sinOp=JSON.stringify(window.__api);st.servicios.push({id:'r9',numero:'N9',estado:'ruta',inicioRuta:new Date().toISOString(),origen:'A',destino:'B'});__ev('autoMonitoreo')(false);o.nuevo=JSON.stringify(window.__api);localStorage.removeItem(__ev('turnoKey()'));return o});
  T('sala: en el detalle «En el punto de salida» (solo antes de salir) y se ve quién monitorea; ya no hay botón «Asumir el monitoreo»',s.esp&&!s.esp2&&!s.asu&&/Oper Dos/.test(s.mon));
  T('sala: Monitoreo en vivo sin botón de asumir',!s.todos);
  T('operador fuera de turno: no asume nada ('+s.sinTurno+')',s.oper&&s.sinTurno===0);
  T('operador marca la entrada del turno: asume los servicios en curso, no los que no han salido ('+s.alEntrar+')',/cambio_operador/.test(s.alEntrar)&&/r1/.test(s.alEntrar)&&!/p1/.test(s.alEntrar));
  T('en turno: el que ya tiene operador no se le quita; el que arranca sin operador lo asume solo ('+s.sinOp+' / '+s.nuevo+')',s.sinOp==='[]'&&/r9/.test(s.nuevo)&&!/r1/.test(s.nuevo));
  T('el evento «En el punto de salida, esperando la carga» (en cargue) está en la lista de eventos',fuente.includes('["En el punto de salida, esperando la carga","cargue"]'));
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
