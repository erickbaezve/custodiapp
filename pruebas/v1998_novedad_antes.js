// 1.9.98: novedades antes de iniciar (web): no sacan el servicio del itinerario; botones «Novedad» (sala) y «Reportar una novedad» (custodio).
// Uso: P=<proyecto> node pruebas/v1998_novedad_antes.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8067,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{const p=await b.newPage({viewport:{width:1280,height:900}});p.on('pageerror',e=>{if(!/reading 'collection'|reading 'doc'/.test(e.message))errs.push(e.message)});
  await p.goto('http://127.0.0.1:8067/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  const r=await p.evaluate(()=>{const f=__ev('estadoTras');
    return{
      esp:f({estado:'programado'},{estado:'cargue',novedadTipo:'Servicio en espera (stand by)'}),
      var:f({estado:'programado'},{estado:'novedad',novedadTipo:'Vehículo varado antes de salir'}),
      carg:f({estado:'cargue'},{estado:'novedad',novedadTipo:'Servicio suspendido'}),
      ini:f({estado:'cargue'},{estado:'ruta',novedadTipo:'Inicio de ruta'}),
      enr:f({estado:'ruta',inicioRuta:'x'},{estado:'detenido',novedadTipo:'Parada para comer'})}});
  T('«en espera» antes de iniciar deja el servicio en cargue (sigue en el itinerario)',r.esp==='cargue');
  T('«varado» antes de iniciar no lo saca del itinerario (sigue programado)',r.var==='programado');
  T('«suspendido» estando en cargue sigue en cargue',r.carg==='cargue');
  T('«Inicio de ruta» sí lo inicia',r.ini==='ruta');
  T('ya en ruta, el estado del reporte manda',r.enr==='detenido');
  const fuente=require('fs').readFileSync(P+'/app/rastreo.html','utf8');
  T('el itinerario tiene el botón «Novedad» (data-repnov)',/data-repnov="'\+esc\(x\.id\)\+'" title="Reporta una novedad antes de iniciar/.test(fuente));
  T('el custodio tiene «Reportar una novedad» antes de iniciar',fuente.includes("Reportar una novedad</button>"));
  T('sin errores de JavaScript'+(errs.length?' → '+errs.join(' | '):''),errs.length===0);
 }catch(e){T('error: '+e.message,false)}finally{await b.close();srv.close();console.log('\n'+ok+'/'+n);process.exit(ok===n?0:1)}})();
