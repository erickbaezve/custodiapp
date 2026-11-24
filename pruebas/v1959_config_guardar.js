// 1.9.59: «Guardar configuración» en Configurar empresa (celular): con todo completo guarda; si falta un dato obligatorio en una
// sección cerrada se avisa arriba, se abre esa sección y el cursor va al campo (antes parecía que el botón no hacía nada).
// Uso: P=<proyecto> node pruebas/v1959_config_guardar.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{s.writeHead(q.url==='/'?200:404,{'Content-Type':'text/html; charset=utf-8'});s.end(q.url==='/'?'<!doctype html>'+fuente:'')});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8062,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{const abrir=async marca=>{const p=await b.newPage({viewport:{width:412,height:900},hasTouch:true,isMobile:true});p.on('pageerror',e=>errs.push(e.message));await p.route(/cdnjs|tile/,r=>r.abort());await p.goto('http://127.0.0.1:8062/');await p.waitForFunction(()=>typeof window.__ev==='function');
    await p.evaluate(marca=>{const st=__ev('st');st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u1';st.perfil={rol:'admin'};st.isOwner=true;st.canEdit=true;st.srvOk=true;st.servicios=[];st.config={marca:marca};window.__set=null;window.__toast='';__ev('toast=function(m){window.__toast=m}');
      st.db={doc:function(pth){return{set:function(d){window.__set=[pth,d];return Promise.resolve()},onSnapshot:function(){return function(){}}}},collection:function(){return{onSnapshot:function(){return function(){}}}}};st.view='config';__ev('render')(true)},marca);
    await p.evaluate(()=>{document.querySelector('.fsa[data-fk*="Correo"], .fsa:last-of-type').classList.add('open')});const ta=await p.$('#cf_conf');if(ta){await ta.tap();await p.keyboard.type(' x')}await p.waitForTimeout(200);
    await p.tap('#f_cfg button[type=submit]');await p.waitForTimeout(500);return p};
  const M={nombre:'Empresa C.A',tel:'+57',wa:'+573165418223',tgu:'empresa',correo:'erickbaezve@gmail.com',web:'app.custodiapp.tech',conf:'Confidencial',ocultar:true,pais:'Venezuela'};
  let p=await abrir(M);let r=await p.evaluate(()=>({set:window.__set&&window.__set[0],nombre:window.__set&&window.__set[1].marca.nombre,toast:window.__toast}));
  T('con los datos completos guarda la configuración ('+r.toast+')',r.set==='config/general'&&r.nombre==='Empresa C.A'&&/guardada/.test(r.toast));await p.close();
  const M2=Object.assign({},M);delete M2.tgu;p=await abrir(M2);
  r=await p.evaluate(()=>{const el=document.getElementById('cf_tgu'),f=el&&el.closest('.fsa');return{set:!!window.__set,toast:window.__toast,foco:document.activeElement===el,abierta:!!(f&&f.classList.contains('open'))}});
  T('si falta el Telegram: no guarda, avisa arriba, abre la sección y pone el cursor en el campo',!r.set&&/Telegram/.test(r.toast)&&r.foco&&r.abierta);await p.close();
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
