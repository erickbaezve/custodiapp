// 1.9.92 (pedidos del dueño): (1) paradas del servicio en el mapa: ruta trazada, tocar el mapa agrega una parada, se mueven arrastrando,
// se quitan con ×, quedan en el orden del recorrido y con su ubicación. (2) Fotos de soporte: la miniatura aparece en el acto y, si el
// navegador no puede reducir la foto, se usa la original (antes se descartaba sin avisar). (3) Destinatarios del servicio: fila compacta
// con solo el nombre y sus canales, ✎ abre una ventana con todos los datos y × lo quita. Uso: node pruebas/v1992_paradas_mapa.js [carpeta_capturas]
const fs=require('fs'),http=require('http'),path=require('path'),os=require('os');
const P=path.resolve(__dirname,'..'),CAP=process.argv[2]||'';
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/app/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end('<!doctype html>'+fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={'));return}
  const f=path.join(P,'servidor',u.replace(/^\/app\//,'/'));if(f.startsWith(P+'/servidor')&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200,{'Content-Type':f.endsWith('.css')?'text/css':f.endsWith('.js')?'application/javascript':f.endsWith('.png')?'image/png':'application/octet-stream'});s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(0,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 const tmp=fs.mkdtempSync(path.join(os.tmpdir(),'v1992-'));
 try{const p=await b.newPage({viewport:{width:412,height:900},deviceScaleFactor:1});p.on('pageerror',e=>errs.push(e.message));await p.route(/cdnjs|tile|openstreetmap|osrm|google|unpkg|nominatim|locationiq/,r=>r.abort());
  await p.goto('http://127.0.0.1:'+srv.address().port+'/app/');await p.waitForFunction(()=>typeof window.__ev==='function');
  await p.evaluate(()=>{const st=__ev('st');st.config={marca:{nombre:'E'}};st.catalog=Object.assign({},st.catalog||{},{puntos:[{nombre:'Peaje Guardado',coords:'7.5,-72.3'}]});st.assets={upload:()=>Promise.resolve({id:'x'})};st.role='admin';st.uid='u1';
    const r=__ev('newSrv')();r.origen='O';r.destino='D';r.origenCoords='7.80,-72.50';r.destExacto=true;r.destCoords='7.20,-72.10';r.paradasTxt='Peaje Guardado';
    r.correos=[{correo:'sala@ejemplo.com',nombre:'Sala de control',telegram:'',tel:'',activo:true,mail:true},{correo:'visit@ejemplo.com',nombre:'Visitante',telegram:'@vis',tel:'573000000000',activo:true}];
    st.d.srv=r;st.modal='srv';__ev('render')(true)});
  // (1) paradas en el mapa
  T('el editor de paradas tiene «Elegir en el mapa»',await p.$('#parMapa')!==null);
  await p.evaluate(()=>__ev('pmAbrir')());await p.waitForFunction(()=>{const st=__ev('st');return !!(st._pmm&&document.querySelector('.pmov'))},null,{timeout:8000});
  await p.evaluate(()=>{const m=document.querySelector('.mbg');if(m)m.scrollTop=600});const a=await p.evaluate(()=>({fuera:!document.querySelector('.pmov').closest('.mbg'),rect:(r=>[r.top,r.height])(document.querySelector('.pmov').getBoundingClientRect()),ov:getComputedStyle(document.querySelector('.pmov')).position,mk:document.querySelectorAll('.pmk').length,P:__ev('st').pm.P.map(x=>x.ll)}));
  T('1.9.93: el mapa cubre toda la pantalla aunque el formulario esté desplazado (fuera de la ventana con desenfoque) '+JSON.stringify(a.rect),a.fuera&&a.rect[0]===0&&a.rect[1]===900);
  T('se abre a pantalla completa con origen, destino y la parada guardada en el mapa ('+a.mk+' puntos)',a.ov==='fixed'&&a.mk===3&&a.P[0]&&a.P[0][0]===7.5);
  await p.evaluate(()=>{const m=__ev('st')._pmm;m.fire('click',{latlng:window.L.latLng(7.75,-72.45)});m.fire('click',{latlng:window.L.latLng(7.3,-72.2)})});
  const b2=await p.evaluate(()=>({n:__ev('st').pm.P.length,ll:__ev('st').pm.P.map(x=>x.ll[0]),filas:document.querySelectorAll('[data-pmrow]').length,mk:document.querySelectorAll('.pmk').length,linea:document.querySelectorAll('.leaflet-overlay-pane path').length}));
  T('tocar el mapa agrega paradas, ordenadas según el recorrido ('+JSON.stringify(b2.ll)+')',b2.n===3&&b2.filas===3&&b2.ll[0]===7.75&&b2.ll[1]===7.5&&b2.ll[2]===7.3);
  T('la ruta se dibuja pasando por las paradas ('+b2.linea+' línea)',b2.linea>=1&&b2.mk===5);
  if(CAP)await p.screenshot({path:path.join(CAP,'v1992_paradas_mapa.png')});
  await p.fill('[data-pmn="0"]','Estación La Ceiba');await p.fill('[data-pmm="0"]','20');
  await p.click('[data-pmdel="2"]');
  T('× quita la parada',await p.evaluate(()=>__ev('st').pm.P.length)===2);
  await p.click('#pmGuardar');
  const g=await p.evaluate(()=>{const r=__ev('st').d.srv;return{L:r.parL,txt:r.paradasTxt,ov:!!document.querySelector('.pmov')}});
  T('al guardar quedan en el formulario con nombre, minutos y ubicación ('+g.txt.replace(/\n/g,' | ')+')',!g.ov&&g.L.length===2&&g.L[0].n==='Estación La Ceiba'&&g.L[0].min==='20'&&g.L[0].ub==='7.750000, -72.450000'&&g.L[1].n==='Peaje Guardado');
  // (2) fotos de soporte
  const roto=path.join(tmp,'roto.jpg');fs.writeFileSync(roto,Buffer.concat([Buffer.from([0xFF,0xD8,0xFF,0xE0]),Buffer.alloc(2000,7)]));
  await p.setInputFiles('#s_fotos',roto);
  const f1=await p.evaluate(()=>({n:(__ev('st').d.srv.fotosNew||[]).length,img:document.querySelectorAll('.thumbs img').length}));
  T('la miniatura aparece en el acto (antes de terminar de procesar)',f1.n===1&&f1.img===1);
  await p.waitForFunction(()=>!__ev('st').fotoBusy);
  const f2=await p.evaluate(()=>({n:(__ev('st').d.srv.fotosNew||[]).length,img:document.querySelectorAll('.thumbs img').length}));
  T('una foto que el navegador no puede reducir no se pierde: queda la original (el servidor la comprime)',f2.n===1&&f2.img===1);
  const txt=path.join(tmp,'nota.heic');fs.writeFileSync(txt,'no es una imagen');
  await p.setInputFiles('#s_fotos',txt);await p.waitForFunction(()=>!__ev('st').fotoBusy);
  T('un archivo que no se puede leer se avisa y no queda una miniatura rota',await p.evaluate(()=>(__ev('st').d.srv.fotosNew||[]).length)===1&&/No se pudo leer 1 foto/.test(await p.evaluate(()=>document.body.innerText)));
  // (3) destinatarios
  const d1=await p.evaluate(()=>{const L=[...document.querySelectorAll('.dst')];return{n:L.length,txt:L.map(x=>x.innerText).join(' | '),ed:document.querySelectorAll('[data-ced]').length}});
  T('cada destinatario es una fila con solo el nombre y sus canales (sin correo ni teléfono a la vista)',d1.n===2&&/Sala de control/.test(d1.txt)&&!/@ejemplo\.com|573000/.test(d1.txt)&&d1.ed===2);
  await p.locator('.fsa-h',{hasText:'Destinatarios del servicio'}).first().click();await p.waitForSelector('[data-ced="1"]',{state:'visible'});
  if(CAP)await p.screenshot({path:path.join(CAP,'v1992_destinatarios.png'),fullPage:false});
  await p.click('[data-ced="1"]');
  const d2=await p.evaluate(()=>({fuera:!document.querySelector('.dlgov').closest('.mbg'),dlg:!!document.querySelector('.dlgov'),c:document.getElementById('ce_c').value,t:document.getElementById('ce_t').value,w:document.getElementById('ce_w').value}));
  T('✎ abre una ventana con todos los datos del destinatario (encima del formulario)',d2.fuera&&d2.dlg&&d2.c==='visit@ejemplo.com'&&d2.t==='@vis'&&d2.w==='573000000000');
  if(CAP)await p.screenshot({path:path.join(CAP,'v1992_destinatario.png')});
  await p.fill('#ce_n','Gerente de operaciones');await p.fill('#ce_c','mal');await p.click('#ceGuardar');
  T('un correo mal escrito no se guarda',await p.evaluate(()=>!!document.querySelector('.dlgov')&&/Revise el correo/.test(document.querySelector('.dlgov').innerText)));
  await p.fill('#ce_c','gerente@ejemplo.com');await p.click('#ceGuardar');
  const d3=await p.evaluate(()=>({dlg:!!document.querySelector('.dlgov'),c:__ev('st').d.srv.correos[1]}));
  T('Guardar cambia el destinatario solo en este servicio',!d3.dlg&&d3.c.nombre==='Gerente de operaciones'&&d3.c.correo==='gerente@ejemplo.com');
  await p.click('[data-ced="0"]');await p.click('#ceQuitar');
  T('«Quitar del servicio» lo saca de la lista',await p.evaluate(()=>__ev('st').d.srv.correos.length)===1);
  await p.click('[data-crm="0"]');T('× en la fila también lo quita',await p.evaluate(()=>__ev('st').d.srv.correos.length)===0);
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close();fs.rmSync(tmp,{recursive:true,force:true})}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
