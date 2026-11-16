// 1.6.87: ubicación por SMS sin internet. Uso: S=<carpeta del servidor de pruebas> P=<raíz del proyecto> node pruebas/v1687_gps_sms.js
const fs=require('fs'),crypto=require('crypto'),{execFileSync}=require('child_process');const S=process.env.S;
const {rs,cap,entrarCon}=require(process.env.P+'/pruebas/_entrar.js');
const B='http://localhost:8095/api/index.php',H={'Content-Type':'application/json',Origin:'http://localhost:8095'};
const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';"+c]).toString();
async function api(r,b,t){const h=Object.assign({},H);if(t)h.Authorization='Bearer '+t;const res=await fetch(B+'?r='+r,{method:b?'POST':'GET',headers:h,body:b?JSON.stringify(b):undefined});const j=await res.json().catch(()=>({}));j._s=res.status;return j}
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK  ':'FALLA ')+m)};
const firma=(sk,eid,la,lo,t)=>crypto.createHmac('sha256',sk).update(eid+'|'+la+'|'+lo+'|'+t).digest('hex').slice(0,10);
(async()=>{
 php(`doc_put('invitaciones/' . hash('sha256', 'esc:' . doc_norm('40400', 'V')), ['rol' => 'escolta', 'nombre' => 'Chofer SMS', 'correo' => 's@x.com', 'verif' => ['correo'], 'escoltaId' => 'cs1', 'docTipo' => 'V', 'chofer' => true], 't');
   doc_put('conductores/cs1', ['nombre' => 'Chofer SMS', 'cedula' => '40400'], 't');
   doc_put('servicios/sS', ['numero' => 'S-1', 'cliente' => 'Acme', 'origen' => 'A', 'destino' => 'B', 'estado' => 'ruta', 'conductor' => ['conId' => 'cs1', 'nombre' => 'Chofer SMS', 'cedula' => '40400']], 't');`);
 fs.writeFileSync(S+'/cap.txt','');rs();const p=await api('login_paso',{usuario:'40400'});const r0=await api('login_escolta',{cedula:'40400',tipo:'V',paso:p.paso});rs();
 const E=(await api('login_escolta',{cedula:'40400',tipo:'V',paso:p.paso,codigo:cap(),metodo:r0.metodo})).token;T('chofer entra',!!E);
 const A=await entrarCon('admin1');
 let c0=await api('gps_sms_clave',{},E);T('sin número configurado no entrega clave',c0.sms==='');
 const cfg=await api('gps_sms_cfg',{numero:'+58 412-555 0101'},A);T('administrador guarda el número: '+cfg.numero,cfg.numero==='+584125550101'&&/r=sms_entrante&t=[0-9a-f]{32}/.test(cfg.url));
 const c=await api('gps_sms_clave',{},E);T('el chofer recibe número y clave SMS',c.sms==='+584125550101'&&c.eid==='cs1'&&/^[0-9a-f]{32}$/.test(c.sk));
 const c2=await api('gps_sms_clave',{},E);T('la clave SMS es estable',c2.sk===c.sk);
 const d=JSON.parse(php(`echo json_encode(q1("SELECT asig_tipo, asig_id FROM gps_dispositivos WHERE imei='app-cs1'"));`));T('equipo del teléfono asignado como chofer',d.asig_tipo==='chofer'&&d.asig_id==='cs1');
 const t=Math.floor(Date.now()/1000).toString(36),la='10.48123',lo='-66.90456',msg=`Custodiapp ubicación CU1 cs1 ${la} ${lo} ${t} ${firma(c.sk,'cs1',la,lo,t)}`;
 const s1=await (await fetch(cfg.url,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({event:'sms:received',payload:{message:msg,phoneNumber:'+584145550000'}})})).json();T('pasarela Android (JSON): aceptado',s1.aceptados===1);
 const sv=JSON.parse(php(`echo json_encode(doc_get('servicios/sS')['gpsVivo'] ?? null);`));T('la posición llega al servicio del chofer: '+(sv&&sv.coords)+' fuente '+(sv&&sv.fuente),!!(sv&&sv.coords==='10.48123,-66.90456'&&sv.fuente==='sms'));
 const s2=await (await fetch(cfg.url,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({message:msg})})).json();T('el mismo SMS repetido se rechaza',s2.aceptados===0&&s2.rechazados[0]==='repetido');
 const t2=(parseInt(t,36)+60).toString(36),mal=`CU1 cs1 10.500 -66.900 ${t2} 0123456789`;
 const s3=await (await fetch(cfg.url,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({text:mal})})).json();T('firma falsa rechazada',s3.aceptados===0&&s3.rechazados[0]==='firma');
 const la2='10.49000',lo2='-66.91000',m3=`CU1 cs1 ${la2} ${lo2} ${t2} ${firma(c.sk,'cs1',la2,lo2,t2)}`;
 const s4=await fetch(cfg.url,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({Body:m3,From:'+584145550000'})});T('proveedor tipo Twilio (formulario): '+s4.status+' '+(await s4.text()),s4.status===200);
 const pos=+php(`echo q1("SELECT COUNT(*) AS n FROM gps_posiciones WHERE imei='app-cs1' AND fuente='sms'")['n'];`);T('posiciones por SMS guardadas: '+pos,pos===2);
 const s5=await fetch(cfg.url.replace(/t=[0-9a-f]+/,'t=malo'),{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({message:msg})});T('dirección sin la clave correcta: '+s5.status,s5.status===403);
 const g=await api('gps_app',{},E);T('el GPS por internet sigue funcionando para el chofer',(await fetch(g.url,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({imei:g.imei,clave:g.clave,lat:10.5,lon:-66.9,t:Math.floor(Date.now()/1000)+120})})).status===200);
 php(`q("DELETE FROM gps_dispositivos WHERE imei='app-cs1'"); q("DELETE FROM gps_posiciones WHERE imei='app-cs1'"); doc_put('servicios/sS', null, 't'); ajuste_guardar('gps_sms_num', '');`);
 console.log(ok+'/'+n);
})();
