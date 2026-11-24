// 1.9.39: Integraciones → WhatsApp con WuzAPI, Evolution API y Baileys API: campos de cada uno, guardar (dirección,
// instancia y clave cifrada aparte) y la ayuda de instalación. Uso: P=<proyecto> node pruebas/v1939_ui.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8087,'127.0.0.1',r));const b=await chromium.launch();
 try{const p=await b.newPage({viewport:{width:390,height:844}});const errs=[];p.on('pageerror',e=>errs.push(e.message));await p.goto('http://127.0.0.1:8087/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  const r=await p.evaluate(()=>{const ev=__ev,st=ev('st');st.msj={sms_hoy:0,sms_tope:150,wuz_clave:true,gw_webhook:'https://x/api/index.php?r=gw_webhook&p=wuzapi&k=abc'};
    const W={proveedor:'wuzapi',plantillas:{}},o={};st.d.msj={sms:{},wa:W};
    o.wuz=ev('msjFS')();W.proveedor='evolution';st.owa={estado:'qr_ready',qr:'data:image/png;base64,AAAA',codigo:'WZYEH1YY'};o.evo=ev('msjFS')();W.proveedor='baileys';st.owa={webhook_manual:'https://x/?r=gw_webhook&p=baileys&k=zz'};o.bly=ev('msjFS')();W.proveedor='meta';st.owa=null;o.meta=ev('msjFS')();
    // guardar con Evolution
    W.proveedor='evolution';const box=document.createElement('div');box.innerHTML=ev('msjFS')();document.body.appendChild(box);
    document.getElementById('gw_url').value='http://127.0.0.1:8080/';document.getElementById('gw_ins').value='mi instancia!';document.getElementById('gw_cla').value='EVO-KEY-123456';
    let enviado=null,guardado=null;window.claude={standalone:true};st.config={};st.db={doc:()=>({set:x=>{guardado=x;return Promise.resolve()}})};ev('llamarAPI=function(r,b){enviado=[r,b];return Promise.resolve({ok:true})}');
    ev('msjGuardar')();return new Promise(res=>setTimeout(()=>res({o,guardado,enviado:ev('enviado')}),300))});
  const {o,guardado,enviado}=r;
  T('el selector ofrece Meta, OpenWA, WuzAPI, Evolution API y Baileys API en cuadrícula (cabe en el celular)',/class="seg waprov"/.test(o.meta)&&['meta','openwa','wuzapi','evolution','baileys'].every(k=>o.meta.includes('data-waprov="'+k+'"')));
  T('WuzAPI: dirección, token del usuario (guardado) y webhook secreto; sin instancia',/Token del usuario de WuzAPI/.test(o.wuz)&&/Guardada \(cifrada\)/.test(o.wuz)&&o.wuz.includes('p=wuzapi&amp;k=abc')&&!/id="gw_ins"/.test(o.wuz)&&/asternic\/wuzapi/.test(o.wuz));
  T('WuzAPI no muestra los campos de Meta (Phone Number ID, nombres de plantillas)',!/wa_pid/.test(o.wuz)&&!/Nombre de la plantilla/.test(o.wuz));
  T('Evolution: clave apikey, nombre de instancia, QR y código para vincular con el número',/apikey/.test(o.evo)&&/id="gw_ins"/.test(o.evo)&&/data:image\/png;base64,AAAA/.test(o.evo)&&/WZYEH1YY/.test(o.evo));
  T('Baileys API: advierte que el proyecto está archivado y muestra la dirección para URL_WEBHOOK',/archivado/.test(o.bly)&&/URL_WEBHOOK/.test(o.bly)&&o.bly.includes('p=baileys&amp;k=zz'));
  const w=((guardado||{}).mensajeria||{}).whatsapp||{};
  T('guardar Evolution: dirección sin barra final e instancia limpia',w.proveedor==='evolution'&&w.evo_url==='http://127.0.0.1:8080'&&w.evo_instancia==='miinstancia');
  T('la clave va aparte al servidor (evo_clave), no en la configuración',!!enviado&&enviado[0]==='mensajeria'&&enviado[1].evo_clave==='EVO-KEY-123456'&&!JSON.stringify(guardado).includes('EVO-KEY'));
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
