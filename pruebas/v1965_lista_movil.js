// 1.9.65: la vista «en lista» de Camiones (y de las demás bases de datos) en el celular: placa, datos y botones uno debajo del otro,
// a todo el ancho, sin texto letra por letra ni botones fuera de la pantalla. Uso: P=<proyecto> node pruebas/v1965_lista_movil.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{s.writeHead(q.url==='/'?200:404,{'Content-Type':'text/html; charset=utf-8'});s.end(q.url==='/'?'<!doctype html>'+fuente:'')});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8071,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{for(const vista of ['camiones','conductores']){const p=await b.newPage({viewport:{width:412,height:900}});p.on('pageerror',e=>errs.push(e.message));await p.route(/cdnjs|tile/,r=>r.abort());await p.goto('http://127.0.0.1:8071/');await p.waitForFunction(()=>typeof window.__ev==='function');
  const r=await p.evaluate(v=>{const st=__ev('st');st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u';st.perfil={rol:'admin'};st.isOwner=true;st.srvOk=true;st.servicios=[];st.config={marca:{nombre:'E'}};
    st.camiones=[{id:'a',placa:'AA126BA',tipo:'Gandola'},{id:'b',placa:'AB101BD',tipo:'Cava refrigerada'}];st.conductores=[{id:'c',nombre:'Erick Baez',cedula:'123',tel:'+58414',empresa:'Transportes Uno'}];st.uv='list';st.view=v;__ev('render')(true);
    const fil=[...document.querySelectorAll('.tusr tbody tr')],td=fil.length?[...fil[0].children].filter(x=>x.offsetParent):[];const R=x=>x.getBoundingClientRect();
    const solape=td.some((a,i)=>td.some((b,j)=>j>i&&R(a).bottom>R(b).top+1&&R(b).bottom>R(a).top+1&&R(a).right>R(b).left+1&&R(b).right>R(a).left+1));
    const letra=td.some(x=>x.textContent.trim().length>4&&R(x).width<40);const fuera=[...document.querySelectorAll('.tusr .btn')].some(x=>R(x).right>innerWidth+1);
    return{filas:fil.length,solape:solape,letra:letra,fuera:fuera,ancho:document.documentElement.scrollWidth<=innerWidth+1}},vista);
  T(vista+' en lista (412 px): sin datos encimados, sin texto letra por letra y sin botones fuera de la pantalla',r.filas>0&&!r.solape&&!r.letra&&!r.fuera&&r.ancho);await p.close()}
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
