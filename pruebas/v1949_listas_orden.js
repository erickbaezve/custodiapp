// 1.9.49 (segunda parte): listas más ordenadas. Vista grande con ruta abreviada (los nombres completos una sola vez),
// mediana con empresa + ruta corta y precintos debajo alineados a la izquierda, lista angosta en 3 líneas con la empresa completa,
// Monitoreo en vivo grande con el estado junto a la empresa. Uso: P=<proyecto> node pruebas/v1949_listas_orden.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8067,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{for(const [w,h] of [[390,844],[1280,900]]){const p=await b.newPage({viewport:{width:w,height:h}});p.on('pageerror',e=>errs.push(e.message));await p.goto('http://127.0.0.1:8067/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  if(w===390){const a=await p.evaluate(()=>{const f=__ev('abrAuto');return[f('Barcelona'),f('Barinas'),f('San Antonio del Tachira'),f('Villa Del Rosario'),f('Mérida')]});
   T('abreviatura automática: '+a.join(', '),a[0]!==a[1]&&a[2]==='SAT'&&a[3]==='VRO'&&a.every(x=>/^[A-Z0-9]{3}$/.test(x)))}
  for(const vista of ['servicios','entregados','mapa'])for(const v of ['tarj','comp','lista']){
   const r=await p.evaluate(([v,vista])=>{const st=__ev('st');st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u1';st.perfil={rol:'admin'};st.isOwner=true;st.canEdit=true;st.srvOk=true;st.vistaL=v;const ah=new Date().toISOString();
     st.servicios=[{id:'s1',numero:'ADV-261118-001',estado:vista==='entregados'?'entregado':'ruta',entregadoEn:ah,cliente:'Aceites del Valle',origen:'Villa Del Rosario',destino:'San Antonio del Tachira',placa:'ERICK20',precintos:['204748949JI','UDJKIUQJOPO'],inicioRuta:ah,actualizado:ah,ubicacion:'Calle 1 N'}];st.view=vista;st.selId=null;st.mapSel=null;__ev('render')(true);
     const row=document.querySelector(vista==='mapa'&&v==='tarj'?'.mapa-i':'.srow');if(!row)return{no:1};const q=s=>row.querySelector(s),R=e=>e&&e.getBoundingClientRect();
     const o={desb:document.documentElement.scrollWidth>innerWidth+1,veces:(row.textContent.match(/San Antonio del Tachira/g)||[]).length};
     const cabe=e=>!!e&&e.scrollWidth<=e.clientWidth+1;
     if(v==='tarj'&&vista!=='mapa'){o.ok=/VRO/.test(q('.sr1').textContent)&&!/Villa/.test(q('.sr1').textContent)&&o.veces===1}
     if(v==='tarj'&&vista==='mapa'){const e=R(q('.mi0 .mi-emp')),pl=R(q('.mi0 .pill'));o.ok=!!e&&!!pl&&Math.abs((e.top+e.bottom)/2-(pl.top+pl.bottom)/2)<8&&o.veces===1}
     if(v==='comp'){const c3=q('.c3'),rc=R(q('.c3 .rcor')),sp=R(q('.cprec .sprec')),rw=R(row),e=c3.querySelector('span');o.ok=!!rc&&/VRO → SAT/.test(rc&&q('.c3 .rcor').textContent)&&sp.left-rw.left<30&&sp.top>=R(c3).bottom-1&&cabe(e)}
     if(v==='lista'){const g=R(q('.l-g')),e=q('.l-e'),pr=R(q('.l-pr .seal')),t=R(q('.l-t')),ru=q('.l-r');o.ok=cabe(e)&&/VRO → SAT/.test(ru.textContent)&&(Math.abs(R(e).top-pr.top)<14||pr.top>=R(q('.pill')).bottom-1)&&!(R(ru).left<t.right&&R(ru).top<t.bottom&&t.top<R(ru).bottom);o.tres=R(e).top>g.bottom-1&&t.top>R(e).bottom-1;o.sep=Math.round(pr.top-R(q('.pill')).bottom)}
     return o},[v,vista]);
   const nom={tarj:'grande',comp:'mediana',lista:'lista'}[v];
   if(r.no){T(w+'px '+vista+' '+nom+': hay lista',false);continue}
   T(w+'px '+vista+' '+nom+': ordenada ('+({tarj:vista==='mapa'?'estado junto a la empresa, ruta completa una sola vez':'ruta abreviada arriba y completa una sola vez',comp:'empresa completa con ruta corta y precintos a la izquierda debajo',lista:'empresa completa con su precinto, fecha y ruta corta'}[v])+')',r.ok);
   if(v==='lista'&&w===390)T('390px '+vista+' lista: 3 líneas (guía · empresa · fecha)',r.tres);
   if(v==='lista')T(w+'px '+vista+' lista: el precinto no queda pegado al estado (separación '+r.sep+' px)',r.sep>=4);
   if(r.desb)T(w+'px '+vista+' '+nom+': sin desborde',false)}
  await p.close()}
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
