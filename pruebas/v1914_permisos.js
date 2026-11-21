// 1.9.14: ventana de permisos del GPS en segundo plano para custodios y choferes (app nativa). Comprueba qué pide en Android y en iPhone,
// que es obligatoria con un servicio en curso, que se cierra sola al quedar todo listo y que los botones llaman al complemento nativo
// (y, con un APK anterior sin los métodos nuevos, abren Ajustes). Uso: P=<raíz del proyecto> node pruebas/v1914_permisos.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{let chromium;try{({chromium}=require('playwright'))}catch(e){throw new Error('falta el paquete playwright')}
 await new Promise(r=>srv.listen(8091,'127.0.0.1',r));const b=await chromium.launch();
 try{const p=await b.newPage();const errs=[];p.on('pageerror',e=>errs.push(e.message));await p.goto('http://127.0.0.1:8091/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
  const r=await p.evaluate(async()=>{const st=__ev('st'),PERM=__ev('PERM'),out={},llam=[];st.config={marca:{nombre:'Empresa C.A'}};let obl=true;
   const fake=(viejo)=>({estadoPermisos:()=>Promise.resolve(PERM.e),pedirPermisos:()=>{llam.push('pedirPermisos');return Promise.resolve(Object.assign({},PERM.e,{ubicacion:true}))},
     pedirSegundoPlano:()=>{llam.push('pedirSegundoPlano');return viejo?Promise.reject({code:'UNIMPLEMENTED'}):Promise.resolve(Object.assign({},PERM.e,{siempre:true,android:34}))},
     pedirSiempre:()=>{llam.push('pedirSiempre');return viejo?Promise.reject({code:'UNIMPLEMENTED'}):Promise.resolve({})},ajustesApp:()=>{llam.push('ajustesApp');return Promise.resolve()},sinOptimizar:()=>{llam.push('sinOptimizar');return Promise.resolve()}});
   let plug=fake(false);window.__rg=()=>plug;__ev('gtRG=function(){return window.__rg()}');__ev('isEsc=function(){return true}');window.__obl=()=>obl;__ev('gtDebe=function(){return window.__obl()}');
   const H=()=>__ev('permModalHtml')(),txt=h=>h.replace(/<[^>]+>/g,' ').replace(/\s+/g,' ');
   PERM.e={ubicacion:true,siempre:false,bateria:false,notificaciones:true,sms:true,android:34};let h=H();
   out.and={hay:h.includes('pmodal'),siempre:h.includes('id="pmSiempre"')&&/Permitir todo el tiempo/.test(txt(h)),bat:h.includes('id="permBat"'),ubicOk:/Ubicación\s+Permita que la app use la ubicación\.\s+Listo/.test(txt(h)),luego:h.includes('pmLuego'),oblig:/obligatorios/.test(txt(h)),sala:/sala de control de Empresa C\.A/.test(txt(h))};
   obl=false;h=H();out.sinServ={luego:h.includes('pmLuego')};PERM.luego=1;out.sinServ.oculta=H()==='';PERM.luego=0;obl=true;
   PERM.e={ubicacion:true,siempre:false,ios:true,precisa:true};h=H();out.ios={siempre:h.includes('id="pmSiempre"')&&/«Siempre»/.test(txt(h)),bat:h.includes('permBat')};
   PERM.e={ubicacion:true,siempre:true,ios:true,precisa:false};h=H();out.ios.precisa=h.includes('pmodal')&&/Ubicación exacta/.test(txt(h));
   // botones (delegados como en la app)
   const AP=__ev('app');__ev('render=function(){}');const clic=async id=>{const bt=document.createElement('button');bt.id=id;AP.appendChild(bt);bt.click();bt.remove();await new Promise(r=>setTimeout(r,50))};
   PERM.e={ubicacion:false,siempre:false,bateria:false,android:34};await clic('pmUbic');await clic('pmSiempre');await clic('permBat');out.btn=llam.slice();
   llam.length=0;PERM.e={ubicacion:true,siempre:false,ios:true};await clic('pmSiempre');out.btnIos=llam.slice();
   llam.length=0;plug=fake(true);PERM.e={ubicacion:true,siempre:false,bateria:true,android:34};await clic('pmSiempre');await new Promise(r=>setTimeout(r,50));out.viejo=llam.slice();
   // todo listo: sin ventana y aviso «Listo» una sola vez
   const T0=[];const orig=__ev('toast');__ev('toast=function(m){window.__t=(window.__t||[]).concat([m])}');PERM.vio=1;PERM.listo=0;PERM.e={ubicacion:true,siempre:true,bateria:true,android:34};
   out.listo={vacia:H()==='',vacia2:H()===''};await new Promise(r=>setTimeout(r,30));out.listo.toasts=window.__t||[];
   return out});
  T('Android: falta «Permitir todo el tiempo» y batería → ventana con los dos botones',r.and.hay&&r.and.siempre&&r.and.bat);
  T('Android: el paso ya concedido (ubicación) se marca «Listo»',r.and.ubicOk);
  T('con servicio en curso la ventana es obligatoria (sin «Más tarde»)',!r.and.luego&&r.and.oblig);
  T('nombra a la sala de control de la empresa',r.and.sala);
  T('sin servicio en curso se puede dejar para más tarde y se oculta',r.sinServ.luego&&r.sinServ.oculta);
  T('iPhone: pide «Siempre» y no muestra batería',r.ios.siempre&&!r.ios.bat);
  T('iPhone: con «Siempre» pero sin ubicación exacta, lo pide',r.ios.precisa);
  T('Android: los botones llaman a pedirPermisos, pedirSegundoPlano y sinOptimizar ('+r.btn.join(', ')+')',['pedirPermisos','pedirSegundoPlano','sinOptimizar'].every(x=>r.btn.includes(x)));
  T('iPhone: el botón llama a pedirSiempre ('+r.btnIos.join(', ')+')',r.btnIos.includes('pedirSiempre'));
  T('APK anterior (sin el método nuevo): abre Ajustes ('+r.viejo.join(', ')+')',r.viejo.includes('ajustesApp'));
  T('todo concedido: sin ventana y un solo aviso «Listo» ('+r.listo.toasts.length+')',r.listo.vacia&&r.listo.vacia2&&r.listo.toasts.length===1&&/segundo plano/.test(r.listo.toasts[0]));
  T('sin errores de JavaScript',errs.length===0);
  const J=fs.readFileSync(P+'/movil/plugins/rcc-gps/android/src/main/java/com/custodiapp/gps/RccGpsPlugin.java','utf8'),S=fs.readFileSync(P+'/movil/plugins/rcc-gps/ios/Sources/RccGpsPlugin/RccGpsPlugin.swift','utf8'),W=fs.readFileSync(P+'/.github/workflows/instaladores.yml','utf8');
  T('complemento Android: permiso ACCESS_BACKGROUND_LOCATION y método pedirSegundoPlano',/alias = "background"[^)]*ACCESS_BACKGROUND_LOCATION/.test(J)&&/public void pedirSegundoPlano\(PluginCall call\)/.test(J));
  T('complemento iPhone: método pedirSiempre registrado',/CAPPluginMethod\(name: "pedirSiempre"/.test(S)&&/@objc func pedirSiempre/.test(S));
  T('compilación en GitHub: aplica los permisos nativos en Android e iPhone',(W.match(/node configurar-nativo\.js/g)||[]).length===2);
 }finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1);
})().catch(e=>{console.log('ERROR '+(e.stack||e));try{srv.close()}catch(x){}console.log(`\n${ok}/${n+1}`);process.exit(1)});
