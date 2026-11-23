// 1.9.47: «Capacidad para su volumen» (Servidor y recursos) en el celular: tarjetas en vez de una tabla de 4 columnas
// aplastada, y la recomendación de servidor alineada con SERVIDOR-3000.md (fotos en S3 y proveedor de correo).
// Uso: P=<proyecto> node pruebas/v1947_capacidad_ui.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8081,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{for(const [w,h] of [[390,844],[1366,768]]){const p=await b.newPage({viewport:{width:w,height:h}});p.on('pageerror',e=>errs.push(e.message));await p.goto('http://127.0.0.1:8081/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
   const r=await p.evaluate(()=>{const ev=__ev,o={};o.h1=ev('volHtml')({vol:{s30:37,s365:37},memoria:'128M',sistema:{}});o.h3=ev('volHtml')({vol:{s30:2900,s365:30000},memoria:'256M',sistema:{}});
     const d=document.createElement('div');d.style.cssText='margin:16px';d.innerHTML=o.h1;document.body.innerHTML='';document.body.appendChild(d);
     const th=d.querySelector('.capv thead'),td=d.querySelector('.capv td[data-l="Estado"]');o.thead=th?getComputedStyle(th).display:'';o.tdBlock=td?getComputedStyle(td).display:'';o.desb=document.documentElement.scrollWidth>innerWidth+1;return o});
   if(w<1000){T(w+'px: la tabla pasa a tarjetas (sin encabezado de 4 columnas)',r.thead==='none'&&r.tdBlock==='block');T(w+'px: nada se sale de la pantalla',!r.desb)}
   else T(w+'px: en computador sigue como tabla',r.thead!=='none');
   if(w===390){T('3.000 servicios al mes: recomienda 4 vCPU · 8 GB y fotos en S3 (o 300 GB)',/4 vCPU · 8 GB de RAM · 80 GB SSD y fotos en S3 \(o disco de 300 GB\)/.test(r.h3));
     T('y avisa del volumen de correo y del proveedor de envío',/600\.000 correos entregados/.test(r.h3)&&/Amazon SES, Brevo o Resend/.test(r.h3));}
   await p.close()}
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
