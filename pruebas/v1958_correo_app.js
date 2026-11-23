// 1.9.58: en la versión instalada la app ya no arma el correo: manda el reporte («plantilla») y el servidor lo arma con el mismo
// modelo que usa Telegram. Uso: P=<proyecto> node pruebas/v1958_correo_app.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{s.writeHead(q.url==='/'?200:404,{'Content-Type':'text/html; charset=utf-8'});s.end(q.url==='/'?'<!doctype html>'+fuente:'')});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8058,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{const p=await b.newPage();p.on('pageerror',e=>errs.push(e.message));await p.route(/cdnjs|tile|nominatim|osrm/,r=>r.abort());await p.goto('http://127.0.0.1:8058/');await p.waitForFunction(()=>typeof window.__ev==='function');
  const run=sa=>p.evaluate(sa=>{const st=__ev('st');window.claude=window.claude||{};window.claude.standalone=sa;window.__lic=1;__ev('lic=function(){return true}');st.config={marca:{nombre:'Empresa'}};
    window.__m=null;st.mcp={callTool:function(a,b,c){window.__m=c;return Promise.resolve({resultado:'enviado'})}};
    st.db={collection:function(){return{orderBy:function(){return{limit:function(){return{get:function(){return Promise.resolve({docs:[]})}}}}}}},doc:function(){return{update:function(){return Promise.resolve()}}}};
    const s={id:'s1',numero:'G-1',estado:'ruta',cliente:'Cli',origen:'Caracas',destino:'Valencia',placa:'AA1',precintos:['P1'],conductor:{nombre:'X'}},r={t:new Date().toISOString(),estado:'ruta',ubicacion:'Peaje',novedadTipo:'',porNombre:'Op',porId:'u1',fotos:[]};
    return __ev('enviarCorreo')(s,r,['c@x.com']).then(function(res){const m=window.__m||{};return{res:res,pl:!!m.plantilla,sid:m.plantilla&&m.plantilla.sid,rep:m.plantilla&&m.plantilla.rep&&m.plantilla.rep.ubicacion,html:!!m.htmlBody,to:m.to}})},sa);
  let r=await run(true);
  T('versión instalada: la app manda el reporte al servidor («plantilla») y no arma el HTML',r.pl&&r.sid==='s1'&&r.rep==='Peaje'&&!r.html&&String(r.to)==='c@x.com'&&r.res==='enviado');
  r=await run(false);T('sin servidor (vista previa) la app sigue armando el correo ella misma',!r.pl&&r.html);
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
