// 1.9.49: precintos rotulados en las listas de En Ruta, Entregados y Monitoreo en vivo: vista grande (línea propia «PRECINTOS»),
// mediana (debajo de la fecha) y lista (debajo del estado); en Monitoreo sin la placa. Uso: P=<proyecto> node pruebas/v1949_precintos_listas.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8069,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{for(const [w,h] of [[390,844],[1280,900]]){const p=await b.newPage({viewport:{width:w,height:h}});p.on('pageerror',e=>errs.push(e.message));await p.goto('http://127.0.0.1:8069/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  for(const vista of ['servicios','entregados','mapa'])for(const v of ['tarj','comp','lista']){
   const r=await p.evaluate(([v,vista])=>{const st=__ev('st');st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u1';st.perfil={rol:'admin'};st.isOwner=true;st.canEdit=true;st.srvOk=true;st.vistaL=v;const ah=new Date().toISOString(),ent=vista==='entregados';
     st.servicios=[{id:'s1',numero:'ADV-261118-001',estado:ent?'entregado':'ruta',entregadoEn:ent?ah:undefined,cliente:'Aceites del Valle',origen:'Villa Del Rosario',destino:'San Antonio del Tachira',placa:'ERICK20',precintos:['204748949JI','UDJKIUQJOPO'],inicioRuta:ah,actualizado:ah,ubicacion:'Calle 1 N'}];st.view=vista;st.selId=null;st.mapSel=null;__ev('render')(true);
     const row=document.querySelector(vista==='mapa'&&v==='tarj'?'.mapa-i':'.srow');if(!row)return{no:1};const q=s=>row.querySelector(s),R=e=>e&&e.getBoundingClientRect();
     const o={txt:row.textContent,desb:document.documentElement.scrollWidth>innerWidth+1,placa:!!row.querySelector('.plate')};
     if(v==='tarj'){const sp=q('.sprec');o.ok=!!sp&&/PRECINTOS|Precintos/i.test(sp.textContent)&&sp.querySelectorAll('.seal').length===2}
     if(v==='comp'){const f=R(q('.c1 .cfh')),cp=R(q('.cprec .seal')),pl=R(q('.c1 .pill'));o.ok=!!f&&!!cp&&cp.top>=f.bottom-1&&pl.right<=R(row).right+1}
     if(v==='lista'){const pl=R(q('.pill')),lp=R(q('.l-pr .seal'));o.ok=!!pl&&!!lp&&lp.top>=pl.bottom-1&&/\+1/.test(q('.l-pr').textContent)}
     const ss=[...row.querySelectorAll('.sprec .seal')].map(e=>Math.round(e.getBoundingClientRect().top));o.una=ss.length<2||ss.every(t=>Math.abs(t-ss[0])<=1);
     return o},[v,vista]);
   const nom={tarj:'grande',comp:'mediana',lista:'lista'}[v];
   if(r.no){T(w+'px '+vista+' '+nom+': hay lista',false);continue}
   T(w+'px '+vista+' vista '+nom+': precintos '+({tarj:'rotulados en su línea',comp:'debajo de la fecha',lista:'debajo del estado (+1 si hay más)'}[v]),r.ok);
   if(v!=='lista')T(w+'px '+vista+' '+nom+': todos los precintos en una sola línea',r.una);
   if(vista==='mapa'&&v==='tarj')T(w+'px Monitoreo en vivo (grande): sin la placa',!r.placa&&!/ERICK20/.test(r.txt));
   if(r.desb)T(w+'px '+vista+' '+nom+': sin desborde',false)}
  await p.close()}
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
