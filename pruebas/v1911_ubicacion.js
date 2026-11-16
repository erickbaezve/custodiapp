// 1.9.11: nombre de la ubicación en el reporte. Dentro de 200 m de un punto de referencia se usa su nombre exacto; más lejos, la dirección
// exacta (calle, sector y ciudad, sin «cerca de» cuando el punto está dentro del pueblo) y el punto solo como referencia.
// Abre el código fuente (app/rastreo.html) en Chromium; OpenStreetMap (Nominatim) se simula. Uso: P=<raíz del proyecto> node pruebas/v1911_ubicacion.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
const NOM={ // respuestas simuladas de Nominatim por latitud
  '7.838079':{address:{road:'Calle 1 N',neighbourhood:'La Parada',town:'Villa del Rosario',county:'Villa del Rosario',state:'Norte de Santander'}},
  '7.9':{address:{road:'Troncal 55',county:'Cúcuta'}},
  '7.95':{address:{road:'Calle 10',city:'Cúcuta',suburb:'Cúcuta'}}};
(async()=>{let chromium;try{({chromium}=require('playwright'))}catch(e){throw new Error('falta el paquete playwright')}
 await new Promise(r=>srv.listen(8094,'127.0.0.1',r));const b=await chromium.launch();
 try{const p=await b.newPage();const errs=[];p.on('pageerror',e=>errs.push(e.message));
  await p.route(/nominatim\.openstreetmap\.org\/reverse/,r=>{const la=new URL(r.request().url()).searchParams.get('lat');const j=NOM[la]||{address:{}};r.fulfill({status:200,contentType:'application/json',body:JSON.stringify(j)})});
  await p.goto('http://127.0.0.1:8094/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  const r=await p.evaluate(async()=>{const st=__ev('st');st.catalog=Object.assign({},st.catalog||{},{puntos:[{nombre:'Peaje Villa del Rosario',coords:'7.840000, -72.470000',via:'Troncal 55',km:'12'},{nombre:'Alcabala La Parada',coords:'7.838500, -72.476500'}]});
    const pc=__ev('puntoCercano'),via=__ev('viaCercana'),ut=__ev('ubiTexto'),V=ll=>new Promise(ok=>via(ll,ok));
    const a=pc([7.838079,-72.475915]);                // ~80 m de la alcabala
    const b2=pc([7.8395,-72.4705]);                    // ~75 m del peaje
    const c=pc([7.8419,-72.4648]);                     // ~600 m del peaje: fuera de los 200 m
    const dir=await V([7.838079,-72.475915]),rur=await V([7.9,-72.5]),ciu=await V([7.95,-72.5]);
    return {a,b2,c,dir,rur,ciu,comb:ut(dir,c),combLejos:ut(rur,{txt:'A 30,0 km de X',d:30,exacto:false}),solo:ut('',c)}});
  T('sin errores de JavaScript',errs.length===0);
  T('a 80 m de la alcabala: «'+r.a.txt+'» (nombre exacto, sin «A x km»)',r.a.exacto===true&&r.a.txt==='Alcabala La Parada');
  T('a 75 m del peaje: «'+r.b2.txt+'»',r.b2.exacto===true&&/^Peaje Villa del Rosario \(Troncal 55 km 12\)$/.test(r.b2.txt));
  T('a ~600 m ya no es el punto: «'+r.c.txt+'»',r.c.exacto===false&&/^A [56]\d0 m de Peaje/.test(r.c.txt));
  T('dirección exacta dentro del pueblo: «'+r.dir+'» (sin «cerca de»)',r.dir==='Calle 1 N, La Parada, Villa del Rosario'&&!/cerca de/.test(r.dir));
  T('zona rural sin pueblo: «'+r.rur+'»',r.rur==='Troncal 55, municipio Cúcuta');
  T('sin repetir la ciudad como sector: «'+r.ciu+'»',r.ciu==='Calle 10, Cúcuta');
  T('fuera del punto: dirección exacta y el punto como referencia: «'+r.comb+'»',/^Calle 1 N, La Parada, Villa del Rosario · a [56]\d0 m de Peaje/.test(r.comb));
  T('referencia a más de 5 km no se agrega: «'+r.combLejos+'»',r.combLejos==='Troncal 55, municipio Cúcuta');
  T('sin dirección (sin internet) queda el punto más cercano',/^A [56]\d0 m de Peaje/.test(r.solo));
 }finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1);
})().catch(e=>{console.log('ERROR '+(e.stack||e));try{srv.close()}catch(x){}console.log(`\n${ok}/${n+1}`);process.exit(1)});
