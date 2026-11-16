// 1.9.2: CRM de WhatsApp. Webhook firmado de Meta → bandeja; responder dentro de 24 h; plantilla fuera de la ventana;
// estados (entregado/leído); etiquetas, asignación y cierre; permisos y licencia.
// Levanta un Meta simulado (8091) y un segundo servidor del sistema (8092) sobre la misma base de pruebas.
// Uso: S=<carpeta del servidor de pruebas> P=<raíz del proyecto> node pruebas/v192_wa_crm.js
const http=require('http'),crypto=require('crypto'),{execFileSync,spawn}=require('child_process');const S=process.env.S,P=process.env.P;const {entrarCon}=require(P+'/pruebas/_entrar.js');
const B='http://127.0.0.1:8092/api/index.php',SEC='secreto-de-prueba-meta';
async function api(r,b,t,qs){const h={'Content-Type':'application/json',Origin:'http://127.0.0.1:8092'};if(t)h.Authorization='Bearer '+t;const res=await fetch(B+'?r='+r+(qs||''),{method:b?'POST':'GET',headers:h,body:b?JSON.stringify(b):undefined});const j=await res.json().catch(()=>({}));j._s=res.status;return j}
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';require_once 'lib/docs.php';"+c],{encoding:'utf8'});
const W=ms=>new Promise(r=>setTimeout(r,ms));
async function hook(obj,firma){const raw=JSON.stringify(obj);const sig=firma===undefined?'sha256='+crypto.createHmac('sha256',SEC).update(raw).digest('hex'):firma;const r=await fetch(B+'?r=wa_webhook',{method:'POST',headers:{'Content-Type':'application/json','X-Hub-Signature-256':sig},body:raw});await W(150);return r.status}
const msg=(from,id,texto,nombre,tsec)=>({entry:[{changes:[{value:{contacts:[{wa_id:from,profile:{name:nombre||'Cliente'}}],messages:[{from,id,timestamp:String(tsec||Math.floor(Date.now()/1000)),type:'text',text:{body:texto}}]}}]}]});
const estado=(id,st)=>({entry:[{changes:[{value:{statuses:[{id,status:st}]}}]}]});
const lic=f=>php("ajuste_guardar('licencia_cache', json_encode(['estado'=>'activa','aviso'=>'','funciones'=>json_decode('"+JSON.stringify(f)+"',true),'_t'=>time()+3600]));");
(async()=>{
 const meta=[];let k=0;const fake=http.createServer((q,s)=>{let b='';q.on('data',d=>b+=d);q.on('end',()=>{meta.push({url:q.url,auth:q.headers.authorization,body:JSON.parse(b||'{}')});s.writeHead(200,{'Content-Type':'application/json'});s.end(JSON.stringify({messages:[{id:'wamid.out'+(++k)}]}))})}).listen(8091);
 php("$g=doc_get('config/general')?:[];$g['mensajeria']['whatsapp']=['activo'=>true,'phoneId'=>'1234567890'];doc_put('config/general',$g,'test');doc_put('escoltas/e_crm1',['nombre'=>'Carlos Custodio','tel'=>'+58 414 5550101','cedula'=>'V-123'],'test');q(\"DELETE FROM ajustes WHERE clave='licencia_cache' OR clave LIKE 'lim:%'\");require_once 'lib/wa_crm.php';wa_crm_esquema();q('DELETE FROM wa_mensajes');q('DELETE FROM wa_contactos');");
 const adm=await entrarCon('admin1'),op=await entrarCon('oper1'),vis=await entrarCon('vis1');
 const sv=spawn('php',['-S','127.0.0.1:8092','-t',S+'/srv'],{env:Object.assign({},process.env,{RCC_WA_APP_SECRETO:SEC,RCC_WA_TOKEN:'token-prueba',RCC_WA_BASE:'http://127.0.0.1:8091/v20.0',RCC_LICENCIA_URL:'http://127.0.0.1:1/no',RCC_LICENCIA_CLAVE:'PRUEB-AAAAA-BBBBB-CCCCC'}),stdio:'ignore'});
 try{
  lic({});for(let i=0;i<50;i++){try{await fetch('http://127.0.0.1:8092/');break}catch(e){await W(100)}}
  T('webhook sin firma de Meta → rechazado (403)',await hook(msg('573001112233','wamid.x0','hola'),'sha256=00')===403);
  T('webhook firmado → aceptado (200)',await hook(msg('573001112233','wamid.in1','Hola, ¿dónde va mi carga?','Ana Cliente'))===200);
  let L=await api('wa_crm_lista',null,adm);const c1=(L.chats||[]).find(c=>c.tel==='573001112233');
  T('la conversación aparece en la bandeja con 1 sin leer',!!c1&&c1.no_leidos===1&&/dónde va mi carga/.test(c1.resumen));
  T('toma el nombre del perfil de WhatsApp y abre la ventana de 24 h',c1&&c1.nombre==='Ana Cliente'&&c1.ventana===true);
  T('el mensaje sin firma no se guardó',!(L.chats||[]).some(c=>c.resumen==='hola'));
  await hook(msg('573001112233','wamid.in1','Hola, ¿dónde va mi carga?','Ana Cliente'));
  let C=await api('wa_crm_chat',null,adm,'&tel=573001112233');T('Meta reintenta el mismo mensaje → no se duplica',(C.mensajes||[]).filter(m=>m.dir==='in').length===1);
  L=await api('wa_crm_lista',null,adm);T('abrir el chat lo marca como leído',(L.chats||[]).find(c=>c.tel==='573001112233').no_leidos===0);
  await hook(msg('584145550101','wamid.in2','Ya salí de Valencia','Carlos'));
  L=await api('wa_crm_lista',null,adm);T('reconoce el número de un custodio de la base («Carlos Custodio · Custodio»)',(L.chats||[]).some(c=>c.tel==='584145550101'&&c.nombre==='Carlos Custodio'&&c.conocido==='Custodio'));
  let x=await api('wa_crm_enviar',{tel:'573001112233',texto:'Va en Peaje Guacara, llega a las 4 pm.'},op);
  const m1=meta.pop();T('el operador responde dentro de 24 h (sale a Meta como texto al número)',x._s===200&&m1&&m1.body.type==='text'&&m1.body.to==='573001112233'&&m1.auth==='Bearer token-prueba'&&/1234567890\/messages/.test(m1.url));
  C=await api('wa_crm_chat',null,adm,'&tel=573001112233');const out=(C.mensajes||[]).find(m=>m.dir==='out');T('la respuesta queda en la conversación con su autor',!!out&&out.autor_nombre==='Oper Uno'&&out.estado==='enviado');
  await hook(estado(x.id,'delivered'));await hook(estado(x.id,'read'));await hook(estado(x.id,'delivered'));
  C=await api('wa_crm_chat',null,adm,'&tel=573001112233');T('estados de Meta: entregado → leído (no retrocede)',(C.mensajes||[]).find(m=>m.dir==='out').estado==='leido');
  await hook(msg('5215512345678','wamid.in3','mensaje viejo','Viejo',Math.floor(Date.now()/1000)-26*3600));
  x=await api('wa_crm_enviar',{tel:'5215512345678',texto:'hola'},adm);T('fuera de la ventana de 24 h no deja enviar texto libre ('+x._s+' '+(x.mensaje||'')+')',x._s===400&&/24 horas/.test(x.mensaje||''));
  x=await api('wa_crm_plantilla',{tel:'5215512345678',plantilla:'seguimiento_carga',idioma:'es',parametros:['Ana','GU-120']},adm);const m2=meta.pop();
  T('… pero sí una plantilla aprobada con sus datos',x._s===200&&m2.body.type==='template'&&m2.body.template.name==='seguimiento_carga'&&m2.body.template.components[0].parameters.length===2);
  x=await api('wa_crm_plantilla',{tel:'5215512345678',plantilla:'x"; drop'},adm);T('nombre de plantilla no válido → rechazado',x._s===400);
  x=await api('wa_crm_plantilla',{tel:'573009998877',plantilla:'hola_inicio',nuevo:1,nombre:'Pedro Nuevo'},adm);L=await api('wa_crm_lista',null,adm);
  T('escribir a un número nuevo con plantilla crea su conversación',x._s===200&&(L.chats||[]).some(c=>c.tel==='573009998877'&&c.nombre==='Pedro Nuevo'));
  const yoOp=(await api('wa_crm_lista',null,op)).yo;
  x=await api('wa_crm_contacto',{tel:'573001112233',etiquetas:['VIP','Cliente Uno'],asignado:yoOp,nota:'Llama en la mañana'},adm);T('guardar etiquetas, asignado y nota',x._s===200&&x.contacto.etiquetas.join()==='VIP,Cliente Uno'&&x.contacto.asignado===yoOp);
  x=await api('wa_crm_contacto',{tel:'573001112233',asignado:'no-existe'},adm);T('no se puede asignar a alguien que no es coordinador u operador',x._s===400);
  L=await api('wa_crm_lista',null,op,'&f=mios');T('filtro «Mis chats» del operador',(L.chats||[]).length===1&&L.chats[0].tel==='573001112233');
  L=await api('wa_crm_lista',null,adm,'&f='+encodeURIComponent('et:VIP'));T('filtro por etiqueta',(L.chats||[]).length===1);
  await api('wa_crm_contacto',{tel:'573001112233',estado:'cerrado'},adm);L=await api('wa_crm_lista',null,adm);const L2=await api('wa_crm_lista',null,adm,'&f=cerrados');
  T('cerrar la conversación la saca de «Abiertos» y queda en «Cerrados»',!(L.chats||[]).some(c=>c.tel==='573001112233')&&(L2.chats||[]).some(c=>c.tel==='573001112233'));
  await hook(msg('573001112233','wamid.in9','Gracias, otra pregunta','Ana Cliente'));L=await api('wa_crm_lista',null,adm);T('si el contacto vuelve a escribir, se reabre sola',(L.chats||[]).some(c=>c.tel==='573001112233'&&c.estado==='abierto'));
  L=await api('wa_crm_lista',null,adm,'&q=Valencia');T('buscar por texto del último mensaje',(L.chats||[]).length===1&&L.chats[0].tel==='584145550101');
  x=await api('wa_crm_lista',null,vis);T('un visitante no puede abrir el CRM (403)',x._s===403);
  x=await api('wa_crm_lista');T('sin sesión (401)',x._s===401);
  lic({wa_crm:false});x=await api('wa_crm_lista',null,adm);T('licencia sin CRM → bloqueado (402)',x._s===402);
  await hook(msg('573001112233','wamid.in10','no se guarda','Ana'));lic({});C=await api('wa_crm_chat',null,adm,'&tel=573001112233');
  T('… y el webhook no guarda mensajes mientras está apagado',!(C.mensajes||[]).some(m=>m.texto==='no se guarda'));
 }finally{sv.kill();fake.close();php("q(\"DELETE FROM ajustes WHERE clave='licencia_cache'\");");}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1);
})().catch(e=>{console.log('ERROR '+e.stack);console.log(`\n${ok}/${n+1}`);process.exit(1)});
