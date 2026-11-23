// 1.9.41: en el detalle, la guía y su código de barras van en el mismo bloque (franja blanca debajo del número) y el precinto
// dice «Precinto». Sin desborde en celular, tablet y computador, claro y oscuro. Uso: P=<proyecto> node pruebas/v1941_guia_bloque.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8085,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{for(const [w,h,tema] of [[360,740,'light'],[390,844,'dark'],[768,1024,'light'],[1024,768,'dark'],[1440,900,'light']]){
   const p=await b.newPage({viewport:{width:w,height:h},colorScheme:tema});p.on('pageerror',e=>errs.push(e.message));await p.goto('http://127.0.0.1:8085/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});
   const r=await p.evaluate(()=>{const st=__ev('st');st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u1';st.perfil={rol:'admin'};st.isOwner=true;st.canEdit=true;
     st.servicios=[{id:'s1',numero:'ADV-261118-001',estado:'ruta',cliente:'Aceites del Valle',origen:'Villa Del Rosario',destino:'San Antonio del Tachira',placa:'P1',precintos:['204748949','204748950'],inicioRuta:new Date().toISOString(),conductor:{nombre:'X'},escolta:{nombre:'Y'}}];st.selId='s1';st.view='detalle';st.selRep=[];__ev('render')(true);
     const g=document.querySelector('.dh2 .gbloque'),gu=g&&g.querySelector('.guia'),br=g&&g.querySelector('.dbarras'),sv=br&&br.querySelector('svg'),d=document.querySelector('.dh2'),pr=[...document.querySelectorAll('.dh2 .seal.big')];
     const gb=g&&g.querySelector('.gband'),fondo=gb?getComputedStyle(gb).backgroundColor:'';const rg=g&&g.getBoundingClientRect(),rb=br&&br.getBoundingClientRect(),ru=gu&&gu.getBoundingClientRect();
     return {hay:!!(g&&gu&&sv),dentro:!!(rg&&rb&&rb.left>=rg.left&&rb.right<=rg.right&&rb.top>=rg.top&&rb.bottom<=ru.top+1&&ru.bottom<=rg.bottom+1),blanco:br?getComputedStyle(br).backgroundColor:'',
       alto:[g?Math.round(g.getBoundingClientRect().height):0].concat(pr.map(e=>Math.round(e.getBoundingClientRect().height))),pos:pr.map(e=>{const q=e.getBoundingClientRect();return [Math.round(q.left),Math.round(q.top),Math.round(q.bottom)]}),gtop:g?Math.round(g.getBoundingClientRect().top):0,gbot:g?Math.round(g.getBoundingClientRect().bottom):0,movil:innerWidth<=600,punto:!!document.querySelector('.dh2 .sdot'),borde:(()=>{const d=document.querySelector('.dh2 .dprec').getBoundingClientRect(),q=g.getBoundingClientRect();return Math.abs(d.left-q.left)<2&&Math.abs(d.right-q.right)<2})(),prec:pr.map(e=>e.textContent),fondo,cp:(()=>{const c=document.querySelector('.dh2 .cp'),r=c&&c.getBoundingClientRect();return !!(r&&rg&&r.top<rg.bottom&&r.bottom>rg.top)})(),desb:d.scrollWidth>d.clientWidth+1||document.documentElement.scrollWidth>innerWidth+1}});
   T(w+'px '+tema+': guía y código de barras en un mismo rótulo: código arriba, franja negra con la guía abajo',r.hay&&r.dentro);
   T(w+'px '+tema+': la franja del código de barras es blanca',r.blanco==='rgb(255, 255, 255)');
   T(w+'px '+tema+': la guía va sin franja negra (1.9.55: el número sobre blanco) ('+r.fondo+')',/rgba\(0, 0, 0, 0\)|transparent/.test(r.fondo));
   T(w+'px '+tema+': con 2 precintos cada uno dice «Precinto 1» / «Precinto 2» y su número',r.prec.length===2&&/^Precinto 1\s*204748949$/i.test(r.prec[0].trim())&&/^Precinto 2\s*204748950$/i.test(r.prec[1].trim()));
   T(w+'px '+tema+': el botón de copiar queda en el rótulo de la guía',r.cp);
   if(r.movil)T(w+'px '+tema+': celular: precintos lado a lado, bajos (≈44 px) y sin el punto junto a la guía ('+r.alto.join(', ')+' px)',r.alto[1]<r.alto[0]&&r.alto[1]>=40&&r.alto[1]<=48&&!r.punto&&Math.abs(r.pos[0][1]-r.pos[1][1])<2);
   else T(w+'px '+tema+': pantallas grandes: un precinto arriba y otro abajo, los dos juntos dentro del alto de la guía ('+r.alto.join(', ')+' px)',Math.abs(r.pos[0][0]-r.pos[1][0])<2&&r.pos[1][1]>r.pos[0][2]&&r.pos[0][1]>=r.gtop-1&&r.pos[1][2]<=r.gbot+1);
   if(r.movil)T(w+'px '+tema+': en el celular los precintos ocupan el mismo ancho que la guía',r.borde);
   T(w+'px '+tema+': nada se sale de la pantalla',!r.desb);await p.close()}
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
