// 1.9.87: en el panel del custodio y del chofer, «Reportes enviados» solo muestra los reportes de sus servicios activos; cuando el
// servicio termina (entregado o ya no está en su lista) sus reportes desaparecen. Uso: P=<proyecto> node pruebas/v1987_reportes_enviados.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const srv=http.createServer((q,s)=>{if(q.url.split('?')[0]==='/app/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end('<!doctype html>'+fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={'));return}s.writeHead(404);s.end('')});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(0,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{const p=await b.newPage({viewport:{width:390,height:900},locale:'es-ES'});p.on('pageerror',e=>errs.push(e.message));await p.route(/cdnjs|tile|openstreetmap|osrm|google|unpkg/,r=>r.abort());
  await p.goto('http://127.0.0.1:'+srv.address().port+'/app/');await p.waitForFunction(()=>typeof window.__ev==='function');
  const r=await p.evaluate(()=>{const st=__ev('st');st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='e1';st.srvOk=true;st.perfil={rol:'escolta',nombre:'Pedro',documento:'1'};st.config={marca:{nombre:'E'}};
    st.servicios=[{id:'act',numero:'ACT-1',estado:'ruta',inicioRuta:'2026-11-25T10:00:00Z',placa:'A1',cliente:'C',origen:'A',destino:'B'},{id:'ent',numero:'ENT-1',estado:'entregado',placa:'B2',cliente:'C',origen:'A',destino:'B'}];
    const mk=(id,sid,u)=>({id:id,servicioId:sid,t:'2026-11-25T11:00:00Z',ubicacion:u,novedadTipo:'Sin novedad',estado:'ruta',rev:'aprobado',placa:'X'});
    st.misProp=[mk('p1','act','LUGAR-ACTIVO'),mk('p2','ent','LUGAR-ENTREGADO'),mk('p3','fuera','LUGAR-TERMINADO')];
    const h=__ev('vEscolta0')();return{act:h.includes('LUGAR-ACTIVO'),ent:h.includes('LUGAR-ENTREGADO'),fue:h.includes('LUGAR-TERMINADO')}});
  T('muestra los reportes del servicio en curso',r.act);
  T('no muestra los de un servicio entregado',!r.ent);
  T('no muestra los de un servicio terminado que ya no está en su lista',!r.fue);
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
