// 1.9.50: modo TV con 3 vistas que se distinguen (Tarjetas, Grande para ver de lejos, Lista). En el celular solo Tarjetas y Lista.
// Tarjeta: estado · guía / empresa / ruta abreviada (y completa) / salida o ubicación / personal o reporte. Uso: P=<proyecto> node pruebas/v1950_tv_vistas.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
const preparar=([v,src])=>{localStorage.setItem('rcc_tvs',src);localStorage.setItem(src==='i'?'rcc_tvvi':'rcc_tvv',v);const st=__ev('st');st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u1';st.perfil={rol:'admin'};st.isOwner=true;st.canEdit=true;st.srvOk=true;const ah=Date.now(),I=t=>new Date(ah+t*6e4).toISOString();
  st.servicios=[{id:'a',numero:'EJ-2610',estado:'programado',cliente:'Agroindustrial Llanos C.A.',origen:'Los Teques',destino:'Maracaibo',placa:'AK110BE',conductor:{nombre:'Manuel Silva'},escolta:{nombre:'Francisco Díaz'},salidaProg:I(-90)},
   {id:'b',numero:'EJ-2611',estado:'programado',cliente:'Cementos del Norte',origen:'Maracaibo',destino:'Barinas',placa:'AL111BH',salidaProg:I(20)},
   {id:'d',numero:'EJ-2612',estado:'programado',cliente:'Plásticos Unidos C.A.',origen:'Maracay',destino:'Guanare',placa:'AM112BK'},
   {id:'e',numero:'ADV-261118-001',estado:'ruta',cliente:'Aceites del Valle',origen:'Villa Del Rosario',destino:'San Antonio del Tachira',placa:'ERICK20',inicioRuta:I(-30),actualizado:I(-5),ubicacion:'Calle 1 N, Turbay Ayala'},
   {id:'g',numero:'EJ-2620',estado:'novedad',cliente:'Farmacéutica Andina C.A.',origen:'Caracas',destino:'Maracaibo',placa:'AB123CD',inicioRuta:I(-120),actualizado:I(-3),ubicacion:'Autopista Regional del Centro',ultimaNovedad:'Neumático espichado'}];
  st.view='tv';__ev('render')(true)};
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8065,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{for(const [w,h] of [[390,900],[1366,900],[1920,1080]]){const p=await b.newPage({viewport:{width:w,height:h}});p.on('pageerror',e=>errs.push(e.message));await p.goto('http://127.0.0.1:8065/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  // vistas viejas guardadas (compacta/normal) pasan a «Tarjetas»; «Grande» en el celular también
  for(const vieja of ['c','n','g']){await p.evaluate(preparar,[vieja,'i']);const c=await p.evaluate(()=>document.querySelector('.tv2').className);
   const esp=vieja==='g'&&w>700?'tvw-g':'tvw-t';T(w+'px: vista guardada «'+vieja+'» se muestra como '+esp,c.includes(esp))}
  const bot=await p.evaluate(()=>[...document.querySelectorAll('[data-tvv]')].filter(e=>e.getBoundingClientRect().width>0).map(e=>e.getAttribute('data-tvv')).join(','));
  T(w+'px: botones de vista '+bot,w<=700?bot==='t,l':bot==='t,g,l');
  const tam={};
  for(const src of ['i','r'])for(const v of ['t','g','l']){if(w<=700&&v==='g')continue;
   await p.evaluate(preparar,[v,src]);await p.waitForTimeout(150);
   const r=await p.evaluate(v=>{const o={desb:document.documentElement.scrollWidth>innerWidth+1};const cabe=e=>!!e&&e.scrollWidth<=e.clientWidth+1;
    if(v!=='l'){const C=[...document.querySelectorAll('.t2c')];o.n=C.length;o.ok=C.length>0&&C.every(c=>{const g=c.querySelector('.t2n').getBoundingClientRect(),cr=c.getBoundingClientRect(),e=c.querySelector('.t2emp');
       return c.querySelector('.t2e').textContent.trim()&&g.width<cr.width*0.62&&/→/.test(c.querySelector('.t2ab').textContent)&&!/Teques|Rosario/.test(c.querySelector('.t2ab').textContent)&&e.scrollHeight<=e.clientHeight+2});
     o.fs=parseFloat(getComputedStyle(document.querySelector('.t2ab')).fontSize);o.cols=new Set(C.map(c=>Math.round(c.getBoundingClientRect().left))).size}
    else{const F=[...document.querySelectorAll('.t2f')];o.n=F.length;o.ok=F.length>0&&F.every(f=>cabe(f.querySelector('.t2fr b'))&&f.querySelector('.t2e').textContent.trim());
     o.colores=new Set(F.map(f=>getComputedStyle(f).borderLeftColor)).size}
    return o},v);
   const nom=(src==='i'?'Itinerario':'En ruta')+' '+{t:'Tarjetas',g:'Grande',l:'Lista'}[v];
   T(w+'px '+nom+': '+(v==='l'?'filas con estado y ruta abreviada completa':'tarjetas con estado, guía compacta, ruta abreviada y empresa sin cortar')+' ('+r.n+')',r.ok);
   if(v==='l')T(w+'px '+nom+': el color del borde cambia según el estado ('+r.colores+' colores)',r.colores>=2);
   if(v!=='l')tam[src+v]=r;
   if(r.desb)T(w+'px '+nom+': sin desborde',false)}
  if(w<=700)T(w+'px: tarjetas en una columna (empresa completa)',tam.it.cols===1);
  else{T(w+'px: «Grande» tiene la ruta mucho más grande que «Tarjetas» ('+tam.ig.fs+' vs '+tam.it.fs+' px)',tam.ig.fs>=tam.it.fs*1.6);T(w+'px: «Tarjetas» usa más columnas que «Grande» ('+tam.it.cols+' vs '+tam.ig.cols+')',tam.it.cols>tam.ig.cols)}
  await p.close()}
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
