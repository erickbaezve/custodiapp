// 1.9.20: en «Nuevo usuario», al tocar «Destinatario» se abre su formulario, pero arriba siguen los botones de rol: se puede volver
// a Operador, Coordinador, Custodio o Chofer sin perder lo escrito. Uso: P=<raíz del proyecto> node pruebas/v1920_usuario_rol.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8074,'127.0.0.1',r));const b=await chromium.launch();
 try{const p=await b.newPage();const errs=[];p.on('pageerror',e=>errs.push(e.message));await p.goto('http://127.0.0.1:8074/');await p.waitForFunction(()=>typeof window.__ev==='function');
  await p.evaluate(()=>{const st=__ev('st');st.perfil={rol:'admin'};__ev('lic=function(){return true}');st.d.inv={rol:'operador',nombre:'Ana Ruiz',correo:'ana@x.com'};st.modal='inv';__ev('render')()});
  await p.click('[data-ivrol="visitante"]');
  T('al tocar «Destinatario» se abre el formulario del destinatario con los datos escritos',await p.evaluate(()=>__ev('st').modal==='dest'&&document.getElementById('d_nom').value==='Ana Ruiz'));
  T('arriba siguen los botones de rol, con «Destinatario» marcado',await p.evaluate(()=>{const b=document.querySelector('[data-ivrol="visitante"]');return !!b&&b.getAttribute('aria-pressed')==='true'&&!!document.querySelector('[data-ivrol="admin"]')}));
  await p.click('[data-ivrol="admin"]');
  T('se puede volver a Coordinador sin perder el nombre y el correo',await p.evaluate(()=>{const st=__ev('st');return st.modal==='inv'&&st.d.inv.rol==='admin'&&st.d.inv.nombre==='Ana Ruiz'&&st.d.inv.correo==='ana@x.com'}));
  await p.evaluate(()=>{const st=__ev('st');st.d.dest={i:0,nombre:'X'};st.modal='dest';__ev('render')()});
  T('editar un destinatario existente no muestra los botones de rol',await p.evaluate(()=>!document.querySelector('[data-ivrol]')));
  T('sin errores de JavaScript'+(errs[0]?' ('+errs[0]+')':''),errs.length===0);
 }finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})().catch(e=>{console.log('ERROR '+(e.stack||e));try{srv.close()}catch(x){}console.log(`\n${ok}/${n+1}`);process.exit(1)});
