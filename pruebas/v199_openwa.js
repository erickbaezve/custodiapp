// 1.9.9: WhatsApp por OpenWA (no oficial) como alternativa a la API de Meta. OpenWA simulado en 127.0.0.1:8090
// con las rutas de su openapi.json (sesiones, QR, send-text, webhooks) y la firma HMAC-SHA256 del webhook.
// Uso: S=<carpeta del servidor de pruebas> P=<raíz del proyecto> node pruebas/v199_openwa.js
const http=require('http'),crypto=require('crypto'),fs=require('fs'),{execFileSync}=require('child_process');const S=process.env.S,P=process.env.P;const {entrarCon}=require(P+'/pruebas/_entrar.js');
const B='http://localhost:8095/api/index.php',W=ms=>new Promise(r=>setTimeout(r,ms));
async function api(r,b,t,qs){const h={'Content-Type':'application/json',Origin:'http://localhost:8095'};if(t)h.Authorization='Bearer '+t;const res=await fetch(B+'?r='+r+(qs||''),{method:b?'POST':'GET',headers:h,body:b?JSON.stringify(b):undefined});const j=await res.json().catch(()=>({}));j._s=res.status;return j}
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';require_once 'lib/docs.php';"+c],{encoding:'utf8'});
// asíncrona: el OpenWA simulado corre en este mismo proceso y debe poder responder mientras PHP le envía
const phpA=c=>new Promise((ok,ko)=>require('child_process').execFile('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';require_once 'lib/docs.php';"+c],{encoding:'utf8'},(e,o)=>e?ko(e):ok(o)));
const QR='data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
(async()=>{
 const O={clave:'owa_k1_prueba_123456',ses:null,hooks:[],env:[],n:0};
 const fake=http.createServer((q,s)=>{let b='';q.on('data',d=>b+=d);q.on('end',()=>{const J=(c,o)=>{s.writeHead(c,{'Content-Type':'application/json'});s.end(JSON.stringify(o))};
   if(q.headers['x-api-key']!==O.clave)return J(401,{statusCode:401,message:'API key missing, unknown, revoked, or expired'});
   const u=q.url,m=q.method,j=b?JSON.parse(b):{};
   if(u==='/api/sessions'&&m==='GET')return J(200,O.ses?[O.ses]:[]);
   if(u==='/api/sessions'&&m==='POST'){O.ses={id:'s-'+crypto.randomBytes(4).toString('hex'),name:j.name,status:'created'};return J(201,O.ses)}
   const mm=u.match(/^\/api\/sessions\/([^/]+)(\/.*)?$/);if(!mm||!O.ses||mm[1]!==O.ses.id)return J(404,{statusCode:404,message:'Session not found'});const r=mm[2]||'';
   if(r===''&&m==='GET')return J(200,O.ses);
   if(r==='/start'){O.ses.status='qr_ready';return J(200,O.ses)}
   if(r==='/qr')return J(200,{qrCode:QR,status:O.ses.status});
   if(r==='/webhooks'&&m==='GET')return J(200,O.hooks);
   if(r==='/webhooks'&&m==='POST'){const h={id:'w'+(++O.n),url:j.url,events:j.events,secret:j.secret};O.hooks.push(h);return J(201,{id:h.id,url:h.url,events:h.events})}
   const dw=r.match(/^\/webhooks\/(.+)$/);if(dw&&m==='DELETE'){O.hooks=O.hooks.filter(h=>h.id!==dw[1]);return J(200,{})}
   if(r==='/messages/send-text'){O.env.push(j);return J(201,{messageId:'true_'+j.chatId+'_M'+O.env.length,timestamp:Math.floor(Date.now()/1000)})}
   if(r==='/messages/send-location'||r==='/messages/send-image'){(O.media=O.media||[]).push(Object.assign({ruta:r},j));return J(201,{messageId:'true_'+j.chatId+'_X'+O.media.length,timestamp:Math.floor(Date.now()/1000)})}
   J(404,{})})}).listen(8090);
 const cfgF=S+'/srv/config.local.php',cfgOrig=fs.readFileSync(cfgF);
 php("$g=doc_get('config/general')?:[];$g['mensajeria']['whatsapp']=['activo'=>true,'proveedor'=>'openwa','owa_url'=>'http://127.0.0.1:8090','owa_sesion'=>'custodiapp','plantillas'=>['inicio'=>['activo'=>true,'nombre'=>'inicio_servicio','idioma'=>'es'],'entrega'=>['activo'=>true,'nombre'=>'entrega_servicio','idioma'=>'es'],'reenvio'=>['activo'=>false,'nombre'=>'reporte_servicio','idioma'=>'es'],'codigo'=>['activo'=>true,'nombre'=>'codigo_acceso','idioma'=>'es']]];$g['marca']['nombre']='Transportes Demo';doc_put('config/general',$g,'test');q(\"DELETE FROM ajustes WHERE clave IN ('owa_sesion_id','licencia_cache') OR clave LIKE 'lim:%'\");ajuste_guardar('bot_cfg',json_encode(['wa'=>false,'tg'=>false,'quien'=>'visitantes']));require_once 'lib/wa_crm.php';wa_crm_esquema();q('DELETE FROM wa_mensajes');q('DELETE FROM wa_contactos');");
 const adm=await entrarCon('admin1'),op=await entrarCon('oper1');
 try{
  let x=await api('mensajeria',{owa_clave:'corta'},adm);T('clave de API inválida → rechazada',x._s===400);
  x=await api('mensajeria',{owa_clave:O.clave},adm);T('guardar la clave de API de OpenWA',x._s===200);
  T('la clave queda cifrada en config.local.php',/'owa_clave' => 'enc:v1:/.test(fs.readFileSync(cfgF,'utf8'))&&!fs.readFileSync(cfgF,'utf8').includes(O.clave));
  x=await api('owa_estado',null,adm);T('antes de conectar: sin sesión',x._s===200&&x.estado==='sin_sesion');
  x=await api('owa_conectar',{},op);T('un operador no puede conectar OpenWA (403)',x._s===403);
  x=await api('owa_conectar',{},adm);const hk=O.hooks[0]||{};
  T('«Conectar» crea y arranca la sesión y muestra el QR',x._s===200&&x.estado==='qr_ready'&&x.qr===QR&&O.ses&&O.ses.name==='custodiapp');
  T('registra el webhook firmado hacia el sistema (mensajes, estados, sesión)',/r=owa_webhook$/.test(hk.url||'')&&(hk.secret||'').length>=32&&hk.events.includes('message.received')&&hk.events.includes('message.ack'));
  await api('owa_conectar',{},adm);T('conectar otra vez no duplica el webhook',O.hooks.length===1&&O.hooks[0].secret!==hk.secret);
  const SEC=O.hooks[0].secret;O.ses.status='ready';O.ses.phone='573009990000';O.ses.pushName='Transportes Demo';
  x=await api('owa_estado',null,adm);T('estado «conectado» con el número',x.estado==='ready'&&x.telefono==='573009990000'&&!x.qr);
  const hook=async(obj,firma)=>{const raw=JSON.stringify(obj);const sig=firma===undefined?'sha256='+crypto.createHmac('sha256',SEC).update(raw).digest('hex'):firma;const r=await fetch(B+'?r=owa_webhook',{method:'POST',headers:{'Content-Type':'application/json','X-OpenWA-Signature':sig,'X-OpenWA-Event':obj.event},body:raw});await W(200);return r.status};
  const msg=(from,id,body,extra)=>({event:'message.received',timestamp:new Date().toISOString(),sessionId:O.ses.id,idempotencyKey:id,deliveryId:'d'+id,data:Object.assign({id,from,to:'573009990000@c.us',chatId:from,body,type:'chat',timestamp:Math.floor(Date.now()/1000),fromMe:false,isGroup:false,pushName:'Ana Cliente'},extra||{})});
  T('webhook sin firma válida → rechazado (403)',await hook(msg('573001112233@c.us','false_x_1','hola'),'sha256='+'0'.repeat(64))===403);
  T('webhook firmado → aceptado',await hook(msg('573001112233@c.us','false_573001112233@c.us_A1','Hola, ¿dónde va mi carga?'))===200);
  let L=await api('wa_crm_lista',null,adm);const c1=(L.chats||[]).find(c=>c.tel==='573001112233');
  T('el mensaje llega a la bandeja del CRM con el nombre de WhatsApp',!!c1&&c1.nombre==='Ana Cliente'&&/dónde va mi carga/.test(c1.resumen)&&L.listo===true&&L.proveedor==='openwa');
  await hook(msg('573001112233@c.us','false_573001112233@c.us_A1','Hola, ¿dónde va mi carga?'));
  let C=await api('wa_crm_chat',null,adm,'&tel=573001112233');T('OpenWA reintenta el mismo mensaje → no se duplica',(C.mensajes||[]).filter(m=>m.dir==='in').length===1);
  await hook(msg('120363000000@g.us','false_g_1','mensaje de grupo',{isGroup:true}));await hook(msg('573001112233@c.us','true_yo_1','enviado por mí',{fromMe:true}));
  C=await api('wa_crm_chat',null,adm,'&tel=573001112233');L=await api('wa_crm_lista',null,adm);
  T('mensajes de grupos y los propios no entran al CRM',!(L.chats||[]).some(c=>c.tel==='120363000000')&&!(C.mensajes||[]).some(m=>m.texto==='enviado por mí'));
  php("q(\"UPDATE wa_contactos SET ultimo_in=? WHERE tel='573001112233'\",[ahora_ms()-30*3600000]);");
  O.env=[];x=await api('wa_crm_enviar',{tel:'573001112233',texto:'Va en Peaje Guacara.'},op);const e1=O.env[0]||{};
  T('con OpenWA se responde con texto aunque pasaron más de 24 h (sin plantillas)',x._s===200&&e1.chatId==='573001112233@c.us'&&e1.text==='Va en Peaje Guacara.');
  C=await api('wa_crm_chat',null,adm,'&tel=573001112233');const out=(C.mensajes||[]).find(m=>m.dir==='out');T('la respuesta queda en la conversación',!!out&&out.estado==='enviado'&&out.autor_nombre==='Oper Uno');
  await hook({event:'message.ack',timestamp:'',sessionId:O.ses.id,idempotencyKey:'k',deliveryId:'d',data:{messageId:x.id.replace(/^owa:/,''),status:'read',ack:3}});
  C=await api('wa_crm_chat',null,adm,'&tel=573001112233');T('el estado «leído» de OpenWA llega a la conversación',(C.mensajes||[]).find(m=>m.dir==='out').estado==='leido');
  O.env=[];await phpA("require_once 'lib/mensajeria.php';wa_enviar_plantilla('+57 300 444 5555','inicio_servicio','es',['Pedro','GU-120','Bogotá → Cali','14/11 10:20 am']);");
  T('el aviso de inicio sale como texto (sin plantilla de Meta)',(O.env[0]||{}).chatId==='573004445555@c.us'&&/Hola Pedro\. Transportes Demo: su carga guía GU-120 salió \(Bogotá → Cali\)/.test((O.env[0]||{}).text||''));
  // 1.9.38: con OpenWA el aviso lleva además el pin de la ubicación y las fotos del comprobante
  O.env=[];O.media=[];await phpA("require_once 'lib/mensajeria.php';require_once 'lib/almacen.php';$im=imagecreatetruecolor(20,20);ob_start();imagejpeg($im);$b=ob_get_clean();$id=str_repeat('ab',16);almacen_guardar('fotos/reportes/p/'.$id,$b,'image/jpeg');q('DELETE FROM fotos WHERE id=?',[$id]);q('INSERT INTO fotos (id, almacen, clave, tipo, bytes, autor, creado, carpeta) VALUES (?,?,?,?,?,?,?,?)',[$id,almacen_tipo(),'fotos/reportes/p/'.$id,'image/jpeg',strlen($b),'t',ahora_ms(),'reportes']);wa_enviar_plantilla('+57 300 444 5555','entrega_servicio','es',['Pedro','GU-120','Bogotá → Cali','14/11 4:20 pm'],['coords'=>'3.4516,-76.5320','lugar'=>'Cali, bodega','fotos'=>[$id],'pie'=>'Comprobante de entrega · Guía GU-120']);");
  const loc=(O.media||[]).find(m=>m.ruta==='/messages/send-location'),img=(O.media||[]).find(m=>m.ruta==='/messages/send-image');
  T('el aviso por OpenWA lleva el pin de la ubicación',!!loc&&loc.chatId==='573004445555@c.us'&&loc.latitude===3.4516&&loc.longitude===-76.532&&loc.description==='Cali, bodega');
  T('y la foto del comprobante con su texto (base64, image/jpeg)',!!img&&img.mimetype==='image/jpeg'&&img.caption==='Comprobante de entrega · Guía GU-120'&&Buffer.from(img.base64||'','base64').length>100);
  O.env=[];await phpA("require_once 'lib/mensajeria.php';wa_enviar_codigo('+573004445555','482913');");
  T('el código de ingreso sale por OpenWA',/código de verificación de Transportes Demo es: 482913/.test((O.env[0]||{}).text||''));
  php("ajuste_guardar('bot_cfg',json_encode(['wa'=>true,'tg'=>false,'quien'=>'visitantes']));");O.env=[];await hook(msg('573005556666@c.us','false_573005556666@c.us_B1','menu',{pushName:'Visita'}));await W(400);
  T('el bot responde por OpenWA (opciones como texto)',O.env.length>=1&&O.env[0].chatId==='573005556666@c.us'&&(O.env[0].text||'').length>10);
  x=await api('wa_crm_plantilla',{tel:'573001112233',plantilla:'algo'},adm);T('con OpenWA no se usan plantillas de Meta (aviso claro)',x._s===400&&/plantillas/i.test(x.mensaje||''));
  const ok_url=u=>php("require_once 'lib/openwa.php';echo owa_url_ok('"+u+"')?'1':'0';");
  T('direcciones permitidas: mismo servidor (127.0.0.1 / localhost)',ok_url('http://127.0.0.1:2785')==='1'&&ok_url('http://localhost:2785')==='1');
  T('direcciones bloqueadas: red interna por http, otros esquemas y con credenciales',ok_url('http://10.0.0.5:2785')==='0'&&ok_url('http://192.168.1.10:2785')==='0'&&ok_url('ftp://127.0.0.1')==='0'&&ok_url('http://user:pw@127.0.0.1:2785')==='0');
  O.clave='otra-clave-distinta';x=await api('owa_estado',null,adm);T('clave de API equivocada → error claro',x._s===400&&/clave de API equivocada/.test(x.mensaje||''));
 }finally{fake.close();fs.writeFileSync(cfgF,cfgOrig);php("$g=doc_get('config/general')?:[];unset($g['mensajeria']['whatsapp']);doc_put('config/general',$g,'test');q(\"DELETE FROM ajustes WHERE clave IN ('owa_sesion_id','bot_cfg')\");q('DELETE FROM wa_mensajes');q('DELETE FROM wa_contactos');");}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1);
})().catch(e=>{console.log('ERROR '+e.stack);console.log(`\n${ok}/${n+1}`);process.exit(1)});
