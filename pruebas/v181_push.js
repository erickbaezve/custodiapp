// 1.8.1: Notificaciones push (API). Custodio y chofer de prueba con sesión creada en PHP; las suscripciones apuntan a FCM con un token
// inventado: Google responde 410 (no existe) si la firma VAPID es válida, y el servidor debe borrar esa suscripción vencida.
const {execFileSync}=require('child_process');const S=process.env.S;const {entrarCon}=require(process.env.P+'/pruebas/_entrar.js');
const B='http://localhost:8095/api/index.php';const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';require_once 'lib/docs.php';require_once 'lib/push.php';"+c]).toString();
async function api(r,b,t){const h={'Content-Type':'application/json',Origin:'http://localhost:8095'};if(t)h.Authorization='Bearer '+t;const res=await fetch(B+'?r='+r,{method:b?'POST':'GET',headers:h,body:b?JSON.stringify(b):undefined});const j=await res.json().catch(()=>({}));j._s=res.status;return j}
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
(async()=>{
 const [tc,tch]=php(`push_esquema();$o=[];foreach([['pu_c','Carla Custodia',false],['pu_h','Hugo Chofer',true]] as $x){q('DELETE FROM usuarios WHERE id=?',[$x[0]]);q('DELETE FROM push_subs WHERE usuario_id=?',[$x[0]]);q('INSERT INTO usuarios (id, rol, cedula, nombre, creado, activo) VALUES (?,?,?,?,?,1)',[$x[0],'escolta',$x[0],$x[1],ahora_ms()]);doc_put('perfiles/'.$x[0],['rol'=>'escolta','nombre'=>$x[1],'chofer'=>$x[2]],'t');$o[]=crear_sesion(q1('SELECT * FROM usuarios WHERE id=?',[$x[0]]));}echo implode(',',$o);`).split(',');
 const adm=await entrarCon('admin1'),op=await entrarCon('oper1');
 const llaves=()=>JSON.parse(php(`$k=openssl_pkey_new(['curve_name'=>'prime256v1','private_key_type'=>OPENSSL_KEYTYPE_EC]);echo json_encode(['p256dh'=>b64u(push_raw_pub($k)),'auth'=>b64u(random_bytes(16))]);`));
 let x=await api('push_clave',null,tc);T('el teléfono obtiene la clave pública VAPID',x._s===200&&/^[A-Za-z0-9_-]{87}$/.test(x.clave||''));
 x=await api('push_clave');T('sin sesión no hay clave (401)',x._s===401);
 x=await api('push_suscribir',{endpoint:'https://127.0.0.1/robar',keys:llaves()},tc);T('rechaza servicios push desconocidos (SSRF)',x._s===400);
 x=await api('push_suscribir',{endpoint:'https://fcm.googleapis.com/fcm/send/x',keys:{p256dh:'abc',auth:'x'}},tc);T('rechaza claves inválidas',x._s===400);
 x=await api('push_suscribir',{endpoint:'https://fcm.googleapis.com/fcm/send/fakeCustodia123',keys:llaves()},tc);T('el custodio se suscribe',x._s===200);
 x=await api('push_suscribir',{endpoint:'https://fcm.googleapis.com/fcm/send/fakeChofer456',keys:llaves()},tch);T('el chofer se suscribe',x._s===200);
 x=await api('push_panel',null,tc);T('un custodio no ve el panel (403)',x._s===403);
 x=await api('push_panel',null,op);const P=x.personas||[];T('el operador ve el panel con custodios y choferes',x._s===200&&P.some(p=>p.id==='pu_c'&&!p.chofer&&p.equipos===1)&&P.some(p=>p.id==='pu_h'&&p.chofer&&p.equipos===1));
 x=await api('push_enviar',{grupo:'todos',titulo:''},adm);T('título obligatorio',x._s===400);
 x=await api('push_enviar',{grupo:'personas',ids:[],titulo:'Hola'},adm);T('elegir personas exige al menos una',x._s===400);
 x=await api('push_enviar',{grupo:'choferes',titulo:'Solo choferes',texto:'Prueba'},adm);
 T('a «solo choferes» va solo al chofer ('+x.personas+' persona)',x._s===200&&x.personas===P.filter(p=>p.chofer).length&&x.personas>=1);
 T('Google aceptó la firma y avisó que la suscripción inventada no existe: se borra ('+x.quitadas+')',x.quitadas>=1);
 const quedan=+php(`echo q1("SELECT COUNT(*) n FROM push_subs WHERE usuario_id='pu_h'")['n'];`),cust=+php(`echo q1("SELECT COUNT(*) n FROM push_subs WHERE usuario_id='pu_c'")['n'];`);
 T('la suscripción del chofer se quitó y la del custodio sigue',quedan===0&&cust===1);
 x=await api('push_panel',null,adm);T('queda en el historial',(x.historial||[]).some(h=>h.titulo==='Solo choferes'&&h.grupo==='choferes'));
 x=await api('push_baja',{endpoint:'https://fcm.googleapis.com/fcm/send/fakeCustodia123'},tc);T('el custodio puede quitar su teléfono',x._s===200&&+php(`echo q1("SELECT COUNT(*) n FROM push_subs WHERE usuario_id='pu_c'")['n'];`)===0);
 console.log(ok+'/'+n);process.exit(ok===n?0:1);
})().catch(e=>{console.log('ERROR',e);process.exit(1)});
