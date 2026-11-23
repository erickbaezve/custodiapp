// 1.9.15: (1) el mismo cambio enviado varias veces a la vez (reintentos del teléfono con mala señal) se guarda una sola vez, responde bien
// y no genera alertas críticas falsas ni correos repetidos; (2) el GPS de un teléfono recuerda el servicio en curso de la persona
// (no lee todos los servicios en cada posición) y cambia de servicio o se detiene cuando corresponde.
// Uso: S=<carpeta del servidor de pruebas> P=<raíz del proyecto> node pruebas/v1915_duplicados_gps.js
const fs=require('fs'),{execFileSync}=require('child_process');const S=process.env.S;
const {rs,cap,entrarCon}=require(process.env.P+'/pruebas/_entrar.js');
const B='http://localhost:8095/api/index.php',H={'Content-Type':'application/json',Origin:'http://localhost:8095'};
const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';"+c]).toString();
async function api(r,b,t){const h=Object.assign({},H);if(t)h.Authorization='Bearer '+t;const res=await fetch(B+'?r='+r,{method:b?'POST':'GET',headers:h,body:b?JSON.stringify(b):undefined});const j=await res.json().catch(()=>({}));j._s=res.status;return j}
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
(async()=>{
 php(`doc_put('invitaciones/' . hash('sha256', 'esc:' . doc_norm('50500', 'V')), ['rol' => 'escolta', 'nombre' => 'Custodio Caché', 'correo' => 'k@x.com', 'verif' => ['correo'], 'escoltaId' => 'ek1', 'docTipo' => 'V'], 't');
   doc_put('servicios/sK1', ['numero' => 'K-1', 'cliente' => 'Acme', 'origen' => 'A', 'destino' => 'B', 'estado' => 'ruta', 'escolta' => ['escId' => 'ek1', 'nombre' => 'CK']], 't');
   doc_put('servicios/sDup', ['numero' => 'D-1', 'cliente' => 'Acme', 'origen' => 'A', 'destino' => 'B', 'estado' => 'ruta', 'escolta' => ['escId' => 'x', 'nombre' => 'X']], 't');
   q("DELETE FROM gps_dispositivos WHERE imei='app-ek1'");`);
 try{
  const A=await entrarCon('admin1');
  // 1) duplicados simultáneos
  const a0=+php(`echo q1("SELECT COUNT(*) n FROM auditoria WHERE accion='error_sistema'")['n'];`);
  const opR={id:'dup'+Date.now(),k:'set',path:'servicios/sDup/reportes/r1',data:{t:new Date().toISOString(),ubicacion:'Peaje',estado:'ruta',porNombre:'Operador'},t:Date.now()};
  const R=await Promise.all(Array.from({length:10},()=>api('sync',{ops:[opR],cursor:0},A)));
  T('10 envíos simultáneos del mismo reporte: todas las respuestas 200 ('+R.map(r=>r._s).join(',')+')',R.every(r=>r._s===200));
  T('todas dicen «guardado» (una nueva y el resto duplicado)',R.every(r=>r.resultados&&r.resultados[0]&&r.resultados[0].ok===true));
  T('el reporte quedó una sola vez',+php(`echo q1("SELECT COUNT(*) n FROM ops WHERE op_id=?", ['${opR.id}'])['n'];`)===1&&php(`echo json_encode(doc_get('servicios/sDup/reportes/r1'));`).includes('Peaje'));
  const a1=+php(`echo q1("SELECT COUNT(*) n FROM auditoria WHERE accion='error_sistema'")['n'];`);
  T('sin alertas críticas falsas ('+(a1-a0)+' nuevas)',a1===a0);
  // reportes distintos a la vez: ninguno se pierde (se guarda o pide reintentar; al reintentar se guarda)
  const ops10=Array.from({length:10},(_,i)=>({id:'par'+i+'_'+Date.now(),k:'set',path:'servicios/sDup/reportes/p'+i,data:{t:new Date().toISOString(),ubicacion:'Punto '+i,estado:'ruta'},t:Date.now()}));
  const R10=await Promise.all(ops10.map(o=>api('sync',{ops:[o],cursor:0},A)));const res10=R10.map(r=>r.resultados&&r.resultados[0]||{});
  T('10 reportes distintos a la vez: ninguno rechazado ('+res10.filter(x=>x.ok).length+' guardados, '+res10.filter(x=>x.retry).length+' a reintentar)',res10.every(x=>x.ok||x.retry));
  for(let i=0;i<10;i++)if(res10[i].retry){for(let k=0;k<5;k++){const r=await api('sync',{ops:[ops10[i]],cursor:0},A);if(r.resultados[0].ok)break}}
  T('al reintentar quedan los 10 reportes guardados',ops10.every((o,i)=>php("echo json_encode(doc_get('servicios/sDup/reportes/p"+i+"'));").includes('Punto '+i)));
  const a2=+php(`echo q1("SELECT COUNT(*) n FROM auditoria WHERE accion='error_sistema'")['n'];`);T('sin alertas críticas por los bloqueos momentáneos ('+(a2-a0)+')',a2===a0);
  const rech=+php(`echo q1("SELECT COUNT(*) n FROM ops WHERE op_id LIKE 'par%' AND resultado='rechazado'")['n'];`);T('ningún reporte quedó marcado como rechazado ('+rech+')',rech===0);
  const opC={id:'dupc'+Date.now(),k:'correo',data:{to:'cliente@x.com',subject:'Reporte de prueba 1915',html:'<p>x</p>'},t:Date.now()};
  const RC=await Promise.all(Array.from({length:8},()=>api('sync',{ops:[opC],cursor:0},A)));
  const nc=+php(`echo q1("SELECT COUNT(*) n FROM correos WHERE op_id=?", ['${opC.id}'])['n'];`);
  T('8 envíos simultáneos del mismo correo: un solo correo en la cola ('+nc+') y respuestas 200',nc===1&&RC.every(r=>r._s===200));
  /* 1.9.58: la app manda la «plantilla» (el reporte) y el servidor arma el correo con el modelo único (lib/correo_reporte.php) */
  const opP={id:'plt'+Date.now(),k:'correo',data:{to:'cliente@x.com',subject:'x',body:'x',attachments:[],plantilla:{sid:'sDup',rep:{t:new Date().toISOString(),estado:'ruta',ubicacion:'Punto plantilla',porNombre:'Op',porId:'u'},reenvio:'',IM:{tk:'zz<x',mapa:'javascript:alert(1)'}}},t:Date.now()};
  const RP=await api('sync',{ops:[opP],cursor:0},A);const cg=php(`$c=q1("SELECT asunto,carga FROM correos WHERE op_id=?", ['${opP.id}']); echo ($c['asunto'] ?? '') . '|||' . ($c['carga'] ?? '');`);
  T('correo con «plantilla»: el servidor lo arma con el modelo único (cabecera con la guía, datos del servicio) y no guarda la plantilla',RP.resultados&&RP.resultados[0].ok&&cg.startsWith('[Guía D-1]')&&(cg.includes('Preparado para')||cg.endsWith('|||{}'))&&!cg.includes('"plantilla"') /* si ya se envió, la carga queda vacía */);
  T('correo con «plantilla»: imágenes que no son del propio servidor se descartan',!cg.includes('javascript:alert')&&!cg.includes('zz<x'));
  // 2) GPS con memoria del servicio
  fs.writeFileSync(S+'/cap.txt','');rs();const p=await api('login_paso',{usuario:'50500'});const r0=await api('login_escolta',{cedula:'50500',tipo:'V',paso:p.paso});rs();
  const E=(await api('login_escolta',{cedula:'50500',tipo:'V',paso:p.paso,codigo:cap(),metodo:r0.metodo})).token;const g=await api('gps_app',{},E);
  const t0=Math.floor(Date.now()/1000)-7200,env=(t,lat)=>fetch(g.url,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({imei:g.imei,clave:g.clave,lat:lat,lon:-66.9,t:t})});
  const cache=()=>JSON.parse(php(`echo json_encode(q1("SELECT srv_cache FROM gps_dispositivos WHERE imei='app-ek1'"));`)).srv_cache;
  let x=await env(t0,10.1);T('primer punto: aceptado y el teléfono recuerda su servicio ('+cache()+')',x.status===200&&cache()==='sK1'&&x.headers.get('x-rcc-detener')!=='1');
  T('la posición llega al servicio',(JSON.parse(php(`echo json_encode(doc_get('servicios/sK1')['gpsVivo'] ?? null);`))||{}).coords==='10.1,-66.9');
  php(`$s = doc_get('servicios/sK1'); $s['estado'] = 'entregado'; doc_put('servicios/sK1', $s, 't'); doc_put('servicios/sK2', ['numero' => 'K-2', 'cliente' => 'Acme', 'origen' => 'A', 'destino' => 'B', 'estado' => 'ruta', 'escolta' => ['escId' => 'ek1', 'nombre' => 'CK']], 't');`);
  x=await env(t0+1200,10.2);T('entregado el primero y asignado otro: cambia al servicio nuevo ('+cache()+')',x.status===200&&cache()==='sK2'&&x.headers.get('x-rcc-detener')!=='1');
  T('la posición nueva va al servicio nuevo',(JSON.parse(php(`echo json_encode(doc_get('servicios/sK2')['gpsVivo'] ?? null);`))||{}).coords==='10.2,-66.9');
  php(`$s = doc_get('servicios/sK2'); $s['estado'] = 'entregado'; doc_put('servicios/sK2', $s, 't');`);
  x=await env(t0+2400,10.3);T('sin servicio en curso: el teléfono recibe «detener» y se olvida el servicio',x.headers.get('x-rcc-detener')==='1'&&cache()==='');
  php(`doc_put('servicios/sK3', ['numero' => 'K-3', 'cliente' => 'Acme', 'origen' => 'A', 'destino' => 'B', 'estado' => 'ruta', 'escolta' => ['escId' => 'ek1', 'nombre' => 'CK']], 't');`);
  x=await env(t0+3600,10.4);T('servicio nuevo justo después: se reconoce en el siguiente punto, sin «detener»',x.headers.get('x-rcc-detener')!=='1'&&cache()==='sK3');
  // 3) duración de la sesión en el navegador elegida en Mi empresa → Seguridad
  const dur=php(`$g = doc_get('config/general') ?: []; $o = $g; $g['seguridad']['sesionDias'] = 7; doc_put('config/general', $g, 't'); echo sesion_dias(), ' '; doc_put('config/general', $o, 't');`).trim();
  const dur0=php(`echo sesion_dias();`).trim();
  T('duración de la sesión: con 7 días elegidos en el panel → '+dur.split(' ')[0]+'; sin elegir → '+dur0+' (archivo de configuración)',dur.split(' ')[0]==='7'&&dur0==='30');
 }finally{php(`q("DELETE FROM gps_dispositivos WHERE imei='app-ek1'"); q("DELETE FROM gps_posiciones WHERE imei='app-ek1'"); foreach (['sK1','sK2','sK3','sDup'] as $k) doc_put('servicios/' . $k, null, 't');`)}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1);
})().catch(e=>{console.log('ERROR '+e.stack);console.log(`\n${ok}/${n+1}`);process.exit(1)});
