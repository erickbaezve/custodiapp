// 1.9.104: etiquetas adhesivas en la web (como la app 1.5.28): SVG de 10 × 15 cm con guía, código de barras, DESDE/PARA, precintos y QR,
// ventana con vista previa y cantidad (bultos), y PDF con páginas del tamaño de la etiqueta. Uso: P=<raíz del proyecto> node pruebas/v19104_etiquetas.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8074,'127.0.0.1',r));const b=await chromium.launch();
 try{const p=await b.newPage({viewport:{width:412,height:900}});await p.goto('http://127.0.0.1:8074/');await p.waitForFunction(()=>typeof window.__ev==='function');
  const r=await p.evaluate(async()=>{const st=__ev('st');st.config={marca:{nombre:'Custodias del Llano'}};
   const s={id:'s1',numero:'ADV-261128-002',cliente:'Aceites del Valle',origen:'Villa Del Rosario',origenDir:'Galpón 3',destino:'San Antonio del Táchira',destDir:'Almacén central',precintos:['P-70013','P-70014'],carga:'Aceite',peso:'1500',placa:'AC102BG',bultos:'3',salidaProg:'2026-11-28T08:00',tokenPublico:'abc123'};
   st.servicios=[s];st.selId='s1';const svg=__ev('etqSvg')(s,2,3);
   st.d.etq={n:3};const form=__ev('etqForm')();
   const c=await __ev('pdfDibujar')(svg,378,567);const pdf=__ev('etqPdf')([c.cv,c.cv]);const txt=new TextDecoder('latin1').decode(pdf);
   return {svg,form,ini:txt.slice(0,8),media:/MediaBox \[0 0 283\.46 425\.2\]/.test(txt),paginas:(txt.match(/\/Type \/Page /g)||[]).length,cvw:c.cv.width}});
  T('la etiqueta lleva empresa, guía, bulto «2 / 3», destino, precintos y QR del seguimiento',/Custodias del Llano/.test(r.svg)&&/ADV-261128-002/.test(r.svg)&&/2 \/ 3/.test(r.svg)&&/San Antonio/.test(r.svg)&&/P-70013/.test(r.svg)&&(r.svg.match(/<svg/g)||[]).length>=3);
  T('ventana con vista previa, cantidad (bultos) y «Descargar PDF»',/Imprimir etiquetas/.test(r.form)&&/etqvista/.test(r.form)&&/id="etq_n"/.test(r.form)&&/value="3"/.test(r.form)&&/id="etqPdf"/.test(r.form));
  T('PDF con páginas de 10 × 15 cm (283,46 × 425,2 pt), una por etiqueta ('+r.paginas+')',r.ini==='%PDF-1.4'&&r.media&&r.paginas===2&&r.cvw>0);
  const src=fs.readFileSync(P+'/app/rastreo.html','utf8');
  T('el servicio tiene el botón «Imprimir etiquetas»',/data-etq="'\+esc\(s\.id\)\+'">🏷️ Imprimir etiquetas/.test(src));
 }catch(e){console.error(e);T('sin errores',false)}finally{await b.close();srv.close()}
 console.log('\n'+ok+'/'+n);process.exit(ok===n?0:1)})();
