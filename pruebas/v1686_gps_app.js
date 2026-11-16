// 1.6.86: GPS del teléfono (app nativa). Uso: S=<carpeta del servidor de pruebas> P=<raíz del proyecto> node pruebas/v1686_gps_app.js
const fs=require('fs'),{execFileSync}=require('child_process');const S=process.env.S;
const {rs,cap,entrarCon}=require(process.env.P+'/pruebas/_entrar.js');
const B='http://localhost:8095/api/index.php',H={'Content-Type':'application/json',Origin:'http://localhost:8095'};
const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';"+c]).toString();
async function api(r,b,t,u){const h=Object.assign({},H);if(t)h.Authorization='Bearer '+t;const res=await fetch(u||B+'?r='+r,{method:b?'POST':'GET',headers:h,body:b?JSON.stringify(b):undefined});const j=await res.json().catch(()=>({}));j._s=res.status;return j}
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK  ':'FALLA ')+m)};
(async()=>{
 php(`doc_put('invitaciones/' . hash('sha256', 'esc:' . doc_norm('30300', 'V')), ['rol' => 'escolta', 'nombre' => 'Custodio GPS', 'correo' => 'g@x.com', 'verif' => ['correo'], 'escoltaId' => 'eg1', 'docTipo' => 'V'], 't');
   doc_put('servicios/sG', ['numero' => 'G-1', 'cliente' => 'Acme', 'origen' => 'A', 'destino' => 'B', 'estado' => 'ruta', 'escolta' => ['escId' => 'eg1', 'nombre' => 'CG']], 't');`);
 fs.writeFileSync(S+'/cap.txt','');rs();const p=await api('login_paso',{usuario:'30300'});const r0=await api('login_escolta',{cedula:'30300',tipo:'V',paso:p.paso});rs();
 const E=(await api('login_escolta',{cedula:'30300',tipo:'V',paso:p.paso,codigo:cap(),metodo:r0.metodo})).token;T('custodio entra',!!E);
 const g=await api('gps_app',{},E);T('registra el teléfono: '+g.imei,g.imei==='app-eg1'&&!!g.clave&&/r=gps&id=app-eg1/.test(g.url));
 const A=await entrarCon('admin1');const g2=await api('gps_app',{},A);T('un administrador no puede usarlo (403)',g2._s===403);
 const now=Math.floor(Date.now()/1000);
 const s1=await fetch(g.url,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({imei:g.imei,clave:g.clave,lat:10.49,lon:-66.88,t:now,vel:62.5})});T('posición aceptada ('+s1.status+')',s1.status===200);
 const s2=await fetch(g.url,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({imei:g.imei,clave:'mala',lat:10.49,lon:-66.88,t:now})});T('clave equivocada rechazada ('+s2.status+')',s2.status===401);
 const sv=JSON.parse(php(`echo json_encode(doc_get('servicios/sG')['gpsVivo'] ?? null);`));T('la posición llega al servicio del custodio: '+(sv&&sv.coords),!!(sv&&sv.coords==='10.49,-66.88'&&sv.quien));
 const d=JSON.parse(php(`echo json_encode(q1("SELECT protocolo, asig_tipo, asig_id FROM gps_dispositivos WHERE imei='app-eg1'"));`));T('equipo asignado al custodio: '+JSON.stringify(d),d.protocolo==='app'&&d.asig_tipo==='custodio'&&d.asig_id==='eg1');
 const g3=await api('gps_app',{},E);const s3=await fetch(g.url,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({imei:g.imei,clave:g.clave,lat:10.5,lon:-66.9,t:now+60})});T('al registrarse otra vez la clave vieja deja de servir ('+s3.status+')',s3.status===401&&g3.clave!==g.clave);
 php(`q("DELETE FROM gps_dispositivos WHERE imei='app-eg1'"); q("DELETE FROM gps_posiciones WHERE imei='app-eg1'"); doc_put('servicios/sG', null, 't');`);
 console.log(ok+'/'+n);
})();
