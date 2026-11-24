// 1.9.50: todo lo del menú ☰ (vistas y ayuda) también está en «Más», con su icono y agrupado; mismas condiciones de rol.
// Uso: P=<proyecto> node pruebas/v1950_menu_mas.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8063,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{const p=await b.newPage({viewport:{width:390,height:900}});p.on('pageerror',e=>{if(!/reading 'collection'/.test(e.message))errs.push(e.message)});/* sin servidor detrás: las vistas que leen la base no tienen st.db */await p.goto('http://127.0.0.1:8063/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  for(const rol of ['admin','operador']){
   const r=await p.evaluate(rol=>{const st=__ev('st');st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u1';st.perfil={rol:rol,nombre:'Prueba'};st.isOwner=rol==='admin';st.aprob=Object.assign({},st.aprob,{u1:true});st.canEdit=true;st.srvOk=true;st.servicios=[];st.view='dashboard';st.modal=null;
     st.menu=true;st.msec={};__ev('render')(true);const M=document.querySelector('.menu');
     const enMenu=[...M.querySelectorAll('[data-go]')].map(e=>e.dataset.go).filter(k=>k!=='sugerencias').concat([...M.querySelectorAll('[data-modal="falla"],[data-modal="ayuda"],[data-modal="acerca"]')].map(e=>e.dataset.modal)).concat(M.querySelector('#cadOp')?['cadOp']:[]);
     st.menu=false;__ev('render')(true);document.getElementById('moreBtn').click();
     const it=[...document.querySelectorAll('.moreit')],k=e=>e.dataset.go||e.dataset.modal||e.id;const enMas=it.map(k);
     const barra=[...document.querySelectorAll('.tabs .tab.pri')].map(e=>e.dataset.go);
     return{faltan:enMenu.filter(x=>!enMas.includes(x)&&!barra.includes(x)),sinIco:it.filter(e=>!e.querySelector('svg').innerHTML.trim()).map(k),grupos:[...document.querySelectorAll('.moresec .lbl')].map(e=>e.textContent),rep:enMas.length-new Set(enMas).size,enMas}},rol);
   const nom=rol==='admin'?'Coordinador':'Operador';
   T(nom+': todo lo del menú ☰ está en «Más» o en la barra'+(r.faltan.length?' (faltan: '+r.faltan.join(', ')+')':''),r.faltan.length===0);
   T(nom+': cada opción de «Más» tiene su icono'+(r.sinIco.length?' (sin icono: '+r.sinIco.join(', ')+')':''),r.sinIco.length===0);
   T(nom+': sin opciones repetidas',r.rep===0);
   T(nom+': agrupado ('+r.grupos.join(' · ')+')',r.grupos.includes('Registros')&&r.grupos.includes('Ayuda')&&(rol!=='admin'||r.grupos.includes('Administración')));
   if(rol==='operador')T('Operador: no ve opciones de coordinador en «Más»',!r.enMas.some(x=>['config','usuarios','membresia','personal','estadisticas','integraciones'].includes(x)));
   // tocar una opción lleva a la vista y cierra la hoja
   const dest=rol==='admin'?'personal':'chats';
   const v=await p.evaluate(dest=>{document.querySelector('.moreit[data-go="'+dest+'"]').click();const st=__ev('st');return{view:st.view,modal:st.modal}},dest);
   T(nom+': «'+dest+'» abre su vista y cierra «Más»',v.view===dest&&v.modal!=='more');
   if(rol==='operador'){await p.evaluate(()=>{const st=__ev('st');st.view='dashboard';__ev('render')(true);document.getElementById('moreBtn').click()});
    const c=await p.evaluate(()=>{const b=document.querySelector('.moreit#cadOp');if(!b)return'no';b.click();return __ev('st').modal==='more'?'abierto':'cerrado'});
    T('Operador: «Chat con la administración» desde «Más» cierra la hoja ('+c+')',c==='cerrado');
    const h=await p.evaluate(()=>{const st=__ev('st');st.modal=null;st.chat=null;st.view='dashboard';__ev('render')(true);document.getElementById('moreBtn').click();document.querySelector('.moreit[data-modal="ayuda"]').click();return st.modal});
    T('«Ayuda» desde «Más» abre la ayuda',h==='ayuda')}}
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
