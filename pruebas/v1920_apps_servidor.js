// 1.9.20: las apps (Android/iPhone y Windows/Mac) piden la dirección del servidor UNA sola vez, comprueban que es un servidor de
// Custodiapp instalado y después no se puede cambiar. Abre la pantalla de inicio de la app móvil (movil/www/index.html) en Chromium
// con un servidor simulado; revisa el programa de escritorio (escritorio/main.js). Uso: P=<raíz del proyecto> node pruebas/v1920_apps_servidor.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const pagina=fs.readFileSync(P+'/movil/www/index.html','utf8');
const srv=http.createServer((q,s)=>{const u=q.url;
  if(u.split('?')[0]==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(pagina);return}
  // «servidor bueno» (Custodiapp instalado), «otro» (una página cualquiera) y «sininstalar»
  if(u.startsWith('/bueno/api/index.php?r=estado')){s.writeHead(200,{'Content-Type':'application/json','Access-Control-Allow-Origin':'*'});s.end(JSON.stringify({ok:true,instalado:true,nombre:'Transportes Demo',version:'1.9.20'}));return}
  if(u.startsWith('/sininstalar/api/index.php?r=estado')){s.writeHead(200,{'Content-Type':'application/json'});s.end(JSON.stringify({ok:true,instalado:false,version:'1.9.20'}));return}
  if(u.startsWith('/otro/api/index.php?r=estado')){s.writeHead(200,{'Content-Type':'application/json'});s.end(JSON.stringify({ok:true,instalado:true}));return}
  if(u.startsWith('/bueno/')){s.writeHead(200,{'Content-Type':'text/html'});s.end('<title>App del servidor</title>');return}
  s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8078,'127.0.0.1',r));const b=await chromium.launch();
 try{const c=await b.newContext(),p=await c.newPage();const B='http://127.0.0.1:8078/';
  await p.goto(B);T('primera vez: pide la dirección del servidor',await p.isVisible('#u'));
  const prueba=async(dir)=>{await p.fill('#u',dir);await p.click('#b');await p.waitForTimeout(500);return (await p.textContent('#e')).trim()};
  let e=await prueba(B+'otro/');T('una página que no es Custodiapp se rechaza ('+e.slice(0,60)+'…)',/no es un servidor de Custodiapp/.test(e)&&p.url()===B);
  e=await prueba(B+'sininstalar/');T('un servidor sin instalar se rechaza',/no está instalado/.test(e)&&p.url()===B);
  await p.fill('#u',B+'bueno/');await p.click('#b');await p.waitForURL(B+'bueno/',{timeout:5000}).catch(()=>{});
  T('el servidor correcto se registra y abre la app',p.url()===B+'bueno/');
  await p.goto(B);await p.waitForURL(B+'bueno/',{timeout:5000}).catch(()=>{});T('la segunda vez ya no pregunta: abre directo el servidor registrado',p.url()===B+'bueno/');
  await p.goto(B+'?cambiar=1');await p.waitForURL(B+'bueno/',{timeout:5000}).catch(()=>{});T('no hay forma de cambiarlo (?cambiar ya no muestra el formulario)',p.url()===B+'bueno/');
  const m=fs.readFileSync(P+'/escritorio/main.js','utf8');
  T('escritorio: ya no existe «Cambiar servidor…» en el menú',!/Cambiar servidor/.test(m)&&/Servidor y conexión…/.test(m));
  T('escritorio: guardar la dirección solo funciona si aún no hay una',/rcc:guardar", async \(_e, url\) => \{ if \(servidor\(\)\) \{ abrir\(\); return false; \}/.test(m));
  T('escritorio: exige que responda como servidor de Custodiapp (versión)',/no es un servidor de Custodiapp/.test(m));
  T('escritorio: «Servidor y conexión» comprueba si está conectado',/Conectado" \+ \(j\.nombre/.test(m)&&/Sin conexión: el programa sigue funcionando/.test(m));
 }finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})().catch(e=>{console.log('ERROR '+(e.stack||e));try{srv.close()}catch(x){}console.log(`\n${ok}/${n+1}`);process.exit(1)});
