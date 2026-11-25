// 1.9.78: link público y ejemplo del panel en modo claro y oscuro. El link público (clásico, A, B) sigue el tema del teléfono o del
// computador; el C siempre es oscuro. En oscuro el fondo es oscuro, el texto claro y legible, y el código de barras sigue sobre blanco.
// En el panel «Diseño de correos y documentos», el ejemplo del correo se puede ver en Claro u Oscuro.
// Uso: P=<proyecto> node pruebas/v1978_modo_oscuro.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const TIPOS={html:'text/html; charset=utf-8',js:'application/javascript',css:'text/css',svg:'image/svg+xml',png:'image/png'};
const srv=http.createServer((q,s)=>{const u=decodeURIComponent(q.url.split('?')[0]);
  if(u==='/app/'){s.writeHead(200,{'Content-Type':TIPOS.html});s.end('<!doctype html>'+fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={'));return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(!f.startsWith(path.join(P,'servidor'))||!fs.existsSync(f)||fs.statSync(f).isDirectory()){s.writeHead(404);s.end('');return}
  s.writeHead(200,{'Content-Type':TIPOS[f.split('.').pop()]||'application/octet-stream'});s.end(fs.readFileSync(f))});
const lum=c=>{const m=c.match(/\d+(\.\d+)?/g).map(Number).slice(0,3).map(v=>{v/=255;return v<=.03928?v/12.92:Math.pow((v+.055)/1.055,2.4)});return .2126*m[0]+.7152*m[1]+.0722*m[2]};
const con=(a,b)=>{const x=lum(a),y=lum(b);return(Math.max(x,y)+.05)/(Math.min(x,y)+.05)};
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(0,'127.0.0.1',r));const b=await chromium.launch();const errs=[];const U='http://127.0.0.1:'+srv.address().port;
 try{
  for(const cs of ['light','dark'])for(const t of ['clasico','A','B','C']){
   const p=await b.newPage({viewport:{width:390,height:900},locale:'es-ES',colorScheme:cs});p.on('pageerror',e=>errs.push(t+': '+e.message));await p.route(/openstreetmap|osrm|tile|unpkg|cdnjs/,r=>r.abort());
   await p.goto(U+'/seguimiento.html?ejemplo='+t+(t==='B'?'&fin=1':''));await p.waitForTimeout(600);
   const r=await p.evaluate(()=>{const bg=getComputedStyle(document.body).backgroundColor,card=document.querySelector('.card'),cb=card?getComputedStyle(card):null;
     const bar=document.querySelector('.n-barras,.gbl');return{bg,cardBg:cb&&cb.backgroundColor,cardTx:cb&&cb.color,bar:bar?getComputedStyle(bar).backgroundColor:null,osc:document.body.classList.contains('n-oscuro'),ancho:document.documentElement.scrollWidth-innerWidth}});
   const oscuro=cs==='dark'||t==='C';
   T(`link ${t} con tema ${cs}: fondo ${oscuro?'oscuro':'claro'} (${r.bg})`,oscuro?lum(r.bg)<.05:lum(r.bg)>.7);
   T(`link ${t} con tema ${cs}: texto de las tarjetas legible (contraste ${con(r.cardTx,r.cardBg).toFixed(1)})`,con(r.cardTx,r.cardBg)>=7);
   if(oscuro)T(`link ${t} en oscuro: el código de barras sigue sobre blanco`,!!r.bar&&lum(r.bar)>.9);
   T(`link ${t} con tema ${cs}: no se sale de la pantalla`,r.ancho<=1);
   await p.close()}
  // panel: el ejemplo del correo en Claro u Oscuro
  const p=await b.newPage({viewport:{width:1280,height:900},locale:'es-ES'});p.on('pageerror',e=>errs.push('app: '+e.message));await p.route(/cdnjs|tile|openstreetmap|osrm|google/,r=>r.abort());
  await p.goto(U+'/app/');await p.waitForFunction(()=>typeof window.__ev==='function');
  const r=await p.evaluate(()=>{const st=__ev('st');st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u1';st.srvOk=true;st.perfil={rol:'admin',nombre:'Coord'};st.isOwner=true;st.canEdit=true;st.config={marca:{nombre:'Empresa'}};
    st.db={doc:()=>({set:()=>Promise.resolve(),get:()=>Promise.resolve({exists:false,data:()=>({})}),onSnapshot:()=>()=>{}}),collection:()=>{const q={where:()=>q,orderBy:()=>q,limit:()=>q,get:()=>Promise.resolve({docs:[]}),onSnapshot:()=>()=>{}};return q}};
    const html='<meta name="color-scheme" content="light dark"><style data-oscuro="1">@media (prefers-color-scheme:dark){.dkb0{background:#16202b!important}}</style><div class="dkb0" style="background:#ffffff">x</div>';
    st.view='documentos';st.docsVista={k:'nov',w:'',html:html};st.docsTema='claro';__ev('render')(true);
    return new Promise(res=>setTimeout(()=>{const m=document.getElementById('docModal'),btn=m&&[...m.querySelectorAll('[data-doctema]')].map(x=>x.textContent),f1=m&&m.querySelector('iframe').getAttribute('srcdoc');
      m.querySelector('[data-doctema="oscuro"]').click();setTimeout(()=>{const f2=document.getElementById('docModal').querySelector('iframe').getAttribute('srcdoc');
        st.docsVista={k:'pdfr',w:'',html:'<p>x</p>'};__ev('render')(true);setTimeout(()=>{const pdf=document.getElementById('docModal').innerText;res({btn,claro:/prefers-color-scheme:dark/.test(f1),oscuro:/@media all\{/.test(f2),pdf:/siempre van en claro/.test(pdf)})},30)},30)},30))});
  T('panel: el ejemplo del correo tiene botones Claro y Oscuro',JSON.stringify(r.btn)==='["Claro","Oscuro"]');
  T('panel: en Claro el correo queda como sale; en Oscuro se ven las reglas del tema oscuro',r.claro&&r.oscuro);
  T('panel: el ejemplo del PDF explica que el papel siempre va en claro',r.pdf);
  await p.close();
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
