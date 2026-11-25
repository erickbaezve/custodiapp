// 1.9.38: código de barras de la guía (pantalla y PDF), botón «Aviso de vía» naranja y a lo ancho cuando va solo en su fila (servicio
// programado), y cédula repetida de custodio o chofer con mensaje claro. Uso: P=<proyecto> node pruebas/v1938_ui.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
// lector Code 128 B a partir de los anchos de barra del SVG (para comprobar que el código se puede leer)
function leer128(svg,tabla){const R=[...svg.matchAll(/<rect x="(\d+)" y="0" width="(\d)"/g)].map(m=>[+m[1],+m[2]]);const W=[];let x=10;for(const [rx,w] of R){if(rx>x)W.push(rx-x);W.push(w);x=rx+w}
  const sym=[];for(let i=0;i<W.length;){const k=sym.length===0||i+7>=W.length&&W.length-i===7?(W.length-i===7?7:6):6;sym.push(W.slice(i,i+k).join(''));i+=k}
  const idx=sym.map(p=>tabla.indexOf(p));if(idx[0]!==104||idx[idx.length-1]!==106)return null;const d=idx.slice(1,-2);let sum=104;d.forEach((v,i)=>sum+=v*(i+1));if(sum%103!==idx[idx.length-2])return null;return d.map(v=>String.fromCharCode(v+32)).join('')}
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8086,'127.0.0.1',r));const b=await chromium.launch();
 try{const p=await b.newPage({viewport:{width:390,height:844}});const errs=[];p.on('pageerror',e=>errs.push(e.message));await p.goto('http://127.0.0.1:8086/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  const r=await p.evaluate(()=>{const ev=__ev,s={id:'s1',numero:'GV-10452',estado:'ruta',cliente:'C',origen:'A',destino:'B',placa:'P1',inicioRuta:new Date().toISOString()};
    return {svg:ev('barrasSvg')('GV-10452',40),tabla:ev('C128'),inf:ev('informeHtml')(s,[]),cum:ev('cumplidoHtml')(Object.assign({},s,{estado:'entregado',entregadoEn:new Date().toISOString()}),[])}});
  T('el código de barras de la guía se lee como «GV-10452» (Code 128 con su dígito de control)',leer128(r.svg,r.tabla)==='GV-10452');
  T('va en el informe y en el cumplido en PDF, arriba del número de guía',/<div class="irot"><div class="ibarras"><svg class="barras"[^]*?<b><small>GUÍA<\/small> GV-10452<\/b>/.test(r.inf)&&/<div class="irot"><div class="ibarras"><svg class="barras"/.test(r.cum));
  // detalle: servicio programado (sin «Ver en el mapa») → «Aviso de vía» ocupa todo el ancho y es naranja
  const d=await p.evaluate(()=>{const st=__ev('st');st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u1';st.perfil={rol:'admin'};st.isOwner=true;st.canEdit=true;
    st.servicios=[{id:'s1',numero:'GV-10452',estado:'programado',cliente:'C',origen:'Villa Del Rosario',destino:'San Antonio',placa:'P1',conductor:{nombre:'X'},escolta:{nombre:'Y'}}];st.selId='s1';st.view='detalle';st.selRep=[];__ev('render')(true);
    const a=document.getElementById('openAviso'),g=a&&a.parentElement,cs=a&&getComputedStyle(a);return {hay:!!a,ancho:a?a.getBoundingClientRect().width:0,fila:g?g.getBoundingClientRect().width:0,color:cs?cs.backgroundColor:'',barras:!!document.querySelector('.dbarras svg')}});
  T('servicio programado: «Aviso de vía» ocupa todo el ancho en el celular ('+Math.round(d.ancho)+' de '+Math.round(d.fila)+' px)',d.hay&&d.ancho>=d.fila-2);
  T('«Aviso de vía» es naranja ('+d.color+')',d.color==='rgb(217, 115, 13)');
  T('el detalle muestra el código de barras junto a la guía',d.barras);
  const d2=await p.evaluate(()=>{const st=__ev('st');st.servicios[0].estado='ruta';st.servicios[0].inicioRuta=new Date().toISOString();__ev('render')(true);const a=document.getElementById('openAviso');return {ancho:a.getBoundingClientRect().width,fila:a.parentElement.getBoundingClientRect().width}});
  /* 1.9.84: en ruta, junto a «Ver en el mapa» va «🅿 Paradas»; «Aviso de vía» queda a todo el ancho y naranja */
  const d3=await p.evaluate(()=>{const m=document.querySelector('[data-vmapa]'),q=document.querySelector('[data-spar]');return m&&q?Math.abs(m.getBoundingClientRect().top-q.getBoundingClientRect().top):-1});
  T('en ruta: «Ver en el mapa» y «🅿 Paradas» en la misma fila; «Aviso de vía» a todo el ancho',d3>=0&&d3<2&&d2.ancho>=d2.fila-2);
  // cédula repetida
  const c=await p.evaluate(()=>{const st=__ev('st');st.db={doc:()=>({update:()=>Promise.resolve(),set:()=>Promise.resolve()}),collection:()=>({doc:()=>({set:()=>Promise.resolve(),id:'n'})})};
    st.escoltas=[{id:'e1',nombre:'Ana Pérez',cedula:'V-12.345.678'}];st.conductores=[{id:'c1',nombre:'Luis Gómez',cedula:'9.876.543'}];
    st.d.esc={nombre:'Otro',cedula:'12345678',tel:'04141234567'};st.err='';__ev('saveEsc')();const e1=st.err;
    st.d.con={nombre:'Otro',cedula:'V9876543',tel:'04141234567'};st.err='';__ev('saveCon')();const e2=st.err;
    st.d.esc={nombre:'Luis Gómez',cedula:'9876543',tel:'04141234567'};st.err='';st.busy=false;__ev('saveEsc')();const e3=st.err;return {e1,e2,e3}});
  T('custodio con una cédula ya registrada (con otro formato): error claro',/Ya existe un custodio con la cédula V-12\.345\.678: Ana Pérez/.test(c.e1));
  T('chofer con una cédula ya registrada: error claro',/Ya existe un chofer con la cédula 9\.876\.543: Luis Gómez/.test(c.e2));
  T('la misma persona sí puede ser custodio y chofer',!/Ya existe/.test(c.e3||''));
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
