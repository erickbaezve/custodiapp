// 1.9.53: el teclado del teléfono no se cierra solo. Un redibujo de fondo (sincronización, GPS, avisos) no reemplaza el campo donde
// la persona está escribiendo: desde que toca el campo, con pausas de más de 3 s y también fuera de formularios (buscadores, chats,
// ventanas). Lo que causa la propia persona (filtrar al escribir, tocar un botón) se ve al instante. Uso: P=<proyecto> node pruebas/v1953_teclado.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end('<!doctype html>'+fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8057,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{const ctx=await b.newContext({viewport:{width:390,height:844},hasTouch:true,isMobile:true});const p=await ctx.newPage();p.on('pageerror',e=>errs.push(e.message));
  await p.route(/cdnjs|tile|nominatim|osrm|google/,r=>r.abort());
  await p.goto('http://127.0.0.1:8057/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  T('el teléfono de la prueba es táctil',await p.evaluate(()=>matchMedia('(pointer:coarse)').matches));
  await p.evaluate(()=>{const st=__ev('st');st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u1';st.perfil={rol:'admin',nombre:'C'};st.isOwner=true;st.canEdit=true;st.srvOk=true;st.config={marca:{nombre:'E'}};
    st.servicios=[{id:'s1',numero:'TK-1',cliente:'Aceites del Valle',origen:'Caracas',destino:'Valencia',estado:'programado',placa:'AA1'},{id:'s2',numero:'TK-2',cliente:'Cementos',origen:'Caracas',destino:'Maracay',estado:'programado',placa:'BB2'}];st.view='dashboard';st.modal='gs';__ev('render')(true)});
  const fondo=()=>p.evaluate(()=>{const a=document.activeElement;window.__mismo=a;__ev('render')();return a&&a.id});
  const sigue=()=>p.evaluate(()=>{const a=document.activeElement;return!!a&&a===window.__mismo&&a.isConnected});
  // 1) toca el campo (fuera de un formulario) y no escribe todavía
  await p.tap('#gs_q');await p.waitForTimeout(400);const id=await fondo();
  T('tocar el buscador y esperar: un redibujo de fondo no le quita el campo ('+id+')',id==='gs_q'&&await sigue());
  // 2) escribe, pausa más de 3 s, llega un redibujo
  await p.keyboard.type('TK');await p.waitForTimeout(3500);await fondo();
  T('pausa de más de 3 s escribiendo: sigue en el mismo campo',await sigue());
  // 3) lo que escribe la persona filtra al instante (su propio redibujo pasa)
  await p.keyboard.type('-2');await p.waitForTimeout(300);
  const r=await p.evaluate(()=>({q:__ev('st').gsQ,res:[...document.querySelectorAll('[data-gs]')].map(e=>e.dataset.gs).join(','),foco:document.activeElement&&document.activeElement.id,val:(document.getElementById('gs_q')||{}).value}));
  T('al escribir, la búsqueda filtra al instante y sigue escribiendo ('+r.res+')',r.res==='s2'&&r.foco==='gs_q'&&r.val==='TK-2');
  // 4) el redibujo de fondo que esperó se hace al salir del campo
  await p.evaluate(()=>{__ev('st').servicios[1].cliente='Cementos Nuevos';__ev('render')()});
  const antes=await p.evaluate(()=>/Cementos Nuevos/.test(document.body.textContent));
  await p.evaluate(()=>document.activeElement.blur());await p.waitForTimeout(300);
  T('lo que llegó mientras escribía se muestra al salir del campo',!antes&&await p.evaluate(()=>/Cementos Nuevos/.test(document.body.textContent)));
  // 5) en un formulario: mismo comportamiento
  await p.evaluate(()=>{const st=__ev('st');st.modal=null;__ev('editSrv')('s1')});await p.waitForTimeout(200);
  await p.evaluate(()=>{const f=document.querySelector('.fsa[data-fk="srv_Punto"]');if(f&&!f.classList.contains('open'))f.querySelector('.fsa-h').click()});
  await p.tap('#s_destinoDir');await p.keyboard.type('Galpón');await p.waitForTimeout(3500);await fondo();
  T('en el formulario del servicio, con pausa: sigue en el campo',await sigue());
  // 6) más de 20 s sin tocar nada: ya no se retiene
  await p.evaluate(()=>{__ev('TECLEO').t=Date.now()-21000;__ev('TECLEO').acc=0});
  T('más de 20 s sin escribir: la pantalla se actualiza',await p.evaluate(()=>!__ev('escribiendo')()));
  // 7) respuesta a una acción propia (buscar la dirección con Enter) se muestra aunque siga en el campo
  await p.evaluate(()=>{__ev('TECLEO').acc=Date.now()});T('justo después de una acción propia, la respuesta se muestra',await p.evaluate(()=>!__ev('escribiendo')()));
  await ctx.close();
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
