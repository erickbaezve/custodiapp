// 1.9.25: paradas programadas en el formulario del servicio: una fila por parada con buscador, hora estimada y minutos permitidos;
// al guardar llevan sus coordenadas (del punto de control o la ciudad); el detalle muestra «✓ llegó», «pendiente» o «⚠ pasó del tiempo».
// Uso: P=<raíz del proyecto> node pruebas/v1925_paradas_ui.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8070,'127.0.0.1',r));const b=await chromium.launch();
 try{const p=await b.newPage();const errs=[];p.on('pageerror',e=>errs.push(e.message));await p.goto('http://127.0.0.1:8070/');await p.waitForFunction(()=>typeof window.__ev==='function');
  await p.evaluate(()=>{const st=__ev('st');st.catalog={puntos:[{nombre:'Peaje La Victoria',coords:'10.227000, -67.333000'}]};st.d.srv={paradasTxt:'Peaje La Victoria',precList:[],correos:[]};st.fsa={srv_Paradas:true};st.modal='srv';__ev('render')()});
  T('el formulario muestra una fila por parada con ubicación y minutos (1.9.88: sin hora)',await p.$$eval('.parrow',L=>L.length)===1&&!!await p.$('[data-parc="0"]')&&!await p.$('[data-parh="0"]'));
  if(!(await p.isVisible('#parAdd')))await p.click('[data-fsa="srv_Paradas"]');await p.click('#parAdd');await p.fill('[data-parn="1"]','Valencia (Carabobo)');await p.fill('[data-parc="0"]','10.25, -67.35');await p.fill('[data-parm="0"]','20');
  const r=await p.evaluate(()=>{const st=__ev('st'),r=st.d.srv,L=__ev('parLista')(r);return {txt:r.paradasTxt,L:JSON.parse(JSON.stringify(L)),c:__ev('parCoords')('Peaje La Victoria')}});
  T('agregar una parada la suma a la lista ('+r.txt.replace('\n',' | ')+')',r.txt==='Peaje La Victoria\nValencia (Carabobo)');
  T('ubicación y minutos permitidos quedan guardados en el borrador',r.L[0].ub==='10.25, -67.35'&&r.L[0].min==='20');
  T('la parada del catálogo trae sus coordenadas',r.c==='10.227000,-67.333000');
  await p.click('[data-pardel="1"]');T('quitar una parada la saca de la lista',await p.evaluate(()=>__ev('st').d.srv.paradasTxt)==='Peaje La Victoria');
  const h=await p.evaluate(()=>{const now=Date.now();const s={paradas:['A','B','C'],paradasP:[{n:'A',coords:'1,1',min:'20'},{n:'B',coords:'2,2',min:'60'},{n:'C',coords:''}],paradasEst:[{llego:now-45*6e4,salio:now-5*6e4},{llego:now-10*6e4}]};document.body.innerHTML=__ev('parEstadoHtml')(s);return [...document.querySelectorAll('.parst li')].map(x=>x.className+'|'+x.textContent)});
  T('detalle: pasó del tiempo permitido (40 de 20 min)',/^exc\|.*pasó del tiempo permitido/.test(h[0]));
  T('detalle: en la parada, dentro del tiempo',/^ok\|.*en la parada · 10 min/.test(h[1]));
  T('detalle: sin coordenadas lo dice',/sin coordenadas/.test(h[2]));
  T('sin errores de JavaScript'+(errs[0]?' ('+errs[0]+')':''),errs.length===0);
 }finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})().catch(e=>{console.log('ERROR '+(e.stack||e));try{srv.close()}catch(x){}console.log(`\n${ok}/${n+1}`);process.exit(1)});
