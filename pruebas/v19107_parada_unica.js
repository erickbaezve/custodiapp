// 1.9.107 (pedido del dueño): en una parada, el chofer, el custodio y la sala pueden marcar «Reanudar marcha»; con uno basta.
// Si ya hay uno esperando aprobación, el segundo recibe «espere»; si la sala ya la registró, al aprobar el pendiente no se publica otra vez.
// Uso: S=<carpeta del servidor de pruebas> node pruebas/v19107_parada_unica.js
const {execFileSync}=require('child_process');const {S,rs,entrarCon}=require('./_entrar');rs();
const O='http://localhost:8095',B=O+'/api/index.php';let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const post=async(r,b,tok)=>{const h={'Content-Type':'application/json',Origin:O};if(tok)h.Authorization='Bearer '+tok;const x=await fetch(B+'?r='+r,{method:'POST',headers:h,body:JSON.stringify(b)});const j=await x.json().catch(()=>({}));j._s=x.status;return j};
const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';require_once 'lib/docs.php';"+c]).toString();
const sid='pu'+process.pid,p=process.pid;
const [tC,tE]=JSON.parse(php(`doc_put('servicios/${sid}',['numero'=>'PU-1','cliente'=>'Cliente','origen'=>'A','destino'=>'B','estado'=>'detenido','inicioRuta'=>gmdate('c'),'paradasP'=>[['n'=>'Peaje','nombre'=>'Peaje']],'paradasEst'=>[['llego'=>(time()-600)*1000,'por'=>'Sala']]],'servidor');
 $o=[];foreach(['ch','cu'] as $r){$id='u'.$r.'${p}';q('DELETE FROM usuarios WHERE id=?',[$id]);q('INSERT INTO usuarios (id, rol, cedula, nombre, creado, activo) VALUES (?,?,?,?,?,1)',[$id,'escolta','7'.$r.'${p}',$r==='ch'?'Chofer PU':'Custodio PU',ahora_ms()]);$o[]=crear_sesion(q1('SELECT * FROM usuarios WHERE id=?',[$id]));}echo json_encode($o);`));
const prop=(u,id)=>({id:'op'+Math.random().toString(36).slice(2),k:'set',path:'propuestas/u'+u+p+'/items/'+id,data:{servicioId:sid,rev:'pendiente',t:new Date().toISOString(),ubicacion:'Peaje',novedadTipo:'Reanuda la marcha tras parada',estado:'ruta',porNombre:u==='ch'?'Chofer PU':'Custodio PU',parada:{i:0,a:'salio',n:'Peaje'}}});
const sv=()=>JSON.parse(php(`echo json_encode(doc_get('servicios/${sid}'));`));
(async()=>{
  const r1=await post('sync',{cursor:0,ops:[prop('ch','a1')]},tC);
  T('1) el chofer envía «Reanudar marcha» de la parada',((r1.resultados||[])[0]||{}).ok===true);
  T('2) el servicio queda con la salida esperando aprobación (todas las apps lo muestran)',(sv().paradaPend||{}).por==='Chofer PU');
  const r2=await post('sync',{cursor:0,ops:[prop('cu','b1')]},tE);const e2=(r2.resultados||[])[0]||{};
  T('3) el custodio intenta lo mismo: «espere a que la sala lo apruebe»',e2.ok===false&&/esperando aprobación/.test(e2.error||'')&&/Chofer PU/.test(e2.error||''));
  // la sala lo registra directo (como desde la web o la app de la sala)
  php(`$s=doc_get('servicios/${sid}');$s['paradasEst'][0]['salio']=time()*1000;$s['paradasEst'][0]['porS']='Sala Uno';doc_put('servicios/${sid}',$s,'servidor');`);
  const A=await entrarCon('oper1');
  const ap=await post('propuesta_resolver',{path:'propuestas/uch'+p+'/items/a1',aprobar:true},A);
  T('4) al aprobar el del chofer después de que la sala ya la registró: no se publica otra vez ('+ap._s+')',ap._s>=400&&/ya la había registrado Sala Uno/.test(ap.mensaje||''));
  const g=JSON.parse(php(`echo json_encode(doc_get('propuestas/uch${p}/items/a1'));`));
  T('5) el reporte del chofer queda «no enviado» con el motivo',g.rev==='rechazado'&&/Sala Uno/.test(g.motivo||''));
  T('6) ya no queda nada esperando aprobación en el servicio',!sv().paradaPend);
  const r3=await post('sync',{cursor:0,ops:[prop('cu','c1')]},tE);const e3=(r3.resultados||[])[0]||{};
  T('7) y si alguien la envía otra vez: «ya se registró, no hace falta»',e3.ok===false&&/Ya se registró/.test(e3.error||''));
  console.log('\n'+ok+'/'+n);process.exit(ok===n?0:1)
})().catch(e=>{console.error(e);process.exit(1)});
