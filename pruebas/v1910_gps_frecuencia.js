// 1.9.10: frecuencia del GPS y del SMS sin señal de cada teléfono (app nativa), configurable desde el Mapa de GPS por el coordinador o el operador.
// El teléfono la recibe en la cabecera «X-RCC-Cfg» de cada envío y al registrarse (gps_app / gps_sms_clave).
// Uso: S=<carpeta del servidor de pruebas> P=<raíz del proyecto> node pruebas/v1910_gps_frecuencia.js
const fs=require('fs'),{execFileSync}=require('child_process');const S=process.env.S;
const {rs,cap,entrarCon}=require(process.env.P+'/pruebas/_entrar.js');
const B='http://localhost:8095/api/index.php',H={'Content-Type':'application/json',Origin:'http://localhost:8095'};
const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';"+c]).toString();
async function api(r,b,t){const h=Object.assign({},H);if(t)h.Authorization='Bearer '+t;const res=await fetch(B+'?r='+r,{method:b?'POST':'GET',headers:h,body:b?JSON.stringify(b):undefined});const j=await res.json().catch(()=>({}));j._s=res.status;return j}
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const cfgDe=r=>r.headers.get('x-rcc-cfg')||'';
(async()=>{
 php(`q("DELETE FROM ajustes WHERE clave='gps_app_def'"); q("DELETE FROM gps_dispositivos WHERE imei IN ('app-ef1','ext-ef1')");
   doc_put('invitaciones/' . hash('sha256', 'esc:' . doc_norm('40400', 'V')), ['rol' => 'escolta', 'nombre' => 'Custodio Frecuencia', 'correo' => 'f@x.com', 'verif' => ['correo'], 'escoltaId' => 'ef1', 'docTipo' => 'V'], 't');
   doc_put('servicios/sF', ['numero' => 'F-1', 'cliente' => 'Acme', 'origen' => 'A', 'destino' => 'B', 'estado' => 'ruta', 'escolta' => ['escId' => 'ef1', 'nombre' => 'CF']], 't');
   ajuste_guardar('gps_sms_num', '+584120000000');`);
 try{
  fs.writeFileSync(S+'/cap.txt','');rs();const p=await api('login_paso',{usuario:'40400'});const r0=await api('login_escolta',{cedula:'40400',tipo:'V',paso:p.paso});rs();
  const E=(await api('login_escolta',{cedula:'40400',tipo:'V',paso:p.paso,codigo:cap(),metodo:r0.metodo})).token;T('custodio entra',!!E);
  const g=await api('gps_app',{},E);T('al registrarse recibe 5 min de GPS por defecto ('+g.segundos+' s) y 30 min de SMS ('+g.sms_min+')',g.segundos===300&&g.sms_min===30);
  const sk=await api('gps_sms_clave',{},E);T('la clave de SMS trae los minutos del SMS ('+sk.minutos+')',sk.minutos===30);
  const t0=Math.floor(Date.now()/1000)-3600,env=(t,lat)=>fetch(g.url,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({imei:g.imei,clave:g.clave,lat:lat||10.49,lon:-66.88,t:t})});
  let r=await env(t0);T('cada envío devuelve la frecuencia al teléfono ('+cfgDe(r)+')',r.status===200&&cfgDe(r)==='seg=300;sms=30');
  const A=await entrarCon('admin1'),O=await entrarCon('oper1'),V=await entrarCon('vis1');
  let x=await api('gps_frecuencia',{imei:g.imei,gps:2,sms:15},O);T('el operador cambia la frecuencia del teléfono',x._s===200&&x.equipos===1);
  r=await env(t0+150);T('el teléfono recibe la nueva frecuencia en su próximo envío ('+cfgDe(r)+')',cfgDe(r)==='seg=120;sms=15');
  const sv=JSON.parse(php(`echo json_encode(doc_get('servicios/sF')['gpsVivo'] ?? null);`));T('la posición en vivo del servicio sigue el ritmo del teléfono (2 min, no 15)',!!sv&&sv.ms===(t0+150)*1000);
  x=await api('gps_frecuencia',{imei:g.imei,gps:2,sms:15},V);T('un visitante no puede cambiarla (403)',x._s===403);
  x=await api('gps_frecuencia',{imei:g.imei,gps:0,sms:15},A);T('GPS fuera de rango (0 min) rechazado',x._s===400);
  x=await api('gps_frecuencia',{imei:g.imei,gps:5,sms:5},A);T('SMS fuera de rango (5 min) rechazado',x._s===400);
  x=await api('gps_frecuencia',{imei:'no-existe',gps:5,sms:30},A);T('equipo inexistente → 404',x._s===404);
  php(`q("INSERT INTO gps_dispositivos (id, imei, nombre, protocolo, placa, servicio_id, activo, creado, clave_hash) VALUES ('xef1','ext-ef1','Rastreador','owntracks','',' ',1,1,'x')");`);
  x=await api('gps_frecuencia',{imei:'ext-ef1',gps:5,sms:30},A);T('un equipo que no es la app de Custodiapp no se configura desde aquí (400)',x._s===400);
  const g2=await api('gps_app',{},E);T('al volver a registrarse conserva la frecuencia del panel ('+g2.segundos+' s, SMS '+g2.sms_min+')',g2.segundos===120&&g2.sms_min===15);
  x=await api('gps_frecuencia',{imei:g.imei,gps:10,sms:60,todos:1},A);T('«a todos los teléfonos» cambia todos los de la app ('+x.equipos+')',x._s===200&&x.equipos>=1);
  const L=await api('gps_dispositivos',null,O),d=(L.dispositivos||[]).find(z=>z.imei===g.imei),e=(L.dispositivos||[]).find(z=>z.imei==='ext-ef1');
  T('el listado muestra la frecuencia y el valor de la empresa',!!d&&+d.intervalo===10&&+d.sms_min===60&&L.app_def&&L.app_def.gps===10&&L.app_def.sms===60);
  T('el rastreador de otro tipo no se tocó',!!e&&+(e.intervalo||15)!==10);
  r=await fetch(g2.url,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({imei:g2.imei,clave:g2.clave,lat:10.5,lon:-66.9,t:t0+900})});T('el teléfono recibe la frecuencia de la empresa ('+cfgDe(r)+')',cfgDe(r)==='seg=600;sms=60');
  const au=php(`echo q1("SELECT COUNT(*) n FROM auditoria WHERE accion='gps_frecuencia'")['n'] ?? 0;`);T('cada cambio queda en la auditoría ('+au+')',+au>=2);
 }finally{php(`q("DELETE FROM gps_dispositivos WHERE imei IN ('app-ef1','ext-ef1')"); q("DELETE FROM gps_posiciones WHERE imei='app-ef1'"); q("DELETE FROM ajustes WHERE clave IN ('gps_app_def','gps_sms_num')"); doc_put('servicios/sF', null, 't');`)}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1);
})().catch(e=>{console.log('ERROR '+e.stack);console.log(`\n${ok}/${n+1}`);process.exit(1)});
