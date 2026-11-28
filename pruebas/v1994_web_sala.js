// 1.9.94: en el panel web: paradas plegables, salida/entrega como ubicaciones, destinatarios en el servicio en ruta, quién está en el
// punto de salida, el chofer que ya tiene un servicio no se asigna a otro, «Mis datos» del custodio y «Cambios de datos por aprobar».
// Uso: P=<proyecto> node pruebas/v1994_web_sala.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8064,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{const p=await b.newPage({viewport:{width:390,height:860}});p.on('pageerror',e=>{if(!/reading 'collection'|reading 'doc'/.test(e.message))errs.push(e.message)});
  await p.goto('http://127.0.0.1:8064/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  const r=await p.evaluate(()=>{const st=__ev('st'),R={};st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u1';st.perfil={rol:'admin',nombre:'Prueba'};st.isOwner=true;st.canEdit=true;st.srvOk=true;
    const s={id:'s1',numero:'G-1',estado:'cargue',origen:'Barinas (Barinas)',destino:'Maturín (Monagas)',origenDir:'Av. 23 de Enero, Barinas',origenCoords:'8.6,-70.2',destDir:'La Gran Ternera, Maturín',destExacto:true,destCoords:'9.7,-63.1',
      paradas:['Guanare','Acarigua','San Carlos'],paradasP:[{nombre:'Guanare'},{nombre:'Acarigua'},{nombre:'San Carlos'}],paradasEst:[{llego:Date.now()-9e5,salio:Date.now()-6e5}],
      conductor:{conId:'c1',nombre:'Erick Baez'},sinEscolta:true,escolta:{nombre:'Nadie'},correos:[{nombre:'Gerente',correo:'g@x.com',activo:true},{nombre:'Visitante',correo:'v@x.com',tel:'+584120000000',activo:false}]};
    st.servicios=[s,{id:'s2',numero:'G-2',estado:'ruta',conductor:{conId:'c9',nombre:'Ocupado'}}];
    const H=__ev('parPlegable')(s);R.plegable=/<details class="ruta-par"/.test(H)&&/Ver paradas \(3\)/.test(H)&&/1 hecha/.test(H)&&!/→ Acarigua →/.test(H);
    const D=__ev('ptVer')(s);R.ubic=/class="dpto"/.test(D)&&/Salida/.test(D)&&/Entrega/.test(D)&&/Mapa/.test(D);
    const V=__ev('destVer')(s);R.dest=/Destinatarios \(1\/2\)/.test(V)&&/Gerente/.test(V)&&/Pausado/.test(V);
    const O=__ev('presentesOpc')(s);R.pres=O.length===1&&O[0].rol==='Chofer'; // sin custodio: solo el chofer
    R.presTxt=__ev('esperaTxt')(s,{presentes:[{rol:'Chofer',nombre:'Erick Baez'}]}).indexOf('Chofer Erick Baez llegó al punto de salida')===0;
    st.d.srv={id:'s1',conId:'c1'};R.ocupado=!!__ev('conOcupado')('c9','s1')&&!__ev('conOcupado')('c1','s1');
    __ev('selCon')('c9');R.noAsigna=st.d.srv.conId==='c1';
    st.fcambios=[{id:'u7',uid:'u7',nombre:'Ana',tipo:'custodio',estado:'pendiente',t:new Date().toISOString(),cambios:{vehiculo:{antes:'ABC12D',despues:'XYZ98E'},armado:{antes:false,despues:true}}}];
    const F=__ev('vFichaCambios')();R.fc=/Cambios de datos por aprobar · 1/.test(F)&&/XYZ98E/.test(F)&&/data-fcok="u7"/.test(F)&&/data-fcno="u7"/.test(F);
    st.fm={ok:true,tipo:'chofer',nombre:'Beto',cedula:'1',campos:{tel:'300',correo:'',telegram:'',empresa:'',foto:'',licVence:'',licencia:'L-1',medVence:'',licF:'',licT:''},solicitud:{estado:'rechazado',motivo:'foto borrosa'}};st.d.fm=Object.assign({},st.fm.campos);
    const M=__ev('misDatosHtml')();R.md=/N\.º de licencia/.test(M)&&!/Placa del vehículo/.test(M)&&/foto borrosa/.test(M);
    st.d.fm.licencia='L-2';R.cambios=JSON.stringify(__ev('fmCambios')())==='{"licencia":"L-2"}';
    return R});
  T('paradas: un desplegable «Ver paradas (3) · 1 hecha» en vez del texto largo',r.plegable);
  T('salida y entrega como ubicaciones (ícono, nombre y «Mapa»)',r.ubic);
  T('destinatarios también en el servicio en ruta (activos/total, pausados)',r.dest);
  T('punto de salida: sin custodio se marca solo al chofer',r.pres);
  T('punto de salida: el texto dice quién llegó',r.presTxt);
  T('el chofer con un servicio sin entregar aparece ocupado (el mismo servicio no)',r.ocupado);
  T('no se asigna el chofer ocupado',r.noAsigna);
  T('«Cambios de datos por aprobar»: antes → ahora, Aprobar y Rechazar',r.fc);
  T('«Mis datos» del chofer: sus campos (licencia, sin vehículo) y el motivo del rechazo',r.md);
  T('«Mis datos» envía solo lo que cambió',r.cambios);
  // destinatarios en el celular: el nombre ocupa el espacio y el checkbox no se estira
  await p.evaluate(()=>{const d=document.createElement('div');d.id='tdst';d.innerHTML='<div class="dests"><div class="dst"><div class="dsthd"><label class="dstn"><input type="checkbox" checked> <b>Sala de control de la empresa</b></label><button class="btn sm icon">✎</button><button class="btn sm icon">×</button></div></div></div>';document.body.appendChild(d)});
  const g=await p.evaluate(()=>{const c=document.querySelector('#tdst input').getBoundingClientRect(),nb=document.querySelector('#tdst b').getBoundingClientRect();return{cw:c.width,gap:nb.left-c.right,nw:nb.width}});
  T('destinatarios en el celular: casilla pequeña y nombre pegado a la izquierda ('+Math.round(g.cw)+' px, separación '+Math.round(g.gap)+' px, nombre '+Math.round(g.nw)+' px)',g.cw<=24&&g.gap<=16&&g.nw>150);
  T('sin errores de JavaScript'+(errs.length?' → '+errs.join(' | '):''),errs.length===0);
 }catch(e){T('error: '+e.message,false)}finally{await b.close();srv.close();console.log('\n'+ok+'/'+n);process.exit(ok===n?0:1)}})();
