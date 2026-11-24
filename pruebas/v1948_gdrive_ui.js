// 1.9.48: pantalla «Copia en Google Drive» (Integraciones): pasos con el URI de redirección, campos, botones según el estado,
// contadores y celular sin desborde. Uso: P=<proyecto> node pruebas/v1948_gdrive_ui.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8079,'127.0.0.1',r));const b=await chromium.launch();
 try{const p=await b.newPage({viewport:{width:390,height:844}});const errs=[];p.on('pageerror',e=>errs.push(e.message));await p.goto('http://127.0.0.1:8079/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  const r=await p.evaluate(()=>{const ev=__ev,st=ev('st'),o={};o.integ=ev('INTEG').some(x=>x[0]==='gdrive');
    st.gd={cfg:{activo:false,cliente_id:'',carpeta:'Custodiapp',liberar_dias:0,desde:1,hasta:5},secreto:false,conectado:false,redirect:'https://app.ejemplo.com/api/index.php?r=gdrive_cb',fotos_copiadas:0,fotos_pendientes:120,fotos_liberadas:0,correos_copiados:0};st.d.gdc=null;st.gdL=0;
    st.d.gdc={cliente_id:'',carpeta:'Custodiapp',liberar:0,desde:1,hasta:5,activo:false};o.a=ev('gdHtml')();
    st.gd=Object.assign({},st.gd,{secreto:true,conectado:true,cfg:{activo:true,cliente_id:'1-a.apps.googleusercontent.com',carpeta:'Custodiapp',liberar_dias:90,desde:1,hasta:5},cuenta:{correo:'sala@empresa.com',limite:2199023255552,uso:1073741824},fotos_copiadas:500,fotos_pendientes:3,fotos_liberadas:420,correos_copiados:900,ultimo:{t:Date.now(),fotos:40,correos:80}});
    st.d.gdc={cliente_id:'1-a.apps.googleusercontent.com',carpeta:'Custodiapp',liberar:90,desde:1,hasta:5,activo:true};o.b=ev('gdHtml')();
    const d=document.createElement('div');d.style.cssText='margin:16px';d.innerHTML=o.b;document.body.innerHTML='';document.body.appendChild(d);o.desb=document.documentElement.scrollWidth>innerWidth+1;return o});
  T('Integraciones tiene «Copia en Google Drive»',r.integ);
  T('sin conectar: pasos con el URI de redirección y campos de ID y secreto',/r=gdrive_cb/.test(r.a)&&/id="gd_cid"/.test(r.a)&&/id="gd_sec"/.test(r.a)&&/Google Drive API/.test(r.a)&&!/id="gdConectar"/.test(r.a));
  T('conectada: cuenta, espacio, contadores y botones «Copiar ahora» y «Desconectar»',/sala@empresa\.com/.test(r.b)&&/liberadas del servidor: <b>420<\/b>/.test(r.b)&&/correos copiados: <b>900<\/b>/.test(r.b)&&/id="gdAhora"/.test(r.b)&&/id="gdQuitar"/.test(r.b)&&/Volver a conectar con Google/.test(r.b));
  T('el secreto no se muestra (solo «Guardado (cifrado)»)',/Guardado \(cifrado\)/.test(r.b));
  T('en el celular nada se sale de la pantalla',!r.desb);
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
