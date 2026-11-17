// 1.9.13: Itinerario (fecha completa en la vista grande y fecha en la mediana), hora en las listas de En Ruta y Entregados,
// botón «Eliminar» en custodios y choferes y mensaje del GPS del custodio. Celular (412 px) y computador (1366 px), modo oscuro.
// Abre el código fuente (app/rastreo.html) en Chromium con datos de ejemplo. Uso: P=<raíz del proyecto> node pruebas/v1913_vistas.js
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
const visible=sel=>[...document.querySelectorAll(sel)].filter(e=>{const r=e.getBoundingClientRect(),cs=getComputedStyle(e);return r.width>0&&r.height>0&&cs.visibility!=='hidden'&&cs.display!=='none'});
(async()=>{let chromium;try{({chromium}=require('playwright'))}catch(e){throw new Error('falta el paquete playwright')}
 await new Promise(r=>srv.listen(8092,'127.0.0.1',r));const b=await chromium.launch();
 try{for(const [nom,W] of [['celular',412],['computador',1366]]){const c=await b.newContext({viewport:{width:W,height:900},colorScheme:'dark'}),p=await c.newPage();const errs=[];p.on('pageerror',e=>errs.push(e.message));
  await p.goto('http://127.0.0.1:8092/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  const vis=visible.toString();
  const ver=async(v,m)=>{await p.evaluate(`(${preparar.toString()})(${JSON.stringify(v)},${JSON.stringify(m)})`);await p.waitForTimeout(300)};
  await ver('programados','tarj');
  let r=await p.evaluate(`(()=>{const visible=${vis};return visible('.fids .fd .fds').map(e=>({t:e.textContent,h:e.getBoundingClientRect().height,lh:parseFloat(getComputedStyle(e).fontSize)*1.8}))})()`);
  T(nom+', Itinerario grande: la fecha completa se ve en una sola línea ('+(r[0]&&r[0].t)+')',r.length>=1&&r.every(x=>/^\d{2}\/\d{2}\/\d{4}$/.test(x.t)&&x.h<=x.lh)||nom==='computador'&&r.length===0);
  await ver('programados','comp');
  r=await p.evaluate(`(()=>{const visible=${vis};return {fechas:visible('.fids .fd').length,filas:visible('.fids .fr:not(.vacio)').length,izq:visible('.fids .fru b').map(e=>Math.round(e.getBoundingClientRect().left))}})()`);
  T(nom+', Itinerario mediano: cada salida muestra su fecha ('+r.fechas+'/'+r.filas+')',r.filas>0&&r.fechas>=r.filas);
  T(nom+', Itinerario mediano: la ruta queda alineada ('+[...new Set(r.izq)].join(',')+')',new Set(r.izq).size===1);
  for(const v of ['servicios','entregados']){await ver(v,'lista');
   r=await p.evaluate(`(()=>{const visible=${vis};return visible('.srow.lst .l-t').map(e=>e.innerText.trim())})()`);
   T(nom+', lista de '+(v==='servicios'?'En Ruta':'Entregados')+': fecha y hora ('+r[0]+')',r.length>0&&r.every(t=>/\d{2}\/\d{2}\/\d{4}\s+\d{1,2}:\d{2}/.test(t)))}
  T(nom+': sin errores de JavaScript',errs.length===0);await c.close()}
  // botón Eliminar y mensaje del GPS
  const c=await b.newContext({viewport:{width:412,height:900}}),p=await c.newPage();await p.goto('http://127.0.0.1:8092/');await p.waitForFunction(()=>typeof window.__ev==='function');
  const g=await p.evaluate(()=>{const st=__ev('st');st.config={marca:{nombre:'Empresa C.A'}};__ev('gtDebe=function(){return true}');__ev('lic=function(){return true}');const GT=__ev('GT');GT.on=true;GT.est='ok';__ev('gtMotor=function(){return "web"}');GT.motor='web';
    const t=x=>x.replace(/<[^>]+>/g,' ').replace(/\s+/g,' ').trim(),w=t(__ev('gtChip')());__ev('gtMotor=function(){return "propio"}');GT.motor='propio';GT.seg=300;return {web:w,nat:t(__ev('gtChip')())}});
  T('GPS (app web): nombra a la sala de control y pide no cerrar la app: «'+g.web.slice(0,80)+'…»',/sala de control de Empresa C\.A recibe su ubicación cada 5 min mientras esta app esté abierta\. No la cierre durante el servicio\./.test(g.web));
  T('GPS (app nativa): «'+g.nat+'»',/sala de control de Empresa C\.A recibe su ubicación cada 5 min, también con la app cerrada o en segundo plano\./.test(g.nat));
  const src=fs.readFileSync(P+'/app/rastreo.html','utf8');
  T('custodios y choferes: el botón dice «Eliminar» (sin «Suprimir datos personales (eliminar de raíz)»)',!src.includes('Suprimir datos personales (eliminar de raíz)')&&(src.match(/data-suprimir="(escoltas|conductores)\/[^>]*>Eliminar<\/button>/g)||[]).length===2);
  await c.close();
 }finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1);
})().catch(e=>{console.log('ERROR '+(e.stack||e));try{srv.close()}catch(x){}console.log(`\n${ok}/${n+1}`);process.exit(1)});
