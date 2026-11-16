// 1.7.5 (auditoría externa §6 y §10): pánico solo del custodio asignado y recorrido GPS solo para la sala de control. Uso: S=<servidor de pruebas> P=<proyecto> node pruebas/v175_permisos.js
const fs=require('fs'),{execFileSync}=require('child_process');const S=process.env.S;const {rs,cap,entrarCon}=require(process.env.P+'/pruebas/_entrar.js');
const B='http://localhost:8095/api/index.php',H={'Content-Type':'application/json',Origin:'http://localhost:8095'};
const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';"+c]).toString();
async function api(r,b,t){const h=Object.assign({},H);if(t)h.Authorization='Bearer '+t;const res=await fetch(B+'?r='+r,{method:b?'POST':'GET',headers:h,body:b?JSON.stringify(b):undefined});const j=await res.json().catch(()=>({}));j._s=res.status;return j}
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK    ':'FALLA ')+m)};
const esc=async c=>{fs.writeFileSync(S+'/cap.txt','');rs();const p=await api('login_paso',{usuario:c});const r=await api('login_escolta',{cedula:c,tipo:'V',paso:p.paso});rs();return (await api('login_escolta',{cedula:c,tipo:'V',paso:p.paso,codigo:cap(),metodo:r.metodo})).token};
(async()=>{
 php(`foreach (['51510' => 'p1', '52520' => 'p2'] as $c => $e) doc_put('invitaciones/' . hash('sha256', 'esc:' . doc_norm($c, 'V')), ['rol' => 'escolta', 'nombre' => 'Custodio ' . $e, 'correo' => $e . '@x.com', 'verif' => ['correo'], 'escoltaId' => $e, 'docTipo' => 'V'], 't');
   doc_put('servicios/sP1', ['numero' => 'P-1', 'cliente' => 'Acme', 'origen' => 'A', 'destino' => 'B', 'estado' => 'ruta', 'escolta' => ['escId' => 'p1', 'nombre' => 'C1']], 't');`);
 const E1=await esc('51510'),E2=await esc('52520'),V=await entrarCon('vis1'),O=await entrarCon('oper1');T('entran dos custodios, destinatario y operador',!!(E1&&E2&&V&&O));
 T('pánico del custodio asignado: aceptado',(await api('panico',{servicioId:'sP1',nombre:'X'},E1))._s===200);
 T('pánico de otro custodio sobre ese servicio: rechazado',(await api('panico',{servicioId:'sP1'},E2))._s===403);
 T('pánico de un destinatario: rechazado',(await api('panico',{servicioId:'sP1'},V))._s===403);
 T('pánico de un servicio que no existe: rechazado',(await api('panico',{servicioId:'noexiste'},E1))._s===404);
 const g=await fetch(B+'?r=gps_ruta&imei=app-p1',{headers:Object.assign({Authorization:'Bearer '+V},H)});T('recorrido GPS pedido por un destinatario: rechazado ('+g.status+')',g.status===403);
 const g2=await fetch(B+'?r=gps_ruta&imei=app-p1',{headers:Object.assign({Authorization:'Bearer '+E1},H)});T('recorrido GPS pedido por un custodio: rechazado ('+g2.status+')',g2.status===403);
 const g3=await fetch(B+'?r=gps_ruta&imei=app-p1',{headers:Object.assign({Authorization:'Bearer '+O},H)});T('recorrido GPS pedido por el operador: permitido ('+g3.status+')',g3.status===200);
 php(`doc_put('servicios/sP1', null, 't');`);console.log(ok+'/'+n);
})();
