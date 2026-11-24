// 1.9.66 (auditoría AUTH-03): el primer paso del ingreso responde igual para una cédula de custodio registrada y una que no existe
// (antes la registrada devolvía su tipo de documento, y así se podía saber qué cédulas existen). Uso: S=<servidor> node pruebas/v1966_auditoria_api.js
const {execFileSync}=require('child_process');const S=process.env.S;
const B='http://localhost:8095/api/index.php',H={'Content-Type':'application/json',Origin:'http://localhost:8095'};
const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';"+c]).toString();
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
async function api(r,b){const res=await fetch(B+'?r='+r,{method:'POST',headers:H,body:JSON.stringify(b)});const j=await res.json().catch(()=>({}));j._s=res.status;return j}
(async()=>{try{
  php(`doc_put('invitaciones/' . hash('sha256', 'esc:' . doc_norm('7766554', 'V')), ['rol' => 'escolta', 'nombre' => 'Cédula Registrada', 'docTipo' => 'V', 'documento' => '7766554'], 't');`);
  const a=await api('login_paso',{usuario:'7766554'}),b=await api('login_paso',{usuario:'7766553'});
  const forma=x=>JSON.stringify(Object.keys(x).filter(k=>k!=='paso'&&k!=='_s').sort().map(k=>[k,x[k]]));
  T('cédula registrada y no registrada: misma respuesta ('+forma(a)+' / '+forma(b)+')',a._s===200&&b._s===200&&a.escolta===true&&b.escolta===true&&forma(a)===forma(b));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{php(`doc_put('invitaciones/' . hash('sha256', 'esc:' . doc_norm('7766554', 'V')), null, 't');`);console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)}})();
