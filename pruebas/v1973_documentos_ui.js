// 1.9.73: diseño de los documentos en la app.
// - Personalización → «Diseño de reportes, cumplidos y link público»: guarda la plantilla de cada documento y las opciones.
// - PDF nuevo del cumplido y del reporte: logo/empresa, código de barras, colores por gravedad, mapa de rutas, firma, QR y pie;
//   se usa cuando el PDF no está en «Clásico».
// - Mapa del correo: pide el recorrido real del servicio y lo dibuja en verde sobre la ruta planificada.
// Uso: P=<proyecto> node pruebas/v1973_documentos_ui.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{s.writeHead(q.url==='/'?200:404,{'Content-Type':'text/html; charset=utf-8'});s.end(q.url==='/'?'<!doctype html>'+fuente:'')});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8073,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{const p=await b.newPage({viewport:{width:1280,height:1000}});p.on('pageerror',e=>errs.push(e.message));await p.route(/cdnjs|tile|openstreetmap|osrm/,r=>r.abort());await p.goto('http://127.0.0.1:8073/');await p.waitForFunction(()=>typeof window.__ev==='function');
  await p.evaluate(()=>{const st=__ev('st');st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u1';st.perfil={rol:'admin',nombre:'Coord'};st.isOwner=true;st.srvOk=true;
    st.config={marca:{nombre:'Empresa Prueba',razon:'Empresa Prueba S.A.S.',rif:'900.111.222-3',tel:'+57 3001112233',colores:{accent:'#e3a33c',bar:'#16202b'}}};
    window.__set=[];st.db={doc:function(path){return{set:function(v){window.__set.push([path,JSON.parse(JSON.stringify(v))]);st.config=v;return Promise.resolve()},update:function(){return Promise.resolve()},get:function(){return Promise.resolve({exists:false,data:function(){return{}}})}}},collection:function(){return{get:function(){return Promise.resolve({docs:[]})}}}};
    st.view='documentos';__ev('render')(true)});
  const cnt=await p.evaluate(()=>{const st=__ev('st'),o={};for(const k of ['nov','pdfr','pub']){st.docsAb=k;__ev('render')(true);o[k]=document.querySelectorAll('[data-docsel^="'+k+'|"]').length}st.docsAb='nov';__ev('render')(true);return o});
  const sel=await p.evaluate(()=>({card:!!document.querySelector('[data-docsel="nov|B"]'),opts:[...document.querySelectorAll('[data-docsel^="nov|"]')].map(x=>x.dataset.docsel),pdf:[],chk:document.querySelectorAll('[data-docopc]').length,on:document.querySelector('[data-docsel="nov|A"]').getAttribute('aria-pressed')}));
  T('Diseño de cada documento en acordeón: correo de novedad con Clásico y A a E ('+sel.opts.join(' ')+')',sel.card&&sel.opts.length===6);
  T('PDF del reporte con Clásico y A a E; link público con Clásico, A, B y C; 4 opciones de qué mostrar; por defecto A',cnt.pdfr===6&&cnt.pub===4&&sel.chk===4&&sel.on==='true');
  await p.click('[data-docsel="nov|B"]');await p.click('[data-docab="cum"]');await p.click('[data-docsel="cum|C"]');await p.click('[data-docguardar]');await p.waitForTimeout(100);
  const g1=await p.evaluate(()=>{const u=window.__set.filter(x=>x[0]==='config/general').pop();return u&&u[1].marca});
  T('elegir B para la novedad y C para el cumplido queda guardado para toda la empresa',g1&&g1.docs&&g1.docs.nov==='B'&&g1.docs.cum==='C'&&g1.nombre==='Empresa Prueba');
  await p.evaluate(()=>{__ev('render')(true)});await p.uncheck('[data-docopc="rutas"]');await p.click('[data-docguardar]');await p.waitForTimeout(100);
  const g2=await p.evaluate(()=>{const u=window.__set.filter(x=>x[0]==='config/general').pop();return u&&u[1].marca});
  T('apagar «Mapa con la ruta planificada…» guarda docsOpc.rutas = false y conserva lo demás',g2&&g2.docsOpc&&g2.docsOpc.rutas===false&&g2.docs.nov==='B');
  // PDF nuevo
  const pdf=await p.evaluate(()=>{const st=__ev('st');st.config.marca.docsOpc={};const s={id:'srv123456789',numero:'GUIA-73',cliente:'Cliente Prueba',origen:'Cali (Valle)',destino:'Bogotá (Cundinamarca)',placa:'ABC123',marca:'Ford',precintos:['P-1'],inicioRuta:new Date(Date.now()-36e6).toISOString(),entregadoEn:new Date().toISOString(),conductor:{nombre:'Chofer Prueba'},escolta:{nombre:'Custodio Prueba',armado:true},paradasP:[{n:'Parada Uno',min:'10'}],paradasEst:[{llego:Date.now()-5*36e5,salio:Date.now()-5*36e5+30*6e4}]};
    const R=[{t:new Date(Date.now()-36e6).toISOString(),ubicacion:'Bodega Salida',novedadTipo:'Inicio de ruta',estado:'ruta',coords:'3.5,-76.5',fuenteGps:'gps',gpsQuien:'Chofer'},{t:new Date(Date.now()-20e6).toISOString(),ubicacion:'Alto Manual',novedadTipo:'Congestión vehicular',estado:'detenido'},{t:new Date(Date.now()-10e6).toISOString(),ubicacion:'Km 12',novedadTipo:'Desvío de ruta no autorizado',estado:'novedad',porNombre:'Sala'},{t:new Date().toISOString(),ubicacion:'Bodega Destino',estado:'entregado',novedadTipo:'Llegada a destino',recibeNombre:'Quien Recibe',firma:'0123456789abcdef0123456789abcdef'}];
    const c=__ev('pdfNuevoHtml')(s,R,'cum',{mapa:'blob:mapa',qr:'blob:qr'}),i=__ev('pdfNuevoHtml')(s,R,'inf',{mapa:'blob:mapa'});st.config.marca.docsOpc={rutas:false};const sin=__ev('pdfNuevoHtml')(s,R,'inf',{mapa:'blob:mapa'});
    return{c:c,i:i,sin:sin}});
  T('PDF del cumplido: título, empresa, guía con código de barras y «Entregado»',/CUMPLIDO DE ENTREGA/.test(pdf.c)&&/Empresa Prueba S\.A\.S\./.test(pdf.c)&&/GUIA-73/.test(pdf.c)&&/<svg/.test(pdf.c)&&/Entregado el/.test(pdf.c));
  T('PDF del cumplido: mapa de rutas, quién recibió, firma y QR de verificación',/blob:mapa/.test(pdf.c)&&/Quien Recibe/.test(pdf.c)&&/0123456789abcdef0123456789abcdef/.test(pdf.c)&&/blob:qr/.test(pdf.c)&&/Verifique este documento/.test(pdf.c));
  T('PDF: novedades con su color (crítica roja, precaución ámbar), paradas y equipo',/#b3261e/.test(pdf.c)&&/#8a5a00/.test(pdf.c)&&/Parada Uno/.test(pdf.c)&&/Custodio Prueba/.test(pdf.c));
  T('PDF del reporte: todos los reportes en la tabla, con quién reportó y el estado actual',/REPORTE DEL SERVICIO/.test(pdf.i)&&/Bodega Salida/.test(pdf.i)&&/Alto Manual/.test(pdf.i)&&/Escrita por la sala/.test(pdf.i)&&/Estado actual/.test(pdf.i));
  T('con «Mapa de rutas» apagado el PDF va sin mapa',!/blob:mapa/.test(pdf.sin));
  const uso=await p.evaluate(()=>new Promise(ok=>{const st=__ev('st');window.__pin=null;__ev('pdfImprimirNuevo=function(s,R,t){window.__pin=t;return Promise.resolve()}');st.servicios=[{id:'s9',numero:'G9',estado:'entregado'}];st.config.marca.docs={pdf:'A'};__ev('imprimirCumplido')('s9');setTimeout(()=>{const a=window.__pin;window.__pin=null;st.config.marca.docs={pdf:'clasico'};__ev('pdfGuardar=function(){window.__clas=1}');__ev('imprimirCumplido')('s9');setTimeout(()=>ok({nuevo:a,clas:window.__pin,cl:window.__clas}),300)},300)}));
  T('el cumplido usa el PDF nuevo con «Nuevo» y el de siempre con «Clásico»',uso.nuevo==='cum'&&uso.clas===null&&uso.cl===1);
  // mapa del correo con el recorrido real
  const verde=await p.evaluate(()=>new Promise(ok=>{const st=__ev('st');window.__llam=[];__ev('SA=function(){return true}');window.claude=Object.assign(window.claude||{},{llamar:function(){}});
    __ev('llamarAPI=function(op,b,q){window.__llam.push(op+"?"+q);return Promise.resolve({puntos:[[3.5,-76.5],[3.9,-76.0],[4.2,-75.6],[4.4,-75.2],[4.5,-74.8]]})}');__ev('osrmP=function(){return Promise.resolve(null)}');
    const s={id:'s9',numero:'G9',origen:'Cali',destino:'Bogotá',origenCoords:'3.45,-76.53',destExacto:true,destCoords:'4.63,-74.11'};
    const cuenta=b=>new Promise(r=>{if(!b)return r(-1);const im=new Image();im.onload=()=>{const c=document.createElement('canvas');c.width=im.width;c.height=im.height;const g=c.getContext('2d');g.drawImage(im,0,0);const d=g.getImageData(0,0,c.width,c.height).data;let v=0;for(let i=0;i<d.length;i+=4)if(Math.abs(d[i]-63)<18&&Math.abs(d[i+1]-138)<18&&Math.abs(d[i+2]-83)<18)v++;r(v)};im.src=URL.createObjectURL(b)});
    __ev('rutaPng')(s,{}).then(cuenta).then(conRec=>{__ev('llamarAPI=function(){return Promise.resolve({puntos:[]})}');return __ev('rutaPng')(s,{}).then(cuenta).then(sinRec=>ok({conRec:conRec,sinRec:sinRec,llam:window.__llam}))})}));
  T('el mapa del correo pide el recorrido real del servicio ('+verde.llam.join(',')+')',verde.llam.some(x=>/^servicio_recorrido\?sid=s9/.test(x)));
  T('y lo dibuja en verde ('+verde.conRec+' px) además de la ruta planificada; sin recorrido no hay verde de recorrido ('+verde.sinRec+' px)',verde.conRec>800&&verde.sinRec<verde.conRec/4);
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
