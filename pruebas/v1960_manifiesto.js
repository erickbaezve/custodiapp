// 1.9.60: manifiesto de carga (formulario, guardar, ver en la app y en el PDF) y autocompletar la dirección exacta.
// Uso: P=<proyecto> node pruebas/v1960_manifiesto.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{s.writeHead(q.url==='/'?200:404,{'Content-Type':'text/html; charset=utf-8'});s.end(q.url==='/'?'<!doctype html>'+fuente:'')});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8063,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{const p=await b.newPage({viewport:{width:390,height:1000},hasTouch:true,isMobile:true});p.on('pageerror',e=>errs.push(e.message));await p.route(/cdnjs|tile|nominatim|locationiq|osrm/,r=>r.abort());await p.goto('http://127.0.0.1:8063/');await p.waitForFunction(()=>typeof window.__ev==='function');
  await p.evaluate(()=>{const st=__ev('st');st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u1';st.perfil={rol:'admin'};st.isOwner=true;st.canEdit=true;st.srvOk=true;st.config={marca:{nombre:'E'}};st.catalog={puntos:[{nombre:'Galpón Norte',direccion:'Zona Industrial La Yaguara',coords:'10.48,-66.95'}]};
    window.__g=[];st.db={doc:p=>({update:b=>{window.__g.push([p,b]);return Promise.resolve()},set:b=>{window.__g.push([p,b]);return Promise.resolve()}}),collection:()=>({doc:()=>({set:()=>Promise.resolve()})})};
    st.servicios=[{id:'s1',numero:'G-1',estado:'programado',cliente:'C',origen:'Caracas',destino:'Valencia',placa:'AA1',conductor:{nombre:'X',conId:'c1'},escolta:{escId:'e1',nombre:'Y'},precintos:['P1'],origenDir:'Calle 5, Los Ruices',origenCoords:'10.49,-66.82'}];
    __ev('editSrv')('s1');document.querySelectorAll('.fsa').forEach(f=>f.classList.add('open'))});
  await p.tap('[data-man="0:desc"]');await p.keyboard.type('Aceite 1 L');await p.tap('[data-man="0:cant"]');await p.keyboard.type('120');await p.tap('[data-man="0:unidad"]');await p.keyboard.type('cajas');await p.tap('[data-man="0:peso"]');await p.keyboard.type('1440');
  const foco=await p.evaluate(()=>document.activeElement&&document.activeElement.dataset.man);
  T('al escribir el manifiesto no se pierde el campo (no se cierra el teclado) ('+foco+')',foco==='0:peso');
  T('el total se actualiza mientras se escribe',/1 renglones · 120 unidades · 1440 kg/.test(await p.textContent('.manres')));
  await p.evaluate(()=>{const st=__ev('st');st.fsa=st.fsa||{};document.querySelectorAll('.fsa').forEach(f=>{st.fsa[f.dataset.fk]=true})});await p.tap('[data-manadd]');await p.waitForTimeout(150);await p.keyboard.type('Harina');await p.tap('[data-man="1:cant"]');await p.keyboard.type('50,5');
  T('«Agregar renglón» agrega otro y pone el cursor en su descripción',await p.evaluate(()=>document.querySelectorAll('.manr').length===2));
  // autocompletar dirección
  await p.evaluate(()=>{const i=document.getElementById('s_destinoDir');i.focus()});await p.keyboard.type('yagua');await p.waitForTimeout(700);
  const sug=await p.evaluate(()=>[...document.querySelectorAll('.ptc[data-ptk="destino"] .ptsug [data-ptsug]')].map(x=>x.textContent));
  T('autocompletar: sugiere el punto del catálogo mientras se escribe ('+sug.join(' | ')+')',sug.some(x=>/Galpón Norte/.test(x)));
  await p.tap('.ptc[data-ptk="destino"] [data-ptsug="destino:0"]');
  T('al elegir la sugerencia queda la dirección y el punto exacto',await p.evaluate(()=>{const r=__ev('st').d.srv;return r.destinoPt==='10.480000,-66.950000'&&/Galpón Norte/.test(r.destinoDir)}));
  await p.evaluate(()=>{const i=document.getElementById('s_origenDir');i.value='';i.focus()});await p.keyboard.type('ruices');await p.waitForTimeout(700);
  T('autocompletar: también sugiere direcciones usadas en otros servicios',await p.evaluate(()=>[...document.querySelectorAll('.ptc[data-ptk="origen"] [data-ptsug]')].some(x=>/Los Ruices/.test(x.textContent))));
  const g=await p.evaluate(()=>{__ev('saveSrv')();return new Promise(r=>setTimeout(()=>{const w=window.__g.filter(x=>x[0]==='servicios/s1').pop();r(w&&w[1].manifiesto)},300))});
  T('al guardar queda el manifiesto limpio con números ('+JSON.stringify(g)+')',g&&g.length===2&&g[0].cant===120&&g[0].peso===1440&&g[1].cant===50.5&&g[1].desc==='Harina');
  const v=await p.evaluate(m=>{const st=__ev('st');Object.assign(st.servicios[0],{manifiesto:m,estado:'ruta',inicioRuta:new Date().toISOString()});st.selId='s1';st.selRep=[];st.view='detalle';__ev('render')(true);const det=!!document.querySelector('.dhead ~ * .manv, .manv');
    st.perfil={rol:'escolta',invitado:'h',escoltaId:'e1',documento:'1'};st.isOwner=false;st.myInv={rol:'escolta'};st.view='esc';st.eacc={s1:true};__ev('render')(true);const esc=!!document.querySelector('.ecard .manv');
    const pdf=__ev('informeHtml')(st.servicios[0],[]);return{det:det,esc:esc,pdf:/Manifiesto de carga/.test(pdf)&&/Harina/.test(pdf)}},g);
  T('se ve en el detalle de la sala, en el panel del custodio y en el informe/guía PDF',v.det&&v.esc&&v.pdf);
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
