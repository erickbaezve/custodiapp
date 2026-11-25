// 1.9.83: marcar las paradas a mano (custodio, chofer, operador o coordinador), aunque la parada no tenga coordenadas;
// precintos del panel de custodios iguales a los de En Ruta; el reporte que usa una foto que aún no subió espera en la cola.
// Uso: P=<proyecto> node pruebas/v1983_paradas.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const srv=http.createServer((q,s)=>{if(q.url.split('?')[0]==='/app/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end('<!doctype html>'+fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={'));return}s.writeHead(404);s.end('')});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(0,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{
  const p=await b.newPage({viewport:{width:1280,height:900},locale:'es-ES'});p.on('pageerror',e=>errs.push(e.message));await p.route(/cdnjs|tile|openstreetmap|osrm|google|unpkg/,r=>r.abort());
  await p.goto('http://127.0.0.1:'+srv.address().port+'/app/');await p.waitForFunction(()=>typeof window.__ev==='function');
  const r=await p.evaluate(()=>{const X=__ev('extraServicio'),sel=__ev('paradaSelHtml'),sug=__ev('paradaSugerida'),acc=__ev('paradaAccion');
    const s={id:'s1',estado:'ruta',paradasP:[{n:'Templo Historico',min:'2'},{n:'La Parada',min:'10'}],paradasEst:[]};
    const t1='2026-11-25T10:00:00.000Z',t2='2026-11-25T10:07:00.000Z';
    const a=X(s,{t:t1,estado:'detenido',novedadTipo:'Parada autorizada (programada)',coords:'7.8,-72.4',escoltaNombre:'Pedro',parada:{i:0,a:'llego',n:'Templo Historico'}});
    const s2=Object.assign({},s,a,{estado:'detenido'});
    const b2=X(s2,{t:t2,estado:'ruta',novedadTipo:'Reanuda la marcha tras parada',porNombre:'Ana',parada:{i:0,a:'salio',n:'Templo Historico'}});
    const s3=Object.assign({},s2,b2);
    const c=X(s3,{t:t2,estado:'detenido',novedadTipo:'Parada para comer',porNombre:'Ana',parada:{i:-1,a:'llego',n:'Restaurante El Paso'}});
    return{a:a.paradasEst&&a.paradasEst[0],coords:a.paradasP&&a.paradasP[0].coords,b:b2.paradasEst&&b2.paradasEst[0],
      c:c.paradasP&&c.paradasP.map(x=>x.n||x.nombre),cx:c.paradasP&&c.paradasP[2]&&c.paradasP[2].extra,
      sug1:sug(s,'llego'),sug2:sug(s3,'llego'),acc:[acc('Parada para descanso'),acc('Reanuda la marcha tras parada'),acc('Sin novedad')],
      html:sel(s3,{novedadTipo:'Parada para descanso'}),nada:sel(s3,{novedadTipo:'Sin novedad'})}});
  T('el custodio marca «llegó» a una parada sin coordenadas: queda con la hora, quién y «manual» ('+JSON.stringify(r.a)+')',r.a&&r.a.llego===Date.parse('2026-11-25T10:00:00.000Z')&&r.a.por==='Pedro'&&r.a.manual===true);
  T('la parada aprende las coordenadas del reporte (el GPS la reconoce la próxima vez)',r.coords==='7.8,-72.4');
  T('«salió» de la misma parada con hora y quién; el tiempo queda calculado',r.b&&r.b.salio===Date.parse('2026-11-25T10:07:00.000Z')&&r.b.llego===r.a.llego&&r.b.porS==='Ana');
  T('una parada no programada se agrega a la ruta como extra',JSON.stringify(r.c)==='["Templo Historico","La Parada","Restaurante El Paso"]'&&r.cx===true);
  T('sugiere la primera parada pendiente (1.ª y luego 2.ª)',r.sug1===0&&r.sug2===1);
  T('los tipos de parada abren «llegó» o «salió»; los demás no',JSON.stringify(r.acc)==='["llego","salio",""]');
  T('el formulario pregunta a qué parada llegaron y marca la que ya salió',/¿A qué parada llegaron\?/.test(r.html)&&/Templo Historico \(ya salió\)/.test(r.html)&&/value="1" selected/.test(r.html)&&/Otra parada/.test(r.html)&&r.nada==='');
  // quién reportó y la sala a cargo en los PDF (reporte y cumplido, los 6 diseños)
  const pd=await p.evaluate(()=>{const st=__ev('st');st.config={marca:{nombre:'Empresa'}};const s={id:'s1',numero:'P-83',cliente:'C',origen:'A',destino:'B',placa:'X',estado:'entregado',conductor:{nombre:'Chofer'}};
    const R=[{t:'2026-11-25T08:00:00Z',ubicacion:'A',novedadTipo:'Inicio de ruta',estado:'ruta',porNombre:'Luisa Operadora'},{t:'2026-11-25T09:00:00Z',ubicacion:'Peaje',novedadTipo:'Sin novedad',estado:'ruta',porNombre:'Custodio',escoltaNombre:'Pedro Pérez',fuente:'escolta',aprobadoNombre:'Marta Ruiz (Coordinador)'},{t:'2026-11-25T10:00:00Z',ubicacion:'B',novedadTipo:'Llegada a destino',estado:'entregado',porNombre:'Luisa Operadora',recibeNombre:'Ana'}];
    const o={};for(const k of ['inf','cum'])for(const V of ['clasico','A','B','C','D','E']){let h;try{h=V==='clasico'?(k==='cum'?__ev('cumplidoHtml')(s,R):__ev('informeHtml')(s,R)):__ev('pdfNuevoHtml')(s,R,k,{},V)}catch(e){h='ERR '+e.message}
      o[k+V]=[/SALA DE CONTROL A CARGO/.test(h),/Luisa Operadora/.test(h),/Marta Ruiz/.test(h)].join('')}
    return o});
  const malos=Object.entries(pd).filter(([k,v])=>v!=='truetruetrue');
  T('PDF del reporte y del cumplido (6 diseños): «Sala de control a cargo» con los operadores y coordinadores'+(malos.length?' '+JSON.stringify(malos):''),malos.length===0);
  const h=fs.readFileSync(P+'/app/rastreo.html','utf8');
  T('botones para el custodio/chofer y para la sala de control',h.includes('data-epar')&&h.includes('data-spar')&&h.includes('Llegamos a la parada')&&h.includes('Llegó a la parada'));
  T('al aprobar el reporte del custodio se copia la parada',/"firma","parada"\]/.test(h));
  // precintos: panel de custodios igual a En Ruta
  const css=[...h.matchAll(/<style[^>]*>([\s\S]*?)<\/style>/g)].map(m=>m[1]).join('\n');const sl='<span class="seal big"><small>Precinto 1</small>20474899</span><span class="seal big"><small>Precinto 2</small>20144776</span>';
  const q=await b.newPage({viewport:{width:900,height:500}});await q.setContent('<style>'+css+'</style><div class="card ecard"><div class="card-b"><div class="eguia"><span class="eprec" id="a">'+sl+'</span></div></div></div><div class="dh2"><span class="dprec" id="b">'+sl+'</span></div>');
  const g=await q.evaluate(()=>['a','b'].map(id=>{const e=document.querySelectorAll('#'+id+' .seal');const r0=e[0].getBoundingClientRect(),r1=e[1].getBoundingClientRect(),sm=e[0].querySelector('small').getBoundingClientRect();return{abajo:r1.top>=r0.bottom-1,izq:sm.right<=r0.left+r0.width/2,alto:Math.round(r0.height)}}));
  T('precintos del panel de custodios uno debajo del otro con la etiqueta a la izquierda, como En Ruta ('+JSON.stringify(g)+')',g[0].abajo&&g[1].abajo&&g[0].izq&&g[1].izq&&Math.abs(g[0].alto-g[1].alto)<=6);
  await q.close();
  const off=fs.readFileSync(P+'/servidor/rcc-offline.js','utf8');
  T('cola sin conexión: el reporte que usa una foto que no alcanzó a subir espera (no llega a la sala sin su foto)',off.includes('pend[o.fid] = 1')&&off.includes('esp[o.path] = 1'));
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
