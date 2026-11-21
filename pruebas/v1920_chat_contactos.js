// 1.9.20: la sala puede abrir un chat con cualquier custodio o chofer que tenga la app, aunque no esté en ruta, y el buscador
// encuentra por nombre, documento, placa o guía. Uso: P=<raíz del proyecto> node pruebas/v1920_chat_contactos.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8076,'127.0.0.1',r));const b=await chromium.launch();
 try{const p=await b.newPage();const errs=[];p.on('pageerror',e=>errs.push(e.message));await p.goto('http://127.0.0.1:8076/');await p.waitForFunction(()=>typeof window.__ev==='function');
  const r=await p.evaluate(()=>{const st=__ev('st');st.perfil={rol:'operador'};st.lic=null;
   st.escoltas=[{id:'e1',nombre:'Ana Pérez',cedula:'1001001',vehiculo:'MOT11A'},{id:'e2',nombre:'Bruno Díaz',cedula:'2002002'},{id:'e3',nombre:'Sin App',cedula:'3003003'}];st.conductores=[{id:'c1',nombre:'Luis Gómez',cedula:'4004004',placa:'XYZ789'}];
   st.invs=[{rol:'escolta',escoltaId:'e1'},{rol:'escolta',escoltaId:'e2'},{rol:'chofer',escoltaId:'c1'}];
   st.servicios=[{id:'s1',numero:'G-77',estado:'ruta',cliente:'Cementos',origen:'A',destino:'B',escolta:{escId:'e1',nombre:'Ana Pérez'},conductor:{}}];
   const C=__ev('escChatsC')();document.body.innerHTML='<div id="m">'+__ev('msgsHtml')()+'</div>';return {ks:Object.keys(C),tipo:(C.c1||{}).tipoP,rows:[...document.querySelectorAll('[data-chat]')].map(x=>x.dataset.chat)}});
  T('aparecen los que están en ruta y también los que tienen la app sin servicio ('+r.ks.join(',')+')',['e1','e2','c1'].every(k=>r.ks.includes(k)));
  T('el custodio sin acceso a la app no aparece (no podría leer el chat)',!r.ks.includes('e3'));
  T('el chofer aparece como chofer',r.tipo==='Chofer');
  T('en la lista de mensajes hay un botón de chat para cada uno',['e1','e2','c1'].every(k=>r.rows.includes(k)));
  const busca=async(q)=>p.evaluate((q)=>{const i=document.querySelector('input.mq[data-mq="mesc"]');if(!i)return null;i.value=q;i.dispatchEvent(new Event('input',{bubbles:true}));return [...document.querySelectorAll('[data-mqg="mesc"] [data-chat]')].filter(x=>!x.hidden).map(x=>x.dataset.chat)},q);
  let v=await busca('bru');T('busca por nombre («bru» → '+v+')',v&&v.join()==='e2');
  v=await busca('4004004');T('busca por documento',v&&v.join()==='c1');
  v=await busca('xyz789');T('busca por placa',v&&v.join()==='c1');
  v=await busca('G-77');T('busca por guía del servicio',v&&v.join()==='e1');
  T('sin errores de JavaScript',errs.length===0);
 }finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})().catch(e=>{console.log('ERROR '+(e.stack||e));try{srv.close()}catch(x){}console.log(`\n${ok}/${n+1}`);process.exit(1)});
