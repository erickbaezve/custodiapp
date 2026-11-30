// 1.9.108 (pedido del dueño): fichas en PDF de custodios, choferes y camiones con el formato nuevo (cabecera de la empresa, franja, perfil con foto,
// tarjetas de datos, vencimientos con color y fotos a 2 columnas). Uso: P=<raíz> node pruebas/v19108_fichas_pdf.js [carpeta para la captura]
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8077,'127.0.0.1',r));const b=await chromium.launch();
 try{const p=await b.newPage({viewport:{width:794,height:1123}});await p.goto('http://127.0.0.1:8077/');await p.waitForFunction(()=>typeof window.__ev==='function');
  const r=await p.evaluate(()=>{const st=__ev('st');st.config={marca:{nombre:'Custodias del Llano',rif:'J-1234',tel:'+57 300'}};let cap=null;
   window.__cap=null;__ev('pdfGuardar=function(h,nom){window.__cap={h:h,nom:nom}}');
   st.escoltas=[{id:'e1',nombre:'Billy Loaiza',docTipo:'CC',cedula:'1090',tel:'300 111',armado:true,tipoVeh:'moto',vehiculo:'ABC12D',licVence:'2020-01-01',soatVence:'2099-01-01'}];
   st.camiones=[{id:'k1',placa:'AA126BA',marca:'Iveco',modelo:'Stralis',soatVence:'2099-01-01',activo:false}];
   __ev('perfilPdf')('esc|e1');const e=window.__cap;__ev('perfilPdf')('cam|k1');const c=window.__cap;document.body.innerHTML='<div style="padding:32px 40px;max-width:712px">'+e.h+'</div>';return {e,c}});
  T('ficha de custodio con el formato nuevo: franja, nombre, documento y tarjetas',/FICHA DE CUSTODIO/.test(r.e.h)&&/Billy Loaiza/.test(r.e.h)&&/CC 1090/.test(r.e.h)&&/>Datos</.test(r.e.h)&&/>Vencimientos</.test(r.e.h)&&/Custodias del Llano/.test(r.e.h)&&r.e.nom==='Custodio_Billy_Loaiza.pdf');
  T('vencida en rojo y vigente en verde',/#fbe4e2;color:#8c1d17[^>]*>2020-01-01/.test(r.e.h)&&/#dff3e5;color:#14532d[^>]*>2099-01-01/.test(r.e.h));
  T('ficha de camión con su foto de perfil (iniciales si no hay), placa y «No disponible»',/FICHA DE CAMIÓN/.test(r.c.h)&&/AA126BA/.test(r.c.h)&&/Iveco Stralis/.test(r.c.h)&&/No disponible/.test(r.c.h)&&r.c.nom==='Camion_AA126BA.pdf');
  if(process.argv[2])await p.screenshot({path:process.argv[2]+'/ficha.png',fullPage:true});
 }catch(e){console.error(e);T('sin errores',false)}finally{await b.close();srv.close()}
 console.log('\n'+ok+'/'+n);process.exit(ok===n?0:1)})();
