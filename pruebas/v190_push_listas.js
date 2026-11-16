// 1.9.0: listas propias de notificaciones push (coordinador y operador) y envío a una lista o a una sola persona.
const {execFileSync}=require('child_process');const S=process.env.S;const {entrarCon}=require(process.env.P+'/pruebas/_entrar.js');
const B='http://localhost:8095/api/index.php';const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';require_once 'lib/docs.php';require_once 'lib/push.php';"+c]).toString();
async function api(r,b,t){const h={'Content-Type':'application/json',Origin:'http://localhost:8095'};if(t)h.Authorization='Bearer '+t;const res=await fetch(B+'?r='+r,{method:b?'POST':'GET',headers:h,body:b?JSON.stringify(b):undefined});const j=await res.json().catch(()=>({}));j._s=res.status;return j}
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
(async()=>{
 const tc=php(`push_esquema();foreach([['pl_c','Carla Lista',false],['pl_h','Hugo Lista',true],['pl_x','Otro Custodio',false]] as $x){q('DELETE FROM usuarios WHERE id=?',[$x[0]]);q('INSERT INTO usuarios (id, rol, cedula, nombre, creado, activo) VALUES (?,?,?,?,?,1)',[$x[0],'escolta',$x[0],$x[1],ahora_ms()]);doc_put('perfiles/'.$x[0],['rol'=>'escolta','nombre'=>$x[1],'chofer'=>$x[2]],'t');}echo crear_sesion(q1("SELECT * FROM usuarios WHERE id='pl_c'"));`);
 const adm=await entrarCon('admin1'),op=await entrarCon('oper1');const idAdm=php(`echo q1("SELECT id FROM usuarios WHERE usuario='admin1'")['id'];`);
 let x=await api('push_lista_guardar',{nombre:'Zona norte',ids:['pl_c','pl_h',idAdm,'no_existe']},op);T('el operador crea una lista (solo quedan custodios y choferes: '+x.n+')',x._s===200&&x.n===2);const L=x.id;
 x=await api('push_panel',null,adm);const l=(x.listas||[]).find(z=>z.id===L);T('la lista aparece en el panel con sus 2 personas',l&&l.nombre==='Zona norte'&&l.ids.length===2&&!l.ids.includes(idAdm));
 x=await api('push_enviar',{grupo:'lista',lista:L,titulo:'Reunión'},adm);T('enviar a la lista llega a sus 2 personas',x._s===200&&x.personas===2);
 x=await api('push_enviar',{grupo:'personas',ids:['pl_x'],titulo:'Solo a usted'},op);T('enviar a una sola persona',x._s===200&&x.personas===1);
 x=await api('push_lista_guardar',{id:L,nombre:'Zona norte (editada)',ids:['pl_c']},adm);x=await api('push_panel',null,adm);T('editar la lista cambia nombre y personas',(x.listas||[]).some(z=>z.id===L&&z.nombre==='Zona norte (editada)'&&z.ids.length===1));
 x=await api('push_lista_guardar',{nombre:'X',ids:['pl_c']},tc);T('un custodio no puede crear listas (403)',x._s===403);
 x=await api('push_lista_guardar',{nombre:'',ids:['pl_c']},adm);const x2=await api('push_lista_guardar',{nombre:'Vacía',ids:[idAdm]},adm);T('sin nombre o sin custodios/choferes válidos se rechaza',x._s===400&&x2._s===400);
 x=await api('push_lista_borrar',{id:L},adm);x=await api('push_enviar',{grupo:'lista',lista:L,titulo:'x'},adm);T('una lista borrada ya no se puede usar',x._s===400);
 console.log(ok+'/'+n);process.exit(ok===n?0:1);
})().catch(e=>{console.log('ERROR',e);process.exit(1)});
