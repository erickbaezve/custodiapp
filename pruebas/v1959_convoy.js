// 1.9.59: convoy. Servicios con el mismo «convoy» se ven juntos en el panel del custodio/chofer, con un botón que envía el mismo
// reporte a todos los camiones; la entrega se registra en cada camión; la sala ve la etiqueta del convoy. Uso: P=<proyecto> node pruebas/v1959_convoy.js
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{s.writeHead(q.url==='/'?200:404,{'Content-Type':'text/html; charset=utf-8'});s.end(q.url==='/'?'<!doctype html>'+fuente:'')});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>srv.listen(8059,'127.0.0.1',r));const b=await chromium.launch();const errs=[];
 try{const p=await b.newPage({viewport:{width:390,height:1200}});p.on('pageerror',e=>errs.push(e.message));await p.route(/cdnjs|tile|nominatim|osrm/,r=>r.abort());await p.goto('http://127.0.0.1:8059/');await p.waitForFunction(()=>typeof window.__ev==='function');
  const e=await p.evaluate(()=>{const st=__ev('st');st.fase='ok';st.perfilOk=true;st.logged=true;st.uid='u9';st.perfil={rol:'escolta',invitado:'h',escoltaId:'e1',documento:'1',nombre:'Cust'};st.myInv={rol:'escolta'};st.srvOk=true;st.config={};
    const base=(id,num,pl,cv)=>({id:id,numero:num,estado:'ruta',inicioRuta:new Date().toISOString(),cliente:'Cli',origen:'Caracas',destino:'Valencia',placa:pl,precintos:['P'+id],convoy:cv,conductor:{nombre:'Chofer '+id},escolta:{escId:'e1',nombre:'Cust'}});
    st.servicios=[base('a','G-A','AA1','Convoy Valencia'),base('x','G-X','XX9',''),base('b','G-B','BB2','Convoy Valencia'),base('c','G-C','CC3','convoy valencia')];st.view='esc';st.eacc={};__ev('render')(true);
    const cv=document.querySelector('.convoy'),o={grupos:document.querySelectorAll('.convoy').length,dentro:cv?[...cv.querySelectorAll('.ecard')].map(x=>x.dataset.eacc):[],fuera:[...document.querySelectorAll('.ecard')].filter(x=>!x.closest('.convoy')).map(x=>x.dataset.eacc),cab:cv?cv.querySelector('.convh').textContent:''};
    window.__w=[];st.db={doc:function(pth){return{set:function(d){window.__w.push([pth,d]);return Promise.resolve()},update:function(){return Promise.resolve()}}},collection:function(c){return{doc:function(){return{set:function(d){window.__w.push([c,d]);return Promise.resolve()}}}}}};
    window.pedirGPS=function(){};__ev('pedirGPS=function(){}');cv.querySelector('[data-convrep]').click();o.form=!!document.querySelector('#f_ubi .cvnote');o.nota=(document.querySelector('#f_ubi .cvnote')||{}).textContent||'';
    Object.assign(st.d.ubi,{ubicacion:'Peaje Tazón',novedadTipo:'Sin novedad',estado:'ruta'});__ev('saveProp')();
    return new Promise(r=>setTimeout(()=>{const it=window.__w.filter(w=>/propuestas\/u9\/items/.test(w[0])).map(w=>w[1]);o.items=it.map(x=>x.servicioId).sort().join();o.mismo=it.every(x=>x.ubicacion==='Peaje Tazón'&&x.convoyGrupo&&x.convoyGrupo===it[0].convoyGrupo);o.placas=it.map(x=>x.placa).sort().join();
      st.d.ubi={sid:'a',convoy:['a','b','c'],ubicacion:'Almacén',novedadTipo:'Llegada a destino',estado:'entregado'};window.__w=[];__ev('saveProp')();o.entErr=st.err;o.entW=window.__w.length;r(o)},300))});
  T('panel del custodio: los 3 camiones del convoy en un solo bloque (sin distinguir mayúsculas) y el otro servicio aparte ('+e.dentro+' / '+e.fuera+')',e.grupos===1&&e.dentro.join()==='a,b,c'&&e.fuera.join()==='x');
  T('cabecera del convoy: nombre, 3 camiones y ruta ('+e.cab.trim()+')',/Convoy Valencia/.test(e.cab)&&/3 camiones/.test(e.cab));
  T('«Reporte para todo el convoy» abre el formulario con el aviso y las placas',e.form&&/AA1/.test(e.nota)&&/BB2/.test(e.nota)&&/CC3/.test(e.nota));
  T('al enviar se crea el mismo reporte para cada camión, con su placa y un mismo grupo ('+e.items+')',e.items==='a,b,c'&&e.mismo&&e.placas==='AA1,BB2,CC3');
  T('la entrega no se registra para todo el convoy (se hace en cada camión)',/cada camión/.test(e.entErr)&&e.entW===0);
  const sa=await p.evaluate(()=>{const st=__ev('st');st.perfil={rol:'admin'};st.isOwner=true;st.myInv=null;st.view='servicios';__ev('render')(true);const L=[...document.querySelectorAll('.cvchip')].map(x=>x.textContent);st.selId='a';st.selRep=[];st.view='detalle';__ev('render')(true);return{lista:L.length,det:!!document.querySelector('.dhead .cvchip')}});
  T('sala: etiqueta del convoy en la lista ('+sa.lista+') y en el detalle',sa.lista>=3&&sa.det);
  const f=await p.evaluate(()=>{const st=__ev('st');__ev('editSrv')('a');__ev('render')(true);const i=document.querySelector('[data-d="srv.convoy"]');return{campo:!!i,val:i&&i.value,dl:document.querySelectorAll('#dl_convoy option').length}});
  T('formulario del servicio: campo «Convoy» con los convoyes activos para elegir ('+f.val+', '+f.dl+')',f.campo&&f.val==='Convoy Valencia'&&f.dl>=1);
  const ap=await p.evaluate(()=>{const st=__ev('st');window.claude=window.claude||{};window.claude.standalone=true;const it=(id,sid)=>({id:id,uid:'u9',servicioId:sid,numero:'G',placa:'P',t:new Date().toISOString(),ubicacion:'Peaje',estado:'ruta',novedadTipo:'Sin novedad',rev:'pendiente',convoyGrupo:'cvx'});
    st.pend={u9:[it('p1','a'),it('p2','b')]};st.view='aprobar';__ev('render')(true);const b=document.querySelector('[data-aprconv="cvx"]');window.claude.standalone=false;return b?b.textContent:''});
  T('sala, Por aprobar: «Aprobar todo el convoy (2)» ('+ap.trim()+')',/Aprobar todo el convoy \(2\)/.test(ap));
  T('sin errores de JavaScript',errs.length===0||(console.log(errs),false));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})();
