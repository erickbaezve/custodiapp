// 1.9.88: (1) paradas del servicio sin hora estimada y con la ubicación de la parada (enlace de Maps, WhatsApp o lat, lng; o la del
// punto guardado). (2) El reporte «En el punto de salida, esperando la carga» dice que el custodio llegó al origen y espera la carga
// (correo, asunto, link público y Telegram). Uso: S=<servidor de prueba> P=<proyecto> node pruebas/v1988_paradas_espera.js
const {execFileSync}=require('child_process'),fs=require('fs'),http=require('http'),path=require('path');
const P=process.env.P||path.resolve(__dirname,'..'),S=process.env.S;
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const srv=http.createServer((q,s)=>{if(q.url.split('?')[0]==='/app/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end('<!doctype html>'+fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={'));return}s.writeHead(404);s.end('')});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(0,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{const p=await b.newPage({viewport:{width:390,height:900},locale:'es-ES'});p.on('pageerror',e=>errs.push(e.message));await p.route(/cdnjs|tile|openstreetmap|osrm|google|unpkg/,r=>r.abort());
  await p.goto('http://127.0.0.1:'+srv.address().port+'/app/');await p.waitForFunction(()=>typeof window.__ev==='function');
  const r=await p.evaluate(()=>{const st=__ev('st');st.config={marca:{nombre:'E'}};st.catalog=Object.assign({},st.catalog||{},{puntos:[{nombre:'Peaje Guardado',coords:'7.81,-72.45'}]});
    const rr={paradasTxt:'Templo Historico\nPeaje Guardado'};const L=__ev('parLista')(rr);L[0].ub='https://www.google.com/maps/@7.8300,-72.4700,15z';const h=__ev('parEditor')(rr);
    const pc=__ev('parseCoords'),pcc=__ev('parCoords');const out=L.map(x=>pc(x.ub||"")||pcc(x.n));
    const txt=__ev('esperaTxt')({origen:'Villa Del Rosario (Táchira)'},{fuente:'escolta',porNombre:'Custodio',escoltaNombre:'Pedro Pérez'});
    const tg=__ev('tgHtml')({numero:'G',origen:'Villa Del Rosario (Táchira)',destino:'B',conductor:{},escolta:{}},{t:new Date().toISOString(),ubicacion:'Patio',novedadTipo:'En el punto de salida, esperando la carga',fuente:'escolta',escoltaNombre:'Pedro Pérez'},false);
    return{time:/type="time"/.test(h),parc:(h.match(/data-parc=/g)||[]).length,guard:/Ubicación del punto guardado/.test(h),out,txt,tg:/Llegó al punto de salida y espera la carga/.test(tg)&&/Pedro Pérez llegó al punto de salida en Villa Del Rosario/.test(tg)}});
  T('el editor de paradas ya no pide hora; cada parada tiene su campo de ubicación',!r.time&&r.parc===2);
  T('la ubicación se toma del enlace de Maps o, si es un punto guardado, de su ubicación ('+JSON.stringify(r.out)+')',r.out[0]==='7.83, -72.47'&&/^7\.81/.test(String(r.out[1]))&&r.guard);
  const h=fs.readFileSync(P+'/app/rastreo.html','utf8');
  T('al guardar el servicio cada parada queda con sus coordenadas (para que el GPS la marque sola)',h.includes('coords:parseCoords(x.ub||"")||parCoords(n)')&&!/hora:String\(x\.hora/.test(h));
  T('Telegram desde la app: «Llegó al punto de salida y espera la carga» con quién y dónde ('+r.txt+')',r.tg);
  if(S){const o=JSON.parse(execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';require_once 'lib/docs.php';require_once 'lib/correo_reporte.php';require_once 'lib/tg_sala.php';"+
     "$s=['numero'=>'ESP-88','cliente'=>'C','origen'=>'Villa Del Rosario (Táchira)','destino'=>'San Antonio','placa'=>'X','estado'=>'cargue'];$tx=tx_ini();doc_put('servicios/p1988',$s,'t');if($tx)tx_ok();"+
     "$r=['t'=>gmdate('c'),'ubicacion'=>'Patio de carga','novedadTipo'=>'En el punto de salida, esperando la carga','estado'=>'cargue','porNombre'=>'Custodio','escoltaNombre'=>'Pedro Pérez','fuente'=>'escolta'];"+
     "$GLOBALS['CREP_TPL_FORZADO']='A';$a=crep_armar('p1988',$s,$r,['att'=>[]]);echo json_encode(['h'=>$a['htmlBody'],'sub'=>$a['subject'],'tg'=>tgs_tg_html($s,$r,[['Novedad','x']],'')]);"]).toString());
   T('correo: título «Llegó al punto de salida y espera la carga» y detalle con quién y dónde',o.h.includes('Llegó al punto de salida y espera la carga')&&o.h.includes('El custodio Pedro Pérez llegó al punto de salida en Villa Del Rosario (Patio de carga) y está esperando que carguen el camión.'));
   T('asunto del correo con el texto nuevo ('+o.sub+')',o.sub.includes('Llegó al punto de salida y espera la carga')&&!o.sub.includes('Su carga salió'));
   T('Telegram de la sala: tarjeta «🕓 Llegó al punto de salida…» con el detalle',o.tg.includes('🕓 Llegó al punto de salida y espera la carga')&&o.tg.includes('está esperando que carguen el camión'));
   const api=fs.readFileSync(P+'/servidor/api/index.php','utf8');T('link público con el mismo texto',api.includes("'novedad' => ($ESP = crep_espera($d, $s)) ? $ESP['tit']"));}
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
