// 1.9.7: notificaciones push en la app nativa de Android con Firebase Cloud Messaging (configurado en Integraciones).
// Levanta un Google simulado (OAuth + FCM, puerto 8091) y un segundo servidor del sistema (8092) sobre la misma base de pruebas.
// Uso: S=<carpeta del servidor de pruebas> P=<raíz del proyecto> node pruebas/v197_push_fcm.js
const http=require('http'),crypto=require('crypto'),fs=require('fs'),{execFileSync,spawn}=require('child_process');const S=process.env.S,P=process.env.P;const {entrarCon}=require(P+'/pruebas/_entrar.js');
const B='http://127.0.0.1:8092/api/index.php',W=ms=>new Promise(r=>setTimeout(r,ms));
async function api(r,b,t,qs){const h={'Content-Type':'application/json',Origin:'http://127.0.0.1:8092'};if(t)h.Authorization='Bearer '+t;const res=await fetch(B+'?r='+r+(qs||''),{method:b?'POST':'GET',headers:h,body:b?JSON.stringify(b):undefined});const tx=await res.text();let j={};try{j=JSON.parse(tx)}catch(e){}j._s=res.status;j._raw=tx;return j}
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';require_once 'lib/docs.php';"+c],{encoding:'utf8'});
const PAQ='com.rastreocargacritica.app';
const gs=(proy,paq)=>JSON.stringify({project_info:{project_number:'123456789012',project_id:proy},client:[{client_info:{mobilesdk_app_id:'1:123456789012:android:abcdef0123456789',android_client_info:{package_name:paq||PAQ}},api_key:[{current_key:'AIzaSyPrueba_123456789'}]}]});
const {privateKey,publicKey}=crypto.generateKeyPairSync('rsa',{modulusLength:2048});const pem=privateKey.export({type:'pkcs8',format:'pem'});
const cuenta=proy=>JSON.stringify({type:'service_account',project_id:proy,client_email:'firebase-adminsdk@'+proy+'.iam.gserviceaccount.com',private_key:pem,token_uri:'https://malicioso.example/token'});
(async()=>{
 const G={oauth:[],fcm:[]},muertos=new Set();
 const fake=http.createServer((q,s)=>{let b='';q.on('data',d=>b+=d);q.on('end',()=>{
   if(q.url==='/token'){const as=new URLSearchParams(b).get('assertion')||'';const [h,p,sg]=as.split('.');let valida=false,cl={};try{valida=crypto.verify('RSA-SHA256',Buffer.from(h+'.'+p),publicKey,Buffer.from(sg,'base64url'));cl=JSON.parse(Buffer.from(p,'base64url'))}catch(e){}
     G.oauth.push({valida,cl});s.writeHead(valida?200:401,{'Content-Type':'application/json'});s.end(JSON.stringify(valida?{access_token:'ya29.prueba',expires_in:3600}:{error:'invalid_grant'}));return}
   const j=JSON.parse(b||'{}');G.fcm.push({url:q.url,auth:q.headers.authorization,body:j});const tk=j.message&&j.message.token;
   if(muertos.has(tk)){s.writeHead(404,{'Content-Type':'application/json'});s.end(JSON.stringify({error:{status:'NOT_FOUND',details:[{errorCode:'UNREGISTERED'}]}}));return}
   s.writeHead(200,{'Content-Type':'application/json'});s.end(JSON.stringify({name:'projects/x/messages/1'}))})}).listen(8091);
 const cfgF=S+'/srv/config.local.php',cfgOrig=fs.readFileSync(cfgF);
 php("q(\"DELETE FROM ajustes WHERE clave IN ('fcm_app','fcm_tok','licencia_cache') OR clave LIKE 'lim:%'\");");
 const adm=await entrarCon('admin1'),op=await entrarCon('oper1');
 const sv=spawn('php',['-S','127.0.0.1:8092','-t',S+'/srv'],{env:Object.assign({},process.env,{RCC_FCM_OAUTH:'http://127.0.0.1:8091/token',RCC_FCM_BASE:'http://127.0.0.1:8091'}),stdio:'ignore'});
 try{
  for(let i=0;i<50;i++){try{await fetch('http://127.0.0.1:8092/');break}catch(e){await W(100)}}
  let x=await api('push_fcm_cfg',null,adm);T('sin configurar: no está listo',x._s===200&&x.listo===false&&x.paquete===PAQ);
  x=await api('push_fcm_cfg',null,op);T('un operador no puede ver ni cambiar Firebase (403)',x._s===403);
  x=await api('push_fcm_cfg',{google_services:'{"hola":1}'},adm);T('google-services.json inválido → rechazado',x._s===400);
  x=await api('push_fcm_cfg',{google_services:gs('rcc-prueba','com.otra.app')},adm);T('sin la app Android de Custodiapp → explica el paquete',x._s===400&&(x.mensaje||'').includes(PAQ));
  x=await api('push_fcm_cfg',{cuenta:'{"type":"user"}'},adm);T('clave de cuenta de servicio inválida → rechazada',x._s===400);
  x=await api('push_fcm_cfg',{google_services:gs('rcc-prueba'),cuenta:cuenta('otro-proyecto')},adm);T('archivos de proyectos distintos → avisa',x._s===400&&/proyectos distintos/.test(x.mensaje||''));
  x=await api('push_fcm_cfg',{google_services:gs('rcc-prueba'),cuenta:cuenta('rcc-prueba')},adm);T('con los dos archivos del mismo proyecto: listo',x._s===200&&x.listo===true&&x.app.projectId==='rcc-prueba');
  const cfgTxt=fs.readFileSync(cfgF,'utf8');T('la clave privada queda cifrada en config.local.php (no en claro)',/'fcm_cuenta' => 'enc:v1:/.test(cfgTxt)&&!cfgTxt.includes('PRIVATE KEY'));
  T('la clave privada nunca vuelve al navegador',!x._raw.includes('PRIVATE')&&!x._raw.includes('private_key'));
  x=await api('push_fcm_cfg',{probar:1},adm);const o=G.oauth.pop()||{};
  T('«Probar conexión»: JWT firmado con la cuenta de servicio y válido',x._s===200&&o.valida===true&&o.cl.iss==='firebase-adminsdk@rcc-prueba.iam.gserviceaccount.com'&&o.cl.scope==='https://www.googleapis.com/auth/firebase.messaging');
  T('el JWT va a Google (no al token_uri que trae el archivo subido)',o.cl.aud==='https://oauth2.googleapis.com/token');
  x=await api('push_fcm_app',null,op);T('la app recibe solo los datos públicos de Firebase',x._s===200&&x.firebase&&x.firebase.apiKey==='AIzaSyPrueba_123456789'&&x.firebase.senderId==='123456789012'&&!x._raw.includes('private'));
  x=await api('push_fcm_registrar',{token:'mal token!'},op);T('token de teléfono inválido → rechazado',x._s===400);
  const tk1='fcmTokenPrueba1:APA91b'+'x'.repeat(120),tk2='fcmTokenPrueba2:APA91b'+'y'.repeat(120);
  x=await api('push_fcm_registrar',{token:tk1},op);T('registrar el teléfono (token de Firebase)',x._s===200);
  // custodio con la app nativa: dos teléfonos (uno dado de baja en Google)
  const eu=php("$id='p197esc';q('DELETE FROM usuarios WHERE id=?',[$id]);q('INSERT INTO usuarios (id, rol, usuario, clave_hash, nombre, creado) VALUES (?,?,?,?,?,?)',[$id,'escolta','p197esc','','Custodio FCM',ahora_ms()]);require_once 'lib/push.php';push_esquema();q('DELETE FROM push_subs WHERE usuario_id=?',[$id]);foreach(['"+tk1+"','"+tk2+"'] as $t)q('INSERT INTO push_subs (usuario_id, endpoint, p256dh, auth, agente, creado) VALUES (?,?,?,?,?,?)',[$id,'fcm:'.$t,'','','App Android',ahora_ms()]);echo $id;");
  muertos.add(tk2);
  x=await api('push_enviar',{grupo:'personas',ids:[eu],titulo:'Reunión 7:00',texto:'Presentarse en la base'},adm);
  const m=G.fcm.filter(f=>f.body.message&&f.body.message.token===tk1)[0]||{};
  T('el aviso sale a Firebase (API v1, proyecto de la empresa) y la persona cuenta como avisada',x._s===200&&x.ok===1&&/\/v1\/projects\/rcc-prueba\/messages:send$/.test(m.url||'')&&m.auth==='Bearer ya29.prueba');
  T('mensaje de datos con título, texto y prioridad alta (lo muestra la app aunque esté cerrada)',m.body&&m.body.message.data.t==='Reunión 7:00'&&m.body.message.data.b==='Presentarse en la base'&&m.body.message.android.priority==='HIGH'&&!m.body.message.notification);
  const quedan=php("echo q1(\"SELECT COUNT(*) n FROM push_subs WHERE usuario_id='p197esc'\")['n'];");
  T('el teléfono dado de baja en Google se borra solo ('+x.quitadas+')',x.quitadas===1&&quedan==='1');
  T('el token de acceso se reutiliza (no se pide uno por aviso)',G.oauth.length===0);
  x=await api('push_fcm_cfg',{quitar:1},adm);T('quitar la configuración',x._s===200&&x.listo===false&&x.app===null);
  x=await api('push_fcm_app',null,op);T('sin configuración, la app no recibe datos de Firebase',x._s===200&&x.firebase===null);
 }finally{sv.kill();fake.close();fs.writeFileSync(cfgF,cfgOrig);php("q(\"DELETE FROM usuarios WHERE id='p197esc'\");q(\"DELETE FROM push_subs WHERE endpoint LIKE 'fcm:%'\");q(\"DELETE FROM ajustes WHERE clave IN ('fcm_app','fcm_tok')\");");}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1);
})().catch(e=>{console.log('ERROR '+e.stack);console.log(`\n${ok}/${n+1}`);process.exit(1)});
