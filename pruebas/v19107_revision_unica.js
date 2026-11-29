// 1.9.107: un reporte se revisa una sola vez en cualquier plataforma (web, app, Telegram), y «En el punto de salida» que manda el
// custodio o el chofer queda en el servicio (enSalida) para que todos vean el mismo botón principal.
// Uso: S=<carpeta del servidor de pruebas> node pruebas/v19107_revision_unica.js
const {execFileSync}=require('child_process');const {S,rs,entrarCon}=require('./_entrar');rs();
const O='http://localhost:8095',B=O+'/api/index.php';let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const post=async(r,b,tok)=>{const h={'Content-Type':'application/json',Origin:O};if(tok)h.Authorization='Bearer '+tok;const x=await fetch(B+'?r='+r,{method:'POST',headers:h,body:JSON.stringify(b)});const j=await x.json().catch(()=>({}));j._s=x.status;return j};
const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';require_once 'lib/docs.php';"+c]).toString();
const sid='rv'+process.pid,P='propuestas/uesc'+process.pid+'/items/p1';
const tokE=php(`doc_put('servicios/${sid}',['numero'=>'RV-1','cliente'=>'Cliente','origen'=>'A','destino'=>'B','estado'=>'programado'],'servidor');
 doc_put('${P}',['servicioId'=>'${sid}','rev'=>'pendiente','t'=>gmdate('c'),'ubicacion'=>'Peaje','novedadTipo'=>'Sin novedad','estado'=>'ruta','porNombre'=>'Custodio'],'servidor');
 q("DELETE FROM usuarios WHERE id='uesc${process.pid}'");q('INSERT INTO usuarios (id, rol, cedula, nombre, creado, activo) VALUES (?,?,?,?,?,1)',['uesc${process.pid}','escolta','9${process.pid}','Chofer RV',ahora_ms()]);
 echo crear_sesion(q1("SELECT * FROM usuarios WHERE id='uesc${process.pid}'"));`).trim();
const sync=(tok,ops)=>post('sync',{cursor:0,ops},tok);
const op=(path,data,k='update')=>({id:'op'+Math.random().toString(36).slice(2),k,path,data});
(async()=>{
  const A=await entrarCon('oper1'),C=await entrarCon('admin1');
  const t1=await post('propuesta_tomar',{path:P},A);
  T('1) el operador toma el turno para revisar ('+t1._s+')',t1._s===200&&t1.ok===true);
  const t2=await post('propuesta_tomar',{path:P},C);
  T('2) el coordinador no puede tomarlo a la vez ('+t2._s+')',t2._s===409&&/revisando/.test(t2.mensaje||''));
  const s1=await sync(C,[op(P,{rev:'aprobado',revisadoNombre:'Coord'})]);const r1=(s1.resultados||[])[0]||{};
  T('3) ni aprobarlo por la sincronización (otra plataforma) mientras el otro lo revisa',r1.ok===false&&/revisando/.test(r1.error||''));
  const s2=await sync(A,[op(P,{rev:'rechazado',motivo:'Prueba',revisadoNombre:'Oper'})]);const r2=(s2.resultados||[])[0]||{};
  T('4) quien tiene el turno lo resuelve',r2.ok===true);
  const s3=await sync(C,[op(P,{rev:'aprobado',revisadoNombre:'Coord'})]);const r3=(s3.resultados||[])[0]||{};
  T('5) ya revisado: no se puede aprobar después desde otra plataforma',r3.ok===false&&/ya fue revisado/.test(r3.error||''));
  const t3=await post('propuesta_tomar',{path:P},C);
  T('6) ni tomar el turno ('+t3._s+')',t3._s===409&&/ya fue revisado por Oper/.test(t3.mensaje||''));
  const pr=await post('propuesta_resolver',{path:P,aprobar:true},C);
  T('7) ni aprobarlo desde la app ('+pr._s+')',pr._s>=400&&/revisado/.test(pr.mensaje||''));
  const g=JSON.parse(php(`echo json_encode(doc_get('${P}'));`));
  T('8) queda como lo resolvió el primero',g.rev==='rechazado'&&g.revisadoNombre==='Oper');
  // «En el punto de salida» compartido
  const pE='propuestas/uesc'+process.pid+'/items/p2';
  const s4=await sync(tokE,[op(pE,{servicioId:sid,rev:'pendiente',t:new Date().toISOString(),novedadTipo:'En el punto de salida, esperando la carga',porNombre:'Chofer RV',estado:'cargue',ubicacion:'Bodega'},'set')]);
  const sv=JSON.parse(php(`echo json_encode(doc_get('servicios/${sid}'));`));
  T('9) «En el punto de salida» queda en el servicio para todos (enSalida)',((s4.resultados||[])[0]||{}).ok===true&&sv.enSalida&&sv.enSalida.por==='Chofer RV');
  console.log('\n'+ok+'/'+n);process.exit(ok===n?0:1)
})().catch(e=>{console.error(e);process.exit(1)});
