// 1.9.89: Centro de seguridad → «Probar mapa de las fotos»: dice si el servidor puede sellar las fotos con el mini mapa (GD, cURL,
// mapa de OpenStreetMap, nombre del lugar) y qué pedir al hosting si no. Solo coordinadores.
// Uso: S=<servidor de prueba> P=<proyecto> [PORT=8095] node pruebas/v1989_fotos_diag.js
const {execFileSync}=require('child_process'),fs=require('fs'),http=require('http'),path=require('path');
const S=process.env.S,P=process.env.P||path.resolve(__dirname,'..'),PORT=process.env.PORT||'8095';
const B='http://127.0.0.1:'+PORT+'/api/index.php',O='http://127.0.0.1:'+PORT;
const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';"+c]).toString();
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const srv=http.createServer((q,s)=>{if(q.url.split('?')[0]==='/app/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end('<!doctype html>'+fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={'));return}s.writeHead(404);s.end('')});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(0,'127.0.0.1',r));const b=await chromium.launch();
 try{
  const tk=JSON.parse(php(`$o=[];foreach(['admin','escolta'] as $r){q("DELETE FROM usuarios WHERE id='fd_$r'");q('INSERT INTO usuarios (id, rol, usuario, cedula, clave_hash, nombre, creado, activo) VALUES (?,?,?,?,?,?,?,1)',["fd_$r",$r,"fd_$r","fd_$r",'','Diag',ahora_ms()]);$o[$r]=crear_sesion(q1("SELECT * FROM usuarios WHERE id='fd_$r'"));}echo json_encode($o);`));
  const call=async w=>{const x=await fetch(B+'?r=fotos_diagnostico',{method:'POST',headers:{'Content-Type':'application/json',Origin:O,Authorization:'Bearer '+tk[w]},body:'{}'});return [x.status,await x.json().catch(()=>({}))]};
  const [s1,j1]=await call('admin'),[s2]=await call('escolta');
  T('el coordinador recibe el diagnóstico (GD, cURL, mapa, lugar)',s1===200&&['gd','curl','mapa','lugar'].every(k=>typeof j1[k]==='boolean'));
  T('un custodio no puede usarlo',s2===403);
  const p=await b.newPage();await p.goto('http://127.0.0.1:'+srv.address().port+'/app/');await p.waitForFunction(()=>typeof window.__ev==='function');
  const r=await p.evaluate(()=>{const st=__ev('st'),f=__ev('ctrFotosHtml');st.ctrF={gd:true,curl:true,mapa:true,lugar:true};const a=f();st.ctrF={gd:true,curl:true,mapa:false,lugar:false,detalle:'Could not resolve host'};const b=f();st.ctrF={gd:false,curl:true,mapa:false,lugar:false};const c=f();return{a,b,c}});
  T('todo bien: explica que si una foto sale sin mapa es porque el teléfono no dio la ubicación',/note ok/.test(r.a)&&/no dio la ubicación/.test(r.a));
  T('sin acceso al mapa: dice que las fotos salen sin mini mapa y qué pedir al hosting',/note bad/.test(r.b)&&/tile\.openstreetmap\.org/.test(r.b)&&/Could not resolve host/.test(r.b)&&/solo las coordenadas/.test(r.b));
  T('sin GD: dice que active la extensión GD de PHP',/extensión GD/.test(r.c));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{try{php(`foreach(['fd_admin','fd_escolta'] as $x){q('DELETE FROM sesiones WHERE usuario_id=?',[$x]);q('DELETE FROM usuarios WHERE id=?',[$x]);}`)}catch(e){}await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
