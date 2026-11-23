// 1.9.52: (1) los datos de ejemplo traen punto exacto de salida y de entrega (uno de cada cuatro sin punto, para ver la ruta normal);
// (2) el mapa del recorrido del correo (inicio y entrega) usa los puntos exactos que marcó la sala; si no hay, la ruta de ciudad a ciudad.
// Uso: P=<proyecto> node pruebas/v1952_ejemplos_mapa.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end('<!doctype html>'+fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
const PNG=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mN8/5+hHgAHggJ/PchI7wAAAABJRU5ErkJggg==','base64');
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8059,'127.0.0.1',r));const b=await chromium.launch();const errs=[],osrm=[];
 try{const p=await b.newPage({viewport:{width:1280,height:900}});p.on('pageerror',e=>errs.push(e.message));
  await p.route(/tile\.openstreetmap/,r=>r.fulfill({contentType:'image/png',body:PNG,headers:{'Access-Control-Allow-Origin':'*'}}));
  await p.route('https://router.project-osrm.org/**',r=>{const u=new URL(r.request().url());osrm.push(u.pathname);const c=u.pathname.split('/').pop().split(';').map(x=>x.split(',').map(Number));
    r.fulfill({contentType:'application/json',headers:{'Access-Control-Allow-Origin':'*'},body:JSON.stringify({code:'Ok',routes:[{distance:1e5,duration:5e3,geometry:{coordinates:[c[0],[(c[0][0]+c[1][0])/2,(c[0][1]+c[1][1])/2+0.05],c[1]]}}]})})});
  await p.route(/nominatim|cdnjs|gstatic|google/,r=>r.abort());
  await p.goto('http://127.0.0.1:8059/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  const r=await p.evaluate(()=>new Promise(fin=>{const st=__ev('st'),G={};const mk=pth=>({set:d=>{G[pth]=d;return Promise.resolve()},update:d=>{G[pth]=Object.assign(G[pth]||{},d);return Promise.resolve()},get:()=>Promise.resolve({exists:false,data:()=>({})})});
    st.db={doc:mk,collection:c=>({doc:()=>mk(c+'/auto'+Math.random()),get:()=>Promise.resolve({docs:[]}),where:()=>({get:()=>Promise.resolve({docs:[]})})})};
    st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u1';st.perfil={rol:'admin'};st.isOwner=true;st.config={marca:{nombre:'Empresa',pais:'Venezuela'}};st.catalog={};
    window.usrKey=window.pbk=window.cedHash=()=>Promise.resolve('x');try{__ev('cargarEjemplos')()}catch(e){fin({err:e.message})}
    setTimeout(()=>{const S=Object.keys(G).filter(k=>/^servicios\/[^/]+$/.test(k)).map(k=>Object.assign({_k:k},G[k]));
      const km=(a,b)=>{const r=Math.PI/180,dl=(b[0]-a[0])*r,dn=(b[1]-a[1])*r,x=Math.sin(dl/2)**2+Math.cos(a[0]*r)*Math.cos(b[0]*r)*Math.sin(dn/2)**2;return 6371*2*Math.asin(Math.sqrt(x))};
      const ll=t=>String(t||'').split(',').map(Number);
      fin({n:S.length,con:S.filter(x=>x.destExacto&&x.origenCoords&&x.origenDir&&x.destDir).length,sin:S.filter(x=>!x.origenCoords&&!x.destExacto).length,
        nombrados:S.filter(x=>/^servicios\/ejemplo-/.test(x._k)).every(x=>x.destExacto&&x.origenCoords),
        cerca:S.filter(x=>x.destExacto).every(x=>{const c1=__ev('cityCoord')(x.origen),c2=__ev('cityCoord')(x.destino);return c1&&c2&&km(c1,ll(x.origenCoords))<5&&km(c2,ll(x.destCoords))<5}),
        ej:S.filter(x=>x.destExacto)[0]})},2500)}));
  if(r.err)T('cargar ejemplos sin error: '+r.err,false);
  T('ejemplos: '+r.n+' servicios; '+r.con+' con punto exacto de salida y entrega, '+r.sin+' sin punto (ruta normal)',r.n>=30&&r.con>=r.n*0.6&&r.sin>=3&&r.con+r.sin===r.n);
  T('los 4 servicios de ejemplo principales tienen sus puntos exactos',r.nombrados);
  T('los puntos de ejemplo quedan dentro de su ciudad (menos de 5 km del centro)',r.cerca);
  T('dirección de ejemplo legible ('+(r.ej&&r.ej.origenDir)+' → '+(r.ej&&r.ej.destDir)+')',!!r.ej&&/Galpón|distribución|Patio/.test(r.ej.origenDir)&&/cliente/.test(r.ej.destDir));
  // mapa del correo
  const m=await p.evaluate(()=>{const s1={numero:'M-1',origen:'Caracas',destino:'Valencia',origenCoords:'10.470100,-66.910200',origenDir:'Galpón 4, Zona Industrial La Yaguara',destCoords:'10.198500,-67.971200',destExacto:true,destDir:'Almacén Polar Castillito'};
    const s2={numero:'M-2',origen:'Caracas',destino:'Valencia',destCoords:__ev('cityCoord')('Valencia').join(','),destExacto:false};
    return __ev('rutaPng')(s1,{}).then(b1=>__ev('rutaPng')(s2,{}).then(b2=>({b1:b1&&b1.size,b2:b2&&b2.size,cv:__ev('cityCoord')('Caracas'),vv:__ev('cityCoord')('Valencia')})))});
  T('el mapa del correo se genera (con y sin puntos exactos)',m.b1>1000&&m.b2>1000);
  const q1=osrm.find(x=>/-66\.9102,10\.4701;-67\.9712,10\.1985/.test(x));
  T('con puntos exactos, la ruta del correo va de la salida exacta a la entrega exacta',!!q1);
  const q2=osrm.find(x=>x.includes(m.cv[1]+','+m.cv[0]+';'+m.vv[1]+','+m.vv[0]));
  T('sin puntos exactos, la ruta del correo va de ciudad a ciudad (como antes)',!!q2);
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
