// 1.9.104 (app 1.5.29): la app Android manda sus cierres a la bitácora de auditoría (app_fallo), y Firebase acepta la app nativa (com.custodiapp.campo).
// Uso: S=<carpeta de trabajo del servidor de pruebas> node pruebas/v19104_app_fallo.js
const {execFileSync}=require('child_process');const {entrarCon,S}=require('./_entrar');
const B='http://localhost:8095/api/index.php';let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const post=async(r,b,tok)=>{const h={'Content-Type':'application/json',Origin:'http://localhost:8095'};if(tok)h.Authorization='Bearer '+tok;const x=await fetch(B+'?r='+r,{method:'POST',headers:h,body:JSON.stringify(b)});const j=await x.json().catch(()=>({}));j._s=x.status;return j};
const bit=()=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';echo json_encode(q(\"SELECT accion, detalle, nivel, despues FROM auditoria WHERE accion='app_fallo' ORDER BY id DESC LIMIT 1\")->fetch());"]).toString();
(async()=>{
  const sin=await post('app_fallo',{mensaje:'x'});
  T('sin sesión no se acepta ('+sin._s+')',sin._s===401);
  const tok=await entrarCon('oper1');
  const r=await post('app_fallo',{t:'2026-11-29T10:00:00Z',tipo:'cierre',version:'1.5.29',android:'15',telefono:'Samsung SM-A556',mensaje:'MissingFormatArgumentException: Format specifier %2$s',pila:'at NuevoServicio.kt:177\n'.repeat(400)},tok);
  T('con sesión se registra ('+r._s+')',r._s===200&&r.ok===true);
  const b=JSON.parse(bit()||'{}');
  T('queda en la bitácora con versión, teléfono y error',/v1\.5\.29/.test(b.detalle||'')&&/SM-A556/.test(b.detalle||'')&&/MissingFormatArgument/.test(b.detalle||''));
  T('nivel «aviso», resumen corto y la pila en el detalle ampliado',b.nivel==='aviso'&&(b.detalle||'').length<=255&&/NuevoServicio\.kt:177/.test(b.despues||'')&&(b.despues||'').length<=4000);
  // Firebase: el google-services.json puede traer solo la app nativa (com.custodiapp.campo)
  const adm=await entrarCon('admin1');
  const gs=JSON.stringify({project_info:{project_id:'rcc-nativa',project_number:'123456789'},client:[{client_info:{mobilesdk_app_id:'1:123456789:android:abc123',android_client_info:{package_name:'com.custodiapp.campo'}},api_key:[{current_key:'AIzaPrueba123'}]}]});
  const g=await post('push_fcm_cfg',{google_services:gs},adm);
  T('Firebase: se acepta el archivo con solo la app nativa ('+g._s+')',g._s===200&&g.app&&g.app.projectId==='rcc-nativa');
  const ap=JSON.parse(execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';require 'lib/fcm.php';echo json_encode(fcm_app());"]).toString());
  T('y guarda el appId de la app nativa',ap.appIdNativa==='1:123456789:android:abc123'&&ap.apiKeyNativa==='AIzaPrueba123');
  await post('push_fcm_cfg',{quitar:1},adm);
  console.log('\n'+ok+'/'+n);process.exit(ok===n?0:1)})().catch(e=>{console.error(e);process.exit(1)});
