// 1.9.62: permisos por usuario en la app: el coordinador los marca al editar un operador (se envían al servidor) y el operador sin
// permiso recibe un aviso en vez de abrir lo que no puede hacer. Uso: P=<proyecto> node pruebas/v1962_permisos_ui.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{s.writeHead(q.url==='/'?200:404,{'Content-Type':'text/html; charset=utf-8'});s.end(q.url==='/'?'<!doctype html>'+fuente:'')});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8066,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{const p=await b.newPage({viewport:{width:1100,height:900}});p.on('pageerror',e=>errs.push(e.message));await p.route(/cdnjs|tile/,r=>r.abort());await p.goto('http://127.0.0.1:8066/');await p.waitForFunction(()=>typeof window.__ev==='function');
  const r=await p.evaluate(()=>{const st=__ev('st');window.claude=window.claude||{};window.__E=null;window.claude.editarUsuario=function(x){window.__E=x;return Promise.resolve({})};window.__t='';__ev('toast=function(m){window.__t=m}');
    st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='ad';st.perfil={rol:'admin'};st.isOwner=true;st.canEdit=true;st.srvOk=true;st.config={marca:{nombre:'E'}};st.servicios=[];st.camiones=[{id:'c1',placa:'AA1'}];
    st.d.ue={uid:'op1',rol:'operador',nombre:'Oper Uno',usuario:'oper.uno',tel:'+584141112233',correo:'o@x.com',telegram:'@operuno',permisos:{eliminar:false}};st.modal='ue';__ev('render')(true);
    const cajas=[...document.querySelectorAll('[data-uperm]')],marc=cajas.map(c=>c.dataset.uperm+':'+c.checked).join();const ap=document.querySelector('[data-uperm="aprobar"]');ap.click();
    __ev('saveEditUsr')();return new Promise(res=>setTimeout(()=>res({marc:marc,E:window.__E&&window.__E.permisos}),200))});
  T('el coordinador ve los 5 permisos del operador, marcados según lo guardado ('+r.marc+')',/crearSrv:true/.test(r.marc)&&/eliminar:false/.test(r.marc)&&r.marc.split(',').length===5);
  T('al guardar se envían los permisos al servidor ('+JSON.stringify(r.E)+')',r.E&&r.E.eliminar===false&&r.E.aprobar===false&&r.E.crearSrv===true&&r.E.flota===true);
  const o=await p.evaluate(()=>{const st=__ev('st');st.isOwner=false;st.uid='op1';st.perfil={rol:'operador',nombre:'Oper',permisos:{crearSrv:false,flota:false,eliminar:true,registros:true,aprobar:true}};st.aprob={op1:true};st.modal=null;st.view='camiones';__ev('render')(true);
    window.__t='';document.querySelector('[data-camman="c1"]').click();const m1=st.modal,t1=window.__t;window.__t='';document.querySelector('[data-camedit="c1"]').click();const m2=st.modal;st.modal=null;
    st.view='servicios';__ev('render')(true);const nb=document.querySelector('[data-go="nuevo"]');window.__t='';if(nb)nb.click();return{m1:m1,t1:t1,m2:m2,t3:window.__t,m3:st.modal}});
  T('operador sin «flota»: «Mantenimiento y gastos» no abre y avisa ('+o.t1+')',o.m1!=='mant'&&/permiso/.test(o.t1));
  T('…con «registros» sí puede editar el camión',o.m2==='cam');
  T('operador sin «crear servicios»: «+ Nuevo servicio» avisa y no abre el formulario',/permiso/.test(o.t3)&&o.m3!=='srv');
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
