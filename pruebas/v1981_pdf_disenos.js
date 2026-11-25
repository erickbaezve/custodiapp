// 1.9.81: los 5 diseños del PDF del reporte y del cumplido son distintos de verdad (antes B–E solo cambiaban la cabecera y los colores).
// A · Compacto (tabla), B · Línea de tiempo (recorrido vertical), C · Ejecutivo (resumen redactado y cifras), D · Tarjetas, E · Minimalista.
// Uso: P=<proyecto> node pruebas/v1981_pdf_disenos.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{s.writeHead(q.url==='/'?200:404,{'Content-Type':'text/html; charset=utf-8'});s.end(q.url==='/'?'<!doctype html>'+fuente:'')});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(0,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{const p=await b.newPage();p.on('pageerror',e=>errs.push(e.message));await p.route(/^https?:\/\/(?!127)/,r=>r.abort());
  await p.goto('http://127.0.0.1:'+srv.address().port+'/');await p.waitForFunction(()=>typeof window.__ev==='function');
  const H=await p.evaluate(()=>{const o={};__ev('st').config={marca:{nombre:'Su Empresa'}};for(const k of ['inf','cum']){const D=__ev('docsDemo')(k==='cum');for(const v of ['A','B','C','D','E'])o[k+v]=__ev('pdfNuevoHtml')(D.s,D.R,k,{mapa:'m.png',qr:'m.png'},v)}return o});
  // parecido entre dos diseños: proporción de etiquetas de estilo (style="...") que comparten
  const est=h=>new Set((h.match(/style="[^"]*"/g)||[]));const par=(a,b)=>{const A=est(a),B=est(b);let c=0;A.forEach(x=>{if(B.has(x))c++});return c/Math.max(A.size,B.size)};
  for(const k of ['inf','cum']){const L=['A','B','C','D','E'];let max=0,pq='';for(let i=0;i<5;i++)for(let j=i+1;j<5;j++){const x=par(H[k+L[i]],H[k+L[j]]);if(x>max){max=x;pq=L[i]+L[j]}}
   T((k==='inf'?'PDF del reporte':'PDF del cumplido')+': ningún par de diseños se parece más del 60 % (máximo '+Math.round(max*100)+' % entre '+pq+')',max<0.6)}
  T('B · Línea de tiempo: el recorrido va en una línea vertical con puntos',/RECORRIDO DEL SERVICIO/.test(H.infB)&&/EL VIAJE COMPLETO/.test(H.cumB)&&(H.infB.match(/border-radius:7px/g)||[]).length>=4);
  T('C · Ejecutivo: informe redactado, cifras grandes y constancia formal con líneas de firma',/Informe ejecutivo del servicio/.test(H.infC)&&/Por medio de la presente se deja constancia/.test(H.cumC)&&/Georgia/.test(H.cumC)&&/Recibió: /.test(H.cumC));
  T('D · Tarjetas: datos en tarjetas de 3 columnas y reportes en cuadrícula',/grid-template-columns:repeat\(3,minmax\(0,1fr\)\)/.test(H.infD)&&/border-top:4px solid/.test(H.infD));
  T('E · Minimalista: sin tarjetas ni fondos de color, datos en líneas',!/border-top:4px solid/.test(H.infE)&&!/1f;border/.test(H.infE)&&/width:110px/.test(H.infE));
  T('A · Compacto sigue con su tabla de reportes',/FECHA Y HORA/.test(H.infA)&&/<table/.test(H.infA));
  const sl=await p.evaluate(()=>{const st=__ev('st'),D=__ev('docsDemo')(false),o={};st.config={marca:{nombre:'Empresa Logo',logo:'abc',cabecera:'logo'}};o.logo=['A','B','C','D','E'].map(v=>__ev('pdfNuevoHtml')(D.s,D.R,'inf',{},v));st.config.marca.cabecera='ambos';o.ambos=__ev('pdfNuevoHtml')(D.s,D.R,'inf',{},'A');return o});
  T('1.9.82: con «solo el logo» el PDF no muestra el nombre junto al logo (y con «logo y nombre» sí)',sl.logo.every(h=>!/>Empresa Logo</.test(h.split('</header>')[0]))&&/>Empresa Logo</.test(sl.ambos.split('</header>')[0]));
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
