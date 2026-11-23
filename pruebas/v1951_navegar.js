// 1.9.51: navegación del custodio y chofer. API nav_ruta (ruta más corta por OSRM, pasos e indicaciones), permisos (solo el custodio
// o chofer asignado y la sala), validaciones y servidor de rutas propio (nav_cfg, solo coordinador). OSRM simulado en 127.0.0.1:8062.
// Uso: S=<carpeta del servidor de pruebas> P=<proyecto> node pruebas/v1951_navegar.js
const fs=require('fs'),os=require('os'),path=require('path'),{execFileSync,spawn}=require('child_process');const S=process.env.S;const {rs,cap,entrarCon}=require(process.env.P+'/pruebas/_entrar.js');
const B='http://localhost:8095/api/index.php',H={'Content-Type':'application/json',Origin:'http://localhost:8095'};
const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';"+c]).toString();
async function api(r,b,t){const h=Object.assign({},H);if(t)h.Authorization='Bearer '+t;const res=await fetch(B+'?r='+r,{method:b?'POST':'GET',headers:h,body:b?JSON.stringify(b):undefined});const j=await res.json().catch(()=>({}));j._s=res.status;return j}
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK    ':'FALLA ')+m)};
const esc=async c=>{fs.writeFileSync(S+'/cap.txt','');rs();const p=await api('login_paso',{usuario:c});const r=await api('login_escolta',{cedula:c,tipo:'V',paso:p.paso});rs();return (await api('login_escolta',{cedula:c,tipo:'V',paso:p.paso,codigo:cap(),metodo:r.metodo||'correo'})).token};
const W=fs.mkdtempSync(path.join(os.tmpdir(),'rcc_osrm_'));
fs.writeFileSync(W+'/r.php',`<?php
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH); file_put_contents(__DIR__ . '/ult.txt', $_SERVER['REQUEST_URI']); header('Content-Type: application/json');
if (!preg_match('#^/route/v1/driving/(-?[\\d.]+),(-?[\\d.]+);(-?[\\d.]+),(-?[\\d.]+)$#', $p, $m)) { http_response_code(400); exit('{"code":"InvalidUrl"}'); }
[$x, $lo1, $la1, $lo2, $la2] = $m; if ((float) $la2 === 1.5) exit('{"code":"NoRoute","message":"Impossible route"}');
$mid = [((float) $lo1 + (float) $lo2) / 2, (float) $la1];
echo json_encode(['code' => 'Ok', 'routes' => [['distance' => 12345.6, 'duration' => 900.4, 'geometry' => ['type' => 'LineString', 'coordinates' => [[(float) $lo1, (float) $la1], $mid, [(float) $lo2, (float) $la2]]],
  'legs' => [['steps' => [
    ['distance' => 5000, 'duration' => 400, 'name' => 'Avenida Libertador', 'maneuver' => ['type' => 'depart', 'location' => [(float) $lo1, (float) $la1]]],
    ['distance' => 7345.6, 'duration' => 500.4, 'name' => 'Calle 5', 'ref' => 'T-01', 'maneuver' => ['type' => 'turn', 'modifier' => 'right', 'location' => $mid]],
    ['distance' => 0, 'duration' => 0, 'name' => '', 'maneuver' => ['type' => 'roundabout', 'modifier' => 'right', 'exit' => 2, 'location' => $mid]],
    ['distance' => 0, 'duration' => 0, 'name' => 'Destino', 'maneuver' => ['type' => 'arrive', 'modifier' => 'left', 'location' => [(float) $lo2, (float) $la2]]]]]]]]]);
`);
const mock=spawn('php',['-S','127.0.0.1:8062',W+'/r.php'],{stdio:'ignore'});
(async()=>{try{
 for(let i=0;i<30;i++){try{await fetch('http://127.0.0.1:8062/');break}catch(e){await new Promise(r=>setTimeout(r,200))}}
 php(`foreach (['61610' => 'n1', '62620' => 'n2', '63630' => 'nc'] as $c => $e) doc_put('invitaciones/' . hash('sha256', 'esc:' . doc_norm($c, 'V')), ['rol' => 'escolta', 'nombre' => 'Custodio ' . $e, 'correo' => $e . '@x.com', 'verif' => ['correo'], 'escoltaId' => $e, 'docTipo' => 'V', 'documento' => $c], 't');
   doc_put('servicios/sN1', ['numero' => 'N-1', 'cliente' => 'Acme', 'origen' => 'Caracas', 'destino' => 'Valencia', 'estado' => 'ruta', 'escolta' => ['escId' => 'n1', 'nombre' => 'C1'], 'conductor' => ['conId' => 'nc', 'nombre' => 'Chofer']], 't');
   q("DELETE FROM ajustes WHERE clave='nav_osrm'");`);
 const E1=await esc('61610'),E2=await esc('62620'),EC=await esc('63630'),A=await entrarCon('admin1'),O=await entrarCon('oper1'),V=await entrarCon('vis1');
 T('entran custodio asignado, otro custodio, chofer asignado, coordinador, operador y destinatario',!!(E1&&E2&&EC&&A&&O&&V));
 // servidor de rutas propio
 T('el operador no puede cambiar el servidor de rutas',(await api('nav_cfg',{osrm:'http://127.0.0.1:8062'},O))._s===403);
 T('una dirección sin http(s) se rechaza',(await api('nav_cfg',{osrm:'ftp://x'},A))._s===400);
 const c=await api('nav_cfg',{osrm:'http://127.0.0.1:8062/'},A);T('el coordinador pone su OSRM propio (aunque esté en el mismo VPS)',c._s===200);
 T('el coordinador lo ve guardado',(await api('nav_estado',null,A)).osrm==='http://127.0.0.1:8062/');
 const desde=[10.4806,-66.9036],hasta=[10.1621,-68.0077];
 const r=await api('nav_ruta',{servicioId:'sN1',desde,hasta},E1);
 T('custodio asignado: obtiene la ruta ('+r._s+')',r._s===200&&r.dist===12346&&r.dur===900);
 const u=fs.readFileSync(W+'/ult.txt','utf8');
 T('pide a OSRM en orden lon,lat con pasos y la línea completa',u.startsWith('/route/v1/driving/-66.9036,10.4806;-68.0077,10.1621?')&&/steps=true/.test(u)&&/geometries=geojson/.test(u)&&/overview=full/.test(u));
 T('los puntos vuelven como [lat, lon]',JSON.stringify(r.puntos&&r.puntos[0])===JSON.stringify(desde)&&JSON.stringify(r.puntos[2])===JSON.stringify(hasta));
 const p=r.pasos||[];
 T('pasos con tipo, giro, calle, referencia, distancia y lugar',p.length===4&&p[1].tipo==='turn'&&p[1].mod==='right'&&p[1].calle==='Calle 5'&&p[1].ref==='T-01'&&p[1].dist===7346&&p[1].en[0]===10.4806);
 T('la rotonda trae el número de salida y la llegada su lado',p[2].tipo==='roundabout'&&p[2].salida===2&&p[3].tipo==='arrive'&&p[3].mod==='left');
 T('fuente: servidor propio',r.fuente==='propio');
 T('chofer asignado: también obtiene la ruta',(await api('nav_ruta',{servicioId:'sN1',desde,hasta},EC))._s===200);
 T('la sala de control (operador): también',(await api('nav_ruta',{servicioId:'sN1',desde,hasta},O))._s===200);
 T('otro custodio que no va en ese servicio: rechazado',(await api('nav_ruta',{servicioId:'sN1',desde,hasta},E2))._s===403);
 T('un destinatario: rechazado',(await api('nav_ruta',{servicioId:'sN1',desde,hasta},V))._s===403);
 T('servicio que no existe: 404',(await api('nav_ruta',{servicioId:'noexiste',desde,hasta},E1))._s===404);
 T('sin ubicación o con coordenadas imposibles: 400',(await api('nav_ruta',{servicioId:'sN1',hasta},E1))._s===400&&(await api('nav_ruta',{servicioId:'sN1',desde:[95,10],hasta},E1))._s===400&&(await api('nav_ruta',{servicioId:'sN1',desde:['x','y'],hasta},E1))._s===400);
 const nr=await api('nav_ruta',{servicioId:'sN1',desde,hasta:[1.5,-66]},E1);
 T('sin camino por carretera: lo explica ('+nr.mensaje+')',nr._s===502&&/No se encontró un camino/.test(nr.mensaje||''));
 T('sin sesión: rechazado',(await api('nav_ruta',{servicioId:'sN1',desde,hasta}))._s===401);
 php(`q("DELETE FROM ajustes WHERE clave='nav_osrm'");`);
 const pub=php(`require_once 'lib/navegar.php'; echo nav_base();`);T('sin servidor propio usa el OSRM público',pub.trim()==='https://router.project-osrm.org');
 php(`doc_put('servicios/sN1', null, 't');`);
}catch(e){console.log('ERROR '+(e.stack||e));n++}finally{mock.kill();try{fs.rmSync(W,{recursive:true})}catch(e){}console.log(ok+'/'+n)}})();
