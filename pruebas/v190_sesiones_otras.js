// 1.9.0: el coordinador cierra de una vez todas las sesiones abiertas menos la suya (pedido del dueño: evitar fugas de información).
// Uso: S=<carpeta del servidor de pruebas> P=<raíz del proyecto> node pruebas/v190_sesiones_otras.js
const {entrarCon}=require(process.env.P+'/pruebas/_entrar.js');
const B='http://localhost:8095/api/index.php';
async function api(r,b,t,metodo){const h={'Content-Type':'application/json',Origin:'http://localhost:8095'};if(t)h.Authorization='Bearer '+t;const res=await fetch(B+'?r='+r,{method:metodo||(b?'POST':'GET'),headers:h,body:b?JSON.stringify(b):undefined});const j=await res.json().catch(()=>({}));j._s=res.status;return j}
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
(async()=>{
 const adm=await entrarCon('admin1'),adm2=await entrarCon('admin1'),op=await entrarCon('oper1'),vis=await entrarCon('vis1');
 T('se obtuvieron 4 sesiones de prueba',[adm,adm2,op,vis].every(Boolean));
 let x=await api('centro_sesiones_cerrar_otras',{},op);T('un operador no puede cerrar las sesiones de todos (403)',x._s===403);
 x=await api('centro_sesiones_cerrar_otras',{});T('sin sesión no se puede (401)',x._s===401);
 x=await api('centro_sesiones_cerrar_otras',null,adm);T('exige POST (405)',x._s===405);
 T('las otras sesiones siguen activas antes de cerrar',(await api('centro_seguridad',null,adm2))._s===200&&(await api('yo',null,op))._s===200&&(await api('yo',null,vis))._s===200);
 x=await api('centro_sesiones_cerrar_otras',{},adm);T('el coordinador cierra todas las demás ('+x.cerradas+')',x._s===200&&x.cerradas>=3);
 T('la propia sesión del coordinador sigue activa',(await api('centro_seguridad',null,adm))._s===200);
 const c=await api('centro_seguridad',null,adm);T('solo queda abierta la sesión propia',(c.sesiones||[]).length===1&&c.sesiones[0].actual===true);
 T('la otra sesión del mismo coordinador quedó cerrada (401)',(await api('centro_seguridad',null,adm2))._s===401);
 T('la sesión del operador quedó cerrada (401)',(await api('yo',null,op))._s===401);
 T('la sesión del visitante quedó cerrada (401)',(await api('yo',null,vis))._s===401);
 const a=await api('auditoria',null,adm);T('queda registrado en la bitácora de seguridad',JSON.stringify(a).includes('Todas menos la del coordinador'));
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1);
})().catch(e=>{console.log('ERROR '+e.message);console.log(`\n${ok}/${n+1}`);process.exit(1)});
