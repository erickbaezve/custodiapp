// 1.9.40: PDF desde el iPhone: el logo llevaba recorte y el código de barras no salía. Antes de armar el PDF, pdfFijar() le
// pone al logo su ancho y alto exactos (proporción original) y cambia el <svg> del código de barras por una imagen PNG.
// Uso: P=<proyecto> node pruebas/v1940_pdf_ios.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8088,'127.0.0.1',r));const b=await chromium.launch();
 try{const p=await b.newPage({viewport:{width:390,height:844}});const errs=[];p.on('pageerror',e=>errs.push(e.message));await p.goto('http://127.0.0.1:8088/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  const r=await p.evaluate(async()=>{const ev=__ev;const c=document.createElement('canvas');c.width=900;c.height=220;const x=c.getContext('2d');x.fillStyle='#111';x.fillRect(0,0,900,220);
    const logo=c.toDataURL('image/png');ev('st').config={marca:{nombre:'Empresa C.A',logo:'LOGO'}};ev('BLOB=function(){return ""}');
    let h=ev('informeHtml')({id:'s1',numero:'ADV-261118-001',estado:'ruta',cliente:'A',origen:'Villa Del Rosario',destino:'San Antonio',placa:'P1',inicioRuta:new Date().toISOString()},[]).replace('src="LOGO"','src="'+logo+'"');
    const box=document.createElement('div');box.className='pdfoff pdfdoc';box.style.cssText='width:816px;position:absolute;left:-9999px';box.innerHTML=h;document.body.appendChild(box);
    await ev('pdfFijar')(box);const i=box.querySelector('.ibrand img'),g=box.querySelector('img.barras');
    const pdf=await ev('pdfDesdeHtml')(h);
    // el PNG del código de barras se puede leer: anchos de barra de la primera fila
    let lee=null;if(g){const im=new Image();im.src=g.src;await im.decode();const cv=document.createElement('canvas');cv.width=im.naturalWidth;cv.height=im.naturalHeight;const cx=cv.getContext('2d');cx.drawImage(im,0,0);const d=cx.getImageData(0,Math.floor(cv.height/2),cv.width,1).data;let runs=[],cur=null,len=0;for(let k=0;k<cv.width;k++){const v=d[k*4]<128;if(v===cur)len++;else{if(cur!==null)runs.push([cur,len]);cur=v;len=1}}runs.push([cur,len]);lee=runs.filter(r=>r[0]).length}
    return {svg:!!box.querySelector('svg.barras'),img:!!g,png:g?/^data:image\/png;base64,/.test(g.src):false,w:i?+i.getAttribute('width'):0,h:i?+i.getAttribute('height'):0,fit:i?i.style.objectFit:'',barras:lee,pdf:pdf&&pdf.length>1000}});
  T('el código de barras pasa a imagen PNG para el PDF (sin <svg>)',!r.svg&&r.img&&r.png);
  T('la imagen tiene todas las barras (Code 128: '+r.barras+' barras)',r.barras>=30);
  T('el logo lleva ancho y alto exactos en su proporción (900×220 → '+r.w+'×'+r.h+')',r.w>0&&Math.abs(r.w/r.h-900/220)<0.12&&r.fit==='contain');
  T('el PDF se genera',r.pdf);
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
