// 1.9.95: en «En Ruta», el servicio con un reporte del custodio por aprobar sube al primer lugar y lleva la marca «Por aprobar».
// Uso: P=<proyecto> node pruebas/v1995_pend_primero.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8065,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{const p=await b.newPage({viewport:{width:1280,height:900}});p.on('pageerror',e=>{if(!/reading 'collection'|reading 'doc'/.test(e.message))errs.push(e.message)});
  await p.goto('http://127.0.0.1:8065/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  const r=await p.evaluate(()=>{const st=__ev('st');const L=[{id:'a',numero:'A'},{id:'b',numero:'B'},{id:'c',numero:'C'}];
    st.pend={u1:[{servicioId:'c',t:'2026-11-28T10:00:00Z'}],u2:[{servicioId:'b',t:'2026-11-28T09:00:00Z'}]};
    return{orden:__ev('srvPendPrimero')(L).map(x=>x.id).join(''),sin:__ev('srvPendPrimero')(L.slice(0,1)).map(x=>x.id).join(''),marca:__ev('srvTienePend')('c')&&!__ev('srvTienePend')('a')}});
  T('los servicios con reporte por aprobar van primero, el que más espera antes ('+r.orden+')',r.orden==='bca');
  T('sin reportes pendientes el orden no cambia',r.sin==='a');
  T('marca «Por aprobar» solo en el servicio con pendiente',r.marca);
  T('sin errores de JavaScript'+(errs.length?' → '+errs.join(' | '):''),errs.length===0);
 }catch(e){T('error: '+e.message,false)}finally{await b.close();srv.close();console.log('\n'+ok+'/'+n);process.exit(ok===n?0:1)}})();
