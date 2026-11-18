// 1.9.29: «Mi cuenta → Sala por Telegram» (coordinadores y operadores): genera el código de vinculación, muestra el enlace al bot y
// desvincula. Y el GPS de Telegram aparece como un GPS más de la persona en los botones de ubicación del reporte.
// Abre app/rastreo.html en Chromium. Uso: P=<raíz del proyecto> node pruebas/v1929_ui.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8083,'127.0.0.1',r));const b=await chromium.launch();
 try{const p=await b.newPage();const errs=[];p.on('pageerror',e=>errs.push(e.message));p.on('dialog',d=>d.accept());await p.goto('http://127.0.0.1:8083/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  await p.evaluate(()=>{const st=__ev('st');window.LL=[];window.claude=Object.assign(window.claude||{},{standalone:true,llamar:(a,d)=>{LL.push([a,d]);
      if(a==='tg_sala')return Promise.resolve(d&&d.accion==='codigo'?{bot:'sala_bot',vinculado:false,codigo:'123456',enlace:'https://t.me/sala_bot?start=v123456'}:d&&d.accion==='quitar'?{bot:'sala_bot',vinculado:false}:{bot:'sala_bot',vinculado:LL.length>2});
      if(a==='dos_pasos')return Promise.resolve({metodo:'',activos:[],canales:[]});return Promise.resolve({})}});
    st.fase='app';st.uid='u1';st.perfil={rol:'operador'};st.aprob={u1:true};st.modal='dos';st.dos={metodo:'',activos:[],canales:[]};st.dosSub='';__ev('render')()});
  const card=await p.$('[data-dossub="tgs"]');T('el operador ve la tarjeta «Sala por Telegram» en Mi cuenta',!!card);
  await card.click();await p.waitForTimeout(150);
  T('al abrirla consulta el estado y ofrece «Generar código»',await p.evaluate(()=>LL.some(x=>x[0]==='tg_sala'&&!x[1].accion)&&!!document.querySelector('[data-tgs="codigo"]')));
  await p.click('[data-tgs="codigo"]');await p.waitForTimeout(150);
  const v=await p.evaluate(()=>({txt:document.querySelector('.mono')&&document.body.innerText.indexOf('123456')>=0,link:(document.querySelector('a[href^="https://t.me/sala_bot"]')||{}).href||''}));
  T('muestra el código de un solo uso y el enlace al bot ('+v.link+')',v.txt&&v.link==='https://t.me/sala_bot?start=v123456');
  await p.evaluate(()=>{const st=__ev('st');st.tgs={vinculado:true,bot:'sala_bot'};__ev('render')()});
  T('vinculado: dice que está vinculado y ofrece desvincular',await p.evaluate(()=>document.body.innerText.indexOf('Su Telegram está vinculado')>=0&&!!document.querySelector('[data-tgs="quitar"]')));
  await p.click('[data-tgs="quitar"]');await p.waitForTimeout(150);
  T('«Desvincular» lo quita',await p.evaluate(()=>LL.some(x=>x[1]&&x[1].accion==='quitar')&&__ev('st').tgs.vinculado===false));
  // custodio y visitante no la ven
  const esc=await p.evaluate(()=>{const st=__ev('st');st.perfil={rol:'escolta'};st.aprob={};st.dosSub='';__ev('render')();return !!document.querySelector('[data-dossub="tgs"]')});
  T('un custodio no ve la tarjeta',!esc);
  // GPS de Telegram como un GPS más
  const g=await p.evaluate(()=>{const st=__ev('st');st.perfil={rol:'admin'};st.isOwner=true;st.gpsD={dispositivos:[
      {imei:'app-e1',asig_tipo:'custodio',asig_id:'e1',asig_nombre:'Ana',protocolo:'app',activo:1,lat:10,lon:-66,ultimo:Date.now()-600000},
      {imei:'tg-e1',asig_tipo:'custodio',asig_id:'e1',asig_nombre:'Ana',protocolo:'telegram',activo:1,lat:10.1,lon:-66.1,ultimo:Date.now()-60000}]};
    const r=__ev('gpsDelServicio')({escolta:{escId:'e1'},conductor:{}});return {n:r.lista.length,pos:r.pos&&r.pos.imei,nom:r.lista.map(__ev('gpsNom'))}});
  T('el GPS de Telegram aparece aparte del de la app ('+g.nom.join(' / ')+')',g.n===2&&g.nom.indexOf('Custodio Ana · Telegram')>=0&&g.pos==='tg-e1');
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
