// 1.9.23: (1) en el teléfono, escribir en un formulario no cierra el teclado: el redibujo espera a que la persona deje de escribir;
// (2) el ingreso no vuelve al usuario mientras se espera el código de verificación; (3) el aviso de documentos vencidos de una salida
// no se monta sobre los botones. Uso: P=<raíz del proyecto> node pruebas/v1923_teclado_ingreso.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium,devices}=require('playwright');await new Promise(r=>srv.listen(8071,'127.0.0.1',r));const b=await chromium.launch();
 try{const c=await b.newContext({...devices['Pixel 7']});const p=await c.newPage();const errs=[];p.on('pageerror',e=>errs.push(e.message));await p.goto('http://127.0.0.1:8071/');await p.waitForFunction(()=>typeof window.__ev==='function');
  await p.evaluate(()=>{const st=__ev('st');st.fsa={};st.servicios=[{id:'s1',numero:'G1',estado:'ruta',inicioRuta:new Date().toISOString(),placa:'A',cliente:'X',origen:'A',destino:'B',conductor:{},correos:[]}];st.selId='s1';st.showUbi=true;st.d.ubi={sid:'s1'};__ev('render')()});
  const el0=await p.$('#u_nov');await p.focus('#u_nov');await p.keyboard.type('Pinchazo en la vía',{delay:20});
  const r=await p.evaluate(()=>{const antes=document.getElementById('u_nov');__ev('render')();const despues=document.getElementById('u_nov');return {mismo:antes===despues,foco:document.activeElement===despues,pend:__ev('TECLEO').pend}});
  T('mientras escribe, una sincronización no redibuja (el teclado no se cierra)',r.mismo&&r.foco&&r.pend);
  await p.evaluate(()=>{__ev('TECLEO').t=Date.now()-21000});await p.waitForTimeout(2000); /* 1.9.53: la espera es de 20 s (pausas al escribir) */
  T('cuando deja de escribir (20 s), la pantalla se pone al día sola',await p.evaluate(()=>__ev('TECLEO').pend===false));
  T('lo escrito se conserva',(await p.evaluate(()=>document.getElementById('u_nov').value))==='Pinchazo en la vía');
  const off=fs.readFileSync(P+'/servidor/rcc-offline.js','utf8');
  T('el ingreso no se reinicia si ya está en pantalla (esperando el código)',/function pedirIngreso\(vencida\) \{\s*\/\*[\s\S]*?\*\/\s*if \(document\.getElementById\("rcc-login"\)\) return;/.test(off));
  const src=fs.readFileSync(P+'/app/rastreo.html','utf8');
  T('el aviso de documentos vencidos va en su propia línea, máximo 2, sin montarse en los botones',/\.venc-ini\{display:block;white-space:normal;overflow-wrap:anywhere/.test(src)&&/-webkit-line-clamp:2/.test(src));
  T('sin errores de JavaScript'+(errs[0]?' ('+errs[0]+')':''),errs.length===0);
 }finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})().catch(e=>{console.log('ERROR '+(e.stack||e));try{srv.close()}catch(x){}console.log(`\n${ok}/${n+1}`);process.exit(1)});
