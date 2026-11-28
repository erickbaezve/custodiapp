// 1.9.55: panel del custodio y chofer ordenado (ruta y cliente arriba, guía con código de barras y precintos, botones por orden y según
// el momento), segundo chofer (formulario, guardar, mostrar y verlo en su app), tarjeta de la sala sin montarse y listas que no se cortan.
// Uso: P=<proyecto> node pruebas/v1955_custodio.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{s.writeHead(q.url==='/'?200:404,{'Content-Type':'text/html; charset=utf-8'});s.end(q.url==='/'?'<!doctype html>'+fuente:'')});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8049,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{for(const w of [390,1024]){const p=await b.newPage({viewport:{width:w,height:1200}});p.on('pageerror',e=>errs.push(e.message));await p.route(/cdnjs|tile|nominatim|osrm/,r=>r.abort());
  await p.goto('http://127.0.0.1:8049/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  const fase=async(est,extra)=>p.evaluate(([est,extra])=>{const st=__ev('st');st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u9';st.perfil=Object.assign({rol:'escolta',invitado:'h',escoltaId:'e1',documento:'1',nombre:'Cust'},extra.perfil||{});st.myInv={rol:'escolta'};st.srvOk=true;st.config={marca:{nombre:'Empresa',tel:'0212'}};st.misProp=extra.prop||[];
    st.servicios=[{id:'s1',numero:'ADV-1',estado:est,inicioRuta:est==='ruta'?new Date().toISOString():null,cliente:'Aceites del Valle',origen:'Caracas',destino:'Valencia',placa:'AA1',precintos:['P1','P2'],origenCoords:'10.4,-66.9',conductor:{nombre:'Chofer Uno',conId:'c1'},conductor2:{nombre:'Chofer Dos',conId:'c2'},escolta:{escId:'e1',nombre:'Cust'}}];
    st.view='esc';st.eacc={s1:true};__ev('render')(true);const card=document.querySelector('.ecard');if(!card)return{no:1};const R=e=>e.getBoundingClientRect(),rt=R(card.querySelector('.ecr')),cl=R(card.querySelector('.sroute .emp')),ch=R(card.querySelector('.sroute .iata')),gb=card.querySelector('.gbloque'),cv=R(card.querySelector('.card-b')),pr=[...card.querySelectorAll('.eprec .seal')];
    const btn=[...card.querySelectorAll('.eact .btn')],cols=new Set(btn.map(e=>Math.round(R(e).left))).size,sc=document.querySelector('.card.sala'),h=[...document.querySelectorAll('h2')].find(e=>/Servicios en ruta/.test(e.textContent));
    return{b:btn.map(e=>e.textContent.trim()),cols:cols,mismoNivel:w=>Math.abs(rt.top-cl.top)<30,niv:Math.abs(rt.top-cl.top),der:cl.left>rt.left,barras:card.querySelectorAll('.eguia svg rect').length,prec:card.querySelectorAll('.eprec .seal').length,
      crew:[...card.querySelectorAll('.ecrew .fcont .lbl')].map(e=>e.textContent),lineas:[...card.querySelectorAll('.ecrew .fcont')].slice(1).every(e=>Math.abs(R(e).width-R(card.querySelector('.ecrew .v')).width)<2),
      guiaAncho:Math.round(R(gb).width)/Math.round(cv.width),precFila:Math.round(R(pr[pr.length-1]).right-R(pr[0]).left)/Math.round(cv.width),cliFila:Math.abs((cl.top+cl.bottom)/2-(ch.top+ch.bottom)/2),banda:getComputedStyle(card.querySelector('.gband')).backgroundColor,borde:getComputedStyle(gb).borderTopWidth,sala:sc?getComputedStyle(sc).position:'',solapa:sc&&h?R(sc).bottom>R(h).top+1:false,desb:document.documentElement.scrollWidth>innerWidth+1}},[est,extra||{}]);
  let r=await fase('programado');
  T(w+'px antes de llegar al origen: «Navegar a la salida» primero y «Ya estoy en el punto de salida»; sin «Navegar al destino» ni «Registrar entrega»',r.b[0]==='Navegar a la salida'&&/Ya estoy en el punto de salida/.test(r.b[1])&&!r.b.some(x=>/Navegar al destino|Registrar entrega/.test(x)));
  r=await fase('cargue');T(w+'px ya en el origen (en cargue): sin «Navegar a la salida» ni «Ya estoy…»; lo primero es el reporte de inicio',!r.b.some(x=>/Navegar a la salida|Ya estoy/.test(x))&&/Iniciar ruta/.test(r.b[0])); // 1.9.98: el botón se llama «Iniciar ruta» (misma secuencia que la app)
  r=await fase('programado',{prop:[{servicioId:'s1',novedadTipo:'En el punto de salida, esperando la carga',rev:'pendiente'}]});T(w+'px avisó que está en el origen (pendiente de aprobar): tampoco «Navegar a la salida»',!r.b.some(x=>/Navegar a la salida/.test(x)));
  r=await fase('ruta');T(w+'px en ruta: «Navegar al destino» primero, luego reporte y entrega',r.b[0]==='Navegar al destino'&&r.b[1]==='Enviar reporte'&&/Registrar entrega/.test(r.b[2])&&!r.b.some(x=>/Navegar a la salida/.test(x)));
  T(w+'px botones: '+(w<700?'una columna':'dos columnas')+' ('+r.cols+')',w<700?r.cols===1:r.cols===2);
  T(w+'px arriba la ruta y el cliente'+(w<700?'':' al mismo nivel, el cliente a la derecha')+' ('+r.niv+')',w<700||r.niv<30&&r.der);
  T(w+'px el cliente va al lado de la ruta, en la misma fila ('+r.cliFila+')',r.cliFila<14);
  T(w+'px guía sin borde ni franja negra ('+r.banda+', '+r.borde+')',r.borde==='0px'&&/rgba\(0, 0, 0, 0\)|transparent/.test(r.banda));
  if(w<700)T(w+'px guía y precintos a todo el ancho ('+r.guiaAncho.toFixed(2)+', '+r.precFila.toFixed(2)+')',r.guiaAncho>0.85&&r.precFila>0.85);
  T(w+'px guía con código de barras y los 2 precintos',r.barras>20&&r.prec===2);
  T(w+'px se ven los 2 choferes ('+r.crew.join(', ')+'), con líneas divisorias a todo el ancho',r.crew.includes('Chofer 1')&&r.crew.includes('Chofer 2')&&r.lineas);
  T(w+'px la tarjeta de la sala no se monta sobre «Servicios en ruta»',r.sala!=='sticky'&&!r.solapa);
  r=await fase('ruta',{perfil:{chofer:true,escoltaId:'c2'}});T(w+'px el segundo chofer ve el servicio en su app',!r.no);
  T(w+'px sin desborde',!r.desb);await p.close()}
  // formulario: segundo chofer
  const p=await b.newPage({viewport:{width:390,height:900}});p.on('pageerror',e=>errs.push(e.message));await p.route(/cdnjs|tile|nominatim|osrm/,r=>r.abort());await p.goto('http://127.0.0.1:8049/');await p.waitForFunction(()=>typeof window.__ev==='function');
  const f=await p.evaluate(()=>{const st=__ev('st');window.__g=[];const doc=pth=>({update:b=>{window.__g.push([pth,b]);return Promise.resolve()},set:b=>{window.__g.push([pth,b]);return Promise.resolve()},get:()=>Promise.resolve({exists:false,data:()=>({})})});st.db={doc:doc,collection:c=>({doc:()=>doc(c+'/n')})};
    st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u1';st.perfil={rol:'admin'};st.isOwner=true;st.canEdit=true;st.srvOk=true;st.conductores=[{id:'c1',nombre:'Chofer Uno',cedula:'1',activo:true},{id:'c2',nombre:'Chofer Dos',cedula:'2',tel:'0414',activo:true}];
    st.servicios=[{id:'s1',numero:'ADV-1',estado:'programado',cliente:'C',origen:'Caracas',destino:'Valencia',placa:'AA1',marca:'M',conductor:{nombre:'Chofer Uno',conId:'c1'},escolta:{escId:'e1',nombre:'Cust'},precintos:['P1']}];
    __ev('editSrv')('s1');const btn=!!document.querySelector('[data-con2="1"]');st.d.srv.con2On=true;__ev('render')(true);const pk=!!document.querySelector('[id^="s_con2"],[data-pk="s_con2"]');__ev('PKS').s_con2('c2');const sel=st.d.srv.c2_nombre;__ev('saveSrv')();
    return new Promise(r=>setTimeout(()=>{const g=window.__g.filter(x=>x[0]==='servicios/s1').pop();r({btn:btn,pk:pk,sel:sel,c2:g&&g[1].conductor2})},400))});
  T('formulario: «+ Agregar segundo chofer», buscador y selección',f.btn&&f.pk&&f.sel==='Chofer Dos');
  T('al guardar queda el segundo chofer en el servicio',!!f.c2&&f.c2.conId==='c2'&&f.c2.nombre==='Chofer Dos');
  T('las listas desplegables del formulario no se cortan (sin recorte en las secciones)',await p.evaluate(()=>{const s=document.querySelector('.fsa');return!s||getComputedStyle(s).overflow==='visible'}));
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
