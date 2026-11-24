// 1.9.39: WhatsApp por WuzAPI, Evolution API y Baileys API (no oficiales), además de OpenWA. Los tres servidores simulados
// corren en 127.0.0.1:8091 (/wuz, /evo, /bly) con sus rutas y encabezados; se prueba conectar con QR, estado, webhook con
// clave secreta → CRM y bot, estados de entrega, avisos con ubicación y foto, respuesta del CRM y código de ingreso.
// Uso: S=<carpeta del servidor de pruebas> P=<raíz del proyecto> node pruebas/v1939_pasarelas.js
const http=require('http'),fs=require('fs'),{execFileSync}=require('child_process');const S=process.env.S,P=process.env.P;const {entrarCon}=require(P+'/pruebas/_entrar.js');
const B='http://localhost:8095/api/index.php',W=ms=>new Promise(r=>setTimeout(r,ms));
async function api(r,b,t,qs){const h={'Content-Type':'application/json',Origin:'http://localhost:8095'};if(t)h.Authorization='Bearer '+t;const res=await fetch(B+'?r='+r+(qs||''),{method:b?'POST':'GET',headers:h,body:b?JSON.stringify(b):undefined});const j=await res.json().catch(()=>({}));j._s=res.status;return j}
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';require_once 'lib/docs.php';"+c],{encoding:'utf8'});
const phpA=c=>new Promise((ok,ko)=>require('child_process').execFile('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';require_once 'lib/docs.php';"+c],{encoding:'utf8'},(e,o)=>e?ko(new Error(o+e)):ok(o)));
const QR='data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',QR64=QR.split(',')[1];
const K={wuz:'wuz-token-prueba-1',evo:'EVO429683C4C977415CAAF',bly:'bly-api-key-123'};
const O={wuz:{conn:false,log:false,hook:'',env:[]},evo:{inst:null,state:'close',hook:null,env:[]},bly:{ses:null,env:[]}};let N=0;
const fake=http.createServer((q,s)=>{let b='';q.on('data',d=>b+=d);q.on('end',()=>{const J=(c,o)=>{s.writeHead(c,{'Content-Type':'application/json'});s.end(JSON.stringify(o))};const m=q.method,j=b?JSON.parse(b):{};
  let u=q.url;const pre=u.split('/')[1];u=u.slice(pre.length+1);
  if(pre==='wuz'){const X=O.wuz;if(q.headers.token!==K.wuz)return J(401,{code:401,error:'unauthorized',success:false});
    if(u==='/webhook'&&m==='POST'){X.hook=j.webhookURL;return J(200,{code:200,data:{webhook:j.webhookURL},success:true})}
    if(u==='/session/connect'){X.conn=true;X.sub=j.Subscribe;return J(200,{code:200,data:{details:'Connected!'},success:true})}
    if(u==='/session/status')return J(200,{code:200,data:{connected:X.conn,loggedIn:X.log,jid:X.log?'573009990000.0:52@s.whatsapp.net':''},success:true});
    if(u==='/session/qr')return J(200,{code:200,data:{QRCode:QR},success:true});
    if(u.startsWith('/chat/send/')){X.env.push(Object.assign({ruta:u},j));return J(200,{code:200,data:{Details:'Sent',Id:'WZ'+(++N),Timestamp:'x'},success:true})}
    return J(404,{})}
  if(pre==='evo'){const X=O.evo;if(q.headers.apikey!==K.evo)return J(401,{status:401,error:'Unauthorized',response:{message:'Unauthorized'}});
    if(u==='/instance/create'){X.inst=j.instanceName;X.integ=j.integration;return J(201,{instance:{instanceName:j.instanceName,status:'created'},hash:'h'})}
    const mm=u.match(/^\/([a-z]+)\/([A-Za-z]+)\/([^/]+)$/);if(!mm)return J(404,{});if(mm[3]!==X.inst)return J(404,{status:404,error:'Not Found',response:{message:['The "'+mm[3]+'" instance does not exist']}});
    const r=mm[1]+'/'+mm[2];
    if(r==='instance/connectionState')return J(200,{instance:{instanceName:X.inst,state:X.state}});
    if(r==='instance/connect'){X.state='connecting';return J(200,{pairingCode:'WZYEH1YY',code:'2@abc',base64:QR,count:1})}
    if(r==='webhook/set'){X.hook=j.webhook;return J(201,{id:'w1',url:j.webhook.url,enabled:true})}
    if(r.startsWith('message/')){X.env.push(Object.assign({ruta:r},j));return J(201,{key:{remoteJid:j.number+'@s.whatsapp.net',fromMe:true,id:'EV'+(++N)},status:'PENDING'})}
    return J(404,{})}
  if(pre==='bly'){const X=O.bly;if(q.headers['x-api-key']!==K.bly)return J(401,{error:'Unauthorized'});
    if(u==='/sessions/add'){X.ses=j.sessionId;X.st='connecting';return J(200,{qr:QR})}
    let mm=u.match(/^\/sessions\/([^/]+)\/status$/);if(mm)return mm[1]===X.ses?J(200,{status:X.st}):J(404,{error:'Session not found'});
    mm=u.match(/^\/([^/]+)\/messages\/send$/);if(mm&&mm[1]===X.ses){X.env.push(j);return J(200,{key:{id:'BL'+(++N)},status:1})}
    return J(404,{})}
  J(404,{})})}).listen(8091);
const PL="'plantillas'=>['inicio'=>['activo'=>true,'nombre'=>'inicio_servicio','idioma'=>'es'],'entrega'=>['activo'=>true,'nombre'=>'entrega_servicio','idioma'=>'es'],'reenvio'=>['activo'=>false,'nombre'=>'reporte_servicio','idioma'=>'es'],'codigo'=>['activo'=>true,'nombre'=>'codigo_acceso','idioma'=>'es']]";
const usar=p=>php("$g=doc_get('config/general')?:[];$g['mensajeria']['whatsapp']=['activo'=>true,'proveedor'=>'"+p+"','wuz_url'=>'http://127.0.0.1:8091/wuz','evo_url'=>'http://127.0.0.1:8091/evo','evo_instancia'=>'custodiapp','bly_url'=>'http://127.0.0.1:8091/bly','bly_instancia'=>'custodiapp',"+PL+"];$g['marca']['nombre']='Transportes Demo';doc_put('config/general',$g,'test');q(\"DELETE FROM ajustes WHERE clave LIKE 'lim:%'\");");
const FOTO="require_once 'lib/almacen.php';$im=imagecreatetruecolor(20,20);ob_start();imagejpeg($im);$b=ob_get_clean();$id=str_repeat('cd',16);almacen_guardar('fotos/reportes/p/'.$id,$b,'image/jpeg');q('DELETE FROM fotos WHERE id=?',[$id]);q('INSERT INTO fotos (id, almacen, clave, tipo, bytes, autor, creado, carpeta) VALUES (?,?,?,?,?,?,?,?)',[$id,almacen_tipo(),'fotos/reportes/p/'.$id,'image/jpeg',strlen($b),'t',ahora_ms(),'reportes']);";
const AVISO="require_once 'lib/mensajeria.php';"+FOTO+"wa_enviar_plantilla('+57 300 444 5555','entrega_servicio','es',['Pedro','GU-120','Bogotá → Cali','14/11 4:20 pm'],['coords'=>'3.4516,-76.5320','lugar'=>'Cali, bodega','fotos'=>[$id],'pie'=>'Comprobante · GU-120']);";
(async()=>{
 const cfgF=S+'/srv/config.local.php',cfgOrig=fs.readFileSync(cfgF);
 php("q(\"DELETE FROM ajustes WHERE clave IN ('licencia_cache','bot_cfg') OR clave LIKE 'lim:%'\");ajuste_guardar('bot_cfg',json_encode(['wa'=>false,'tg'=>false,'quien'=>'visitantes']));require_once 'lib/wa_crm.php';wa_crm_esquema();q('DELETE FROM wa_mensajes');q('DELETE FROM wa_contactos');");
 const adm=await entrarCon('admin1'),op=await entrarCon('oper1');
 const hook=async(p,obj,k,form)=>{const url=B+'?r=gw_webhook&p='+p+'&k='+encodeURIComponent(k);const r=form?await fetch(url,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'jsonData='+encodeURIComponent(JSON.stringify(obj))+'&token=x'}):await fetch(url,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(obj)});await W(250);return r.status};
 const chat=async tel=>(await api('wa_crm_chat',null,adm,'&tel='+tel)).mensajes||[];
 try{
  usar('wuzapi');
  let x=await api('mensajeria',{wuz_clave:'x'},adm);T('clave demasiado corta → rechazada',x._s===400);
  x=await api('mensajeria',{wuz_clave:K.wuz,evo_clave:K.evo,bly_clave:K.bly},adm);const cf=fs.readFileSync(cfgF,'utf8');
  T('las claves de WuzAPI, Evolution y Baileys quedan cifradas',x._s===200&&/'wuz_clave' => 'enc:v1:/.test(cf)&&/'evo_clave' => 'enc:v1:/.test(cf)&&/'bly_clave' => 'enc:v1:/.test(cf)&&!cf.includes(K.wuz)&&!cf.includes(K.evo));
  x=await api('owa_conectar',{},op);T('un operador no puede conectar (403)',x._s===403);
  // ---------- WuzAPI ----------
  x=await api('owa_conectar',{},adm);
  T('WuzAPI: «Conectar» registra el webhook con clave secreta y muestra el QR',x._s===200&&x.estado==='qr_ready'&&x.qr===QR&&/r=gw_webhook&p=wuzapi&k=[0-9a-f]{48}$/.test(O.wuz.hook)&&O.wuz.sub.includes('Message'));
  const SEC=O.wuz.hook.split('k=')[1];x=await api('mensajeria',null,adm);T('Integraciones muestra la dirección del webhook',x.gw_webhook===O.wuz.hook&&x.wuz_clave===true);
  O.wuz.log=true;x=await api('owa_estado',null,adm);T('WuzAPI: estado «conectado» con el número',x.estado==='ready'&&x.telefono==='573009990000'&&!x.qr);
  const wm=(id,tel,msg,info)=>({type:'Message',event:{Info:Object.assign({ID:id,Sender:tel+'@s.whatsapp.net',Chat:tel+'@s.whatsapp.net',IsFromMe:false,IsGroup:false,PushName:'Ana Wuz',Timestamp:new Date().toISOString()},info||{}),Message:msg}});
  T('webhook con clave equivocada → 403',await hook('wuzapi',wm('A0','573001112233',{conversation:'x'}),'0'.repeat(48))===403);
  T('webhook WuzAPI (JSON) → aceptado',await hook('wuzapi',wm('WA1','573001112233',{conversation:'Hola, ¿dónde va mi carga?'}),SEC)===200);
  await hook('wuzapi',wm('WA2','573001112233',{locationMessage:{degreesLatitude:10.48,degreesLongitude:-66.9,name:'Mi bodega'}}),SEC,true);
  await hook('wuzapi',wm('WA3','573001112233',{conversation:'de grupo'},{IsGroup:true}),SEC);await hook('wuzapi',wm('WA4','573001112233',{conversation:'mío'},{IsFromMe:true}),SEC);
  let L=await api('wa_crm_lista',null,adm),c1=(L.chats||[]).find(c=>c.tel==='573001112233'),M=await chat('573001112233');
  T('WuzAPI: el texto llega al CRM con el nombre',!!c1&&c1.nombre==='Ana Wuz'&&M.some(m=>/dónde va mi carga/.test(m.texto||''))&&L.listo===true&&L.proveedor==='wuzapi');
  T('WuzAPI: la ubicación (modo formulario jsonData) también llega',M.filter(m=>m.dir==='in').length===2);
  T('WuzAPI: mensajes de grupo y propios no entran',!M.some(m=>/de grupo|mío/.test(m.texto||'')));
  O.wuz.env=[];x=await api('wa_crm_enviar',{tel:'573001112233',texto:'Va en Peaje Guacara.'},op);const e1=O.wuz.env[0]||{};
  T('WuzAPI: el CRM responde con texto (sin plantillas)',x._s===200&&e1.ruta==='/chat/send/text'&&e1.Phone==='573001112233'&&e1.Body==='Va en Peaje Guacara.');
  await hook('wuzapi',{type:'ReadReceipt',state:'Read',event:{MessageIDs:[String(x.id||'').replace(/^wuz:/,'')],Type:'read',Chat:'573001112233@s.whatsapp.net'}},SEC);
  M=await chat('573001112233');T('WuzAPI: el «leído» llega a la conversación',(M.find(m=>m.dir==='out')||{}).estado==='leido');
  O.wuz.env=[];await phpA(AVISO);const wl=O.wuz.env.find(e=>e.ruta==='/chat/send/location'),wi=O.wuz.env.find(e=>e.ruta==='/chat/send/image');
  T('WuzAPI: aviso de entrega con texto, pin de ubicación y foto',/entregada/.test((O.wuz.env[0]||{}).Body||'')&&!!wl&&wl.Latitude===3.4516&&wl.Name==='Cali, bodega'&&!!wi&&/^data:image\/jpeg;base64,/.test(wi.Image)&&wi.Caption==='Comprobante · GU-120');
  // ---------- Evolution API ----------
  usar('evolution');x=await api('owa_conectar',{},adm);
  T('Evolution: crea la instancia (Baileys), registra el webhook y muestra QR y código',x._s===200&&O.evo.inst==='custodiapp'&&O.evo.integ==='WHATSAPP-BAILEYS'&&O.evo.hook&&O.evo.hook.enabled&&/p=evolution&k=/.test(O.evo.hook.url)&&O.evo.hook.events.includes('MESSAGES_UPSERT')&&x.estado==='qr_ready'&&x.qr===QR&&x.codigo==='WZYEH1YY');
  await api('owa_conectar',{},adm);T('Evolution: conectar otra vez no crea otra instancia',O.evo.inst==='custodiapp');
  O.evo.state='open';x=await api('owa_estado',null,adm);T('Evolution: estado «conectado»',x.estado==='ready');
  const em=(id,tel,message,key)=>({event:'messages.upsert',instance:'custodiapp',data:{key:Object.assign({remoteJid:tel+'@s.whatsapp.net',fromMe:false,id},key||{}),pushName:'Luis Evo',message,messageType:'conversation',messageTimestamp:Math.floor(Date.now()/1000)},sender:'573009990000@s.whatsapp.net'});
  T('webhook Evolution → aceptado',await hook('evolution',em('EA1','573002223344',{conversation:'Buenas, ¿llegó?'}),SEC)===200);
  await hook('evolution',em('EA2','573002223344',{extendedTextMessage:{text:'Respondo con cita'}}),SEC);await hook('evolution',em('EA3','120363000000',{conversation:'grupo'},{remoteJid:'120363000000@g.us'}),SEC);
  M=await chat('573002223344');T('Evolution: texto y texto extendido llegan al CRM; grupos no',M.filter(m=>m.dir==='in').length===2&&M.some(m=>m.texto==='Respondo con cita'));
  O.evo.env=[];x=await api('wa_crm_enviar',{tel:'573002223344',texto:'Sí, entregada.'},op);const e2=O.evo.env[0]||{};
  T('Evolution: el CRM responde por sendText',x._s===200&&e2.ruta==='message/sendText'&&e2.number==='573002223344'&&e2.text==='Sí, entregada.');
  await hook('evolution',{event:'messages.update',instance:'custodiapp',data:{keyId:String(x.id||'').replace(/^evo:/,''),remoteJid:'573002223344@s.whatsapp.net',fromMe:true,status:'DELIVERY_ACK'}},SEC);
  M=await chat('573002223344');T('Evolution: «entregado» llega a la conversación',(M.find(m=>m.dir==='out')||{}).estado==='entregado');
  O.evo.env=[];await phpA(AVISO);const vl=O.evo.env.find(e=>e.ruta==='message/sendLocation'),vi=O.evo.env.find(e=>e.ruta==='message/sendMedia');
  T('Evolution: aviso con pin (sendLocation) y foto (sendMedia base64)',!!vl&&vl.latitude===3.4516&&vl.longitude===-76.532&&!!vi&&vi.mediatype==='image'&&vi.mimetype==='image/jpeg'&&Buffer.from(vi.media,'base64').length>100&&vi.caption==='Comprobante · GU-120');
  O.evo.env=[];await phpA("require_once 'lib/mensajeria.php';wa_enviar_codigo('+573004445555','482913');");T('Evolution: el código de ingreso sale como texto',/482913/.test((O.evo.env[0]||{}).text||''));
  // ---------- Baileys API ----------
  usar('baileys');x=await api('owa_conectar',{},adm);
  T('Baileys API: crea la sesión, muestra el QR y la dirección del webhook para su .env',x._s===200&&O.bly.ses==='custodiapp'&&x.estado==='qr_ready'&&x.qr===QR&&/p=baileys&k=/.test(x.webhook_manual||''));
  O.bly.st='authenticated';x=await api('owa_estado',null,adm);T('Baileys API: estado «conectado»',x.estado==='ready');
  T('webhook Baileys API (lista de mensajes) → aceptado',await hook('baileys',{event:'messages.upsert',sessionId:'custodiapp',data:{messages:[{key:{remoteJid:'573003334455@s.whatsapp.net',fromMe:false,id:'BA1'},pushName:'Marta Bly',message:{conversation:'menu'},messageTimestamp:Math.floor(Date.now()/1000)}],type:'notify'}},SEC)===200);
  M=await chat('573003334455');T('Baileys API: el mensaje llega al CRM',M.some(m=>m.dir==='in'&&m.texto==='menu'));
  O.bly.env=[];x=await api('wa_crm_enviar',{tel:'573003334455',texto:'Hola Marta'},op);const e3=O.bly.env[0]||{};
  T('Baileys API: el CRM responde (jid, type number, message.text)',x._s===200&&e3.jid==='573003334455'&&e3.type==='number'&&e3.message&&e3.message.text==='Hola Marta');
  await hook('baileys',{event:'messages.update',sessionId:'custodiapp',data:[{key:{remoteJid:'573003334455@s.whatsapp.net',fromMe:true,id:String(x.id||'').replace(/^bly:/,'')},update:{status:4}}]},SEC);
  M=await chat('573003334455');T('Baileys API: «leído» (status 4) llega a la conversación',(M.find(m=>m.dir==='out')||{}).estado==='leido');
  O.bly.env=[];await phpA(AVISO);T('Baileys API: aviso con ubicación e imagen',O.bly.env.some(e=>e.message.location&&e.message.location.degreesLatitude===3.4516)&&O.bly.env.some(e=>e.message.image&&/^data:image\/jpeg;base64,/.test(e.message.image.url)));
  php("ajuste_guardar('bot_cfg',json_encode(['wa'=>true,'tg'=>false,'quien'=>'visitantes']));");O.bly.env=[];
  await hook('baileys',{event:'messages.upsert',sessionId:'custodiapp',data:{messages:[{key:{remoteJid:'573006667788@s.whatsapp.net',fromMe:false,id:'BA2'},pushName:'Visita',message:{conversation:'menu'}}]}},SEC);await W(400);
  T('el bot responde por Baileys API',O.bly.env.length>=1&&O.bly.env[0].jid==='573006667788'&&(O.bly.env[0].message.text||'').length>10);
  T('un webhook de otro proveedor (no elegido) se ignora',await hook('wuzapi',wm('WX','573009998877',{conversation:'otro'}),SEC)===200&&!(await chat('573009998877')).length);
  K.bly='otra';x=await api('owa_estado',null,adm);T('clave equivocada → error claro',x._s===400&&/clave o token equivocado/.test(x.mensaje||''));
  usar('meta');x=await api('owa_conectar',{},adm);T('con la API de Meta, «Conectar» explica que elija un proveedor no oficial',x._s===400&&/proveedor no oficial/.test(x.mensaje||''));
 }finally{fake.close();fs.writeFileSync(cfgF,cfgOrig);php("$g=doc_get('config/general')?:[];unset($g['mensajeria']['whatsapp']);doc_put('config/general',$g,'test');q(\"DELETE FROM ajustes WHERE clave IN ('bot_cfg','gw_ultimo_estado')\");q('DELETE FROM wa_mensajes');q('DELETE FROM wa_contactos');");}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1);
})().catch(e=>{console.log('ERROR '+e.stack);console.log(`\n${ok}/${n+1}`);process.exit(1)});
