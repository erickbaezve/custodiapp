// 1.9.44: Telegram con una cuenta normal (TelegramApiServer simulado en 127.0.0.1:8093, sobre MadelineProto): configuración
// solo del coordinador, inicio de sesión (número → código → contraseña de dos pasos), webhook con clave secreta, chats de
// personas, grupos y canales, historial, responder, escribir a alguien nuevo por @usuario o por número (con tope diario y
// espera), sincronizar y acceso con usuario y clave. Uso: S=<carpeta del servidor de pruebas> P=<raíz> node pruebas/v1944_tg_cuenta.js
const http=require('http'),fs=require('fs'),{execFileSync}=require('child_process');const S=process.env.S,P=process.env.P;const {entrarCon}=require(P+'/pruebas/_entrar.js');
const B='http://localhost:8095/api/index.php',W=ms=>new Promise(r=>setTimeout(r,ms));
async function api(r,b,t,qs){const h={'Content-Type':'application/json',Origin:'http://localhost:8095'};if(t)h.Authorization='Bearer '+t;const res=await fetch(B+'?r='+r+(qs||''),{method:b?'POST':'GET',headers:h,body:b?JSON.stringify(b):undefined});const j=await res.json().catch(()=>({}));j._s=res.status;return j}
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';require_once 'lib/docs.php';"+c],{encoding:'utf8'});
const AUTH='Basic '+Buffer.from('sala:clave-prueba-123').toString('base64');
const U={777:{_:'user',id:777,first_name:'Ana',last_name:'Cliente',username:'anacliente'},888:{_:'user',id:888,first_name:'Luis',last_name:'Custodio',username:'luiscus'},999:{_:'user',id:999,first_name:'Pedro',last_name:'Nuevo',username:'pedronuevo'}};
const X={logged:false,paso:'',hook:'',env:[],mid:1000,imp:[]};
const ok_=r=>({success:true,errors:[],response:r}),ko=m=>({success:false,errors:[{code:400,message:m}],response:null});
const fake=http.createServer((q,s)=>{let b='';q.on('data',d=>b+=d);q.on('end',()=>{const J=(c,o)=>{s.writeHead(c,{'Content-Type':'application/json'});s.end(JSON.stringify(o))};
  if(q.headers.authorization!==AUTH)return J(401,{success:false,errors:[{code:401,message:'Unauthorized'}]});
  const m=q.url.replace(/^\/api\//,'').split('?')[0],j=b?JSON.parse(b):{};
  if(m==='getSelf')return J(200,ok_(X.logged?{_:'user',id:555,first_name:'Sala',last_name:'Demo',username:'sala_demo',phone:'584141112233'}:false));
  if(m==='phoneLogin'){X.paso='codigo';X.tel=j.phone;return J(200,ok_({_:'auth.sentCode',type:{_:'auth.sentCodeTypeApp'}}))}
  if(m==='completePhoneLogin'){if(j.code!=='12345')return J(200,ko('PHONE_CODE_INVALID'));X.paso='2fa';return J(200,ok_({_:'account.password',hint:'perro'}))}
  if(m==='complete2falogin'){if(j.password!=='secreta')return J(200,ko('PASSWORD_HASH_INVALID'));X.logged=true;return J(200,ok_({_:'auth.authorization'}))}
  if(m==='setWebhook'){X.hook=j.url;return J(200,ok_(true))}
  if(!X.logged)return J(200,ko('AUTH_KEY_UNREGISTERED'));
  if(m==='messages.getDialogs')return J(200,ok_({_:'messages.dialogs',dialogs:[{_:'dialog',peer:{_:'peerUser',user_id:777},unread_count:1,top_message:11},{_:'dialog',peer:{_:'peerChannel',channel_id:4242},unread_count:3,top_message:21}],
     messages:[{_:'message',id:11,peer_id:{_:'peerUser',user_id:777},message:'Buenas, ¿mi carga?',date:Math.floor(Date.now()/1000)-60,out:false},{_:'message',id:21,peer_id:{_:'peerChannel',channel_id:4242},from_id:{_:'peerUser',user_id:888},message:'Salimos de Valencia',date:Math.floor(Date.now()/1000)-30,out:false}],
     users:[U[777],U[888]],chats:[{_:'channel',id:4242,title:'Custodios Zona Centro',megagroup:true,username:'zonacentro'}]}));
  if(m==='messages.getHistory'){const p=j.peer;if(p===-1004242)return J(200,ok_({messages:[{_:'message',id:20,peer_id:{_:'peerChannel',channel_id:4242},from_id:{_:'peerUser',user_id:888},message:'Llegando a peaje',date:Math.floor(Date.now()/1000)-300,out:false},
       {_:'message',id:19,peer_id:{_:'peerChannel',channel_id:4242},from_id:{_:'peerUser',user_id:888},message:'',media:{_:'messageMediaGeo',geo:{_:'geoPoint',lat:10.162,long:-67.998}},date:Math.floor(Date.now()/1000)-400,out:false}],users:[U[888]],chats:[{_:'channel',id:4242,title:'Custodios Zona Centro',megagroup:true}]}));
     return J(200,ok_({messages:[],users:[],chats:[]}))}
  if(m==='messages.sendMessage'){X.env.push(j);const id=++X.mid;return J(200,ok_({_:'updateShortSentMessage',id,out:true,date:Math.floor(Date.now()/1000)}))}
  if(m==='getInfo'){if(j.id==='@pedronuevo')return J(200,ok_({bot_api_id:999,type:'user',User:U[999]}));if(j.id===777)return J(200,ok_({bot_api_id:777,type:'user',User:U[777]}));if(j.id==='@nadie_aqui')return J(200,ko('USERNAME_NOT_OCCUPIED'));return J(200,ok_({bot_api_id:j.id,type:'chat',Chat:{title:'Grupo '+j.id}}))}
  if(m==='contacts.importContacts'){const c=(j.contacts||[])[0]||{};X.imp.push(c);if(c.phone==='+573001112233')return J(200,ok_({imported:[{user_id:1234}],users:[{_:'user',id:1234,first_name:'María',last_name:'Tel',phone:'573001112233'}]}));return J(200,ok_({imported:[],users:[]}))}
  J(404,{success:false,errors:[{message:'Method not found'}]})})}).listen(8093);
(async()=>{
 const cfgF=S+'/srv/config.local.php',cfgOrig=fs.readFileSync(cfgF);
 php("q(\"DELETE FROM ajustes WHERE clave LIKE 'tgu%' OR clave LIKE 'lim:%' OR clave='licencia_cache'\");");
 const adm=await entrarCon('admin1'),op=await entrarCon('oper1');
 try{
  const CF={url:'http://127.0.0.1:8093',usuario:'sala',clave:'clave-prueba-123',sesion:'',activo:true,tope_nuevos:2,espera_nuevos:5};
  let x=await api('tgu_config',CF,op);T('un operador no puede configurar la cuenta de Telegram (403)',x._s===403);
  x=await api('tgu_config',Object.assign({},CF,{url:'http://10.0.0.5:9503'}),adm);T('dirección de la red interna por http → rechazada',x._s===400);
  x=await api('tgu_config',CF,adm);T('el coordinador guarda la configuración',x._s===200);
  const cf=fs.readFileSync(cfgF,'utf8');T('la clave queda cifrada en config.local.php',/'tgu_clave' => 'enc:v1:/.test(cf)&&!cf.includes('clave-prueba-123'));
  x=await api('tgu_estado',null,adm);T('estado: sin iniciar sesión',x._s===200&&x.estado==='sin_sesion'&&x.clave===true);
  x=await api('tgu_login',{paso:'telefono',valor:'+58 414 111 2233'},op);T('un operador no puede iniciar la sesión de la cuenta (403)',x._s===403);
  x=await api('tgu_login',{paso:'telefono',valor:'+58 414 111 2233'},adm);T('pide el código con el número',x._s===200&&x.estado==='esperando_codigo'&&X.tel==='+584141112233');
  x=await api('tgu_login',{paso:'codigo',valor:'99999'},adm);T('código equivocado: mensaje claro',x._s===400&&/código no es correcto/.test(x.mensaje||''));
  x=await api('tgu_login',{paso:'codigo',valor:'12345'},adm);T('código correcto con dos pasos: pide la contraseña y muestra la pista',x.estado==='esperando_clave'&&x.pista==='perro');
  x=await api('tgu_login',{paso:'clave',valor:'mala'},adm);T('contraseña de dos pasos equivocada: mensaje claro',x._s===400&&/contraseña de dos pasos no es correcta/.test(x.mensaje||''));
  x=await api('tgu_login',{paso:'clave',valor:'secreta'},adm);
  T('conectada: muestra la cuenta y registra el webhook con clave secreta',x.estado==='conectado'&&x.cuenta&&x.cuenta.usuario==='sala_demo'&&/r=tgu_webhook&k=[0-9a-f]{48}$/.test(X.hook));
  const K=X.hook.split('k=')[1];
  const hook=async(obj,k)=>{const r=await fetch(B+'?r=tgu_webhook&k='+(k||K),{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(obj)});await W(700);return r.status};
  T('webhook con clave equivocada → 403',await hook({_:'updateNewMessage',message:{_:'message',id:1,peer_id:{_:'peerUser',user_id:777},message:'x',date:1}},'0'.repeat(48))===403);
  T('webhook: llega un mensaje de una persona',await hook({_:'updateNewMessage',message:{_:'message',id:12,peer_id:{_:'peerUser',user_id:777},message:'¿Ya salió el camión?',date:Math.floor(Date.now()/1000),out:false}})===200);
  await hook({update:{_:'updateNewMessage',message:{_:'message',id:5,peer_id:{_:'peerChat',chat_id:31},from_id:{_:'peerUser',user_id:888},message:'Novedad en la vía',date:Math.floor(Date.now()/1000)}}});
  let L=await api('tgu_lista',null,adm);const ana=(L.chats||[]).find(c=>c.peer==='777'),gr=(L.chats||[]).find(c=>c.peer==='-31');
  T('el chat aparece con el nombre de la persona y sin leer',!!ana&&ana.titulo==='Ana Cliente'&&ana.tipo==='persona'&&ana.no_leidos>=1&&/salió el camión/.test(ana.resumen));
  T('un mensaje de grupo aparece como grupo (también envuelto en «update»)',!!gr&&gr.tipo==='grupo');
  x=await api('tgu_sinc',{},op);L=await api('tgu_lista',null,op,'&f=grupos');const ch=(L.chats||[]).find(c=>c.peer==='-1004242');
  T('sincronizar trae los chats: el supergrupo con su título y quién escribió',x._s===200&&x.chats===2&&!!ch&&ch.titulo==='Custodios Zona Centro'&&/Luis Custodio: Salimos de Valencia/.test(ch.resumen));
  L=await api('tgu_lista',null,op,'&f=personas');T('filtro «Personas» solo muestra personas',(L.chats||[]).length>0&&(L.chats||[]).every(c=>c.tipo==='persona'));
  let C=await api('tgu_chat',null,op,'&peer=-1004242&cargar=1');const msg=(C.mensajes||[]);
  T('abrir el grupo trae el historial con el nombre de quien escribe',msg.some(m=>m.texto==='Llegando a peaje'&&m.de==='Luis Custodio'));
  T('una ubicación del chat queda con su enlace al mapa',msg.some(m=>m.tipo==='ubicacion'&&/maps\.google\.com\/\?q=10\.162,-67\.998/.test(m.texto)));
  T('al abrir el chat se marca como leído',((await api('tgu_lista',null,op,'&f=grupos')).chats||[]).find(c=>c.peer==='-1004242').no_leidos===0);
  X.env=[];x=await api('tgu_enviar',{peer:'-1004242',texto:'Recibido, gracias.'},op);
  T('el operador responde en el grupo',x._s===200&&(X.env[0]||{}).peer===-1004242&&X.env[0].message==='Recibido, gracias.');
  C=await api('tgu_chat',null,op,'&peer=-1004242');T('la respuesta queda en el chat con el nombre de quien la envió',(C.mensajes||[]).some(m=>m.dir==='out'&&m.texto==='Recibido, gracias.'&&m.autor_nombre==='Oper Uno'));
  x=await api('tgu_enviar',{peer:'abc',texto:'x'},op);T('chat no válido → rechazado',x._s===400);
  // escribir primero
  X.env=[];x=await api('tgu_nuevo',{destino:'@pedronuevo',texto:'Hola Pedro, le escribe la sala de control.'},op);
  T('escribir a alguien nuevo por @usuario',x._s===200&&x.peer==='999'&&(X.env[0]||{}).peer===999);
  x=await api('tgu_nuevo',{destino:'+57 300 111 2233',texto:'Hola',nombre:'María'},op);T('una segunda persona enseguida: pide esperar (protege la cuenta)',x._s===400&&/Espere \d+ s/.test(x.mensaje||''));
  php("ajuste_guardar('tgu_nuevo_ult',(string)(time()-60));");
  x=await api('tgu_nuevo',{destino:'+57 300 111 2233',texto:'Hola',nombre:'María'},op);
  T('por número: lo busca en Telegram (importContacts) y le escribe',x._s===200&&x.peer==='1234'&&(X.imp.pop()||{}).phone==='+573001112233');
  php("ajuste_guardar('tgu_nuevo_ult',(string)(time()-60));");
  x=await api('tgu_nuevo',{destino:'@luiscus',texto:'Hola'},op);T('tope diario de personas nuevas (2): la tercera se rechaza',x._s===400&&/tope/.test(x.mensaje||''));
  php("q(\"DELETE FROM ajustes WHERE clave LIKE 'tgu_nuevos:%'\");ajuste_guardar('tgu_nuevo_ult',(string)(time()-60));");
  x=await api('tgu_nuevo',{destino:'+58 412 000 0000',texto:'Hola'},op);T('número sin Telegram (o privado): mensaje claro',x._s===400&&/no tiene Telegram|privacidad/.test(x.mensaje||''));
  x=await api('tgu_lista',null,await entrarCon('vis1'));T('un visitante no ve la bandeja (403)',x._s===403);
  php("$c=file_get_contents('config.local.php');$c=preg_replace(\"/'tgu_clave' => '[^']*'/\",\"'tgu_clave' => ''\",$c);file_put_contents('config.local.php',$c);");
  x=await api('tgu_sinc',{},op);T('sin usuario y clave correctos TelegramApiServer rechaza: error claro',x._s===400&&/rechazó el acceso/.test(x.mensaje||''));
 }finally{fake.close();fs.writeFileSync(cfgF,cfgOrig);php("$g=doc_get('config/general')?:[];unset($g['mensajeria']['tgu']);doc_put('config/general',$g,'test');q(\"DELETE FROM ajustes WHERE clave LIKE 'tgu%'\");try{q('DELETE FROM tgu_mensajes');q('DELETE FROM tgu_chats');}catch(Throwable $e){}");}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1);
})().catch(e=>{console.log('ERROR '+e.stack);console.log(`\n${ok}/${n+1}`);process.exit(1)});
