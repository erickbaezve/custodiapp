// 1.9.33: cuando el servicio lleva dos custodios, salen los dos en todo: mensaje para compartir (WhatsApp), Telegram, correo del
// reporte, informe y cumplido en PDF, tarjeta, mapa, lista de entregados, línea de tiempo, Excel, buscadores, enlace público de
// seguimiento y correo que envía el servidor. Uso: S=<servidor de pruebas> P=<proyecto> node pruebas/v1933_dos_custodios.js
const fs=require('fs'),http=require('http'),path=require('path'),{execFileSync}=require('child_process');
const P=process.env.P||path.resolve(__dirname,'..');const S=process.env.S||require('./_entrar').S;
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';require_once 'lib/docs.php';"+c]).toString();
const X='d'+(Date.now()%100000),TK='ab'+require('crypto').randomBytes(12).toString('hex');
const SV={id:'s'+X,numero:'DC-'+X,cliente:'Cliente Dos',estado:'ruta',origen:'Caracas (Distrito Capital)',destino:'Valencia (Carabobo)',placa:'DC1',inicioRuta:new Date().toISOString(),actualizado:new Date().toISOString(),creado:new Date().toISOString(),ubicacion:'Peaje',
  conductor:{nombre:'Chofer Uno',tel:'0414'},escolta:{escId:'e1',nombre:'Ana Primera',tel:'0424-111',armado:true,tipoVeh:'moto',vehiculo:'MOT1',cedula:'111'},escolta2:{escId:'e2',nombre:'Luis Segundo',tel:'0424-222',tipoVeh:'carro',vehiculo:'CAR2',cedula:'222'},tokenPublico:TK,correos:[{correo:'c@x.com',activo:true}]};
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8084,'127.0.0.1',r));const b=await chromium.launch();
 try{
  const p=await b.newPage();const errs=[];p.on('pageerror',e=>errs.push(e.message));await p.goto('http://127.0.0.1:8084/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  const r=await p.evaluate(sv=>{const st=__ev('st');st.fase='app';st.uid='u1';st.perfil={rol:'admin'};st.isOwner=true;st.servicios=[sv];st.config={marca:{}};
    const rep={t:new Date().toISOString(),ubicacion:'Peaje',estado:'ruta',novedadTipo:'Sin novedad',porNombre:'Op'};const ev=__ev,o={};
    o.share=ev('shareTxt')(sv,rep);o.tg1=ev('tgHtml')(sv,rep,true);o.tg2=ev('tgHtml')(sv,rep,false);
    try{o.inf=ev('informeHtml')(sv,[rep])}catch(e){o.inf='ERR '+e.message}
    try{o.cum=ev('cumplidoHtml')(Object.assign({},sv,{estado:'entregado',entregadoEn:rep.t}),[Object.assign({},rep,{estado:'entregado',recibeNombre:'X'})])}catch(e){o.cum='ERR '+e.message}
    try{o.card=ev('idCard')(sv)}catch(e){o.card='ERR '+e.message}
    try{o.mapa=ev('mapaSelHtml')(sv)}catch(e){o.mapa='ERR '+e.message}
    try{o.entl=JSON.stringify(ev('entlFila')({c:sv,t:rep.t}))}catch(e){o.entl='ERR '+e.message}
    o.svs=ev('svsDe')('e2').length;return o},SV);
  const dos=t=>String(t).indexOf('Ana Primera')>=0&&String(t).indexOf('Luis Segundo')>=0;
  T('mensaje para compartir (WhatsApp): los dos custodios',dos(r.share)&&r.share.indexOf('Custodios:')>=0);
  T('Telegram (primer reporte y siguientes): los dos',dos(r.tg1)&&dos(r.tg2));
  T('informe del servicio (PDF): Custodio y Custodio 2',dos(r.inf)&&r.inf.indexOf('Custodio 2')>=0);
  T('cumplido de entrega (PDF): los dos',dos(r.cum)&&r.cum.indexOf('Custodio 2')>=0);
  T('tarjeta del servicio y mapa: los dos',dos(r.card)&&dos(r.mapa));
  T('lista de entregados: los dos',dos(r.entl));
  T('el custodio 2 ve el servicio entre los suyos (chat de la sala)',r.svs===1);
  // correo del reporte (el que arma la app)
  const mail=await p.evaluate(sv=>{const st=__ev('st');window.MAIL=null;st.mcp={callTool:(a,b,args)=>{window.MAIL=args;return Promise.resolve({})}};
    st.db={collection:()=>({orderBy:()=>({limit:()=>({get:()=>Promise.resolve({docs:[]})})})})};
    return __ev('enviarCorreo')(sv,{t:new Date().toISOString(),ubicacion:'Peaje',estado:'ruta',novedadTipo:'Sin novedad',porNombre:'Op'}).then(()=>window.MAIL).catch(e=>({err:String(e)}))},SV);
  T('correo del reporte (texto y HTML): los dos custodios, uno por línea',mail&&dos(mail.body)&&dos(mail.htmlBody)&&/Ana Primera<\/b>[\s\S]*?<br><b[^>]*>Luis Segundo/.test(mail.htmlBody||''));
  // detalle con dos fichas de custodio
  const det=await p.evaluate(sv=>{const st=__ev('st');st.sel=sv.id;st.view='sala';try{__ev('render')()}catch(e){}return document.body.innerText},SV);
  // búsqueda
  const bus=await p.evaluate(()=>__ev('srvMatch')(__ev('st').servicios[0],'Luis Segundo'));
  T('el buscador encuentra el servicio por el custodio 2',!!bus);
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
  // enlace público de seguimiento (servidor real)
  php("db()->beginTransaction();doc_put('servicios/s"+X+"',json_decode('"+JSON.stringify(SV).replace(/'/g,"\\'")+"',true),'test');db()->commit();");
  const pg=await b.newPage();await pg.goto('http://localhost:8095/seguimiento.html?t='+TK);await pg.waitForFunction(()=>document.body.innerText.indexOf('Chofer Uno')>=0,null,{timeout:15000}).catch(()=>{});
  const pub=await pg.evaluate(()=>document.body.innerText);
  T('enlace público de seguimiento: «Custodios» con los dos',dos(pub)&&/Custodios|Escorts|Escoltas/i.test(pub));
  // correo que envía el servidor (aprobación por Telegram)
  const body=php("require_once 'lib/tg_sala.php';$a=tgs_correo_args('s"+X+"',doc_get('servicios/s"+X+"'),['t'=>gmdate('c'),'estado'=>'ruta','novedadTipo'=>'Sin novedad','ubicacion'=>'Peaje','coords'=>'']);echo is_array($a)?$a['body'].'|||'.$a['telegramHtml']:'';");
  T('correo y Telegram que envía el servidor: «Custodios» con los dos',dos(body.split('|||')[0])&&/Custodios: Ana Primera[^\n]*Luis Segundo/.test(body) /* 1.9.58: mismo formato que la app (Nombre · Armado / Nombre · …) */&&dos(body.split('|||')[1]||''));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{try{php("q(\"DELETE FROM docs WHERE path LIKE '%"+X+"%'\");");}catch(e){}await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
