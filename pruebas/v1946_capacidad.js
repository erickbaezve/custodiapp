// 1.9.46: capacidad para miles de conectados. El tiempo real («espera») consulta el último cambio en caché (una consulta
// por segundo para todo el servidor) y se puede dejar solo para la sala: custodios, choferes y visitantes reciben «off» al
// instante sin ocupar un proceso. Uso: S=<carpeta del servidor de pruebas> P=<raíz> node pruebas/v1946_capacidad.js
const fs=require('fs'),{execFileSync}=require('child_process');const S=process.env.S,P=process.env.P;const {entrarCon}=require(P+'/pruebas/_entrar.js');
const B='http://localhost:8095/api/index.php';
async function api(r,b,t,qs){const h={'Content-Type':'application/json',Origin:'http://localhost:8095'};if(t)h.Authorization='Bearer '+t;const t0=Date.now();const res=await fetch(B+'?r='+r+(qs||''),{method:b?'POST':'GET',headers:h,body:b?JSON.stringify(b):undefined});const j=await res.json().catch(()=>({}));j._s=res.status;j._ms=Date.now()-t0;return j}
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';"+c],{encoding:'utf8'});
(async()=>{const adm=await entrarCon('admin1'),op=await entrarCon('oper1'),vis=await entrarCon('vis1');
 try{
  let x=await api('tiempo_real_cfg',null,op);T('solo el coordinador ve el ajuste de tiempo real (403)',x._s===403);
  x=await api('tiempo_real_cfg',null,adm);T('por omisión: tiempo real para todos',x._s===200&&x.todos===true&&x.campo===true);
  const APCU=x.apcu===true; // con APCu la caché queda en memoria y no se escribe el archivo
  x=await api('tiempo_real_cfg',{todos:1,campo:0},adm);T('el coordinador lo deja solo para la sala',x.todos===true&&x.campo===false);
  x=await api('espera',{cursor:999999999},vis);T('un visitante recibe «off» al instante, sin ocupar el proceso ('+x._ms+' ms)',x.off===true&&x._ms<1500);
  x=await api('espera',{cursor:0},op);T('la sala sigue con tiempo real (avisa el cambio enseguida)',x.cambio===true&&!x.off&&x._ms<3000);
  T('el último cambio queda en caché para todas las pantallas ('+(APCU?'APCu':'archivo')+')',APCU||/^\d+\.\d+\|\d+$/.test(fs.existsSync(S+'/srv/datos/rev.cache')?fs.readFileSync(S+'/srv/datos/rev.cache','utf8'):''));
  const r=JSON.parse(php("echo json_encode([rev_max_cache(), (int) q1('SELECT MAX(rev) m FROM docs')['m']]);"));T('la caché da el mismo número que la base',r[0]===r[1]);
  x=await api('tiempo_real_cfg',{todos:0,campo:0},adm);x=await api('espera',{cursor:999999999},op);T('con el tiempo real apagado para todos, responde al instante (antes dormía 8 s)',x.off===true&&x._ms<1500);
  T('el archivo de caché (si se usa) está en datos/ (no se sirve por web)',(APCU||fs.existsSync(S+'/srv/datos/rev.cache'))&&fs.readFileSync(P+'/servidor/datos/.htaccess','utf8').includes('Require all denied'));
 }finally{await api('tiempo_real_cfg',{todos:1,campo:1},adm)}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})().catch(e=>{console.log('ERROR '+e.stack);process.exit(1)});
