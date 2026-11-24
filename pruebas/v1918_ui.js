// 1.9.18: «Guardar todo» en los formularios por módulos; buscador al habilitar custodio o chofer; GPS de cualquiera del servicio
// (custodio, custodio 2, chofer) al hacer y revisar reportes; editar y eliminar rutas habituales y ciudades (el nombre nuevo llega a
// rutas y servicios). Abre app/rastreo.html en Chromium. Uso: P=<raíz del proyecto> node pruebas/v1918_ui.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8082,'127.0.0.1',r));const b=await chromium.launch();
 try{const p=await b.newPage();const errs=[];p.on('pageerror',e=>errs.push(e.message));await p.goto('http://127.0.0.1:8082/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  await p.evaluate(()=>{const st=__ev('st');window.W=[];const ref=x=>({set:d=>{W.push(['set',x,d]);return Promise.resolve()},update:d=>{W.push(['update',x,d]);return Promise.resolve()},id:'nuevo1'});
    st.db={doc:ref,collection:c=>({doc:()=>ref(c+'/nuevo1')})};st.fase='app';st.uid='u1';st.perfil={rol:'admin'};st.canEdit=true;st.isOwner=true;
    st.escoltas=[{id:'e1',nombre:'Ana Pérez',cedula:'1001',vehiculo:'MOT11A'},{id:'e2',nombre:'Bruno Díaz',cedula:'2002'},{id:'e3',nombre:'Carla Ruiz',cedula:'3003'}];st.conductores=[{id:'c1',nombre:'Luis Gómez',cedula:'4004'}];st.camiones=[];});
  // 1) «Guardar todo»
  const g=await p.evaluate(()=>{const st=__ev('st'),r=__ev('render');st.d.esc={id:'e1',nombre:'Ana Pérez',cedula:'100100',tel:'3001234567',licVence:'2030-01-01'};st.acc={esc:0};st.modal='esc';r();
    const bt=document.querySelector('[data-accall="esc"]'),por=document.querySelectorAll('[data-accsave]').length;st.d.esc.tecnoVence='2031-02-02';bt&&bt.click();
    return {hay:!!bt,por,w:W.filter(x=>x[1]==='escoltas/e1').map(x=>x[2])}});
  T('formulario del custodio: botón «Guardar todo» y se conservan los de cada módulo ('+g.por+')',g.hay&&g.por>=1);
  await p.waitForTimeout(200);const g2=await p.evaluate(()=>W.filter(x=>x[1]==='escoltas/e1').map(x=>x[2]));
  T('«Guardar todo» guarda datos de módulos cerrados (tecnomecánica) y cierra',g2.length===1&&g2[0].tecnoVence==='2031-02-02'&&g2[0].licVence==='2030-01-01'&&await p.evaluate(()=>__ev('st').modal)===null);
  const gc=await p.evaluate(()=>{const st=__ev('st');st.d.con={id:'c1',nombre:'Luis Gómez',cedula:'4004',tel:'3001112222'};st.acc={con:0};st.modal='con';__ev('render')();return !!document.querySelector('[data-accall="con"]')});
  T('formulario del chofer también tiene «Guardar todo»',gc);
  // 2) buscador al habilitar
  await p.evaluate(()=>{const st=__ev('st');st.d.inv={rol:'escolta'};st.modal='inv';__ev('render')()});
  T('habilitar custodio: buscador en vez de lista',await p.$('#iv_esc_q')!==null&&await p.$('select#iv_esc')===null);
  await p.fill('#iv_esc_q','bru');await p.waitForTimeout(100);
  const op=await p.$$eval('.pk[data-pk="iv_esc"] .pklist [data-pkit]',L=>L.map(x=>x.textContent));
  T('al escribir «bru» filtra ('+op.join(', ')+')',op.length===1&&/Bruno/.test(op[0]));
  await p.dispatchEvent('.pk[data-pk="iv_esc"] [data-pkit="e2"]','mousedown');
  T('al elegirlo queda seleccionado',await p.evaluate(()=>__ev('st').d.inv.escoltaId)==='e2');
  await p.fill('#iv_esc_q','3003');await p.waitForTimeout(100);
  T('también busca por documento',(await p.$$eval('.pk[data-pk="iv_esc"] .pklist [data-pkit]',L=>L.map(x=>x.dataset.pkit))).join()==='e3');
  await p.evaluate(()=>{const st=__ev('st');st.d.inv={rol:'chofer'};__ev('render')()});
  T('habilitar chofer: también con buscador',await p.$('#iv_esc_q')!==null);
  // 3) GPS de cualquiera del servicio
  const gp=await p.evaluate(()=>{const st=__ev('st'),now=Date.now();st.servicios=[{id:'s1',numero:'G1',estado:'ruta',placa:'AAA111',escolta:{escId:'e1',nombre:'Ana'},escolta2:{escId:'e2',nombre:'Bruno'},conductor:{conId:'c1',nombre:'Luis'}}];
    st.gpsD={dispositivos:[{imei:'i1',asig_tipo:'custodio',asig_id:'e1',asig_nombre:'Ana',lat:7.1,lon:-72.1,ultimo:now-20*6e4,activo:1},{imei:'i2',asig_tipo:'custodio',asig_id:'e2',asig_nombre:'Bruno',lat:7.2,lon:-72.2,ultimo:now-60000,activo:1},{imei:'i3',asig_tipo:'chofer',asig_id:'c1',asig_nombre:'Luis',lat:7.3,lon:-72.3,ultimo:now-10*6e4,activo:1}]};
    const g=__ev('gpsDelServicio')(st.servicios[0]);st.rvItem={servicioId:'s1'};st.d.rv={};__ev('rvGpsTraer')('i3');const elegido=st.d.rv.coords;st.d.rv={};__ev('rvGpsTraer')('');
    return {n:g.lista.length,pos:g.pos&&g.pos.imei,elegido,reciente:st.d.rv.coords,quien:st.d.rv.gpsQuien}});
  T('con 2 custodios y chofer hay 3 GPS para elegir',gp.n===3);
  T('el más reciente de los 3 es el del custodio 2',gp.pos==='i2');
  T('revisión: se puede traer la ubicación del chofer ('+gp.elegido+')',gp.elegido==='7.300000, -72.300000');
  T('revisión: «Más reciente» trae la del custodio 2 y dice de quién es ('+gp.quien+')',gp.reciente==='7.200000, -72.200000'&&/Bruno/.test(gp.quien));
  const ph=fs.readFileSync(P+'/servidor/lib/gps.php','utf8');
  T('servidor: el GPS del custodio 2 cuenta como servicio activo (no se le apaga)',/\$x\['escolta2'\]\['escId'\] \?\? ''\) === \$d\['asig_id'\]/.test(ph));
  // 4) rutas y ciudades
  const rc=await p.evaluate(async()=>{const st=__ev('st');W.length=0;st.catalog={rutas:[{origen:'Puerto X',destino:'Ciudad Y',km:'10'}],ciudades:[{nombre:'Puerto X',estado:'Zulia',codigo:'PTX'}]};
    st.servicios=[{id:'s9',estado:'entregado',origen:'Puerto X (Zulia)',destino:'Ciudad Y'}];st.catalog.rutas[0].origen='Puerto X (Zulia)';st.view='rutas';st.modal=null;__ev('render')();
    const h=__ev('vRutas')(),RS=window.RSEC||{};const ed=/data-rutaedit="0"/.test(RS.rut&&RS.rut.b||'')&&/data-cedit="Caracas \(Distrito Capital\)"/.test(RS.ciu&&RS.ciu.b||'');
    st.d.ruta={i:0,origen:'Puerto X (Zulia)',destino:'Ciudad Y',km:'25',horas:'1'};__ev('saveRuta')();const rr=W.filter(x=>x[1]==='catalogo/general').pop();
    st.d.city={orig:'Puerto X (Zulia)',nombre:'Puerto Nuevo',estado:'Zulia',codigo:'PTN',coords:'10.1,-71.6'};W.length=0;__ev('saveCity')();
    const cat=W.filter(x=>x[1]==='catalogo/general').pop(),sv=W.filter(x=>x[1]==='servicios/s9').pop();
    st.d.city={orig:'Caracas (Distrito Capital)',nombre:'Caracas',estado:'Libertador, Distrito Capital',codigo:'CCS',coords:'10.5,-66.9'};W.length=0;__ev('saveCity')();const pre=W.filter(x=>x[1]==='catalogo/general').pop();
    return {ed,rr:rr&&rr[2].rutas,cat:cat&&cat[2],sv:sv&&sv[2],pre:pre&&pre[2]}});
  T('rutas habituales y ciudades (también las predefinidas): botón Editar',rc.ed);
  T('editar una ruta la cambia en su lugar (no la duplica)',rc.rr&&rc.rr.length===1&&rc.rr[0].km==='25');
  T('editar una ciudad cambia su nombre en el catálogo',rc.cat&&rc.cat.ciudades.some(c=>c.nombre==='Puerto Nuevo')&&!rc.cat.ciudades.some(c=>c.nombre==='Puerto X'));
  T('el nombre nuevo llega a las rutas habituales',rc.cat&&rc.cat.rutas[0].origen==='Puerto Nuevo (Zulia)');
  T('y a los servicios (también entregados)',rc.sv&&rc.sv.origen==='Puerto Nuevo (Zulia)');
  T('editar una ciudad predefinida oculta la original y guarda la corregida',rc.pre&&(rc.pre.ciudadesOcultas||[]).indexOf('Caracas (Distrito Capital)')>=0&&rc.pre.ciudades.some(c=>c.nombre==='Caracas'&&c.estado==='Libertador, Distrito Capital'));
  const hay=await p.evaluate(()=>{const st=__ev('st');st.catalog=Object.assign({},st.catalog,{ciudadesOcultas:['Barinas (Barinas)']});return __ev('allCities')().indexOf('Barinas (Barinas)')<0});
  T('una ciudad eliminada (oculta) ya no aparece en las listas',hay);
  const cf=await p.evaluate(()=>{const st=__ev('st');st.d.city={};st.modal='city';__ev('render')();return {lbl:(document.querySelector('label[for="ci_estado"]')||{}).textContent||''}});
  T('ciudad nueva: pide estado o referencia para ubicarla con precisión',/Estado, departamento o referencia/.test(cf.lbl));
  T('sin errores de JavaScript'+(errs.length?' ('+errs[0]+')':''),errs.length===0);
 }finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1);
})().catch(e=>{console.log('ERROR '+(e.stack||e));try{srv.close()}catch(x){}console.log(`\n${ok}/${n+1}`);process.exit(1)});
