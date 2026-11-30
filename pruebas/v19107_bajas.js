// 1.9.107 (pedido del dueño): la sala ve los correos que se dieron de baja y el sistema avisa si vuelve a agregar uno.
// Uso: S=<carpeta del servidor de pruebas> node pruebas/v19107_bajas.js
const {S,rs,entrarCon}=require('./_entrar');rs();
const O='http://localhost:8095',B=O+'/api/index.php';let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const api=async(r,b,tok,metodo)=>{const h={Origin:O};if(tok)h.Authorization='Bearer '+tok;if(b)h['Content-Type']='application/json';const x=await fetch(B+'?r='+r,{method:metodo||(b?'POST':'GET'),headers:h,body:b?JSON.stringify(b):undefined});const j=await x.json().catch(()=>({}));j._s=x.status;return j};
const mail='baja'+process.pid+'@ejemplo.com';
(async()=>{
  const f=await fetch(B+'?r=baja',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'correo='+encodeURIComponent(mail)});
  T('1) la persona se da de baja con el enlace del correo ('+f.status+')',f.status===200&&/Listo/.test(await f.text()));
  const A=await entrarCon('oper1');
  const L=await api('correos_baja',null,A);const b=(L.bajas||[]).find(x=>x.correo===mail);
  T('2) la sala ve el correo en la lista de bajas, con la fecha',!!b&&!!b.t&&!b.reactivado);
  const R=await api('correos_baja',{accion:'reactivar',correo:mail},A);
  const L2=await api('correos_baja',null,A);const b2=(L2.bajas||[]).find(x=>x.correo===mail);
  T('3) al volver a agregarlo a sabiendas queda registrado quién lo reactivó',R._s===200&&b2&&b2.reactivado&&!!b2.reactivado.por);
  const V=await entrarCon('vis1');const lv=await api('correos_baja',null,V);
  T('4) un visitante no ve la lista ('+lv._s+')',lv._s===403);
  await fetch(B+'?r=baja',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'correo='+encodeURIComponent(mail)});
  const L3=await api('correos_baja',null,A);const b3=(L3.bajas||[]).find(x=>x.correo===mail);
  T('5) si se da de baja otra vez, vuelve a avisar',b3&&!b3.reactivado);
  console.log('\n'+ok+'/'+n);process.exit(ok===n?0:1)
})().catch(e=>{console.error(e);process.exit(1)});
