// 1.9.65 (basada en 1.9.51): mapa que gira con el rumbo, rutas alternas y aviso de vía desde la navegación.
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
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8069,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{for(const [w,h] of [[390,844]]){
  const ctx=await b.newContext({viewport:{width:w,height:h},geolocation:{latitude:A[0],longitude:A[1],accuracy:10},permissions:['geolocation']});const p=await ctx.newPage();p.on('pageerror',e=>errs.push(e.message));
  await p.route('https://cdnjs.cloudflare.com/**',r=>{const u=r.request().url();if(LF&&/leaflet\.min\.js$/.test(u))return r.fulfill({contentType:'application/javascript',body:fs.readFileSync(LF+'/leaflet.js')});if(LF&&/leaflet\.min\.css$/.test(u))return r.fulfill({contentType:'text/css',body:fs.readFileSync(LF+'/leaflet.css')});return r.abort()});
  await p.route(/tile|arcgis|cartocdn|opentopomap/,r=>r.fulfill({contentType:'image/png',body:PNG}));
  await p.goto('http://127.0.0.1:8069/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  await p.evaluate(([A,D])=>{window.__llam=[];window.__voz=[];window.__falla=null;
    const pts=[];for(let i=0;i<=50;i++)pts.push([A[0]+(D[0]-A[0])*i/50,A[1]+(D[1]-A[1])*i/50]);
    window.claude=Object.assign(window.claude||{},{llamar:(a,d)=>{window.__llam.push([a,d]);if(a!=='nav_ruta')return Promise.resolve({});if(d&&d.alternativas){const alt=[];for(let i=0;i<=30;i++)alt.push([A[0]+(D[0]-A[0])*i/30+0.05*Math.sin(i/30*Math.PI),A[1]+(D[1]-A[1])*i/30]);return Promise.resolve({dist:120000,dur:5400,puntos:pts,pasos:[{tipo:'depart',mod:'',calle:'X',dist:1,dur:1,en:pts[0]},{tipo:'arrive',mod:'',calle:'',dist:0,dur:0,en:pts[50]}],alternas:[{dist:131000,dur:6100,puntos:alt,pasos:[{tipo:'depart',mod:'',calle:'Y',dist:1,dur:1,en:alt[0]},{tipo:'arrive',mod:'',calle:'',dist:0,dur:0,en:alt[30]}]}]})}if(window.__falla)return Promise.reject(new Error(window.__falla));
      return Promise.resolve({dist:120000,dur:5400,puntos:pts,fuente:'osrm',pasos:[{tipo:'depart',mod:'',calle:'Avenida Libertador',dist:40000,dur:1800,en:pts[0]},{tipo:'turn',mod:'right',calle:'Calle 5',ref:'',dist:30000,dur:1300,en:pts[20]},{tipo:'roundabout',mod:'right',salida:2,calle:'Autopista Regional',dist:50000,dur:2300,en:pts[35]},{tipo:'arrive',mod:'left',calle:'',dist:0,dur:0,en:pts[50]}]})}});
    try{speechSynthesis.speak=u=>window.__voz.push(u.text)}catch(e){}
    const st=__ev('st');st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u9';st.perfil={rol:'escolta',invitado:'h',escoltaId:'e1',documento:'111',nombre:'Custodio Uno'};st.myInv={rol:'escolta'};st.srvOk=true;st.modal=null;st.permOk=true;
    st.servicios=[{id:'s1',numero:'NAV-1',estado:'ruta',cliente:'Aceites del Valle',origen:'Caracas',destino:'Valencia',destCoords:D.join(','),placa:'AB1',escolta:{escId:'e1',nombre:'Custodio Uno'},inicioRuta:new Date().toISOString(),actualizado:new Date().toISOString()},
      {id:'s2',numero:'NAV-2',estado:'ruta',inicioRuta:new Date().toISOString(),cliente:'Otra',origen:'Caracas',destino:'Pueblo Inexistente Zeta',placa:'AB2',escolta:{escId:'e1',nombre:'Custodio Uno'}}];
    st.view='esc';__ev('render')(true)},[A,D]);
  await p.evaluate(()=>document.querySelector('[data-enav="s1"]').click());await p.waitForTimeout(1500);
  let r=await p.evaluate(()=>{const mi=document.getElementById('navMap'),rb=document.getElementById('navRot');return{rot:mi.classList.contains('rot'),btn:rb&&rb.textContent,ancho:mi.getBoundingClientRect().width>innerWidth}});
  T('el mapa gira con el rumbo por defecto («🧭 Rumbo»), con el mapa más grande que la pantalla para que no queden esquinas vacías',r.rot&&/Rumbo/.test(r.btn)&&r.ancho);
  r=await p.evaluate(()=>{const N=__ev('NAV');N.rumbo=90;N.seguir=true;__ev('navGirar')();return getComputedStyle(document.getElementById('navMap')).getPropertyValue('--navrot').trim()});
  T('yendo hacia el este (rumbo 90°) el mapa gira -90° para que adelante quede arriba ('+r+')',r==='-90deg');
  T('los botones de abajo (Rumbo, Rutas, Vía, Pasos, Voz, Google Maps, Waze, Salir) caben en la pantalla',await p.evaluate(()=>[...document.querySelectorAll('.navbtns .btn')].every(x=>{const b=x.getBoundingClientRect();return b.right<=innerWidth+1&&b.left>=-1&&b.bottom<=innerHeight+1})));
  if(process.env.SHOT)await p.screenshot({path:process.env.SHOT});
  await p.click('#navRot');r=await p.evaluate(()=>({rot:document.getElementById('navMap').classList.contains('rot'),g:getComputedStyle(document.getElementById('navMap')).getPropertyValue('--navrot').trim(),ls:localStorage.getItem('rcc_navrot')}));
  T('«🧭 Norte» deja el mapa fijo con el norte arriba y lo recuerda',!r.rot&&r.g==='0deg'&&r.ls==='0');
  await p.click('#navRot');
  await p.click('#navAlt');await p.waitForTimeout(400);
  r=await p.evaluate(()=>({ops:[...document.querySelectorAll('[data-navusar]')].map(x=>x.textContent.trim()),lineas:(__ev('NAV').lAlt||[]).length,pide:window.__llam.some(x=>x[0]==='nav_ruta'&&x[1].alternativas)}));
  T('«Rutas» pide las alternas y las muestra en el mapa y en una lista ('+r.ops.join(' | ')+')',r.pide&&r.ops.length===2&&/Más rápida/.test(r.ops[0])&&/Alterna 1/.test(r.ops[1])&&r.lineas===1);
  await p.click('[data-navusar="1"]');await p.waitForTimeout(200);
  r=await p.evaluate(()=>{const N=__ev('NAV');return{dist:N.ruta.dist,pts:N.ruta.puntos.length,ops:document.getElementById('navOps').hidden,lineas:(N.lAlt||[]).length}});
  T('elegir la alterna la usa para navegar y cierra la lista',r.dist===131000&&r.pts===31&&r.ops&&r.lineas===0);
  await p.click('#navVia');await p.waitForTimeout(150);
  T('«⚠ Vía» ofrece avisar vía cerrada, congestión o protesta',await p.evaluate(()=>document.querySelectorAll('[data-navvia]').length===3));
  await p.evaluate(()=>{window.pedirGPS=function(){};__ev('pedirGPS=function(){}')});await p.click('[data-navvia="Vía cerrada o derrumbe"]');await p.waitForTimeout(300);
  r=await p.evaluate(()=>{const st=__ev('st');return{nav:!!__ev('NAV'),ubi:st.d.ubi&&st.d.ubi.novedadTipo,sid:st.d.ubi&&st.d.ubi.sid,show:st.showUbi}});
  T('al elegir «Vía cerrada» se cierra la navegación y se abre el reporte con esa novedad para ese servicio',!r.nav&&r.ubi==='Vía cerrada o derrumbe'&&r.sid==='s1'&&r.show);
  await ctx.close()}
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
