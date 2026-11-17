// 1.9.18: cada custodio, chofer y camión tiene su id. Al cambiar su ficha (nombre, documento, teléfono, placa…) el cambio llega a
// todos los servicios que lo llevan (también a los entregados) y al nombre de su GPS; lo corregido a mano en un servicio no se pisa.
// Uso: S=<carpeta del servidor de pruebas> node pruebas/v1918_fichas.js (servidor en http://localhost:8095)
const {execFileSync}=require('child_process');const {entrarCon,S}=require('./_entrar');
const B='http://localhost:8095/api/index.php';let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
async function api(r,b,tok){const res=await fetch(B+'?r='+r,{method:'POST',headers:{'Content-Type':'application/json',Origin:'http://localhost:8095',Authorization:'Bearer '+tok},body:JSON.stringify(b)});return res.json()}
const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';require_once 'lib/docs.php';require_once 'lib/gps.php';"+c]).toString();
const doc=p=>JSON.parse(php("echo json_encode(doc_get('"+p+"'));"));
let k=0;const op=(t,path,data)=>({id:'f1918_'+Date.now()+'_'+(k++),k:t,path,data});
(async()=>{const A=await entrarCon('admin1');const X='p1918'+(Date.now()%100000);
 const sync=ops=>api('sync',{cursor:1e12,ops},A);
 let r=await sync([op('set','escoltas/e'+X,{nombre:'Pedro Viejo',cedula:'111',tel:'3001112233',vehiculo:'MOT11A',activo:true}),
   op('set','conductores/c'+X,{nombre:'Juan Viejo',cedula:'222',tel:'3004445566',activo:true}),
   op('set','camiones/k'+X,{placa:'ABC123',marca:'Kenworth',modelo:'T800',activo:true}),
   op('set','servicios/s1'+X,{numero:'G1'+X,estado:'ruta',placa:'ABC123',marca:'Kenworth T800',camId:'k'+X,escolta:{escId:'e'+X,nombre:'Pedro Viejo',cedula:'111',tel:'3001112233',vehiculo:'MOT11A'},conductor:{conId:'c'+X,nombre:'Juan Viejo',cedula:'222',tel:'3004445566'}}),
   op('set','servicios/s2'+X,{numero:'G2'+X,estado:'entregado',placa:'ABC123',marca:'Kenworth T800',escolta:{escId:'e'+X,nombre:'Pedro Viejo',cedula:'111',tel:'3009999999'},escolta2:{},conductor:{conId:'c'+X,nombre:'Juan Viejo',cedula:'222'}}),
   op('set','servicios/s3'+X,{numero:'G3'+X,estado:'ruta',placa:'ZZZ999',escolta:{escId:'otro',nombre:'Otro'},conductor:{conId:'otro2',nombre:'Otro chofer'}})]);
 T('se crean fichas y servicios de prueba',r.resultados&&r.resultados.every(x=>x.ok));
 php("gps_app_equipo('e"+X+"',false,'Pedro Viejo',hash('sha256','x'));");
 r=await sync([op('update','escoltas/e'+X,{nombre:'Pedro Nuevo',tel:'3001112299'}),op('update','conductores/c'+X,{nombre:'Juan Nuevo'}),op('update','camiones/k'+X,{placa:'XYZ789',modelo:'T880'})]);
 T('se guardan los cambios de las fichas',r.resultados.every(x=>x.ok));
 const s1=doc('servicios/s1'+X),s2=doc('servicios/s2'+X),s3=doc('servicios/s3'+X);
 T('servicio en ruta: nombre y teléfono nuevos del custodio ('+s1.escolta.nombre+')',s1.escolta.nombre==='Pedro Nuevo'&&s1.escolta.tel==='3001112299');
 T('servicio en ruta: nombre nuevo del chofer ('+s1.conductor.nombre+')',s1.conductor.nombre==='Juan Nuevo');
 T('servicio en ruta: placa y marca nuevas del camión ('+s1.placa+' · '+s1.marca+')',s1.placa==='XYZ789'&&s1.marca==='Kenworth T880');
 T('servicio entregado: también cambia el custodio y el chofer',s2.escolta.nombre==='Pedro Nuevo'&&s2.conductor.nombre==='Juan Nuevo');
 T('servicio entregado sin id de camión: se reconoce por la placa anterior',s2.placa==='XYZ789'&&s2.camId==='k'+X);
 T('el teléfono nuevo se copia también donde estaba distinto (es el dato de la ficha)',s2.escolta.tel==='3001112299');
 T('los servicios de otras personas no se tocan',s3.escolta.nombre==='Otro'&&s3.conductor.nombre==='Otro chofer'&&s3.placa==='ZZZ999');
 T('el GPS del custodio muestra el nombre nuevo',php("echo q1('SELECT asig_nombre FROM gps_dispositivos WHERE asig_id=?',['e"+X+"'])['asig_nombre'];")==='Pedro Nuevo');
 // un campo que no cambió en la ficha no pisa lo corregido a mano en el servicio
 await sync([op('update','servicios/s1'+X,{'escolta.vehiculo':'MANUAL1'})]);await sync([op('update','escoltas/e'+X,{nombre:'Pedro Final'})]);
 const s1b=doc('servicios/s1'+X);T('lo corregido a mano en el servicio (vehículo) se conserva',s1b.escolta.vehiculo==='MANUAL1'&&s1b.escolta.nombre==='Pedro Final');
 php("q(\"DELETE FROM docs WHERE path LIKE '%"+X+"%'\");q('DELETE FROM gps_dispositivos WHERE asig_id=?',['e"+X+"']);");
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})().catch(e=>{console.log('ERROR '+(e.stack||e));console.log(`\n${ok}/${n+1}`);process.exit(1)});
