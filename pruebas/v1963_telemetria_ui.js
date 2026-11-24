// 1.9.63: la telemetría del equipo GPS se ve en el detalle del servicio y en el panel del custodio, con lo que está mal resaltado
// (temperatura fuera del rango en cadena de frío, puerta abierta, combustible bajo, alarma). Uso: P=<proyecto> node pruebas/v1963_telemetria_ui.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{s.writeHead(q.url==='/'?200:404,{'Content-Type':'text/html; charset=utf-8'});s.end(q.url==='/'?'<!doctype html>'+fuente:'')});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8067,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{const p=await b.newPage({viewport:{width:390,height:1000}});p.on('pageerror',e=>errs.push(e.message));await p.route(/cdnjs|tile/,r=>r.abort());await p.goto('http://127.0.0.1:8067/');await p.waitForFunction(()=>typeof window.__ev==='function');
  const r=await p.evaluate(()=>{const st=__ev('st');st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u1';st.perfil={rol:'admin'};st.isOwner=true;st.srvOk=true;st.config={marca:{nombre:'E',tempMin:2,tempMax:8}};
    st.servicios=[{id:'s1',numero:'G',estado:'ruta',inicioRuta:new Date().toISOString(),cliente:'C',origen:'A',destino:'B',placa:'P',frio:'1',escolta:{escId:'e1',nombre:'Y'},gpsVivo:{coords:'10,-66',t:new Date().toISOString(),tel:{ign:true,comb:9,temp:11.5,puerta:true,bat:80,odo:101500,alarma:'sos'}}}];
    st.selId='s1';st.selRep=[];st.view='detalle';__ev('render')(true);const box=document.querySelector('.telv'),txt=box?box.textContent:'',mal=[...document.querySelectorAll('.telv .tchip.mal')].map(x=>x.textContent);
    st.perfil={rol:'escolta',invitado:'h',escoltaId:'e1',documento:'1'};st.isOwner=false;st.myInv={rol:'escolta'};st.view='esc';st.eacc={s1:true};__ev('render')(true);const esc=!!document.querySelector('.ecard .telv');
    return{txt:txt,mal:mal,esc:esc}});
  T('detalle: telemetría con encendido, combustible, temperatura, puerta, batería, km y alarma ('+r.txt+')',/Encendido/.test(r.txt)&&/9 %/.test(r.txt)&&/11.5 °C/.test(r.txt)&&/Puerta abierta/.test(r.txt)&&/80 %/.test(r.txt)&&/101500 km/.test(r.txt)&&/sos/.test(r.txt));
  T('resalta lo que está mal: temperatura fuera de rango, puerta abierta, combustible bajo y alarma ('+r.mal.join(' | ')+')',r.mal.length===4&&r.mal.some(x=>/11.5/.test(x))&&r.mal.some(x=>/Puerta/.test(x))&&r.mal.some(x=>/9 %/.test(x)));
  T('también se ve en el panel del custodio',r.esc);
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
