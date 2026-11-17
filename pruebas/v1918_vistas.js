// 1.9.18: lista de En Ruta y Entregados en celular con hora de 12 h: la fecha y hora no se montan sobre la ruta (ruta a la derecha,
// empresa pegada a la guía); y la pantalla de ingreso de la app reserva el espacio de la barra del teléfono.
// Uso: P=<raíz del proyecto> node pruebas/v1918_vistas.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
function preparar(vista,modo){const st=__ev('st');document.documentElement.setAttribute('data-theme','dark');const now=Date.now(),iso=ms=>new Date(ms).toISOString();
  const mk=(i,est,x)=>Object.assign({id:'s'+i,numero:'EJ-26'+(10+i),cliente:'Cliente '+i,origen:'Maracaibo (Zulia)',destino:'Barinas (Barinas)',estado:est,placa:'AB1'+i,marca:'Fuso',conductor:{nombre:'C',cedula:'V-1',tel:'0414'},escolta:{nombre:'E'},creado:iso(now-864e5),actualizado:iso(now-36e5)},x||{});
  st.servicios=[mk(0,'programado',{salidaProg:iso(now-3*864e5)}),mk(1,'programado',{salidaProg:iso(now+30*36e5)}),mk(2,'ruta',{inicioRuta:iso(now-864e5)}),mk(3,'entregado',{inicioRuta:iso(now-5*864e5),entregadoEn:iso(now-4*864e5)})];
  const Q={where:()=>Q,orderBy:()=>Q,limit:()=>Q,get:()=>Promise.resolve({docs:[],empty:true,forEach(){}}),onSnapshot:()=>()=>{}},D={get:()=>Promise.resolve({exists:false,data:()=>({})}),update:()=>Promise.resolve(),set:()=>Promise.resolve(),onSnapshot:()=>()=>{}};
  st.db={collection:()=>Q,doc:()=>D};st.fase='ok';st.srvOk=true;st.logged=true;st.isOwner=true;st.canEdit=true;st.canWrite=true;st.perfil={rol:'admin',nombre:'Coord'};st.perfilOk=true;st.uid='u1';st.view=vista;st.vistaL=modo;__ev('render')()}
(async()=>{let chromium;try{({chromium}=require('playwright'))}catch(e){throw new Error('falta el paquete playwright')}
 await new Promise(r=>srv.listen(8084,'127.0.0.1',r));const b=await chromium.launch();
 try{for(const W of [360,412,1366]){const c=await b.newContext({viewport:{width:W,height:900}}),p=await c.newPage();await p.goto('http://127.0.0.1:8084/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  await p.evaluate(()=>{try{localStorage.setItem('rcc_h12','12')}catch(e){}});
  for(const v of ['servicios','entregados']){await p.evaluate(`(${preparar.toString()})(${JSON.stringify(v)},"lista")`);await p.waitForTimeout(300);
   const r=await p.evaluate(()=>[...document.querySelectorAll('.srow.lst')].filter(e=>e.getBoundingClientRect().width>0).map(e=>{const t=e.querySelector('.l-t').getBoundingClientRect(),ru=e.querySelector('.l-r').getBoundingClientRect(),g=e.querySelector('.l-g').getBoundingClientRect(),em=e.querySelector('.l-e').getBoundingClientRect(),row=e.getBoundingClientRect();
     return {txt:e.querySelector('.l-t').innerText,choca:!(t.right<=ru.left+1||ru.bottom<=t.top||t.bottom<=ru.top),rutaDer:ru.left>=t.right+8,hueco:em.left-g.right,cabeT:e.querySelector('.l-t').scrollWidth<=e.querySelector('.l-t').clientWidth+1}}));
   const nom=W+' px, '+(v==='servicios'?'En Ruta':'Entregados');
   T(nom+': fecha y hora de 12 h completas ('+(r[0]&&r[0].txt)+')',r.length>0&&r.every(x=>/(a|p)\.?\s?m\.?/i.test(x.txt)&&x.cabeT));
   T(nom+': la fecha y hora no se montan sobre la ruta',r.every(x=>!x.choca));
   if(W<700){T(nom+': la ruta va al lado de la hora, con espacio (1.9.22)',r.every(x=>x.rutaDer));T(nom+': la empresa va pegada a la guía (hueco '+Math.round(r[0].hueco)+' px)',r.every(x=>x.hueco<=16))}}
  await c.close()}
  const css=fs.readFileSync(P+'/servidor/rcc-offline.css','utf8');
  T('pantalla de ingreso: reserva la barra del teléfono y la pinta del color del encabezado',/#rcc-login\{[^}]*padding:env\(safe-area-inset-top,0px\)/.test(css)&&/#rcc-login::before\{[^}]*height:env\(safe-area-inset-top,0px\);background:var\(--bar/.test(css));
 }finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1);
})().catch(e=>{console.log('ERROR '+(e.stack||e));try{srv.close()}catch(x){}console.log(`\n${ok}/${n+1}`);process.exit(1)});
