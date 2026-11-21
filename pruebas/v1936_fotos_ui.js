// 1.9.36: la app ya no sella la foto en el teléfono: envía con ella los datos del momento (servicio, ubicación de la toma o del reporte,
// precisión, hora de la toma, evento y canal) y el servidor la sella igual para todos. Uso: P=<proyecto> node pruebas/v1936_fotos_ui.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8085,'127.0.0.1',r));const b=await chromium.launch();
 try{const p=await b.newPage();const errs=[];p.on('pageerror',e=>errs.push(e.message));await p.goto('http://127.0.0.1:8085/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  const r=await p.evaluate(()=>{const fm=__ev('fotoMeta');
    const a=fm({pos:{lat:10.123456789,lon:-67.5,acc:11.6},t:1700000000000},{id:'s1',numero:'G1'},{novedadTipo:'Alcabala o control',novedad:'Revisión'});
    const b=fm({t:1700000000000},{id:'s2'},{coords:'10.2, -66.9',novedadTipo:'Sin novedad'});
    const c=fm({},{numero:'NUEVO-1',placa:'AB1',cliente:'Cli'},null);return {a,b,c,canal:__ev('canalApp')()}});
  T('con la ubicación de la toma: servicio, coordenadas, precisión, hora y evento',r.a.sid==='s1'&&r.a.lat===10.123457&&r.a.lon===-67.5&&r.a.acc===12&&r.a.t===1700000000000&&r.a.evento==='Alcabala o control: Revisión');
  T('sin ubicación de la toma usa la del reporte',r.b.lat===10.2&&r.b.lon===-66.9&&!r.b.acc&&r.b.evento==='Sin novedad');
  T('servicio nuevo (sin id): guía, placa y cliente',r.c.guia==='NUEVO-1'&&r.c.placa==='AB1'&&r.c.cliente==='Cli'&&!r.c.sid&&typeof r.c.t==='number');
  T('canal: «la web» en el navegador',r.canal==='la web'&&r.a.canal==='la web');
  const off=fs.readFileSync(P+'/servidor/rcc-offline.js','utf8');
  T('la cola de fotos de la app guarda los datos y los envía como «sello»',/upload: function \(blob, carpeta, meta\)/.test(off)&&/fd\.append\("sello", JSON\.stringify\(o\.meta\)\)/.test(off));
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
