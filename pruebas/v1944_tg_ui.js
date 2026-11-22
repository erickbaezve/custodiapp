// 1.9.44: pantalla de la cuenta de Telegram: Integraciones (pasos de conexión según el estado), bandeja de chats, grupos y
// canales, chat con quien escribe en el grupo, texto de los chats escapado (sin inyectar código), botón desde el servicio y
// celular sin desborde. Uso: P=<proyecto> node pruebas/v1944_tg_ui.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8082,'127.0.0.1',r));const b=await chromium.launch();
 try{const p=await b.newPage({viewport:{width:390,height:844}});const errs=[];p.on('pageerror',e=>errs.push(e.message));await p.goto('http://127.0.0.1:8082/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  const r=await p.evaluate(()=>{const ev=__ev,st=ev('st'),o={};st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u1';st.perfil={rol:'admin'};st.isOwner=true;st.canEdit=true;
    o.integ=ev('INTEG').some(x=>x[0]==='tgcuenta');
    st.tguE={estado:'sin_sesion',cfg:{url:'http://127.0.0.1:9503',activo:true},clave:false};st.d.tguc=null;st.tguEL=0;o.s1=ev('tguIntegHtml')();
    st.tguE={estado:'esperando_clave',cfg:{}};st.d.tgul={pista:'perro'};o.s2=ev('tguIntegHtml')();
    st.tguE={estado:'conectado',cfg:{},cuenta:{nombre:'Sala Demo',usuario:'sala_demo',telefono:'584141112233'},webhook:'https://x/api/index.php?r=tgu_webhook&k=abcdef0123',hoy_nuevos:3};o.s3=ev('tguIntegHtml')();
    st.config={mensajeria:{tgu:{activo:true}}};o.menu=ev('menuHtml')('Coordinador');
    st.tguD={listo:true,chats:[{peer:'777',tipo:'persona',titulo:'Ana Cliente',usuario:'anacliente',ultimo:Date.now(),no_leidos:2,resumen:'¿Ya salió?'},{peer:'-1004242',tipo:'grupo',titulo:'Custodios Zona Centro',ultimo:Date.now()-60000,no_leidos:0,resumen:'Luis: Salimos'},{peer:'-1009',tipo:'canal',titulo:'<img src=x onerror=alert(1)>',ultimo:0,no_leidos:0,resumen:'<script>alert(2)</script>'}]};
    st.view='tgcuenta';st.tguSel='-1004242';st.tguC={chat:{peer:'-1004242',tipo:'grupo',titulo:'Custodios Zona Centro'},mensajes:[{msg_id:1,dir:'in',tipo:'texto',texto:'<b onclick=alert(3)>hola</b>',t:Date.now()-5000,de:'Luis Custodio'},{msg_id:2,dir:'in',tipo:'ubicacion',texto:'📍 10.162, -67.998 · https://maps.google.com/?q=10.162,-67.998',t:Date.now()-4000,de:'Luis Custodio'},{msg_id:3,dir:'out',tipo:'texto',texto:'Recibido',t:Date.now(),autor_nombre:'Oper Uno'}]};
    ev('render')(true);const sec=document.querySelector('section.tgu');o.html=sec?sec.innerHTML:'';o.desb=document.documentElement.scrollWidth>innerWidth+1;o.badge=ev('tguNoLeidos')();
    o.xss=!!document.querySelector('section.tgu img[onerror], section.tgu script, section.tgu b[onclick]');
    st.servicios=[{id:'s1',numero:'GV-1',estado:'ruta',cliente:'C',origen:'Valencia',destino:'Caracas'}];st.selId='s1';st.selRep=[];ev('tguDesdeServicio')('s1');o.pre=(st.d.tgu||{}).pre||'';o.vista=st.view;o.filtro=st.tguF;
    return o});
  T('Integraciones tiene «Telegram: cuenta normal»',r.integ);
  T('sin sesión: dirección, usuario y clave, y «Pedir código» con el número',/id="tgu_url"/.test(r.s1)&&/id="tgu_cl"/.test(r.s1)&&/Pedir código/.test(r.s1)&&/my\.telegram\.org/.test(r.s1)&&/TelegramApiServer/.test(r.s1));
  T('dos pasos: pide la contraseña (campo oculto) y muestra la pista',/Contraseña de dos pasos \(pista: perro\)/.test(r.s2)&&/id="tgu_lv" data-d="tgul.valor" type="password"/.test(r.s2));
  T('conectada: cuenta, personas nuevas de hoy y la clave del webhook oculta',/Sala Demo/.test(r.s3)&&/@sala_demo/.test(r.s3)&&/personas nuevas hoy: 3/.test(r.s3)&&/k=•••/.test(r.s3)&&!/abcdef0123/.test(r.s3));
  T('el menú muestra «Telegram (cuenta)» cuando está activa',/data-go="tgcuenta"/.test(r.menu));
  T('bandeja: filtros Todos, Personas, Grupos, Canales y Sin leer',['todos','personas','grupos','canales','no_leidos'].every(k=>r.html.includes('data-tguf="'+k+'"')));
  T('chats con su tipo (👤 👥 📢) y los sin leer',/👤 Ana Cliente/.test(r.html)&&/👥 Custodios Zona Centro/.test(r.html)&&/class="badge">2</.test(r.html)&&r.badge===2);
  T('en el grupo se ve quién escribió y la ubicación con su enlace al mapa',/<b>Luis Custodio<\/b>/.test(r.html)&&/href="https:\/\/maps\.google\.com\/\?q=10\.162,-67\.998"/.test(r.html));
  T('el texto que llega de Telegram no puede inyectar código (se muestra escapado)',!r.xss&&/&lt;img src=x onerror=alert\(1\)&gt;/.test(r.html));
  T('en el celular nada se sale de la pantalla',!r.desb);
  T('desde el servicio: abre la bandeja en «Grupos» con el resumen listo para enviar',r.vista==='tgcuenta'&&r.filtro==='grupos'&&/GV-1/.test(r.pre));
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
