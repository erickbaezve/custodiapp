// 1.9.0: las funciones que el superadministrador activa o desactiva en el panel de licencias se cumplen en el servidor
// (Notificaciones push, Difusión y Centro de seguridad), y los planes quedan escalonados (Empresarial ya no es casi igual a Total).
// Levanta un segundo servidor (puerto 8092) sobre la misma base de pruebas, con una licencia simulada en caché.
// Uso: S=<carpeta del servidor de pruebas> P=<raíz del proyecto> node pruebas/v190_licencia_funciones.js
const {execFileSync,spawn}=require('child_process');const S=process.env.S,P=process.env.P;const {entrarCon}=require(P+'/pruebas/_entrar.js');
const B='http://127.0.0.1:8092/api/index.php';
async function api(r,b,t){const h={'Content-Type':'application/json',Origin:'http://127.0.0.1:8092'};if(t)h.Authorization='Bearer '+t;const res=await fetch(B+'?r='+r,{method:b?'POST':'GET',headers:h,body:b?JSON.stringify(b):undefined});const j=await res.json().catch(()=>({}));j._s=res.status;return j}
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';"+c],{encoding:'utf8'});
// licencia en caché: activa, con las funciones indicadas (lo que no se nombra queda activo, como en el panel)
const lic=f=>php("ajuste_guardar('licencia_cache', json_encode(['estado'=>'activa','aviso'=>'','funciones'=>json_decode('"+JSON.stringify(f)+"',true),'_t'=>time()+3600]));");
const esperar=async()=>{for(let i=0;i<50;i++){try{await fetch('http://127.0.0.1:8092/');return true}catch(e){await new Promise(r=>setTimeout(r,100))}}return false};
(async()=>{
 // Planes del panel de licencias
 const pl=JSON.parse(execFileSync('php',['-r',"require '"+P+"/licencias/lib.php';$o=[];foreach(PLANES as $k=>$L)$o[$k]=$L[0]==='*'?array_keys(FUNCIONES):$L;$g=[];foreach(FUNCIONES_GRUPOS as $x)$g=array_merge($g,$x);echo json_encode(['p'=>$o,'f'=>array_keys(FUNCIONES),'g'=>$g]);"],{encoding:'utf8'}));
 const c=k=>pl.p[k].length;
 T('planes escalonados: Básico '+c('Básico')+' < Profesional '+c('Profesional')+' < Empresarial '+c('Empresarial')+' < Total '+c('Total'),c('Básico')<c('Profesional')&&c('Profesional')<c('Empresarial')&&c('Empresarial')<c('Total'));
 T('Total tiene al menos 5 funciones más que Empresarial ('+(c('Total')-c('Empresarial'))+')',c('Total')-c('Empresarial')>=5);
 T('cada plan incluye todo lo del anterior',['Profesional','Empresarial','Total'].every((k,i)=>pl.p[['Básico','Profesional','Empresarial'][i]].every(x=>pl.p[k].includes(x))));
 T('push, difusión y Centro de seguridad son funciones de la licencia',['push','difusion','centro_seguridad'].every(x=>pl.f.includes(x)));
 T('toda función aparece en un grupo del panel (y ninguna sobra)',pl.f.every(x=>pl.g.includes(x))&&pl.g.every(x=>pl.f.includes(x)));
 T('los planes solo nombran funciones que existen',Object.values(pl.p).flat().every(x=>pl.f.includes(x)));
 // Servidor con licencia
 const adm=await entrarCon('admin1');
 const sv=spawn('php',['-S','127.0.0.1:8092','-t',S+'/srv'],{env:Object.assign({},process.env,{RCC_LICENCIA_URL:'http://127.0.0.1:1/no',RCC_LICENCIA_CLAVE:'PRUEB-AAAAA-BBBBB-CCCCC'}),stdio:'ignore'});
 try{
  T('servidor con licencia levantado',await esperar());
  lic({push:false,difusion:false,centro_seguridad:false});
  let x=await api('push_panel',null,adm);T('push desactivado → Notificaciones bloqueadas (402)',x._s===402);
  x=await api('push_enviar',{grupo:'todos',titulo:'t',texto:'x'},adm);T('push desactivado → no se puede enviar (402)',x._s===402);
  x=await api('push_baja',{endpoint:'https://fcm.googleapis.com/x'},adm);T('la baja de push siempre se permite',x._s===200);
  x=await api('difusion_datos',null,adm);T('difusión desactivada → bloqueada (402)',x._s===402);
  x=await api('difusion_enviar',{id:'abc'},adm);T('difusión desactivada → no se puede enviar (402)',x._s===402);
  x=await fetch('http://127.0.0.1:8092/api/index.php?r=difusion_baja&t='+'0'.repeat(32));T('la baja de una lista de difusión siempre funciona',x.status===200);
  x=await api('centro_seguridad',null,adm);T('Centro de seguridad desactivado → bloqueado (402)',x._s===402);
  x=await api('centro_sesiones_cerrar_otras',{},adm);T('… y su cierre masivo de sesiones también (402)',x._s===402);
  x=await api('yo',null,adm);T('el resto del sistema sigue funcionando',x._s===200);
  lic({push:true,difusion:true,centro_seguridad:true});
  x=await api('push_panel',null,adm);T('al activarlas en la licencia vuelven: push',x._s===200);
  x=await api('difusion_datos',null,adm);T('… difusión',x._s===200);
  x=await api('centro_seguridad',null,adm);T('… Centro de seguridad',x._s===200);
  lic({});x=await api('push_panel',null,adm);T('licencias anteriores (sin estas funciones) las conservan',x._s===200);
 }finally{sv.kill();php("q(\"DELETE FROM ajustes WHERE clave='licencia_cache'\");");}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1);
})().catch(e=>{console.log('ERROR '+e.message);console.log(`\n${ok}/${n+1}`);process.exit(1)});
