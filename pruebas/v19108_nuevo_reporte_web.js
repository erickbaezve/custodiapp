// 1.9.108 (pedido del dueño): botón universal «Nuevo reporte» en En Ruta y en el Dashboard (como el + de la app):
// pide el servicio (o abre directo si hay uno solo) y abre el reporte de ese servicio. Uso: P=<raíz del proyecto> node pruebas/v19108_nuevo_reporte_web.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8075,'127.0.0.1',r));const b=await chromium.launch();
 try{const p=await b.newPage({viewport:{width:412,height:900}});await p.goto('http://127.0.0.1:8075/');await p.waitForFunction(()=>typeof window.__ev==='function');
  const r=await p.evaluate(()=>{const st=__ev('st');
   st.servicios=[{id:'a',numero:'ADV-1',cliente:'Aceites',origen:'VRS',destino:'SAT',estado:'ruta'},{id:'b',numero:'ADV-2',cliente:'Lácteos',origen:'CUC',destino:'PAM',estado:'programado'},{id:'c',numero:'ADV-3',cliente:'X',origen:'A',destino:'B',estado:'entregado'}];
   const L=__ev('repPickLista')().map(x=>x.id).join(',');st.modal='repPick';const h=__ev('repPickHtml')();st.modal=null;
   st.servicios=[];const vac=__ev('repPickHtml')();return {L,h,vac}});
  T('la lista para elegir trae los servicios en ruta y programados, no los entregados ('+r.L+')',r.L==='a,b');
  T('la ventana pregunta «¿De qué servicio?» y muestra guía, cliente y ruta',/¿De qué servicio\?/.test(r.h)&&/data-rpick="a"/.test(r.h)&&/ADV-2/.test(r.h)&&/VRS → SAT/.test(r.h)&&!/ADV-3/.test(r.h));
  T('sin servicios lo dice claro',/No hay servicios en ruta ni programados/.test(r.vac));
  const src=fs.readFileSync(P+'/app/rastreo.html','utf8');
  T('En Ruta y Dashboard tienen «Nuevo reporte» junto a «Nuevo servicio»',(src.match(/id="nuevoRep">'\+svgI\("pin",16\)\+' Nuevo reporte<\/button><button class="btn primary" data-go="nuevo">/g)||[]).length===2);
  T('con un solo servicio abre su reporte directo; al elegir uno, abre el reporte de ese servicio',/if\(t\.id==="nuevoRep"\)\{var Lp=repPickLista\(\);if\(Lp\.length===1\)/.test(src)&&/if\(t\.dataset\.rpick\)\{st\.modal=null;t\.dataset\.rep=t\.dataset\.rpick\}/.test(src));
 }catch(e){console.error(e);T('sin errores',false)}finally{await b.close();srv.close()}
 console.log('\n'+ok+'/'+n);process.exit(ok===n?0:1)})();
