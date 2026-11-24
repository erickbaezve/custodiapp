// 1.9.54: cambio de operador. La sala asume el monitoreo de uno o varios servicios: queda «Monitorea: …» en el servicio,
// un reporte de la sala «Cambio de operador de monitoreo» (llega al cliente como cualquier reporte) y aviso por WhatsApp al custodio/chofer.
// Uso: S=<carpeta del servidor de pruebas> P=<proyecto> node pruebas/v1954_operador.js
const fs=require('fs'),{execFileSync}=require('child_process');const S=process.env.S;const {rs,entrarCon}=require(process.env.P+'/pruebas/_entrar.js');
const B='http://localhost:8095/api/index.php',H={'Content-Type':'application/json',Origin:'http://localhost:8095'};
const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';"+c]).toString();
async function api(r,b,t){const h=Object.assign({},H);if(t)h.Authorization='Bearer '+t;const res=await fetch(B+'?r='+r,{method:b?'POST':'GET',headers:h,body:b?JSON.stringify(b):undefined});const j=await res.json().catch(()=>({}));j._s=res.status;return j}
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK    ':'FALLA ')+m)};
(async()=>{try{
 php(`doc_put('escoltas/opE', ['nombre' => 'Custodio Op', 'tel' => '04141239876', 'activo' => true], 't'); doc_put('conductores/opC', ['nombre' => 'Chofer Op', 'tel' => '04241239877', 'activo' => true], 't');
   doc_put('servicios/opS1', ['numero' => 'OP-1', 'cliente' => 'Acme', 'origen' => 'Caracas', 'destino' => 'Valencia', 'estado' => 'ruta', 'inicioRuta' => gmdate('c'), 'ubicacion' => 'Peaje Tazón', 'coords' => '10.4,-66.9', 'escolta' => ['escId' => 'opE', 'nombre' => 'Custodio Op'], 'conductor' => ['conId' => 'opC', 'nombre' => 'Chofer Op']], 't');
   doc_put('servicios/opS2', ['numero' => 'OP-2', 'cliente' => 'Acme', 'origen' => 'Caracas', 'destino' => 'Maracay', 'estado' => 'entregado', 'inicioRuta' => gmdate('c')], 't');
   q("DELETE FROM mensajes_cola WHERE clave LIKE 'opc:%'");`);
 rs();const O=await entrarCon('oper1'),V=await entrarCon('vis1');T('entran operador y destinatario',!!(O&&V));
 T('un destinatario no puede cambiar el operador',(await api('cambio_operador',{sids:['opS1']},V))._s===403);
 T('sin servicios: 400',(await api('cambio_operador',{sids:[]},O))._s===400);
 const r=await api('cambio_operador',{sids:['opS1','opS2','noexiste']},O);
 T('el operador asume el servicio en curso (no el entregado ni el que no existe) ('+r.servicios+')',r._s===200&&r.servicios===1);
 const d=JSON.parse(php(`$s = doc_get('servicios/opS1'); $R = q("SELECT data FROM docs WHERE coll='servicios/opS1/reportes' AND eliminado=0")->fetchAll(); $c = q("SELECT para, texto FROM mensajes_cola WHERE clave LIKE 'opc:opS1:%'")->fetchAll(); echo json_encode(['op' => $s['operador'] ?? null, 'ub' => $s['ubicacion'] ?? '', 'est' => $s['estado'] ?? '', 'reps' => array_map(fn($x) => json_decode($x['data'], true), $R), 'cola' => $c]);`));
 T('el servicio queda con «Monitorea: Oper Uno»',d.op&&d.op.nombre==='Oper Uno'&&!!d.op.uid);
 const rp=(d.reps||[]).find(x=>x.novedadTipo==='Cambio de operador de monitoreo');
 T('queda un reporte de la sala para el cliente: «Desde ahora este servicio lo monitorea Oper Uno…»',!!rp&&/lo monitorea Oper Uno/.test(rp.novedad||''));
 T('el reporte no cambia la ubicación ni el estado del servicio',d.ub==='Peaje Tazón'&&d.est==='ruta');
 T('aviso por WhatsApp al custodio y al chofer ('+(d.cola||[]).length+')',(d.cola||[]).length===2&&d.cola.every(x=>/OP-1/.test(x.texto)&&/Oper Uno/.test(x.texto)));
 const r2=await api('cambio_operador',{sids:['opS1']},O);T('si ya lo monitorea, no repite avisos',r2.servicios===0);
 php(`foreach (['servicios/opS1', 'servicios/opS2', 'escoltas/opE', 'conductores/opC'] as $p) doc_put($p, null, 't'); q("DELETE FROM mensajes_cola WHERE clave LIKE 'opc:%'");`);
}catch(e){console.log('ERROR '+(e.stack||e));n++}finally{console.log(ok+'/'+n)}})();
