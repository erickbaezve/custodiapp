// 1.9.80: pantalla «Correos del sistema» (coordinador): lista por grupos, activar/desactivar, copias, textos por idioma con variables,
// vista previa con el borrador (Claro/Oscuro), diseño Tarjetas/Franja/Minimalista y color; guarda en config/general → correosTx y correosDis
// sin tocar config/general.correos (la lista de correos de destino). Uso: P=<proyecto> node pruebas/v1980_correos_ui.js
const fs=require('fs'),http=require('http'),path=require('path'),{execFileSync}=require('child_process');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const CAT=JSON.parse(execFileSync('php',['-r','require "lib/correos_editables.php"; echo json_encode(ce_catalogo_publico(), JSON_UNESCAPED_UNICODE);'],{cwd:P+'/servidor'}).toString());
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{s.writeHead(q.url==='/'?200:404,{'Content-Type':'text/html; charset=utf-8'});s.end(q.url==='/'?'<!doctype html>'+fuente:'')});
const C=(p,q)=>p.evaluate(q=>{document.querySelectorAll('.mbg').forEach(e=>e.remove());document.querySelector(q).click()},q);
const F=(p,q,v)=>p.evaluate(([q,v])=>{const e=document.querySelector(q);e.focus();e.value=v;e.dispatchEvent(new Event('input',{bubbles:true}))},[q,v]);
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(0,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{for(const w of [390,1280]){const p=await b.newPage({viewport:{width:w,height:900},locale:'es-ES'});p.on('pageerror',e=>errs.push(e.message));await p.route(/cdnjs|tile|openstreetmap|osrm|google/,r=>r.abort());
  await p.goto('http://127.0.0.1:'+srv.address().port+'/');await p.waitForFunction(()=>typeof window.__ev==='function');
  await p.evaluate(CAT=>{window.__llam=[];window.claude=window.claude||{};window.claude.llamar=(a,d)=>{window.__llam.push([a,d]);return a==='correos_catalogo'?Promise.resolve({correos:CAT}):a==='correos_vista'?Promise.resolve({asunto:'Asunto de prueba',html:'<style data-oscuro="1">@media (prefers-color-scheme:dark){.dkb0{background:#16202b!important}}</style><p>ok</p>'}):Promise.resolve({ok:true})};
   const st=__ev('st');__ev('SA=function(){return true}');st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u1';st.srvOk=true;st.perfil={rol:'admin',nombre:'Coord',consentimiento:{v:'1'}};st.isOwner=true;st.canEdit=true;
   st.config={marca:{nombre:'Empresa'},correos:['lista@x.com'],correosTx:{critico:{cc:['jefe@x.com']}}};
   st.db={doc:()=>({set:x=>{window.__set=x;return Promise.resolve()},get:()=>Promise.resolve({exists:false,data:()=>({})}),onSnapshot:()=>()=>{}}),collection:()=>{const q={where:()=>q,orderBy:()=>q,limit:()=>q,get:()=>Promise.resolve({docs:[]}),onSnapshot:()=>()=>{}};return q}};
   st.view='correos';__ev('render')(true)},CAT);
  await p.waitForTimeout(300);await p.evaluate(()=>__ev('render')(true));
  const r0=await p.evaluate(()=>({n:document.querySelectorAll('[data-ceab]').length,g:[...document.querySelectorAll('main h2')].map(h=>h.textContent),dis:document.querySelectorAll('[data-cedis]').length,ancho:document.documentElement.scrollWidth-innerWidth,menu:!!document.querySelector('[data-go="correos"],[data-v="correos"],a[href*="correos"]')||/Correos del sistema/.test(document.body.innerHTML)}));
  T(w+' px: 24 correos en 4 grupos y 3 diseños, sin salirse de la pantalla',r0.n===24&&['Servicio','Seguridad de las cuentas','Códigos de verificación','Sistema'].every(x=>r0.g.includes(x))&&r0.dis===3&&r0.ancho<=1);
  await C(p,'[data-ceab="cod_ingreso"]');await p.waitForTimeout(100);
  const rc=await p.evaluate(()=>({sw:!!document.querySelector('[data-ceon="cod_ingreso"]'),cc:!!document.querySelector('[data-cecc="cod_ingreso"]'),txt:document.querySelector('.docacc.ab').innerText}));
  T(w+' px: los códigos no se pueden apagar ni llevan copias',!rc.sw&&!rc.cc&&/no se puede apagar/.test(rc.txt)&&/no llevan copias/.test(rc.txt));
  await C(p,'[data-ceab="inicio"]');await p.waitForTimeout(100);
  const ph=await p.evaluate(()=>document.querySelector('[data-cef="inicio|titulo|es"]').placeholder);
  T(w+' px: el campo vacío muestra el texto original',ph==='Inicio de sesión en su cuenta');
  await p.evaluate(()=>{const c=document.querySelector('[data-ceon="inicio"]');c.checked=false;c.dispatchEvent(new Event('change',{bubbles:true}))});await p.waitForTimeout(80);
  await F(p,'[data-cecc="inicio"]','jefe@x.com, malo, otro@x.com');await F(p,'[data-cef="inicio|asunto|es"]','Hola ');
  await p.evaluate(()=>{const f=document.querySelector('[data-cef="inicio|asunto|es"]');f.focus();f.setSelectionRange(5,5)});await C(p,'[data-cevar="{nombre}"]');
  const va=await p.evaluate(()=>document.querySelector('[data-cef="inicio|asunto|es"]').value);
  T(w+' px: tocar una variable la inserta en el campo',va==='Hola {nombre}');
  await C(p,'[data-cel="en"]');await p.waitForTimeout(80);await F(p,'[data-cef="inicio|titulo|en"]','Hi there');
  await C(p,'[data-cever="inicio"]');await p.waitForTimeout(250);
  const rv=await p.evaluate(()=>{const l=window.__llam.filter(x=>x[0]==='correos_vista').pop();const m=document.getElementById('ceModal');return{d:l&&l[1],m:!!m,asunto:m&&m.innerText.includes('Asunto de prueba'),temas:m?[...m.querySelectorAll('[data-cetema]')].map(x=>x.textContent):[]}});
  T(w+' px: la vista previa manda el borrador limpio (copias válidas, textos por idioma, apagado)',rv.m&&rv.asunto&&rv.d.clave==='inicio'&&rv.d.idioma==='en'&&JSON.stringify(rv.d.correos.inicio)===JSON.stringify({on:false,cc:['jefe@x.com','otro@x.com'],es:{asunto:'Hola {nombre}'},en:{titulo:'Hi there'}})&&rv.temas.join()==='Claro,Oscuro');
  await C(p,'#ceModal [data-cetema="oscuro"]');const osc=await p.evaluate(()=>/@media all\{/.test(document.querySelector('#ceModal iframe').getAttribute('srcdoc')));
  T(w+' px: la vista previa se ve en oscuro',osc);
  await C(p,'#ceModal [data-cecerrar]');await C(p,'[data-cedis="minimal"]');
  await p.evaluate(()=>{const c=document.querySelector('[data-cecolor]');c.value='#7c3aed';c.dispatchEvent(new Event('change',{bubbles:true}))});
  await C(p,'[data-ceguardar]');await p.waitForTimeout(100);
  const sv=await p.evaluate(()=>window.__set);
  T(w+' px: guarda en correosTx y correosDis sin tocar la lista «correos»',sv&&JSON.stringify(sv.correos)==='["lista@x.com"]'&&sv.correosTx.inicio.on===false&&sv.correosTx.critico.cc[0]==='jefe@x.com'&&sv.correosDis.dis==='minimal'&&sv.correosDis.color==='#7c3aed');
  await p.close()}
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
