// 1.9.83: todo botón de descarga baja el PDF y nunca abre la impresión (link público, vista del correo «Descargar cumplido (PDF)»,
// panel en el navegador sin la app instalada, informe de cumplimiento de ruta, factura del panel de licencias). En el link público
// se ve quién reportó y la sala de control a cargo. Uso: P=<proyecto> node pruebas/v1983_descargas.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const TIPOS={html:'text/html; charset=utf-8',js:'application/javascript',css:'text/css',svg:'image/svg+xml',png:'image/png'};
const srv=http.createServer((q,s)=>{const u=decodeURIComponent(q.url.split('?')[0]);
  if(u==='/app/'){s.writeHead(200,{'Content-Type':TIPOS.html});s.end('<!doctype html>'+fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={'));return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(!f.startsWith(path.join(P,'servidor'))||!fs.existsSync(f)||fs.statSync(f).isDirectory()){s.writeHead(404);s.end('');return}
  s.writeHead(200,{'Content-Type':TIPOS[f.split('.').pop()]||'application/octet-stream'});s.end(fs.readFileSync(f))});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(0,'127.0.0.1',r));const b=await chromium.launch();const errs=[];const U='http://127.0.0.1:'+srv.address().port;
 const pagina=async(w)=>{const ctx=await b.newContext({acceptDownloads:true,viewport:{width:w||1100,height:900},locale:'es-ES'});const p=await ctx.newPage();p.on('pageerror',e=>errs.push(e.message));
   await p.addInitScript(()=>{window.__impreso=0;window.print=function(){window.__impreso++}});await p.route(/openstreetmap|osrm|tile|unpkg|cdnjs|google/,r=>r.abort());return p};
 const pdfOk=async(d)=>{const f=await d.path();const x=fs.readFileSync(f);return x.slice(0,5).toString()==='%PDF-'&&x.length>3000};
 try{
  // link público (diseño A, en ruta y entregado)
  for(const fin of [false,true]){const p=await pagina(390);await p.goto(U+'/seguimiento.html?ejemplo=A'+(fin?'&fin=1':''));await p.waitForTimeout(700);
   const tx=await p.evaluate(()=>document.body.innerText);
   T('link'+(fin?' entregado':' en ruta')+': cada reporte dice quién reportó y quién aprobó',(fin?/Reportó: Custodio de Ejemplo/.test(tx):/Reportó: Operador de Ejemplo/.test(tx))&&/Aprobó: Operador de Ejemplo/.test(tx));
   T('link'+(fin?' entregado':' en ruta')+': «Sala de control a cargo» con los operadores y coordinadores',/Sala de control a cargo/i.test(tx)&&/Coordinador de Ejemplo/.test(tx));
   const bt=await p.$('[data-pdf]');T('link'+(fin?' entregado':' en ruta')+': hay botón de descarga del PDF',!!bt);
   if(bt){const [d]=await Promise.all([p.waitForEvent('download',{timeout:30000}),bt.click()]);
     T('link'+(fin?' entregado':' en ruta')+': «Descargar» baja un PDF ('+d.suggestedFilename()+') sin imprimir ni cambiar de página',await pdfOk(d)&&/^(Cumplido|Reporte)_EJ-261124-001\.pdf$/.test(d.suggestedFilename())&&await p.evaluate(()=>window.__impreso)===0&&!/imprimir=/.test(p.url()))}
   await p.context().close()}
  // enlace del correo «Descargar cumplido (PDF)» → seguimiento.html?…&imprimir=cumplido: descarga, no imprime
  {const p=await pagina();const dP=p.waitForEvent('download',{timeout:30000});await p.goto(U+'/seguimiento.html?ejemplo=A&fin=1&imprimir=cumplido');const d=await dP;
   T('enlace del correo «Descargar cumplido (PDF)»: baja el PDF al abrir, sin la ventana de imprimir',await pdfOk(d)&&await p.evaluate(()=>window.__impreso)===0);
   await p.waitForFunction(()=>/se descargó/.test((document.getElementById('impEstado')||{}).textContent||''),null,{timeout:15000}).catch(()=>{});
   const lb=await p.evaluate(()=>({doc:!!document.querySelector('.n-imp'),est:(document.getElementById('impEstado')||{}).textContent,bt:(document.querySelector('[data-pdf]')||{}).textContent,seg:!!document.querySelector('a[href*="seguimiento.html?"]:not([href*="imprimir"])')}));
   T('1.9.85: la página no muestra el documento (parecía la vista de imprimir): solo «Listo: se descargó …», «Descargar de nuevo» y «Ver el seguimiento» ('+JSON.stringify(lb)+')',!lb.doc&&/^Listo: se descargó Cumplido_EJ-261124-001\.pdf$/.test(lb.est)&&lb.bt==='Descargar de nuevo'&&lb.seg);
   const [d2]=await Promise.all([p.waitForEvent('download',{timeout:30000}),p.click('[data-pdf]')]);T('«Descargar de nuevo» baja otra vez el PDF sin imprimir',await pdfOk(d2)&&await p.evaluate(()=>window.__impreso)===0);
   await p.context().close()}
  // panel en el navegador (sin la app instalada): pdfGuardar descarga
  {const p=await pagina();await p.goto(U+'/app/');await p.waitForFunction(()=>typeof window.__ev==='function');
   const [d]=await Promise.all([p.waitForEvent('download',{timeout:30000}),p.evaluate(()=>{__ev('pdfGuardar')('<div style="padding:20px"><h1>Informe</h1><p>Prueba</p></div>','Informe_P-1.pdf',function(){window.print()})})]);
   T('panel en el navegador: los PDF (informe, cumplido, fichas, GPS) se descargan y ya no caen a imprimir',await pdfOk(d)&&d.suggestedFilename()==='Informe_P-1.pdf'&&await p.evaluate(()=>window.__impreso)===0);
   await p.context().close()}
  const h=fs.readFileSync(P+'/app/rastreo.html','utf8'),lic=fs.readFileSync(P+'/licencias/lib.php','utf8'),sg=fs.readFileSync(P+'/servidor/seguimiento.js','utf8');
  T('Analítica: «Descargar informe de cumplimiento de ruta (PDF)» genera el PDF (antes «Imprimir»)',h.includes('Descargar informe de cumplimiento de ruta (PDF)')&&!/id==="printStat"\)\{window\.print/.test(h));
  T('factura del panel de licencias: «Descargar PDF» con el mismo generador, sin window.print',lic.includes("lic_t('Descargar PDF')")&&lic.includes("/rcc-pdf.js'")&&!/window\.print\(\)/.test(lic)&&fs.existsSync(P+'/licencias/rcc-pdf.js'));
  T('rcc-pdf.js (link y licencias) es el mismo generador del panel',fs.readFileSync(P+'/servidor/rcc-pdf.js','utf8')===fs.readFileSync(P+'/licencias/rcc-pdf.js','utf8')&&fs.readFileSync(P+'/servidor/rcc-pdf.js','utf8').includes(h.slice(h.indexOf('/*@@PDF-INI@@'),h.indexOf('/*@@PDF-FIN@@*/'))));
  T('ningún botón del link público ni del panel llama a imprimir',!/window\.print\(\)/.test(sg)&&!/\.print\(\);return\}/.test(h));
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
