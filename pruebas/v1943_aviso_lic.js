// 1.9.43: el aviso de suscripción (barra fija abajo, 2 líneas en el celular) no debe tapar el final de la pantalla ni la barra
// de navegación: la barra mide su alto (--lich) y la página deja ese espacio. Uso: P=<proyecto> node pruebas/v1943_aviso_lic.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const off=fs.readFileSync(P+'/servidor/rcc-offline.js','utf8');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8083,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 // el código real que arma la barra (rcc-offline.js) se ejecuta aparte con un aviso de prueba
 const m=off.match(/function licencia\(L\) \{[\s\S]*?\n  \}\n/);T('se encontró la función que arma el aviso',!!m);
 try{for(const [w,h] of [[390,844],[768,1024],[1366,768]]){const p=await b.newPage({viewport:{width:w,height:h}});p.on('pageerror',e=>errs.push(e.message));await p.goto('http://127.0.0.1:8083/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
   const r=await p.evaluate((fn)=>{const st=__ev('st');st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u1';st.perfil={rol:'admin'};st.isOwner=true;st.canEdit=true;
     st.servicios=Array.from({length:14},(_,i)=>({id:'s'+i,numero:'EJ-26'+(10+i),estado:'ruta',cliente:'Cliente '+i,origen:'Barcelona',destino:'Puerto La Cruz',placa:'P'+i,inicioRuta:new Date().toISOString()}));st.view='servicios';__ev('render')(true);document.querySelector('main').insertAdjacentHTML('beforeend','<div style="height:1800px"></div>');
     const esc=s=>String(s).replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'})[c]),notify=()=>{};
     eval(fn+';licencia({estado:"aviso",aviso:"Su suscripción vence el 27/11/2026 (en 5 día(s)). Recuerde realizar el pago."})');
     return new Promise(res=>setTimeout(()=>{window.scrollTo(0,document.documentElement.scrollHeight);setTimeout(()=>{const bar=document.getElementById('rcc-lic'),bt=bar.getBoundingClientRect().top;
       const fijos=[...document.querySelectorAll('body *')].filter(e=>{const cs=getComputedStyle(e);if(cs.position!=='fixed'||e===bar||bar.contains(e))return false;const q=e.getBoundingClientRect();return q.height>0&&q.bottom>innerHeight-200&&q.top>innerHeight/2&&q.width>innerWidth*.3});
       const tope=Math.min(bt,...fijos.map(e=>e.getBoundingClientRect().top));
       const cand=[...document.querySelectorAll('main *, footer *')].filter(e=>e.getBoundingClientRect().height>0&&!e.children.length);const ult=cand.sort((x,y)=>x.getBoundingClientRect().bottom-y.getBoundingClientRect().bottom).pop();
       const fin=ult?ult.getBoundingClientRect().bottom:0;
       const navs=fijos.map(e=>e.getBoundingClientRect()).filter(q=>q.bottom>bt+1);
       res({bc:document.body.className,fx:fijos.map(e=>e.tagName+'.'+e.className+' '+Math.round(e.getBoundingClientRect().top)+'-'+Math.round(e.getBoundingClientRect().bottom)+' '+getComputedStyle(e).bottom),bt:Math.round(bt),lich:getComputedStyle(document.body).getPropertyValue('--lich').trim(),barH:Math.round(bar.offsetHeight),fin:Math.round(fin),tope:Math.round(tope),navTapada:navs.length})},250)},400))},m[0]);
   T(w+'px: la barra informa su alto ('+r.lich+' = '+r.barH+' px)',r.lich===r.barH+'px');
   T(w+'px: al bajar del todo, lo último de la página queda visible encima del aviso y de la barra de navegación ('+r.fin+' ≤ '+r.tope+')',r.fin>0&&r.fin<=r.tope+1);
   T(w+'px: el aviso no tapa la barra de navegación',r.navTapada===0||(console.log(r.fx,r.bt,r.bc),false));
   await p.close()}
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
