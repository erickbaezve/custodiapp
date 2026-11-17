// 1.9.18: con el SOAT, la tecnomecánica, la licencia, el porte de arma o el certificado médico vencidos (del custodio, del chofer o
// del camión) el servicio no puede iniciar la ruta. Lo frena el servidor (también para el teléfono del custodio) y la pantalla avisa.
// Uso: S=<carpeta del servidor de pruebas> P=<raíz> node pruebas/v1918_vencidos.js (servidor en http://localhost:8095)
const fs=require('fs'),http=require('http'),path=require('path'),{execFileSync}=require('child_process');const {entrarCon,S}=require('./_entrar');
const P=process.env.P||path.resolve(__dirname,'..');const B='http://localhost:8095/api/index.php';let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
async function api(r,b,tok){const res=await fetch(B+'?r='+r,{method:'POST',headers:{'Content-Type':'application/json',Origin:'http://localhost:8095',Authorization:'Bearer '+tok},body:JSON.stringify(b)});return res.json()}
const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';require_once 'lib/docs.php';"+c]).toString();
let k=0;const op=(t,p,d)=>({id:'v1918_'+Date.now()+'_'+(k++),k:t,path:p,data:d});
const ayer=new Date(Date.now()-2*864e5).toISOString().slice(0,10),manana=new Date(Date.now()+30*864e5).toISOString().slice(0,10);
(async()=>{const A=await entrarCon('admin1'),X='q1918'+(Date.now()%100000),sync=ops=>api('sync',{cursor:1e12,ops},A);
 await sync([op('set','escoltas/e'+X,{nombre:'Cust V',cedula:'1',tel:'3000000000',armado:true,licVence:manana,soatVence:manana,tecnoVence:manana,permVence:ayer}),
  op('set','conductores/c'+X,{nombre:'Chof V',cedula:'2',tel:'3000000001',licVence:manana,medVence:manana}),
  op('set','camiones/k'+X,{placa:'VEN'+X.slice(-3),soatVence:ayer,tecnoVence:manana}),
  op('set','servicios/s'+X,{numero:'GV'+X,estado:'programado',placa:'VEN'+X.slice(-3),escolta:{escId:'e'+X,nombre:'Cust V'},conductor:{conId:'c'+X,nombre:'Chof V'}})]);
 let r=await sync([op('set','servicios/s'+X+'/reportes/r1',{t:new Date().toISOString(),estado:'ruta',novedadTipo:'Inicio de ruta',ubicacion:'Patio'})]);
 const e=(r.resultados[0]||{}).error||'';
 T('el servidor no deja iniciar la ruta: «'+e.slice(0,90)+'…»',r.resultados[0].ok===false&&/documentos vencidos/.test(e));
 T('dice qué está vencido: porte de arma del custodio y SOAT del camión',/Porte de arma del custodio Cust V/.test(e)&&/SOAT del camión VEN/.test(e)&&!/Tecnomecánica/.test(e));
 r=await sync([op('set','servicios/s'+X+'/reportes/r2',{t:new Date().toISOString(),estado:'ruta',novedadTipo:'Sin novedad',ubicacion:'Vía'})]);
 T('otros reportes no se frenan',r.resultados[0].ok===true);
 await sync([op('update','escoltas/e'+X,{permVence:manana}),op('update','camiones/k'+X,{soatVence:manana})]);
 r=await sync([op('set','servicios/s'+X+'/reportes/r3',{t:new Date().toISOString(),estado:'ruta',novedadTipo:'Inicio de ruta',ubicacion:'Patio'})]);
 T('con los documentos al día, inicia normal',r.resultados[0].ok===true);
 await sync([op('update','conductores/c'+X,{medVence:ayer})]);
 T('1.9.19: el detalle sale en inglés para quien usa el sistema en inglés',/Medical certificate of driver Chof V \(expired on/.test(php("echo implode(';',fichas_vencidas(doc_get('servicios/s"+X+"'),'en'));"))||/Medical certificate/.test(php("$s=doc_get('servicios/s"+X+"');echo implode(';',fichas_vencidas($s,'en'));")));
 T('certificado médico del chofer vencido también se detecta',/Certificado médico del chofer Chof V/.test(php("echo implode(';',fichas_vencidas(doc_get('servicios/s"+X+"')));")));
 php("q(\"DELETE FROM docs WHERE path LIKE '%"+X+"%'\");");
 // pantalla: aviso en el formulario de reporte y en programados
 const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
 const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
 await new Promise(r=>srv.listen(8083,'127.0.0.1',r));const {chromium}=require('playwright');const b=await chromium.launch();
 try{const p=await b.newPage();await p.goto('http://127.0.0.1:8083/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  const v=await p.evaluate(([ayer,manana])=>{const st=__ev('st');st.escoltas=[{id:'e1',nombre:'Ana',licVence:manana,soatVence:ayer,tecnoVence:manana}];st.conductores=[{id:'c1',nombre:'Luis',licVence:ayer}];st.camiones=[{id:'k1',placa:'ABC123',soatVence:manana,tecnoVence:manana}];
   const s={id:'x',estado:'programado',placa:'ABC 123',escolta:{escId:'e1'},conductor:{conId:'c1'}},vi=__ev('vencInicio'),t=__ev('vencInicioTxt');
   const ok2={id:'y',estado:'programado',placa:'ABC123',escolta:{escId:'e1'},sinEscolta:true,conductor:{}};return {l:vi(s),txt:t(s),limpio:vi(ok2)}},[ayer,manana]);
  T('pantalla: lista lo vencido ('+v.l.join(' | ')+')',v.l.length===2&&/SOAT del custodio Ana/.test(v.l[0])&&/Licencia del chofer Luis/.test(v.l[1]));
  T('pantalla: sin custodio y camión al día no hay bloqueo',v.limpio.length===0);
  T('pantalla: el mensaje explica qué hacer',/Actualice la ficha antes de salir/.test(v.txt)&&/documentos vencidos/.test(v.txt));
 }finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})().catch(e=>{console.log('ERROR '+(e.stack||e));console.log(`\n${ok}/${n+1}`);process.exit(1)});
