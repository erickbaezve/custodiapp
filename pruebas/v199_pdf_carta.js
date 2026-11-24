// 1.9.9: el informe y el cumplido en PDF salen en hoja carta, en modo claro y sin salirse del margen, aunque se descarguen
// desde un teléfono en modo oscuro (antes tomaban los estilos de la pantalla y la tabla del historial se cortaba).
// Abre el código fuente (app/rastreo.html) en Chromium con Playwright, sin iniciar sesión, y llama a las funciones del PDF.
// Uso: P=<raíz del proyecto> node pruebas/v199_pdf_carta.js   (necesita el paquete «playwright» de npm con Chromium)
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const icono=fs.readFileSync(P+'/servidor/icons/icon-192.png');
// logo ancho (proporción 4:1) dibujado en SVG: el de la empresa del dueño se veía cortado
const logoAncho='<svg xmlns="http://www.w3.org/2000/svg" width="800" height="200"><rect width="800" height="200" fill="#000"/><circle cx="100" cy="100" r="80" fill="none" stroke="#e6b428" stroke-width="24"/><text x="200" y="135" font-size="110" fill="#e6b428" font-family="Arial">Logo</text></svg>';
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];
  if(u==='/'||u==='/index.html'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  if(u==='/_blob/logo.svg'){s.writeHead(200,{'Content-Type':'image/svg+xml'});s.end(logoAncho);return}
  if(u.startsWith('/_blob/')){s.writeHead(200,{'Content-Type':'image/png'});s.end(icono);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));
  if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200,{'Content-Type':/\.css$/.test(f)?'text/css':/\.js$/.test(f)?'text/javascript':'application/octet-stream'});s.end(fs.readFileSync(f));return}
  s.writeHead(404);s.end()});
(async()=>{let chromium,devices;try{({chromium,devices}=require('playwright'))}catch(e){throw new Error('falta el paquete playwright (npm i playwright; npx playwright install chromium)')}
 await new Promise(r=>srv.listen(8099,'127.0.0.1',r));const b=await chromium.launch();
 try{
  for(const [nom,o] of [['teléfono en modo oscuro',Object.assign({},devices['iPhone 13'],{colorScheme:'dark'})],['computador en modo claro',{viewport:{width:1366,height:900}}]]){
   const c=await b.newContext(o),p=await c.newPage();const errs=[];p.on('pageerror',e=>errs.push(e.message));
   await p.goto('http://127.0.0.1:8099/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
   if(/oscuro/.test(nom))await p.evaluate(()=>document.documentElement.setAttribute('data-theme','dark'));
   const r=await p.evaluate(async()=>{const st=__ev('st');st.config=Object.assign({},st.config||{},{marca:{nombre:'EMPRESA DE PRUEBA C.A',rif:'J-00000000-0',logo:'logo.svg',colores:{bar:'#16202b',accent:'#3b6fd8'}}});
     const s={id:'prueba199PDF',numero:'PRUEBA-199',estado:'entregado',origen:'Valencia (Carabobo)',destino:'Maracaibo (Zulia)',cliente:'Cliente con un nombre de empresa bastante largo C.A.',placa:'AB123CD',marca:'Camión',carga:'Mercancía con una descripción muy larga para comprobar que el texto baja de línea y no se sale del cuadro',precintos:['P-1','P-2'],conductor:{nombre:'Chofer',cedula:'V-1',tel:'0414-0000001'},escolta:{nombre:'Custodio',tipoVeh:'moto',vehiculo:'MOTO1',tel:'0424-0000002',cedula:'V-2'},creado:'2026-11-13T22:00:00Z',inicioRuta:'2026-11-13T23:00:00Z',entregadoEn:'2026-11-14T05:10:00Z'};
     const R=[],t0=Date.parse('2026-11-13T23:00:00Z');
     for(let i=0;i<16;i++)R.push({t:new Date(t0+i*12e5).toISOString(),estado:'ruta',nivel:i%5==2?'prec':'normal',ubicacion:'Carretera Lara-Zulia km '+(30+i)+', cerca de Villa del Rosario, sector industrial',coords:'10.25, -70.4',novedad:'Control de autoridades (alcabala): revisión de documentos del camión. Sin novedad · Detenido hace 0 min en Vía Calle 1 N, cerca de Villa del Rosario · Posición del GPS de: Custodio · Velocidad: 0 km/h',fotos:i==3?['foto.jpg']:[]});
     R.push({t:'2026-11-14T05:10:00Z',estado:'entregado',recibe:'Persona que recibe',recibeNombre:'Persona que recibe',recibeDoc:'1',recibeDocTipo:'V',entregaTipo:'completa',firma:'firma.png',ubicacion:'Destino'});
     const pdfMarco=__ev('pdfMarco'),pdfDesdeHtml=__ev('pdfDesdeHtml'),docs={informe:__ev('informeHtml')(s,R),cumplido:__ev('cumplidoHtml')(s,R)},out={};
     for(const k in docs){
       // 1) maquetación en el marco del PDF: nada pasa del margen derecho, modo claro, logo con su proporción
       const f=await pdfMarco(816),d=f.contentDocument,box=d.createElement('div');box.id='printArea';box.className='pdfoff pdfdoc';box.style.cssText='display:block;width:816px;padding:34px 40px;box-sizing:border-box;background:#fff';box.innerHTML=docs[k];d.body.appendChild(box);
       await new Promise(ok=>{const L=[].slice.call(box.querySelectorAll('img'));let q=L.length;if(!q)return ok();L.forEach(i=>{if(i.complete)--q||ok();else i.onload=i.onerror=()=>{--q||ok()}})});
       const der=Math.max.apply(null,[].slice.call(box.querySelectorAll('#informe *')).map(e=>e.getBoundingClientRect().right)),lg=box.querySelector('.ibrand img'),lr=lg?lg.getBoundingClientRect():null;
       const cs=f.contentWindow.getComputedStyle(box.querySelector('#informe')),fila=box.querySelector('.h5 tbody tr');
       out[k]={der:der,tema:d.documentElement.getAttribute('data-theme'),fondo:cs.backgroundColor,texto:cs.color,logo:lr?(function(){var im=f.contentWindow.document.querySelector('.ibrand img'),c=im?f.contentWindow.getComputedStyle(im):null,px=c?parseFloat(c.paddingLeft)+parseFloat(c.paddingRight):0,py=c?parseFloat(c.paddingTop)+parseFloat(c.paddingBottom):0;return{w:lr.width,h:lr.height,px:px,py:py}})():null,fila:fila?f.contentWindow.getComputedStyle(fila).display:'',ancho:box.scrollWidth};f.remove();
       // 2) el PDF completo
       out[k].pdf=Array.from(await pdfDesdeHtml(docs[k]))}
     out.marcos=document.querySelectorAll('iframe').length;return out});
   T(nom+': sin errores de JavaScript',errs.length===0);
   T(nom+': el marco del PDF se quita al terminar',r.marcos===0);
   for(const k of ['informe','cumplido']){const x=r[k],pdf=Buffer.from(x.pdf).toString('latin1'),mb=[...pdf.matchAll(/\/MediaBox \[0 0 ([\d.]+) ([\d.]+)\]/g)];
    T(`${nom}, ${k}: nada se sale del margen derecho (borde ${Math.round(x.der)} px de 776)`,x.der<=776.5&&x.ancho<=816);
    T(`${nom}, ${k}: siempre en modo claro (fondo blanco, letra oscura)`,x.tema==='light'&&x.fondo==='rgb(255, 255, 255)'&&/^rgb\((\d+), (\d+), (\d+)\)$/.test(x.texto)&&x.texto.match(/\d+/g).every(v=>+v<90));
    T(`${nom}, ${k}: el logo ancho conserva su proporción 4:1 sin recortarse (${x.logo&&x.logo.w.toFixed(0)}×${x.logo&&x.logo.h.toFixed(0)})`,!!x.logo&&Math.abs((x.logo.w-x.logo.px)/(x.logo.h-x.logo.py)-4)<0.15 /* 1.9.54: el logo ya no lleva recuadro con margen */);
    T(`${nom}, ${k}: PDF válido en hoja carta (612 × 792 pt, ${mb.length} página(s))`,pdf.startsWith('%PDF-1.4')&&pdf.trimEnd().endsWith('%%EOF')&&mb.length>0&&mb.every(m=>m[1]==='612'&&m[2]==='792'));
    if(k==='informe'){T(`${nom}: el historial va en rejilla (no tabla que se desborda)`,x.fila==='grid');T(`${nom}: el informe largo ocupa varias páginas (${mb.length})`,mb.length>=2)}}
   await c.close()}
 }finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1);
})().catch(e=>{console.log('ERROR '+(e.stack||e));try{srv.close()}catch(x){}console.log(`\n${ok}/${n+1}`);process.exit(1)});
