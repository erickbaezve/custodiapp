// 1.8.7: auditoría interna de lo agregado en 1.7.8–1.8.6 (Centro de seguridad, Difusión, push, respaldos, deshacer actualización).
// Ataques reales contra el servidor de pruebas: permisos por rol, método, SSRF en push, inyección de HTML, tokens públicos y comodines.
const {execFileSync}=require('child_process');const S=process.env.S;const {entrarCon}=require(process.env.P+'/pruebas/_entrar.js');
const B='http://localhost:8095/api/index.php';const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';require_once 'lib/docs.php';"+c]).toString();
async function api(r,b,t,m){const h={'Content-Type':'application/json',Origin:'http://localhost:8095'};if(t)h.Authorization='Bearer '+t;const res=await fetch(B+'?r='+r,{method:m||(b?'POST':'GET'),headers:h,body:b?JSON.stringify(b):undefined});const tx=await res.text();let j={};try{j=JSON.parse(tx)}catch(e){j={_txt:tx}}j._s=res.status;return j}
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
(async()=>{
 const adm=await entrarCon('admin1'),op=await entrarCon('oper1'),vis=await entrarCon('vis1');
 const esc=php(`q("DELETE FROM usuarios WHERE id='aud_e'");q('INSERT INTO usuarios (id, rol, cedula, nombre, creado, activo) VALUES (?,?,?,?,?,1)',['aud_e','escolta','aud_e','Esc Auditoría',ahora_ms()]);echo crear_sesion(q1("SELECT * FROM usuarios WHERE id='aud_e'"));`);
 // 1) permisos: solo coordinador
 const soloCoord=[['difusion_datos'],['difusion_base'],['difusion_contactos&lista=x'],['centro_seguridad'],['difusion_lista_guardar',{nombre:'x'}],['difusion_enviar',{id:'x'}],['difusion_procesar',{}],['difusion_vista',{asunto:'x'}],['difusion_prueba',{asunto:'x',correo:'a@b.co'}],['centro_sesion_cerrar',{id:'aaaaaaaaaaaa'}],['centro_integridad',{}],['respaldo_probar',{}],['respaldo_externo_ahora',{}],['actualizacion_deshacer',{}],['act_estado']];
 for(const [quien,t] of [['operador',op],['visitante',vis],['custodio',esc]]){const R=await Promise.all(soloCoord.map(([r,b])=>api(r,b,t)));T(quien+': las '+soloCoord.length+' acciones de coordinador responden 403',R.every(x=>x._s===403))}
 const sin=await Promise.all(soloCoord.map(([r,b])=>api(r,b)));T('sin sesión: las '+soloCoord.length+' responden 401',sin.every(x=>x._s===401));
 for(const [quien,t] of [['visitante',vis],['custodio',esc]]){const a=await api('push_panel',null,t),b=await api('push_enviar',{grupo:'todos',titulo:'x'},t);T(quien+' no ve ni envía notificaciones push (403)',a._s===403&&b._s===403)}
 // 2) método: lo que cambia datos exige POST
 const G=await Promise.all(['difusion_lista_guardar','difusion_enviar','centro_integridad','centro_sesion_cerrar','push_suscribir','push_enviar','respaldo_probar','actualizacion_deshacer'].map(r=>api(r,null,adm)));T('las acciones que cambian datos rechazan GET (405)',G.every(x=>x._s===405));
 // 3) SSRF en suscripción push
 const k=JSON.parse(php(`require_once 'lib/push.php';$x=openssl_pkey_new(['curve_name'=>'prime256v1','private_key_type'=>OPENSSL_KEYTYPE_EC]);echo json_encode(['p256dh'=>b64u(push_raw_pub($x)),'auth'=>b64u(random_bytes(16))]);`));
 const malos=['https://evil.com\\@fcm.googleapis.com/x','https://evil.com%2f@fcm.googleapis.com/','https://fcm.googleapis.com:8080/x','https://fcm.googleapis.com@evil.com/x','https://evil.com#@fcm.googleapis.com/x','http://fcm.googleapis.com/x','https://fcm.googleapis.com.evil.com/x','https://169.254.169.254/latest/meta-data/','https://localhost/x','file:///etc/passwd'];
 const RS=await Promise.all(malos.map(u=>api('push_suscribir',{endpoint:u,keys:k},esc)));T('push: '+malos.length+' direcciones trampa rechazadas (SSRF)',RS.every(x=>x._s===400));
 T('push: ninguna quedó guardada',+php(`require_once 'lib/push.php';push_esquema();echo q1("SELECT COUNT(*) n FROM push_subs WHERE usuario_id='aud_e'")['n'];`)===0);
 // 4) inyección de HTML en campañas y nombres
 const xss='<img src=x onerror=alert(1)><script>alert(2)</script>';
 let v=await api('difusion_vista',{asunto:xss,titulo:xss,cuerpo:xss+' **'+xss+'**',boton_txt:xss,boton_url:'https://ejemplo.com/"><script>alert(3)</script>'},adm);
 T('vista previa del correo: ningún <script> ni onerror ejecutable',v._s===200&&!/<script/i.test(v.html)&&!/<img[^>]*onerror/i.test(v.html));
 T('vista de Telegram: solo etiquetas permitidas (<b>, <a>)',!/<(?!\/?b>|a href=|\/a>)/.test(v.telegram));
 v=await api('difusion_campana_guardar',{asunto:'x',boton_url:'javascript:alert(1)'},adm);const v2=await api('difusion_campana_guardar',{asunto:'x',boton_url:'data:text/html,<script>alert(1)</script>'},adm);
 T('botón con javascript: o data: rechazado',v._s===400&&v2._s===400);
 // 5) enlace público de baja: sin inyección ni comodines
 const antes=+php(`require_once 'lib/difusion.php';dif_esquema();echo q1('SELECT COUNT(*) n FROM dif_contactos WHERE baja=1')['n'];`);
 for(const t of ["' OR 1=1 --","%","_".repeat(32),"0".repeat(31)+"%",'a'.repeat(33)]){const r=await fetch(B+'?r=difusion_baja&t='+encodeURIComponent(t));await r.text()}
 T('baja pública: tokens trampa no dan de baja a nadie',+php(`echo q1('SELECT COUNT(*) n FROM dif_contactos WHERE baja=1')['n'];`)===antes);
 // 6) cierre de sesiones con comodín SQL
 const ses0=+php(`echo q1('SELECT COUNT(*) n FROM sesiones')['n'];`);
 const W=await Promise.all(['%%%%%%%%%%%%','____________','%','*'].map(id=>api('centro_sesion_cerrar',{id},adm)));T('cerrar sesión con comodines (%, _) rechazado y sin borrar sesiones',W.every(x=>x._s===400)&&+php(`echo q1('SELECT COUNT(*) n FROM sesiones')['n'];`)===ses0);
 // 7) push a «personas» no puede alcanzar coordinadores ni operadores
 const idAdm=php(`echo q1("SELECT id FROM usuarios WHERE usuario='admin1'")['id'];`);let p=await api('push_enviar',{grupo:'personas',ids:[idAdm],titulo:'x'},adm);T('push a «personas» con el id de un coordinador: 0 destinatarios',p._s===200&&p.personas===0);
 // 8) los errores no filtran detalles internos
 let e=await api('centro_seguridad',null,'tokenfalso');T('token falso: 401 sin detalles',e._s===401&&!/(\.php|line|stack)/i.test(JSON.stringify(e)));
 console.log(ok+'/'+n);process.exit(ok===n?0:1);
})().catch(e=>{console.log('ERROR',e);process.exit(1)});
