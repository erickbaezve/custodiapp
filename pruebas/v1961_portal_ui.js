// 1.9.61: portal del cliente en la app: el visitante pide un servicio, lo ve en «Mis solicitudes», descarga cumplidos de entregados;
// la sala ve «Solicitudes de clientes», crea el servicio (formulario lleno) y la solicitud queda aceptada, o la rechaza con motivo.
// Uso: P=<proyecto> node pruebas/v1961_portal_ui.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{s.writeHead(q.url==='/'?200:404,{'Content-Type':'text/html; charset=utf-8'});s.end(q.url==='/'?'<!doctype html>'+fuente:'')});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8065,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{const p=await b.newPage({viewport:{width:390,height:1000}});p.on('pageerror',e=>errs.push(e.message));await p.route(/cdnjs|tile/,r=>r.abort());await p.goto('http://127.0.0.1:8065/');await p.waitForFunction(()=>typeof window.__ev==='function');
  await p.evaluate(()=>{const st=__ev('st');window.claude=window.claude||{};window.claude.standalone=true;st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='vis1';st.perfil={rol:'visitante',nombre:'Ana Cliente',empresas:['Aceites del Valle'],consentimiento:{t:new Date().toISOString()}};st.srvOk=true;st.config={marca:{nombre:'E'}};
    window.__W=[];st.db={collection:function(c){return{doc:function(id){return{set:function(d){window.__W.push(['set',c+'/'+(id||'nuevo'),d]);return Promise.resolve()}}}}},doc:function(pth){return{update:function(u){window.__W.push(['upd',pth,u]);return Promise.resolve()}}}};
    st.servicios=[{id:'e1',numero:'G-9',estado:'entregado',cliente:'Aceites del Valle',origen:'Caracas',destino:'Valencia',placa:'AA1',entregadoEn:new Date().toISOString()},{id:'r1',numero:'G-8',estado:'ruta',cliente:'Aceites del Valle',origen:'A',destino:'B',placa:'BB2'}];
    st.solic=[{id:'s0',uid:'vis1',estado:'rechazada',motivo:'Sin disponibilidad ese día',origen:'Caracas',destino:'Maracay',cliente:'Aceites del Valle',t:new Date().toISOString()}];st.view='buscar';__ev('render')(true)});
  T('el cliente ve los accesos del portal en su pantalla',await p.evaluate(()=>document.querySelectorAll('.pbar [data-ptab]').length===3));
  await p.click('[data-ptab="pedir"]');await p.fill('#so_origen','Caracas');await p.fill('#so_destino','Valencia');await p.fill('#so_carga','Aceite');await p.fill('#so_camiones','2');await p.click('#f_sol button[type=submit]');await p.waitForTimeout(200);
  let r=await p.evaluate(()=>{const w=window.__W.filter(x=>x[0]==='set')[0];return{w:w&&w[2],tab:__ev('st').portalTab}});
  T('«Enviar solicitud» la guarda pendiente, con su usuario y empresa ('+JSON.stringify(r.w&&[r.w.estado,r.w.uid,r.w.cliente,r.w.camiones])+')',r.w&&r.w.estado==='pendiente'&&r.w.uid==='vis1'&&r.w.cliente==='Aceites del Valle'&&r.w.camiones===2&&r.tab==='mis');
  T('«Mis solicitudes» muestra el estado y el motivo si se rechazó',await p.evaluate(()=>/Rechazada/.test(document.body.textContent)&&/Sin disponibilidad ese día/.test(document.body.textContent)));
  await p.click('[data-ptab="ent"]');T('1.9.64: en el celular (390 px) el portal no se sale de la pantalla',await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1&&[...document.querySelectorAll('.ptabs button,.solc .btn')].every(x=>x.getBoundingClientRect().right<=innerWidth+1)));
  T('«Entregados y cumplidos» lista sus entregados con «Descargar cumplido»',await p.evaluate(()=>!!document.querySelector('[data-cumplido="e1"]')&&!document.querySelector('[data-cumplido="r1"]')));
  T('la búsqueda del cliente sigue mostrando solo los servicios en ruta',await p.evaluate(()=>{const st=__ev('st');st.q='G-9';st.view='buscar';__ev('render')(true);return /Sin servicios en ruta/.test(document.body.textContent)}));
  // sala
  r=await p.evaluate(()=>{const st=__ev('st');window.claude.standalone=false;st.uid='op1';st.perfil={rol:'admin',nombre:'Coord'};st.isOwner=true;st.canEdit=true;st.solic=[{id:'s1',uid:'vis1',nombre:'Ana Cliente',estado:'pendiente',origen:'Caracas',destino:'Valencia',cliente:'Aceites del Valle',carga:'Aceite',fecha:'2026-12-01T08:00',notas:'Rampa 3',contacto:'Ana 0414',t:new Date().toISOString()}];
    st.view='solicitudes';__ev('render')(true);const ok1=!!document.querySelector('[data-solok="s1"]');document.querySelector('[data-solok="s1"]').click();const d=st.d.srv;return{ok1:ok1,d:d&&[d.cliente,d.origen,d.destino,d.carga,d.salidaProg,d._sol],obs:d&&d.observaciones,modal:st.modal}});
  T('la sala ve la solicitud y «Crear servicio» abre el formulario ya lleno',r.ok1&&r.modal==='srv'&&JSON.stringify(r.d)===JSON.stringify(['Aceites del Valle','Caracas','Valencia','Aceite','2026-12-01T08:00','s1'])&&/Rampa 3/.test(r.obs));
  r=await p.evaluate(()=>{window.prompt=()=>'No hay camión disponible';window.__W=[];const st=__ev('st');st.modal=null;st.solic[0].estado='pendiente';st.view='solicitudes';__ev('render')(true);document.querySelector('[data-solno="s1"]').click();return window.__W[0]});
  T('«Rechazar» guarda el motivo para el cliente',r&&r[1]==='solicitudes/s1'&&r[2].estado==='rechazada'&&r[2].motivo==='No hay camión disponible');
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
