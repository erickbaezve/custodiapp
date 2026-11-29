// 1.9.106 (app 1.5.35): «Descargar cumplido» e «informe» siempre: r=enlace_servicio da el enlace público del servicio (y lo crea si
// falta) a quien puede ver el servicio; a los demás, «no encontrado». Uso: S=<carpeta del servidor de pruebas> node pruebas/v19106_enlace_servicio.js
const {execFileSync}=require('child_process');const {S,rs,entrarCon}=require('./_entrar');rs();
const O='http://localhost:8095',B=O+'/api/index.php';let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const post=async(r,b,tok)=>{const h={'Content-Type':'application/json',Origin:O};if(tok)h.Authorization='Bearer '+tok;const x=await fetch(B+'?r='+r,{method:'POST',headers:h,body:JSON.stringify(b)});const j=await x.json().catch(()=>({}));j._s=x.status;return j};
const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';require_once 'lib/docs.php';"+c]).toString();
const sid='enl'+process.pid;
php(`doc_put('servicios/${sid}',['numero'=>'ENL-1','cliente'=>'Cliente Enlace','origen'=>'A','destino'=>'B','estado'=>'entregado'],'servidor');`);
(async()=>{
  const sin=await post('enlace_servicio',{servicioId:sid});
  T('1) sin sesión no da el enlace ('+sin._s+')',sin._s===401);
  const op=await entrarCon('oper1');
  const r=await post('enlace_servicio',{servicioId:sid},op);
  T('2) la sala obtiene el enlace aunque el servicio no lo tenía ('+r._s+')',r._s===200&&/^[0-9a-f]{24}$/.test(r.token||''));
  const g=JSON.parse(php(`echo json_encode(doc_get('servicios/${sid}'));`));
  T('3) el enlace queda guardado en el servicio',g.tokenPublico===r.token);
  const r2=await post('enlace_servicio',{servicioId:sid},op);
  T('4) la segunda vez devuelve el mismo enlace',r2.token===r.token);
  const vis=await entrarCon('vis1');
  const v=await post('enlace_servicio',{servicioId:sid},vis);
  T('5) un visitante de otra empresa no lo obtiene ('+v._s+')',v._s===404&&!v.token);
  const no=await post('enlace_servicio',{servicioId:'noexiste'},op);
  T('6) servicio que no existe: 404',no._s===404);
  console.log('\n'+ok+'/'+n);process.exit(ok===n?0:1)
})().catch(e=>{console.error(e);process.exit(1)});
