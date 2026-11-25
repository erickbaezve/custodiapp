// 1.9.72: reportes en la app.
// - El botón «Editar» de un reporte abre la edición (chocaba con «Editar ruta», mismo data-redit, y no hacía nada).
// - Quitar una foto del reporte no abre «eliminar servicio» (mismo data-fdel).
// - El enlace «Mapa» solo aparece si el reporte tiene una ubicación adjunta (coordenadas); sin ella ya no busca el texto en el mapa.
// - En el reporte del coordinador u operador la ubicación GPS del servicio NO se adjunta sola: se toca «Ubicación del GPS».
// Uso: P=<proyecto> node pruebas/v1972_reporte_ui.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{s.writeHead(q.url==='/'?200:404,{'Content-Type':'text/html; charset=utf-8'});s.end(q.url==='/'?'<!doctype html>'+fuente:'')});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8072,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{const p=await b.newPage({viewport:{width:1280,height:1000}});p.on('pageerror',e=>errs.push(e.message));await p.route(/cdnjs|tile/,r=>r.abort());await p.goto('http://127.0.0.1:8072/');await p.waitForFunction(()=>typeof window.__ev==='function');
  await p.evaluate(()=>{const st=__ev('st'),ahora=new Date();st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u1';st.perfil={rol:'admin',nombre:'Coord'};st.isOwner=true;st.srvOk=true;st.config={marca:{nombre:'E'}};
    st.servicios=[{id:'s1',numero:'G-1',estado:'ruta',inicioRuta:new Date(ahora-36e5).toISOString(),cliente:'C',origen:'A',destino:'B',placa:'P1',escolta:{escId:'e1',nombre:'Y'},gpsVivo:{coords:'10.5,-66.9',t:ahora.toISOString(),fuente:'gps',quien:'Custodio Y'}}];
    st.selId='s1';st.selRep=[{_id:'r1',t:new Date(ahora-6e5).toISOString(),ubicacion:'La Parada',coords:'',estado:'ruta',novedadTipo:'Sin novedad',porId:'u1',porNombre:'Coord'},
      {_id:'r2',t:new Date(ahora-3e5).toISOString(),ubicacion:'Villa Antigua',coords:'10.1, -66.2',estado:'ruta',novedadTipo:'Sin novedad',porId:'u1',porNombre:'Coord'}];
    st.view='detalle';__ev('render')(true)});
  const m=await p.evaluate(()=>{const li=[...document.querySelectorAll('li')].filter(x=>/La Parada|Villa Antigua/.test(x.textContent));
    const de=t=>li.find(x=>x.textContent.includes(t));const a=x=>x?[...x.querySelectorAll('a')].filter(y=>/Mapa/.test(y.textContent)).map(y=>y.href):[];
    return{sin:a(de('La Parada')),con:a(de('Villa Antigua')),botones:[...document.querySelectorAll('[data-redit]')].map(x=>x.dataset.redit)}});
  T('reporte SIN ubicación adjunta: no aparece el enlace «Mapa» (antes buscaba «La Parada» en el mapa)',m.sin.length===0);
  T('reporte CON coordenadas: el enlace «Mapa» va a esas coordenadas ('+m.con[0]+')',m.con.length===1&&/10\.1.*-66\.2/.test(decodeURIComponent(m.con[0])));
  T('cada reporte editable tiene su botón «Editar»',m.botones.includes('r1')&&m.botones.includes('r2'));
  await p.click('[data-redit="r1"]');
  const e=await p.evaluate(()=>{const st=__ev('st');return{ed:st.editRep,ub:st.d.er&&st.d.er.ubicacion}});
  T('al tocar «Editar» se abre la edición de ese reporte (antes no hacía nada)',e.ed==='r1'&&e.ub==='La Parada');
  const ru=await p.evaluate(()=>{const st=__ev('st');st.editRep=null;st.config=Object.assign({},st.config,{rutas:[{origen:'Cali',destino:'Bogotá'}]});try{__ev('vRutas')()}catch(x){}const b=((window.RSEC||{}).rut||{}).b||'';return{ruta:/data-rutaedit="0"/.test(b),choque:/data-redit=/.test(b)}});
  T('«Editar ruta» usa su propio atributo (data-rutaedit) y ya no choca con el de los reportes',ru.ruta&&!ru.choque);
  // formulario de reporte del coordinador: la ubicación del GPS no se adjunta sola
  const f=await p.evaluate(()=>{const st=__ev('st');st.view='detalle';st.d.ubi={sid:'s1'};st.modal=null;st.showUbi=true;__ev('render')(true);return{co:st.d.ubi.coords||'',btn:!!document.getElementById('gpsBtn')}});
  T('reporte del coordinador: la ubicación GPS NO se adjunta sola al abrir el formulario',f.co==='');
  if(f.btn){await p.click('#gpsBtn');await p.waitForTimeout(200);}
  const g=await p.evaluate(()=>__ev('st').d.ubi.coords||'');
  T('al tocar «Ubicación del GPS» sí se adjunta la del custodio o chofer ('+g+')',f.btn&&/10\.5.*-66\.9/.test(g));
  // quitar una foto del reporte no abre «eliminar servicio»
  const q=await p.evaluate(()=>{const st=__ev('st');st.confirmDel=false;st.d.ubi.fotos=[{prev:'data:image/gif;base64,R0lGODlhAQABAAAAACw=',b:null},{prev:'data:image/gif;base64,R0lGODlhAQABAAAAACw=',b:null}];__ev('render')(true);return document.querySelectorAll('[data-fotodel]').length});
  if(q)await p.click('[data-fotodel="0"]');
  const q2=await p.evaluate(()=>{const st=__ev('st');return{fotos:(st.d.ubi.fotos||[]).length,borrar:!!st.confirmDel}});
  T('quitar una foto del reporte la quita y no abre «eliminar servicio»',q>0&&q2.fotos===1&&!q2.borrar);
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
