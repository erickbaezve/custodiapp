// 1.9.74: en la app.
// - Menú «Diseño de correos y documentos»: Clásico/A/B/C para correo de novedad, de cumplido, PDF del reporte y PDF del cumplido; link público Clásico/A;
//   «Ver ejemplo» muestra el documento con datos de demostración (el PDF en tamaño carta).
// - PDF del cumplido: chofer y custodios con documento, vehículo y teléfono DESPUÉS de los datos del cliente y ANTES del mapa (con él cobran).
// - PDF del reporte: indicadores (inicio, avance, reportes, llegada estimada), mapa con km, tabla con «reportado por» y leyenda de colores.
// - Variantes B y C del PDF; el PDF de trazabilidad GPS con el formato nuevo (logo, guía con código de barras, indicadores, tablas y pie).
// Uso: P=<proyecto> node pruebas/v1974_documentos_ui.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{s.writeHead(q.url==='/'?200:404,{'Content-Type':'text/html; charset=utf-8'});s.end(q.url==='/'?'<!doctype html>'+fuente:'')});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(0,'127.0.0.1',r));const port=srv.address().port;const b=await chromium.launch();const errs=[];
 try{const p=await b.newPage({viewport:{width:1280,height:1000}});p.on('pageerror',e=>errs.push(e.message));await p.route(/cdnjs|tile|openstreetmap|osrm/,r=>r.abort());await p.goto('http://127.0.0.1:'+port+'/');await p.waitForFunction(()=>typeof window.__ev==='function');
  await p.evaluate(()=>{const st=__ev('st');st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u1';st.perfil={rol:'admin',nombre:'Coord'};st.isOwner=true;st.srvOk=true;
    st.config={marca:{nombre:'Empresa 74',razon:'Empresa 74 S.A.S.',rif:'900.744.744-4',tel:'+57 3007474747',colores:{accent:'#e3a33c',bar:'#16202b'},docs:{pdf:'A'}}};
    window.__set=[];st.db={doc:function(path){return{set:function(v){window.__set.push([path,JSON.parse(JSON.stringify(v))]);st.config=v;return Promise.resolve()},update:function(){return Promise.resolve()},get:function(){return Promise.resolve({exists:false,data:function(){return{}}})}}},collection:function(){return{get:function(){return Promise.resolve({docs:[]})}}}};
    st.view='documentos';__ev('render')(true)});
  const pan=await p.evaluate(()=>{const st=__ev('st'),cerr=document.querySelectorAll('[data-docsel]').length,acc=document.querySelectorAll('[data-docab]').length;const k=['nov','cum','pdfr','pdfc','pub'].map(x=>{st.docsAb=x;__ev('render')(true);return document.querySelectorAll('[data-docsel^="'+x+'|"]').length+(document.querySelector('[data-docver="'+x+'"]')?0:100)});st.docsAb='pdfr';__ev('render')(true);return{menu:/Diseño de correos y documentos/.test(document.body.innerHTML),k:k,cerr:cerr,acc:acc,ver:5,pr:document.querySelector('[data-docsel="pdfr|A"]').getAttribute('aria-pressed')}});
  T('1.9.77: 5 apartados en acordeón cerrado; al abrir cada uno, opciones (6·6·6·6·4: '+pan.k.join('·')+') y «Ver ejemplo»; el PDF viejo «A» se respeta',pan.menu&&pan.acc===5&&pan.cerr===0&&pan.k.join()==='6,6,6,6,4'&&pan.pr==='true');
  await p.click('[data-docab="pdfc"]');await p.click('[data-docsel="pdfc|C"]');await p.waitForTimeout(50);const sinG=await p.evaluate(()=>(window.__set||[]).length);await p.click('[data-docguardar]');await p.waitForTimeout(100);
  const g=await p.evaluate(()=>{const u=window.__set.filter(x=>x[0]==='config/general').pop();return u&&u[1].marca.docs});
  T('elegir C para el PDF del cumplido no guarda hasta «Guardar»; luego lo guarda y conserva el del reporte',sinG===0&&g&&g.pdfc==='C'&&g.pdfr==='A'&&!('pdf' in g));
  await p.evaluate(()=>{__ev('st').docsAb='pdfc';__ev('render')(true)});await p.click('[data-docver="pdfc"]');await p.waitForTimeout(400);
  const ej=await p.evaluate(()=>{const f=document.querySelector('.docmodal .docvista-f');return{f:!!f,w:f&&f.style.width,h:f?f.getAttribute('srcdoc')||'':'',sx:document.documentElement.scrollWidth<=window.innerWidth+1}});
  T('«Ver ejemplo» del PDF del cumplido en ventana emergente (sin correr el margen): tamaño carta con chofer y custodios de demostración',ej.f&&ej.sx&&ej.w==='816px'&&/CUMPLIDO DE ENTREGA|Constancia de entrega/.test(ej.h)&&/Chofer de Ejemplo/.test(ej.h)&&/12\.345\.678/.test(ej.h));
  const pdf=await p.evaluate(()=>{const st=__ev('st');st.config.marca.docsOpc={};st.catalog={rutas:[{origen:'Cali (Valle)',destino:'Bogotá (Cundinamarca)',km:'462',horas:'40'}]};st._rutaKm={sid:'s74',plan:462,real:471};
    const H=h=>new Date(Date.now()-h*36e5).toISOString();
    const s={id:'s74',numero:'GUIA-74',cliente:'Cliente Setenta',origen:'Cali (Valle)',destino:'Bogotá (Cundinamarca)',placa:'TRK744',marca:'Ford',precintos:['P-74'],inicioRuta:H(10),entregadoEn:H(0),conductor:{nombre:'Chofer Setenta',cedula:'CC-1111',tel:'+57 3001110001'},escolta:{nombre:'Custodio Uno',cedula:'CC-2222',armado:true,tipoVeh:'moto',vehiculo:'MOT22A'},escolta2:{nombre:'Custodio Dos',cedula:'CC-3333'}};
    const R=[{t:H(10),ubicacion:'Bodega Setenta',novedadTipo:'Inicio de ruta',estado:'ruta',coords:'3.5,-76.5',fuenteGps:'gps',gpsQuien:'Chofer'},{t:H(5),ubicacion:'Alto Setenta',novedadTipo:'Desvío de ruta no autorizado',estado:'novedad',porNombre:'Sala Uno'},{t:H(0),ubicacion:'Bodega Destino',estado:'entregado',novedadTipo:'Llegada a destino',recibeNombre:'Recibe Setenta'}];
    const s2=Object.assign({},s,{entregadoEn:undefined});
    return{c:__ev('pdfNuevoHtml')(s,R,'cum',{mapa:'blob:mapa',qr:'blob:qr'},'A'),i:__ev('pdfNuevoHtml')(s2,R.slice(0,2),'inf',{mapa:'blob:mapa'},'A'),b:__ev('pdfNuevoHtml')(s2,R.slice(0,2),'inf',{mapa:'blob:mapa'},'B'),cc:__ev('pdfNuevoHtml')(s,R,'cum',{mapa:'blob:mapa'},'C')}});
  const pc=pdf.c.indexOf('Cliente Setenta'),pe=pdf.c.indexOf('CHOFER Y CUSTODIOS DEL SERVICIO'),pm=pdf.c.indexOf('blob:mapa');
  T('PDF del cumplido: chofer y custodios (documento, vehículo y placa, teléfono) después del cliente y antes del mapa',pc>0&&pc<pe&&pe<pm&&/CC-1111/.test(pdf.c)&&/CC-3333/.test(pdf.c)&&/MOT22A/.test(pdf.c)&&/TRK744 · Ford/.test(pdf.c)&&/3001110001/.test(pdf.c));
  T('PDF del cumplido: km planificados y recorridos, firma/foto, novedades y QR',/462 km/.test(pdf.c)&&/471 km/.test(pdf.c)&&/Sin firma/.test(pdf.c)&&/NOVEDADES DEL VIAJE/.test(pdf.c)&&/blob:qr/.test(pdf.c));
  T('PDF del reporte: inicio, avance, reportes y llegada estimada; tabla con «reportado por» y leyenda de colores',/AVANCE/.test(pdf.i)&&/LLEGADA ESTIMADA/.test(pdf.i)&&/\d+ %/.test(pdf.i)&&/REPORTADO POR/.test(pdf.i)&&/Sala · Sala Uno/.test(pdf.i)&&/Precaución<\/span>/.test(pdf.i)&&/Crítica<\/span>/.test(pdf.i));
  T('variantes (1.9.81): B con cabecera oscura y línea de tiempo, C como constancia formal con la guía en el encabezado',/background:#16202b;border-radius:10px;padding:16px 18px/.test(pdf.b)&&/RECORRIDO DEL SERVICIO/.test(pdf.b)&&/Constancia de entrega/.test(pdf.cc)&&/Guía GUIA-74/.test(pdf.cc)&&!/Constancia de entrega/.test(pdf.c));
  const gps=await p.evaluate(()=>{const P=[];for(let i=0;i<12;i++)P.push({t:Date.now()-(12-i)*9e5,lat:3.45+i*0.03,lon:-76.53+i*0.06,vel:[20,50,90][i%3]});
    return __ev('gpsPdfHtml')({imei:'865432109876543',asig_nombre:'Chofer Setenta',asig_tipo:'chofer',placa:'TRK744'},{numero:'GUIA-74',origen:'Cali (Valle)',destino:'Bogotá (Cundinamarca)',cliente:'Cliente Setenta',precintos:['P-74']},P,{grupo:'hora',mapa:'1',tabla:'1',paso:'0'},Date.now()-36e5*4,Date.now())});
  T('PDF de trazabilidad GPS con el formato nuevo: empresa, guía con código de barras, equipo y placa, indicadores, resumen, historial y pie',/TRAZABILIDAD GPS/.test(gps)&&/Empresa 74 S\.A\.S\./.test(gps)&&/<svg/.test(gps)&&/GUIA-74/.test(gps)&&/Chofer: Chofer Setenta · Placa TRK744/.test(gps)&&/VEL\. MÁXIMA/.test(gps)&&/RESUMEN POR HORA/.test(gps)&&/HISTORIAL DE UBICACIONES/.test(gps)&&/ID fiscal 900\.744\.744-4/.test(gps));
  T('PDF GPS: velocidades con los colores de gravedad (verde, ámbar, rojo)',/#1f7a4d/.test(gps)&&/#8a5a00/.test(gps)&&/#b3261e/.test(gps)&&!/#d64545/.test(gps));
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
