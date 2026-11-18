// 1.9.28: un solo registro por persona (id interno). Al habilitar o editar un custodio desde Usuarios, el cambio queda también en su
// ficha de Custodios y llega a todos sus servicios. Uso: S=<carpeta del servidor de pruebas> node pruebas/v1928_usuario_ficha.js
const {execFileSync}=require('child_process');const {entrarCon,S}=require('./_entrar');
const B='http://localhost:8095/api/index.php';let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
async function api(r,b,tok){const res=await fetch(B+'?r='+r,{method:'POST',headers:{'Content-Type':'application/json',Origin:'http://localhost:8095',Authorization:'Bearer '+tok},body:JSON.stringify(b)});const j=await res.json().catch(()=>({}));j._s=res.status;return j}
const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';require_once 'lib/docs.php';"+c]).toString();
const doc=p=>JSON.parse(php("echo json_encode(doc_get('"+p+"'));"));
(async()=>{const A=await entrarCon('admin1'),X='u1928'+(Date.now()%100000);
 try{
  php("db()->beginTransaction();doc_put('escoltas/e"+X+"',['nombre'=>'Pedro Viejo','cedula'=>'99"+X.slice(-5)+"1','tel'=>'3001112233','activo'=>true],'test');doc_put('servicios/s"+X+"',['numero'=>'G"+X+"','estado'=>'ruta','escolta'=>['escId'=>'e"+X+"','nombre'=>'Pedro Viejo','tel'=>'3001112233']],'test');db()->commit();");
  let r=await api('escolta_habilitar',{rol:'escolta',escoltaId:'e'+X,nombre:'Pedro Habilitado',documento:'99'+X.slice(-5)+'1',docTipo:'V',tel:'3005556677',telegram:'@pedro_'+X},A);
  T('habilitar al custodio funciona',r.ok===true);
  let e=doc('escoltas/e'+X),s=doc('servicios/s'+X);
  T('lo escrito al habilitar queda en su ficha de Custodios ('+e.nombre+', '+e.tel+')',e.nombre==='Pedro Habilitado'&&e.tel==='3005556677'&&e.telegram==='@pedro_'+X);
  T('y llega a su servicio',s.escolta.nombre==='Pedro Habilitado'&&s.escolta.tel==='3005556677');
  const inv=php("$h=hash('sha256','esc:'.doc_norm('99"+X.slice(-5)+"1','V'));echo $h;").trim();
  r=await api('usuario_editar',{inv,nombre:'Pedro Editado',documento:'99'+X.slice(-5)+'1',docTipo:'V',tel:'3009998877',correo:'pedro@x.com',telegram:'@pedro_'+X},A);
  T('editar al custodio desde Usuarios funciona',r.ok===true);
  e=doc('escoltas/e'+X);s=doc('servicios/s'+X);
  T('la ficha de Custodios tiene el nombre y teléfono nuevos',e.nombre==='Pedro Editado'&&e.tel==='3009998877');
  T('el servicio también (antes se quedaba con el nombre viejo)',s.escolta.nombre==='Pedro Editado'&&s.escolta.tel==='3009998877');
  // 1.9.28: al eliminar la ficha del custodio en Custodios, su acceso en Usuarios también se elimina
  r=await api('sync',{cursor:0,ops:[{id:'d'+X,k:'delete',path:'escoltas/e'+X}]},A);
  T('eliminar la ficha de Custodios funciona',r.resultados&&r.resultados[0]&&r.resultados[0].ok===true);
  T('y el custodio desaparece de Usuarios (su invitación ya no existe)',doc('invitaciones/'+inv)===null);
 }finally{php("q(\"DELETE FROM docs WHERE path LIKE '%"+X+"%' OR data LIKE '%"+X+"%'\");");}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})().catch(e=>{console.log('ERROR '+(e.stack||e));console.log(`\n${ok}/${n+1}`);process.exit(1)});
