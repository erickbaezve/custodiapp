// 1.9.51: pantalla de navegación del custodio y chofer: botón «Navegar al destino» en cada servicio activo, mapa a pantalla completa
// con la ruta, indicación del próximo giro, distancia, hora de llegada, avance con el GPS, recálculo al desviarse, pasos, voz,
// llegada, Google Maps / Waze y salir. Leaflet se sirve desde node_modules si está; si no, se prueba sin el mapa.
// Uso: P=<proyecto> node pruebas/v1951_navegar_ui.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
let LF=null;try{LF=path.dirname(require.resolve('leaflet/dist/leaflet.js'))}catch(e){}
const PNG=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mN8/5+hHgAHggJ/PchI7wAAAABJRU5ErkJggg==','base64');
const A=[10.4806,-66.9036],D=[10.1621,-68.0077];
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8061,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{for(const [w,h] of [[390,844],[1280,800]]){
  const ctx=await b.newContext({viewport:{width:w,height:h},geolocation:{latitude:A[0],longitude:A[1],accuracy:10},permissions:['geolocation']});const p=await ctx.newPage();p.on('pageerror',e=>errs.push(e.message));
  await p.route('https://cdnjs.cloudflare.com/**',r=>{const u=r.request().url();if(LF&&/leaflet\.min\.js$/.test(u))return r.fulfill({contentType:'application/javascript',body:fs.readFileSync(LF+'/leaflet.js')});if(LF&&/leaflet\.min\.css$/.test(u))return r.fulfill({contentType:'text/css',body:fs.readFileSync(LF+'/leaflet.css')});return r.abort()});
  await p.route(/tile|arcgis|cartocdn|opentopomap/,r=>r.fulfill({contentType:'image/png',body:PNG}));
  await p.goto('http://127.0.0.1:8061/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  await p.evaluate(([A,D])=>{window.__llam=[];window.__voz=[];window.__falla=null;
    const pts=[];for(let i=0;i<=50;i++)pts.push([A[0]+(D[0]-A[0])*i/50,A[1]+(D[1]-A[1])*i/50]);
    window.claude=Object.assign(window.claude||{},{llamar:(a,d)=>{window.__llam.push([a,d]);if(a!=='nav_ruta')return Promise.resolve({});if(window.__falla)return Promise.reject(new Error(window.__falla));
      return Promise.resolve({dist:120000,dur:5400,puntos:pts,fuente:'osrm',pasos:[{tipo:'depart',mod:'',calle:'Avenida Libertador',dist:40000,dur:1800,en:pts[0]},{tipo:'turn',mod:'right',calle:'Calle 5',ref:'',dist:30000,dur:1300,en:pts[20]},{tipo:'roundabout',mod:'right',salida:2,calle:'Autopista Regional',dist:50000,dur:2300,en:pts[35]},{tipo:'arrive',mod:'left',calle:'',dist:0,dur:0,en:pts[50]}]})}});
    try{speechSynthesis.speak=u=>window.__voz.push(u.text)}catch(e){}
    const st=__ev('st');st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u9';st.perfil={rol:'escolta',invitado:'h',escoltaId:'e1',documento:'111',nombre:'Custodio Uno'};st.myInv={rol:'escolta'};st.srvOk=true;st.modal=null;st.permOk=true;
    st.servicios=[{id:'s1',numero:'NAV-1',estado:'ruta',cliente:'Aceites del Valle',origen:'Caracas',destino:'Valencia',destCoords:D.join(','),placa:'AB1',escolta:{escId:'e1',nombre:'Custodio Uno'},inicioRuta:new Date().toISOString(),actualizado:new Date().toISOString()},
      {id:'s2',numero:'NAV-2',estado:'ruta',inicioRuta:new Date().toISOString(),cliente:'Otra',origen:'Caracas',destino:'Pueblo Inexistente Zeta',placa:'AB2',escolta:{escId:'e1',nombre:'Custodio Uno'}}];
    st.view='esc';__ev('render')(true)},[A,D]);
  const bt=await p.evaluate(()=>[...document.querySelectorAll('[data-enav]')].map(e=>e.dataset.enav+':'+e.textContent.trim()));
  T(w+'px: cada servicio activo del custodio tiene «Navegar al destino» ('+bt.length+')',bt.length===2&&bt.every(x=>/Navegar al destino/.test(x)));
  // destino sin coordenadas
  await p.evaluate(()=>document.querySelector('[data-enav="s2"]').click());await p.waitForTimeout(150);
  const sinD=await p.evaluate(()=>({ov:!!document.getElementById('navx'),t:[...document.querySelectorAll('.toast,#toasts *')].map(e=>e.textContent).join(' ')}));
  T(w+'px: destino sin ubicación en el mapa: no abre y lo explica',!sinD.ov&&/no tiene ubicación en el mapa/.test(sinD.t));
  await p.evaluate(()=>document.querySelector('[data-enav="s1"]').click());
  await p.waitForFunction(()=>/Gire a la derecha/.test((document.getElementById('navI')||{}).textContent||''),null,{timeout:15000}).catch(()=>{});
  const r1=await p.evaluate(()=>({i:document.getElementById('navI').textContent,c:document.getElementById('navC').textContent,d:document.getElementById('navD').textContent,fal:document.getElementById('navFal').textContent,eta:document.getElementById('navEta').textContent,tie:document.getElementById('navTie').textContent,
    llam:window.__llam.filter(x=>x[0]==='nav_ruta'),mapa:!!document.querySelector('#navMap.leaflet-container'),linea:document.querySelectorAll('#navMap .leaflet-overlay-pane path').length,yo:!!document.querySelector('.navyo'),
    g:document.getElementById('navG').href,wz:document.getElementById('navW').href,on:document.body.classList.contains('navon'),desb:document.documentElement.scrollWidth>innerWidth+1,
    alto:document.getElementById('navx').getBoundingClientRect().height,top:document.getElementById('navTop').getBoundingClientRect().height,bot:document.querySelector('.navbot').getBoundingClientRect()}));
  T(w+'px: pide la ruta desde la posición del GPS hasta el destino del servicio',r1.llam.length===1&&r1.llam[0][1].servicioId==='s1'&&Math.abs(r1.llam[0][1].desde[0]-10.4806)<1e-4&&r1.llam[0][1].hasta[1]===-68.0077);
  T(w+'px: arriba el próximo giro con su calle y distancia ('+r1.i+' · '+r1.c+' · '+r1.d+')',r1.i==='Gire a la derecha'&&r1.c==='Calle 5'&&/km/.test(r1.d));
  T(w+'px: abajo hora de llegada, distancia y tiempo que faltan ('+r1.eta+' · '+r1.fal+' · '+r1.tie+')',/\d/.test(r1.eta)&&/km/.test(r1.fal)&&/h|min/.test(r1.tie));
  if(LF)T(w+'px: mapa con la ruta dibujada y la flecha de su posición',r1.mapa&&r1.linea>=2&&r1.yo);
  T(w+'px: botones a Google Maps y Waze con el destino',/destination=10\.1621,-68\.0077/.test(r1.g)&&/ll=10\.1621%2C-68\.0077&navigate=yes/.test(r1.wz));
  T(w+'px: pantalla completa sin desborde',r1.on&&!r1.desb&&r1.alto>=h-2&&r1.bot.bottom<=h+1);
  if(w===390)await p.screenshot({path:(process.env.CAP||'/tmp')+'/nav-390.png'});else await p.screenshot({path:(process.env.CAP||'/tmp')+'/nav-1280.png'});
  // avanza por la ruta: pasa el giro y aparece la rotonda
  const pt=i=>[A[0]+(D[0]-A[0])*i/50,A[1]+(D[1]-A[1])*i/50];
  await ctx.setGeolocation({latitude:pt(28)[0],longitude:pt(28)[1],accuracy:10});
  await p.waitForFunction(()=>/rotonda/.test(document.getElementById('navI').textContent),null,{timeout:10000}).catch(()=>{});
  const r2=await p.evaluate(()=>({i:document.getElementById('navI').textContent,fal:document.getElementById('navFal').textContent,n:window.__llam.filter(x=>x[0]==='nav_ruta').length}));
  T(w+'px: al avanzar cambia al siguiente paso ('+r2.i+') sin recalcular',r2.i==='En la rotonda, tome la salida 2'&&r2.n===1);
  // pasos
  await p.click('#navPas');const ps=await p.evaluate(()=>({n:document.querySelectorAll('#navPasos li').length,ahora:(document.querySelector('#navPasos li.ahora')||{}).textContent||'',hechos:document.querySelectorAll('#navPasos li.hecho').length,vis:!document.getElementById('navPasos').hidden}));
  T(w+'px: «Pasos» muestra todas las indicaciones y marca la actual ('+ps.n+')',ps.vis&&ps.n===4&&/rotonda/.test(ps.ahora)&&ps.hechos===2);
  const pb=await p.evaluate(()=>{const b=document.querySelector('.navbot').getBoundingClientRect(),l=document.getElementById('navPasos').getBoundingClientRect();return l.bottom<=b.top+1||l.right<=b.left+1});
  T(w+'px: la lista de pasos no tapa la barra de abajo',pb);
  await p.click('#navPasC');T(w+'px: «Volver al mapa» cierra la lista',await p.evaluate(()=>document.getElementById('navPasos').hidden));
  // voz
  await p.click('#navVz');const vz=await p.evaluate(()=>({pr:document.getElementById('navVz').getAttribute('aria-pressed'),ls:localStorage.getItem('rcc_navvoz'),v:window.__voz.slice()}));
  T(w+'px: «Voz» se activa, se recuerda y dice la indicación ('+vz.v.join(' | ')+')',vz.pr==='true'&&vz.ls==='1'&&vz.v.some(x=>/rotonda/.test(x)));
  // se desvía: recalcula
  await p.evaluate(()=>{__ev('NAV').ultCalc=0});
  for(const k of [1,2,3]){await ctx.setGeolocation({latitude:pt(28)[0]+0.02+k*0.001,longitude:pt(28)[1],accuracy:10});await p.waitForTimeout(400)}
  await p.waitForFunction(()=>window.__llam.filter(x=>x[0]==='nav_ruta').length>=2,null,{timeout:8000}).catch(()=>{});
  const r3=await p.evaluate(()=>window.__llam.filter(x=>x[0]==='nav_ruta'));
  T(w+'px: si se sale de la ruta, la recalcula desde donde está ('+r3.length+' cálculos)',r3.length>=2&&r3[r3.length-1][1].desde[0]>10.15);
  // llega
  await ctx.setGeolocation({latitude:D[0],longitude:D[1],accuracy:10});
  await p.waitForFunction(()=>/Ha llegado al destino/.test((document.getElementById('navMsg')||{}).textContent||''),null,{timeout:8000}).catch(()=>{});
  const r4=await p.evaluate(()=>({m:document.getElementById('navMsg').textContent,v:window.__voz.slice(-1)[0]}));
  T(w+'px: al llegar avisa y recuerda registrar la entrega',/Ha llegado al destino\. Recuerde registrar la entrega\./.test(r4.m)&&/Ha llegado/.test(r4.v||''));
  // salir
  await p.evaluate(()=>{window.__lg=[];['pointerdown','mousedown','mouseup','click'].forEach(ev=>document.addEventListener(ev,e=>window.__lg.push(ev+':'+(e.target.id||e.target.className)+':'+!!__ev('NAV')),true));const o=__ev('navAbrir');window.__ab=0;});
  await p.click('#navSalir');await p.waitForTimeout(150);const r5=await p.evaluate(()=>{const N=__ev('NAV');return{ov:!!document.getElementById('navx'),on:document.body.classList.contains('navon'),nav:N?{sid:N.sid}:null}});
T(w+'px: «Salir» cierra la navegación y deja la app como estaba',!r5.ov&&!r5.on&&r5.nav===null);
  // 1.9.56: «‹ Volver» arriba, el botón atrás del teléfono y Google Maps/Waze fuera de la app
  await p.evaluate(()=>document.querySelector('[data-enav="s1"]').click());await p.waitForSelector('#navAtras');await p.click('#navAtras');
  T(w+'px: «‹ Volver» arriba cierra la navegación y vuelve al servicio',await p.evaluate(()=>!document.getElementById('navx')&&!!document.querySelector('[data-enav="s1"]')));
  await p.evaluate(()=>document.querySelector('[data-enav="s1"]').click());await p.waitForSelector('#navx');await p.goBack();await p.waitForTimeout(300);
  T(w+'px: el botón «atrás» del teléfono vuelve al servicio sin salir de la app',await p.evaluate(()=>!document.getElementById('navx')&&location.port==='8061'&&!!document.querySelector('[data-enav="s1"]')));
  await p.evaluate(()=>{window.__abre=[];window.open=function(u,t){window.__abre.push([u,t])};document.querySelector('[data-enav="s1"]').click()});await p.waitForSelector('#navG');await p.click('#navG');await p.waitForTimeout(200);
  const ab=await p.evaluate(()=>({a:window.__abre,ov:!!document.getElementById('navx')}));
  T(w+'px: en computador «Google Maps» abre en otra pestaña y la navegación sigue abierta',ab.a.length===1&&/google\.com\/maps\/dir/.test(ab.a[0][0])&&ab.a[0][1]==='_blank'&&ab.ov);
  await p.evaluate(()=>__ev('navCerrar')());
  // la ruta no se puede calcular: lo explica y deja la línea recta y los atajos
  await p.evaluate(()=>{window.__falla='No se encontró un camino por carretera hasta el destino.';document.querySelector('[data-enav="s1"]').click()});
  await p.waitForFunction(()=>/No se encontró/.test((document.getElementById('navMsg')||{}).textContent||''),null,{timeout:10000}).catch(()=>{});
  const r6=await p.evaluate(()=>({m:document.getElementById('navMsg').textContent,i:document.getElementById('navI').textContent,d:document.getElementById('navD').textContent,g:!!document.getElementById('navG')}));
  T(w+'px: sin ruta: lo explica, muestra la distancia en línea recta y deja Google Maps y Waze ('+r6.d+')',/No se encontró/.test(r6.m)&&r6.i==='Sin ruta calculada'&&/en línea recta/.test(r6.d)&&r6.g);
  await p.evaluate(()=>{window.__falla=null;__ev('navCerrar')()});
  await ctx.close()}
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
