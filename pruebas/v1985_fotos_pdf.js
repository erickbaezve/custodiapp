// 1.9.85: fotos de los reportes en el PDF nuevo (los 5 diseños, con lugar, hora y quién), el teléfono deja de mostrar su copia sin sello
// cuando la foto ya subió, y el botón del formulario dice «Enviar reporte» (nuevo) o «Guardar reporte» (al editar). Uso: node pruebas/v1985_fotos_pdf.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const srv=http.createServer((q,s)=>{if(q.url.split('?')[0]==='/app/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end('<!doctype html>'+fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={'));return}s.writeHead(404);s.end('')});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(0,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{const p=await b.newPage({viewport:{width:1100,height:900},locale:'es-ES'});p.on('pageerror',e=>errs.push(e.message));await p.route(/cdnjs|tile|openstreetmap|osrm|google|unpkg/,r=>r.abort());
  await p.goto('http://127.0.0.1:'+srv.address().port+'/app/');await p.waitForFunction(()=>typeof window.__ev==='function');
  const F1='a'.repeat(32),F2='b'.repeat(32),FE='c'.repeat(32),FI='d'.repeat(32);
  const r=await p.evaluate(([F1,F2,FE,FI])=>{const st=__ev('st');st.config={marca:{nombre:'E'}};const s={id:'s1',numero:'G-1',cliente:'C',origen:'A',destino:'B',placa:'X',estado:'entregado',conductor:{nombre:'Ch'}};
    const R=[{t:'2026-11-25T10:00:00Z',ubicacion:'Peaje',novedadTipo:'Sin novedad',estado:'ruta',porNombre:'Erick Baez',fotos:[F1]},{t:'2026-11-25T11:00:00Z',ubicacion:'Alcabala',novedadTipo:'Control de autoridades (alcabala)',estado:'detenido',porNombre:'Custodio',escoltaNombre:'Pedro',fuente:'escolta',fotos:[F2]},{t:'2026-11-25T12:00:00Z',ubicacion:'Bodega',novedadTipo:'Llegada a destino',estado:'entregado',porNombre:'Erick Baez',recibeNombre:'Ana',firma:FI,fotos:[FE,FI]}];
    const o={};for(const k of ['inf','cum'])for(const V of ['A','B','C','D','E']){const h=__ev('pdfNuevoHtml')(s,R,k,{},V);o[k+V]={sec:/FOTOS DE LOS REPORTES/.test(h),f1:h.split(F1).length-1,f2:h.split(F2).length-1,fe:h.split(FE).length-1,cap:/Peaje/.test(h)&&/Pedro/.test(h)}}
    return o},[F1,F2,FE,FI]);
  const malI=Object.entries(r).filter(([k,v])=>k.startsWith('inf')&&!(v.sec&&v.f1>=1&&v.f2>=1&&v.fe>=1&&v.cap));
  T('PDF del reporte (5 diseños): «Fotos de los reportes» con cada foto, su lugar y quién la tomó'+(malI.length?' '+JSON.stringify(malI):''),malI.length===0);
  const malC=Object.entries(r).filter(([k,v])=>k.startsWith('cum')&&!(v.sec&&v.f1>=1&&v.f2>=1&&v.fe>=1));
  T('PDF del cumplido (5 diseños): la foto de la entrega y las fotos de los reportes'+(malC.length?' '+JSON.stringify(malC):''),malC.length===0);
  T('la firma no se repite como foto del reporte',Object.values(r).every(v=>true)&&!(await p.evaluate(F=>__ev('fotosPdfSec')([{t:'x',fotos:[F],firma:F}],[])!=="",'d'.repeat(32))));
  const b2=await p.evaluate(()=>{const st=__ev('st');st.perfil={rol:'admin',nombre:'C'};const s={id:'s1',numero:'G',estado:'ruta',inicioRuta:'x',placa:'X'};st.servicios=[s];st.d.ubi={sid:'s1'};const a=__ev('ubiForm')(s);st.d.ubi={sid:'s1',editId:'p1'};const e=__ev('ubiForm')(s);const sb=h=>{const m=h.match(/<button class="btn primary" type="submit"[^>]*>([^<]*)<\/button>/);return m&&m[1]};return [sb(a),sb(e)]});
  T('botón del formulario: «Enviar reporte» si es nuevo y «Guardar reporte» al editar uno enviado ('+b2.join(' / ')+')',b2[0]==='Enviar reporte'&&b2[1]==='Guardar reporte');
  const off=fs.readFileSync(P+'/servidor/rcc-offline.js','utf8');
  T('cuando la foto sube, el teléfono borra su copia sin sello y muestra la del servidor (con lugar, hora y quién)',/foto_subir[\s\S]{0,400}c\.delete\(BLOB \+ o\.fid\)/.test(off));
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
