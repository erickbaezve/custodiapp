// 1.8.0: Difusión por correo y Telegram en Custodiapp. Pruebas reales contra el servidor local (8095).
// La copia de prueba tiene enviar_correo() redirigido a <S>/correos.txt y «falla@demo.test» simula un buzón que rechaza.
const fs=require('fs');const S=process.env.S;const {entrarCon}=require(process.env.P+'/pruebas/_entrar.js');
const B='http://localhost:8095/api/index.php';
async function api(r,b,t){const h={'Content-Type':'application/json',Origin:'http://localhost:8095'};if(t)h.Authorization='Bearer '+t;const res=await fetch(B+'?r='+r,{method:b?'POST':'GET',headers:h,body:b?JSON.stringify(b):undefined});const j=await res.json().catch(()=>({}));j._s=res.status;return j}
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const correos=()=>fs.readFileSync(S+'/correos.txt','utf8').trim().split('\n').filter(Boolean).map(JSON.parse);
(async()=>{
 fs.writeFileSync(S+'/correos.txt','');
 const adm=await entrarCon('admin1'),op=await entrarCon('oper1');
 let x=await api('difusion_datos',null,op);T('un operador no puede entrar (403)',x._s===403);
 x=await api('difusion_lista_guardar',{nombre:'Clientes VIP'},adm);const L=x.id;T('crea una lista',x._s===200&&!!L);
 x=await api('difusion_contactos_agregar',{lista:L,texto:'Nombre,Correo,Telegram\nAna Pérez, ana@demo.test\nLuis Gómez; luis@demo.test; @luisg\nana@demo.test\nsin datos\nRota, falla@demo.test\nBaja Uno, baja@demo.test'},adm);
 T('agrega contactos pegados ('+x.agregados+' agregados, '+x.omitidos+' omitidos)',x.agregados===4&&x.omitidos===2);
 x=await api('difusion_contactos&lista='+L,null,adm);const K=x.contactos||[];T('lista los contactos (4)',K.length===4);
 T('reconoce el Telegram @luisg',K.some(k=>k.correo==='luis@demo.test'&&k.telegram==='@luisg'));
 // baja con el enlace público
 const tok=require('child_process').execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';echo q1(\"SELECT token FROM dif_contactos WHERE correo='baja@demo.test' AND lista_id='"+L+"'\")['token'];"]).toString();
 let res=await fetch(B+'?r=difusion_baja&t='+tok);let h=await res.text();T('el enlace de baja funciona sin sesión',res.status===200&&/no recibirá más/.test(h));
 res=await fetch(B+'?r=difusion_baja&t='+'f'.repeat(32));h=await res.text();T('un enlace falso no da de baja a nadie',/no es válido/.test(h));
 // campaña
 const C={asunto:'Novedades de {nombre}',titulo:'Hola {nombre}',cuerpo:'Le contamos **algo importante**.\n\nVisite https://ejemplo.com/info <script>alert(1)</script>',boton_txt:'Ver más',boton_url:'https://ejemplo.com',lista_id:L,canal:'correo'};
 x=await api('difusion_campana_guardar',Object.assign({},C,{boton_url:'javascript:alert(1)'}),adm);T('rechaza un botón con enlace peligroso',x._s===400);
 x=await api('difusion_campana_guardar',C,adm);const Cid=x.id;T('guarda la campaña como borrador',x._s===200&&!!Cid);
 x=await api('difusion_vista',C,adm);T('la vista previa usa la plantilla, negrita, enlaces y escapa el HTML',/<b>algo importante<\/b>/.test(x.html)&&/href="https:\/\/ejemplo.com\/info"/.test(x.html)&&!/<script>/.test(x.html)&&/&lt;script&gt;/.test(x.html)&&/No quiero recibir más/.test(x.html));
 x=await api('difusion_prueba',Object.assign({},C,{correo:'yo@demo.test',nombre:'Erick'}),adm);let m=correos().pop();T('envía la prueba solo a quien se indica',x._s===200&&m.para[0]==='yo@demo.test'&&/^\[Prueba\]/.test(m.asunto)&&/Hola Erick/.test(m.html));
 fs.writeFileSync(S+'/correos.txt','');
 x=await api('difusion_enviar',{id:Cid},adm);T('envía a la lista ('+x.total+' mensajes, sin el dado de baja)',x._s===200&&x.total===3);
 for(let i=0;i<5;i++){x=await api('difusion_procesar',{id:Cid},adm);if(x.campana&&x.campana.estado==='enviada')break}
 T('termina el envío (ok '+x.campana.ok+', fallos '+x.campana.fallos+')',x.campana.estado==='enviada'&&x.campana.ok===2&&x.campana.fallos===1);
 const E=correos();T('cada persona recibe su propio correo (nadie ve a los demás)',E.length===2&&E.every(e=>e.para.length===1));
 T('personaliza {nombre} en asunto y saludo',E.some(e=>e.asunto==='Novedades de Ana Pérez'&&/Hola Ana Pérez/.test(e.html)));
 T('cada correo trae su propio enlace de baja',E.every(e=>/difusion_baja&amp;t=[a-f0-9]{32}/.test(e.html))&&new Set(E.map(e=>e.html.match(/t=([a-f0-9]{32})/)[1])).size===2);
 T('el dado de baja no recibió nada',!E.some(e=>e.para[0]==='baja@demo.test'));
 x=await api('difusion_campana_guardar',Object.assign({id:Cid},C),adm);T('una campaña enviada no se puede editar',x._s===400);
 x=await api('difusion_enviar',{id:Cid},adm);T('ni enviar dos veces',x._s===400);
 x=await api('difusion_datos',null,adm);T('el resumen muestra la lista con 1 baja',(x.listas||[]).some(l=>l.id===L&&l.n===4&&l.bajas===1));
 x=await api('difusion_lista_guardar',{nombre:''},adm);T('lista sin nombre rechazada',x._s===400);
 console.log(ok+'/'+n);process.exit(ok===n?0:1);
})().catch(e=>{console.log('ERROR',e);process.exit(1)});
