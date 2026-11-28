// 1.9.96: orden de los reportes del custodio o chofer: 1.º «En el punto de salida, esperando la carga», 2.º «Inicio de ruta», después los normales.
// Uso: P=<proyecto> node pruebas/v1996_orden_reportes.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8066,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{const p=await b.newPage({viewport:{width:1280,height:900}});p.on('pageerror',e=>{if(!/reading 'collection'|reading 'doc'/.test(e.message))errs.push(e.message)});
  await p.goto('http://127.0.0.1:8066/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  const r=await p.evaluate(()=>{const st=__ev('st'),toca=__ev('repToca');const E='En el punto de salida, esperando la carga';
    st.preview='escolta';st.misProp=[];
    const a=toca({id:'s1',estado:'programado'});
    st.misProp=[{servicioId:'s1',novedadTipo:E,rev:'pendiente'}];const b2=toca({id:'s1',estado:'programado'});
    st.misProp=[{servicioId:'s1',novedadTipo:E,rev:'rechazado'}];const c=toca({id:'s1',estado:'programado'});
    const d=toca({id:'s1',estado:'cargue'});const e=toca({id:'s1',estado:'ruta',inicioRuta:'2026-11-28T10:00:00Z'});
    st.preview=null;st.perfil={rol:'operador'};const f=toca({id:'s1',estado:'programado'});
    return{a:a&&a[0],a2:a&&a[1],b:b2&&b2[0],c:c&&c[0],d:d&&d[0],e:e,f:f&&f[0],esc:true}});
  T('1.º reporte del custodio: «En el punto de salida» en cargue',r.a==='En el punto de salida, esperando la carga'&&r.a2==='cargue');
  T('ya avisó que está en la salida: el 2.º es «Inicio de ruta»',r.b==='Inicio de ruta');
  T('si la sala rechazó el aviso de salida, vuelve a pedirlo',r.c==='En el punto de salida, esperando la carga');
  T('servicio en cargue: «Inicio de ruta»',r.d==='Inicio de ruta');
  T('ya en ruta: sin novedad impuesta',r.e===null);
  T('la sala (operador) no tiene el paso previo: «Inicio de ruta»',r.f==='Inicio de ruta');
  T('sin errores de JavaScript'+(errs.length?' → '+errs.join(' | '):''),errs.length===0);
 }catch(e){T('error: '+e.message,false)}finally{await b.close();srv.close();console.log('\n'+ok+'/'+n);process.exit(ok===n?0:1)}})();
