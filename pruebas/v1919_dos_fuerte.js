// 1.9.19: doble factor fuerte obligatorio para coordinadores. Con «Coordinadores: solo con app de códigos o passkey» encendido:
// el coordinador sin app ni passkey entra con aviso y 7 días de plazo; vencido el plazo no entra; con app de códigos solo se le
// pide la app (no un código por correo o Telegram); no puede quitar su único método fuerte; restablecer da otros 7 días.
// Uso: S=<carpeta del servidor de pruebas> node pruebas/v1919_dos_fuerte.js (servidor en http://localhost:8095)
const {execFileSync}=require('child_process');const {rs,entrarCon,S}=require('./_entrar');
const B='http://localhost:8095/api/index.php',H={'Content-Type':'application/json',Origin:'http://localhost:8095'};let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
async function api(r,b,tok){const h=Object.assign({},H);if(tok)h.Authorization='Bearer '+tok;const res=await fetch(B+'?r='+r,{method:b?'POST':'GET',headers:h,body:b?JSON.stringify(b):undefined});const j=await res.json().catch(()=>({}));j._s=res.status;return j}
const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';require_once 'lib/docs.php';require_once 'lib/seguridad.php';"+c]).toString();
const uid=php("echo q1(\"SELECT id FROM usuarios WHERE usuario='admin1'\")['id'];");
const pol=on=>php("db()->beginTransaction();$g=doc_get('config/general')?:[];$g['seguridad']=($g['seguridad']??[]);$g['seguridad']['adminFuerte']="+(on?'true':'false')+";doc_put('config/general',$g,'test');db()->commit();");
(async()=>{try{
 php("ajuste_guardar('fuerte_plazo:"+uid+"','');q('UPDATE usuarios SET totp=NULL WHERE id=?',['"+uid+"']);ajuste_guardar('passkeys:"+uid+"','');");
 pol(false);let A=await entrarCon('admin1');let y=await api('yo',null,A);
 T('con la opción apagada no hay aviso',!!A&&y.fuerte_dias===undefined);
 pol(true);A=await entrarCon('admin1');y=await api('yo',null,A);
 T('encendida: el coordinador sin app ni passkey entra con plazo ('+y.fuerte_dias+' días)',!!A&&y.fuerte_dias>=6&&y.fuerte_dias<=7);
 php("ajuste_guardar('fuerte_plazo:"+uid+"',(string)(time()-60));");rs();
 const p=await api('login_paso',{usuario:'admin1'});const r=await api('login',{usuario:'admin1',paso:p.paso,sin_clave:1});
 T('con el plazo vencido no entra y se explica cómo salir ('+r._s+')',r._s===403&&/coordinador principal/.test(r.mensaje||r.error||''));
 // con app de códigos: solo la app
 const sec='JBSWY3DPEHPK3PXP';php("q('UPDATE usuarios SET totp=? WHERE id=?',[cifrar('"+sec+"'),'"+uid+"']);ajuste_guardar('2fa_metodo:"+uid+"','correo');");rs();
 const p2=await api('login_paso',{usuario:'admin1'});const r2=await api('login',{usuario:'admin1',paso:p2.paso,sin_clave:1});
 T('con app de códigos se pide la app aunque su principal sea el correo ('+r2.metodo+')',r2.requiere_codigo&&r2.metodo==='app'&&!(r2.alternos||[]).some(x=>['correo','telegram','sms','whatsapp'].includes(x)));
 const r3=await api('login',{usuario:'admin1',paso:p2.paso,sin_clave:1,metodo:'correo'});
 T('pedir el código por correo no funciona',r3.metodo==='app');
 const cod=php("ajuste_guardar('totp_ult:"+uid+"','');echo totp_codigo('"+sec+"',(int)floor(time()/30));").trim();rs();
 const r4=await api('login',{usuario:'admin1',paso:p2.paso,sin_clave:1,metodo:'app',codigo:cod});
 T('con el código de la app entra',!!r4.token&&r4.usuario&&r4.usuario.fuerte_dias===undefined);
 // equipo de confianza ganado con un código por correo: no se salta la app
 // (el ingreso sin clave siempre pide la verificación; esta regla protege si algún día se recuerdan equipos)
 const dv='equipo-por-correo-'+Date.now();php("$c=json_decode(ajuste('2fa_disp:"+uid+"','[]'),true)?:[];$c[]=hash('sha256','"+dv+"');ajuste_guardar('2fa_disp:"+uid+"',json_encode($c));");rs();
 const p6=await api('login_paso',{usuario:'admin1'});const r6=await api('login',{usuario:'admin1',paso:p6.paso,sin_clave:1,dispositivo:dv});
 T('un equipo de confianza ganado con un código por correo debe pasar por la app',!r6.token&&r6.metodo==='app');
 const q1=await api('dos_pasos',{accion:'quitar'},r4.token);
 T('no puede quitar su único método fuerte',/configure otro de esos métodos/.test(q1.mensaje||q1.error||''));
 // restablecer: otros 7 días
 php("ajuste_guardar('fuerte_plazo:"+uid+"',(string)(time()-60));");
 const ex=await api('usuario_dos_reset',{uid},r4.token);
 T('restablecer la verificación borra el plazo vencido',ex.ok===true&&php("echo ajuste('fuerte_plazo:"+uid+"','');").trim()==='');
 const src=require('fs').readFileSync(S+'/srv/lib/auth.php','utf8');
 T('emergencia: dos_fuerte_off en config.local.php apaga la exigencia',/cfg\('dos_fuerte_off'\)/.test(src));
 }finally{pol(false);php("ajuste_guardar('fuerte_plazo:"+uid+"','');q('UPDATE usuarios SET totp=NULL WHERE id=?',['"+uid+"']);");}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})().catch(e=>{console.log('ERROR '+(e.stack||e));console.log(`\n${ok}/${n+1}`);process.exit(1)});
