// 1.9.22: chofer con dos custodios (se ven los dos), aviso «sin señal» siempre, texto del GPS en vivo sin «Pantalla encendida»,
// botones de GPS en el reporte y en la entrega, barras fijas que no tapan el contenido, descargas y copiar/pegar en las apps y
// barra del teléfono clara. Uso: P=<raíz del proyecto> node pruebas/v1922_varios.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8073,'127.0.0.1',r));const b=await chromium.launch();
 try{const p=await b.newPage({viewport:{width:412,height:900}});const errs=[];p.on('pageerror',e=>errs.push(e.message));await p.goto('http://127.0.0.1:8073/');await p.waitForFunction(()=>typeof window.__ev==='function');
  const r=await p.evaluate(()=>{const st=__ev('st');st.perfil={rol:'escolta',chofer:true,escoltaId:'c1'};
   const x={id:'s1',placa:'AB1',escolta:{escId:'e1',nombre:'Billy Loaiza',tel:'+57 1'},escolta2:{escId:'e2',nombre:'Erick Baez',tel:'+57 2'},conductor:{conId:'c1',nombre:'Chofer'}};
   const h=__ev('filaContacto')(x);document.body.innerHTML='<div id="z">'+h+'</div>';return {txt:document.getElementById('z').textContent,lbl:__ev('filaContactoLbl')(x)}});
  T('panel del chofer: con dos custodios se ven los dos ('+r.lbl+')',/Billy Loaiza/.test(r.txt)&&/Erick Baez/.test(r.txt)&&r.lbl==='Custodios');
  const src=fs.readFileSync(P+'/app/rastreo.html','utf8');
  T('sin señal siempre hay aviso (con SMS: «se envía sola por SMS»; sin SMS: «se guardan y se envían al volver»)',/se envía sola por SMS<\/b> cada/.test(src)&&/sus posiciones se guardan en el teléfono y se envían solas/.test(src));
  T('ya no dice «Pantalla encendida»; explica que el GPS sigue en vivo',!/Pantalla encendida<\/span>/.test(src)&&/GPS en vivo mientras dure el servicio/.test(src));
  const g=await p.evaluate(()=>{const st=__ev('st');st.perfil={rol:'operador'};const now=Date.now();
   st.servicios=[{id:'s1',numero:'G1',estado:'ruta',inicioRuta:new Date().toISOString(),placa:'AB1',cliente:'X',origen:'A',destino:'B',escolta:{escId:'e1'},escolta2:{escId:'e2'},conductor:{conId:'c1'},correos:[]}];
   st.gpsD={dispositivos:[{imei:'i1',asig_tipo:'custodio',asig_id:'e1',asig_nombre:'Billy',lat:7.1,lon:-72,ultimo:now-6e4,activo:1},{imei:'i3',asig_tipo:'chofer',asig_id:'c1',asig_nombre:'Erick',lat:7.2,lon:-72,ultimo:now-12e4,activo:1}]};
   __ev('SA=function(){return true}');window.claude=window.claude||{};window.claude.llamar=window.claude.llamar||function(){return new Promise(function(){})};
   st.fsa={};st.selId='s1';st.showUbi=true;st.d.ubi={sid:'s1',estado:'entregado',entrega:true,novedadTipo:'Llegada a destino'};document.body.innerHTML=__ev('ubiForm')(st.servicios[0]);
   const bt=[...document.querySelectorAll('#f_ubi [data-ugps]')].map(x=>x.textContent);return {bt,sel:!!document.querySelector('#u_gsel')}});
  T('entrega: botones para elegir el GPS de cada uno (como en la revisión) ('+g.bt.length+')',g.bt.length===3&&/Billy/.test(g.bt.join())&&!g.sel);
  const g1=await p.evaluate(()=>{const st=__ev('st');st.gpsD.dispositivos=st.gpsD.dispositivos.slice(0,1);st.d.ubi={sid:'s1'};document.body.innerHTML=__ev('ubiForm')(st.servicios[0]);return {bt:document.querySelectorAll('#f_ubi [data-ugps]').length,viejo:!!document.getElementById('gpsBtn')}});
  T('1.9.25: reporte de la sala con un solo GPS: «Más reciente» + el botón de esa persona, sin el botón suelto',g1.bt===2&&!g1.viejo);
  T('las barras fijas se acomodan al alto real del encabezado y de la hora',/\.sala\.stk\{position:sticky;top:calc\(env\(safe-area-inset-top,0px\) \+ var\(--hdrh,62px\) \+ var\(--rjh,0px\)/.test(src)&&/scroll-padding-top/.test(src)&&/--rjh/.test(src));
  const off=fs.readFileSync(P+'/servidor/rcc-offline.js','utf8');
  T('descargas en Android e iPhone: guarda en Descargas/Custodiapp o abre Compartir',/RG\.guardarArchivo\(/.test(off)&&/navigator\.share\(\{ files:/.test(off)&&/function bajarBlob/.test(src));
  const jv=fs.readFileSync(P+'/movil/plugins/rcc-gps/android/src/main/java/com/custodiapp/gps/RccGpsPlugin.java','utf8');
  T('Android: el complemento guarda el archivo en Descargas (MediaStore)',/public void guardarArchivo\(PluginCall call\)/.test(jv)&&/MediaStore\.Downloads\.EXTERNAL_CONTENT_URI/.test(jv));
  const m=fs.readFileSync(P+'/escritorio/main.js','utf8');
  T('Windows y Mac: menú Edición (copiar y pegar funcionan en Mac) y permiso para pegar',/role: "paste"/.test(m)&&/"clipboard-read"/.test(m));
  T('Windows y Mac: las descargas van a Descargas con aviso «Toque para verlo»',/will-download/.test(m)&&/showItemInFolder/.test(m));
  const cap=JSON.parse(fs.readFileSync(P+'/movil/capacitor.config.json','utf8'));
  T('barra del teléfono con íconos claros también en el ingreso (SystemBars DARK)',cap.plugins&&cap.plugins.SystemBars&&cap.plugins.SystemBars.style==='DARK'&&/SB\.setStyle\(\{ style: "DARK" \}\)/.test(off));
  T('sin errores de JavaScript'+(errs[0]?' ('+errs[0]+')':''),errs.length===0);
 }finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})().catch(e=>{console.log('ERROR '+(e.stack||e));try{srv.close()}catch(x){}console.log(`\n${ok}/${n+1}`);process.exit(1)});
