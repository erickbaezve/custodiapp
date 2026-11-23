// 1.9.41: documentos PDF (informe, cumplido, guía de salida): el código de barras va ARRIBA del número de guía, en un rótulo
// (código sobre blanco y franja negra con la guía). El logo con fondo transparente ya no sale negro: se conserva en PNG y las
// imágenes que pasan a JPEG llevan fondo blanco. Uso: P=<proyecto> node pruebas/v1941_pdf_rotulo.js
const fs=require('fs'),http=require('http'),path=require('path'),zlib=require('zlib');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
// PNG 4×4 transparente con un punto dorado, servido SIN extensión .png ni la palabra «logo» en la dirección (como en el servidor real)
function png(){const W=4,H=4,raw=Buffer.alloc((W*4+1)*H);for(let y=0;y<H;y++){raw[y*(W*4+1)]=0;if(y===1){const o=y*(W*4+1)+1+4;raw[o]=212;raw[o+1]=160;raw[o+2]=23;raw[o+3]=255}}
  const crc=b=>{let c,t=[];for(let k=0;k<256;k++){c=k;for(let j=0;j<8;j++)c=c&1?0xedb88320^(c>>>1):c>>>1;t[k]=c>>>0}let x=0xffffffff;for(const v of b)x=t[(x^v)&255]^(x>>>8);return (x^0xffffffff)>>>0};
  const ch=(ty,d)=>{const l=Buffer.alloc(4);l.writeUInt32BE(d.length);const td=Buffer.concat([Buffer.from(ty),d]);const c=Buffer.alloc(4);c.writeUInt32BE(crc(td));return Buffer.concat([l,td,c])};
  const ih=Buffer.alloc(13);ih.writeUInt32BE(W,0);ih.writeUInt32BE(H,4);ih[8]=8;ih[9]=6;return Buffer.concat([Buffer.from([137,80,78,71,13,10,26,10]),ch('IHDR',ih),ch('IDAT',zlib.deflateSync(raw)),ch('IEND',Buffer.alloc(0))])}
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  if(u==='/api/archivo/a1b2c3'){s.writeHead(200,{'Content-Type':'image/png'});s.end(png());return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8084,'127.0.0.1',r));const b=await chromium.launch();
 try{const p=await b.newPage({viewport:{width:390,height:844}});const errs=[];p.on('pageerror',e=>errs.push(e.message));await p.goto('http://127.0.0.1:8084/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  const r=await p.evaluate(async()=>{const ev=__ev;ev('st').config={marca:{nombre:'Empresa C.A',logo:'a1b2c3'}};ev('BLOB=function(){return "/api/archivo/"}');
    const s={id:'s1',numero:'ADV-261118-001',estado:'ruta',cliente:'A',origen:'Villa Del Rosario',destino:'San Antonio',placa:'P1',inicioRuta:new Date().toISOString()};
    const inf=ev('informeHtml')(s,[]),cum=ev('cumplidoHtml')(Object.assign({},s,{estado:'entregado',entregadoEn:new Date().toISOString()}),[]);
    const box=document.createElement('div');box.className='pdfoff pdfdoc';box.style.cssText='width:816px;position:absolute;left:-9999px';box.innerHTML=inf;document.body.appendChild(box);
    await ev('pdfImgsData')(box);await ev('pdfFijar')(box);
    const rot=box.querySelector('.ititle .irot'),bar=rot&&rot.querySelector('.ibarras,img.barras'),g=rot&&rot.querySelector('b'),lg=box.querySelector('.ibrand img');
    const rb=bar&&bar.getBoundingClientRect(),rg=g&&g.getBoundingClientRect();
    const pdf=await ev('pdfDesdeHtml')(inf);
    return {orden:/<div class="irot"><div class="ibarras"><svg[^]*?<\/svg><\/div><b><small>GUÍA<\/small> ADV-261118-001<\/b>/.test(inf)&&/<div class="irot"><div class="ibarras">/.test(cum),
      arriba:!!(rb&&rg&&rb.bottom<=rg.top+1),alto:rot?Math.round(rot.getBoundingClientRect().height):0,franja:g?getComputedStyle(g).backgroundColor:'',logo:lg?lg.getAttribute('src').slice(0,22):'',pdf:pdf&&pdf.length>1000}});
  T('informe y cumplido: el código de barras va arriba y la guía debajo, en un mismo rótulo',r.orden);
  T('en el documento, el código queda encima del número de guía',r.arriba);
  T('1.9.45: el rótulo de la guía es bajo en el documento ('+r.alto+' px)',r.alto>30&&r.alto<=60);
  T('la guía va sin franja negra (1.9.54: fondo blanco, número en oscuro)',r.franja==='rgba(0, 0, 0, 0)'||r.franja==='transparent');
  T('el logo con fondo transparente se conserva en PNG (no sale negro)',r.logo==='data:image/png;base64,');
  T('el PDF se genera',r.pdf);
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
