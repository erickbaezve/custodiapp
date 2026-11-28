// 1.9.51: punto exacto de salida y de entrega en el servicio (nuevo y editar): buscar la dirección (elegir entre resultados),
// marcar en el mapa (con dirección automática), «Mi ubicación», quitar, guardar, verlo en el detalle y en la app del custodio,
// y que la navegación lleve a ese punto («Navegar a la salida» antes de salir). Uso: P=<proyecto> node pruebas/v1951_puntos_ui.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end('<!doctype html>'+fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
let LF=null;try{LF=path.dirname(require.resolve('leaflet/dist/leaflet.js'))}catch(e){}
const PNG=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mN8/5+hHgAHggJ/PchI7wAAAABJRU5ErkJggg==','base64');
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8060,'127.0.0.1',r));const b=await chromium.launch();const errs=[],busq=[];
 try{const ctx=await b.newContext({viewport:{width:390,height:844},geolocation:{latitude:10.4701,longitude:-66.9102,accuracy:8},permissions:['geolocation']});const p=await ctx.newPage();p.on('pageerror',e=>errs.push(e.message));
  await p.route('https://cdnjs.cloudflare.com/**',r=>{const u=r.request().url();if(LF&&/leaflet\.min\.js$/.test(u))return r.fulfill({contentType:'application/javascript',body:fs.readFileSync(LF+'/leaflet.js')});if(LF&&/leaflet\.min\.css$/.test(u))return r.fulfill({contentType:'text/css',body:fs.readFileSync(LF+'/leaflet.css')});return r.abort()});
  await p.route(/tile|arcgis|cartocdn|opentopomap/,r=>r.fulfill({contentType:'image/png',body:PNG}));
  await p.route('https://nominatim.openstreetmap.org/**',r=>{const u=new URL(r.request().url());busq.push(u.pathname+'?'+u.searchParams.toString());
    if(u.pathname==='/reverse')return r.fulfill({contentType:'application/json',body:JSON.stringify({display_name:'Galpón 4, Zona Industrial La Yaguara, Caracas, Venezuela'})});
    if(/nada/.test(u.searchParams.get('q')))return r.fulfill({contentType:'application/json',body:'[]'});
    return r.fulfill({contentType:'application/json',body:JSON.stringify([{display_name:'Centro Comercial Sambil Valencia, Valencia, Carabobo, Venezuela',lat:'10.2105',lon:'-68.0101'},{display_name:'Almacén Polar, Zona Industrial Castillito, Valencia, Carabobo, Venezuela',lat:'10.1985',lon:'-67.9712'}])})});
  await p.goto('http://127.0.0.1:8060/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  await p.evaluate(()=>{window.__guard=[];window.__llam=[];window.claude=Object.assign(window.claude||{},{llamar:(a,d)=>{window.__llam.push([a,d]);return a==='nav_ruta'?Promise.resolve({dist:1000,dur:120,puntos:[d.desde,d.hasta],pasos:[{tipo:'depart',mod:'',calle:'',dist:1000,dur:120,en:d.desde},{tipo:'arrive',mod:'',calle:'',dist:0,dur:0,en:d.hasta}]}):Promise.resolve({})}});
    const st=__ev('st'),doc=pth=>({update:b=>{window.__guard.push([pth,b]);return Promise.resolve()},set:b=>{window.__guard.push([pth,b]);return Promise.resolve()},get:()=>Promise.resolve({exists:false,data:()=>({})})});
    st.db={doc:doc,collection:c=>({doc:()=>Object.assign(doc(c+'/nuevo'),{id:'nuevo'}),where:()=>({get:()=>Promise.resolve({docs:[]})}),get:()=>Promise.resolve({docs:[]})})};
    st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u1';st.perfil={rol:'admin',nombre:'Coord'};st.isOwner=true;st.canEdit=true;st.srvOk=true;st.config={marca:{nombre:'Empresa',pais:'Venezuela'}};
    st.servicios=[{id:'s1',numero:'PT-1',cliente:'Aceites del Valle',origen:'Caracas',destino:'Valencia',estado:'programado',placa:'AB123CD',marca:'Mack',conductor:{nombre:'Chofer Uno',cedula:'1',conId:'c1'},escolta:{nombre:'Custodio Uno',cedula:'2',escId:'e1'},precintos:['P1'],salidaProg:new Date(Date.now()+36e5).toISOString()}];
    __ev('editSrv')('s1')});
  await p.waitForTimeout(300);
  await p.evaluate(()=>{const f=document.querySelector('.fsa[data-fk="srv_Punto"]');if(f&&!f.classList.contains('open'))f.querySelector('.fsa-h').click()});await p.waitForTimeout(200);
  const f0=await p.evaluate(()=>({fs:!!document.querySelector('.ptfs'),c:[...document.querySelectorAll('.ptc')].map(e=>e.dataset.ptk).join(','),leg:(document.querySelector('.ptfs legend')||{}).textContent}));
  T('el formulario del servicio tiene «Punto exacto de salida y de entrega»',f0.fs&&f0.c==='origen,destino');
  // buscar la dirección de entrega
  await p.fill('#s_destinoDir','Almacén Polar Castillito');await p.press('#s_destinoDir','Enter');
  await p.waitForSelector('.ptc[data-ptk="destino"] .ptop',{timeout:8000}).catch(()=>{});
  const f1=await p.evaluate(()=>({ops:[...document.querySelectorAll('.ptc[data-ptk="destino"] .ptop')].map(e=>e.textContent),guard:window.__guard.length}));
  T('Enter en la dirección busca (no guarda el servicio) y muestra los lugares para elegir ('+f1.ops.length+')',f1.ops.length===2&&f1.guard===0);
  T('la búsqueda incluye la ciudad del destino y el país',busq.some(q=>/Almac%C3%A9n\+Polar\+Castillito%2C\+Valencia%2C\+Venezuela|Almacén Polar Castillito, Valencia, Venezuela/.test(decodeURIComponent(q.replace(/\+/g,' ')))||/Valencia/.test(decodeURIComponent(q))));
  await p.click('.ptc[data-ptk="destino"] .ptop >> nth=1');
  const f2=await p.evaluate(()=>({pt:__ev('st').d.srv.destinoPt,dir:__ev('st').d.srv.destinoDir,ok:(document.querySelector('.ptc[data-ptk="destino"] .ptok')||{}).textContent||''}));
  T('al elegir, queda el punto exacto y se mantiene lo que escribió ('+f2.pt+')',f2.pt==='10.198500,-67.971200'&&f2.dir==='Almacén Polar Castillito'&&/Punto marcado/.test(f2.ok));
  await p.fill('#s_destinoDir','nada de nada');await p.click('[data-ptbus="destino"]');await p.waitForTimeout(400);
  T('si no la encuentra, lo dice y sugiere el mapa',await p.evaluate(()=>/márquela en el mapa/.test((document.querySelector('.ptc[data-ptk="destino"] .ptmal')||{}).textContent||'')));
  await p.fill('#s_destinoDir','Almacén Polar Castillito');
  T('al volver a escribir, el aviso de «no se encontró» desaparece',await p.evaluate(()=>!document.querySelector('.ptc[data-ptk="destino"] .ptmal')));
  // salida: elegir en el mapa
  await p.click('[data-ptmapa="origen"]');
  const conMapa=!!LF;
  if(conMapa){await p.waitForSelector('#ptMm.leaflet-container',{timeout:8000});const bx=await p.$eval('#ptMm',e=>{const r=e.getBoundingClientRect();return{x:r.left+r.width/2+30,y:r.top+r.height/2+20}});await p.mouse.click(bx.x,bx.y);
    const m1=await p.evaluate(()=>({c:document.getElementById('ptMc').textContent,dis:document.getElementById('ptMok').disabled}));
    T('en el mapa: al tocar marca el punto y habilita «Usar este punto» ('+m1.c+')',/^-?\d+\.\d{6}, -?\d+\.\d{6}$/.test(m1.c)&&!m1.dis);
    await p.click('#ptMok');await p.waitForTimeout(400);
    const m2=await p.evaluate(()=>({pt:__ev('st').d.srv.origenPt,dir:__ev('st').d.srv.origenDir,ov:!!document.getElementById('ptmapx')}));
    T('«Usar este punto» guarda las coordenadas y escribe la dirección sola ('+m2.dir+')',!m2.ov&&/^-?\d+\.\d{6},-?\d+\.\d{6}$/.test(m2.pt)&&/Yaguara/.test(m2.dir))}
  else{await p.click('#ptMx')}
  // quitar y «Mi ubicación»
  await p.evaluate(()=>{__ev('st').d.srv.origenDir=''});await p.click('[data-ptquit="origen"]').catch(()=>{});
  T('«Quitar punto» borra el punto',await p.evaluate(()=>!__ev('st').d.srv.origenPt));
  await p.click('[data-ptyo="origen"]');await p.waitForFunction(()=>!!__ev('st').d.srv.origenPt,null,{timeout:8000}).catch(()=>{});
  const y=await p.evaluate(()=>({pt:__ev('st').d.srv.origenPt,dir:__ev('st').d.srv.origenDir}));
  T('«Mi ubicación» marca donde está el equipo y la dirección ('+y.pt+')',y.pt==='10.470100,-66.910200'&&/Yaguara/.test(y.dir));
  if(process.env.CAP){const el=await p.$('.fsa[data-fk="srv_Punto"]');if(el)await el.screenshot({path:process.env.CAP+'/puntos-390.png'})}
  // guardar
  await p.evaluate(()=>__ev('saveSrv')());await p.waitForTimeout(500);
  const g=await p.evaluate(()=>window.__guard.filter(x=>x[0]==='servicios/s1').map(x=>x[1]).pop()||null);
  T('al guardar quedan dirección y coordenadas de salida y de entrega',!!g&&g.origenDir&&g.origenCoords==='10.470100,-66.910200'&&g.destDir==='Almacén Polar Castillito'&&g.destCoords==='10.198500,-67.971200'&&g.destExacto===true);
  // sin punto exacto: el destino sigue siendo el centro de la ciudad
  await p.evaluate(()=>{__ev('editSrv')('s1');const st=__ev('st');st.d.srv.destinoPt='';__ev('saveSrv')()});await p.waitForTimeout(400);
  const g2=await p.evaluate(()=>window.__guard.filter(x=>x[0]==='servicios/s1').map(x=>x[1]).pop());
  T('sin punto exacto de entrega usa la ciudad (como antes)',g2.destExacto===false&&!!g2.destCoords&&g2.destCoords!=='10.198500,-67.971200');
  // editar carga lo guardado; detalle; app del custodio
  await p.evaluate(g=>{const st=__ev('st');Object.assign(st.servicios[0],g);__ev('editSrv')('s1')},g);
  const sm=await p.evaluate(()=>{const f=document.querySelector('.fsa[data-fk="srv_Punto"] .fsa-s');return f?f.textContent:''});
  T('la sección cerrada resume los puntos ('+sm.slice(0,80)+'…)',/Salida: .*Yaguara/.test(sm)&&/Entrega: Almacén Polar/.test(sm));
  const e=await p.evaluate(()=>{const r=__ev('st').d.srv;return r.origenPt+'|'+r.destinoPt+'|'+document.getElementById('s_destinoDir').value});
  T('al editar se cargan los puntos guardados',e==='10.470100,-66.910200|10.198500,-67.971200|Almacén Polar Castillito');
  await p.evaluate(()=>{const st=__ev('st');st.view='detalle';st.selId='s1';__ev('render')(true)});
  const d=await p.evaluate(()=>(document.querySelector('.dptos2')||{}).textContent||''); // 1.9.94: salida y entrega como ubicaciones (.dptos2)
  T('el detalle muestra la salida y la entrega exactas',/Salida/.test(d)&&/Yaguara/.test(d)&&/Entrega/.test(d)&&/Almacén Polar/.test(d));
  await p.evaluate(()=>{const st=__ev('st');st.perfil={rol:'escolta',invitado:'h',escoltaId:'e1',documento:'2'};st.myInv={rol:'escolta'};st.isOwner=false;st.view='esc';st.modal=null;__ev('render')(true)});
  const c=await p.evaluate(()=>[...document.querySelectorAll('[data-enav]')].map(e=>(e.dataset.enavp||'destino')+':'+e.textContent.trim()));
  T('custodio: antes de salir tiene «Navegar a la salida» y todavía no «Navegar al destino» (1.9.55) ('+c.join(' | ')+')',c.length===1&&/^salida:Navegar a la salida/.test(c[0]));
  await p.evaluate(()=>document.querySelector('[data-enavp="salida"]').click());await p.waitForTimeout(600);
  let L=await p.evaluate(()=>window.__llam.filter(x=>x[0]==='nav_ruta').pop());
  T('«Navegar a la salida» lleva al punto exacto de salida',!!L&&L[1].hasta[0]===10.4701&&L[1].hasta[1]===-66.9102);
  await p.evaluate(()=>{__ev('navCerrar')();const st=__ev('st');st.servicios[0].inicioRuta=new Date().toISOString();st.servicios[0].estado='ruta';__ev('render')(true)});await p.evaluate(()=>document.querySelector('[data-enav]:not([data-enavp])').click());await p.waitForTimeout(600);
  L=await p.evaluate(()=>window.__llam.filter(x=>x[0]==='nav_ruta').pop());
  T('«Navegar al destino» lleva al punto exacto de entrega, no al centro de la ciudad',!!L&&L[1].hasta[0]===10.1985&&L[1].hasta[1]===-67.9712);
  await p.evaluate(()=>__ev('navCerrar')());
  await p.evaluate(()=>{const st=__ev('st');st.servicios[0].inicioRuta=new Date().toISOString();st.servicios[0].estado='ruta';__ev('render')(true)});
  T('ya en ruta, solo queda «Navegar al destino»',await p.evaluate(()=>document.querySelectorAll('[data-enav]').length===1&&!document.querySelector('[data-enavp]')));
  T('sin desborde en el celular',await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
  await ctx.close();
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
