// 1.9.53: geocercas (zona de riesgo y zona prohibida con radio; alerta en Monitoreo), escáner de guía/precinto (con la cámara o a mano)
// con verificación del precinto y aviso a la sala si no coincide, y reproducción del recorrido. Uso: P=<proyecto> node pruebas/v1953_funciones.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end('<!doctype html>'+fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
let LF=null;try{LF=path.dirname(require.resolve('leaflet/dist/leaflet.js'))}catch(e){}
const PNG=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mN8/5+hHgAHggJ/PchI7wAAAABJRU5ErkJggg==','base64');
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8058,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{const p=await b.newPage({viewport:{width:390,height:844}});p.on('pageerror',e=>errs.push(e.message));
  await p.route('https://cdnjs.cloudflare.com/**',r=>{const u=r.request().url();if(LF&&/leaflet\.min\.js$/.test(u))return r.fulfill({contentType:'application/javascript',body:fs.readFileSync(LF+'/leaflet.js')});if(LF&&/leaflet\.min\.css$/.test(u))return r.fulfill({contentType:'text/css',body:fs.readFileSync(LF+'/leaflet.css')});return r.abort()});
  await p.route(/tile|arcgis|cartocdn|nominatim|osrm/,r=>r.fulfill({contentType:'image/png',body:PNG}));
  await p.goto('http://127.0.0.1:8058/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  const prep=()=>{const st=__ev('st'),G=window.__G={};window.__toast=[];const t0=__ev('toast');
    const mk=pth=>({set:d=>{G[pth]=d;return Promise.resolve()},update:d=>Promise.resolve(),get:()=>Promise.resolve({exists:false,data:()=>({})})});
    st.db={doc:mk,collection:c=>({doc:()=>mk(c+'/'+Math.random().toString(36).slice(2)),get:()=>Promise.resolve({docs:[]})})};
    st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u1';st.perfil={rol:'admin',nombre:'Coord'};st.isOwner=true;st.canEdit=true;st.srvOk=true;st.config={marca:{nombre:'E',pais:'Venezuela'}};
    st.catalog={puntos:[{id:'z1',nombre:'Tramo inseguro Tazón',tipo:'riesgo',coords:'10.40,-66.90',radio:3000},{id:'z2',nombre:'Hombro Guacara',tipo:'prohibida',coords:'10.23,-67.88',radio:800}]};
    const ah=new Date().toISOString();
    st.servicios=[{id:'a',numero:'GZ-1',estado:'ruta',placa:'AA1',origen:'Caracas',destino:'Valencia',inicioRuta:ah,actualizado:ah,gpsVivo:{coords:'10.405,-66.905',t:ah},precintos:['P-100']},
     {id:'b',numero:'GZ-2',estado:'detenido',placa:'BB2',origen:'Caracas',destino:'Valencia',inicioRuta:ah,actualizado:ah,gpsVivo:{coords:'10.231,-67.881',t:ah}},
     {id:'c',numero:'GZ-3',estado:'ruta',placa:'CC3',origen:'Caracas',destino:'Valencia',inicioRuta:ah,actualizado:ah,gpsVivo:{coords:'10.232,-67.879',t:ah}},
     {id:'d',numero:'GZ-4',estado:'ruta',placa:'DD4',origen:'Caracas',destino:'Valencia',inicioRuta:ah,actualizado:ah,gpsVivo:{coords:'9.0,-64.0',t:ah}}];};
  await p.evaluate(prep);
  // geocercas
  const g=await p.evaluate(()=>__ev('geoAlertas')().map(a=>a.s.numero+':'+a.t));
  T('geocercas: alerta al entrar en zona de riesgo y al detenerse en zona prohibida ('+g.join(', ')+')',g.length===2&&g.includes('GZ-1:Dentro de zona de riesgo')&&g.includes('GZ-2:Detenido en zona prohibida'));
  T('geocercas: en movimiento por la zona prohibida o fuera de las zonas, sin alerta',!g.some(x=>/GZ-3|GZ-4/.test(x)));
  await p.evaluate(()=>{const st=__ev('st');st.view='mapa';__ev('render')(true)});
  T('Monitoreo en vivo muestra el aviso de geocercas',await p.evaluate(()=>{const e=document.querySelector('.geoal');return!!e&&/Geocercas · 2/.test(e.textContent)&&/Tramo inseguro Tazón/.test(e.textContent)}));
  const f=await p.evaluate(()=>{const st=__ev('st');st.d.punto={tipo:'riesgo',nombre:'X'};st.modal='punto';__ev('render')(true);const r=!!document.getElementById('pt_r');st.d.punto={tipo:'peaje'};__ev('render')(true);const r2=!!document.getElementById('pt_r');st.modal=null;__ev('render')(true);return[r,r2]});
  T('el punto de tipo geocerca pide el radio (y un peaje no)',f[0]&&!f[1]);
  T('los tipos de punto incluyen zona de riesgo y zona prohibida',await p.evaluate(()=>__ev('TIPOS_PUNTO').map(t=>t[0]).join(',').includes('riesgo,prohibida')));
  // escáner en el buscador (sin lector de códigos: a mano)
  await p.evaluate(()=>{const st=__ev('st');st.view='dashboard';st.modal='gs';__ev('render')(true)});
  const hay=await p.evaluate(()=>!!document.getElementById('gsScan'));T('el buscador tiene «Escanear»',hay);
  if(hay){await p.click('#gsScan');await p.waitForSelector('#escx');await p.fill('#escIn','GZ-2');await p.press('#escIn','Enter');await p.waitForTimeout(200);
   T('lo escaneado (o escrito) queda en la búsqueda',await p.evaluate(()=>!document.getElementById('escx')&&__ev('st').gsQ==='GZ-2'))}
  // verificar precinto (custodio)
  await p.evaluate(()=>{const st=__ev('st');st.modal=null;st.perfil={rol:'escolta',invitado:'h',escoltaId:'e1',documento:'1',nombre:'Cust'};st.myInv={rol:'escolta'};st.isOwner=false;st.servicios[0].escolta={escId:'e1',nombre:'Cust'};st.view='esc';__ev('render')(true)});
  const vb=await p.evaluate(()=>!!document.querySelector('[data-escprec="a"]'));T('el custodio tiene «Verificar precinto (cámara)» en su servicio',vb);
  if(vb){await p.evaluate(()=>document.querySelector('[data-escprec="a"]').click());await p.waitForSelector('#escx');await p.fill('#escIn','p 100');await p.click('#escOk');await p.waitForTimeout(300);
   const t1=await p.evaluate(()=>[...document.querySelectorAll('.toast,#toasts *')].map(e=>e.textContent).join(' '));T('precinto que coincide: lo confirma (ignora espacios y mayúsculas)',/coincide con el registrado/.test(t1)&&!/NO coincide/.test(t1));
   await p.evaluate(()=>document.querySelector('[data-escprec="a"]').click());await p.waitForSelector('#escx');await p.fill('#escIn','P-999');await p.click('#escOk');await p.waitForTimeout(500);
   const r=await p.evaluate(()=>({t:[...document.querySelectorAll('.toast,#toasts *')].map(e=>e.textContent).join(' '),G:Object.entries(window.__G).filter(([k])=>/propuestas\/u1\/items/.test(k)).map(([k,v])=>v)}));
   T('precinto distinto: avisa y manda una novedad a la sala para aprobar',/NO coincide/.test(r.t)&&r.G.length===1&&r.G[0].novedadTipo==='Precinto no coincide'&&/P-999/.test(r.G[0].novedad)&&r.G[0].rev==='pendiente')}
  // reproducción del recorrido
  await p.evaluate(()=>{const st=__ev('st');st.perfil={rol:'admin'};st.isOwner=true;st.myInv=null;const s=st.servicios[0];s.inicioRuta='2026-11-23T08:00:00Z';
    st.selRep=[{t:'2026-11-23T09:00:00Z',coords:'10.30,-67.00',ubicacion:'Peaje Tazón',novedad:'Sin novedad'},{t:'2026-11-23T08:30:00Z',coords:'10.45,-66.95',ubicacion:'Salida Caracas'},{t:'2026-11-23T10:00:00Z',coords:'10.20,-67.50',ubicacion:'Guacara',novedad:'Tráfico'}];
    st.selId='a';st.view='detalle';__ev('render')(true)});
  const rb=await p.evaluate(()=>!!document.querySelector('[data-repro="a"]'));T('el detalle del servicio tiene «Reproducir recorrido»',rb);
  if(rb){await p.evaluate(()=>document.querySelector('[data-repro="a"]').click());await p.waitForSelector('#repx');
   const r0=await p.evaluate(()=>({pts:/5 puntos|4 puntos/.test(document.querySelector('.reph').textContent),u:document.getElementById('repU').textContent}));
   T('ordena los puntos por hora y empieza en la salida ('+r0.u+')',r0.pts&&/Caracas/.test(r0.u));
   await p.selectOption('#repVel','8');await p.click('#repPlay');await p.waitForTimeout(1500);
   const r1=await p.evaluate(()=>+document.getElementById('repBar').value);T('al reproducir avanza ('+r1+'/1000)',r1>100);
   await p.evaluate(()=>{const b=document.getElementById('repBar');b.value=1000;b.dispatchEvent(new Event('input',{bubbles:true}))});
   const r2=await p.evaluate(()=>document.getElementById('repU').textContent+' · '+document.getElementById('repN').textContent);T('la barra lleva al final: última posición ('+r2+')',/Guacara|Posición GPS/.test(r2));
   if(LF)T('mapa con el recorrido y el camión',await p.evaluate(()=>!!document.querySelector('#repMap.leaflet-container .repmk')));
   await p.click('#repX');T('«Cerrar» quita la reproducción',await p.evaluate(()=>!document.getElementById('repx')&&!window.__repro));
   await p.evaluate(()=>{__ev('st').selRep=[];__ev('st').servicios[0].gpsVivo=null;document.querySelector('[data-repro="a"]').click()});
   T('sin ubicaciones suficientes lo explica',await p.evaluate(()=>!document.getElementById('repx')))}
  // escanear en la búsqueda del visitante (solo ve sus servicios)
  await p.evaluate(()=>{const st=__ev('st');st.perfil={rol:'visitante',nombre:'V'};st.isOwner=false;st.roMode=true;st.view='buscar';st.q='';st.modal=null;__ev('render')(true)});
  const vq=await p.evaluate(()=>!!document.getElementById('qScan'));T('visitante: la búsqueda tiene «Escanear»',vq);
  if(vq){await p.evaluate(()=>document.getElementById('qScan').click());await p.waitForSelector('#escx');await p.fill('#escIn','GZ-2');await p.click('#escOk');await p.waitForTimeout(200);
   T('visitante: lo escaneado queda en su búsqueda',await p.evaluate(()=>__ev('st').q==='GZ-2'&&document.getElementById('q').value==='GZ-2'))}
  T('sin desborde',await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
