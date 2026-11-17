// 1.9.15: (1) Excel con encabezado de la empresa, franja CONFIDENCIAL, «Generado el … por <nombre> (<rol>)», logo y autor en las propiedades;
// (2) cierre de sesión por inactividad (solo coordinadores, operadores y visitantes, nunca custodios ni choferes);
// (3) direcciones: se guardan en el equipo, se espera entre consultas y se puede usar LocationIQ con clave.
// Abre el código fuente (app/rastreo.html) en Chromium. Uso: P=<raíz del proyecto> node pruebas/v1915_excel_sesion.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
// lee un ZIP sin compresión (como lo arma la app) y devuelve {ruta: texto}
function unzip(buf){const out={};let i=0;while(i+30<=buf.length&&buf.readUInt32LE(i)===0x04034b50){const m=buf.readUInt16LE(i+8),cs=buf.readUInt32LE(i+18),nl=buf.readUInt16LE(i+26),el=buf.readUInt16LE(i+28),nm=buf.slice(i+30,i+30+nl).toString('utf8'),d=buf.slice(i+30+nl+el,i+30+nl+el+cs);out[nm]={m,d};i+=30+nl+el+cs}return out}
(async()=>{let chromium;try{({chromium}=require('playwright'))}catch(e){throw new Error('falta el paquete playwright')}
 await new Promise(r=>srv.listen(8088,'127.0.0.1',r));const b=await chromium.launch();
 try{const p=await b.newPage();const errs=[];p.on('pageerror',e=>errs.push(e.message));await p.goto('http://127.0.0.1:8088/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  const r=await p.evaluate(async()=>{const st=__ev('st'),out={};st.config={marca:{nombre:'Empresa C.A',rif:'J-20474895-7',colores:{bar:'#16202b'}},seguridad:{}};st.perfil={rol:'operador',nombre:'Ana Pérez'};st.logged=true;
    const c=document.createElement('canvas');c.width=200;c.height=72;c.getContext('2d').fillRect(0,0,200,72);
    const SH=[{name:'Servicios',rows:[['Guía','Km'],['EJ-1',710]],widths:[14,8]},{name:'Gráfico',rows:[['Cliente','N'],['A',3],['B',1],['C',2]],chart:{titulo:'Por cliente',cat:0,val:1}}];
    out.xlsx=Array.from(__ev('xlsxPro')(SH,{bar:'#16202b',empresa:'Empresa C.A',titulo:'Prueba',logo:{d:__ev('pdfBytes')(c.toDataURL('image/png')),w:200,h:72}}));
    out.xlsxSin=Array.from(__ev('xlsxPro')(SH,{bar:'#16202b',empresa:'Empresa C.A',titulo:'Prueba',logo:null}));
    // inactividad
    const llam=[];window.claude={logout:()=>llam.push('logout')};__ev('SA=function(){return true}');__ev('render=function(){}');const INACT=__ev('INACT');
    st.config.seguridad={inactividadMin:15};INACT.t=Date.now()-16*60000;__ev('inactRevisar')();out.cierra=llam.length===1;
    INACT.t=Date.now()-5*60000;__ev('inactRevisar')();out.noAntes=llam.length===1;
    st.perfil={rol:'escolta',nombre:'Custodio',escoltaId:'e1'};INACT.t=Date.now()-60*60000;__ev('inactRevisar')();out.escolta=llam.length===1;
    st.perfil={rol:'operador',nombre:'Ana'};st.config.seguridad={inactividadMin:0};INACT.t=Date.now()-600*60000;__ev('inactRevisar')();out.apagado=llam.length===1;
    // direcciones
    const urls=[];window.fetch=(u)=>{urls.push({u:String(u),t:Date.now()});return Promise.resolve({json:()=>Promise.resolve({address:{road:'Calle 1',town:'Pueblo'}})})};
    try{localStorage.removeItem('rcc_geo')}catch(e){}const V=ll=>new Promise(ok=>__ev('viaCercana')(ll,ok));
    const a1=await V([7.1,-72.1]),a2=await V([7.10001,-72.10001]),a3=await V([7.2,-72.2]);out.geo={a1,a2,a3,n:urls.length,espera:urls.length>1?urls[1].t-urls[0].t:0,osm:/nominatim\.openstreetmap\.org/.test(urls[0].u)};
    st.config.marca.geoProv='locationiq';st.config.marca.geoKey='pk.prueba';await V([7.3,-72.3]);out.geo.liq=/locationiq\.com\/v1\/reverse\?key=pk\.prueba/.test(urls[urls.length-1].u);
    return out});
  const z=unzip(Buffer.from(r.xlsx)),s1=z['xl/worksheets/sheet1.xml'].d.toString(),core=z['docProps/core.xml'].d.toString(),ct=z['[Content_Types].xml'].d.toString();
  T('Excel: encabezado con la empresa y su RIF',s1.includes('Empresa C.A · J-20474895-7'));
  T('Excel: franja CONFIDENCIAL en la hoja de datos',s1.includes('CONFIDENCIAL · Uso interno de Empresa C.A.'));
  T('Excel: «Generado el … por Ana Pérez (Operador)»',/Generado el \d{2}\/\d{2}\/\d{4}[^<]* por Ana Pérez \(Operador\)\./.test(s1));
  T('Excel: logo incluido y enlazado a la hoja de datos',!!z['xl/media/logo.png']&&z['xl/media/logo.png'].d.slice(1,4).toString()==='PNG'&&!!z['xl/drawings/drawingL1.xml']&&s1.includes('<drawing r:id="rId1"/>')&&ct.includes('image/png'));
  T('Excel: la hoja con gráfico conserva su gráfico y no lleva encabezado',!!z['xl/charts/chart1.xml']&&!z['xl/worksheets/sheet2.xml'].d.toString().includes('CONFIDENCIAL ·'));
  T('Excel: autor y palabra clave Confidencial en las propiedades',core.includes('<dc:creator>Ana Pérez (Operador)</dc:creator>')&&core.includes('<cp:keywords>Confidencial</cp:keywords>'));
  T('Excel: pie de página de impresión con quién lo generó',s1.includes('&amp;LGenerado el'));
  const ok1=Object.keys(z).filter(k=>k.endsWith('.xml')||k.endsWith('.rels')).every(k=>{const t=z[k].d.toString();return t.startsWith('<?xml')&&(t.match(/</g)||[]).length===(t.match(/>/g)||[]).length});
  T('Excel: todas las partes XML están completas',ok1);
  const z2=unzip(Buffer.from(r.xlsxSin));T('Excel sin logo: se genera igual, sin imagen',!z2['xl/media/logo.png']&&z2['xl/worksheets/sheet1.xml'].d.toString().includes('CONFIDENCIAL'));
  T('inactividad: tras 16 min sin uso (límite 15) se cierra la sesión',r.cierra);
  T('inactividad: a los 5 min no se cierra',r.noAntes);
  T('inactividad: nunca cierra la sesión de un custodio o chofer',r.escolta);
  T('inactividad: «No cerrar» no cierra',r.apagado);
  T('direcciones: dirección exacta y una sola consulta para el mismo punto ('+r.geo.n+' consultas para 3 pedidos, 2 lugares)',r.geo.a1==='Calle 1, Pueblo'&&r.geo.a2===r.geo.a1&&r.geo.n===2);
  T('direcciones: espera 1 s entre consultas a OpenStreetMap ('+r.geo.espera+' ms)',r.geo.osm&&r.geo.espera>=1000);
  T('direcciones: con clave usa LocationIQ',r.geo.liq);
  const ht=fs.readFileSync(P+'/servidor/.htaccess','utf8'),hd=fs.readFileSync(P+'/docs/HARDENING.md','utf8'),cs=x=>(x.match(/connect-src[^;]*/)||[''])[0];
  T('la política de seguridad (CSP) permite LocationIQ en Apache y en la guía de nginx',cs(ht).includes('https://us1.locationiq.com')&&cs(hd).includes('https://us1.locationiq.com'));
  T('sin errores de JavaScript',errs.length===0);
 }finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1);
})().catch(e=>{console.log('ERROR '+(e.stack||e));try{srv.close()}catch(x){}console.log(`\n${ok}/${n+1}`);process.exit(1)});
