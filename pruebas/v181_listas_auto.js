// 1.8.1: listas automáticas de Difusión (destinatarios, custodios, choferes y clientes salen de los registros del sistema).
const {execFileSync}=require('child_process');const S=process.env.S;const {entrarCon}=require(process.env.P+'/pruebas/_entrar.js');
const B='http://localhost:8095/api/index.php';const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';require_once 'lib/docs.php';"+c]).toString();
async function api(r,b,t){const h={'Content-Type':'application/json',Origin:'http://localhost:8095'};if(t)h.Authorization='Bearer '+t;const res=await fetch(B+'?r='+r,{method:b?'POST':'GET',headers:h,body:b?JSON.stringify(b):undefined});const j=await res.json().catch(()=>({}));j._s=res.status;return j}
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
(async()=>{
 php(`doc_put('escoltas/la1',['nombre'=>'Pedro Custodio','cedula'=>'111','correo'=>'pedro@demo.test','telegram'=>'@pedroc','activo'=>true],'t');doc_put('escoltas/la2',['nombre'=>'Inactivo','correo'=>'inactivo@demo.test','activo'=>false],'t');doc_put('escoltas/la3',['nombre'=>'Sin datos','correo'=>''],'t');
  doc_put('conductores/lc1',['nombre'=>'Juan Chofer','correo'=>'juan@demo.test','activo'=>true],'t');
  $g=doc_get('config/general')?:[];$g['destinatarios'][]=['nombre'=>'Sala Norte','correo'=>'norte@demo.test'];doc_put('config/general',$g,'t');
  $c=doc_get('catalogo/general')?:[];$c['clientes'][]=['nombre'=>'Acme SA','contacto'=>'Laura Acme','correo'=>'laura@acme.test'];doc_put('catalogo/general',$c,'t');
  doc_put('directorio/clientes',['mapa'=>['acme sa'=>[['correo'=>'compras@acme.test','nombre'=>'Compras Acme']]]],'t');`);
 const adm=await entrarCon('admin1');
 let x=await api('difusion_datos',null,adm);const L=k=>(x.listas||[]).find(l=>l.auto===k)||{};
 T('existen las 4 listas automáticas y van primero',['destinatarios','custodios','choferes','clientes'].every(k=>L(k).id)&&(x.listas||[]).slice(0,4).every(l=>l.auto));
 let K=(await api('difusion_contactos&lista='+L('custodios').id,null,adm)).contactos||[];
 T('custodios: solo los activos con correo o Telegram ('+K.length+')',K.some(k=>k.correo==='pedro@demo.test'&&k.telegram==='@pedroc')&&!K.some(k=>k.correo==='inactivo@demo.test'));
 K=(await api('difusion_contactos&lista='+L('choferes').id,null,adm)).contactos||[];T('choferes desde su registro',K.some(k=>k.correo==='juan@demo.test'));
 K=(await api('difusion_contactos&lista='+L('destinatarios').id,null,adm)).contactos||[];T('destinatarios de reportes',K.some(k=>k.correo==='norte@demo.test'));
 K=(await api('difusion_contactos&lista='+L('clientes').id,null,adm)).contactos||[];T('clientes: correo de la ficha y contactos guardados',K.some(k=>k.correo==='laura@acme.test')&&K.some(k=>k.correo==='compras@acme.test'));
 x=await api('difusion_lista_borrar',{id:L('custodios').id},adm);T('una lista automática no se puede borrar',x._s===400);
 x=await api('difusion_contactos_agregar',{lista:L('custodios').id,texto:'X, x@demo.test'},adm);T('ni se le pegan contactos a mano',x._s===400);
 const pid=K.find(k=>k.correo==='laura@acme.test').id;x=await api('difusion_contacto_borrar',{id:pid},adm);T('ni se quitan personas a mano',x._s===400);
 // baja de Pedro y luego se borra del sistema: sigue de baja; un nuevo custodio aparece solo
 php(`q("UPDATE dif_contactos SET baja=1 WHERE correo='pedro@demo.test'");doc_put('escoltas/la4',['nombre'=>'Nuevo Custodio','correo'=>'nuevo@demo.test'],'t');q("UPDATE docs SET eliminado=1 WHERE path='conductores/lc1'");`);
 x=await api('difusion_datos',null,adm);K=(await api('difusion_contactos&lista='+L('custodios').id,null,adm)).contactos||[];
 T('el custodio nuevo aparece solo',K.some(k=>k.correo==='nuevo@demo.test'));
 T('quien se dio de baja sigue de baja',K.some(k=>k.correo==='pedro@demo.test'&&k.baja===1));
 K=(await api('difusion_contactos&lista='+L('choferes').id,null,adm)).contactos||[];T('el chofer borrado del sistema sale de la lista',!K.some(k=>k.correo==='juan@demo.test'));
 // 1.8.2: lista propia armada eligiendo contactos de la base de datos
 x=await api('difusion_base',null,adm);const BD=x.contactos||[];T('la base de datos trae custodios, clientes y destinatarios con su tipo',BD.some(c=>c.tipo==='custodios'&&c.correo==='nuevo@demo.test')&&BD.some(c=>c.tipo==='clientes'&&c.correo==='laura@acme.test')&&BD.some(c=>c.tipo==='destinatarios'&&c.correo==='norte@demo.test'));
 x=await api('difusion_base',null,await entrarCon('oper1'));T('un operador no ve la base de datos (403)',x._s===403);
 const nl=(await api('difusion_lista_guardar',{nombre:'Elegidos'},adm)).id;
 x=await api('difusion_contactos_agregar',{lista:nl,seleccion:[{nombre:'Nuevo Custodio',correo:'nuevo@demo.test',telegram:''},{nombre:'Laura Acme',correo:'laura@acme.test',telegram:''},{nombre:'Laura otra vez',correo:'laura@acme.test',telegram:''}]},adm);
 K=(await api('difusion_contactos&lista='+nl,null,adm)).contactos||[];T('agrega solo los elegidos y sin repetir ('+x.agregados+')',x.agregados===2&&K.length===2&&K.some(k=>k.correo==='nuevo@demo.test'));
 x=await api('difusion_contacto_borrar',{id:K[0].id},adm);T('en una lista propia sí se puede quitar a alguien',x._s===200);
 console.log(ok+'/'+n);process.exit(ok===n?0:1);
})().catch(e=>{console.log('ERROR',e);process.exit(1)});
