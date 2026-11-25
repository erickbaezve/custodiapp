// 1.9.84: un solo botón «🅿 Paradas» (panel del custodio/chofer y detalle de la sala). El formulario lista todas las paradas con lo
// que falta (llegada o salida), las completas se ven pero no se eligen, y hay «otra parada (no programada)». Al elegir, el tipo de evento,
// el estado y la ubicación se llenan solos. Uso: P=<proyecto> node pruebas/v1984_paradas_boton.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const srv=http.createServer((q,s)=>{if(q.url.split('?')[0]==='/app/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end('<!doctype html>'+fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={'));return}s.writeHead(404);s.end('')});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(0,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{const p=await b.newPage({viewport:{width:390,height:900},locale:'es-ES'});p.on('pageerror',e=>errs.push(e.message));await p.route(/cdnjs|tile|openstreetmap|osrm|google|unpkg/,r=>r.abort());
  await p.goto('http://127.0.0.1:'+srv.address().port+'/app/');await p.waitForFunction(()=>typeof window.__ev==='function');
  const r=await p.evaluate(()=>{const st=__ev('st'),ab=__ev('abrirParadas'),op=__ev('paradaOpciones'),el=__ev('paradaElegir'),sel=__ev('paradaSelHtml'),rp=__ev('repExtras');
    const s={id:'s1',numero:'G-1',estado:'ruta',inicioRuta:'2026-11-25T10:00:00Z',paradasP:[{n:'Templo Historico',min:'2'},{n:'La Parada',min:'10'},{n:'Peaje'}],paradasEst:[{llego:Date.parse('2026-11-25T10:20:00Z'),salio:Date.parse('2026-11-25T10:30:00Z')},{llego:Date.parse('2026-11-25T11:00:00Z')}]};
    st.servicios=[s];const O=op(s).map(x=>x.t+(x.dis?' [no]':''));const u=ab(s);const h=sel(s,u);
    const u2=el(Object.assign({},u),'llego|2');const x2=rp(Object.assign({},u2));const u3=el(Object.assign({},u2,{ubicacion:'Km 40'}),'llego|-1');const x3=rp(u3);
    const s2={id:'s2',inicioRuta:'x',estado:'ruta',paradasP:[]};st.servicios.push(s2);const u4=ab(s2);
    return{O,u,h,u2:{t:u2.novedadTipo,ub:u2.ubicacion,e:u2.estado},x2:x2.parada,x3:x3.parada,u4:u4.paradaSel,tp:[__ev('tieneParadas')(s),__ev('tieneParadas')({inicioRuta:null}),__ev('tieneParadas')({inicioRuta:'x',estado:'entregado'})]}});
  T('lista: la completa se ve pero no se elige, la que llegó ofrece «Salida», la pendiente «Llegada» y hay «otra parada» ('+r.O.join(' | ')+')',/^✓ Parada 1 · Templo Historico \(completa\) \[no\]$/.test(r.O[0])&&/^▶ Salida · Parada 2 · La Parada \(llegó /.test(r.O[1])&&r.O[2]==='🅿 Llegada · Parada 3 · Peaje'&&r.O[3]==='🅿 Llegada a otra parada (no programada)');
  T('al abrir sugiere lo siguiente que falta (salir de la parada 2) y llena tipo, estado y ubicación',r.u.paradaSel==='salio|1'&&r.u.novedadTipo==='Reanuda la marcha tras parada'&&r.u.ubicacion==='La Parada'&&r.u.estado==='ruta');
  T('el formulario muestra «¿Qué parada marca?» con la opción elegida',/¿Qué parada marca\?/.test(r.h)&&/value="salio\|1" selected/.test(r.h)&&/disabled/.test(r.h));
  T('elegir «Llegada · Parada 3» cambia a parada autorizada, detenido y ubicación «Peaje»; el reporte lleva la parada',r.u2.t==='Parada autorizada (programada)'&&r.u2.ub==='Peaje'&&r.u2.e==='detenido'&&r.x2&&r.x2.i===2&&r.x2.a==='llego');
  T('«otra parada» usa la ubicación escrita',r.x3&&r.x3.i===-1&&r.x3.n==='Km 40');
  T('sin paradas programadas el botón abre directo «otra parada»',r.u4==='llego|-1');
  T('el botón sale con la ruta iniciada y no entregada',JSON.stringify(r.tp)==='[true,false,false]');
  // en pantalla: cambiar el selector actualiza el formulario
  const r2=await p.evaluate(()=>new Promise(res=>{const st=__ev('st');st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u1';st.srvOk=true;st.perfil={rol:'admin',nombre:'Coord'};st.isOwner=true;st.canEdit=true;st.config={marca:{nombre:'E'}};
    st.db={doc:()=>({set:()=>Promise.resolve(),update:()=>Promise.resolve(),get:()=>Promise.resolve({exists:false,data:()=>({})}),onSnapshot:()=>()=>{}}),collection:()=>{const q={where:()=>q,orderBy:()=>q,limit:()=>q,doc:()=>({set:()=>Promise.resolve()}),get:()=>Promise.resolve({docs:[]}),onSnapshot:()=>()=>{}};return q}};
    st.selId='s1';st.d.ubi=__ev('abrirParadas')(st.servicios[0]);st.showUbi=true;st.view='servicios';__ev('render')(true);
    setTimeout(()=>{const se=document.getElementById('u_parm');if(!se)return res({sin:true});se.value='llego|2';se.dispatchEvent(new Event('change',{bubbles:true}));setTimeout(()=>{const u=st.d.ubi;res({t:u.novedadTipo,ub:u.ubicacion,sel:(document.getElementById('u_parm')||{}).value})},80)},80)}));
  T('en pantalla: el selector «¿Qué parada marca?» aparece y al cambiarlo se actualiza el formulario ('+JSON.stringify(r2)+')',r2.t==='Parada autorizada (programada)'&&r2.ub==='Peaje'&&r2.sel==='llego|2');
  const h=fs.readFileSync(P+'/app/rastreo.html','utf8');
  T('un solo botón de paradas en el panel del custodio y en el detalle (1.9.85: dice «Registrar parada» o «Reanudar marcha»)',(h.match(/\+paradaBtnTxt\((s|x)\)\+/g)||[]).length===2&&!/Llegamos a la parada "/.test(h)&&!/"🅿 Llegó a la parada "/.test(h));
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
